<?php

use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Private\Models\Story;
use App\Domains\Story\Public\Api\StoryPublicApi;
use App\Domains\Story\Public\Contracts\AuthoredChapterDto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Cache::flush();
});

describe('StoryPublicApi::getVisibleChaptersByAuthor', function () {
    it('returns published chapters of public and community stories with their story and word count', function () {
        $author = alice($this);
        $pub = publicStory('Pub', $author->id);
        $com = communityStory('Com', $author->id);
        $c1 = createPublishedChapter($this, $pub, $author, ['content' => '<p>one two three</p>']);
        $c2 = createPublishedChapter($this, $com, $author, ['content' => '<p>four five</p>']);

        $result = app(StoryPublicApi::class)->getVisibleChaptersByAuthor($author->id);

        expect($result)->toHaveCount(2)
            ->and($result)->each->toBeInstanceOf(AuthoredChapterDto::class);
        $byId = collect($result)->keyBy('id');
        expect($byId[$c1->id]->storyId)->toBe($pub->id)
            ->and($byId[$c1->id]->wordCount)->toBe(3)
            ->and($byId[$c2->id]->storyId)->toBe($com->id)
            ->and($byId[$c2->id]->wordCount)->toBe(2);
    });

    it('leaves out drafts and scheduled chapters', function () {
        $author = alice($this);
        $story = publicStory('Pub', $author->id);
        $published = createPublishedChapter($this, $story, $author);
        createUnpublishedChapter($this, $story, $author, ['title' => 'Draft']);
        $scheduled = createUnpublishedChapter($this, $story, $author, ['title' => 'Scheduled']);
        $scheduled->publish_at = now()->addDay();
        $scheduled->save();

        $this->actingAs($author);
        $result = app(StoryPublicApi::class)->getVisibleChaptersByAuthor($author->id);

        expect(collect($result)->pluck('id')->all())->toBe([$published->id]);
    });

    it('leaves out chapters of private stories, for their author too', function () {
        $author = alice($this);
        $priv = privateStory('Priv', $author->id);
        $chapter = createPublishedChapter($this, $priv, $author);

        $this->actingAs($author);
        $api = app(StoryPublicApi::class);

        expect($api->getVisibleChaptersByAuthor($author->id))->toBe([])
            ->and($api->filterVisibleChapterIds([$chapter->id]))->toBe([]);
    });

    it('leaves out soft-deleted chapters and stories', function () {
        $author = alice($this);
        $kept = publicStory('Kept', $author->id);
        $gone = publicStory('Gone', $author->id);
        $alive = createPublishedChapter($this, $kept, $author);
        $deletedChapter = createPublishedChapter($this, $kept, $author);
        $inDeletedStory = createPublishedChapter($this, $gone, $author);
        Chapter::whereKey($deletedChapter->id)->first()->delete();
        Story::whereKey($gone->id)->first()->delete();

        $api = app(StoryPublicApi::class);

        expect(collect($api->getVisibleChaptersByAuthor($author->id))->pluck('id')->all())->toBe([$alive->id])
            ->and($api->filterVisibleChapterIds([$alive->id, $deletedChapter->id, $inDeletedStory->id]))->toBe([$alive->id]);
    });

    it('credits every co-author but not a beta reader', function () {
        $author = alice($this);
        $coAuthor = bob($this);
        $beta = carol($this);
        $story = publicStory('Shared', $author->id);
        addCollaborator($story->id, $coAuthor->id, 'author');
        addCollaborator($story->id, $beta->id, 'beta-reader');
        $chapter = createPublishedChapter($this, $story, $author);

        $api = app(StoryPublicApi::class);

        expect(collect($api->getVisibleChaptersByAuthor($author->id))->pluck('id')->all())->toBe([$chapter->id])
            ->and(collect($api->getVisibleChaptersByAuthor($coAuthor->id))->pluck('id')->all())->toBe([$chapter->id])
            ->and($api->getVisibleChaptersByAuthor($beta->id))->toBe([]);
    });

    it('never loads chapter content', function () {
        $author = alice($this);
        $story = publicStory('Pub', $author->id);
        $chapter = createPublishedChapter($this, $story, $author);
        $api = app(StoryPublicApi::class);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $api->getVisibleChaptersByAuthor($author->id);
        $api->filterVisibleChapterIds([$chapter->id]);
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        expect($queries)->toHaveCount(2);
        foreach ($queries as $sql) {
            expect($sql)->not->toMatch('/select \* from ["`]story_chapters["`]/')
                ->and($sql)->not->toContain('content');
        }
    });
});

describe('StoryPublicApi::filterVisibleChapterIds', function () {
    it('filters a list of chapter ids by the same rule', function () {
        $author = alice($this);
        $pub = publicStory('Pub', $author->id);
        $com = communityStory('Com', $author->id);
        $priv = privateStory('Priv', $author->id);
        $a = createPublishedChapter($this, $pub, $author);
        $b = createPublishedChapter($this, $com, $author);
        $draft = createUnpublishedChapter($this, $pub, $author);
        $private = createPublishedChapter($this, $priv, $author);

        $api = app(StoryPublicApi::class);

        expect($api->filterVisibleChapterIds([$a->id, $b->id, $draft->id, $private->id, 999999]))
            ->toEqualCanonicalizing([$a->id, $b->id]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        expect($api->filterVisibleChapterIds([]))->toBe([]);
        expect(DB::getQueryLog())->toBe([]);
        DB::disableQueryLog();
    });
});
