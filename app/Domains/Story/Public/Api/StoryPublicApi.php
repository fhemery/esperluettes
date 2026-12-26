<?php

namespace App\Domains\Story\Public\Api;

use App\Domains\Shared\Contracts\ProfilePublicApi;
use App\Domains\Shared\Dto\StorySearchResultDto;
use App\Domains\Story\Private\Services\ChapterCreditService;
use App\Domains\Story\Private\Services\ChapterDraftService;
use App\Domains\Story\Private\Services\ChapterService;
use App\Domains\Story\Private\Services\ReadingProgressService;
use App\Domains\Story\Private\Services\CoverService;
use App\Domains\Story\Private\Services\StoryPreferenceService;
use App\Domains\Story\Private\Services\StorySearchService;
use App\Domains\Story\Private\Services\StoryService;
use App\Domains\Story\Private\Services\StoryAccessService;
use App\Domains\Story\Private\Models\Story;
use App\Domains\Story\Private\Support\GetStoryOptions;
use App\Domains\Story\Private\Support\StoryFilterAndPagination;
use App\Domains\Story\Public\Contracts\AuthoredChapterDto;
use App\Domains\Story\Public\Contracts\ChapterDraftDto;
use App\Domains\Story\Public\Contracts\ChapterDraftException;
use App\Domains\Story\Public\Contracts\StoryChapterDto;
use App\Domains\Story\Public\Contracts\StorySummaryDto;
use App\Domains\Story\Public\Contracts\UserStoryListItemDto;
use App\Domains\Story\Public\Contracts\StoryQueryFilterDto;
use App\Domains\Story\Public\Contracts\StoryQueryPaginationDto;
use App\Domains\Story\Public\Contracts\StoryQueryFieldsToReturnDto;
use App\Domains\Story\Public\Contracts\PaginatedStoryDto;
use App\Domains\StoryRef\Public\Api\StoryRefPublicApi;
use App\Domains\StoryRef\Public\Contracts\GenreDto;
use App\Domains\StoryRef\Public\Contracts\StoryRefFilterDto;
use App\Domains\StoryRef\Public\Contracts\TriggerWarningDto;

class StoryMapperHelper {
    /**
     * @var StoryRefGenre[] $genres
     * @var StoryRefTriggerWarning[] $triggerWarnings
     * @var ProfileDto[] $profiles
     */
    public function __construct(
        public readonly array $genres,
        public readonly array $triggerWarnings,
        public readonly array $profiles,
        public readonly CoverService $coverService,
    ) {
    }
}

class StoryPublicApi
{
    public function __construct(
        private readonly ProfilePublicApi $profiles,
        private readonly StorySearchService $search,
        private readonly StoryService $storyService,
        private readonly ChapterService $chapterService,
        private readonly StoryAccessService $accessService,
        private readonly StoryRefPublicApi $storyRefs,
        private readonly CoverService $coverService,
        private readonly StoryPreferenceService $preferences,
        private readonly ReadingProgressService $readingProgress,
        private readonly ChapterCreditService $credits,
        private readonly ChapterDraftService $drafts,
    ) {
    }

    /**
     * Subset of the given story ids the user may read (StoryPolicy::view rule,
     * soft-deleted stories excluded). Order is not guaranteed.
     *
     * @param array<int,int> $storyIds
     * @return int[]
     */
    public function filterReadableStoryIds(?int $userId, array $storyIds): array
    {
        return $this->accessService->filterReadableStoryIds($userId, $storyIds);
    }

    public function canRead(?int $userId, int $storyId): bool
    {
        return $this->filterReadableStoryIds($userId, [$storyId]) !== [];
    }

    /** @return int[] */
    public function getReadChapterIds(int $userId, int $storyId): array
    {
        return $this->readingProgress->getReadChapterIdsForUserInStory($userId, $storyId);
    }

    /**
     * @param array<int,int> $storyIds
     * @return array<int, int[]> storyId => read chapter ids
     */
    public function getReadChapterIdsByStoryIds(int $userId, array $storyIds): array
    {
        return $this->readingProgress->getReadChapterIdsForUserInStories($userId, $storyIds);
    }

    /**
     * Chapters of a story, all statuses, ordered by sort_order (caller filters on status).
     *
     * @return StoryChapterDto[]
     */
    public function getChaptersForStory(int $storyId): array
    {
        return $this->getChaptersForStories([$storyId])[$storyId] ?? [];
    }

