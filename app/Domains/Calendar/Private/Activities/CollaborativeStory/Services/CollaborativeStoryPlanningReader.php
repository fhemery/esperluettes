<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\PlannedChapterState;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\PlannedChapterStatus as Status;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\Planning;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Calendar\Public\Contracts\ActivityState;
use App\Domains\Story\Public\Api\StoryPublicApi;
use Illuminate\Support\Carbon;

/**
 * Builds the `Planning` of an activity: ranks, dates, plumes, statuses and the
 * chapter in turn. Every screen and every check asks it, so they cannot disagree.
 *
 * « Published » is `published_at` set, or Story saying the chapter was first
 * published (a missed recording). « In turn » is the first chapter never
 * published, if the activity is active: one chapter at most is open at a time.
 * « Has a text » is read from Story each time, never remembered.
 */
class CollaborativeStoryPlanningReader
{
    private const STORY_PUBLISHED = 'published';

    public function __construct(private readonly StoryPublicApi $stories) {}

    /**
     * `$lock`: read the planned chapters and their plumes with `lockForUpdate()`, for a
     * caller whose transaction read before taking the activity lock (MySQL snapshot).
     */
    public function read(Activity $activity, bool $lock = false): Planning
    {
        $planned = PlannedChapter::query()
            ->where('activity_id', $activity->id)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->with(['writers' => fn ($q) => $lock ? $q->lockForUpdate() : $q])
            ->orderBy('position')
            ->get();

        $chapterIds = $planned->pluck('chapter_id')->filter()->map(fn ($id) => (int) $id)->all();
        $dtos = $chapterIds === [] ? [] : $this->stories->getChaptersByIds($chapterIds);

        $active = $activity->state === ActivityState::ACTIVE;
        $turnTaken = false;
        $now = Carbon::now();
        $states = [];

        foreach ($planned->values() as $index => $chapter) {
            $dto = $chapter->chapter_id !== null ? ($dtos[(int) $chapter->chapter_id] ?? null) : null;
            $isPublished = $chapter->published_at !== null || $dto?->firstPublishedAt !== null;
            $hasText = $dto !== null && $dto->characterCount > 0;
            $isInTurn = false;

            if (! $isPublished && ! $turnTaken) {
                $turnTaken = true;
                $isInTurn = $active;
            }

            $states[] = new PlannedChapterState(
                chapter: $chapter,
                number: $index + 1,
                writerIds: $chapter->writers->pluck('user_id')->map(fn ($id) => (int) $id)->values()->all(),
                story: $dto,
                isPublished: $isPublished,
                hasText: $hasText,
                isInTurn: $isInTurn,
                status: $this->statusOf($chapter, $dto?->status, $isPublished, $hasText, $isInTurn, $now),
            );
        }

        return new Planning($states);
    }

    private function statusOf(
        PlannedChapter $chapter,
        ?string $storyStatus,
        bool $isPublished,
        bool $hasText,
        bool $isInTurn,
        Carbon $now,
    ): Status {
        if ($isPublished) {
            // A deleted chapter stays published; only a chapter still there can be withdrawn.
            return $storyStatus !== null && $storyStatus !== self::STORY_PUBLISHED ? Status::Withdrawn : Status::Published;
        }

        $deadlinePassed = $chapter->writing_ends_at->lessThanOrEqualTo($now);

        if (($deadlinePassed && ! $hasText) || $chapter->publishes_at->lessThanOrEqualTo($now)) {
            return Status::Late;
        }
        if (! $isInTurn) {
            return Status::Upcoming;
        }

        return $deadlinePassed && $hasText ? Status::Written : Status::Writing;
    }
}
