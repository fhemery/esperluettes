<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Private\Models\Story;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('fr');
});

describe('Writing endpoint', function () {

    it('creates the draft at the end of the story on the first save and locks the base story', function () {
        $w = writingActivity($this);
        $existing = Chapter::query()->where('story_id', $w->story->id)->firstOrFail();
        [, $credits] = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)
            ->assertRedirect($w->cs->url)
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('cs_writing_refusal');

        $chapterId = $w->planned->fresh()->chapter_id;
        $chapter = Chapter::query()->findOrFail($chapterId);
        expect($chapter->story_id)->toBe($w->story->id)
            ->and($chapter->title)->toBe('Mon chapitre')
            ->and($chapter->content)->toBe('<p>Il était une fois.</p>')
            ->and($chapter->status)->not->toBe(Chapter::STATUS_PUBLISHED)
            ->and($chapter->sort_order)->toBeGreaterThan($existing->sort_order)
            ->and($w->cs->settings->fresh()->writing_started_at)->not->toBeNull();
        expect(storySnapshot($w->story->id)[1])->toEqual($credits);
    });

    it('updates the same draft on the next save, without credit', function () {
        $w = writingActivity($this);
        setUserCredits($w->owner->id, 0);
        setUserCredits($w->alice->id, 0);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();
        $started = $w->cs->settings->fresh()->writing_started_at;
        [, $credits] = storySnapshot($w->story->id);
        $count = Chapter::query()->where('story_id', $w->story->id)->count();

        $this->travel(5)->minutes();
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, [
            'title' => 'Nouveau titre',
            'content' => '<p>Suite.</p>',
            'base_fingerprint' => plannedChapterDraft($w)->fingerprint,
        ])->assertRedirect($w->cs->url)->assertSessionHasNoErrors()->assertSessionMissing('cs_writing_conflict');

        expect(Chapter::query()->where('story_id', $w->story->id)->count())->toBe($count)
            ->and(plannedChapterDraft($w)->title)->toBe('Nouveau titre')
            ->and(plannedChapterDraft($w)->content)->toBe('<p>Suite.</p>')
            ->and($w->cs->settings->fresh()->writing_started_at->equalTo($started))->toBeTrue()
            ->and(storySnapshot($w->story->id)[1])->toEqual($credits);
    });

    it('takes the activity lock as the first query of the save', function () {
        $w = writingActivity($this);
        $queries = firstTransactionQueries();

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();

        expect($queries())->not->toBeEmpty()
            ->and($queries()[0])->toContain('calendar_activities');
    });

    it('refuses a plume of another chapter, another participant and a gestionnaire who is not a plume', function () {
        $w = writingActivity($this);
        $bob = bob($this);
        $carol = carol($this);
        joinCollaborativeStory($w->cs->id, $bob->id);
        joinCollaborativeStory($w->cs->id, $carol->id);
        planChapter($w->cs, [], [$bob->id]);
        $before = storySnapshot($w->story->id);

        foreach ([$bob, $carol, admin($this), $w->owner] as $user) {
            saveChapterText($this, $w->cs, $w->planned->id, $user)
                ->assertRedirect($w->cs->url)
                ->assertSessionHas('cs_writing_refusal', 'not_assigned');
        }

        expect(storySnapshot($w->story->id))->toEqual($before)
            ->and($w->planned->fresh()->chapter_id)->toBeNull();
    });

    it('redirects a non-confirmed user and a guest', function () {
        $w = writingActivity($this);
        $user = alice($this, ['name' => 'Novice', 'email' => 'novice@example.com'], roles: [Roles::USER]);
        PlannedChapterWriter::create(['planned_chapter_id' => $w->planned->id, 'user_id' => $user->id]);
        $before = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $w->planned->id, $user)->assertRedirect();
        auth()->logout();
        $this->put(route('collaborative-story.chapters.update', ['activity' => $w->cs->id, 'plannedChapterId' => $w->planned->id]), [
            'title' => 'x', 'content' => '<p>x</p>',
        ])->assertRedirect(route('login'));

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('answers 404 outside role_restrictions', function () {
        $w = writingActivity($this);
        Activity::query()->whereKey($w->cs->id)->update(['role_restrictions' => json_encode([Roles::ADMIN])]);
        $before = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertNotFound();

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('answers 404 for an activity of another type', function () {
        $w = writingActivity($this);
        $other = createActivity($this);

        $this->actingAs($w->alice)->put(route('collaborative-story.chapters.update', ['activity' => $other, 'plannedChapterId' => $w->planned->id]), [
            'title' => 'x', 'content' => '<p>x</p>',
        ])->assertNotFound();
    });

    it('gives the same answer for an unknown chapter and for someone else\'s', function () {
        $w = writingActivity($this);
        $bob = bob($this);
        joinCollaborativeStory($w->cs->id, $bob->id);
        $elsewhere = activeCollaborativeStory($this);
        joinCollaborativeStory($elsewhere->id, $bob->id);
        $other = planChapter($elsewhere, [], [$bob->id]);

        $unknown = saveChapterText($this, $w->cs, 999999, $bob);
        $someoneElse = saveChapterText($this, $w->cs, $w->planned->id, $bob);
        $ofAnotherActivity = saveChapterText($this, $w->cs, $other->id, $bob);

        foreach ([$unknown, $someoneElse, $ofAnotherActivity] as $response) {
            $response->assertRedirect($w->cs->url)->assertSessionHas('cs_writing_refusal', 'not_assigned');
        }
        expect($other->fresh()->chapter_id)->toBeNull();
    });

    it('refuses when the activity is not active', function () {
        $w = writingActivity($this);
        $before = storySnapshot($w->story->id);
        Activity::query()->whereKey($w->cs->id)->update(['active_ends_at' => now()->subMinute()]);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHas('cs_writing_refusal', 'not_active');

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('refuses while the previous chapter is not published', function () {
        $w = writingActivity($this);
        $second = planChapter($w->cs, [], [$w->alice->id]);
        $before = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $second->id, $w->alice)->assertSessionHas('cs_writing_refusal', 'previous_not_published');

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('refuses once the writing deadline has passed', function () {
        $w = writingActivity($this);
        $w->planned->update(['writing_ends_at' => now()->subMinute()]);
        $before = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHas('cs_writing_refusal', 'deadline_passed');

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('refuses a chapter already published', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();
        $chapter = Chapter::query()->findOrFail($w->planned->fresh()->chapter_id);
        $this->actingAs($w->owner);
        updateChapter($this, $w->story, $chapter, ['published' => '1'])->assertRedirect();
        $before = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, [
            'base_fingerprint' => 'anything',
        ])->assertSessionHas('cs_writing_refusal', 'already_published');

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('refuses when the activity has no story', function () {
        $w = writingActivity($this);
        $w->cs->settings->update(['base_story_id' => null, 'base_story_owner_id' => null]);
        $before = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHas('cs_writing_refusal', 'no_story');

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('refuses when the story is deleted', function () {
        $w = writingActivity($this);
        $before = storySnapshot($w->story->id);
        Story::query()->whereKey($w->story->id)->first()->delete();

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHas('cs_writing_refusal', 'story_unavailable');

        expect(DB::table('story_chapters')->where('story_id', $w->story->id)->count())->toBe(count($before[0]));
    });

    it('refuses when the story account is no longer an author', function () {
        $w = writingActivity($this);
        $w->cs->settings->update(['base_story_owner_id' => bob($this)->id]);
        $before = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHas('cs_writing_refusal', 'owner_not_author');

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('refuses a chapter that belongs to another story', function () {
        $w = writingActivity($this);
        $foreign = storyChapterFor($this, 'draft');
        $w->planned->update(['chapter_id' => $foreign->id]);
        $before = [storySnapshot($w->story->id), DB::table('story_chapters')->where('id', $foreign->id)->first()];

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['base_fingerprint' => 'x'])
            ->assertSessionHas('cs_writing_refusal', 'chapter_missing');

        expect([storySnapshot($w->story->id), DB::table('story_chapters')->where('id', $foreign->id)->first()])->toEqual($before);
    });

    it('refuses the second of two first saves and creates one chapter only', function () {
        $w = writingActivity($this);
        $count = Chapter::query()->where('story_id', $w->story->id)->count();

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Premier'])->assertSessionHasNoErrors();
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Second'])
            ->assertRedirect($w->cs->url)
            ->assertSessionHas('cs_writing_conflict', $w->planned->id);

        expect(Chapter::query()->where('story_id', $w->story->id)->count())->toBe($count + 1)
            ->and(plannedChapterDraft($w)->title)->toBe('Premier');
    });

    it('refuses once a save made before a co-plume\'s, then accepts it from the new version', function () {
        $w = writingActivity($this);
        $bob = bob($this);
        joinCollaborativeStory($w->cs->id, $bob->id);
        PlannedChapterWriter::create(['planned_chapter_id' => $w->planned->id, 'user_id' => $bob->id]);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();
        $loaded = plannedChapterDraft($w)->fingerprint;

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['content' => '<p>Version d\'Alice.</p>', 'base_fingerprint' => $loaded])
            ->assertSessionHasNoErrors();
        saveChapterText($this, $w->cs, $w->planned->id, $bob, ['content' => '<p>Version de Bob.</p>', 'base_fingerprint' => $loaded])
            ->assertSessionHas('cs_writing_conflict', $w->planned->id)
            ->assertSessionHasInput('content', '<p>Version de Bob.</p>');
        expect(plannedChapterDraft($w)->content)->toBe('<p>Version d\'Alice.</p>');

        saveChapterText($this, $w->cs, $w->planned->id, $bob, ['content' => '<p>Version de Bob.</p>', 'base_fingerprint' => plannedChapterDraft($w)->fingerprint])
            ->assertSessionHasNoErrors()->assertSessionMissing('cs_writing_conflict');
        expect(plannedChapterDraft($w)->content)->toBe('<p>Version de Bob.</p>');
    });

    it('refuses once a save made before the story account\'s edit', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();
        $loaded = plannedChapterDraft($w)->fingerprint;
        $chapter = Chapter::query()->findOrFail($w->planned->fresh()->chapter_id);
        $this->actingAs($w->owner);
        updateChapter($this, $w->story, $chapter, ['content' => '<p>Corrigé par le compte.</p>'])->assertRedirect();

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['base_fingerprint' => $loaded])
            ->assertSessionHas('cs_writing_conflict', $w->planned->id);

        expect(plannedChapterDraft($w)->content)->toBe('<p>Corrigé par le compte.</p>');
    });

    it('refuses to overwrite a chapter turned into blocks', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();
        $chapterId = $w->planned->fresh()->chapter_id;
        DB::table('story_chapters')->where('id', $chapterId)->update(['content_blocks' => json_encode([['type' => 'paragraph', 'html' => '<p>Bloc</p>']])]);
        $fingerprint = plannedChapterDraft($w)->fingerprint;
        $before = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['base_fingerprint' => $fingerprint])
            ->assertSessionHas('cs_writing_refusal', 'block_document');

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('keeps the publication date set by the story account', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();
        $chapterId = $w->planned->fresh()->chapter_id;
        $date = now()->addDays(3)->startOfMinute();
        DB::table('story_chapters')->where('id', $chapterId)->update(['publish_at' => $date]);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['base_fingerprint' => plannedChapterDraft($w)->fingerprint])
            ->assertSessionHasNoErrors();

        expect(Chapter::query()->findOrFail($chapterId)->publish_at->equalTo($date))->toBeTrue();
    });

    it('limits the note to 1000 characters less the mention', function () {
        $w = writingActivity($this);
        // « Chapitre écrit par Alice. » is 25 characters: 975 are left.
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['author_note' => '<p>' . str_repeat('a', 976) . '</p>'])
            ->assertRedirect($w->cs->url)
            ->assertSessionHasErrors('author_note');
        expect($w->planned->fresh()->chapter_id)->toBeNull();

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['author_note' => '<p>' . str_repeat('a', 975) . '</p>'])
            ->assertSessionHasNoErrors();
        expect(plannedChapterDraft($w)->authorNote)->toBe('<p>' . str_repeat('a', 975) . '</p>');
    });

    it('refuses a text blank once formatting is removed', function () {
        $w = writingActivity($this);
        $before = storySnapshot($w->story->id);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['content' => '<p><br></p>'])
            ->assertRedirect($w->cs->url)
            ->assertSessionHasErrors('content');

        expect(storySnapshot($w->story->id))->toEqual($before);
    });

    it('writes again after the story account deleted the draft', function () {
        $w = writingActivity($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();
        $old = $w->planned->fresh()->chapter_id;
        $loaded = plannedChapterDraft($w)->fingerprint;
        Chapter::query()->findOrFail($old)->forceDelete();

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Réécrit', 'base_fingerprint' => $loaded])
            ->assertSessionHasNoErrors()->assertSessionMissing('cs_writing_conflict');

        $new = $w->planned->fresh()->chapter_id;
        expect($new)->not->toBe($old)
            ->and(Chapter::query()->findOrFail($new)->story_id)->toBe($w->story->id)
            ->and(plannedChapterDraft($w)->title)->toBe('Réécrit');
    });

    it('keeps the typed text in the session after a refusal', function () {
        $w = writingActivity($this);
        $w->planned->update(['writing_ends_at' => now()->subMinute()]);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Mon titre tapé', 'content' => '<p>Mon texte tapé.</p>', 'author_note' => '<p>Ma note.</p>'])
            ->assertRedirect($w->cs->url)
            ->assertSessionHas('cs_writing_refusal', 'deadline_passed')
            ->assertSessionHasInput('title', 'Mon titre tapé')
            ->assertSessionHasInput('content', '<p>Mon texte tapé.</p>')
            ->assertSessionHasInput('author_note', '<p>Ma note.</p>');
    });
});
