<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\WritersCredit;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use App\Domains\Story\Public\Api\StoryPublicApi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records a planned chapter's first publication and adds the mention des plumes,
 * once. Runs after the publishing transaction has committed, so a failure here can
 * never undo a publication; `settle()` repairs what a failure left undone.
 */
class CollaborativeStoryPublicationService
{
    public function __construct(
        private readonly ActivityLock $lock,
        private readonly StoryPublicApi $stories,
        private readonly ProfilePublicApi $profiles,
        private readonly CollaborativeStoryNotifier $notifier,
    ) {}

    /**
     * Transaction 1 sets `published_at` from Story's first publication; transaction 2
     * adds the mention for the plumes assigned now, unless it was already added.
     */
    public function record(int $plannedChapterId): void
    {
        $activityId = PlannedChapter::query()->whereKey($plannedChapterId)->value('activity_id');
        if ($activityId === null) {
            return;
        }

        $recorded = DB::transaction(function () use ($activityId, $plannedChapterId) {
            $planned = $this->lockedChapter((int) $activityId, $plannedChapterId);
            if ($planned === null || $planned->published_at !== null || $planned->chapter_id === null) {
                return false;
            }

            $chapterId = (int) $planned->chapter_id;
            $first = ($this->stories->getChaptersByIds([$chapterId])[$chapterId] ?? null)?->firstPublishedAt;
            if ($first === null) {
                return false;
            }
            $planned->update(['published_at' => Carbon::instance($first)]);

            return true;
        });

        // Before the mention's transaction, so that a failing mention cannot lose it.
        if ($recorded) {
            $this->notifier->afterCommit(fn () => $this->notifier->chapterPublished($plannedChapterId));
        }

        DB::transaction(function () use ($activityId, $plannedChapterId) {
            $planned = $this->lockedChapter((int) $activityId, $plannedChapterId);
            if ($planned === null || $planned->published_at === null || $planned->credited_at !== null || $planned->chapter_id === null) {
                return;
            }

            $writerIds = $planned->writers()->pluck('user_id')->map(fn ($id) => (int) $id)->all();
            if ($writerIds === []) {
                return;
            }

            $names = array_map(
                fn ($profile) => $profile->display_name,
                array_values(array_filter($this->profiles->getPublicProfiles($writerIds))),
            );
            $line = WritersCredit::line($names);
            $chapterId = (int) $planned->chapter_id;
            $storyId = $this->stories->getStoryIdByChapterId($chapterId);
            if ($line === null || $storyId === null) {
                return;
            }

            if ($this->stories->appendChapterCredit($storyId, $chapterId, $line)) {
                $planned->update(['credited_at' => Carbon::now()]);
            }
        });
    }

    /** Replay `record()` for every chapter of the activity published but not yet credited. */
    public function settle(int $activityId): void
    {
        $candidates = PlannedChapter::query()
            ->where('activity_id', $activityId)
            ->whereNotNull('chapter_id')
            ->whereNull('credited_at')
            ->get(['id', 'chapter_id', 'published_at']);
        if ($candidates->isEmpty()) {
            return;
        }

        $unrecorded = $candidates->whereNull('published_at')->pluck('chapter_id')->map(fn ($id) => (int) $id)->all();
        $dtos = $unrecorded === [] ? [] : $this->stories->getChaptersByIds($unrecorded);

        foreach ($candidates as $planned) {
            if ($planned->published_at !== null || ($dtos[(int) $planned->chapter_id] ?? null)?->firstPublishedAt !== null) {
                $this->record((int) $planned->id);
            }
        }
    }

    /** Activity row first, then the planned chapter, both locked. */
    private function lockedChapter(int $activityId, int $plannedChapterId): ?PlannedChapter
    {
        if ($this->lock->lock($activityId) === null) {
            return null;
        }

        return PlannedChapter::query()->whereKey($plannedChapterId)->lockForUpdate()->first();
    }
}
