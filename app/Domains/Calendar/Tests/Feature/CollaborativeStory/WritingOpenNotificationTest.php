<?php

declare(strict_types=1);

use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => app()->setLocale('fr'));

describe('Writing open notification (N2)', function () {

    it('tells the plumes of the next chapter in the run that publishes the previous one', function () {
        $w = dueChapter($this);
        $bob = bob($this, ['name' => 'Bob']);
        $next = nextPlannedDraft($this, $w, ['writing_ends_at' => now()->addDays(3), 'publishes_at' => now()->addDays(4)]);
        addPlume($w, $next->id, $bob->id);

        runCollaborativeStoryCommand();

        $sent = collaborativeNotifications('writing_open');
        expect($w->planned->fresh()->published_at)->not->toBeNull()
            ->and($sent)->toHaveCount(1)
            ->and($sent[0]['users'])->toBe([$bob->id])
            ->and($sent[0]['data']['number'])->toBe(2)
            ->and($sent[0]['html'])->toBe('Vous pouvez écrire le chapitre 2 de « <a href="'
                . route('calendar.activities.show', $w->cs->activity->slug) . '">Écriture collaborative</a> ».');
        $this->actingAs($bob)->get(route('calendar.activities.show', $w->cs->activity->slug))->assertOk();
    });

    it('tells them when the activity starts, the previous chapter is removed, the deadline is extended or the story is attached', function (string $cause) {
        $w = writingActivity($this);
        $bob = bob($this, ['name' => 'Bob']);
        $told = $w->alice->id;
        $number = 1;

        match ($cause) {
            'start' => DB::table('calendar_activities')->where('id', $w->cs->id)->update(['active_starts_at' => now()->addDay()]),
            'removed' => (function () use ($w, $bob, &$told) {
                $second = planChapter($w->cs, [], [$bob->id]);
                joinCollaborativeStory($w->cs->id, $bob->id);
                $w->second = $second;
                $told = $bob->id;
            })(),
            'deadline' => $w->planned->update(['writing_ends_at' => now()->subHour(), 'publishes_at' => now()->addDay()]),
            'story' => DB::table('calendar_collaborative_story_settings')->where('activity_id', $w->cs->id)->update(['base_story_id' => null]),
        };
        runCollaborativeStoryCommand();
        $before = collaborativeRecipients('writing_open');
        DB::table('notifications')->delete();

        match ($cause) {
            'start' => DB::table('calendar_activities')->where('id', $w->cs->id)->update(['active_starts_at' => now()->subMinute()]),
            'removed' => savePlanning($w->cs, [], [$w->planned->id], actorId: (int) $w->cs->activity->created_by_user_id),
            'deadline' => replanChapter($w, $w->planned, [$w->alice->id], now()->addDays(2)->startOfMinute(), now()->addDays(3)->startOfMinute()),
            'story' => DB::table('calendar_collaborative_story_settings')->where('activity_id', $w->cs->id)->update(['base_story_id' => $w->story->id]),
        };
        runCollaborativeStoryCommand();

        $sent = collaborativeNotifications('writing_open');
        expect($before)->toBe($cause === 'removed' ? [$w->alice->id] : [])
            ->and($sent)->toHaveCount(1)
            ->and($sent[0]['users'])->toBe([$told])
            ->and($sent[0]['data']['number'])->toBe($number);
    })->with(['start', 'removed', 'deadline', 'story']);

    it('tells a plume added to an open chapter, and not their co-plume again', function () {
        $w = writingActivity($this);
        runCollaborativeStoryCommand();
        $bob = bob($this, ['name' => 'Bob']);
        joinCollaborativeStory($w->cs->id, $bob->id);

        replanChapter($w, $w->planned, [$w->alice->id, $bob->id]);
        runCollaborativeStoryCommand();

        $sent = collaborativeNotifications('writing_open');
        expect($sent)->toHaveCount(2)
            ->and($sent[0]['users'])->toBe([$w->alice->id])
            ->and($sent[1]['users'])->toBe([$bob->id])
            ->and(collaborativeRecipients('planning_changed'))->toBe([$bob->id]);
    });

    it('tells each plume once over many runs and after a deadline change', function () {
        $w = writingActivity($this);
        $bob = bob($this, ['name' => 'Bob']);
        addPlume($w, $w->planned->id, $bob->id);

        runCollaborativeStoryCommand(10);
        replanChapter($w, $w->planned, [$w->alice->id, $bob->id], $w->planned->writing_ends_at->copy()->addHour());
        runCollaborativeStoryCommand(3);

        $sent = collaborativeNotifications('writing_open');
        expect($sent)->toHaveCount(1)
            ->and($sent[0]['users'])->toBe([$w->alice->id, $bob->id]);
    });

    it('tells again a plume taken off then put back by a later save', function () {
        $w = writingActivity($this);
        runCollaborativeStoryCommand();

        replanChapter($w, $w->planned, []);
        runCollaborativeStoryCommand();
        replanChapter($w, $w->planned, [$w->alice->id]);
        runCollaborativeStoryCommand(2);

        expect(collaborativeRecipients('writing_open'))->toBe([$w->alice->id, $w->alice->id]);
    });

    it('sends nothing in preview, after the deadline or without a usable story', function (string $case) {
        $w = writingActivity($this);
        match ($case) {
            'preview' => DB::table('calendar_activities')->where('id', $w->cs->id)->update(['active_starts_at' => now()->addDay()]),
            'deadline' => $w->planned->update(['writing_ends_at' => now()->subMinute(), 'publishes_at' => now()->addDay()]),
            'no story' => DB::table('calendar_collaborative_story_settings')->where('activity_id', $w->cs->id)->update(['base_story_id' => null]),
            'story deleted' => DB::table('stories')->where('id', $w->story->id)->update(['deleted_at' => now()]),
            'account no longer author' => DB::table('story_collaborators')->where('story_id', $w->story->id)->where('user_id', $w->owner->id)->delete(),
        };

        runCollaborativeStoryCommand(2);

        expect(collaborativeNotifications('writing_open'))->toBe([])
            ->and(openingNotifiedAt($w->planned->id, $w->alice->id))->toBeNull();
    })->with(['preview', 'deadline', 'no story', 'story deleted', 'account no longer author']);

    it('leaves unmarked a plume who cannot open the page, and tells the others', function (string $case) {
        $w = writingActivity($this);
        $bob = bob($this, ['name' => 'Bob'], true, $case === 'not confirmed' ? [Roles::USER] : [Roles::USER_CONFIRMED]);
        addPlume($w, $w->planned->id, $bob->id);
        match ($case) {
            'not confirmed' => null,
            'deactivated' => deactivateAccount($bob->id),
            'outside the roles' => DB::table('calendar_activities')->where('id', $w->cs->id)->update(['role_restrictions' => json_encode([Roles::MODERATOR])]),
        };
        if ($case === 'deactivated') {
            // The listener releases a deactivated plume; keep the row to prove the filter.
            addPlume($w, $w->planned->id, $bob->id);
        }

        runCollaborativeStoryCommand();

        $expected = $case === 'outside the roles' ? [] : [$w->alice->id];
        expect(collaborativeRecipients('writing_open'))->toBe($expected)
            ->and(openingNotifiedAt($w->planned->id, $bob->id))->toBeNull();
    })->with(['not confirmed', 'deactivated', 'outside the roles']);

    it('tries again at the next run after a failure, and publishes meanwhile', function () {
        $w = dueChapter($this);
        $bob = bob($this, ['name' => 'Bob']);
        $next = nextPlannedDraft($this, $w, ['writing_ends_at' => now()->addDays(3), 'publishes_at' => now()->addDays(4)]);
        addPlume($w, $next->id, $bob->id);
        Exceptions::fake();
        failCollaborativeStoryNotifications();

        runCollaborativeStoryCommand();

        expect($w->planned->fresh()->published_at)->not->toBeNull()
            ->and(openingNotifiedAt($next->id, $bob->id))->toBeNull()
            ->and(collaborativeNotifications('writing_open'))->toBe([]);
        Exceptions::assertReported(RuntimeException::class);

        restoreCollaborativeStoryNotifications();
        runCollaborativeStoryCommand(2);

        expect(collaborativeRecipients('writing_open'))->toBe([$bob->id])
            ->and(openingNotifiedAt($next->id, $bob->id))->not->toBeNull();
    });

    it('takes the activity lock as its first query', function () {
        $w = writingActivity($this);
        $queries = firstTransactionQueries();

        expect(app(CollaborativeStoryAlerts::class)->notifyOpening($w->cs->id))->toBeTrue()
            ->and($queries()[0])->toContain('calendar_activities');
    });
});
