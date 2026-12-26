<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** A story of a moderator, already the base story of an unfinished activity. */
function storyUsedByAnotherActivity(TestCase $t, $mod, array $otherOverrides = []): array
{
    $story = publicStory('Mon histoire', $mod->id);
    $other = createCollaborativeStory($t, array_merge(['name' => 'Autre activité'], $otherOverrides), [
        'base_story_id' => $story->id,
        'base_story_owner_id' => $mod->id,
    ]);

    return [$story, $other];
}

describe('One story, one unfinished activity', function () {

    it('refuses a story used by another unfinished activity and saves nothing', function () {
        $mod = moderator($this);
        [$story] = storyUsedByAnotherActivity($this, $mod);
        $cs = createCollaborativeStory($this);
        $before = activityAndSettingsRows($cs->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => $story->id], extra: ['name' => 'Nouveau nom'])
            ->assertSessionHasErrors('collaborative_story.base_story_id');

        expect(session('errors')->first('collaborative_story.base_story_id'))->toContain('story_shared')
            ->and(activityAndSettingsRows($cs->id))->toEqual($before);
    });

    it('counts drafts and activities without end as unfinished', function () {
        $mod = moderator($this);
        $service = app(CollaborativeStoryConfigService::class);

        [$story, $other] = storyUsedByAnotherActivity($this, $mod, [
            'preview_starts_at' => now()->addDays(5),
            'active_starts_at' => null,
            'active_ends_at' => null,
        ]);

        expect($service->otherActivityUsing($story->id, 0)?->id)->toBe($other->id)
            ->and($service->otherActivityUsing($story->id, $other->id))->toBeNull();
    });

    it('accepts a story whose other activity is finished or archived', function () {
        $mod = moderator($this);
        [$story, $other] = storyUsedByAnotherActivity($this, $mod, [
            'preview_starts_at' => now()->subDays(20),
            'active_starts_at' => now()->subDays(15),
            'active_ends_at' => now()->subDay(),
        ]);
        $archived = createCollaborativeStory($this, ['archived_at' => now()->subHour(), 'active_ends_at' => now()->subHours(2), 'active_starts_at' => now()->subDays(3), 'preview_starts_at' => now()->subDays(5)], ['base_story_id' => $story->id]);
        $cs = createCollaborativeStory($this);

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => $story->id])
            ->assertSessionHasNoErrors();

        expect($cs->settings->fresh()->base_story_id)->toBe($story->id);
    });

    it('refuses to reopen a finished activity whose story is used elsewhere', function () {
        $mod = moderator($this);
        $story = publicStory('Mon histoire', $mod->id);
        $finished = createCollaborativeStory($this, [
            'preview_starts_at' => now()->subDays(20),
            'active_starts_at' => now()->subDays(15),
            'active_ends_at' => now()->subDay(),
        ], ['base_story_id' => $story->id, 'base_story_owner_id' => $mod->id]);
        createCollaborativeStory($this, ['name' => 'Autre activité'], ['base_story_id' => $story->id, 'base_story_owner_id' => $mod->id]);
        $before = activityAndSettingsRows($finished->id);

        updateCollaborativeStory($this, $finished, $mod, extra: ['active_ends_at' => now()->addDays(5)->format('Y-m-d\TH:i')])
            ->assertSessionHasErrors('active_ends_at');

        expect(activityAndSettingsRows($finished->id))->toEqual($before);
    });

    it('still saves two activities that already share a story, and warns on both', function () {
        $mod = moderator($this);
        $story = publicStory('Mon histoire', $mod->id);
        $a = createCollaborativeStory($this, ['name' => 'Activité A'], ['base_story_id' => $story->id, 'base_story_owner_id' => $mod->id]);
        $b = createCollaborativeStory($this, ['name' => 'Activité B'], ['base_story_id' => $story->id, 'base_story_owner_id' => $mod->id]);

        updateCollaborativeStory($this, $a, $mod, extra: ['name' => 'Activité A bis'])->assertSessionHasNoErrors();
        expect($a->activity->fresh()->name)->toBe('Activité A bis');

        $this->actingAs($mod)->get(route('calendar.admin.activities.edit', $a->activity))
            ->assertOk()->assertSee('cs-story-shared', false);
        $this->actingAs($mod)->get(route('calendar.admin.activities.edit', $b->activity))
            ->assertOk()->assertSee('cs-story-shared', false);
    });

    it('refuses to save a planning while the story is shared', function () {
        $mod = moderator($this);
        $story = publicStory('Mon histoire', $mod->id);
        $a = createCollaborativeStory($this, [], ['base_story_id' => $story->id, 'base_story_owner_id' => $mod->id]);
        createCollaborativeStory($this, [], ['base_story_id' => $story->id, 'base_story_owner_id' => $mod->id]);
        $before = planningSnapshot($a->id);

        $errors = planningRefusal($a, ['new-1' => planningRow(now()->addDays(8), now()->addDays(9))]);

        expect($errors)->toHaveKey('planning')
            ->and(planningSnapshot($a->id))->toEqual($before);
    });

    it('accepts a story that already has chapters', function () {
        $mod = moderator($this);
        $story = publicStory('Mon histoire', $mod->id);
        createPublishedChapter($this, $story, $mod);
        createUnpublishedChapter($this, $story, $mod);
        $cs = createCollaborativeStory($this);

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => $story->id])
            ->assertSessionHasNoErrors();

        expect($cs->settings->fresh()->base_story_id)->toBe($story->id);
    });
});
