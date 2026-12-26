<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Api\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Planning on the activity page', function () {

    it('shows the whole planning to a participant', function () {
        app()->setLocale('fr');
        $cs = activeCollaborativeStory($this);
        $alice = alice($this, ['name' => 'Alice']);
        $bob = bob($this, ['name' => 'Bob']);
        joinCollaborativeStory($cs->id, $alice->id);
        joinCollaborativeStory($cs->id, $bob->id);
        planChapter($cs, [], [$alice->id]);
        planChapter($cs, [], [$bob->id]);
        planChapter($cs);

        $html = $this->actingAs($alice)->get($cs->url)->assertOk()->getContent();

        expect(substr_count($html, 'data-testid="cs-plan-row"'))->toBe(3);
        expect($html)->toContain('Alice')->toContain('Bob')
            ->toContain('Chapitre 1')->toContain('Chapitre 3')
            ->toContain('Publication prévue')
            ->toContain(e(__('collaborative-story::collaborative-story.planning.form.indicative')))
            ->toContain('En cours d&#039;écriture')
            ->toContain('À venir')
            ->toContain('À attribuer');
        // Only the viewer's own chapter stands out.
        expect(substr_count($html, 'data-mine="1"'))->toBe(1);
    });

    it('shows nothing of the planning to a confirmed member who is not a participant', function () {
        $cs = activeCollaborativeStory($this);
        $bob = bob($this);
        joinCollaborativeStory($cs->id, $bob->id);
        planChapter($cs, [], [$bob->id]);

        $this->actingAs(alice($this))->get($cs->url)->assertOk()
            ->assertDontSee('cs-planning')
            ->assertDontSee('cs-plan-row');
    });

    it('shows nothing of the planning to a participant who lost the confirmed role', function () {
        $cs = activeCollaborativeStory($this);
        $user = alice($this, roles: [Roles::USER]);
        joinCollaborativeStory($cs->id, $user->id);
        planChapter($cs, [], [$user->id]);

        $this->actingAs($user)->get($cs->url)->assertOk()
            ->assertDontSee('cs-planning')
            ->assertDontSee('cs-plan-row');
    });

    it('shows the planning to a gestionnaire who is not a participant', function () {
        $cs = activeCollaborativeStory($this);
        planChapter($cs);

        foreach ([moderator($this), admin($this), techAdmin($this)] as $manager) {
            $this->actingAs($manager)->get($cs->url)->assertOk()->assertSee('cs-plan-row');
        }
    });

    it('never sends a draft title, slug or text to a participant or to a plume of another chapter', function () {
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        $bob = bob($this);
        joinCollaborativeStory($cs->id, $alice->id);
        joinCollaborativeStory($cs->id, $bob->id);
        $draft = plannedDraft($this, $cs, [$alice->id]);
        $draft->chapter->update(['title' => 'Zorglub secret', 'content' => '<p>Zorglubtexte confidentiel</p>', 'author_note' => '<p>Zorglubnote</p>']);
        $slug = (string) DB::table('story_chapters')->where('id', $draft->chapter->id)->value('slug');

        // The plume of that very chapter, a plume of another chapter, a plain participant.
        planChapter($cs, [], [$bob->id]);
        foreach ([$alice, $bob] as $viewer) {
            $html = $this->actingAs($viewer)->get($cs->url)->assertOk()->getContent();
            expect(strtolower($html))->not->toContain('zorglub')
                ->and($html)->not->toContain($slug)
                ->and($html)->not->toContain('cs-plan-draft-link');
        }
    });

    it('links a published chapter only for a viewer who may read the story', function () {
        $owner = bob($this);
        $story = publicStory('La Grande Forêt', $owner->id);
        $chapter = createPublishedChapter($this, $story, $owner, ['title' => 'Premier souffle']);
        $cs = activeCollaborativeStory($this);
        $cs->settings->update(['base_story_id' => $story->id, 'base_story_owner_id' => $owner->id]);
        planChapter($cs, ['chapter_id' => $chapter->id, 'published_at' => now()->subHour()]);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);
        $link = route('chapters.show', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]);

        $this->actingAs($alice)->get($cs->url)->assertOk()
            ->assertSee('Premier souffle')->assertSee($link, false);

        // The same story, now private: the title and the link do not reach the participant.
        $story->update(['visibility' => 'private']);
        $this->actingAs($alice)->get($cs->url)->assertOk()
            ->assertDontSee('Premier souffle')->assertDontSee($link, false)->assertSee('cs-plan-row');
    });

    it('hides the title of a withdrawn chapter', function () {
        app()->setLocale('fr');
        $owner = bob($this);
        $story = publicStory('La Grande Forêt', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner, ['title' => 'Titre retiré']);
        $cs = activeCollaborativeStory($this);
        $cs->settings->update(['base_story_id' => $story->id, 'base_story_owner_id' => $owner->id]);
        planChapter($cs, ['chapter_id' => $chapter->id, 'published_at' => now()->subDay()]);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);

        $this->actingAs($alice)->get($cs->url)->assertOk()
            ->assertSee('Dépublié')->assertDontSee('Titre retiré');
    });

    it('shows « sans plume » to gestionnaires and « À attribuer » to participants', function () {
        app()->setLocale('fr');
        $cs = activeCollaborativeStory($this);
        planChapter($cs);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);

        $this->actingAs($alice)->get($cs->url)->assertOk()
            ->assertSee('À attribuer')->assertDontSee('sans plume');
        $this->actingAs(moderator($this))->get($cs->url)->assertOk()
            ->assertSee('sans plume')->assertSee('À attribuer');
    });

    it('gives a gestionnaire the link to the draft of a written chapter, and no one else', function () {
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);
        $draft = plannedDraft($this, $cs, [$alice->id]);
        $cs->settings->update(['base_story_id' => $draft->story->id, 'base_story_owner_id' => $draft->author->id]);
        $link = route('chapters.show', ['storySlug' => $draft->story->slug, 'chapterSlug' => $draft->chapter->slug]);

        $this->actingAs(admin($this))->get($cs->url)->assertOk()->assertSee($link, false);
        $this->actingAs($alice)->get($cs->url)->assertOk()->assertDontSee($link, false);
    });

    it('says when no planning exists, with the edit link for gestionnaires only', function () {
        app()->setLocale('fr');
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);
        $edit = route('calendar.admin.activities.edit', $cs->id);

        $this->actingAs($alice)->get($cs->url)->assertOk()
            ->assertSee('Le planning n&#039;est pas encore établi.', false)
            ->assertDontSee($edit, false);
        $this->actingAs(admin($this))->get($cs->url)->assertOk()
            ->assertSee('Le planning n&#039;est pas encore établi.', false)
            ->assertSee($edit, false);
    });

    it('loads profiles and chapters in one query each', function () {
        $queries = function (int $chapters): int {
            $cs = activeCollaborativeStory($this);
            $alice = alice($this, ['email' => 'a' . $chapters . '@example.com', 'name' => 'Alice' . $chapters]);
            joinCollaborativeStory($cs->id, $alice->id);
            for ($i = 0; $i < $chapters; $i++) {
                plannedDraft($this, $cs, [$alice->id]);
            }
            $this->actingAs($alice);
            $this->get($cs->url); // warm caches
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->get($cs->url)->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };

        expect($queries(6))->toBe($queries(2));
    });

    it('warns a member who leaves with an unpublished chapter', function () {
        app()->setLocale('fr');
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);
        $this->actingAs($alice);

        $without = $this->get($cs->url)->getContent();
        expect($without)->not->toContain(__('collaborative-story::collaborative-story.enrolment.leave_confirm_chapters'));

        planChapter($cs, [], [$alice->id]);
        $this->get($cs->url)->assertOk()
            ->assertSee(e(__('collaborative-story::collaborative-story.enrolment.leave_confirm_chapters')), false);
    });
});
