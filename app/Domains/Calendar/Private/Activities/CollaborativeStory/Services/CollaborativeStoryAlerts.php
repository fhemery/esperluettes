<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\ChapterHeldNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WritingOpenNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\PlannedChapterState;
use App\Domains\Story\Public\Api\StoryPublicApi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The notifications that follow a state, not an action: « écriture ouverte » (N2) and
 * « chapitre retenu » (N5). Called by the 5-minute command only.
 *
 * Each method is one transaction whose first statement is the activity lock; its stamp
 * is claimed in it, then the send runs in it: a failed send rolls the stamp back and the
 * next run tries again. Stamps are read and written in SQL only (as `automatic_after`): a
 * model loaded before their migration would read null, « not told yet ».
 */
class CollaborativeStoryAlerts
{
    public function __construct(
        private readonly ActivityLock $lock,
        private readonly CollaborativeStoryPlanningReader $reader,
        private readonly CollaborativeStoryWritingService $writing,
        private readonly CollaborativeStoryAutoPublisher $publisher,
        private readonly CollaborativeStoryNotifier $notifier,
        private readonly StoryPublicApi $stories,
    ) {}

    /** N2 for the chapter in turn. True when something was sent. Throws: the command reports. */
    public function notifyOpening(int $activityId): bool
    {
        return DB::transaction(function () use ($activityId) {
            $activity = $this->lock->lock($activityId);
            $state = $activity === null ? null : $this->reader->read($activity)->firstUnpublished();
            if ($state === null) {
                return false;
            }

            $plannedChapterId = (int) $state->chapter->id;
            $pending = DB::table('calendar_collaborative_story_chapter_writers')
                ->where('planned_chapter_id', $plannedChapterId)
                ->whereNull('opening_notified_at')
                ->orderBy('user_id')
                ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
            // The rule of the save itself; past `NotAssigned`, its answer is the same for every plume.
            if ($pending === [] || $this->writing->refusalFor($activity, $plannedChapterId, $pending[0]) !== null) {
                return false;
            }

            $recipients = $this->notifier->plumes($activity, $pending);
            if ($recipients === []) {
                return false;
            }

            DB::table('calendar_collaborative_story_chapter_writers')
                ->where('planned_chapter_id', $plannedChapterId)
                ->whereIn('user_id', $recipients)
                ->whereNull('opening_notified_at')
                ->update(['opening_notified_at' => Carbon::now()]);

            $this->notifier->send($recipients, new WritingOpenNotification($activity->name, $activity->slug, $state->number));

            return true;
        });
    }

    /** N5 for the first never-published chapter. Same contract. */
    public function notifyHeld(int $activityId): bool
    {
        return DB::transaction(function () use ($activityId) {
            $activity = $this->lock->lock($activityId);
            $now = Carbon::now();
            if ($activity === null || ! $this->publisher->isOpen($activity, $now)) {
                return false;
            }

            $state = $this->reader->read($activity)->firstUnpublished();
            if ($state === null || $state->chapter->publishes_at->greaterThan($now)) {
                return false;
            }

            $settings = DB::table('calendar_collaborative_story_settings')
                ->where('activity_id', $activity->id)
                ->where(fn ($q) => $q->whereNull('notifications_after')->orWhere('notifications_after', '<', $state->chapter->publishes_at))
                ->first(['base_story_id', 'base_story_owner_id']);
            if ($settings === null) {
                return false;
            }

            $noWriter = $state->writerIds === [];
            $noText = $this->hasNoText($state, $settings);
            if (! $noWriter && ! $noText) {
                return false;
            }

            $claimed = DB::table('calendar_collaborative_story_chapters')
                ->where('id', $state->chapter->id)
                ->where(fn ($q) => $q->whereNull('held_notified_for')->orWhereColumn('held_notified_for', '!=', 'publishes_at'))
                ->update(['held_notified_for' => DB::raw('publishes_at')]);
            if ($claimed === 0) {
                return false;
            }

            // Créateur unavailable: the date stays handled, nobody is told (§1.4.7.4).
            $creator = $this->notifier->creator($activity);
            if ($creator === null) {
                return false;
            }

            $reason = $noWriter && $noText ? 'both' : ($noWriter ? 'writer' : 'text');
            $this->notifier->send([$creator], new ChapterHeldNotification($activity->name, (int) $activity->id, $state->number, $reason));

            return true;
        });
    }

    /**
     * What publication means by blank: no Story chapter, a deleted draft or `isBlank`. While the
     * story is unavailable or its account no longer an author, the text is not said missing.
     */
    private function hasNoText(PlannedChapterState $state, object $settings): bool
    {
        if ($state->chapter->chapter_id === null) {
            return true;
        }
        if ($settings->base_story_id === null || $settings->base_story_owner_id === null) {
            return false;
        }

        $storyId = (int) $settings->base_story_id;
        $ownerId = (int) $settings->base_story_owner_id;
        if ($this->stories->getStory($storyId) === null || ! $this->stories->isAuthor($ownerId, $storyId)) {
            return false;
        }

        $draft = $this->stories->getChapterDraft($storyId, $ownerId, (int) $state->chapter->chapter_id);

        return $draft === null || $draft->isBlank;
    }
}
