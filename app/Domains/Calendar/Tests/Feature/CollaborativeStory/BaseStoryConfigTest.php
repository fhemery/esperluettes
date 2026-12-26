<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story « Le Jardin » site parameter', function () {

    it('is a site parameter an admin sets and a moderator cannot', function () {
        $garden = alice($this);
        $route = route('config.admin.parameters.update', [
            'domain' => CollaborativeStoryConfigService::CONFIG_DOMAIN,
            'key' => CollaborativeStoryConfigService::GARDEN_PARAMETER,
        ]);

        $this->actingAs(moderator($this))->putJson($route, ['value' => $garden->id]);
        expect(app(CollaborativeStoryConfigService::class)->gardenUserId())->toBeNull();

        $this->actingAs(admin($this))->putJson($route, ['value' => $garden->id])->assertOk();
        expect(app(CollaborativeStoryConfigService::class)->gardenUserId())->toBe($garden->id);
    });

    it('the activity form carries no designation any more', function () {
        $cs = createCollaborativeStory($this);

        $this->actingAs(admin($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertDontSee('target_users[]', false)
            ->assertDontSee('collaborative_story[clear_garden]', false);
    });
});

describe('Collaborative story base story', function () {

    it('a moderator attaches their own story', function () {
        $cs = createCollaborativeStory($this);
        $mod = moderator($this);
        $story = publicStory('Mon histoire', $mod->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => $story->id])
            ->assertSessionHasNoErrors();

        $settings = $cs->settings->fresh();
        expect($settings->base_story_id)->toBe($story->id)
            ->and($settings->base_story_owner_id)->toBe($mod->id);
    });

    it('a moderator attaches a story of « Le Jardin », private or not', function () {
        $garden = alice($this);
        setCollaborativeStoryGarden($garden->id);
        $cs = createCollaborativeStory($this);
        $mod = moderator($this);

        foreach ([publicStory('Publique', $garden->id), privateStory('Privée', $garden->id)] as $story) {
            updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'garden', 'base_story_id' => $story->id])
                ->assertSessionHasNoErrors();

            $settings = $cs->settings->fresh();
            expect($settings->base_story_id)->toBe($story->id)
                ->and($settings->base_story_owner_id)->toBe($garden->id);
        }
    });

    it('a story must match the chosen source', function () {
        $garden = alice($this);
        setCollaborativeStoryGarden($garden->id);
        $cs = createCollaborativeStory($this);
        $mod = moderator($this);
        $own = publicStory('La mienne', $mod->id);
        $gardens = publicStory('Du jardin', $garden->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'garden', 'base_story_id' => $own->id])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);
        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => $gardens->id])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);
        updateCollaborativeStory($this, $cs, $mod, config: ['base_story_id' => $own->id])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);
        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'other', 'base_story_id' => $own->id])
            ->assertSessionHasErrors(['collaborative_story.story_source']);

        expect($cs->settings->fresh()->base_story_id)->toBeNull();
    });

    it('refuses « Le Jardin » as source while it is not defined or deactivated', function () {
        app()->setLocale('fr');
        $garden = alice($this);
        $story = publicStory('Du jardin', $garden->id);
        $cs = createCollaborativeStory($this);

        updateCollaborativeStory($this, $cs, admin($this), config: ['story_source' => 'garden', 'base_story_id' => $story->id])
            ->assertSessionHasErrors(['collaborative_story.base_story_id' => 'Compte officiel du Jardin non défini. Demandez la création à un admin']);

        setCollaborativeStoryGarden($garden->id);
        deactivateUser($garden);
        updateCollaborativeStory($this, $cs, admin($this), config: ['story_source' => 'garden', 'base_story_id' => $story->id])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);

        expect($cs->settings->fresh()->base_story_id)->toBeNull();
    });

    it('a refused story on create leaves no activity behind', function () {
        $story = publicStory('Celle de Bob', bob($this)->id);

        $this->actingAs(moderator($this))
            ->post(route('calendar.admin.activities.store'), collaborativeStoryFormPayload(config: [
                'story_source' => 'own',
                'base_story_id' => $story->id,
            ]))
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);

        expect(Activity::query()->count())->toBe(0)
            ->and(CollaborativeStorySettings::query()->count())->toBe(0);
    });

    it('refuses a story of any other member, for a moderator and for an admin', function () {
        setCollaborativeStoryGarden(alice($this)->id);
        $cs = createCollaborativeStory($this);
        $story = publicStory('Celle de Bob', bob($this)->id);

        foreach ([moderator($this), admin($this)] as $actor) {
            foreach (['own', 'garden'] as $source) {
                updateCollaborativeStory($this, $cs, $actor, config: ['story_source' => $source, 'base_story_id' => $story->id])
                    ->assertSessionHasErrors(['collaborative_story.base_story_id']);
            }
        }

        updateCollaborativeStory($this, $cs, admin($this), config: ['story_source' => 'own', 'base_story_id' => 999999])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);

        expect($cs->settings->fresh()->base_story_id)->toBeNull();
    });

    it('refuses a story the gestionnaire co-authors with another member', function () {
        $cs = createCollaborativeStory($this);
        $mod = moderator($this);
        $story = publicStory('À deux', $mod->id);
        addCollaborator($story->id, bob($this)->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => $story->id])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);

        expect($cs->settings->fresh()->base_story_id)->toBeNull();
    });

    it('accepts a co-authored story when « Le Jardin » is one of its authors', function () {
        $garden = alice($this);
        setCollaborativeStoryGarden($garden->id);
        $cs = createCollaborativeStory($this);
        $story = publicStory('Jardin à deux', $garden->id);
        addCollaborator($story->id, bob($this)->id);

        updateCollaborativeStory($this, $cs, moderator($this), config: ['story_source' => 'garden', 'base_story_id' => $story->id])
            ->assertSessionHasNoErrors();

        expect($cs->settings->fresh()->base_story_owner_id)->toBe($garden->id);
    });

    it('another gestionnaire edits the activity without losing a colleague\'s story', function () {
        $cs = createCollaborativeStory($this);
        $first = moderator($this);
        $story = publicStory('La sienne', $first->id);
        updateCollaborativeStory($this, $cs, $first, config: ['story_source' => 'own', 'base_story_id' => $story->id])
            ->assertSessionHasNoErrors();

        $second = moderator($this, ['name' => 'Second Moderator', 'email' => 'second-mod@example.com']);
        updateCollaborativeStory($this, $cs, $second, config: ['story_source' => 'own', 'base_story_id' => $story->id])
            ->assertSessionHasNoErrors();
        updateCollaborativeStory($this, $cs, $second)->assertSessionHasNoErrors();

        $settings = $cs->settings->fresh();
        expect($settings->base_story_id)->toBe($story->id)
            ->and($settings->base_story_owner_id)->toBe($first->id);
    });

    it('an emptied story field detaches the story, an absent one keeps it', function () {
        $mod = moderator($this);
        $story = publicStory('La mienne', $mod->id);
        $cs = createCollaborativeStory($this, settings: [
            'base_story_id' => $story->id,
            'base_story_owner_id' => $mod->id,
        ]);

        updateCollaborativeStory($this, $cs, $mod)->assertSessionHasNoErrors();
        expect($cs->settings->fresh()->base_story_id)->toBe($story->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['story_source' => 'own', 'base_story_id' => ''])
            ->assertSessionHasNoErrors();
        $settings = $cs->settings->fresh();
        expect($settings->base_story_id)->toBeNull()
            ->and($settings->base_story_owner_id)->toBeNull();
    });
});

