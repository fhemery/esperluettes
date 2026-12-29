<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Auth\Public\Api\AuthPublicApi;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlannedChapterPublishedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlanningChangedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\TextSavedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WithoutWriterNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Calendar\Public\Contracts\ActivityState;
use App\Domains\Notification\Public\Api\NotificationPublicApi;
use App\Domains\Notification\Public\Contracts\NotificationContent;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use App\Domains\Story\Public\Api\StoryPublicApi;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * The plugin's only caller of `NotificationPublicApi`. It follows an action, so every
 * send goes through `afterCommit()`: never inside the transaction of a save or a
 * withdrawal, which a failed send must not undo.
 */
class CollaborativeStoryNotifier
{
    private const STAFF = [Roles::MODERATOR, Roles::ADMIN, Roles::TECH_ADMIN];

    public function __construct(
        private readonly NotificationPublicApi $notifications,
        private readonly ProfilePublicApi $profiles,
        private readonly AuthPublicApi $auth,
        private readonly StoryPublicApi $stories,
        private readonly ActivityLock $lock,
    ) {}

    /** Runs $send once the current transaction commits (now when there is none); reports what it throws. */
    public function afterCommit(Closure $send): void
    {
        DB::afterCommit(function () use ($send) {
            try {
                $send();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Of $userIds, those with a public profile, `user-confirmed` and one of the
     * activity's roles: the ones who can open the activity page.
     *
     * @param list<int> $userIds
     * @return list<int>
     */
    public function plumes(Activity $activity, array $userIds): array
    {
        $userIds = array_values(array_unique($userIds));

        return $this->holding($userIds, [Roles::USER_CONFIRMED], (array) ($activity->role_restrictions ?? []));
    }

    /** created_by_user_id, if it has a public profile and is moderator, admin or tech-admin. */
    public function creator(Activity $activity): ?int
    {
        $id = $activity->created_by_user_id !== null ? (int) $activity->created_by_user_id : null;
        if ($id === null) {
            return null;
        }

        return $this->holding([$id], self::STAFF) === [] ? null : $id;
    }

    /**
     * No-op on an empty list; createNotification() in a transaction.
     *
     * @param list<int> $userIds
     */
    public function send(array $userIds, NotificationContent $content, ?int $sourceUserId = null): void
    {
        if ($userIds === []) {
            return;
        }

        DB::transaction(fn () => $this->notifications->createNotification($userIds, $content, $sourceUserId));
    }

    /**
     * N1.
     *
     * @param array<int, list<array{kind: string, number: int}>> $changes by user id
     */
    public function planningChanged(Activity $activity, array $changes, ?int $actorId): void
    {
        if ($activity->state === ActivityState::DRAFT) {
            return;
        }

        if ($actorId !== null) {
            unset($changes[$actorId]);
        }
        foreach ($this->plumes($activity, array_keys($changes)) as $userId) {
            if (($changes[$userId] ?? []) !== []) {
                $this->send([$userId], new PlanningChangedNotification($activity->name, $activity->slug, $changes[$userId]));
            }
        }
    }

    /**
     * N6.
     *
     * @param list<int> $numbers
     */
    public function withoutWriter(Activity $activity, array $numbers, int $departedId): void
    {
        if (! in_array($activity->state, [ActivityState::PREVIEW, ActivityState::ACTIVE], true) || $numbers === []) {
            return;
        }

        $creator = $this->creator($activity);
        if ($creator === null || $creator === $departedId) {
            return;
        }

        $this->send([$creator], new WithoutWriterNotification($activity->name, $activity->id, $numbers));
    }

    /**
     * N3. Own transaction, the activity lock first. The saver's stamp is claimed in the same
     * transaction as the send: a failed send rolls it back.
     */
    public function textSaved(int $activityId, int $plannedChapterId, int $userId): void
    {
        DB::transaction(function () use ($activityId, $plannedChapterId, $userId) {
            $activity = $this->lock->lock($activityId);
            $planned = $activity === null ? null : PlannedChapter::query()->whereKey($plannedChapterId)->where('activity_id', $activityId)->first();
            if ($activity === null || $planned === null) {
                return;
            }

            $others = PlannedChapterWriter::query()
                ->where('planned_chapter_id', $plannedChapterId)
                ->where('user_id', '!=', $userId)
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
            $others = array_values(array_diff($others, $this->baseStoryAuthors($activityId)));
            $recipients = $this->plumes($activity, $others);
            if ($recipients === []) {
                return;
            }

            $claimed = PlannedChapterWriter::query()
                ->where('planned_chapter_id', $plannedChapterId)
                ->where('user_id', $userId)
                ->where(fn ($q) => $q->whereNull('text_notified_at')->orWhere('text_notified_at', '<=', Carbon::now()->subHours(3)))
                ->update(['text_notified_at' => Carbon::now()]);
            if ($claimed === 0) {
                return;
            }

            $name = ($this->profiles->getPublicProfiles([$userId])[$userId] ?? null)?->display_name;
            if ($name === null) {
                throw new RuntimeException('The saving plume has no public profile.');
            }

            $this->send(
                $recipients,
                new TextSavedNotification($activity->name, $activity->slug, $this->numberOf($planned), (string) $name),
                $userId,
            );
        });
    }

    /** N4. */
    public function chapterPublished(int $plannedChapterId): void
    {
        $planned = PlannedChapter::query()->find($plannedChapterId);
        $activity = $planned === null ? null : Activity::query()->find($planned->activity_id);
        if ($planned === null || $activity === null || $planned->published_at === null || $planned->chapter_id === null
            || $activity->state === ActivityState::DRAFT) {
            return;
        }

        // In SQL only, like `automatic_after`: a model loaded before the migration would read null.
        $released = DB::table('calendar_collaborative_story_settings')
            ->where('activity_id', $activity->id)
            ->where(fn ($q) => $q->whereNull('notifications_after')->orWhere('notifications_after', '<', $planned->published_at))
            ->exists();
        if (! $released) {
            return;
        }

        $chapterId = (int) $planned->chapter_id;
        $chapter = $this->stories->getChaptersByIds([$chapterId])[$chapterId] ?? null;
        $storyId = $this->stories->getStoryIdByChapterId($chapterId);
        if ($chapter === null || $chapter->status !== 'published' || $storyId === null) {
            return;
        }

        $writerIds = $planned->writers()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        $recipients = $this->plumes($activity, array_values(array_diff($writerIds, $this->stories->getAuthorIds($storyId))));
        if ($recipients === []) {
            return;
        }

        $story = $this->stories->getStory($storyId);
        $readers = $story === null ? [] : array_map('intval', $this->stories->filterUsersWithAccessToStory($recipients, $storyId));
        $slug = $activity->state === ActivityState::ARCHIVED ? '' : $activity->slug;
        $number = $this->numberOf($planned);

        $this->send(
            array_values(array_intersect($recipients, $readers)),
            new PlannedChapterPublishedNotification($activity->name, $slug, $number, $chapter->title, $story?->slug ?? '', $chapter->slug),
        );
        $this->send(
            array_values(array_diff($recipients, $readers)),
            new PlannedChapterPublishedNotification($activity->name, $slug, $number, '', '', ''),
        );
    }

    /** @return list<int> */
    private function baseStoryAuthors(int $activityId): array
    {
        $storyId = DB::table('calendar_collaborative_story_settings')->where('activity_id', $activityId)->value('base_story_id');

        return $storyId === null ? [] : array_map('intval', $this->stories->getAuthorIds((int) $storyId));
    }

    /** « Chapitre n »: the rank of the planned chapter in its activity. */
    private function numberOf(PlannedChapter $planned): int
    {
        return PlannedChapter::query()->where('activity_id', $planned->activity_id)->where('position', '<=', $planned->position)->count();
    }

    /**
     * Users with a public profile holding one of $anyOf and, when given, one of $alsoAnyOf.
     *
     * @param list<int> $userIds
     * @param list<string> $anyOf
     * @param list<string>|null $alsoAnyOf
     * @return list<int>
     */
    private function holding(array $userIds, array $anyOf, ?array $alsoAnyOf = null): array
    {
        if ($userIds === []) {
            return [];
        }

        $profiles = $this->profiles->getPublicProfiles($userIds);
        $roles = $this->auth->getRolesByUserIds($userIds);
        $found = [];
        foreach ($userIds as $id) {
            if (($profiles[$id] ?? null) === null) {
                continue;
            }
            $slugs = array_map(fn ($role) => $role->slug, $roles[$id] ?? []);
            if (array_intersect($anyOf, $slugs) !== [] && ($alsoAnyOf === null || array_intersect($alsoAnyOf, $slugs) !== [])) {
                $found[] = (int) $id;
            }
        }

        return $found;
    }
}
