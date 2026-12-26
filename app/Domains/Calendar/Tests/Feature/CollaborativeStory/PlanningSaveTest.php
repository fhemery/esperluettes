<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Planning save', function () {

    it('saves chapters with dates and several plumes', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);
        $bob = bob($this);
        joinCollaborativeStory($cs->id, $alice->id);
        joinCollaborativeStory($cs->id, $bob->id);

        $ends = now()->addDays(8)->startOfMinute();
        $publishes = now()->addDays(9)->startOfMinute();
        savePlanning($cs, [
            'new-1' => planningRow($ends, $publishes, [$alice->id, $bob->id]),
            'new-2' => planningRow(now()->addDays(10), now()->addDays(11), [$alice->id]),
        ]);

        $planning = readPlanning($cs);
        expect($planning->chapters)->toHaveCount(2)
            ->and($planning->chapters[0]->number)->toBe(1)
            ->and($planning->chapters[0]->writerIds)->toEqualCanonicalizing([$alice->id, $bob->id])
            ->and($planning->chapters[0]->chapter->writing_ends_at->equalTo($ends))->toBeTrue()
            ->and($planning->chapters[0]->chapter->publishes_at->equalTo($publishes))->toBeTrue()
            ->and($planning->chapters[1]->number)->toBe(2)
            ->and($planning->chapters[1]->writerIds)->toBe([$alice->id]);
    });

    it('prepares a planning without a story', function () {
        $cs = createCollaborativeStory($this);

        savePlanning($cs, ['new-1' => planningRow(now()->addDays(8), now()->addDays(9))]);

        expect($cs->settings->fresh()->base_story_id)->toBeNull()
            ->and(PlannedChapter::query()->where('activity_id', $cs->id)->count())->toBe(1);
    });

    it('refuses a publication date before the deadline', function () {
        $cs = createCollaborativeStory($this);

        $errors = planningRefusal($cs, ['new-1' => planningRow(now()->addDays(9), now()->addDays(8))]);

        expect($errors)->toHaveKey('chapters.new-1.publishes_at');
        expect(PlannedChapter::query()->count())->toBe(0);
    });

    it('refuses a deadline not later than the previous publication date', function () {
        $cs = createCollaborativeStory($this);
        $date = now()->addDays(9)->startOfMinute();

        $errors = planningRefusal($cs, [
            'new-1' => planningRow(now()->addDays(8), $date),
            'new-2' => planningRow($date, now()->addDays(10)),
        ]);

        expect($errors)->toHaveKey('chapters.new-2.writing_ends_at')
            ->and($errors)->not->toHaveKey('chapters.new-1.publishes_at');
    });

    it('uses the real publication moment of a published previous chapter', function () {
        $cs = createCollaborativeStory($this, settings: []);
        $first = publishedPlannedChapter($this, $cs, [
            'writing_ends_at' => now()->addDays(8),
            'publishes_at' => now()->addDays(12),
            'published_at' => now()->subHour(),
        ]);

        // Before the planned date of chapter 1, but after its real publication.
        savePlanning($cs, ['new-1' => planningRow(now()->addDays(8), now()->addDays(9))]);
        expect(PlannedChapter::query()->where('activity_id', $cs->id)->count())->toBe(2);

        // The deadline of a chapter after an unpublished one is checked against its planned date.
        $errors = planningRefusal($cs, ['new-2' => planningRow(now()->addDays(8), now()->addDays(9)->addHour())]);
        expect($errors)->toHaveKey('chapters.new-2.writing_ends_at');
        expect($first->fresh()->published_at)->not->toBeNull();
    });

    it('refuses dates outside the active period', function () {
        $cs = createCollaborativeStory($this);

        $errors = planningRefusal($cs, [
            'new-1' => planningRow(now()->addDays(2), now()->addDays(9)),
            'new-2' => planningRow(now()->addDays(10), now()->addDays(20)),
        ]);

        expect($errors)->toHaveKey('chapters.new-1.writing_ends_at')
            ->and($errors)->toHaveKey('chapters.new-2.publishes_at');
    });

    it('refuses a new date in the past', function () {
        $cs = createCollaborativeStory($this, [
            'preview_starts_at' => now()->subDays(10),
            'active_starts_at' => now()->subDays(5),
        ]);

        $errors = planningRefusal($cs, ['new-1' => planningRow(now()->subDays(2), now()->addDays(2))]);

        expect($errors)->toHaveKey('chapters.new-1.writing_ends_at');
    });

    it('accepts an unchanged past date', function () {
        $cs = createCollaborativeStory($this, [
            'preview_starts_at' => now()->subDays(10),
            'active_starts_at' => now()->subDays(5),
        ]);
        $chapter = planChapter($cs, [
            'writing_ends_at' => now()->subDays(2)->startOfMinute(),
            'publishes_at' => now()->addDays(2)->startOfMinute(),
        ]);

        savePlanning($cs, [$chapter->id => planningRow(
            $chapter->writing_ends_at,
            now()->addDays(3),
        )]);

        expect($chapter->fresh()->writing_ends_at->equalTo($chapter->writing_ends_at))->toBeTrue()
            ->and($chapter->fresh()->publishes_at->greaterThan($chapter->publishes_at))->toBeTrue();
    });

    it('moves several chapters in one save', function () {
        $cs = createCollaborativeStory($this);
        $one = planChapter($cs, ['writing_ends_at' => now()->addDays(8), 'publishes_at' => now()->addDays(9)]);
        $two = planChapter($cs, ['writing_ends_at' => now()->addDays(10), 'publishes_at' => now()->addDays(11)]);

        // Each date alone would collide with the other chapter; together they are consistent.
        savePlanning($cs, [
            $one->id => planningRow(now()->addDays(10), now()->addDays(11)),
            $two->id => planningRow(now()->addDays(12), now()->addDays(13)),
        ]);

        expect($one->fresh()->publishes_at->equalTo(now()->addDays(11)->startOfMinute()))->toBeTrue()
            ->and($two->fresh()->writing_ends_at->equalTo(now()->addDays(12)->startOfMinute()))->toBeTrue();
    });

    it('refuses a plume who is not a participant', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);

        $errors = planningRefusal($cs, ['new-1' => planningRow(now()->addDays(8), now()->addDays(9), [$alice->id])]);

        expect($errors)->toHaveKey('chapters.new-1.user_ids');
    });

    it('refuses a new plume on a chapter whose publication date has passed unless it moves', function () {
        $cs = createCollaborativeStory($this, [
            'preview_starts_at' => now()->subDays(10),
            'active_starts_at' => now()->subDays(8),
        ]);
        $alice = alice($this);
        joinCollaborativeStory($cs->id, $alice->id);
        $chapter = planChapter($cs, [
            'writing_ends_at' => now()->subDays(3)->startOfMinute(),
            'publishes_at' => now()->subDay()->startOfMinute(),
        ]);

        $errors = planningRefusal($cs, [$chapter->id => planningRow($chapter->writing_ends_at, $chapter->publishes_at, [$alice->id])]);
        expect($errors)->toHaveKey('chapters.' . $chapter->id . '.user_ids');

        savePlanning($cs, [$chapter->id => planningRow($chapter->writing_ends_at, now()->addDay(), [$alice->id])]);
        expect($chapter->fresh()->writers()->pluck('user_id')->all())->toBe([$alice->id]);
    });

    it('keeps dates and plumes of a published chapter whatever is sent', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);
        $bob = bob($this);
        joinCollaborativeStory($cs->id, $bob->id);
        $published = publishedPlannedChapter($this, $cs, [], [$alice->id]);
        $before = $published->fresh();

        savePlanning($cs, [$published->id => planningRow(now()->addDays(8), now()->addDays(9), [$bob->id])], [$published->id]);

        $after = $published->fresh();
        expect($after)->not->toBeNull()
            ->and($after->writing_ends_at->equalTo($before->writing_ends_at))->toBeTrue()
            ->and($after->publishes_at->equalTo($before->publishes_at))->toBeTrue()
            ->and($after->writers()->pluck('user_id')->all())->toBe([$alice->id]);
    });

    it('removes an unpublished chapter and renumbers the next ones', function () {
        $cs = createCollaborativeStory($this);
        $alice = alice($this);
        $one = planChapter($cs, [], [$alice->id]);
        $two = planChapter($cs);
        $three = planChapter($cs);

        savePlanning($cs, [], [$two->id]);

        $planning = readPlanning($cs);
        expect($planning->chapters)->toHaveCount(2)
            ->and($planning->chapters[1]->chapter->id)->toBe($three->id)
            ->and($planning->chapters[1]->number)->toBe(2)
            ->and(DB::table('calendar_collaborative_story_chapters')->where('id', $two->id)->exists())->toBeFalse();

        savePlanning($cs, [], [$one->id]);
        expect(DB::table('calendar_collaborative_story_chapter_writers')->count())->toBe(0);
    });

    it('keeps an unpublished chapter that the form did not send', function () {
        $cs = createCollaborativeStory($this);
        $one = planChapter($cs);
        $two = planChapter($cs);

        savePlanning($cs, [$one->id => planningRow($one->writing_ends_at, $one->publishes_at)]);

        expect(PlannedChapter::query()->where('activity_id', $cs->id)->count())->toBe(2)
            ->and($two->fresh()->writing_ends_at->equalTo($two->writing_ends_at))->toBeTrue();
    });

    it('ignores a chapter of another activity', function () {
        $cs = createCollaborativeStory($this, ['name' => 'Première']);
        $other = createCollaborativeStory($this, ['name' => 'Seconde']);
        $foreign = planChapter($other);
        $before = planningSnapshot($other->id);

        savePlanning($cs, [$foreign->id => planningRow(now()->addDays(8), now()->addDays(9))], [$foreign->id]);

        expect(planningSnapshot($other->id))->toEqual($before)
            ->and(PlannedChapter::query()->where('activity_id', $cs->id)->count())->toBe(0);
    });

    it('refuses to change the planning of a finished activity', function () {
        $cs = createCollaborativeStory($this, [
            'preview_starts_at' => now()->subDays(20),
            'active_starts_at' => now()->subDays(15),
            'active_ends_at' => now()->subDay(),
        ]);
        $chapter = planChapter($cs, [
            'writing_ends_at' => now()->subDays(5),
            'publishes_at' => now()->subDays(4),
        ]);
        $before = planningSnapshot($cs->id);

        $errors = planningRefusal($cs, [$chapter->id => planningRow(now()->subDays(3), now()->subDays(2))], [$chapter->id]);

        expect($errors)->toHaveKey('planning')
            ->and(planningSnapshot($cs->id))->toEqual($before);
    });

    it('changes no row when a save is refused', function () {
        $cs = createCollaborativeStory($this);
        $one = planChapter($cs);
        $before = planningSnapshot($cs->id);

        planningRefusal($cs, [
            $one->id => planningRow(now()->addDays(8), now()->addDays(9)),
            'new-1' => planningRow(now()->addDays(10), now()->addDays(9)),
        ]);

        expect(planningSnapshot($cs->id))->toEqual($before);
    });

    it('takes the activity lock as the first query of the save', function () {
        $cs = createCollaborativeStory($this);
        $queries = null;
        // settle() reads outside any transaction first; the lock must open the save's own one.
        Event::listen(TransactionBeginning::class, function () use (&$queries) {
            $queries = [];
        });
        DB::listen(function ($query) use (&$queries) {
            if ($queries !== null) {
                $queries[] = $query->sql;
            }
        });

        savePlanning($cs, ['new-1' => planningRow(now()->addDays(8), now()->addDays(9))]);

        $selects = array_values(array_filter($queries, fn ($sql) => ! str_contains($sql, 'savepoint') && ! str_contains($sql, 'SAVEPOINT')));
        expect($selects[0])->toContain('calendar_activities');
    });

    it('refuses more than 50 chapters', function () {
        $cs = createCollaborativeStory($this);
        $rows = [];
        for ($i = 1; $i <= 51; $i++) {
            $rows['new-' . $i] = planningRow(now()->addDays(8)->addMinutes($i * 2), now()->addDays(8)->addMinutes($i * 2 + 1));
        }

        $errors = planningRefusal($cs, $rows);

        expect($errors)->toHaveKey('planning');
    });
});
