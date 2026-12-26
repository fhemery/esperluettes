<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story base story lock', function () {

    it('changes the story while nothing was written', function () {
        $mod = moderator($this);
        $first = publicStory('Première', $mod->id);
        $second = publicStory('Seconde', $mod->id);
        $cs = createCollaborativeStory($this, [], ['base_story_id' => $first->id, 'base_story_owner_id' => $mod->id]);

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => $second->id])
            ->assertSessionHasNoErrors();
        expect($cs->settings->fresh()->base_story_id)->toBe($second->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['base_story_id' => null])->assertSessionHasNoErrors();
        expect($cs->settings->fresh()->base_story_id)->toBeNull();
    });

    it('refuses to change or detach the story once a text was saved, even by a forged request', function () {
        $mod = moderator($this);
        $first = publicStory('Première', $mod->id);
        $second = publicStory('Seconde', $mod->id);
        $cs = createCollaborativeStory($this, [], [
            'base_story_id' => $first->id,
            'base_story_owner_id' => $mod->id,
            'writing_started_at' => now()->subHour(),
        ]);
        $before = activityAndSettingsRows($cs->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => $second->id], extra: ['name' => 'Autre nom'])
            ->assertSessionHasErrors('collaborative_story.base_story_id');
        updateCollaborativeStory($this, $cs, $mod, config: ['base_story_id' => null])
            ->assertSessionHasErrors('collaborative_story.base_story_id');

        expect(session('errors')->first('collaborative_story.base_story_id'))->toContain('base_story_locked')
            ->and(activityAndSettingsRows($cs->id))->toEqual($before);

        // The same story, or no story field at all, is no change.
        updateCollaborativeStory($this, $cs, $mod, config: ['base_story_id' => $first->id])->assertSessionHasNoErrors();
        updateCollaborativeStory($this, $cs, $mod)->assertSessionHasNoErrors();
        expect($cs->settings->fresh()->base_story_id)->toBe($first->id);
    });

    it('keeps the lock when the story is deleted', function () {
        $mod = moderator($this);
        $first = publicStory('Première', $mod->id);
        $second = publicStory('Seconde', $mod->id);
        $cs = createCollaborativeStory($this, [], [
            'base_story_id' => $first->id,
            'base_story_owner_id' => $mod->id,
            'writing_started_at' => now()->subHour(),
        ]);
        $first->delete();

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => $second->id])
            ->assertSessionHasErrors('collaborative_story.base_story_id');

        expect($cs->settings->fresh()->base_story_id)->toBe($first->id);
    });

    it('replaces the story field with the reason on the edit page', function () {
        $mod = moderator($this);
        $first = publicStory('Première', $mod->id);
        $cs = createCollaborativeStory($this, [], [
            'base_story_id' => $first->id,
            'base_story_owner_id' => $mod->id,
            'writing_started_at' => now()->subHour(),
        ]);

        $this->actingAs($mod)->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('Première')
            ->assertSee('base_story_locked')
            ->assertDontSee('collaborative_story[base_story_id]', false)
            ->assertDontSee('collaborative_story[story_source]', false);
    });
});