describe('Collaborative story config panel', function () {

    it('offers « Le Jardin » and own stories as two sources, and no other member\'s story', function () {
        app()->setLocale('fr');
        $garden = alice($this, ['name' => 'Le Jardin']);
        setCollaborativeStoryGarden($garden->id);
        $cs = createCollaborativeStory($this);
        $mod = moderator($this);
        publicStory('Histoire du modo', $mod->id);
        publicStory('Histoire du jardin', $garden->id);
        publicStory('Histoire de Bob', bob($this)->id);
        $shared = publicStory('Histoire partagée', $mod->id);
        addCollaborator($shared->id, carol($this)->id);

        $this->actingAs($mod)
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('name="collaborative_story[story_source]" value="garden"', false)
            ->assertSee('name="collaborative_story[story_source]" value="own"', false)
            ->assertSee('« Le Jardin » (Le Jardin)')
            ->assertSee('Une de mes histoires')
            ->assertSee('id="cs_base_story_garden"', false)
            ->assertSee('id="cs_base_story_own"', false)
            ->assertSee('Histoire du modo')
            ->assertSee('Histoire du jardin')
            ->assertDontSee('Histoire de Bob')
            ->assertDontSee('Histoire partagée')
            ->assertDontSee('Compte officiel du Jardin non défini');
    });

    it('says « Le Jardin » is not defined and offers own stories only', function () {
        app()->setLocale('fr');
        $cs = createCollaborativeStory($this);
        $mod = moderator($this);
        publicStory('Histoire du modo', $mod->id);

        $this->actingAs($mod)
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('Compte officiel du Jardin non défini. Demandez la création à un admin')
            ->assertDontSee('id="cs_base_story_garden"', false)
            ->assertSee('id="cs_base_story_own"', false)
            ->assertSee('Histoire du modo');
    });

    it('the panel warns about a private story and about a deleted one', function () {
        app()->setLocale('fr');
        $garden = alice($this);
        $story = privateStory('Secrète', $garden->id);
        // « Le Jardin » is no longer defined: a gestionnaire who could not pick it
        // still sees it selected, by title.
        $cs = createCollaborativeStory($this, settings: [
            'base_story_id' => $story->id,
            'base_story_owner_id' => $garden->id,
        ]);
        $mod = moderator($this);

        $this->actingAs($mod)
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('Secrète')
            ->assertSee(__('collaborative-story::collaborative-story.config.base_story_private'))
            ->assertDontSee(__('collaborative-story::collaborative-story.config.base_story_deleted'));

        $story->delete();

        $this->actingAs($mod)
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee(__('collaborative-story::collaborative-story.config.base_story_deleted'));
    });
});