    /**
     * @param array<int,int> $storyIds
     * @return array<int, StoryChapterDto[]> storyId => chapters
     */
    public function getChaptersForStories(array $storyIds): array
    {
        $result = [];
        foreach ($this->storyService->getChaptersByStoryIds($storyIds) as $storyId => $chapters) {
            $result[(int) $storyId] = array_map(fn ($c) => StoryChapterDto::fromModel($c), $chapters);
        }
        return $result;
    }

    /**
     * The text of a chapter never published, for a caller that authorised the
     * reader itself. Null when the story is deleted (soft or not), `$ownerId` is
     * not among its authors, the chapter is not of this story, or it was ever
     * published. Pass `$ownerId` from the caller's own records, never a request.
     */
    public function getChapterDraft(int $storyId, int $ownerId, int $chapterId): ?ChapterDraftDto
    {
        return $this->drafts->read($storyId, $ownerId, $chapterId);
    }

    /**
     * Create (`$chapterId` null) or update an unpublished chapter for the story
     * account `$ownerId`, in the name of `$actingUserId`. Spends no credit and
     * keeps the chapter's own `publish_at`. An update needs the fingerprint of
     * the text it started from.
     *
     * @throws ChapterDraftException with the reason Story refused
     * @throws \Illuminate\Validation\ValidationException keys `title`, `content`, `author_note`
     */
    public function saveChapterDraft(
        int $storyId,
        int $ownerId,
        int $actingUserId,
        ?int $chapterId,
        string $title,
        string $content,
        ?string $authorNote,
        ?string $baseFingerprint,
    ): ChapterDraftDto {
        return $this->drafts->save($storyId, $ownerId, $actingUserId, $chapterId, $title, $content, $authorNote, $baseFingerprint);
    }

    /**
     * Publish a never-published chapter now, as a scheduled publication does
     * (authors and reading-list subscribers notified, no credit spent). True
     * when this call published it. False, nothing changed, when the story is
     * deleted, `$ownerId` is not an author, the chapter is missing, of another
     * story, ever published (even withdrawn since), has its own `publish_at`,
     * or has a blank text (tags, spaces and non-breaking spaces ignored; images
     * alone are blank). It checks neither order nor date. Pass `$ownerId` from
     * the caller's own records, never a request.
     */
    public function publishChapterDraft(int $storyId, int $ownerId, int $chapterId): bool
    {
        return $this->drafts->publish($storyId, $ownerId, $chapterId);
    }

    /**
     * Append a plain-text line (escaped here) as one paragraph after the note of
     * a chapter published once. No event; `last_edited_at` untouched. False when
     * the chapter is missing, of another story, or never published.
     */
    public function appendChapterCredit(int $storyId, int $chapterId, string $line): bool
    {
        return $this->drafts->appendCredit($storyId, $chapterId, $line);
    }

    public function getAvailableChapterCredits(int $userId): int
    {
        return $this->credits->availableForUser($userId);
    }

    /**
     * Atomically spend one chapter credit. False (nothing spent) when none is available.
     */
    public function spendChapterCredit(int $userId): bool
    {
        return $this->credits->trySpendOne($userId);
    }

