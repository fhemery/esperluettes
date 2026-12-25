<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story « Le Jardin » designation', function () {

    it('an admin designates an account and a tech-admin changes it', function () {
        $cs = createCollaborativeStory($this);
        $garden = alice($this);
        $other = bob($this);

        updateCollaborativeStory($this, $cs, admin($this), extra: ['target_users' => [$garden->id]])
            ->assertSessionHasNoErrors();
        expect($cs->settings->fresh()->garden_user_id)->toBe($garden->id);

        updateCollaborativeStory($this, $cs, techAdmin($this), extra: ['target_users' => [$other->id]])
            ->assertSessionHasNoErrors();
        expect($cs->settings->fresh()->garden_user_id)->toBe($other->id);
    });

    it('a moderator cannot set, change or remove the designation', function () {
        $cs = createCollaborativeStory($this);
        $mod = moderator($this);
        $garden = alice($this);
        $other = bob($this);

        updateCollaborativeStory($this, $cs, $mod, extra: ['target_users' => [$garden->id]])
            ->assertSessionHasErrors(['target_users']);
        expect($cs->settings->fresh()->garden_user_id)->toBeNull();

        $cs->settings->update(['garden_user_id' => $garden->id]);

        updateCollaborativeStory($this, $cs, $mod, extra: ['target_users' => [$other->id]])
            ->assertSessionHasErrors(['target_users']);
        expect($cs->settings->fresh()->garden_user_id)->toBe($garden->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['clear_garden' => '1'])
            ->assertSessionHasErrors(['target_users']);
        expect($cs->settings->fresh()->garden_user_id)->toBe($garden->id);
    });

    it('a refused designation on create leaves no activity behind', function () {
        $garden = alice($this);

        $this->actingAs(moderator($this))
            ->post(route('calendar.admin.activities.store'), collaborativeStoryFormPayload(overrides: [
                'target_users' => [$garden->id],
            ]))
            ->assertSessionHasErrors(['target_users']);

        expect(Activity::query()->count())->toBe(0)
            ->and(CollaborativeStorySettings::query()->count())->toBe(0);
    });

    it('refuses two accounts, an unknown account and a deactivated account', function () {
        $cs = createCollaborativeStory($this);
        $admin = admin($this);
        $a = alice($this);
        $b = bob($this);

        updateCollaborativeStory($this, $cs, $admin, extra: ['target_users' => [$a->id, $b->id]])
            ->assertSessionHasErrors(['target_users']);
        updateCollaborativeStory($this, $cs, $admin, extra: ['target_users' => [999999]])
            ->assertSessionHasErrors(['target_users']);

        deactivateUser($b);
        updateCollaborativeStory($this, $cs, $admin, extra: ['target_users' => [$b->id]])
            ->assertSessionHasErrors(['target_users']);

        expect($cs->settings->fresh()->garden_user_id)->toBeNull();
    });

    it('saving with nothing picked keeps the designation', function () {
        $garden = alice($this);
        $cs = createCollaborativeStory($this, settings: ['garden_user_id' => $garden->id]);

        updateCollaborativeStory($this, $cs, admin($this))->assertSessionHasNoErrors();
        updateCollaborativeStory($this, $cs, moderator($this))->assertSessionHasNoErrors();

        expect($cs->settings->fresh()->garden_user_id)->toBe($garden->id);
    });
});

