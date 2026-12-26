<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Public\Api\StoryPublicApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    app()->setLocale('fr');
});

describe('Mention des plumes', function () {

    it('credits one, two and three plumes in the author note when the author publishes', function () {
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        $bob = bob($this);
        $carol = carol($this);

        $one = plannedDraft($this, $cs, [$alice->id]);
        $two = plannedDraft($this, $cs, [$bob->id, $alice->id]);
        $three = plannedDraft($this, $cs, [$carol->id, $alice->id, $bob->id]);

        foreach ([$one, $two, $three] as $draft) {
            publishPlannedDraft($this, $draft)->assertRedirect();
        }

        expect(plannedNote($one))->toBe('<p>Chapitre écrit par Alice.</p>')
            ->and(plannedNote($two))->toBe('<p>Chapitre écrit par Alice et Bob.</p>')
            ->and(plannedNote($three))->toBe('<p>Chapitre écrit par Alice, Bob et Carol.</p>');

        $planned = $one->planned->fresh();
        expect($planned->credited_at)->not->toBeNull()
            ->and($planned->published_at->equalTo(Chapter::query()->find($one->chapter->id)->first_published_at))->toBeTrue();
    });

    it('credits when Story publishes at the date set by the author', function () {
        $cs = activeCollaborativeStory($this);
        $draft = plannedDraft($this, $cs, [alice($this)->id]);
        Chapter::query()->whereKey($draft->chapter->id)->update(['publish_at' => now()->subMinute()]);

        Artisan::call('story:publish-scheduled-chapters');

        expect(Chapter::query()->find($draft->chapter->id)->status)->toBe(Chapter::STATUS_PUBLISHED)
            ->and(plannedNote($draft))->toBe('<p>Chapitre écrit par Alice.</p>')
            ->and($draft->planned->fresh()->published_at)->not->toBeNull()
            ->and($draft->planned->fresh()->credited_at)->not->toBeNull();
    });

    it('adds the line after the existing note, even beyond 1000 characters', function () {
        $cs = activeCollaborativeStory($this);
        $draft = plannedDraft($this, $cs, [alice($this)->id]);
        $note = '<p>' . str_repeat('a', 1000) . '</p>';
        Chapter::query()->whereKey($draft->chapter->id)->update(['author_note' => $note, 'publish_at' => now()->subMinute()]);

        Artisan::call('story:publish-scheduled-chapters');

        expect(plannedNote($draft))->toBe($note . '<p>Chapitre écrit par Alice.</p>');
    });

    it('credits once when the chapter is withdrawn and published again', function () {
        $cs = activeCollaborativeStory($this);
        $draft = plannedDraft($this, $cs, [alice($this)->id]);

        publishPlannedDraft($this, $draft)->assertRedirect();
        updateChapter($this, $draft->story, Chapter::query()->find($draft->chapter->id), ['published' => '0'])->assertRedirect();
        updateChapter($this, $draft->story, Chapter::query()->find($draft->chapter->id), ['published' => '1'])->assertRedirect();
        savePlanning($cs, []);

        expect(substr_count((string) plannedNote($draft), 'Chapitre écrit par'))->toBe(1);
    });

    it('does not restore a mention the author removed', function () {
        $cs = activeCollaborativeStory($this);
        $draft = plannedDraft($this, $cs, [alice($this)->id]);

        publishPlannedDraft($this, $draft)->assertRedirect();
        updateChapter($this, $draft->story, Chapter::query()->find($draft->chapter->id), ['author_note' => '<p>Ma note</p>'])->assertRedirect();
        updateChapter($this, $draft->story, Chapter::query()->find($draft->chapter->id), ['published' => '0'])->assertRedirect();
        updateChapter($this, $draft->story, Chapter::query()->find($draft->chapter->id), ['published' => '1'])->assertRedirect();
        savePlanning($cs, []);

        expect(plannedNote($draft))->toBe('<p>Ma note</p>');
    });

    it('adds no line without plume, then or later', function () {
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);
        $draft = plannedDraft($this, $cs);

        publishPlannedDraft($this, $draft)->assertRedirect();
        $planned = $draft->planned->fresh();
        savePlanning($cs, [$planned->id => planningRow($planned->writing_ends_at, $planned->publishes_at, [$alice->id])]);

        expect(plannedNote($draft))->toBeNull()
            ->and($draft->planned->fresh()->published_at)->not->toBeNull()
            ->and($draft->planned->fresh()->credited_at)->toBeNull()
            ->and(PlannedChapterWriter::query()->where('planned_chapter_id', $planned->id)->count())->toBe(0);
    });

    it('escapes the pseudonym', function () {
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        DB::table('profile_profiles')->where('user_id', $alice->id)->update(['display_name' => '<b>Zoé</b>']);
        Cache::flush();
        $draft = plannedDraft($this, $cs, [$alice->id]);

        publishPlannedDraft($this, $draft)->assertRedirect();

        expect(plannedNote($draft))->toBe('<p>Chapitre écrit par &lt;b&gt;Zoé&lt;/b&gt;.</p>');
    });

    it('names the plumes assigned at publication, not earlier ones', function () {
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        $bob = bob($this);
        $draft = plannedDraft($this, $cs, [$alice->id]);
        PlannedChapterWriter::query()->where('planned_chapter_id', $draft->planned->id)->delete();
        PlannedChapterWriter::create(['planned_chapter_id' => $draft->planned->id, 'user_id' => $bob->id]);

        publishPlannedDraft($this, $draft)->assertRedirect();

        expect(plannedNote($draft))->toBe('<p>Chapitre écrit par Bob.</p>');
    });

    it('publishes even when the mention fails, and adds it at the next planning save', function () {
        Exceptions::fake();
        $cs = activeCollaborativeStory($this);
        $draft = plannedDraft($this, $cs, [alice($this)->id]);
        failChapterCredits();

        publishPlannedDraft($this, $draft)->assertRedirect()->assertSessionHasNoErrors();

        Exceptions::assertReported(RuntimeException::class);
        expect(Chapter::query()->find($draft->chapter->id)->status)->toBe(Chapter::STATUS_PUBLISHED)
            ->and(plannedNote($draft))->toBeNull()
            ->and($draft->planned->fresh()->published_at)->not->toBeNull()
            ->and($draft->planned->fresh()->credited_at)->toBeNull();

        app()->forgetInstance(StoryPublicApi::class);
        savePlanning($cs, []);

        expect(plannedNote($draft))->toBe('<p>Chapitre écrit par Alice.</p>')
            ->and($draft->planned->fresh()->credited_at)->not->toBeNull();
    });

    it('records nothing when the publication is rolled back', function () {
        $cs = activeCollaborativeStory($this);
        $draft = plannedDraft($this, $cs, [alice($this)->id]);
        Chapter::query()->whereKey($draft->chapter->id)->update(['publish_at' => now()->subMinute()]);

        try {
            DB::transaction(function () {
                Artisan::call('story:publish-scheduled-chapters');
                throw new RuntimeException('rolled back');
            });
        } catch (RuntimeException) {
        }

        $planned = $draft->planned->fresh();
        expect(Chapter::query()->find($draft->chapter->id)->status)->not->toBe(Chapter::STATUS_PUBLISHED)
            ->and(plannedNote($draft))->toBeNull()
            ->and($planned->published_at)->toBeNull()
            ->and($planned->credited_at)->toBeNull();
    });

    it('ignores chapters outside any planning', function () {
        $cs = activeCollaborativeStory($this);
        $planned = plannedDraft($this, $cs, [alice($this)->id]);
        $before = planningSnapshot($cs->id);
        $author = bob($this);
        $story = publicStory('Hors planning', $author->id);
        $chapter = createUnpublishedChapter($this, $story, $author);

        updateChapter($this, $story, $chapter, ['published' => '1'])->assertRedirect();

        expect(Chapter::query()->find($chapter->id)->author_note)->toBeNull()
            ->and(planningSnapshot($cs->id))->toEqual($before)
            ->and(plannedNote($planned))->toBeNull();
    });

    it('freezes plumes and opens the next turn', function () {
        $cs = activeCollaborativeStory($this);
        $alice = alice($this);
        $bob = bob($this);
        joinCollaborativeStory($cs->id, $alice->id);
        joinCollaborativeStory($cs->id, $bob->id);
        $first = plannedDraft($this, $cs, [$alice->id]);
        planChapter($cs, [], [$bob->id]);

        publishPlannedDraft($this, $first)->assertRedirect();
        $planned = $first->planned->fresh();
        savePlanning($cs, [$planned->id => planningRow($planned->writing_ends_at, $planned->publishes_at, [$bob->id])]);

        $planning = readPlanning($cs);
        expect($planning->chapters[0]->isPublished)->toBeTrue()
            ->and($planning->chapters[0]->writerIds)->toBe([$alice->id])
            ->and($planning->chapters[1]->isInTurn)->toBeTrue()
            ->and(PlannedChapter::query()->find($planned->id)->published_at)->not->toBeNull();
    });
});
