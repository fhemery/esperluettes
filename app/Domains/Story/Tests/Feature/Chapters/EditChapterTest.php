<?php

use App\Domains\Story\Public\Events\ChapterPublished;
use App\Domains\Story\Public\Events\ChapterUnpublished;
use App\Domains\Story\Public\Events\ChapterUpdated;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Domains\Story\Private\Models\Chapter;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Cache::flush();
});

describe('Editing a chapter', function () {


    it('allows the author to access the chapter edit form', function () {
        $author = alice($this);
        $story = publicStory('Story A', $author->id);
        $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Ch 1']);

        $this->actingAs($author);
        $resp = $this->get('/stories/' . $story->slug . '/chapters/' . $chapter->slug . '/edit');
        $resp->assertOk();
        // Ensure form fields are present
        $resp->assertSee('name="title"', false);
        $resp->assertSee('name="content"', false);
    });

    it('renders the scheduled publication as a date/time pair over a hidden publish_at', function () {
        $author = alice($this);
        $story = publicStory('Sched Form Story', $author->id);
        $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'Draft Ch']);
        $chapter->publish_at = now()->addDays(3)->setTime(14, 30)->utc();
        $chapter->save();

        $this->actingAs($author);
        $resp = $this->get('/stories/' . $story->slug . '/chapters/' . $chapter->slug . '/edit');
        $resp->assertOk();
        $html = $resp->getContent();

        expect($html)
            ->toMatch('/<input[^>]*type="hidden"[^>]*name="publish_at"[^>]*value="' . preg_quote($chapter->fresh()->publish_at->format('Y-m-d\TH:i'), '/') . '"/')
            ->toMatch('/<input[^>]*type="date"[^>]*id="publish_at"|<input[^>]*id="publish_at"[^>]*type="date"/')
            ->toContain('type="time"')
            ->toContain('name="timezone"')
            ->not->toContain('type="datetime-local"');
    });

    it('returns 404 for non-author accessing edit form', function () {
        $author = alice($this);
        $other = bob($this);
        $story = publicStory('Story B', $author->id);
        $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Ch 2']);

        $this->actingAs($other);
        $this->get('/stories/' . $story->slug . '/chapters/' . $chapter->slug . '/edit')->assertNotFound();
    });

    it('updates chapter with sanitized content, regenerates slug base, keeps id suffix, and sets first_published_at on first publish', function () {
        $author = alice($this);
        $story = publicStory('Story C', $author->id);
        // Start as draft
        $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'Old Title']);
        $oldId = $chapter->id;

        $this->actingAs($author);
        $resp = updateChapter($this, $story, $chapter, [
            'title' => 'New Title',
            'author_note' => '<script>alert(1)</script><p>Note</p>',
            'content' => '<h1>  New <em>Content</em></h1>',
            'published' => '1',
        ]);
        $resp->assertRedirect();

        $chapterRefreshed = Chapter::query()->findOrFail($oldId);
        expect($chapterRefreshed->title)->toBe('New Title');
        // slug should end with -id suffix and base updated
        expect(str_ends_with($chapterRefreshed->slug, '-' . $oldId))->toBeTrue();
        expect(str_starts_with($chapterRefreshed->slug, 'new-title'))->toBeTrue();
        // status and first_published_at
        expect($chapterRefreshed->status)->toBe(Chapter::STATUS_PUBLISHED);
        expect($chapterRefreshed->first_published_at)->not->toBeNull();
        // content sanitized (no <script>)
        expect(str_contains($chapterRefreshed->content, '<script>'))->toBeFalse();
    });

    it('fails validation when content becomes empty after purification', function () {
        $author = alice($this);
        $story = publicStory('Story D', $author->id);
        $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Ch 4']);

        $this->actingAs($author);
        // content with only empty block
        $this->from('/stories/' . $story->slug . '/chapters/' . $chapter->slug . '/edit');
        $resp = updateChapter($this, $story, $chapter, [
            'title' => 'Still Title',
            'author_note' => null,
            'content' => '   ',
        ]);

        $resp->assertRedirect();
        $resp->assertSessionHasErrors(['content']);
    });

    it('fails validation when author note exceeds logical 1000 chars', function () {
        $author = alice($this);
        $story = publicStory('Story E', $author->id);
        $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Ch 5']);

        $this->actingAs($author);
        $long = str_repeat('a', 1001);
        $this->from('/stories/' . $story->slug . '/chapters/' . $chapter->slug . '/edit');
        $resp = updateChapter($this, $story, $chapter, [
            'title' => 'T',
            'author_note' => '<p>' . $long . '</p>',
            'content' => '<p>Ok</p>',
        ]);

        $resp->assertRedirect();
        $resp->assertSessionHasErrors(['author_note']);
    });

    it('should remove the story last_published if the last chapter is unpublished', function () {
        $author = alice($this);
        $story = publicStory('Story F', $author->id);
        $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Ch 6']);

        $this->actingAs($author);
        $resp = updateChapter($this, $story, $chapter, [
            'title' => 'New Title',
            'author_note' => '<script>alert(1)</script><p>Note</p>',
            'content' => '<h1>  New <em>Content</em></h1>',
            'published' => '0',
        ]);
        $resp->assertRedirect();

        $storyRefreshed = getStory($story->id);
        expect($storyRefreshed->last_chapter_published_at)->toBeNull();
    });

    it('should add back the story last_published if the last chapter is republished', function () {
        $author = alice($this);
        $story = publicStory('Story F', $author->id);
        $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Ch 6']);

        $this->actingAs($author);
        $resp = updateChapter($this, $story, $chapter, [
            'title' => 'New Title',
            'author_note' => '<script>alert(1)</script><p>Note</p>',
            'content' => '<h1>  New <em>Content</em></h1>',
            'published' => '0',
        ]);
        $resp->assertRedirect();

        $resp = updateChapter($this, $story, $chapter, [
            'title' => 'New Title',
            'author_note' => '<script>alert(1)</script><p>Note</p>',
            'content' => '<h1>  New <em>Content</em></h1>',
            'published' => '1',
        ]);
        $resp->assertRedirect();

        $storyRefreshed = getStory($story->id);
        expect($storyRefreshed->last_chapter_published_at)->not->toBeNull();
    });

    describe('Events', function () {
        it('emits Chapter.Updated with before/after snapshots when editing a chapter', function () {
            $user = alice($this);
            $this->actingAs($user);

            $story = createStoryForAuthor($user->id, ['title' => 'Parent Story']);
            /** @var Chapter $chapter */
            $chapter = createUnpublishedChapter($this, $story, $user, [
                'title' => 'Old Title',
                'content' => '<p>Old content</p>',
            ]);

            $resp = updateChapter($this, $story, $chapter, [
                'title' => 'New Title',
                'author_note' => null,
                'content' => '<p>New content</p>',
                'published' => '0',
            ]);
            $resp->assertRedirect();

            /** @var ChapterUpdated|null $event */
            $event = latestEventOf(ChapterUpdated::name(), ChapterUpdated::class);
            expect($event)->not->toBeNull();
            expect($event->storyId)->toBe($story->id);
            expect($event->before->id)->toBe($chapter->id);
            expect($event->after->title)->toBe('New Title');
            expect($event->after->status)->toBe(Chapter::STATUS_NOT_PUBLISHED);
            expect($event->after->wordCount)->toBeGreaterThan(0);
            expect($event->after->charCount)->toBeGreaterThan(0);
        });

        it('emits Chapter.Published when transitioning from draft to published', function () {
            $user = alice($this);
            $this->actingAs($user);

            $story = createStoryForAuthor($user->id, ['title' => 'Publish Story']);
            $chapter = createUnpublishedChapter($this, $story, $user, [
                'title' => 'To Publish',
                'content' => '<p>Draft content</p>',
                'published' => '0',
            ]);

            $resp = updateChapter($this, $story, $chapter, [
                'title' => 'To Publish',
                'author_note' => null,
                'content' => '<p>Published content</p>',
                'published' => '1',
            ]);
            $resp->assertRedirect();

            /** @var ChapterPublished|null $event */
            $event = latestEventOf(ChapterPublished::name(), ChapterPublished::class);
            expect($event)->not->toBeNull();
            expect($event->storyId)->toBe($story->id);
            expect($event->chapter->id)->toBe($chapter->id);
            expect($event->chapter->status)->toBe(Chapter::STATUS_PUBLISHED);
        });

        it('emits Chapter.Unpublished when transitioning from published to draft', function () {
            $user = alice($this);
            $this->actingAs($user);

            $story = createStoryForAuthor($user->id, ['title' => 'Unpublish Story']);
            $chapter = createPublishedChapter($this, $story, $user, [
                'title' => 'To Unpublish',
                'content' => '<p>Some content</p>',
            ]);

            $resp = updateChapter($this, $story, $chapter, [
                'title' => 'To Unpublish',
                'author_note' => null,
                'content' => '<p>Some content</p>',
                'published' => '0',
            ]);
            $resp->assertRedirect();

            /** @var ChapterUnpublished|null $event */
            $event = latestEventOf(ChapterUnpublished::name(), ChapterUnpublished::class);
            expect($event)->not->toBeNull();
            expect($event->storyId)->toBe($story->id);
            expect($event->chapter->id)->toBe($chapter->id);
            expect($event->chapter->status)->toBe(Chapter::STATUS_NOT_PUBLISHED);
        });
    });

    describe('Scheduled publication (publish_at)', function () {
        it('stores publish_at when editing an unpublished chapter with a future date', function () {
            $author = alice($this);
            $story = publicStory('Sched Story', $author->id);
            $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'Draft Ch']);

            $this->actingAs($author);
            $future = now()->addDay()->format('Y-m-d\TH:i');
            $resp = updateChapter($this, $story, $chapter, [
                'published' => '0',
                'publish_at' => $future,
                'timezone' => 'UTC',
            ]);
            $resp->assertRedirect();

            $chapter->refresh();
            expect($chapter->status)->toBe(Chapter::STATUS_NOT_PUBLISHED)
                ->and($chapter->publish_at)->not->toBeNull();
        });

        it('updates publish_at to a new future date on re-edit', function () {
            $author = alice($this);
            $story = publicStory('Resched Story', $author->id);
            $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'Resched Ch']);

            $chapter->publish_at = now()->addDays(3);
            $chapter->save();

            $this->actingAs($author);
            $newFuture = now()->addDays(7)->format('Y-m-d\TH:i');
            $resp = updateChapter($this, $story, $chapter, [
                'published' => '0',
                'publish_at' => $newFuture,
                'timezone' => 'UTC',
            ]);
            $resp->assertRedirect();

            $chapter->refresh();
            expect($chapter->publish_at)->not->toBeNull();
            expect($chapter->publish_at->gt(now()->addDays(5)))->toBeTrue();
        });

        it('clears publish_at when toggling chapter to published', function () {
            $author = alice($this);
            $story = publicStory('Clear Sched Story', $author->id);
            $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'Will Publish']);

            $chapter->publish_at = now()->addDay();
            $chapter->save();

            $this->actingAs($author);
            $resp = updateChapter($this, $story, $chapter, ['published' => '1']);
            $resp->assertRedirect();

            $chapter->refresh();
            expect($chapter->status)->toBe(Chapter::STATUS_PUBLISHED)
                ->and($chapter->publish_at)->toBeNull();
        });

        it('clears publish_at when explicitly sent as empty on edit', function () {
            $author = alice($this);
            $story = publicStory('Clear Sched2 Story', $author->id);
            $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'Cancel Sched']);

            $chapter->publish_at = now()->addDay();
            $chapter->save();

            $this->actingAs($author);
            $resp = updateChapter($this, $story, $chapter, [
                'published' => '0',
                'publish_at' => '',
                'timezone' => 'UTC',
            ]);
            $resp->assertRedirect();

            $chapter->refresh();
            expect($chapter->publish_at)->toBeNull();
        });

        it('rejects publish_at in the past on edit', function () {
            $author = alice($this);
            $story = publicStory('Past Sched Story', $author->id);
            $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'Past Edit Ch']);

            $this->actingAs($author);
            $past = now()->subHour()->format('Y-m-d\TH:i');
            $resp = $this->from(route('chapters.edit', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]))
                ->put(route('chapters.update', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]), [
                    'title' => 'Past Edit Ch',
                    'content' => '<p>Content</p>',
                    'published' => '0',
                    'publish_at' => $past,
                    'timezone' => 'UTC',
                ]);

            $resp->assertSessionHasErrors(['publish_at']);
        });

        it('redisplays the typed publish_at unshifted after a validation error', function () {
            $author = alice($this);
            $story = publicStory('Flash Sched Story', $author->id);
            $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'Flash Edit Ch']);

            $this->actingAs($author);
            $resp = $this->from(route('chapters.edit', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]))
                ->put(route('chapters.update', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]), [
                    'title' => 'Flash Edit Ch',
                    'content' => '<p>Content</p>',
                    'published' => '0',
                    'publish_at' => '2020-01-01T00:01',
                    'timezone' => 'Europe/Paris',
                ]);

            $resp->assertSessionHasErrors(['publish_at']);
            $page = $this->get(route('chapters.edit', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]));
            // The datetime component converts its UTC value to the browser's local
            // time, so 00:01 Paris must be rendered as the UTC string 2019-12-31T23:01.
            expect($page->getContent())->toMatch('/<input[^>]*type="hidden"[^>]*name="publish_at"[^>]*value="2019-12-31T23:01"/');
        });
    });

    describe('Link handling', function () {
        it('preserves internal links in chapter content', function () {
            config(['app.url' => config('app.url') ?: 'http://localhost']);
            $appHost = parse_url(config('app.url'), PHP_URL_HOST);

            $author = alice($this);
            $story = publicStory('Link Story', $author->id);
            $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Link Ch']);

            $this->actingAs($author);
            $internalUrl = config('app.url') . '/stories/some-story-1';
            $resp = updateChapter($this, $story, $chapter, [
                'content' => '<p>See <a href="' . $internalUrl . '">this story</a> for details.</p>',
            ]);
            $resp->assertRedirect();

            $chapter->refresh();
            expect($chapter->content)->toContain('<a href="' . $internalUrl . '">');
            expect($chapter->content)->toContain('this story</a>');
        });

        it('strips external links but keeps their text in chapter content', function () {
            config(['app.url' => config('app.url') ?: 'http://localhost']);

            $author = alice($this);
            $story = publicStory('Ext Link Story', $author->id);
            $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Ext Ch']);

            $this->actingAs($author);
            $resp = updateChapter($this, $story, $chapter, [
                'content' => '<p>Check <a href="https://evil.com/phish">this link</a> out.</p>',
            ]);
            $resp->assertRedirect();

            $chapter->refresh();
            expect($chapter->content)->not->toContain('evil.com');
            expect($chapter->content)->not->toContain('<a ');
            expect($chapter->content)->toContain('this link');
        });

        it('strips external links but keeps their text in author note', function () {
            config(['app.url' => config('app.url') ?: 'http://localhost']);

            $author = alice($this);
            $story = publicStory('Note Link Story', $author->id);
            $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Note Ch']);

            $this->actingAs($author);
            $resp = updateChapter($this, $story, $chapter, [
                'author_note' => '<p>See <a href="https://external.org">here</a></p>',
                'content' => '<p>Content</p>',
            ]);
            $resp->assertRedirect();

            $chapter->refresh();
            expect($chapter->author_note)->not->toContain('external.org');
            expect($chapter->author_note)->not->toContain('<a ');
            expect($chapter->author_note)->toContain('here');
        });
    });

    describe('Publication state', function () {
        it('clears publish_at when the form is saved without it', function () {
            $author = alice($this);
            $story = publicStory('No Sched Story', $author->id);
            $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'No Sched']);

            $chapter->publish_at = now()->addDay();
            $chapter->save();

            $this->actingAs($author);
            updateChapter($this, $story, $chapter, ['published' => '0'])->assertRedirect();

            expect($chapter->refresh()->publish_at)->toBeNull();
        });

        it('keeps first_published_at when a chapter is unpublished then republished', function () {
            $author = alice($this);
            $story = publicStory('Republish Story', $author->id);
            $chapter = createPublishedChapter($this, $story, $author, ['title' => 'Republish']);
            $firstPublishedAt = $chapter->first_published_at->toDateTimeString();

            $this->travel(2)->days();
            $this->actingAs($author);
            updateChapter($this, $story, $chapter, ['published' => '0'])->assertRedirect();
            expect($chapter->refresh()->first_published_at->toDateTimeString())->toBe($firstPublishedAt);

            updateChapter($this, $story, $chapter->refresh(), ['published' => '1'])->assertRedirect();
            $chapter->refresh();
            expect($chapter->status)->toBe(Chapter::STATUS_PUBLISHED)
                ->and($chapter->first_published_at->toDateTimeString())->toBe($firstPublishedAt);
        });

        it('emits ChapterPublished then ChapterUpdated on first publication', function () {
            $author = alice($this);
            $story = publicStory('Order Story', $author->id);
            $chapter = createUnpublishedChapter($this, $story, $author, ['title' => 'Order']);

            $this->actingAs($author);
            updateChapter($this, $story, $chapter, ['published' => '1'])->assertRedirect();

            $names = collect(app(\App\Domains\Events\Public\Api\EventPublicApi::class)
                ->getEventsByNames([ChapterPublished::name(), ChapterUpdated::name()]))
                ->sortBy(fn ($e) => $e->id())
                ->map(fn ($e) => $e->name())
                ->values()
                ->all();

            expect($names)->toBe([ChapterPublished::name(), ChapterUpdated::name()]);
        });
    });

    describe('Breadcrumbs', function () {
        it('shows Home/Dashboard > Bibliothèque > story link > chapter link > edit label on edit page', function () {
            $author = alice($this);
            $story = publicStory('BC Story', $author->id);
            $chapter = createPublishedChapter($this, $story, $author, ['title' => 'BC Chapter']);

            $this->actingAs($author);
            $resp = $this->get(route('chapters.edit', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]));
            $resp->assertOk();

            $items = breadcrumb_items($resp);
            // Expect at least: root, library, story, chapter, edit
            expect(count($items))->toBeGreaterThanOrEqual(5);

            $storyUrl = route('stories.show', ['slug' => $story->slug]);
            $chapterUrl = route('chapters.show', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]);

            // Library crumb (clickable)
            $indexUrl = route('stories.index');
            $foundLibrary = false;
            foreach ($items as $it) {
                if (($it['href'] ?? null) === $indexUrl) {
                    expect($it['text'])->toEqual(__('shared::navigation.stories'));
                    $foundLibrary = true;
                }
            }
            $this->assertTrue($foundLibrary, 'Library breadcrumb link not found');

            // Story crumb (clickable)
            $foundStory = false; $foundChapter = false;
            foreach ($items as $it) {
                if (($it['href'] ?? null) === $storyUrl) { $foundStory = true; }
                if (($it['href'] ?? null) === $chapterUrl) { $foundChapter = true; }
            }
            $this->assertTrue($foundStory, 'Story breadcrumb link not found');
            $this->assertTrue($foundChapter, 'Chapter breadcrumb link not found');

            // Last crumb should be the Edit label, non-clickable
            $last = $items[count($items) - 1];
            $this->assertNull($last['href'], 'Edit breadcrumb should be non-clickable');
            $this->assertSame(__('story::chapters.edit.breadcrumb'), $last['text']);
        });
    });
});
