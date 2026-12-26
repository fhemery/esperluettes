<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapterWriter;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Private\Models\Story;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Collaborative story auto-publisher', function () {

    it('publishes the due chapter, credits its plumes once and opens the next turn', function () {
        app()->setLocale('fr');
        $w = dueChapter($this);
        $next = planChapter($w->cs, [], [$w->alice->id]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue();

        $chapter = Chapter::findOrFail($w->chapter->id);
        expect($chapter->status)->toBe(Chapter::STATUS_PUBLISHED)
            ->and($chapter->author_note)->toBe('<p>Chapitre écrit par Alice.</p>')
            ->and($w->planned->fresh()->published_at)->not->toBeNull()
            ->and($w->planned->fresh()->credited_at)->not->toBeNull()
            ->and(getLatestNotificationByKey('story.chapter.scheduled_published'))->not->toBeNull();

        $planning = readPlanning($w->cs);
        expect($planning->inTurn()?->chapter->id)->toBe($next->id);
    });

    it('does not publish before the date', function () {
        $w = dueChapter($this);
        $w->planned->update(['publishes_at' => now()->addMinute()]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    });

    it('holds a chapter without plume, and publishes it once one is assigned', function () {
        $w = dueChapter($this);
        PlannedChapterWriter::query()->where('planned_chapter_id', $w->planned->id)->delete();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);

        PlannedChapterWriter::create(['planned_chapter_id' => $w->planned->id, 'user_id' => $w->alice->id]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED);
    });

    it('holds a chapter without text, and the chapters after it', function () {
        $w = dueChapter($this, "<p>&nbsp; </p><p>\u{00A0}</p>");
        $second = nextPlannedDraft($this, $w, [
            'writing_ends_at' => now()->subMinutes(5)->startOfMinute(),
            'publishes_at' => now()->subMinute()->startOfSecond(),
        ], [$w->alice->id]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED)
            ->and(plannedStoryStatus($second))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    });

    it('holds a chapter without Story chapter', function () {
        $w = writingActivity($this);
        $w->planned->update(['writing_ends_at' => now()->subMinutes(10), 'publishes_at' => now()->subMinute()]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse();
    });

    it('holds a chapter for which the story account set its own date', function () {
        $w = dueChapter($this);
        Chapter::query()->whereKey($w->chapter->id)->update(['publish_at' => now()->addDay()]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    });

    it('holds while the story is deleted, and publishes once it is restored', function () {
        $w = dueChapter($this);
        Story::query()->whereKey($w->story->id)->first()->delete();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);

        Story::withTrashed()->whereKey($w->story->id)->first()->restore();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED);
    });

    it('holds while the account is not an author', function () {
        $w = dueChapter($this);
        $w->cs->settings->update(['base_story_owner_id' => bob($this)->id]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    });

    it('holds when the activity has no base story', function () {
        $w = dueChapter($this);
        $w->cs->settings->update(['base_story_id' => null, 'base_story_owner_id' => null]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    });

    it('never republishes a withdrawn chapter', function (bool $recorded) {
        $w = dueChapter($this);
        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue();
        $this->actingAs($w->owner);
        updateChapter($this, $w->story, Chapter::findOrFail($w->chapter->id), ['published' => '0'])->assertRedirect();
        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);
        if (! $recorded) {
            $w->planned->update(['published_at' => null, 'credited_at' => null]);
        }

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    })->with(['published_at recorded' => true, 'published_at not recorded' => false]);

    it('never recreates a deleted published chapter', function () {
        $w = dueChapter($this);
        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue();
        Chapter::query()->whereKey($w->chapter->id)->delete();
        $before = storySnapshot($w->story->id);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(storySnapshot($w->story->id))->toEqual($before);
    });

    it('publishes one chapter per call', function () {
        $w = dueChapter($this);
        $second = nextPlannedDraft($this, $w, [
            'writing_ends_at' => now()->subMinutes(5)->startOfMinute(),
            'publishes_at' => now()->subMinute()->startOfSecond(),
        ], [$w->alice->id]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue()
            ->and(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED)
            ->and(plannedStoryStatus($second))->toBe(Chapter::STATUS_NOT_PUBLISHED);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue()
            ->and(plannedStoryStatus($second))->toBe(Chapter::STATUS_PUBLISHED);
    });

    it('never looks past the first unpublished chapter', function () {
        $w = dueChapter($this);
        PlannedChapterWriter::query()->where('planned_chapter_id', $w->planned->id)->delete();
        $second = nextPlannedDraft($this, $w, [
            'writing_ends_at' => now()->subMinutes(5)->startOfMinute(),
            'publishes_at' => now()->subMinute()->startOfSecond(),
        ], [$w->alice->id]);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(plannedStoryStatus($second))->toBe(Chapter::STATUS_NOT_PUBLISHED);
    });

    it('publishes nothing more when called twice for one chapter', function () {
        app()->setLocale('fr');
        $w = dueChapter($this);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue()
            ->and(autoPublisher()->publishDue($w->cs->id))->toBeFalse();

        expect(DB::table('notifications')->where('content_key', 'story.chapter.scheduled_published')->count())->toBe(1)
            ->and(Chapter::findOrFail($w->chapter->id)->author_note)->toBe('<p>Chapitre écrit par Alice.</p>');
    });

    it('follows the activity window', function (array $dates, bool $open) {
        $w = dueChapter($this);
        Activity::query()->whereKey($w->cs->id)->update($dates);

        expect(in_array($w->cs->id, autoPublisher()->openActivityIds(), true))->toBe($open)
            ->and(autoPublisher()->publishDue($w->cs->id))->toBe($open)
            ->and(plannedStoryStatus($w->planned))->toBe($open ? Chapter::STATUS_PUBLISHED : Chapter::STATUS_NOT_PUBLISHED);
    })->with([
        'draft' => [fn () => ['preview_starts_at' => null, 'active_starts_at' => null], false],
        'preview' => [fn () => ['preview_starts_at' => now()->subDay(), 'active_starts_at' => now()->addDay()], false],
        'active' => [fn () => [], true],
        'ended 23 h ago' => [fn () => ['active_ends_at' => now()->subHours(23)], true],
        'ended 25 h ago' => [fn () => ['active_ends_at' => now()->subHours(25)], false],
        'archived 23 h ago' => [fn () => ['archived_at' => now()->subHours(23)], true],
        'archived 25 h ago' => [fn () => ['archived_at' => now()->subHours(25)], false],
        'archived 25 h ago, ended 23 h ago' => [fn () => ['archived_at' => now()->subHours(25), 'active_ends_at' => now()->subHours(23)], false],
    ]);

    it('lists only activities of this type', function () {
        $w = dueChapter($this);
        $other = createActivity($this, overrides: [
            'name' => 'Jardino',
            'activity_type' => 'jardino',
            'preview_starts_at' => now()->subDays(10),
            'active_starts_at' => now()->subDays(5),
            'active_ends_at' => now()->addDays(30),
        ]);

        expect(autoPublisher()->openActivityIds())->toBe([$w->cs->id])
            ->and(autoPublisher()->publishDue($other))->toBeFalse();
    });

    it('publishes nothing for a deleted activity or a removed planned chapter', function (Closure $remove) {
        $w = dueChapter($this);
        $remove($w);

        expect(autoPublisher()->publishDue($w->cs->id))->toBeFalse()
            ->and(Chapter::findOrFail($w->chapter->id)->status)->toBe(Chapter::STATUS_NOT_PUBLISHED);
    })->with([
        'removed planned chapter' => [fn ($w) => PlannedChapter::query()->whereKey($w->planned->id)->delete()],
        'deleted activity' => [fn ($w) => Activity::query()->whereKey($w->cs->id)->delete()],
    ]);

    it('locks the activity before any other query', function () {
        $w = dueChapter($this);
        $queries = firstTransactionQueries();

        expect(autoPublisher()->publishDue($w->cs->id))->toBeTrue();

        $all = $queries();
        $storyChapters = array_keys(array_filter($all, fn (string $sql) => str_contains($sql, 'story_chapters')));
        expect($all)->not->toBeEmpty()
            ->and($all[0])->toContain('calendar_activities')
            ->and($storyChapters)->not->toBeEmpty()
            ->and(min($storyChapters))->toBeGreaterThan(0);
    });
});