describe('Collaborative story base story', function () {

    it('a moderator attaches their own story', function () {
        $cs = createCollaborativeStory($this);
        $mod = moderator($this);
        $story = publicStory('Mon histoire', $mod->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['base_story_id' => $story->id])
            ->assertSessionHasNoErrors();

        $settings = $cs->settings->fresh();
        expect($settings->base_story_id)->toBe($story->id)
            ->and($settings->base_story_owner_id)->toBe($mod->id);
    });

    it('a moderator attaches a story of the designated account, private or not', function () {
        $garden = alice($this);
        $cs = createCollaborativeStory($this, settings: ['garden_user_id' => $garden->id]);
        $mod = moderator($this);

        foreach ([publicStory('Publique', $garden->id), privateStory('Privée', $garden->id)] as $story) {
            updateCollaborativeStory($this, $cs, $mod, config: ['base_story_id' => $story->id])
                ->assertSessionHasNoErrors();

            $settings = $cs->settings->fresh();
            expect($settings->base_story_id)->toBe($story->id)
                ->and($settings->base_story_owner_id)->toBe($garden->id);
        }
    });

    it('refuses a story of any other member, for a moderator and for an admin', function () {
        $garden = alice($this);
        $cs = createCollaborativeStory($this, settings: ['garden_user_id' => $garden->id]);
        $story = publicStory('Celle de Bob', bob($this)->id);

        foreach ([moderator($this), admin($this)] as $actor) {
            updateCollaborativeStory($this, $cs, $actor, config: ['base_story_id' => $story->id])
                ->assertSessionHasErrors(['collaborative_story.base_story_id']);
        }

        updateCollaborativeStory($this, $cs, admin($this), config: ['base_story_id' => 999999])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);

        expect($cs->settings->fresh()->base_story_id)->toBeNull();
    });

    it('refuses a story the gestionnaire co-authors with another member', function () {
        $cs = createCollaborativeStory($this);
        $mod = moderator($this);
        $story = publicStory('À deux', $mod->id);
        addCollaborator($story->id, bob($this)->id);

        updateCollaborativeStory($this, $cs, $mod, config: ['base_story_id' => $story->id])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);

        expect($cs->settings->fresh()->base_story_id)->toBeNull();
    });

    it('accepts a co-authored story when the designated account is one of its authors', function () {
        $garden = alice($this);
        $cs = createCollaborativeStory($this, settings: ['garden_user_id' => $garden->id]);
        $story = publicStory('Jardin à deux', $garden->id);
        addCollaborator($story->id, bob($this)->id);

        updateCollaborativeStory($this, $cs, moderator($this), config: ['base_story_id' => $story->id])
            ->assertSessionHasNoErrors();

        expect($cs->settings->fresh()->base_story_owner_id)->toBe($garden->id);
    });

    it('another gestionnaire edits the activity without losing a colleague\'s story', function () {
        $cs = createCollaborativeStory($this);
        $first = moderator($this);
        $story = publicStory('La sienne', $first->id);
        updateCollaborativeStory($this, $cs, $first, config: ['base_story_id' => $story->id])
            ->assertSessionHasNoErrors();

        $second = moderator($this, ['name' => 'Second Moderator', 'email' => 'second-mod@example.com']);
        updateCollaborativeStory($this, $cs, $second, config: ['base_story_id' => $story->id])
            ->assertSessionHasNoErrors();
        updateCollaborativeStory($this, $cs, $second)->assertSessionHasNoErrors();

        $settings = $cs->settings->fresh();
        expect($settings->base_story_id)->toBe($story->id)
            ->and($settings->base_story_owner_id)->toBe($first->id);
    });

    it('removing or changing the designation is refused while the story depends on it', function () {
        $garden = alice($this);
        $story = publicStory('Du jardin', $garden->id);
        $cs = createCollaborativeStory($this, settings: [
            'garden_user_id' => $garden->id,
            'base_story_id' => $story->id,
            'base_story_owner_id' => $garden->id,
        ]);
        $admin = admin($this);

        updateCollaborativeStory($this, $cs, $admin, config: ['clear_garden' => '1'])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);
        updateCollaborativeStory($this, $cs, $admin, extra: ['target_users' => [bob($this)->id]])
            ->assertSessionHasErrors(['collaborative_story.base_story_id']);

        $settings = $cs->settings->fresh();
        expect($settings->garden_user_id)->toBe($garden->id)
            ->and($settings->base_story_id)->toBe($story->id)
            ->and($settings->base_story_owner_id)->toBe($garden->id);
    });

    it('changing designation and story in one save is accepted', function () {
        $garden = alice($this);
        $old = publicStory('Ancienne', $garden->id);
        $cs = createCollaborativeStory($this, settings: [
            'garden_user_id' => $garden->id,
            'base_story_id' => $old->id,
            'base_story_owner_id' => $garden->id,
        ]);
        $newGarden = bob($this);
        $new = publicStory('Nouvelle', $newGarden->id);

        updateCollaborativeStory($this, $cs, admin($this),
            config: ['base_story_id' => $new->id],
            extra: ['target_users' => [$newGarden->id]],
        )->assertSessionHasNoErrors();

        $settings = $cs->settings->fresh();
        expect($settings->garden_user_id)->toBe($newGarden->id)
            ->and($settings->base_story_id)->toBe($new->id)
            ->and($settings->base_story_owner_id)->toBe($newGarden->id);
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

        updateCollaborativeStory($this, $cs, $mod, config: ['base_story_id' => ''])->assertSessionHasNoErrors();
        $settings = $cs->settings->fresh();
        expect($settings->base_story_id)->toBeNull()
            ->and($settings->base_story_owner_id)->toBeNull();
    });
});

describe('Collaborative story config panel', function () {

    it('the panel offers no other member\'s story and shows no picker to a moderator', function () {
        app()->setLocale('fr');
        $garden = alice($this, ['name' => 'Le Jardin']);
        $cs = createCollaborativeStory($this, settings: ['garden_user_id' => $garden->id]);
        $mod = moderator($this);
        publicStory('Histoire du modo', $mod->id);
        publicStory('Histoire du jardin', $garden->id);
        publicStory('Histoire de Bob', bob($this)->id);
        $shared = publicStory('Histoire partagée', $mod->id);
        addCollaborator($shared->id, carol($this)->id);

        $this->actingAs($mod)
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('collaborative_story[base_story_id]', false)
            ->assertSee('Histoire du modo')
            ->assertSee('Histoire du jardin')
            ->assertDontSee('Histoire de Bob')
            ->assertDontSee('Histoire partagée')
            ->assertDontSee('target_users[]', false)
            ->assertDontSee('collaborative_story[clear_garden]', false);

        $this->actingAs(admin($this))
            ->get(route('calendar.admin.activities.edit', $cs->activity))
            ->assertOk()
            ->assertSee('target_users[]', false)
            ->assertSee('collaborative_story[clear_garden]', false);
    });

    it('the panel warns about a private story and about a deleted one', function () {
        app()->setLocale('fr');
        $garden = alice($this);
        $story = privateStory('Secrète', $garden->id);
        // No designation any more: a gestionnaire who could not pick it still
        // sees it selected, by title.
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
