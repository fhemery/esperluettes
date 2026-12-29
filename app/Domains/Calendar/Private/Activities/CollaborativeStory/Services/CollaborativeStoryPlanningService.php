<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityFinished;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\PlannedChapterState;
use App\Domains\Calendar\Private\Models\Activity;
use DateTimeInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the planning of an activity as a whole, and releases a plume from the
 * chapters they will not write. Every write runs under the activity lock, and
 * the rules are checked on the list the save would leave, so several chapters can
 * be moved at once and a refusal changes nothing.
 */
class CollaborativeStoryPlanningService
{
    public const MAX_CHAPTERS = 50;
    public const ERROR_BAG = 'planning';

    private const LANG = 'collaborative-story::collaborative-story.planning.error.';

    public function __construct(
        private readonly ActivityLock $lock,
        private readonly CollaborativeStoryPlanningReader $reader,
        private readonly CollaborativeStoryConfigService $config,
        private readonly CollaborativeStoryPublicationService $publications,
        private readonly CollaborativeStoryNotifier $notifier,
    ) {}

    /**
     * @param array<int|string, array{writing_ends_at?: mixed, publishes_at?: mixed, user_ids?: mixed}> $rows
     *        keyed by planned-chapter id or `new-N`, in order
     * @param list<int|string> $removedIds planned chapters to remove
     *
     * @throws ValidationException error bag `planning`: `chapters.<key>.<field>`, or `planning`
     */
    public function save(int $activityId, array $rows, array $removedIds, ?int $actorId = null): void
    {
        // Repair a missed recording or mention first: published chapters are frozen below.
        $this->publications->settle($activityId);

        DB::transaction(function () use ($activityId, $rows, $removedIds, $actorId) {
            $activity = $this->lock->lock($activityId) ?? throw new ModelNotFoundException();

            if (ActivityFinished::check($activity->active_ends_at, $activity->archived_at)) {
                $this->refuse(['planning' => __(self::LANG . 'finished')]);
            }

            $storyId = $this->config->settingsFor($activity->id)?->base_story_id;
            $other = $storyId !== null ? $this->config->otherActivityUsing($storyId, $activity->id) : null;
            if ($other !== null) {
                $this->refuse(['planning' => __(self::LANG . 'story_shared', ['name' => $other->name])]);
            }

            $existing = [];
            foreach ($this->reader->read($activity)->chapters as $state) {
                $existing[(string) $state->chapter->id] = $state;
            }
            $removed = array_flip(array_map('strval', $removedIds));

            $items = [];
            $removeIds = [];
            foreach ($existing as $rawKey => $state) {
                $key = (string) $rawKey;
                if ($state->isPublished) {
                    $items[] = $this->item($key, $state, frozen: true);
                } elseif (isset($removed[$key])) {
                    $removeIds[] = $state->chapter->id;
                } else {
                    $row = $rows[$key] ?? $rows[(int) $key] ?? null;
                    $items[] = $this->item($key, $state, frozen: false, row: $row);
                }
            }
            foreach ($rows as $key => $row) {
                if (str_starts_with((string) $key, 'new-')) {
                    $items[] = $this->item((string) $key, null, frozen: false, row: $row);
                }
            }

            $errors = $this->validate($activity, $items);
            if ($errors !== []) {
                $this->refuse($errors);
            }

            // Before `apply()`, which updates the stored chapters the dates are compared with.
            $changes = $this->changesByUser($items, $existing, $removeIds);
            $this->apply($activity->id, $items, $removeIds);

            if ($changes !== []) {
                $this->notifier->afterCommit(fn () => $this->notifier->planningChanged($activity, $changes, $actorId));
            }
        });
    }

