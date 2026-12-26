<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Story\Public\Api\StoryPublicApi;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Publishes a planned chapter at its date. Only the first never-published chapter of
 * a planning is ever considered, and at most one per call: the next one could not be
 * written before. It needs its date reached, a Story chapter and a plume; Story
 * refuses the rest itself (blank text, own `publish_at`, unavailable story, account
 * not an author, ever published). The mention and the next turn follow from
 * `ChapterPublished`, after commit.
 *
 * `automatic_after` (the mise en service) is compared in SQL, never on a loaded model:
 * on a database where its migration has not run, a model would read it as null,
 * « automatic », and publish every past date; in SQL the unknown column fails or
 * matches nothing.
 */
class CollaborativeStoryAutoPublisher
{
    /** How long after the end or the archiving of an activity a due chapter is still published. */
    private const GRACE_HOURS = 24;

    public function __construct(
        private readonly ActivityLock $lock,
        private readonly CollaborativeStoryPlanningReader $reader,
        private readonly StoryPublicApi $stories,
    ) {}

    /** @return list<int> the activities of this type inside the publication window, by id */
    public function openActivityIds(): array
    {
        $now = Carbon::now();

        return Activity::query()
            ->where('activity_type', CollaborativeStoryRegistration::ACTIVITY_TYPE)
            ->orderBy('id')
            ->get()
            ->filter(fn (Activity $activity) => $this->isOpen($activity, $now))
            ->map(fn (Activity $activity) => (int) $activity->id)
            ->values()
            ->all();
    }

    /** True when this call published the activity's due chapter. */
    public function publishDue(int $activityId): bool
    {
        return DB::transaction(function () use ($activityId) {
            $activity = $this->lock->lock($activityId);
            $now = Carbon::now();
            if (
                $activity === null
                || $activity->activity_type !== CollaborativeStoryRegistration::ACTIVITY_TYPE
                || ! $this->isOpen($activity, $now)
            ) {
                return false;
            }

            $state = $this->reader->read($activity)->firstUnpublished();
            if (
                $state === null
                || $state->chapter->chapter_id === null
                || $state->writerIds === []
                || $state->chapter->publishes_at->greaterThan($now)
            ) {
                return false;
            }

            $settings = CollaborativeStorySettings::query()
                ->where('activity_id', $activity->id)
                ->where(fn ($q) => $q->whereNull('automatic_after')->orWhere('automatic_after', '<', $state->chapter->publishes_at))
                ->first(['base_story_id', 'base_story_owner_id']);
            if ($settings?->base_story_id === null || $settings->base_story_owner_id === null) {
                return false;
            }

            return $this->stories->publishChapterDraft(
                (int) $settings->base_story_id,
                (int) $settings->base_story_owner_id,
                (int) $state->chapter->chapter_id,
            );
        });
    }

    /**
     * Active start passed, and the earliest of the end and archive dates absent, in the
     * future or less than GRACE_HOURS ago. `Activity::state` cannot say the last part.
     */
    private function isOpen(Activity $activity, Carbon $now): bool
    {
        if (
            $activity->preview_starts_at === null || $activity->preview_starts_at->greaterThan($now)
            || $activity->active_starts_at === null || $activity->active_starts_at->greaterThan($now)
        ) {
            return false;
        }

        $closes = collect([$activity->active_ends_at, $activity->archived_at])->filter()->min();

        return $closes === null || $closes->greaterThan($now->copy()->subHours(self::GRACE_HOURS));
    }
}
