<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Models\Activity;
use Tests\TestCase;

/**
 * Create a collaborative-story activity with its settings row, in PREVIEW with an
 * open sign-up window by default. `createActivity()` bypasses `persistConfig()`,
 * so the row the admin form would write is created here.
 * Returns { id, url, activity, settings }.
 */
function createCollaborativeStory(TestCase $t, array $overrides = [], array $settings = [], ?int $actorUserId = null): object
{
    $id = createActivity($t, overrides: array_merge([
        'name' => 'Écriture collaborative',
        'activity_type' => CollaborativeStoryRegistration::ACTIVITY_TYPE,
        'preview_starts_at' => now()->subDay(),
        'active_starts_at' => now()->addDays(7),
        'active_ends_at' => now()->addDays(14),
    ], $overrides), actorUserId: $actorUserId);

    $activity = Activity::findOrFail($id);

    $settingsRow = CollaborativeStorySettings::create(array_merge([
        'activity_id' => $id,
        'registration_ends_at' => now()->addDays(3),
    ], $settings));

    return (object) [
        'id' => $id,
        'url' => route('calendar.activities.show', $activity->slug),
        'activity' => $activity,
        'settings' => $settingsRow,
    ];
}
