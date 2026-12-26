<?php

declare(strict_types=1);

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\PlannedChapterStatus as Status;
use App\Domains\Story\Private\Models\Chapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

describe('Planned chapter status', function () {

    it('is published for a chapter published now', function () {
        $cs = activeCollaborativeStory($this);
        planChapter($cs, [
            'chapter_id' => storyChapterFor($this, 'published')->id,
            'published_at' => now()->subHour(),
            'writing_ends_at' => now()->subDays(2),
            'publishes_at' => now()->subDay(),
        ]);

        expect(readPlanning($cs)->chapters[0]->status)->toBe(Status::Published);
    });

    it('is withdrawn for a chapter published once then unpublished', function () {
        $cs = activeCollaborativeStory($this);
        $chapter = storyChapterFor($this, 'published');
        Chapter::query()->whereKey($chapter->id)->update(['status' => Chapter::STATUS_NOT_PUBLISHED]);
        planChapter($cs, ['chapter_id' => $chapter->id, 'published_at' => now()->subHour()]);

        expect(readPlanning($cs)->chapters[0]->status)->toBe(Status::Withdrawn);
    });

    it('is late when the deadline has passed without text', function () {
        $cs = activeCollaborativeStory($this);
        planChapter($cs, ['writing_ends_at' => now()->subDay(), 'publishes_at' => now()->addDays(2)]);

        expect(readPlanning($cs)->chapters[0]->status)->toBe(Status::Late);
    });

    it('is late when the publication date has passed without publication', function () {
        $cs = activeCollaborativeStory($this);
        planChapter($cs, [
            'chapter_id' => storyChapterFor($this, 'draft')->id,
            'writing_ends_at' => now()->subDays(2),
            'publishes_at' => now()->subDay(),
        ]);

        expect(readPlanning($cs)->chapters[0]->status)->toBe(Status::Late);
    });

    it('is upcoming when the previous chapter is not published yet', function () {
        $cs = activeCollaborativeStory($this);
        planChapter($cs, ['writing_ends_at' => now()->addDay(), 'publishes_at' => now()->addDays(2)]);
        planChapter($cs, ['writing_ends_at' => now()->addDays(3), 'publishes_at' => now()->addDays(4)]);

        $chapters = readPlanning($cs)->chapters;
        expect($chapters[1]->status)->toBe(Status::Upcoming)
            ->and($chapters[1]->isInTurn)->toBeFalse();
    });

    it('is written when the deadline has passed with a text and the publication is to come', function () {
        $cs = activeCollaborativeStory($this);
        planChapter($cs, [
            'chapter_id' => storyChapterFor($this, 'draft')->id,
            'writing_ends_at' => now()->subDay(),
            'publishes_at' => now()->addDays(2),
        ]);

        $state = readPlanning($cs)->chapters[0];
        expect($state->status)->toBe(Status::Written)
            ->and($state->hasText)->toBeTrue();
    });

    it('is being written when its turn has come', function () {
        $cs = activeCollaborativeStory($this);
        planChapter($cs, ['writing_ends_at' => now()->addDay(), 'publishes_at' => now()->addDays(2)]);

        $state = readPlanning($cs)->chapters[0];
        expect($state->status)->toBe(Status::Writing)
            ->and($state->isInTurn)->toBeTrue();
    });

    it('shows a waiting chapter late once its date has passed', function () {
        $cs = activeCollaborativeStory($this);
        planChapter($cs, ['writing_ends_at' => now()->addDay(), 'publishes_at' => now()->addDays(2)]);
        planChapter($cs, ['writing_ends_at' => now()->subHours(3), 'publishes_at' => now()->addDays(3)]);

        expect(readPlanning($cs)->chapters[1]->status)->toBe(Status::Late);
    });

    it('keeps a deleted chapter published', function () {
        $cs = activeCollaborativeStory($this);
        $chapter = storyChapterFor($this, 'published');
        planChapter($cs, ['chapter_id' => $chapter->id, 'published_at' => now()->subHour()]);
        planChapter($cs, ['writing_ends_at' => now()->addDays(3), 'publishes_at' => now()->addDays(4)]);
        Chapter::query()->whereKey($chapter->id)->delete();

        $chapters = readPlanning($cs)->chapters;
        expect($chapters[0]->status)->toBe(Status::Published)
            ->and($chapters[0]->isPublished)->toBeTrue()
            ->and($chapters[1]->isInTurn)->toBeTrue();
    });

    it('reads a chapter published in Story but not recorded as published', function () {
        $cs = activeCollaborativeStory($this);
        planChapter($cs, [
            'chapter_id' => storyChapterFor($this, 'published')->id,
            'published_at' => null,
            'writing_ends_at' => now()->addDay(),
            'publishes_at' => now()->addDays(2),
        ]);
        planChapter($cs, ['writing_ends_at' => now()->addDays(3), 'publishes_at' => now()->addDays(4)]);

        $chapters = readPlanning($cs)->chapters;
        expect($chapters[0]->isPublished)->toBeTrue()
            ->and($chapters[0]->status)->toBe(Status::Published)
            ->and($chapters[1]->isInTurn)->toBeTrue();
    });

    it('opens the first chapter only when the activity is active', function () {
        $cs = createCollaborativeStory($this); // preview
        planChapter($cs);

        $state = readPlanning($cs)->chapters[0];
        expect($state->isInTurn)->toBeFalse()
            ->and($state->status)->toBe(Status::Upcoming);
    });

    it('does not count an emptied draft as a text', function () {
        $cs = activeCollaborativeStory($this);
        $chapter = storyChapterFor($this, 'draft');
        Chapter::query()->whereKey($chapter->id)->update(['character_count' => 0]);
        planChapter($cs, ['chapter_id' => $chapter->id, 'writing_ends_at' => now()->subDay(), 'publishes_at' => now()->addDays(2)]);

        $state = readPlanning($cs)->chapters[0];
        expect($state->hasText)->toBeFalse()
            ->and($state->status)->toBe(Status::Late);
    });
});
