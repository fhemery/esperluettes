<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Api\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story enrolment page', function () {

    it('shows the join form, the edit form, the read-only state and the closed state', function () {
        app()->setLocale('fr');
        $alice = alice($this);
        $bob = bob($this);

        // Join form
        $open = createCollaborativeStory($this);
        $this->actingAs($alice)->get($open->url)->assertOk()
            ->assertSee(route('collaborative-story.participants.store', $open->id), false)
            ->assertSee('name="availability"', false)
            ->assertSee(__('collaborative-story::collaborative-story.enrolment.join_button'))
            ->assertDontSee(__('collaborative-story::collaborative-story.enrolment.leave_button'));

        // Edit form with withdrawal
        joinCollaborativeStory($open->id, $alice->id, 'Mes dispos');
        $this->actingAs($alice)->get($open->url)->assertOk()
            ->assertSee(route('collaborative-story.participants.update', $open->id), false)
            ->assertSee(route('collaborative-story.participants.destroy', $open->id), false)
            ->assertSee('Mes dispos')
            ->assertSee(__('collaborative-story::collaborative-story.enrolment.leave_button'))
            ->assertDontSee(__('collaborative-story::collaborative-story.enrolment.join_button'));

        // Closed: read-only for a participant, closed message for others
        $closed = createCollaborativeStory($this, ['name' => 'Fermée'], ['registration_ends_at' => now()->subMinute()]);
        joinCollaborativeStory($closed->id, $alice->id, 'Dispos figées');
        $this->actingAs($alice)->get($closed->url)->assertOk()
            ->assertSee('Dispos figées')
            ->assertSee(__('collaborative-story::collaborative-story.enrolment.read_only'))
            ->assertDontSee('name="availability"', false)
            ->assertDontSee(__('collaborative-story::collaborative-story.enrolment.leave_button'));
        $this->actingAs($bob)->get($closed->url)->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.registration_closed'))
            ->assertDontSee('name="availability"', false)
            ->assertDontSee(__('collaborative-story::collaborative-story.enrolment.join_button'));
    });

    it('a non-confirmed user sees no form', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        $plain = alice($this, roles: [Roles::USER]);

        $this->actingAs($plain)->get($cs->url)->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.enrolment.confirmed_only'))
            ->assertDontSee('name="availability"', false)
            ->assertDontSee(__('collaborative-story::collaborative-story.enrolment.join_button'));
    });

    it('escapes HTML typed in availability', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id, '<script>alert(1)</script> <b>gras</b>');

        $this->actingAs($alice)->get($cs->url)->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<b>gras</b>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);

        $closed = createCollaborativeStory($this, ['name' => 'Fermée'], ['registration_ends_at' => now()->subMinute()]);
        joinCollaborativeStory($closed->id, $alice->id, '<script>alert(2)</script>');
        $this->actingAs($alice)->get($closed->url)->assertOk()
            ->assertDontSee('<script>alert(2)</script>', false)
            ->assertSee('&lt;script&gt;alert(2)&lt;/script&gt;', false);
    });

    it('never shows another participant\'s availability', function (string $window) {
        $cs = createCollaborativeStory(
            $this,
            settings: $window === 'closed' ? ['registration_ends_at' => now()->subMinute()] : [],
        );
        $alice = alice($this);
        $bob = bob($this);
        joinCollaborativeStory($cs->id, $alice->id, 'Dispos Alice');
        joinCollaborativeStory($cs->id, $bob->id, 'DISPOS-SECRETES-DE-BOB');

        $this->actingAs($alice)->get($cs->url)->assertOk()
            ->assertSee('Dispos Alice')
            ->assertDontSee('DISPOS-SECRETES-DE-BOB');
    })->with(['open', 'closed']);
});
