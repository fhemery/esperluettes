<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story activity page', function () {

    it('the page opens for a confirmed member and shows the deadline', function () {
        // The test locale carries no translations: render in French to read real text.
        app()->setLocale('fr');
        $deadline = now()->addDays(3)->setTime(18, 30);
        $cs = createCollaborativeStory($this, settings: ['registration_ends_at' => $deadline]);

        $this->actingAs(alice($this))
            ->get($cs->url)
            ->assertOk()
            ->assertSee(trans('collaborative-story::collaborative-story.registration_open_until', [
                'date' => $deadline->copy()->locale('fr')->isoFormat('LLL'),
            ]));
    });

    it('says sign-up is closed once the deadline has passed', function () {
        $cs = createCollaborativeStory($this, settings: ['registration_ends_at' => now()->subHour()]);

        $this->actingAs(alice($this))
            ->get($cs->url)
            ->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.registration_closed'));
    });

    it('links a readable story', function () {
        app()->setLocale('fr');
        $owner = bob($this);
        $story = publicStory('La Grande Forêt', $owner->id);
        $cs = createCollaborativeStory($this, settings: ['base_story_id' => $story->id, 'base_story_owner_id' => $owner->id]);

        $this->actingAs(alice($this))
            ->get($cs->url)
            ->assertOk()
            ->assertSee('La Grande Forêt')
            ->assertSee(route('stories.show', ['slug' => $story->slug]), false);
    });

    it('a private story shows as to be announced, without its title', function () {
        app()->setLocale('fr');
        $owner = bob($this);
        $story = privateStory('Titre Secret Absolu', $owner->id);
        $cs = createCollaborativeStory($this, settings: ['base_story_id' => $story->id, 'base_story_owner_id' => $owner->id]);

        $this->actingAs(alice($this))
            ->get($cs->url)
            ->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.story.to_be_announced'))
            ->assertDontSee('Titre Secret Absolu')
            ->assertDontSee($story->slug);
    });

    it('a deleted story shows as no longer available and sign-up still works', function () {
        app()->setLocale('fr');
        $owner = bob($this);
        $story = publicStory('Histoire Disparue', $owner->id);
        $cs = createCollaborativeStory($this, settings: ['base_story_id' => $story->id, 'base_story_owner_id' => $owner->id]);
        $story->delete();
        $alice = alice($this);

        $this->actingAs($alice)
            ->get($cs->url)
            ->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.story.unavailable'))
            ->assertDontSee('Histoire Disparue')
            ->assertSee(route('collaborative-story.participants.store', $cs->id), false);

        $this->actingAs($alice)
            ->post(route('collaborative-story.participants.store', $cs->id), ['availability' => 'Le soir'])
            ->assertRedirect();
        expect(collaborativeStoryParticipantRow($cs->id, $alice->id))->not->toBeNull();
    });

    it('an activity without a story shows as to be announced', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);

        $this->actingAs(alice($this))
            ->get($cs->url)
            ->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.story.to_be_announced'));
    });
});
