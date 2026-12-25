<?php

declare(strict_types=1);

use App\Domains\Shared\Contracts\ProfilePublicApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story participant list', function () {

    it('a moderator and an admin see pseudonyms and availability on the edit page', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        $zoe = alice($this);
        $abel = bob($this);
        joinCollaborativeStory($cs->id, $zoe->id, 'Le week-end seulement');
        joinCollaborativeStory($cs->id, $abel->id, 'Tous les soirs');

        foreach ([moderator($this), admin($this)] as $actor) {
            $this->actingAs($actor)
                ->get(route('calendar.admin.activities.edit', $cs->activity))
                ->assertOk()
                ->assertSee('cs-participants', false)
                ->assertSeeInOrder([$zoe->name, 'Le week-end seulement', $abel->name, 'Tous les soirs'], false);
        }
    });

    it('the list has an empty state', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.config.participants_empty'));
    });

    it('is not shown on the create page', function () {
        app()->setLocale('fr');

        $this->actingAs(moderator($this))
            ->get(route('calendar.admin.activities.create'))
            ->assertOk()
            ->assertDontSee('data-testid="cs-participants"', false);
    });

    it('availability is escaped', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        joinCollaborativeStory($cs->id, alice($this)->id, '<script>alert(1)</script> <b>gras</b>');

        $this->actingAs(admin($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertDontSee('<b>gras</b>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    });

    it('costs one profile lookup whatever the length of the list', function () {
        $cs = createCollaborativeStory($this);
        foreach (range(1, 5) as $i) {
            joinCollaborativeStory($cs->id, alice($this, ['name' => "membre{$i}", 'email' => "m{$i}@example.test"])->id);
        }
        $admin = admin($this);

        $real = app(ProfilePublicApi::class);
        $spy = Mockery::mock(ProfilePublicApi::class);
        $spy->shouldReceive('getPublicProfiles')->once()->andReturnUsing(fn (array $ids) => $real->getPublicProfiles($ids));
        $spy->shouldReceive('getPublicProfile')->andReturnUsing(fn ($id) => $real->getPublicProfile($id));
        $this->app->instance(ProfilePublicApi::class, $spy);

        $this->actingAs($admin)
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk();
    });

    it('a confirmed member cannot reach the edit page', function () {
        $cs = createCollaborativeStory($this);
        joinCollaborativeStory($cs->id, bob($this)->id, 'Dispos privées de Bob');

        $response = $this->actingAs(alice($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity));

        expect($response->status())->toBeIn([302, 403, 404]);
        $response->assertDontSee('Dispos privées de Bob');
    });
});