    /**
     * Return a list of stories matching the given filter and pagination.
     */
    public function listStories(
        StoryQueryFilterDto $filter = new StoryQueryFilterDto(), 
        StoryQueryPaginationDto $pagination = new StoryQueryPaginationDto(page: 1, pageSize: 10), 
        StoryQueryFieldsToReturnDto $fieldsToReturn = new StoryQueryFieldsToReturnDto()
    ): PaginatedStoryDto
    {
        $page = max(1, (int) $pagination->page);
        $perPage = max(1, (int) $pagination->pageSize);


        $fp = new StoryFilterAndPagination(
            page: $page,
            perPage: $perPage,
            visibilities: $filter->visibilities,
            genreIds: $filter->genreIds,
            typeIds: $filter->typeIds,
            excludeTriggerWarningIds: $filter->triggerWarningIds,
            onlyStoryIds: $filter->onlyStoryIds,
            readStatus: $filter->readStatus,
            audienceIds: $filter->audienceIds,
            noTwOnly: $filter->noTwOnly,
            requirePublishedChapter: $filter->withPublishedChapterOnly,
            authorIds: $filter->authorIds,
        );

        $options = new GetStoryOptions(
            includeAuthors: $fieldsToReturn->includeAuthors,
            includeCollaborators: $fieldsToReturn->includeCollaborators,
            includeGenreIds: $fieldsToReturn->includeGenreIds,
            includeTriggerWarningIds: $fieldsToReturn->includeTriggerWarningIds,
            includeChapters: $fieldsToReturn->includeChapters,
            includeReadingProgress: $fieldsToReturn->includeReadingProgress,
            includeWordCount: $fieldsToReturn->includeWordCount,
            includePublishedChaptersCount: $fieldsToReturn->includePublishedChaptersCount,
        );

        $paginator = $this->storyService->searchStories($fp, $options);
        
        $userIdsToRetrieve = [];
        if ($fieldsToReturn->includeAuthors) {
            $userIdsToRetrieve = collect($paginator->items())
                ->flatMap(fn($s) => $s->authors->pluck('user_id'))
                ->unique()
                ->values()
                ->all();
        }
        if ($fieldsToReturn->includeCollaborators) {
            $userIdsToRetrieve = array_merge($userIdsToRetrieve, collect($paginator->items())
                ->flatMap(fn($s) => $s->collaborators->pluck('user_id'))
                ->unique()
                ->values()
                ->all());
        }

        $profiles = [];
        if ($userIdsToRetrieve) {
            $profiles = $this->profiles->getPublicProfiles($userIdsToRetrieve);
        }
        
        $helper = new StoryMapperHelper(
            genres: $fieldsToReturn->includeGenreIds
                ? $this->storyRefs->getAllGenres(new StoryRefFilterDto(activeOnly: true))
                    ->map(fn (GenreDto $dto) => $dto->toArray())
                    ->all()
                : [],
            triggerWarnings: $fieldsToReturn->includeTriggerWarningIds
                ? $this->storyRefs->getAllTriggerWarnings(new StoryRefFilterDto(activeOnly: true))
                    ->map(fn (TriggerWarningDto $dto) => $dto->toArray())
                    ->all()
                : [],
            profiles: $profiles,
            coverService: $this->coverService,
        );

        return PaginatedStoryDto::from($paginator, $fieldsToReturn, $helper);
    }

    /**
     * Return a simple list of stories authored by the given user as DTOs.
     * Results ordered by updated_at DESC (then id DESC). Optionally exclude co-authored.
     *
     * @return array<int, \App\Domains\Story\Public\Contracts\UserStoryListItemDto>
     */
    public function getStoriesForUser(int $userId, bool $excludeCoauthored = false): array
    {
        $stories = $this->storyService->getStoriesForUserList($userId, $excludeCoauthored);
        return collect($stories)->map(function (Story $story) {
            return new UserStoryListItemDto(
                id: (int) $story->id,
                title: (string) $story->title,
            );
        })->all();
    }

    public function getStory(int $storyId): ?StorySummaryDto
    {
        $story = $this->storyService->getStoryById($storyId, new GetStoryOptions(includeChapters: true));
        return $story ? StorySummaryDto::fromModel($story) : null;
    }

    public function isAuthor(int $userId, int $storyId): bool
    {
        return in_array($userId, $this->storyService->getAuthorIds($storyId));
    }

    /**
     * Return list of author user IDs for a story.
     * @return int[]
     */
    public function getAuthorIds(int $storyId): array
    {
        return array_values(array_map('intval', $this->storyService->getAuthorIds($storyId)));
    }

    /**
     * Return the id of the story the given chapter belongs to, or null when the
     * chapter does not exist. Lets other domains authorise from a chapter id
     * alone, without inferring the chapter -> story relation themselves.
     */
    public function getStoryIdByChapterId(int $chapterId): ?int
    {
        return $this->chapterService->getStoryIdByChapterId($chapterId);
    }

    /**
     * Counted chapters (published, in a live public or community story) of the
     * stories the user currently (co-)authors. Beta readers are not authors.
     *
     * @return AuthoredChapterDto[]
     */
    public function getVisibleChaptersByAuthor(int $userId): array
    {
        return $this->chapterService->getVisibleChaptersByAuthor($userId);
    }

    /**
     * @param int[] $chapterIds
     * @return int[] those that are counted chapters
     */
    public function filterVisibleChapterIds(array $chapterIds): array
    {
        return $this->chapterService->filterVisibleChapterIds($chapterIds);
    }

    public function countAuthoredStories(int $userId): int
    {
        return $this->storyService->countAuthoredStories($userId);
    }

