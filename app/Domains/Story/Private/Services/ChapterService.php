<?php

namespace App\Domains\Story\Private\Services;

use App\Domains\Shared\Support\SlugWithId;
use App\Domains\Shared\Support\SparseReorder;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use App\Domains\Story\Private\Http\Requests\ChapterRequest;
use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Private\Models\Story;
use App\Domains\Events\Public\Api\EventBus;
use App\Domains\Story\Public\Events\ChapterCreated;
use App\Domains\Story\Public\Events\ChapterUpdated;
use App\Domains\Story\Public\Events\ChapterPublished;
use App\Domains\Story\Public\Events\ChapterUnpublished;
use App\Domains\Story\Public\Events\ChapterUnpublishedByModeration;
use App\Domains\Story\Public\Events\ChapterContentModerated;
use App\Domains\Story\Public\Contracts\AuthoredChapterDto;
use App\Domains\Story\Public\Events\DTO\ChapterSnapshot;
use App\Domains\Story\Public\Notifications\CoAuthorChapterCreatedNotification;
use App\Domains\Story\Public\Notifications\CoAuthorChapterUpdatedNotification;
use App\Domains\Story\Public\Notifications\CoAuthorChapterDeletedNotification;
use App\Domains\Story\Public\Notifications\ChapterScheduledPublishedNotification;
use App\Domains\Comment\Public\Api\CommentMaintenancePublicApi;
use App\Domains\Notification\Public\Api\NotificationPublicApi;
use App\Domains\Story\Private\Services\ChapterCreditService;
use App\Domains\Story\Private\Support\ChapterContentResolver;
use App\Domains\Story\Private\Support\ChapterFields;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ChapterService
{
    public function __construct(
        private readonly CommentMaintenancePublicApi $comments,
        private readonly EventBus $eventBus,
        private readonly ChapterCreditService $credits,
        private readonly NotificationPublicApi $notifications,
        private readonly ProfilePublicApi $profiles,
        private readonly ChapterContentResolver $contentResolver,
    ) {}

    public function createChapter(Story $story, ChapterRequest $request, int $userId): Chapter
    {
        $title = (string) $request->input('title');
        $authorNoteHtml = $request->input('author_note');

        // Enforce chapter credits: must have at least 1 available to create
        $available = $this->credits->availableForUser($userId);
        if ($available <= 0) {
            throw new \Illuminate\Auth\Access\AuthorizationException('No chapter credits left. Comment other chapters to earn more.');
        }

        // Creation costs 1, plus 1 per freshly uploaded image. Checked before
        // resolve() stores anything, so a rejected save stores no file.
        $cost = 1 + $this->contentResolver->countNewUploads($request->all());
        $this->assertCanAfford($cost, $available);

        $content = $this->contentResolver->resolve($request->all(), $userId, $story, null);
        $published = (bool)($request->boolean('published', false));
        $publishAt = (!$published && $request->input('publish_at'))
            ? now()->parse($request->input('publish_at'))
            : null;

        return DB::transaction(function () use ($story, $title, $authorNoteHtml, $content, $published, $publishAt, $userId, $cost) {
            // Spend first: a lost race throws and rolls back before any write or event.
            if (!$this->credits->trySpend($userId, $cost)) {
                $this->throwInsufficientCredits($cost, $this->credits->availableForUser($userId));
            }

            return $this->persistNewChapter(
                $story,
                new ChapterFields($title, $authorNoteHtml, $content['content'], $content['content_blocks']),
                $published,
                $publishAt,
                $userId,
            );
        });
    }

    /**
     * Writes a new chapter from already sanitised fields, emits its events and
     * notifies co-authors. Reads no request and spends no credit: call it inside
     * the caller's transaction, after any credit spend.
     */
    public function persistNewChapter(Story $story, ChapterFields $fields, bool $published, ?Carbon $publishAt, int $actorId): Chapter
    {
        $title = $fields->title;

        // compute sparse sort order
        $maxOrder = (int) (Chapter::where('story_id', $story->id)->max('sort_order') ?? 0);
        $sortOrder = $maxOrder + 100;

        // temporary slug base (without id)
        $slugBase = Str::slug($title);

        $chapter = new Chapter();
        $chapter->story_id = $story->id;
        $chapter->title = $title;
        // Use a temporary unique slug to satisfy the unique index on first insert,
        // then replace with the canonical slug including the -id suffix after we have the id.
        // Keep it under 255 chars to avoid DB errors.
        $tmpSlug = Str::limit($slugBase, 240, '') . '-' . Str::lower(Str::random(12));
        $chapter->slug = $tmpSlug; // will update with id suffix after save
        $chapter->author_note = $fields->authorNote;
        $chapter->content = $fields->content;
        $chapter->content_blocks = $fields->contentBlocks;
        $chapter->sort_order = $sortOrder;
        $chapter->status = $published ? Chapter::STATUS_PUBLISHED : Chapter::STATUS_NOT_PUBLISHED;

        if ($published) {
            $chapter->first_published_at = now();
            $chapter->publish_at = null;
        } else {
            $chapter->publish_at = $publishAt;
        }

        // Any authoring action counts as an edit
        $chapter->last_edited_at = now();
        $chapter->save();

        // update slug with -id suffix and ensure global uniqueness
        $chapter->slug = SlugWithId::build($slugBase, $chapter->id);
        $chapter->save();

        // Update story.last_chapter_published_at only on first publish
        if ($published && $chapter->first_published_at) {
            $this->updateStoryLastPublished($story);
        }

        // Emit Chapter.Created with a lightweight snapshot
        $this->eventBus->emit(new ChapterCreated(
            storyId: (int) $story->id,
            chapter: ChapterSnapshot::fromModel($chapter),
        ));

        // Notify co-authors about the new chapter
        $this->notifyCoAuthorsOfChapterChange($story, $actorId, 'created', $title, $chapter->slug);

        return $chapter;
    }

    /**
     * Lightweight accessor to retrieve a Chapter by its id.
     */
    public function getChapterById(int $chapterId): ?Chapter
    {
        return Chapter::query()->find($chapterId);
    }

    /**
     * Return the id of the story owning the given chapter, or null if unknown.
     */
    public function getStoryIdByChapterId(int $chapterId): ?int
    {
        $storyId = Chapter::query()->whereKey($chapterId)->value('story_id');

        return $storyId === null ? null : (int) $storyId;
    }


    /**
     * Empty the chapter content (set to empty string, not null) by slug.
     */
    public function emptyContentBySlug(string $slug): void
    {
        DB::transaction(function () use ($slug) {
            /** @var Chapter|null $chapter */
            $chapter = Chapter::query()->where('slug', $slug)->first();
            if (!$chapter) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Chapter not found');
            }

            // Both fields must go: clearing only `content` would leave the
            // moderated text in the blocks, and the next ordinary save would
            // render it back.
            $chapter->content = '';
            $chapter->content_blocks = null;
            $chapter->save();

            $this->eventBus->emit(new ChapterContentModerated(
                storyId: (int)$chapter->story_id,
                chapterId: (int)$chapter->id,
                title: (string)$chapter->title,
            ));
        });
    }


    /**
     * Unpublish a chapter by its canonical slug. No-op if already not published.
     */
    public function unpublishBySlug(string $slug): Story
    {
        return DB::transaction(function () use ($slug) {
            /** @var Chapter|null $chapter */
            $chapter = Chapter::query()->where('slug', $slug)->first();
            if (!$chapter) {
                throw new \Illuminate\Database\Eloquent\ModelNotFoundException('Chapter not found');
            }

            /** @var Story $story */
            $story = Story::query()->findOrFail((int)$chapter->story_id);

            $wasPublished = $chapter->status === Chapter::STATUS_PUBLISHED;
            if ($wasPublished) {
                $chapter->status = Chapter::STATUS_NOT_PUBLISHED;
                $chapter->save();

                // Emit base domain transition event
                $this->eventBus->emit(new ChapterUnpublished(
                    storyId: (int) $story->id,
                    chapter: \App\Domains\Story\Public\Events\DTO\ChapterSnapshot::fromModel($chapter),
                ));

                // Update story last published timestamp when transitions happen
                $this->updateStoryLastPublished($story);
            }

            // Emit moderation event even if already unpublished? Align with Story tests -> emit on action.
            $this->eventBus->emit(new ChapterUnpublishedByModeration(
                storyId: (int)$story->id,
                chapterId: (int)$chapter->id,
                title: (string)$chapter->title,
            ));
            return $story;
        });
    }

    /**
     * Reorder chapters of a story using SparseReorder and persist only changed rows.
     * @return array<int,int> changes map id => new sort_order
     */
    public function reorderChapters(Story $story, array $orderedIds, int $step = 100): array
    {
        return DB::transaction(function () use ($story, $orderedIds, $step) {
            $chapters = Chapter::query()
                ->where('story_id', $story->id)
                ->orderBy('sort_order')
                ->get()
                ->all();

            // Compute changes (throws if not a permutation)
            $changes = SparseReorder::computeChanges($chapters, $orderedIds, $step);

            if (!empty($changes)) {
                foreach ($changes as $id => $newOrder) {
                    Chapter::where('story_id', $story->id)
                        ->where('id', $id)
                        ->update(['sort_order' => $newOrder]);
                }
            }

            return $changes;
        });
    }

    public function updateChapter(Story $story, Chapter $chapter, ChapterRequest $request, int $userId): Chapter
    {
        $title = (string) $request->input('title');
        $authorNoteHtml = $request->input('author_note'); // purified or null

        // Editing is free; each freshly uploaded image costs 1 credit, checked
        // before resolve() stores anything.
        $cost = $this->contentResolver->countNewUploads($request->all());
        if ($cost > 0) {
            $this->assertCanAfford($cost, $this->credits->availableForUser($userId));
        }

        $content = $this->contentResolver->resolve($request->all(), $userId, $story, $chapter);
        $published = (bool)($request->boolean('published', false));
        $publishAt = (!$published && $request->input('publish_at'))
            ? now()->parse($request->input('publish_at'))
            : null;

        return DB::transaction(function () use ($story, $chapter, $title, $authorNoteHtml, $content, $published, $publishAt, $userId, $cost) {
            // Spend first: a lost race throws and rolls back before any write or event.
            if (!$this->credits->trySpend($userId, $cost)) {
                $this->throwInsufficientCredits($cost, $this->credits->availableForUser($userId));
            }

            return $this->persistChapterChanges(
                $story,
                $chapter,
                new ChapterFields($title, $authorNoteHtml, $content['content'], $content['content_blocks']),
                $published,
                $publishAt,
                $userId,
            );
        });
    }

    /**
     * Writes a chapter's changes from already sanitised fields, emits its events
     * and notifies co-authors. Reads no request and spends no credit: call it
     * inside the caller's transaction, after any credit spend.
     */
    public function persistChapterChanges(Story $story, Chapter $chapter, ChapterFields $fields, bool $published, ?Carbon $publishAt, int $actorId): Chapter
    {
        // Snapshot BEFORE changes
        $before = ChapterSnapshot::fromModel($chapter);
        $wasPublished = $chapter->status === Chapter::STATUS_PUBLISHED;
        $publishChanged = $wasPublished !== $published;

        // Update basics
        $chapter->title = $fields->title;
        $chapter->author_note = $fields->authorNote;
        $chapter->content = $fields->content;
        $chapter->content_blocks = $fields->contentBlocks;
        $chapter->status = $published ? Chapter::STATUS_PUBLISHED : Chapter::STATUS_NOT_PUBLISHED;

        // Handle first publish timestamp and publish_at scheduling
        $firstPublishedNow = false;
        if ($published && !$wasPublished && $chapter->first_published_at === null) {
            $chapter->first_published_at = now();
            $firstPublishedNow = true;
        }
        if ($published) {
            $chapter->publish_at = null;
        } else {
            $chapter->publish_at = $publishAt;
        }

        // Regenerate slug base but keep id suffix stable
        $slugBase = Str::slug($fields->title);
        $chapter->slug = SlugWithId::build($slugBase, $chapter->id);

        // Mark content as edited for display purposes
        $chapter->last_edited_at = now();
        $chapter->save();

        // Update story.last_chapter_published_at only if this request performed the first publish
        if ($firstPublishedNow || $publishChanged) {
            $this->updateStoryLastPublished($story);
        }

        // Snapshot AFTER changes
        $after = ChapterSnapshot::fromModel($chapter);

        // Emit Chapter.Published/Unpublished transitions on status change
        if ($publishChanged) {
            if ($published) {
                $this->eventBus->emit(new ChapterPublished(
                    storyId: (int) $story->id,
                    chapter: $after,
                ));
            } else {
                $this->eventBus->emit(new ChapterUnpublished(
                    storyId: (int) $story->id,
                    chapter: $after,
                ));
            }
        }

        // Emit update event with before/after
        $this->eventBus->emit(new ChapterUpdated(
            storyId: (int) $story->id,
            before: $before,
            after: $after,
        ));

        // Notify co-authors about the chapter update
        $this->notifyCoAuthorsOfChapterChange($story, $actorId, 'updated', $fields->title, $chapter->slug);

        return $chapter;
    }

    private function assertCanAfford(int $cost, int $available): void
    {
        if ($available < $cost) {
            $this->throwInsufficientCredits($cost, $available);
        }
    }

    private function throwInsufficientCredits(int $cost, int $available): never
    {
        throw ValidationException::withMessages([
            'credits' => __('story::validation.chapter.credits.insufficient', [
                'cost' => $cost,
                'balance' => max(0, $available),
            ]),
        ]);
    }

    // sanitizeAndValidate no longer needed; inputs are prepared in the FormRequest

    /**
     * Return chapters to display on story show page, filtered by viewer visibility,
     * with minimal selected fields and correct ordering.
     *
     * @return \Illuminate\Support\Collection<int, Chapter>
     */
    public function getChapters(Story $story, ?int $viewerId): \Illuminate\Support\Collection
    {
        $isAuthor = $story->isAuthor($viewerId);

        return $story->chapters()
            ->select(['id','title','slug','status','sort_order','reads_logged_count','word_count','character_count','last_edited_at'])
            ->when(!$isAuthor, fn($q) => $q->where('status', Chapter::STATUS_PUBLISHED))
            ->orderBy('sort_order','asc')
            ->get();
    }

    /**
     * Publish a single chapter via scheduled automation. Emits events and notifies author.
     * No-op if the chapter is already published.
     */
    public function publishScheduledChapter(Chapter $chapter): void
    {
        if ($chapter->status === Chapter::STATUS_PUBLISHED) {
            return;
        }

        DB::transaction(function () use ($chapter) {
            /** @var Story $story */
            $story = Story::query()->findOrFail((int) $chapter->story_id);

            $before = ChapterSnapshot::fromModel($chapter);

            $chapter->status = Chapter::STATUS_PUBLISHED;
            if ($chapter->first_published_at === null) {
                $chapter->first_published_at = now();
            }
            $chapter->publish_at = null;
            $chapter->last_edited_at = now();
            $chapter->save();

            $this->updateStoryLastPublished($story);

            $after = ChapterSnapshot::fromModel($chapter);

            $this->eventBus->emit(new ChapterPublished(
                storyId: (int) $story->id,
                chapter: $after,
            ));

            $this->eventBus->emit(new ChapterUpdated(
                storyId: (int) $story->id,
                before: $before,
                after: $after,
            ));

            // Notify all authors of the story that the chapter was auto-published
            $authorIds = $story->authors()->pluck('user_id')->map(fn($id) => (int) $id)->all();
            if (!empty($authorIds)) {
                $notification = new ChapterScheduledPublishedNotification(
                    storyTitle: (string) $story->title,
                    storySlug: (string) $story->slug,
                    chapterTitle: (string) $chapter->title,
                    chapterSlug: (string) $chapter->slug,
                );
                $this->notifications->createNotification($authorIds, $notification, null);
            }
        });
    }

    /**
     * Recompute and persist story.last_chapter_published_at if a newer first publish exists.
     */
    private function updateStoryLastPublished(Story $story): void
    {
        $latest = Chapter::where('story_id', $story->id)
            ->where('status', Chapter::STATUS_PUBLISHED)
            ->whereNotNull('first_published_at')
            ->max('first_published_at') ?? null;
        $story->last_chapter_published_at = $latest;
        $story->save();
    }

    /**
     * Hard delete a chapter. Do not recompute story.last_chapter_published_at (immutability per US-032/US-043).
     */
    public function deleteChapter(Story $story, Chapter $chapter, int $userId): void
    {
        DB::transaction(function () use ($story, $chapter, $userId) {
            // Safety: ensure chapter belongs to the story
            if ((int)$chapter->story_id !== (int)$story->id) {
                throw new \InvalidArgumentException('Chapter does not belong to given story');
            }

            // Capture snapshot before deletion for event payload
            $snapshot = ChapterSnapshot::fromModel($chapter);
            $chapterTitle = (string) $chapter->title;

            // Purge comments for this chapter (hard delete via maintenance API)
            $this->comments->deleteFor('chapter', (int) $chapter->id);

            // Rely on FK cascade to delete related reading_progress rows
            $chapter->forceDelete();

            $this->updateStoryLastPublished($story);

            // Emit Chapter.Deleted event
            $this->eventBus->emit(new \App\Domains\Story\Public\Events\ChapterDeleted(
                storyId: (int) $story->id,
                chapter: $snapshot,
                deletedByUserId: $userId,
            ));

            // Notify co-authors about the chapter deletion
            $this->notifyCoAuthorsOfChapterChange($story, $userId, 'deleted', $chapterTitle);
        });
    }

    /**
     * Return true when the given user is an author/co-author of the chapter's parent story.
     * Returns false if the chapter cannot be found.
     */
    public function isUserAuthorOfChapter(int $chapterId, int $userId): bool
    {
        // Single query: find any story that has the chapter and where the user is an author
        return Story::query()
            ->whereHas('chapters', function ($q) use ($chapterId) {
                $q->whereKey($chapterId);
            })
            ->whereHas('authors', function ($q) use ($userId) {
                $q->where('user_id', $userId);
            })
            ->exists();
    }

    /**
     * Notify all co-authors (except the acting user) about a chapter change.
     */
    private function notifyCoAuthorsOfChapterChange(
        Story $story,
        int $actingUserId,
        string $action,
        string $chapterTitle,
        ?string $chapterSlug = null
    ): void {
        // Get all author user IDs except the acting user
        $authorIds = $story->authors()->pluck('user_id')->map(fn($id) => (int)$id)->all();
        $recipientIds = array_values(array_filter($authorIds, fn($id) => $id !== $actingUserId));

        if (empty($recipientIds)) {
            return;
        }

        // Get acting user's profile
        $actingProfile = $this->profiles->getPublicProfile($actingUserId);
        if (!$actingProfile) {
            return;
        }

        $notification = match ($action) {
            'created' => new CoAuthorChapterCreatedNotification(
                userName: $actingProfile->display_name,
                userSlug: $actingProfile->slug,
                storyTitle: (string) $story->title,
                storySlug: (string) $story->slug,
                chapterTitle: $chapterTitle,
                chapterSlug: $chapterSlug ?? '',
            ),
            'updated' => new CoAuthorChapterUpdatedNotification(
                userName: $actingProfile->display_name,
                userSlug: $actingProfile->slug,
                storyTitle: (string) $story->title,
                storySlug: (string) $story->slug,
                chapterTitle: $chapterTitle,
                chapterSlug: $chapterSlug ?? '',
            ),
            'deleted' => new CoAuthorChapterDeletedNotification(
                userName: $actingProfile->display_name,
                userSlug: $actingProfile->slug,
                storyTitle: (string) $story->title,
                storySlug: (string) $story->slug,
                chapterTitle: $chapterTitle,
            ),
            default => null,
        };

        if ($notification) {
            $this->notifications->createNotification($recipientIds, $notification, $actingUserId);
        }
    }

    /**
     * Get published chapters by IDs with their stories (public/community only).
     * Returns only chapters whose story matches the visibility filter.
     *
     * @param array<int> $chapterIds
     * @return \Illuminate\Support\Collection<int, Chapter>
     */
    public function getPublishedChaptersWithPublicStories(array $chapterIds): \Illuminate\Support\Collection
    {
        if (empty($chapterIds)) {
            return collect();
        }

        return Chapter::query()
            ->whereIn('id', $chapterIds)
            ->where('status', Chapter::STATUS_PUBLISHED)
            ->with(['story' => function ($query) {
                $query->whereIn('visibility', [Story::VIS_PUBLIC, Story::VIS_COMMUNITY]);
            }])
            ->get()
            ->filter(fn(Chapter $c) => $c->story !== null);
    }

    /**
     * Counted chapters of the stories the user currently (co-)authors.
     * Shown to other members: the filter of countedChapters() must never widen.
     *
     * @return AuthoredChapterDto[]
     */
    public function getVisibleChaptersByAuthor(int $userId): array
    {
        return $this->countedChapters()
            ->whereHas('story.authors', fn ($q) => $q->where('user_id', $userId))
            ->orderBy('id')
            ->get(['id', 'story_id', 'word_count'])
            ->map(fn (Chapter $c) => new AuthoredChapterDto(
                id: (int) $c->id,
                storyId: (int) $c->story_id,
                wordCount: (int) ($c->word_count ?? 0),
            ))
            ->all();
    }

    /**
     * @param int[] $chapterIds
     * @return int[] those of $chapterIds that are counted chapters
     */
    public function filterVisibleChapterIds(array $chapterIds): array
    {
        if ($chapterIds === []) {
            return [];
        }

        return $this->countedChapters()
            ->whereIn('id', $chapterIds)
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * A counted chapter: published, not soft-deleted, in a story that is
     * public or community and not soft-deleted (SoftDeletes scopes stay on).
     */
    private function countedChapters(): \Illuminate\Database\Eloquent\Builder
    {
        return Chapter::query()
            ->published()
            ->whereHas('story', fn ($q) => $q->whereIn('visibility', [Story::VIS_PUBLIC, Story::VIS_COMMUNITY]));
    }
}
