<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Tabs of the collaborative story edit page', function () {

    it('shows the planning, sign-up and parameters tabs in that order, with the sign-up count', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        joinCollaborativeStory($cs->id, alice($this)->id);
        joinCollaborativeStory($cs->id, bob($this)->id);

        $html = $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSeeInOrder([
                'data-testid="activity-tab-planning"',
                'data-testid="activity-tab-participants"',
                'data-testid="activity-tab-parameters"',
            ], false)
            ->getContent();

        expect($html)->toMatch('/data-testid="activity-tab-participants".*?data-testid="activity-tab-badge"[^>]*>\s*2\s*</s');
    });

    it('puts each panel in its own tab', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);

        $this->actingAs(admin($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSeeInOrder(['id="activity-panel-parameters"', 'action="' . route('calendar.admin.activities.update', $cs->activity) . '"'], false)
            ->assertSeeInOrder(['id="activity-panel-planning"', 'data-testid="cs-planning"'], false)
            ->assertSeeInOrder(['id="activity-panel-participants"', 'data-testid="cs-participants"'], false);
    });

    it('opens the parameters while nobody has signed up', function () {
        $cs = createCollaborativeStory($this);

        $html = $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->getContent();

        expect($html)->not->toMatch('/data-tab="\w+" data-default/');
    });

    it('opens the sign-ups while registration is open and no chapter is planned', function () {
        $cs = createCollaborativeStory($this);
        joinCollaborativeStory($cs->id, alice($this)->id);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('data-tab="participants" data-default', false)
            ->assertDontSee('data-tab="planning" data-default', false);
    });

    it('opens the planning once registration is closed, or once a chapter is planned', function () {
        $closed = createCollaborativeStory($this, settings: ['registration_ends_at' => now()->subHour()]);
        joinCollaborativeStory($closed->id, alice($this)->id);

        $planned = createCollaborativeStory($this, ['name' => 'Autre']);
        joinCollaborativeStory($planned->id, bob($this)->id);
        planChapter($planned);

        foreach ([$closed, $planned] as $cs) {
            $this->actingAs(moderator($this))
                ->get(route('calendar.admin.activities.edit', $cs->activity))
                ->assertOk()
                ->assertSee('data-tab="planning" data-default', false)
                ->assertDontSee('data-tab="participants" data-default', false);
        }
    });

    it('opens the planning after a refused planning save, and the parameters after a refused activity save', function () {
        $cs = createCollaborativeStory($this);
        joinCollaborativeStory($cs->id, alice($this)->id);
        $moderator = moderator($this);
        $edit = route('calendar.admin.activities.edit', $cs->activity);

        $this->actingAs($moderator)->from($edit)
            ->put(route('calendar.admin.collaborative-story.planning.update', $cs->activity), [
                'chapters' => ['new-1' => ['writing_ends_at' => '', 'publishes_at' => '', 'user_ids' => []]],
            ]);
        $this->actingAs($moderator)->get($edit)
            ->assertSee('data-tab="planning" data-default', false);

        $this->actingAs($moderator)->from($edit)
            ->put(route('calendar.admin.activities.update', $cs->activity), ['name' => '']);
        $this->actingAs($moderator)->get($edit)
            ->assertSee("tab: 'parameters'", false);
    });

    it('shows no tabs on the create page, nor for another activity type', function () {
        $other = Activity::findOrFail(createActivity($this, ['activity_type' => 'fake']));

        $this->actingAs(admin($this))
            ->get(route('calendar.admin.activities.create'))
            ->assertOk()
            ->assertDontSee('role="tablist"', false);

        $this->actingAs(admin($this))
            ->get(route('calendar.admin.activities.edit', $other))
            ->assertOk()
            ->assertDontSee('data-testid="activity-tab-parameters"', false);
    });
});

describe('Sign-up tab of the collaborative story edit page', function () {

    it('shows each member with the profile link, the sign-up date, their chapters and their availability', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        $alice = alice($this);
        $bob = bob($this);
        joinCollaborativeStory($cs->id, $alice->id, 'Le week-end seulement');
        joinCollaborativeStory($cs->id, $bob->id, 'Tous les soirs');
        planChapter($cs);
        planChapter($cs, writerIds: [$alice->id]);

        $response = $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk();

        $html = $response->getContent();
        $aliceCard = substr($html, strpos($html, 'data-participant="' . $alice->id . '"'));
        $aliceCard = substr($aliceCard, 0, (int) strpos($aliceCard, '</li>'));
        $bobCard = substr($html, strpos($html, 'data-participant="' . $bob->id . '"'));
        $bobCard = substr($bobCard, 0, (int) strpos($bobCard, '</li>'));

        expect($aliceCard)
            ->toContain(route('profile.show', ['profile' => app(ProfilePublicApi::class)->getPublicProfile($alice->id)->slug]))
            ->toContain(__('collaborative-story::collaborative-story.config.participant_joined_at', ['date' => now()->isoFormat('LL')]))
            ->toContain(__('collaborative-story::collaborative-story.config.participant_chapters', ['numbers' => '2']))
            ->toContain(__('collaborative-story::collaborative-story.config.participant_availability'))
            ->toContain('Le week-end seulement');
        expect($bobCard)
            ->toContain(__('collaborative-story::collaborative-story.config.participant_no_chapter'))
            ->toContain('Tous les soirs');
    });

    it('says where registration stands', function () {
        app()->setLocale('fr');
        $open = createCollaborativeStory($this);
        $closed = createCollaborativeStory($this, ['name' => 'Close'], ['registration_ends_at' => now()->subHour()]);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $open->activity))
            ->assertSee('data-testid="cs-participants-registration-open"', false);
        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $closed->activity))
            ->assertSee(__('collaborative-story::collaborative-story.registration_closed'));
    });
});