    public function searchStories(string $query, ?int $viewerUserId = null, int $limit = 25): array
    {
        $q = trim($query);
        if ($q === '') {
            return ['items' => [], 'total' => 0];
        }

        $cap = max(1, min(25, (int) $limit));

        // A known viewer gets their « masquer les histoires avec avertissement »
        // preference applied; a null viewer id (guest) never does.
        $noTwOnly = $viewerUserId !== null
            && $this->preferences->hidesStoriesWithTriggerWarnings($viewerUserId);

        // Delegate to service (enforces visibility and matching)
        $result = $this->search->search($q, $cap, $noTwOnly);
        $rows = $result['rows'];
        $total = (int) $result['total'];

        // Resolve author display names via ProfilePublicApi
        $authorUserIds = [];
        foreach ($rows as $row) {
            foreach ($row->authors as $a) {
                $authorUserIds[] = (int) $a->user_id;
            }
        }
        $authorUserIds = array_values(array_unique($authorUserIds));
        $profiles = $this->profiles->getPublicProfiles($authorUserIds);

        $items = [];
        foreach ($rows as $row) {
            $authors = [];
            foreach ($row->authors as $a) {
                $dto = $profiles[(int) $a->user_id] ?? null;
                if ($dto) {
                    $authors[] = (string) $dto->display_name;
                }
            }
            $items[] = new StorySearchResultDto(
                id: (int) $row->id,
                title: (string) $row->title,
                slug: (string) $row->slug,
                cover_type: (string) ($row->cover_type ?? Story::COVER_DEFAULT),
                cover_url: $this->coverService->getCoverUrl($row),
                authors: $authors,
                url: route('stories.show', ['slug' => $row->slug])
            );
        }

        return [
            'items' => $items,
            'total' => $total,
        ];
    }

    /**
     * Filter a list of user IDs to those who currently have access to the given story.
     * This method never expands beyond the provided list. It deduplicates and filters
     * out non-existing users, then applies Story visibility rules.
     *
     * Rules:
     * - public: all existing users
     * - private: authors only
     * - community: authors + users with role user-confirmed
     *
     * @param array<int,int> $userIds
     * @return array<int,int>
     */
    public function filterUsersWithAccessToStory(array $userIds, int $storyId): array
    {
        return $this->accessService->filterUsersWithAccessToStory($userIds, $storyId);
    }

    /** @return array<int, StorySummaryDto> */
    public function getStoriesByIds(array $storyIds): array
    {
        $stories = $this->storyService->getStoriesByIds($storyIds);
        $result = [];
        foreach ($stories as $id => $story) {
            $result[(int) $id] = StorySummaryDto::fromModel($story, $this->coverService);
        }
        return $result;
    }

    /** @return array<int, StoryChapterDto> */
    public function getChaptersByIds(array $chapterIds): array
    {
        $chapters = $this->storyService->getChaptersByIds($chapterIds);
        $result = [];
        foreach ($chapters as $id => $chapter) {
            $result[(int) $id] = StoryChapterDto::fromModel($chapter);
        }
        return $result;
    }

    /** @return array<int, int[]> */
    public function getAuthorIdsByStoryIds(array $storyIds): array
    {
        return $this->storyService->getAuthorIdsByStoryIds($storyIds);
    }

    /**
     * Compute which users gained or lost access after a visibility change.
     * The comparison is restricted to the provided userIds.
     *
     * Returns ['gained' => int[], 'lost' => int[]]. If story does not exist,
     * or previous visibility equals current, both lists are empty.
     *
     * @param array<int,int> $userIds
     * @return array{gained: array<int,int>, lost: array<int,int>}
     */
    public function diffAccessForUsers(array $userIds, int $storyId, string $previousVisibility): array
    {
        $current = $this->accessService->filterUsersWithAccessToStory($userIds, $storyId);
        $before = $this->accessService->filterUsersWithAccessToStoryForVisibility($userIds, $storyId, $previousVisibility);

        // If either indicates story missing or vis unchanged, service will handle; we just diff
        $setCurrent = array_values(array_unique(array_map('intval', $current)));
        $setBefore = array_values(array_unique(array_map('intval', $before)));

        // If previous equals current visibility, underlying service will return identical sets; diff yields empty
        $gained = array_values(array_diff($setCurrent, $setBefore));
        $lost = array_values(array_diff($setBefore, $setCurrent));

        sort($gained);
        sort($lost);

        return ['gained' => $gained, 'lost' => $lost];
    }

}
