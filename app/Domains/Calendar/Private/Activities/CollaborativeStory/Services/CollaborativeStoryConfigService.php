<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Calendar\Public\Contracts\ActivityState;
use Illuminate\Support\Carbon;

/**
 * What the admin configures on a collaborative-story activity, and the sign-up
 * window predicate every participant-facing screen consults.
 */
class CollaborativeStoryConfigService
{
    public function settingsFor(int $activityId): ?CollaborativeStorySettings
    {
        return CollaborativeStorySettings::query()->where('activity_id', $activityId)->first();
    }

    /** Create or update the activity's settings row (deadline only, for now). */
    public function saveSettings(int $activityId, mixed $registrationEndsAt): CollaborativeStorySettings
    {
        return CollaborativeStorySettings::query()->updateOrCreate(
            ['activity_id' => $activityId],
            ['registration_ends_at' => Carbon::parse($registrationEndsAt)],
        );
    }

    /**
     * Open in preview or active, until the deadline. A missing settings row
     * means closed (fail-safe).
     */
    public function isRegistrationOpen(Activity $activity): bool
    {
        if (! in_array($activity->state, [ActivityState::PREVIEW, ActivityState::ACTIVE], true)) {
            return false;
        }

        $settings = $this->settingsFor($activity->id);
        if ($settings === null) {
            return false;
        }

        return Carbon::now()->lessThan($settings->registration_ends_at);
    }
}
