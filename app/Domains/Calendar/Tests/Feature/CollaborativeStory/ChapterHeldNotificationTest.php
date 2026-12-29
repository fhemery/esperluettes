<?php

declare(strict_types=1);

use App\Domains\Auth\Private\Models\User;
use App\Domains\Auth\Public\Events\UserReactivated;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => app()->setLocale('fr'));

describe('Chapter held notification (N5)', function () {

    it('tells the creator that text, plume or both are missing', function (?string $text, bool $withWriter, string $key, string $reason) {
        $w = heldChapter($this, $text, $withWriter);

        runCollaborativeStoryCommand();

        $sent = collaborativeNotifications('chapter_held');
        $url = route('calendar.admin.activities.edit', $w->cs->id);
        expect($w->planned->fresh()->published_at)->toBeNull()
            ->and($sent)->toHaveCount(1)
            ->and($sent[0]['users'])->toBe([$w->creator])
            ->and($sent[0]['data']['reason'])->toBe($key)
            ->and($sent[0]['html'])->toBe('Le chapitre 1 de « <a href="' . $url . '">Écriture collaborative</a> » n\'a pas été publié à la date prévue : '
                . $reason . '. Les chapitres suivants attendent.')
            ->and(heldNotifiedFor($w->planned->id))->toBe(DB::table('calendar_collaborative_story_chapters')->where('id', $w->planned->id)->value('publishes_at'));
        $this->actingAs(User::find($w->creator))->get($url)->assertOk();
    })->with([
        'text' => ['', true, 'text', 'il n\'a pas de texte'],
        'plume' => ['<p>Un texte.</p>', false, 'writer', 'il n\'a pas de plume'],
        'both' => [null, false, 'both', 'il n\'a ni texte ni plume'],
    ]);

    it('counts an image alone and a deleted draft as no text', function (string $case) {
        $w = heldChapter($this, $case === 'image alone' ? '<figure><img src="a.png"></figure>' : '<p>Un texte.</p>');
        if ($case === 'deleted draft') {
            DB::table('story_chapters')->where('id', $w->chapter->id)->delete();
        }

        runCollaborativeStoryCommand();

        $sent = collaborativeNotifications('chapter_held');
        expect($sent)->toHaveCount(1)->and($sent[0]['data']['reason'])->toBe('text');
    })->with(['image alone', 'deleted draft']);

    it('sends once over many runs, even when the reason changes', function () {
        $w = heldChapter($this, '');

        runCollaborativeStoryCommand(3);
        DB::table('calendar_collaborative_story_chapter_writers')->where('planned_chapter_id', $w->planned->id)->delete();
        runCollaborativeStoryCommand(3);

        expect(collaborativeNotifications('chapter_held'))->toHaveCount(1);
    });

    it('sends again when the chapter is re-dated and held again', function () {
        $w = heldChapter($this, '');
        runCollaborativeStoryCommand();

        replanChapter($w, $w->planned, [$w->alice->id], now()->addMinutes(30)->startOfMinute(), now()->addHour()->startOfMinute());
        runCollaborativeStoryCommand();
        $beforeTheDate = count(collaborativeNotifications('chapter_held'));
        $this->travel(2)->hours();
        runCollaborativeStoryCommand(2);

        expect($beforeTheDate)->toBe(1)
            ->and(collaborativeNotifications('chapter_held'))->toHaveCount(2);
    });

    it('examines only the first unpublished chapter', function () {
        $w = writingActivity($this);
        planChapter($w->cs, ['writing_ends_at' => now()->subHours(2), 'publishes_at' => now()->subHour()]);

        runCollaborativeStoryCommand(2);

        expect(collaborativeNotifications('chapter_held'))->toBe([]);
    });

    it('sends nothing for an unavailable story, an account no longer author or an own publish_at', function (string $case) {
        $w = heldChapter($this, $case === 'own publish_at' ? '<p>Un texte.</p>' : '');
        match ($case) {
            'story deleted' => DB::table('stories')->where('id', $w->story->id)->update(['deleted_at' => now()]),
            'account no longer author' => DB::table('story_collaborators')->where('story_id', $w->story->id)->where('user_id', $w->owner->id)->delete(),
            'own publish_at' => DB::table('story_chapters')->where('id', $w->chapter->id)->update(['publish_at' => now()->addDay()]),
        };

        runCollaborativeStoryCommand(2);

        expect($w->planned->fresh()->published_at)->toBeNull()
            ->and(collaborativeNotifications('chapter_held'))->toBe([]);
    })->with(['story deleted', 'account no longer author', 'own publish_at']);

    it('sends within 24 hours of the end, nothing later, in draft or before the start', function (array $dates, int $expected) {
        $w = heldChapter($this, '');
        DB::table('calendar_activities')->where('id', $w->cs->id)->update($dates);

        runCollaborativeStoryCommand();

        expect(collaborativeNotifications('chapter_held'))->toHaveCount($expected);
    })->with([
        'ended 23 hours ago' => [['active_ends_at' => now()->subHours(23)], 1],
        'ended 30 hours ago, archived 23 hours ago' => [['active_ends_at' => now()->subHours(30), 'archived_at' => now()->subHours(23)], 0],
        'ended 25 hours ago' => [['active_ends_at' => now()->subHours(25)], 0],
        'draft' => [['preview_starts_at' => null], 0],
        'before the start' => [['active_starts_at' => now()->addDay()], 0],
    ]);

    it('is not sent later when the creator was unavailable at the time', function () {
        $w = heldChapter($this, '');
        deactivateAccount($w->creator);

        runCollaborativeStoryCommand();
        dispatchEvent(new UserReactivated($w->creator));
        runCollaborativeStoryCommand(2);

        expect(collaborativeNotifications('chapter_held'))->toBe([])
            ->and(heldNotifiedFor($w->planned->id))->not->toBeNull();
    });

    it('tries again at the next run after a failure', function () {
        $w = heldChapter($this, '');
        Exceptions::fake();
        failCollaborativeStoryNotifications();

        runCollaborativeStoryCommand();

        expect(heldNotifiedFor($w->planned->id))->toBeNull()
            ->and(collaborativeNotifications('chapter_held'))->toBe([]);
        Exceptions::assertReported(RuntimeException::class);

        restoreCollaborativeStoryNotifications();
        runCollaborativeStoryCommand(2);

        expect(collaborativeNotifications('chapter_held'))->toHaveCount(1);
    });

    it('takes the activity lock as its first query', function () {
        $w = heldChapter($this, '');
        $queries = firstTransactionQueries();

        expect(app(CollaborativeStoryAlerts::class)->notifyHeld($w->cs->id))->toBeTrue()
            ->and($queries()[0])->toContain('calendar_activities');
    });
});
