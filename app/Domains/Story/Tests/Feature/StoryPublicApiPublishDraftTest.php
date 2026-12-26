<?php

use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Public\Events\ChapterPublished;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/** Counts the ChapterPublished events emitted while it is in scope. */
function countChapterPublished(): object
{
    $counter = new stdClass();
    $counter->n = 0;
    Event::listen(ChapterPublished::class, function () use ($counter) {
        $counter->n++;
    });

    return $counter;
}

describe('publishChapterDraft', function () {
    it('publishes a draft like a scheduled publication', function () {
        $owner = alice($this);
        $reader = bob($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        $this->actingAs($reader);
        addToReadList($this, $story->id);
        $published = countChapterPublished();

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeTrue();

        $row = Chapter::findOrFail($chapter->id);
        expect($row->status)->toBe(Chapter::STATUS_PUBLISHED)
            ->and($row->first_published_at)->not->toBeNull()
            ->and($row->publish_at)->toBeNull()
            ->and(getStory($story->id)->last_chapter_published_at)->not->toBeNull()
            ->and($published->n)->toBe(1);

        $authored = getLatestNotificationByKey('story.chapter.scheduled_published');
        expect($authored)->not->toBeNull()
            ->and(getNotificationTargetUserIds((int) $authored->id))->toContain($owner->id);
        $readlist = getLatestNotificationByKey('readlist.chapter.published');
        expect($readlist)->not->toBeNull()
            ->and(getNotificationTargetUserIds((int) $readlist->id))->toContain($reader->id);
    });

    it('spends no chapter credit', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        setAvailableCredits($owner->id, 0);

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeTrue()
            ->and(draftApi()->getAvailableChapterCredits($owner->id))->toBe(0);
    });

    it('publishes a block document that has text', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        Chapter::whereKey($chapter->id)->update([
            'content' => '<p>Bloc</p><figure><img src="a.png"></figure>',
            'content_blocks' => json_encode([['type' => 'text', 'html' => '<p>Bloc</p>']]),
        ]);

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeTrue()
            ->and(Chapter::findOrFail($chapter->id)->status)->toBe(Chapter::STATUS_PUBLISHED);
    });
});

describe('publishChapterDraft refusals', function () {
    it('refuses a blank text', function (string $content, bool $block) {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        $update = ['content' => $content];
        if ($block) {
            $update['content_blocks'] = json_encode([['type' => 'image', 'src' => 'a.png']]);
        }
        Chapter::whereKey($chapter->id)->update($update);
        $before = chapterRow($chapter->id);
        $published = countChapterPublished();

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeFalse()
            ->and(chapterRow($chapter->id))->toBe($before)
            ->and($published->n)->toBe(0)
            ->and(getLatestNotificationByKey('story.chapter.scheduled_published'))->toBeNull();
    })->with([
        'empty' => ['', false],
        'empty paragraph' => ['<p></p>', false],
        'nbsp entity' => ['<p>&nbsp;</p>', false],
        'raw nbsp' => ["<p>\u{00A0}\u{00A0}</p>", false],
        'block document with one image' => ['<figure><img src="a.png"></figure>', true],
    ]);

    it('refuses a chapter published and then withdrawn', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createPublishedChapter($this, $story, $owner);
        Chapter::whereKey($chapter->id)->update(['status' => Chapter::STATUS_NOT_PUBLISHED]);
        $before = chapterRow($chapter->id);
        $published = countChapterPublished();

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeFalse()
            ->and(chapterRow($chapter->id))->toBe($before)
            ->and($published->n)->toBe(0);
    });

    it('refuses a chapter already published, and notifies nobody a second time', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeTrue();
        $before = chapterRow($chapter->id);

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeFalse()
            ->and(chapterRow($chapter->id))->toBe($before)
            ->and(countNotificationsByKey('story.chapter.scheduled_published'))->toBe(1);
    });

    it('refuses a chapter with its own publish_at', function (string $when) {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        Chapter::whereKey($chapter->id)->update(['publish_at' => now()->modify($when)]);
        $before = chapterRow($chapter->id);

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeFalse()
            ->and(chapterRow($chapter->id))->toBe($before)
            ->and(getLatestNotificationByKey('story.chapter.scheduled_published'))->toBeNull();
    })->with(['past' => '-1 hour', 'future' => '+1 hour']);

    it('refuses when the account is not an author', function () {
        $owner = alice($this);
        $other = bob($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        $before = chapterRow($chapter->id);

        expect(draftApi()->publishChapterDraft($story->id, $other->id, $chapter->id))->toBeFalse()
            ->and(chapterRow($chapter->id))->toBe($before)
            ->and(getLatestNotificationByKey('story.chapter.scheduled_published'))->toBeNull();
    });

    it('refuses when the story is soft deleted', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $chapter = createUnpublishedChapter($this, $story, $owner);
        deleteStory($story->id);
        $before = chapterRow($chapter->id);

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeFalse()
            ->and(chapterRow($chapter->id))->toBe($before)
            ->and(getLatestNotificationByKey('story.chapter.scheduled_published'))->toBeNull();
    });

    it('refuses a chapter of another story', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);
        $otherStory = publicStory('Autre', $owner->id);
        $chapter = createUnpublishedChapter($this, $otherStory, $owner);
        $before = chapterRow($chapter->id);

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, $chapter->id))->toBeFalse()
            ->and(chapterRow($chapter->id))->toBe($before)
            ->and(getLatestNotificationByKey('story.chapter.scheduled_published'))->toBeNull();
    });

    it('refuses a missing chapter', function () {
        $owner = alice($this);
        $story = publicStory('Jardin', $owner->id);

        expect(draftApi()->publishChapterDraft($story->id, $owner->id, 999999))->toBeFalse()
            ->and(getLatestNotificationByKey('story.chapter.scheduled_published'))->toBeNull();
    });
});
