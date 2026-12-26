<?php

use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Private\Models\Story;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Create a Story and attach the given author as 'author' collaborator.
 */
function createStoryForAuthor(int $authorId, array $attributes = []): Story
{
    $title = $attributes['title'] ?? 'Untitled Story';
    $slugBase = Story::generateSlugBase($title);

    $story = new Story([
        'created_by_user_id' => $authorId, // audit only
        'title' => $title,
        'slug' => $attributes['slug'] ?? $slugBase,
        // Column is NOT NULL in schema; default to empty string in tests
        'description' => $attributes['description'] ?? '',
        'visibility' => $attributes['visibility'] ?? Story::VIS_PUBLIC,
        'tw_disclosure' => $attributes['tw_disclosure'] ?? Story::TW_NO_TW,
        'last_chapter_published_at' => $attributes['last_chapter_published_at'] ?? null,
        'story_ref_type_id' => $attributes['story_ref_type_id'] ?? defaultRefType()->id,
        'story_ref_audience_id' => $attributes['story_ref_audience_id'] ?? defaultRefAudience()->id,
        'story_ref_copyright_id' => $attributes['story_ref_copyright_id'] ?? defaultRefCopyright()->id,
        'story_ref_status_id' => $attributes['story_ref_status_id'] ?? null,
        'story_ref_feedback_id' => $attributes['story_ref_feedback_id'] ?? null,
        'is_excluded_from_events' => $attributes['is_excluded_from_events'] ?? false,
    ]);
    $story->save();

    // Attach default genre(s) if provided in attributes, else attach one default to satisfy relational expectations in some tests
    $genreIds = $attributes['story_ref_genre_ids'] ?? [$attributes['story_ref_genre_id'] ?? null];
    $genreIds = array_values(array_filter(array_map(fn($v) => $v ? (int)$v : null, (array)$genreIds)));
    if (empty($genreIds)) {
        $genreIds = [defaultRefGenre()->id];
    }
    $now = now();
    foreach ($genreIds as $gid) {
        DB::table('story_genres')->insert([
            'story_id' => $story->id,
            'story_ref_genre_id' => $gid,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    // Attach default trigger warning(s) if provided in attributes, else attach one default to satisfy relational expectations in some tests
    $twIds = $attributes['story_ref_trigger_warning_ids'] ?? [$attributes['story_ref_trigger_warning_ids'] ?? null];
    $twIds = array_values(array_filter(array_map(fn($v) => $v ? (int)$v : null, (array)$twIds)));
    if (!empty($twIds)) {
        $now = now();
        foreach ($twIds as $tid) {
            DB::table('story_trigger_warnings')->insert([
                'story_id' => $story->id,
                'story_ref_trigger_warning_id' => $tid,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    // Ensure slug ends with id suffix (same behavior as service/store)
    if (!str_ends_with($story->slug, '-' . $story->id)) {
        $story->slug = $slugBase . '-' . $story->id;
        $story->save();
    }

    // Attach author to pivot
    DB::table('story_collaborators')->insert([
        'story_id' => $story->id,
        'user_id' => $authorId,
        'role' => 'author',
        'invited_by_user_id' => $authorId,
        'invited_at' => now(),
        'accepted_at' => now(),
    ]);

    return $story;
}

function publicStory(string $title, int $authorId, array $attributes = []): Story
{
    return createStoryForAuthor($authorId, array_merge(['title' => $title, 'visibility' => Story::VIS_PUBLIC], $attributes));
}

function privateStory(string $title, int $authorId, array $attributes = []): Story
{
    return createStoryForAuthor($authorId, array_merge(['title' => $title, 'visibility' => Story::VIS_PRIVATE], $attributes));
}

function communityStory(string $title, int $authorId, array $attributes = []): Story
{
    return createStoryForAuthor($authorId, array_merge(['title' => $title, 'visibility' => Story::VIS_COMMUNITY], $attributes));
}

function getStory(int $id): Story
{
    return Story::query()->findOrFail($id);
}

/**
 * Build a valid payload for story create/update; override any field to test specific validation scenarios.
 */
function validStoryPayload(array $overrides = []): array
{
    $type = defaultRefType();
    $audience = defaultRefAudience();
    $copyright = defaultRefCopyright();
    $genre = defaultRefGenre();

    return array_merge([
        'title' => 'Valid',
        'description' => generateDummyText(150),
        'visibility' => Story::VIS_PUBLIC,
        'story_ref_type_id' => $type->id,
        'story_ref_audience_id' => $audience->id,
        'story_ref_copyright_id' => $copyright->id,
        'story_ref_genre_ids' => [$genre->id],
        'story_ref_feedback_id' => null,
        'tw_disclosure' => Story::TW_NO_TW,
    ], $overrides);
}

/**
 * Build a valid payload for chapter create; override fields as needed.
 */
function validChapterPayload(array $overrides = []): array
{
    return array_merge([
        'title' => 'Chapter Title',
        'author_note' => null,
        'content' => '<p>Content</p>',
        // 'published' => '1' // set in published helper
    ], $overrides);
}

/**
 * Create a published chapter for a story through the real HTTP endpoint.
 * Returns the freshly persisted Chapter model.
 */
function createPublishedChapter(TestCase $t, Story $story, Authenticatable $author, array $overrides = []): Chapter
{
    $t->actingAs($author);
    $payload = validChapterPayload(array_merge(['published' => '1'], $overrides));
    $t->post('/stories/' . $story->slug . '/chapters', $payload)->assertRedirect();
    return Chapter::query()->latest('id')->firstOrFail();
}

/**
 * Create an unpublished chapter for a story through the real HTTP endpoint.
 */
function createUnpublishedChapter(TestCase $t, Story $story, Authenticatable $author, array $overrides = []): Chapter
{
    $t->actingAs($author);
    $payload = validChapterPayload($overrides); // no 'published' key -> draft
    $t->post('/stories/' . $story->slug . '/chapters', $payload)->assertRedirect();
    return Chapter::query()->latest('id')->firstOrFail();
}

/**
 * Update a chapter through the real HTTP endpoint.
 * Returns the test response for further assertions.
 */
function updateChapter(TestCase $t, Story $story, Chapter $chapter, array $overrides = []): \Illuminate\Testing\TestResponse
{
    $payload = array_merge([
        'title' => $chapter->title,
        'author_note' => $chapter->author_note,
        'content' => $chapter->content,
        'published' => $chapter->status === Chapter::STATUS_PUBLISHED ? '1' : '0',
    ], $overrides);
    return $t->put('/stories/' . $story->slug . '/chapters/' . $chapter->slug, $payload);
}

/**
 * Helpers to toggle logged reading state through real HTTP endpoints in tests.
 */
function markAsRead($test, Chapter $chapter)
{
    return $test->post(route('chapters.read.mark', [
        'storySlug' => $chapter->story->slug,
        'chapterSlug' => $chapter->slug,
    ]));
}

function markAsUnread($test, Chapter $chapter)
{
    return $test->delete(route('chapters.read.unmark', [
        'storySlug' => $chapter->story->slug,
        'chapterSlug' => $chapter->slug,
    ]));
}

function setUserCredits(int $userId, int $credits): void
{
    DB::table('story_chapter_credits')
        ->where('user_id', $userId)
        ->update([
            'credits_gained' => $credits,
            'updated_at' => now(),
        ]);
}

/**
 * Set the user's available chapter credits to exactly $available, whatever was spent before.
 */
function setAvailableCredits(int $userId, int $available): void
{
    DB::table('story_chapter_credits')
        ->where('user_id', $userId)
        ->update([
            'credits_gained' => $available,
            'credits_spent' => 0,
            'updated_at' => now(),
        ]);
}

function addCollaborator(int $storyId, int $userId, string $role = 'author'): void
{
    DB::table('story_collaborators')->insert([
        'story_id' => $storyId,
        'user_id' => $userId,
        'role' => $role,
        'invited_by_user_id' => $userId,
        'invited_at' => now(),
        'accepted_at' => now(),
    ]);
}

/**
 * Change a story visibility to the requested value (e.g. 'public', 'community', 'private').
 */
function setStoryVisibility(int $storyId, string $visibility): void
{
    DB::table('stories')
        ->where('id', $storyId)
        ->update([
            'visibility' => $visibility,
            'updated_at' => now(),
        ]);
}

function deleteStory(int $storyId): void
{
    DB::table('stories')
        ->where('id', $storyId)
        ->delete();
}

function copyGuardAttributes(): array
{
    return ['x-on:copy.prevent', 'x-on:cut.prevent', 'x-on:dragstart.prevent'];
}

function viewChapterAs(TestCase $t, $viewer, ?callable $setup = null)
{
    $author = alice($t);
    $story = publicStory('Guarded Story', $author->id);
    $chapter = createPublishedChapter($t, $story, $author);
    if ($setup) {
        $setup($story, $viewer);
    }
    if ($viewer === null) {
        Auth::logout();
    } else {
        $t->actingAs($viewer);
    }

    return $t->get(route('chapters.show', ['storySlug' => $story->slug, 'chapterSlug' => $chapter->slug]))->assertOk();
}

function assertCopyGuarded($resp): void
{
    foreach (copyGuardAttributes() as $attr) {
        $resp->assertSee($attr, false);
    }
}

function assertNotCopyGuarded($resp): void
{
    foreach (copyGuardAttributes() as $attr) {
        $resp->assertDontSee($attr, false);
    }
}

function draftApi(): \App\Domains\Story\Public\Api\StoryPublicApi
{
    return app(\App\Domains\Story\Public\Api\StoryPublicApi::class);
}

/** The raw `story_chapters` row, to prove a refused call changed nothing. */
function chapterRow(int $chapterId): array
{
    return (array) DB::table('story_chapters')->where('id', $chapterId)->first();
}

/**
 * Expect the callback to throw a ChapterDraftException with the given reason.
 */
function expectDraftRefusal(callable $call, \App\Domains\Story\Public\Contracts\ChapterDraftRefusal $reason): void
{
    try {
        $call();
    } catch (\App\Domains\Story\Public\Contracts\ChapterDraftException $e) {
        expect($e->reason)->toBe($reason);
        return;
    }
    test()->fail('Expected a ChapterDraftException with reason ' . $reason->name);
}
