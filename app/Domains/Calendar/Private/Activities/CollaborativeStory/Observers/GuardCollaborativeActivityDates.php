<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Observers;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPlanningReader;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityFinished;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The only place that sees an activity's old and new dates together (`persistConfig()`
 * runs after the row is updated). Refuses reopening a finished activity whose story is
 * used elsewhere, and dates that would strand an unpublished planned chapter outside
 * the active period. The activity form's transaction has already read the activity, so
 * its snapshot may predate a planning save: the activity lock waits for that save, and
 * the planning and settings rows are read with `lockForUpdate()` to see it.
 */
class GuardCollaborativeActivityDates
{
    private const LANG = 'collaborative-story::collaborative-story.validation.';
    private const DATE_FIELDS = ['active_starts_at', 'active_ends_at', 'archived_at'];

    public function __construct(
        private readonly ActivityLock $lock,
        private readonly CollaborativeStoryConfigService $config,
        private readonly CollaborativeStoryPlanningReader $reader,
    ) {}

    public function updating(Activity $activity): void
    {
        if ($activity->activity_type !== CollaborativeStoryRegistration::ACTIVITY_TYPE || ! $activity->isDirty(self::DATE_FIELDS)) {
            return;
        }

        // Raw attributes are kept: the lock re-reads a fresh model, the dirty one stays ours.
        $this->lock->lock($activity->id);

        $this->guardReopening($activity);
        $this->guardPlanning($activity);
    }

    private function guardReopening(Activity $activity): void
    {
        $wasFinished = ActivityFinished::check(
            $this->original($activity, 'active_ends_at'),
            $this->original($activity, 'archived_at'),
        );
        if (! $wasFinished || ActivityFinished::check($activity->active_ends_at, $activity->archived_at)) {
            return;
        }

        $storyId = $this->config->settingsFor($activity->id, lock: true)?->base_story_id;
        $other = $storyId !== null ? $this->config->otherActivityUsing($storyId, $activity->id) : null;
        if ($other !== null) {
            $field = $activity->isDirty('active_ends_at') ? 'active_ends_at' : 'archived_at';
            $this->refuse($field, 'reopen_story_shared', ['name' => $other->name]);
        }
    }

    private function guardPlanning(Activity $activity): void
    {
        $open = array_filter(
            $this->reader->read($activity, lock: true)->chapters,
            fn ($state) => ! $state->isPublished,
        );
        if ($open === []) {
            return;
        }

        $lastPublication = max(array_map(fn ($s) => $s->chapter->publishes_at->getTimestamp(), $open));
        $firstDeadline = min(array_map(fn ($s) => $s->chapter->writing_ends_at->getTimestamp(), $open));

        foreach (['active_ends_at', 'archived_at'] as $field) {
            $date = $activity->{$field};
            if ($activity->isDirty($field) && $date !== null && $date->getTimestamp() < $lastPublication) {
                $this->refuse($field, 'end_before_publication');
            }
        }

        $start = $activity->active_starts_at;
        if ($activity->isDirty('active_starts_at') && $start !== null && $start->getTimestamp() > $firstDeadline) {
            $this->refuse('active_starts_at', 'start_after_deadline');
        }
    }

    private function original(Activity $activity, string $field): ?Carbon
    {
        $value = $activity->getOriginal($field);

        return $value === null ? null : Carbon::parse($value);
    }

    /** @param array<string,string> $replace */
    private function refuse(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __(self::LANG . $key, $replace)]);
    }
}
