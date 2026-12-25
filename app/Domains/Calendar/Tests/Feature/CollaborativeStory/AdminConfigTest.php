<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\SecretGift\Models\SecretGiftSettings;
use App\Domains\Calendar\Private\Activities\SecretGift\SecretGiftRegistration;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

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

describe('Collaborative story admin configuration', function () {

    it('a moderator creates the activity with its deadline', function () {
        $this->actingAs(moderator($this))
            ->post(route('calendar.admin.activities.store'), collaborativeStoryFormPayload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('calendar.admin.activities.index'));

        $activity = Activity::query()->firstOrFail();
        $settings = CollaborativeStorySettings::query()->firstOrFail();

        expect($activity->activity_type)->toBe('collaborative-story')
            ->and($settings->activity_id)->toBe($activity->id)
            ->and($settings->registration_ends_at->format('Y-m-d H:i'))->toBe('2026-09-20 10:00')
            ->and($settings->garden_user_id)->toBeNull()
            ->and($settings->base_story_id)->toBeNull();
    });

    it('updates the deadline on edit', function () {
        $cs = createCollaborativeStory($this);

        $this->actingAs(admin($this))
            ->put(route('calendar.admin.activities.update', $cs->activity), [
                'name' => 'Écriture collaborative',
                'preview_starts_at' => '2026-09-01T10:00',
                'active_starts_at' => '2026-10-01T10:00',
                'active_ends_at' => '2026-10-15T10:00',
                'collaborative_story' => ['registration_ends_at' => '2026-09-25T18:30'],
            ])
            ->assertSessionHasNoErrors();

        expect(CollaborativeStorySettings::query()->count())->toBe(1)
            ->and(CollaborativeStorySettings::query()->firstOrFail()->registration_ends_at->format('Y-m-d H:i'))
            ->toBe('2026-09-25 18:30');
    });

    it('refuses a missing deadline and creates no activity', function () {
        $this->actingAs(admin($this))
            ->post(route('calendar.admin.activities.store'), collaborativeStoryFormPayload(overrides: ['collaborative_story' => []]))
            ->assertSessionHasErrors(['collaborative_story.registration_ends_at']);

        expect(Activity::query()->count())->toBe(0)
            ->and(CollaborativeStorySettings::query()->count())->toBe(0);
    });

    it('refuses a deadline before the preview starts', function () {
        $this->actingAs(admin($this))
            ->post(route('calendar.admin.activities.store'), collaborativeStoryFormPayload(config: [
                'registration_ends_at' => '2026-08-20T10:00',
            ]))
            ->assertSessionHasErrors([
                'collaborative_story.registration_ends_at' => 'collaborative-story::collaborative-story.validation.registration_ends_before_preview_start',
            ]);

        expect(Activity::query()->count())->toBe(0);
    });

    it('refuses a deadline after the activity ends', function () {
        $this->actingAs(admin($this))
            ->post(route('calendar.admin.activities.store'), collaborativeStoryFormPayload(config: [
                'registration_ends_at' => '2026-10-20T10:00',
            ]))
            ->assertSessionHasErrors([
                'collaborative_story.registration_ends_at' => 'collaborative-story::collaborative-story.validation.registration_ends_after_activity_end',
            ]);

        expect(Activity::query()->count())->toBe(0);
    });

    it('offers the type, labelled in French, on the create form', function () {
        app()->setLocale('fr');

        $this->actingAs(admin($this))
            ->get(route('calendar.admin.activities.create'))
            ->assertOk()
            ->assertSee('collaborative_story[registration_ends_at]', false)
            ->assertSee('Écriture collaborative');
    });

    it('other activity types can still be created', function () {
        $this->actingAs(admin($this))
            ->post(route('calendar.admin.activities.store'), [
                'name' => 'Cadeau',
                'activity_type' => SecretGiftRegistration::ACTIVITY_TYPE,
                'preview_starts_at' => '2026-09-01T10:00',
                'active_starts_at' => '2026-10-01T10:00',
                'active_ends_at' => '2026-10-15T10:00',
                'secret_gift' => ['registration_ends_at' => '2026-09-20T10:00'],
            ])
            ->assertSessionHasNoErrors();

        expect(SecretGiftSettings::query()->count())->toBe(1)
            ->and(CollaborativeStorySettings::query()->count())->toBe(0);
    });
});
