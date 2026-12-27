<?php

declare(strict_types=1);

use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Public\Api\StoryPublicApi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('calendar:collaborative-story-publish command', function () {

    it('publishes the due chapter of each activity', function () {
        $w = dueChapter($this);
        $other = otherDueChapter($this, $w);

        expect(Artisan::call('calendar:collaborative-story-publish'))->toBe(0);
        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED)
            ->and(plannedStoryStatus($other->planned))->toBe(Chapter::STATUS_PUBLISHED);
    });

    it('prints the number published and of failures', function () {
        dueChapter($this);

        Artisan::call('calendar:collaborative-story-publish');

        expect(Artisan::output())->toContain('1 chapter(s), 0 failure(s)');
    });

    it('publishes nothing on a second run', function () {
        $w = dueChapter($this);

        Artisan::call('calendar:collaborative-story-publish');
        Artisan::call('calendar:collaborative-story-publish');

        expect(DB::table('notifications')->where('content_key', 'story.chapter.scheduled_published')->count())->toBe(1)
            ->and(Artisan::output())->toContain('0 chapter(s), 0 failure(s)');
    });

    it('goes on after a failure on one activity, and retries it at the next run', function () {
        Exceptions::fake();
        $w = dueChapter($this);
        $other = otherDueChapter($this, $w);

        $parameters = (new ReflectionClass(StoryPublicApi::class))->getConstructor()->getParameters();
        $mock = Mockery::mock(StoryPublicApi::class, array_map(fn ($p) => app($p->getType()->getName()), $parameters))->makePartial();
        $mock->shouldReceive('publishChapterDraft')
            ->with($w->story->id, Mockery::any(), Mockery::any())->andThrow(new RuntimeException('publish failed'));
        $mock->shouldReceive('publishChapterDraft')
            ->with($other->story->id, Mockery::any(), Mockery::any())->passthru();
        app()->instance(StoryPublicApi::class, $mock);
        app()->forgetInstance(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAutoPublisher::class);

        Artisan::call('calendar:collaborative-story-publish');

        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'publish failed');
        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED)
            ->and(plannedStoryStatus($other->planned))->toBe(Chapter::STATUS_PUBLISHED)
            ->and(Artisan::output())->toContain('1 chapter(s), 1 failure(s)');

        app()->forgetInstance(StoryPublicApi::class);
        app()->forgetInstance(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAutoPublisher::class);
        Artisan::call('calendar:collaborative-story-publish');

        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED);
    });

    it('adds a mention that failed at the publication on the next run', function () {
        app()->setLocale('fr');
        $w = dueChapter($this);
        failChapterCredits();
        app()->forgetInstance(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryAutoPublisher::class);
        Exceptions::fake();

        Artisan::call('calendar:collaborative-story-publish');

        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED)
            ->and($w->planned->fresh()->credited_at)->toBeNull();

        app()->forgetInstance(StoryPublicApi::class);
        Artisan::call('calendar:collaborative-story-publish');

        expect(DB::table('story_chapters')->where('id', $w->chapter->id)->value('author_note'))->toBe('<p>Chapitre écrit par Alice.</p>')
            ->and($w->planned->fresh()->credited_at)->not->toBeNull();
    });

    it('publishes even when settling the mentions fails', function () {
        Exceptions::fake();
        $w = dueChapter($this);
        $settle = Mockery::mock(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPublicationService::class);
        $settle->shouldReceive('settle')->andThrow(new RuntimeException('settle failed'));
        app()->instance(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPublicationService::class, $settle);

        Artisan::call('calendar:collaborative-story-publish');

        Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'settle failed');
        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED);
    });

    it('leaves a chapter with its own date to Story\'s command', function () {
        $w = dueChapter($this);
        Chapter::query()->whereKey($w->chapter->id)->update(['publish_at' => now()->subMinute()]);

        Artisan::call('calendar:collaborative-story-publish');

        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_NOT_PUBLISHED);

        Artisan::call('story:publish-scheduled-chapters');
        Artisan::call('story:publish-scheduled-chapters');

        expect(plannedStoryStatus($w->planned))->toBe(Chapter::STATUS_PUBLISHED)
            ->and(DB::table('notifications')->where('content_key', 'story.chapter.scheduled_published')->count())->toBe(1);
    });

    it('is scheduled every five minutes', function () {
        Artisan::call('schedule:list');

        expect(Artisan::output())->toMatch('/\*\/5 \* \* \* \*\s+php artisan calendar:collaborative-story-publish/');
    });

    it('a failing notification stops neither the publication nor the other activities', function () {
        $w = dueChapter($this);
        $bob = bob($this, ['name' => 'Bob']);
        $next = nextPlannedDraft($this, $w, ['writing_ends_at' => now()->addDays(3), 'publishes_at' => now()->addDays(4)]);
        addPlume($w, $next->id, $bob->id);
        $other = otherDueChapter($this, $w);
        Exceptions::fake();
        failCollaborativeStoryNotifications();

        Artisan::call('calendar:collaborative-story-publish');

        expect(Artisan::output())->toContain('Published 2 chapter(s), 1 failure(s).')
            ->and($w->planned->fresh()->published_at)->not->toBeNull()
            ->and($other->planned->fresh()->published_at)->not->toBeNull();
    });
});
