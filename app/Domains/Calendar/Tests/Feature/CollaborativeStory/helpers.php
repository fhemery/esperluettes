<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Support\Facades\Cache;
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

/** The activity create form payload for a collaborative-story activity. */
function collaborativeStoryFormPayload(array $overrides = [], array $config = []): array
{
    return array_merge([
        'name' => 'Écriture collaborative',
        'activity_type' => CollaborativeStoryRegistration::ACTIVITY_TYPE,
        'preview_starts_at' => '2026-09-01T10:00',
        'active_starts_at' => '2026-10-01T10:00',
        'active_ends_at' => '2026-10-15T10:00',
        'collaborative_story' => array_merge([
            'registration_ends_at' => '2026-09-20T10:00',
        ], $config),
    ], $overrides);
}

/**
 * Submit the activity edit form for `$cs` (from createCollaborativeStory) as
 * `$actor`, keeping its dates and deadline; `$config` adds panel fields and
 * `$extra` top-level fields.
 */
function updateCollaborativeStory(TestCase $t, object $cs, $actor, array $config = [], array $extra = [])
{
    $activity = $cs->activity->fresh();

    return $t->actingAs($actor)->put(route('calendar.admin.activities.update', $activity), array_merge([
        'name' => $activity->name,
        'preview_starts_at' => $activity->preview_starts_at?->format('Y-m-d\TH:i'),
        'active_starts_at' => $activity->active_starts_at?->format('Y-m-d\TH:i'),
        'active_ends_at' => $activity->active_ends_at?->format('Y-m-d\TH:i'),
        'collaborative_story' => array_merge([
            'registration_ends_at' => $cs->settings->registration_ends_at->format('Y-m-d\TH:i'),
        ], $config),
    ], $extra));
}

/** Set the site's official « Le Jardin » account (null: not defined). */
function setCollaborativeStoryGarden(?int $userId): void
{
    setParameterValue(
        CollaborativeStoryConfigService::GARDEN_PARAMETER,
        CollaborativeStoryConfigService::CONFIG_DOMAIN,
        $userId ?? 0,
    );
    Cache::forget('config_parameters:values');
}

/** Sign `$userId` up to a collaborative-story activity, bypassing the routes. */
function joinCollaborativeStory(int $activityId, int $userId, string $availability = 'Les soirs de semaine.'): CollaborativeStoryParticipant
{
    return CollaborativeStoryParticipant::create([
        'activity_id' => $activityId,
        'user_id' => $userId,
        'availability' => $availability,
    ]);
}

/** The participant row of `$userId` on the activity, if any. */
function collaborativeStoryParticipantRow(int $activityId, int $userId): ?CollaborativeStoryParticipant
{
    return CollaborativeStoryParticipant::query()
        ->where('activity_id', $activityId)
        ->where('user_id', $userId)
        ->first();
}
