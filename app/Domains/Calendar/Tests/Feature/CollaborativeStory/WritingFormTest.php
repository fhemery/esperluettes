<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Story\Private\Models\Story;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('fr');
});

describe('Writing form on the activity page', function () {

    it('shows the form with the saved text to the plume of the chapter in turn', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Titre sauvé', 'content' => '<p>Texte sauvé.</p>']);

        $html = $this->actingAs($w->alice)->get($w->cs->url)->assertOk()->getContent();

        expect($html)->toContain('data-testid="cs-writing-form"')
            ->toContain('name="content"')->toContain('name="author_note"')
            ->toContain('Titre sauvé')->toContain('Texte sauvé.')
            ->toContain('value="' . plannedChapterDraft($w)->fingerprint . '"')
            ->toContain(e(__('collaborative-story::collaborative-story.writing.form.note_hint', ['max' => 1000 - mb_strlen('Chapitre écrit par Alice.')])));
    });

    it('shows a co-plume the last saved text', function () {
        $w = writingActivity($this);
        $bob = bob($this, ['name' => 'Bob']);
        joinCollaborativeStory($w->cs->id, $bob->id);
        PlannedChapterWriter::query()->create(['planned_chapter_id' => $w->planned->id, 'user_id' => $bob->id]);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Titre Alice', 'content' => '<p>Texte Alice.</p>']);

        $this->actingAs($bob)->get($w->cs->url)->assertOk()
            ->assertSee('data-testid="cs-writing-form"', false)
            ->assertSee('Titre Alice')->assertSee('Texte Alice.', false);
    });

    it('shows neither form nor text to other participants, other plumes and gestionnaires', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Titre secret', 'content' => '<p>Texte secret.</p>']);
        $bob = bob($this);
        joinCollaborativeStory($w->cs->id, $bob->id);
        $carol = carol($this);
        joinCollaborativeStory($w->cs->id, $carol->id);
        planChapter($w->cs, [], [$carol->id]);

        foreach ([$bob, $carol, $w->owner] as $viewer) {
            $this->actingAs($viewer)->get($w->cs->url)->assertOk()
                ->assertDontSee('cs-writing')
                ->assertDontSee('Titre secret')->assertDontSee('Texte secret.', false);
        }
    });

    it('says why writing is closed', function (string $reason, Closure $close) {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Titre sauvé']);
        $close($w, $this);

        $html = $this->actingAs($w->alice)->get($w->cs->url)->assertOk()->getContent();

        expect($html)->toContain('data-testid="cs-writing-closed"')
            ->toContain(e(__('collaborative-story::collaborative-story.writing.refusal.' . $reason)))
            ->not->toContain('data-testid="cs-writing-form"');
    })->with([
        'not active' => ['not_active', fn ($w) => Activity::query()->whereKey($w->cs->id)->update(['active_ends_at' => now()->subMinute()])],
        'no story' => ['no_story', fn ($w) => $w->cs->settings->update(['base_story_id' => null, 'base_story_owner_id' => null])],
        'story deleted' => ['story_unavailable', fn ($w) => Story::query()->whereKey($w->story->id)->first()->delete()],
        'owner not author' => ['owner_not_author', fn ($w, $t) => $w->cs->settings->update(['base_story_owner_id' => bob($t)->id])],
    ]);

    it('shows the saved text without form after the deadline', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Titre sauvé', 'content' => '<p>Texte sauvé.</p>']);
        $w->planned->update(['writing_ends_at' => now()->subMinute()]);

        $html = $this->actingAs($w->alice)->get($w->cs->url)->assertOk()->getContent();

        expect($html)->toContain(e(__('collaborative-story::collaborative-story.writing.refusal.deadline_passed')))
            ->toContain('Titre sauvé')->toContain('Texte sauvé.')
            ->not->toContain('data-testid="cs-writing-form"');
    });

    it('shows both versions after a conflict and carries the new fingerprint', function () {
        $w = writingActivity($this);
        $bob = bob($this, ['name' => 'Bob']);
        joinCollaborativeStory($w->cs->id, $bob->id);
        PlannedChapterWriter::query()->create(['planned_chapter_id' => $w->planned->id, 'user_id' => $bob->id]);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Version un', 'content' => '<p>Un.</p>']);
        $old = plannedChapterDraft($w)->fingerprint;
        saveChapterText($this, $w->cs, $w->planned->id, $bob, ['title' => 'Version Bob', 'content' => '<p>Texte de Bob.</p>', 'base_fingerprint' => $old]);
        $current = plannedChapterDraft($w)->fingerprint;

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Version Alice', 'content' => '<p>Texte d\'Alice.</p>', 'base_fingerprint' => $old])
            ->assertSessionHas('cs_writing_conflict', $w->planned->id);
        $html = $this->actingAs($w->alice)->get($w->cs->url)->assertOk()->getContent();

        expect($html)->toContain('data-testid="cs-writing-conflict"')
            ->toContain('Texte de Bob.')->toContain('Version Alice')
            ->toContain('name="base_fingerprint" value="' . $current . '"')
            ->not->toContain('value="' . $old . '"');
    });

    it('keeps the posted fingerprint after a validation error', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice);
        $old = plannedChapterDraft($w)->fingerprint;
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Autre', 'content' => '<p>Autre.</p>', 'base_fingerprint' => $old]);
        expect(plannedChapterDraft($w)->fingerprint)->not->toBe($old);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => '', 'base_fingerprint' => $old])
            ->assertSessionHasErrors('title');
        $html = $this->actingAs($w->alice)->get($w->cs->url)->assertOk()->getContent();

        expect($html)->toContain('name="base_fingerprint" value="' . $old . '"');
    });

    it('keeps an empty one too', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice);
        expect(plannedChapterDraft($w)->fingerprint)->not->toBe('');

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => '', 'base_fingerprint' => ''])
            ->assertSessionHasErrors('title');
        $html = $this->actingAs($w->alice)->get($w->cs->url)->assertOk()->getContent();

        expect($html)->toContain('name="base_fingerprint" value=""');
    });

    it('gives back the typed text to a plume unassigned meanwhile, sanitised', function () {
        $w = writingActivity($this);
        PlannedChapterWriter::query()->where('planned_chapter_id', $w->planned->id)->delete();

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, [
            'title' => 'Mon titre tapé',
            'content' => '<p>Mon texte tapé.</p><script>alert(1)</script><img src="x" onerror="alert(2)">',
            'author_note' => '<p>Ma note tapée.</p>',
        ])->assertSessionHas('cs_writing_refusal', 'not_assigned');
        $html = $this->actingAs($w->alice)->get($w->cs->url)->assertOk()->getContent();

        expect($html)->toContain('data-testid="cs-typed-text"')
            ->toContain('Mon titre tapé')->toContain('Mon texte tapé.')->toContain('Ma note tapée.')
            ->toContain(e(__('collaborative-story::collaborative-story.writing.refusal.not_assigned')))
            ->not->toContain('<script>alert(1)')->not->toContain('onerror="alert(2)')
            ->not->toContain('cs-writing-form');
    });

    it('shows a message instead of the form for a block document', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Titre sauvé']);
        DB::table('story_chapters')->where('id', $w->planned->fresh()->chapter_id)
            ->update(['content_blocks' => json_encode([['type' => 'paragraph', 'html' => '<p>Bloc</p>']])]);

        $html = $this->actingAs($w->alice)->get($w->cs->url)->assertOk()->getContent();

        expect($html)->toContain(e(__('collaborative-story::collaborative-story.writing.refusal.block_document')))
            ->not->toContain('data-testid="cs-writing-form"');
    });

    it('still answers 404 when a plume opens the draft at its normal address', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice);
        $chapter = DB::table('story_chapters')->where('id', $w->planned->fresh()->chapter_id)->first();

        $this->actingAs($w->alice)
            ->get(route('chapters.show', ['storySlug' => $w->story->slug, 'chapterSlug' => $chapter->slug]))
            ->assertNotFound();
    });
});
