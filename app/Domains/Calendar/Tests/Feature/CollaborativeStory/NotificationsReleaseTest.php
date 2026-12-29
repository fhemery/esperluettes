<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(fn () => app()->setLocale('fr'));

describe('Mise en service of the notifications', function () {

    it('sends nothing on the first runs after the release for chapters already open, held or published', function () {
        // Open: chapter 1 in turn, Alice can write it.
        $w = writingActivity($this);

        // Held: past its date without text.
        $held = otherRunningActivity($this, $w, 'Retenue');
        $chapter = createUnpublishedChapter($this, $held->story, $w->owner);
        DB::table('story_chapters')->where('id', $chapter->id)->update(['content' => '']);
        $held->planned->update(['chapter_id' => $chapter->id, 'writing_ends_at' => now()->subHours(2), 'publishes_at' => now()->subHour()]);

        // Published by hand, not recorded yet, the last of its planning.
        $published = otherRunningActivity($this, $w, 'Publiée');
        $last = createPublishedChapter($this, $published->story, $w->owner);
        DB::table('calendar_collaborative_story_chapters')->where('id', $published->planned->id)->update(['chapter_id' => $last->id, 'published_at' => null]);

        releaseCollaborativeStoryNotifications();
        runCollaborativeStoryCommand(2);

        expect(anyCollaborativeNotificationCount())->toBe(0)
            ->and($published->planned->fresh()->published_at)->not->toBeNull()
            ->and(openingNotifiedAt($w->planned->id, $w->alice->id))->not->toBeNull();
    });

    it('tells the plumes when the next turn opens, or when an activity in preview starts, after the release', function (string $case) {
        if ($case === 'next turn') {
            $w = dueChapter($this);
            $bob = bob($this, ['name' => 'Bob']);
            $next = nextPlannedDraft($this, $w, ['writing_ends_at' => now()->addDays(3), 'publishes_at' => now()->addDays(4)]);
            addPlume($w, $next->id, $bob->id);
            $expected = [$bob->id];
        } else {
            $w = writingActivity($this);
            DB::table('calendar_activities')->where('id', $w->cs->id)->update(['active_starts_at' => now()->addDay()]);
            $expected = [$w->alice->id];
        }

        releaseCollaborativeStoryNotifications();
        runCollaborativeStoryCommand();
        if ($case === 'preview starts') {
            expect(collaborativeNotifications('writing_open'))->toBe([]);
            DB::table('calendar_activities')->where('id', $w->cs->id)->update(['active_starts_at' => now()->subMinute()]);
            runCollaborativeStoryCommand();
        }

        expect(collaborativeRecipients('writing_open'))->toBe($expected);
    })->with(['next turn', 'preview starts']);

    it('tells the plumes when a deadline already past at the release is extended', function () {
        $w = writingActivity($this);
        $w->planned->update(['writing_ends_at' => now()->subHour(), 'publishes_at' => now()->addDay()]);

        releaseCollaborativeStoryNotifications();
        runCollaborativeStoryCommand();
        replanChapter($w, $w->planned, [$w->alice->id], now()->addDays(2)->startOfMinute(), now()->addDays(3)->startOfMinute());
        runCollaborativeStoryCommand();

        expect(collaborativeRecipients('writing_open'))->toBe([$w->alice->id]);
    });

    it('sends nothing for a date equal to the release, and one for a new date', function () {
        $w = heldChapter($this, '');
        $this->travelTo(now()->startOfSecond());
        DB::table('calendar_collaborative_story_chapters')->where('id', $w->planned->id)->update(['publishes_at' => now()]);

        releaseCollaborativeStoryNotifications();
        runCollaborativeStoryCommand();
        $atTheRelease = count(collaborativeNotifications('chapter_held'));
        DB::table('calendar_collaborative_story_chapters')->where('id', $w->planned->id)->update(['publishes_at' => now()->addMinute()]);
        $this->travel(2)->minutes();
        runCollaborativeStoryCommand();

        expect($atTheRelease)->toBe(0)
            ->and(collaborativeNotifications('chapter_held'))->toHaveCount(1);
    });

    it('sends nothing while the columns do not exist, and still publishes', function () {
        $w = dueChapter($this);
        $bob = bob($this, ['name' => 'Bob']);
        $next = nextPlannedDraft($this, $w, ['writing_ends_at' => now()->addDays(3), 'publishes_at' => now()->addDays(4)]);
        addPlume($w, $next->id, $bob->id);
        $held = otherRunningActivity($this, $w, 'Retenue');
        $held->planned->update(['writing_ends_at' => now()->subHours(2), 'publishes_at' => now()->subHour()]);
        Exceptions::fake();
        notifiedMarksMigration()->down();

        runCollaborativeStoryCommand();

        expect($w->planned->fresh()->published_at)->not->toBeNull()
            ->and(collaborativeNotifications('writing_open'))->toBe([])
            ->and(collaborativeNotifications('chapter_held'))->toBe([]);
        // The opening's `IS NULL` fails on MySQL; SQLite reads the unknown quoted name as a string and matches nothing.
        Exceptions::assertReported(fn (QueryException $e) => str_contains($e->getMessage(), 'held_notified_for'));
        notifiedMarksMigration()->up();
    });
});
