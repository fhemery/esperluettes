<?php

use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Story\Public\Events\ChapterCreated;
use App\Domains\Story\Private\Models\Chapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    \Illuminate\Support\Facades\Cache::flush();
});

describe('Creating a chapter', function () {

    it('redirects guests from chapter create page to login', function () {
        $author = alice($this);
        $story = createStoryForAuthor($author->id, ['title' => 'Guest Blocked Story']);

        $resp = $this->get('/stories/' . $story->slug . '/chapters/create');
        $resp->assertRedirect('/login');
    });

    it('denies non-confirmed users from accessing chapter create page', function () {
        $author = alice($this);
        $nonConfirmed = bob($this, roles: [Roles::USER]);
        $this->actingAs($nonConfirmed);

        $story = createStoryForAuthor($author->id, ['title' => 'Blocked']);

        $resp = $this->get('/stories/' . $story->slug . '/chapters/create');
        // CheckRole middleware redirects unauthorized roles to dashboard
        $resp->assertRedirect(route('dashboard'));
    });

    it('allows an author to access chapter create page', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Writable']);

        $resp = $this->get('/stories/' . $story->slug . '/chapters/create');
        $resp->assertOk();
        $resp->assertSee(trans('story::chapters.create.title'));
    });

    it('renders the scheduled publication field empty on create', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Sched Create']);

        $html = $this->get('/stories/' . $story->slug . '/chapters/create')->getContent();

        expect($html)
            ->toMatch('/<input[^>]*type="hidden"[^>]*name="publish_at"[^>]*value=""/')
            ->not->toContain('type="datetime-local"');
    });

    it('create form labels the scheduled publication field', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Labelled Sched']);

        $html = $this->get('/stories/' . $story->slug . '/chapters/create')->getContent();

        expect($html)
            ->toMatch('/<label[^>]*id="publish_at_label"[^>]*for="publish_at"[^>]*>\s*' . preg_quote(trans('story::chapters.form.publish_at.label'), '/') . '/u')
            ->toContain('aria-labelledby="publish_at_label"');
    });

    it('creates a published chapter and redirects to its show page', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'My Story']);

        $payload = [
            'title' => 'Chapter One',
            'author_note' => '<p>Hello <strong>world</strong></p>',
            'content' => '<p>Body</p>',
            // published checkbox defaults to on; sending explicitly for clarity
            'published' => '1',
        ];

        $resp = $this->post('/stories/' . $story->slug . '/chapters', $payload);
        $resp->assertRedirect();

        $chapter = Chapter::query()->firstOrFail();
        expect($chapter->title)->toBe('Chapter One')
            ->and($chapter->status)->toBe(Chapter::STATUS_PUBLISHED)
            ->and($chapter->first_published_at)->not->toBeNull()
            ->and($chapter->slug)->toEndWith('-' . $chapter->id);

        // Show page should be reachable publicly since published
        $show = $this->get(route('chapters.show', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]));
        $show->assertOk();
        $show->assertSee('Chapter One');
    });

    it('should work properly with twice the same chapter name', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'My Story']);

        $payload = [
            'title' => 'Chapter 1',
            'author_note' => '<p>Hello <strong>world</strong></p>',
            'content' => '<p>Body</p>',
            // published checkbox defaults to on; sending explicitly for clarity
            'published' => '1',
        ];
        $this->post('/stories/' . $story->slug . '/chapters', $payload);
        $secondPost = $this->post('/stories/' . $story->slug . '/chapters', $payload);
        $secondPost->assertRedirect();
    });

    it('returns 404 when a non-author tries to create a chapter on someone else\'s story', function () {
        $author = alice($this);
        $other = bob($this);
        $this->actingAs($other);

        $story = createStoryForAuthor($author->id, ['title' => 'Alice\'s']);

        $payload = [
            'title' => 'Should Not Work',
            'content' => '<p>x</p>',
            'published' => '1',
        ];

        $resp = $this->post('/stories/' . $story->slug . '/chapters', $payload);
        $resp->assertNotFound();
        expect(Chapter::query()->count())->toBe(0);
    });

    it('shows validation error when title is empty', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Val Story']);

        $payload = [
            'title' => '',
            'content' => '<p>ok</p>',
            'published' => '1',
        ];

        $resp = $this->from('/stories/' . $story->slug . '/chapters/create')
            ->post('/stories/' . $story->slug . '/chapters', $payload);

        $resp->assertRedirect('/stories/' . $story->slug . '/chapters/create');
        $resp->assertSessionHasErrors(['title']);
        expect(Chapter::query()->count())->toBe(0);
    });

    it('shows validation error when title contains only whitespace', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Val Story']);

        $payload = [
            'title' => '   ',
            'content' => '<p>ok</p>',
        ];

        $resp = $this->from('/stories/' . $story->slug . '/chapters/create')
            ->post('/stories/' . $story->slug . '/chapters', $payload);

        $resp->assertRedirect('/stories/' . $story->slug . '/chapters/create');
        $resp->assertSessionHasErrors(['title']);
        expect(Chapter::query()->count())->toBe(0);
    });

    it('shows validation error when title is too long (>255)', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Val Story']);

        $payload = [
            'title' => str_repeat('a', 256),
            'content' => '<p>ok</p>',
        ];

        $resp = $this->from('/stories/' . $story->slug . '/chapters/create')
            ->post('/stories/' . $story->slug . '/chapters', $payload);

        $resp->assertRedirect('/stories/' . $story->slug . '/chapters/create');
        $resp->assertSessionHasErrors(['title']);
        expect(Chapter::query()->count())->toBe(0);
    });

    it('shows validation error when content is empty', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Val Story']);

        $payload = [
            'title' => 'Valid Title',
            'content' => '',
        ];

        $resp = $this->from('/stories/' . $story->slug . '/chapters/create')
            ->post('/stories/' . $story->slug . '/chapters', $payload);

        $resp->assertRedirect('/stories/' . $story->slug . '/chapters/create');
        $resp->assertSessionHasErrors(['content']);
        expect(Chapter::query()->count())->toBe(0);
    });

    // note: additional logical length validations may be added in service later; current tests
    // focus on request rules and explicit service checks covered elsewhere.

    it('accepts author_note logical length exactly 1000 characters', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Len Test OK']);

        $exactPlain = str_repeat('a', 1000);
        $payload = [
            'title' => 'Len Chap OK',
            'author_note' => '<p>' . $exactPlain . '</p>',
            'content' => '<p>ok</p>',
            'published' => '1',
        ];

        $resp = $this->from('/stories/' . $story->slug . '/chapters/create')
            ->post('/stories/' . $story->slug . '/chapters', $payload);

        $resp->assertRedirect();
        expect(Chapter::query()->count())->toBe(1);
    });

    it('validates that author_note logical length must be <= 1000 characters', function () {
        $user = alice($this);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Len Test']);

        // Build an author_note that exceeds 1000 chars after strip_tags
        $longPlain = str_repeat('a', 1001);
        $payload = [
            'title' => 'Len Chap',
            'author_note' => '<p>' . $longPlain . '</p>',
            'content' => '<p>ok</p>',
            'published' => '1',
        ];

        $resp = $this->from('/stories/' . $story->slug . '/chapters/create')
            ->post('/stories/' . $story->slug . '/chapters', $payload);

        $resp->assertRedirect('/stories/' . $story->slug . '/chapters/create');
        $resp->assertSessionHasErrors(['author_note']);
        expect(Chapter::query()->count())->toBe(0);
    });

    it('strips external links and disallowed tags from the text and the note', function () {
        config(['app.url' => config('app.url') ?: 'http://localhost']);
        $user = alice($this);
        $story = createStoryForAuthor($user->id, ['title' => 'Sanitized Story']);

        createPublishedChapter($this, $story, $user, [
            'content' => '<p>Read <a href="https://evil.com/x">this text</a><script>alert(1)</script></p>',
            'author_note' => '<p>See <a href="https://external.org">that note</a><script>alert(2)</script></p>',
        ]);

        $chapter = Chapter::query()->firstOrFail();
        expect($chapter->content)->toContain('this text')
            ->not->toContain('evil.com')
            ->not->toContain('<a ')
            ->not->toContain('<script')
            ->not->toContain('alert(1)');
        expect($chapter->author_note)->toContain('that note')
            ->not->toContain('external.org')
            ->not->toContain('<a ')
            ->not->toContain('<script')
            ->not->toContain('alert(2)');
    });

    it('stores a null note when it holds only empty tags', function () {
        $user = alice($this);
        $story = createStoryForAuthor($user->id, ['title' => 'Empty Note Story']);

        createPublishedChapter($this, $story, $user, ['author_note' => '<p><br></p><p>  </p>']);

        expect(Chapter::query()->firstOrFail()->author_note)->toBeNull();
    });

    describe('Events', function () {
        it('is emitted when creating a draft chapter', function () {
            $user = alice($this, roles: [Roles::USER_CONFIRMED]);
            $this->actingAs($user);

            $story = createStoryForAuthor($user->id, ['title' => 'Event Story']);

            $payload = validChapterPayload([
                'title' => 'My First Chapter',
                'content' => '<p>Some words here</p>',
            ]);

            $resp = $this->post(route('chapters.store', ['storySlug' => $story->slug]), $payload);
            $resp->assertRedirect();

            /** @var Chapter $chapter */
            $chapter = Chapter::query()->latest('id')->firstOrFail();

            /** @var ChapterCreated|null $event */
            $event = latestEventOf(ChapterCreated::name(), ChapterCreated::class);
            expect($event)->not->toBeNull();
            expect($event->storyId)->toBe($story->id);
            expect($event->chapter->id)->toBe($chapter->id);
            expect($event->chapter->title)->toBe('My First Chapter');
            expect($event->chapter->slug)->toBe($chapter->slug);
            expect($event->chapter->sortOrder)->toBe($chapter->sort_order);
            expect($event->chapter->status)->toBe($chapter->status);
            // sanity check counts are positive
            expect($event->chapter->wordCount)->toBeGreaterThan(0);
            expect($event->chapter->charCount)->toBeGreaterThan(0);
        });
    });

    describe('Scheduled publication (publish_at)', function () {
        it('stores publish_at when creating an unpublished chapter with a future date', function () {
            $user = alice($this);
            $this->actingAs($user);
            $story = createStoryForAuthor($user->id, ['title' => 'Sched Story']);

            $future = now()->addDay()->format('Y-m-d\TH:i');
            $resp = $this->post('/stories/' . $story->slug . '/chapters', [
                'title' => 'Scheduled Chapter',
                'content' => '<p>Body</p>',
                'publish_at' => $future,
                'timezone' => 'UTC',
            ]);
            $resp->assertRedirect();

            $chapter = Chapter::query()->firstOrFail();
            expect($chapter->status)->toBe(Chapter::STATUS_NOT_PUBLISHED)
                ->and($chapter->publish_at)->not->toBeNull();
        });

        it('clears publish_at when creating with published toggle ON', function () {
            $user = alice($this);
            $this->actingAs($user);
            $story = createStoryForAuthor($user->id, ['title' => 'Pub Story']);

            $future = now()->addDay()->format('Y-m-d\TH:i');
            $resp = $this->post('/stories/' . $story->slug . '/chapters', [
                'title' => 'Published Chapter',
                'content' => '<p>Body</p>',
                'published' => '1',
                'publish_at' => $future,
                'timezone' => 'UTC',
            ]);
            $resp->assertRedirect();

            $chapter = Chapter::query()->firstOrFail();
            expect($chapter->status)->toBe(Chapter::STATUS_PUBLISHED)
                ->and($chapter->publish_at)->toBeNull();
        });

        it('rejects publish_at in the past on creation', function () {
            $user = alice($this);
            $this->actingAs($user);
            $story = createStoryForAuthor($user->id, ['title' => 'Past Story']);

            $past = now()->subHour()->format('Y-m-d\TH:i');
            $resp = $this->from('/stories/' . $story->slug . '/chapters/create')
                ->post('/stories/' . $story->slug . '/chapters', [
                    'title' => 'Past Chapter',
                    'content' => '<p>Body</p>',
                    'publish_at' => $past,
                    'timezone' => 'UTC',
                ]);

            $resp->assertRedirect('/stories/' . $story->slug . '/chapters/create');
            $resp->assertSessionHasErrors(['publish_at']);
            expect(Chapter::query()->count())->toBe(0);
        });

        it('accepts null publish_at on a plain draft', function () {
            $user = alice($this);
            $this->actingAs($user);
            $story = createStoryForAuthor($user->id, ['title' => 'Draft Story']);

            $resp = $this->post('/stories/' . $story->slug . '/chapters', [
                'title' => 'Plain Draft',
                'content' => '<p>Body</p>',
            ]);
            $resp->assertRedirect();

            $chapter = Chapter::query()->firstOrFail();
            expect($chapter->status)->toBe(Chapter::STATUS_NOT_PUBLISHED)
                ->and($chapter->publish_at)->toBeNull();
        });
    });

    it('rejects chapter creation with 403 when no chapter credits are left (after 5 creations)', function () {
        $user = alice($this, roles: [Roles::USER_CONFIRMED]);
        $this->actingAs($user);
        $story = createStoryForAuthor($user->id, ['title' => 'Quota Story']);

        // Consume the 5 initial credits
        createUnpublishedChapter($this, $story, $user, ['title' => 'C1']);
        createUnpublishedChapter($this, $story, $user, ['title' => 'C2']);
        createUnpublishedChapter($this, $story, $user, ['title' => 'C3']);
        createUnpublishedChapter($this, $story, $user, ['title' => 'C4']);
        createUnpublishedChapter($this, $story, $user, ['title' => 'C5']);

        // Attempt the 6th should be forbidden (service throws AuthorizationException → 403)
        $payload = validChapterPayload([
            'title' => 'C6',
            'content' => '<p>Some content</p>',
        ]);

        $resp = $this->post(route('chapters.store', ['storySlug' => $story->slug]), $payload);
        $resp->assertStatus(403);

        // Ensure DB did not create a 6th chapter
        expect(\App\Domains\Story\Private\Models\Chapter::query()->count())->toBe(5);
    });
});
