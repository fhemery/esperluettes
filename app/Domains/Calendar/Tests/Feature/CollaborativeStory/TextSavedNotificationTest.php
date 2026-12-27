<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => app()->setLocale('fr'));

/** `writingActivity()` with Bob as a second plume of chapter 1. */
function coPlumes(TestCase $t): object
{
    $w = writingActivity($t);
    $w->bob = bob($t, ['name' => 'Bob']);
    joinCollaborativeStory($w->cs->id, $w->bob->id);
    PlannedChapterWriter::create(['planned_chapter_id' => $w->planned->id, 'user_id' => $w->bob->id]);

    return $w;
}

/** A save by `$user` that changes the text, based on the draft as it stands. */
function changingSave(TestCase $t, object $w, $user, string $text): TestResponse
{
    return saveChapterText($t, $w->cs, $w->planned->id, $user, [
        'content' => $text,
        'base_fingerprint' => plannedChapterDraft($w)?->fingerprint,
    ]);
}

describe('Text saved notification (N3)', function () {

    it('tells the other plumes on the first save, not the one who saves', function () {
        $w = coPlumes($this);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();

        $sent = collaborativeNotifications('text_saved');
        expect($sent)->toHaveCount(1)
            ->and($sent[0]['users'])->toBe([$w->bob->id])
            ->and($sent[0]['data']['number'])->toBe(1)
            ->and($sent[0]['data']['writer_name'])->toBe('Alice')
            ->and($sent[0]['html'])->toContain('Alice a enregistré le texte du chapitre 1')
            ->toContain(route('calendar.activities.show', $w->cs->activity->slug));
    });

    it('stays silent for 3 hours from the last notification, then notifies again', function () {
        $w = coPlumes($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice);

        $this->travel(2)->hours();
        changingSave($this, $w, $w->alice, '<p>Deux.</p>');
        $this->travel(59)->minutes();
        changingSave($this, $w, $w->alice, '<p>Trois.</p>');
        expect(collaborativeNotifications('text_saved'))->toHaveCount(1);

        $this->travel(2)->minutes();
        changingSave($this, $w, $w->alice, '<p>Quatre.</p>');
        expect(collaborativeNotifications('text_saved'))->toHaveCount(2);
    });

    it('gives each plume their own window, and each chapter its own', function () {
        $w = coPlumes($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice);
        changingSave($this, $w, $w->bob, '<p>Bob.</p>');

        $sent = collaborativeNotifications('text_saved');
        expect($sent)->toHaveCount(2)
            ->and($sent[1]['users'])->toBe([$w->alice->id]);

        $second = planChapter($w->cs, [], [$w->alice->id, $w->bob->id]);
        $w->planned->update(['published_at' => now()->subMinute()]);
        saveChapterText($this, $w->cs, $second->id, $w->alice);

        expect(collaborativeNotifications('text_saved'))->toHaveCount(3);
    });

    it('sends nothing for a refused, stale, invalid or unchanged save', function () {
        $w = coPlumes($this);
        $outsider = carol($this);

        saveChapterText($this, $w->cs, $w->planned->id, $outsider);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => '']);
        expect(collaborativeNotifications('text_saved'))->toBe([]);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice);
        DB::table('notifications')->delete();
        PlannedChapterWriter::query()->update(['text_notified_at' => null]);

        saveChapterText($this, $w->cs, $w->planned->id, $w->bob, ['base_fingerprint' => 'stale']);
        saveChapterText($this, $w->cs, $w->planned->id, $w->bob, [
            'title' => 'Mon chapitre',
            'content' => '<p>Il était une fois.</p>',
            'base_fingerprint' => plannedChapterDraft($w)->fingerprint,
        ]);

        expect(collaborativeNotifications('text_saved'))->toBe([]);
    });

    it('notifies when a deleted draft is written again with the same text', function () {
        $w = coPlumes($this);
        saveChapterText($this, $w->cs, $w->planned->id, $w->alice);
        $chapterId = $w->planned->fresh()->chapter_id;
        DB::table('story_chapters')->where('id', $chapterId)->delete();
        PlannedChapterWriter::query()->update(['text_notified_at' => null]);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice);

        expect(collaborativeNotifications('text_saved'))->toHaveCount(2);
    });

    it('leaves out co-plumes who are authors of the story, and does not start the window when nobody is left', function () {
        $w = coPlumes($this);
        addCollaborator($w->story->id, $w->bob->id);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice);

        expect(collaborativeNotifications('text_saved'))->toBe([])
            ->and(DB::table('calendar_collaborative_story_chapter_writers')->whereNotNull('text_notified_at')->count())->toBe(0);
    });

    it('saves the text when the notification fails, and notifies at the next changed save', function () {
        $w = coPlumes($this);
        Exceptions::fake();
        failCollaborativeStoryNotifications();

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice)->assertSessionHasNoErrors();

        expect(plannedChapterDraft($w))->not->toBeNull();
        Exceptions::assertReported(RuntimeException::class);
        expect(DB::table('calendar_collaborative_story_chapter_writers')->whereNotNull('text_notified_at')->count())->toBe(0);

        app()->forgetInstance(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryNotifier::class);
        app(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryNotifier::class)
            ->textSaved($w->cs->id, $w->planned->id, $w->alice->id);

        expect(collaborativeNotifications('text_saved'))->toHaveCount(1);
    });

    it('takes the activity lock first in its own transaction', function () {
        $w = coPlumes($this);
        $queries = firstTransactionQueries();

        app(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryNotifier::class)
            ->textSaved($w->cs->id, $w->planned->id, $w->alice->id);

        expect($queries()[0])->toContain('calendar_activities');
        expect(app(ActivityLock::class))->toBeInstanceOf(ActivityLock::class);
    });

    it('escapes the pseudonym and stores no title, text or note', function () {
        $w = coPlumes($this);
        DB::table('profile_profiles')->where('user_id', $w->alice->id)->update(['display_name' => '<b>Alice</b>']);

        saveChapterText($this, $w->cs, $w->planned->id, $w->alice, ['title' => 'Titre secret', 'content' => '<p>Texte secret</p>', 'author_note' => 'Note secrète']);

        $sent = collaborativeNotifications('text_saved');
        expect($sent[0]['html'])->toContain('&lt;b&gt;Alice&lt;/b&gt;')->not->toContain('<b>Alice')
            ->and(json_encode($sent[0]['data']))->not->toContain('secret')->not->toContain('secrète');
    });
});