    /**
     * The activities where a user is a plume, ascending. A plain read: call it before
     * the transaction that locks them, never inside it.
     *
     * @return list<int>
     */
    public function activityIdsOf(int $userId): array
    {
        return PlannedChapterWriter::query()
            ->join('calendar_collaborative_story_chapters as pc', 'pc.id', '=', 'calendar_collaborative_story_chapter_writers.planned_chapter_id')
            ->where('calendar_collaborative_story_chapter_writers.user_id', $userId)
            ->distinct()
            ->orderBy('pc.activity_id')
            ->pluck('pc.activity_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Take a user off every unpublished chapter of an activity. The caller holds the
     * activity lock (`ActivityLock`, first statement of its transaction); the planning
     * is still read with `lockForUpdate()`, so no earlier snapshot can hide a row.
     *
     * @return list<int> the numbers of the chapters left without any plume
     */
    public function releaseWriter(Activity $locked, int $userId): array
    {
        $left = [];
        foreach ($this->reader->read($locked, lock: true)->chapters as $state) {
            if (! $state->isPublished && in_array($userId, $state->writerIds, true)) {
                PlannedChapterWriter::query()
                    ->where('planned_chapter_id', $state->chapter->id)
                    ->where('user_id', $userId)
                    ->delete();
                if ($state->writerIds === [$userId]) {
                    $left[] = $state->number;
                }
            }
        }

        return $left;
    }

    /**
     * What each plume is told about this save: by user id, in chapter order, the chapters
     * removed (numbered as before the save) last. A frozen item never changes.
     *
     * @param list<array<string,mixed>> $items the list the save leaves
     * @param array<string, PlannedChapterState> $existing
     * @param list<int> $removeIds
     * @return array<int, list<array{kind: string, number: int}>>
     */
    private function changesByUser(array $items, array $existing, array $removeIds): array
    {
        $changes = [];
        foreach ($items as $index => $item) {
            if ($item['frozen']) {
                continue;
            }
            /** @var ?PlannedChapterState $state */
            $state = $item['state'];
            $number = $index + 1;
            $before = $state?->writerIds ?? [];

            foreach (array_diff($item['users'], $before) as $userId) {
                $changes[$userId][] = ['kind' => 'added', 'number' => $number];
            }
            foreach (array_diff($before, $item['users']) as $userId) {
                $changes[$userId][] = ['kind' => 'removed', 'number' => $number];
            }
            if ($state !== null && ! $this->sameMinute($item['ends'], $state->chapter->writing_ends_at, $item['publishes'], $state->chapter->publishes_at)) {
                foreach (array_intersect($before, $item['users']) as $userId) {
                    $changes[$userId][] = ['kind' => 'dates', 'number' => $number];
                }
            }
        }

        foreach ($existing as $state) {
            if (in_array($state->chapter->id, $removeIds, true)) {
                foreach ($state->writerIds as $userId) {
                    $changes[$userId][] = ['kind' => 'withdrawn', 'number' => $state->number];
                }
            }
        }

        return $changes;
    }

    private function sameMinute(?Carbon $ends, mixed $storedEnds, ?Carbon $publishes, mixed $storedPublishes): bool
    {
        $same = fn (?Carbon $a, mixed $b) => $a === null ? $this->minute($b) === null : $a->equalTo($this->minute($b));

        return $same($ends, $storedEnds) && $same($publishes, $storedPublishes);
    }

    /**
     * @param array<string,mixed>|null $row null keeps the stored values
     * @return array<string,mixed>
     */
    private function item(string $key, ?PlannedChapterState $state, bool $frozen, ?array $row = null): array
    {
        $stored = $state?->chapter;
        $keepsStored = $frozen || ($state !== null && $row === null);

        return [
            'key' => $key,
            'state' => $state,
            'frozen' => $frozen,
            'ends' => $keepsStored ? $this->minute($stored?->writing_ends_at) : $this->minute($row['writing_ends_at'] ?? null),
            'publishes' => $keepsStored ? $this->minute($stored?->publishes_at) : $this->minute($row['publishes_at'] ?? null),
            'users' => $keepsStored ? ($state?->writerIds ?? []) : $this->userIds($row['user_ids'] ?? []),
        ];
    }

    /**
     * @param list<array<string,mixed>> $items the list the save would leave
     * @return array<string, string>
     */
    private function validate(Activity $activity, array $items): array
    {
        $errors = [];
        $now = Carbon::now()->startOfMinute();
        $start = $activity->active_starts_at;
        $end = $activity->active_ends_at;
        $previous = null;

        if (count($items) > self::MAX_CHAPTERS) {
            $errors['planning'] = __(self::LANG . 'too_many', ['max' => self::MAX_CHAPTERS]);
        }

        $addedAll = [];
        foreach ($items as $item) {
            $key = $item['key'];
            /** @var ?PlannedChapterState $state */
            $state = $item['state'];

            if ($item['frozen']) {
                $previous = $state->publicationMoment();

                continue;
            }

            /** @var ?Carbon $ends */
            $ends = $item['ends'];
            /** @var ?Carbon $publishes */
            $publishes = $item['publishes'];
            $field = fn (string $name) => "chapters.$key.$name";

            if ($ends === null) {
                $errors[$field('writing_ends_at')] = __(self::LANG . 'date_required');
            }
            if ($publishes === null) {
                $errors[$field('publishes_at')] = __(self::LANG . 'date_required');
            }

            $endsChanged = $ends !== null && ($state === null || ! $ends->equalTo($this->minute($state->chapter->writing_ends_at)));
            $publishesChanged = $publishes !== null && ($state === null || ! $publishes->equalTo($this->minute($state->chapter->publishes_at)));

            foreach (['writing_ends_at' => [$ends, $endsChanged], 'publishes_at' => [$publishes, $publishesChanged]] as $name => [$date, $changed]) {
                if ($date === null || isset($errors[$field($name)])) {
                    continue;
                }
                if (($start !== null && $date->lessThan($start)) || ($end !== null && $date->greaterThan($end))) {
                    $errors[$field($name)] = __(self::LANG . 'outside_period');
                } elseif ($changed && $date->lessThan($now)) {
                    $errors[$field($name)] = __(self::LANG . 'in_the_past');
                }
            }

            if ($ends !== null && $publishes !== null && $publishes->lessThan($ends) && ! isset($errors[$field('publishes_at')])) {
                $errors[$field('publishes_at')] = __(self::LANG . 'publishes_before_deadline');
            }
            if ($ends !== null && $previous !== null && $ends->lessThanOrEqualTo($previous) && ! isset($errors[$field('writing_ends_at')])) {
                $errors[$field('writing_ends_at')] = __(self::LANG . 'deadline_before_previous');
            }

            $added = array_values(array_diff($item['users'], $state?->writerIds ?? []));
            if ($added !== []) {
                $addedAll[$key] = $added;
                if ($state !== null && $state->chapter->publishes_at->lessThanOrEqualTo(Carbon::now()) && ! $publishesChanged) {
                    $errors[$field('user_ids')] = __(self::LANG . 'new_plume_needs_new_date');
                }
            }

            $previous = $publishes ?? $previous;
        }

        if ($addedAll !== []) {
            $participants = CollaborativeStoryParticipant::query()
                ->where('activity_id', $activity->id)
                ->whereIn('user_id', array_unique(array_merge(...array_values($addedAll))))
                ->pluck('user_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            foreach ($addedAll as $key => $added) {
                if (array_diff($added, $participants) !== []) {
                    $errors["chapters.$key.user_ids"] = __(self::LANG . 'not_participant');
                }
            }
        }

        return $errors;
    }

    /**
     * @param list<array<string,mixed>> $items
     * @param list<int> $removeIds
     */
    private function apply(int $activityId, array $items, array $removeIds): void
    {
        $next = (int) PlannedChapter::query()->where('activity_id', $activityId)->max('position');

        if ($removeIds !== []) {
            PlannedChapterWriter::query()->whereIn('planned_chapter_id', $removeIds)->delete();
            PlannedChapter::query()->whereIn('id', $removeIds)->delete();
        }

        foreach ($items as $item) {
            if ($item['frozen']) {
                continue;
            }

            $attributes = ['writing_ends_at' => $item['ends'], 'publishes_at' => $item['publishes']];
            /** @var ?PlannedChapterState $state */
            $state = $item['state'];

            if ($state === null) {
                $chapter = PlannedChapter::create(array_merge($attributes, [
                    'activity_id' => $activityId,
                    'position' => ++$next,
                ]));
                $current = [];
            } else {
                $chapter = $state->chapter;
                $chapter->update($attributes);
                $current = $state->writerIds;
            }

            $gone = array_diff($current, $item['users']);
            if ($gone !== []) {
                PlannedChapterWriter::query()->where('planned_chapter_id', $chapter->id)->whereIn('user_id', $gone)->delete();
            }
            foreach (array_diff($item['users'], $current) as $userId) {
                PlannedChapterWriter::create(['planned_chapter_id' => $chapter->id, 'user_id' => $userId]);
            }
        }
    }

    /** @param array<string,string> $errors */
    private function refuse(array $errors): never
    {
        throw ValidationException::withMessages($errors)->errorBag(self::ERROR_BAG);
    }

    private function minute(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return ($value instanceof DateTimeInterface ? Carbon::instance($value) : Carbon::parse((string) $value))->startOfMinute();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return list<int> */
    private function userIds(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_unique(array_map('intval', array_filter($value, 'is_numeric'))));
    }
}
