<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\PlannedChapterState;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\Planning;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\WritersCredit;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\WritingRefusal;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\WritingRefusedException;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Models\WritingPanel;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Calendar\Public\Contracts\ActivityState;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use App\Domains\Story\Public\Api\StoryPublicApi;
use App\Domains\Story\Public\Contracts\ChapterDraftDto;
use App\Domains\Story\Public\Contracts\ChapterDraftException;
use App\Domains\Story\Public\Contracts\ChapterDraftRefusal;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Who may write a planned chapter now, and the plume's save. The story, its owner
 * account and the Story chapter always come from the settings row and the planning,
 * never from the request; Story re-checks the story, the owner and the chapter itself.
 */
class CollaborativeStoryWritingService
{
    private const MAX_NOTE = 1000;

    public function __construct(
        private readonly ActivityLock $lock,
        private readonly CollaborativeStoryPlanningReader $reader,
        private readonly CollaborativeStoryConfigService $config,
        private readonly StoryPublicApi $stories,
        private readonly ProfilePublicApi $profiles,
        private readonly CollaborativeStoryNotifier $notifier,
    ) {}

    /** Null when `$userId` may write the planned chapter now. `NotAssigned` is checked first. */
    public function refusalFor(Activity $activity, int $plannedChapterId, int $userId): ?WritingRefusal
    {
        return $this->refusalIn(
            $activity,
            $this->reader->read($activity),
            $this->config->settingsFor($activity->id),
            $plannedChapterId,
            $userId,
        );
    }

    /**
     * The writing panel of the first unpublished chapter, for a plume of it; null for
     * anyone else (the page shows nothing). Reads only; `save()` decides again under the lock.
     */
    public function panelFor(Activity $activity, int $userId): ?WritingPanel
    {
        $planning = $this->reader->read($activity);
        $state = $planning->firstUnpublished();
        if ($state === null || ! in_array($userId, $state->writerIds, true)) {
            return null;
        }

        $settings = $this->config->settingsFor($activity->id);
        $refusal = $this->refusalIn($activity, $planning, $settings, (int) $state->chapter->id, $userId);

        $draft = null;
        if ($state->chapter->chapter_id !== null && $settings?->base_story_id !== null && $settings->base_story_owner_id !== null) {
            $draft = $this->stories->getChapterDraft(
                (int) $settings->base_story_id,
                (int) $settings->base_story_owner_id,
                (int) $state->chapter->chapter_id,
            );
        }

        return new WritingPanel(
            plannedChapterId: (int) $state->chapter->id,
            number: $state->number,
            refusal: $refusal,
            title: $draft?->title,
            content: $draft?->content,
            authorNote: $draft?->authorNote,
            fingerprint: $draft?->fingerprint,
            isBlockDocument: $draft?->isBlockDocument ?? false,
            noteLimit: $this->noteLimit($state->writerIds),
        );
    }

    /**
     * The room left in the author note for the mention des plumes of `$writerIds`.
     * Never 0: `maxstripped:0` would accept any length.
     *
     * @param list<int> $writerIds
     */
    public function noteLimit(array $writerIds): int
    {
        $names = $writerIds === [] ? [] : array_map(
            fn ($profile) => $profile->display_name,
            array_values(array_filter($this->profiles->getPublicProfiles($writerIds))),
        );
        $line = WritersCredit::line($names);

        return max(1, self::MAX_NOTE - ($line === null ? 0 : mb_strlen($line)));
    }

    /**
     * Saves the plume's text as the story's unpublished chapter, under the activity lock.
     *
     * @throws WritingRefusedException when writing is closed for them
     * @throws ChapterDraftException with reason `Stale` when the text changed since `$baseFingerprint`
     * @throws ValidationException keys `title`, `content`, `author_note`
     */
    public function save(
        int $activityId,
        int $plannedChapterId,
        int $userId,
        string $title,
        string $content,
        ?string $authorNote,
        ?string $baseFingerprint,
    ): ChapterDraftDto {
        return DB::transaction(function () use ($activityId, $plannedChapterId, $userId, $title, $content, $authorNote, $baseFingerprint) {
            $activity = $this->lock->lock($activityId);
            if ($activity === null) {
                throw new WritingRefusedException(WritingRefusal::NotAssigned);
            }

            $planning = $this->reader->read($activity);
            $settings = $this->config->settingsFor($activity->id);
            $refusal = $this->refusalIn($activity, $planning, $settings, $plannedChapterId, $userId);
            if ($refusal !== null) {
                throw new WritingRefusedException($refusal);
            }

            $state = $this->stateOf($planning, $plannedChapterId);
            $this->checkNote($authorNote, $this->noteLimit($state->writerIds));

            $storyId = (int) $settings->base_story_id;
            $chapterId = $state->chapter->chapter_id === null ? null : (int) $state->chapter->chapter_id;
            // A chapter deleted by the story account is written again (A28).
            if ($chapterId !== null && $this->stories->getStoryIdByChapterId($chapterId) === null) {
                $chapterId = null;
            }

            try {
                $draft = $this->stories->saveChapterDraft(
                    $storyId,
                    (int) $settings->base_story_owner_id,
                    $userId,
                    $chapterId,
                    $title,
                    $content,
                    $authorNote,
                    $baseFingerprint,
                );
            } catch (ChapterDraftException $e) {
                if ($e->reason === ChapterDraftRefusal::Stale) {
                    throw $e;
                }
                throw new WritingRefusedException(match ($e->reason) {
                    ChapterDraftRefusal::StoryUnavailable => WritingRefusal::StoryUnavailable,
                    ChapterDraftRefusal::ChapterMissing => WritingRefusal::ChapterMissing,
                    ChapterDraftRefusal::AlreadyPublished => WritingRefusal::AlreadyPublished,
                    ChapterDraftRefusal::BlockDocument => WritingRefusal::BlockDocument,
                });
            }

            if ((int) $state->chapter->chapter_id !== $draft->id) {
                $state->chapter->update(['chapter_id' => $draft->id]);
            }
            if ($settings->writing_started_at === null) {
                $settings->update(['writing_started_at' => Carbon::now()]);
            }

            if ($chapterId === null || $draft->fingerprint !== $baseFingerprint) {
                $this->notifier->afterCommit(fn () => $this->notifier->textSaved($activity->id, $plannedChapterId, $userId));
            }

            return $draft;
        });
    }

    private function refusalIn(
        Activity $activity,
        Planning $planning,
        ?CollaborativeStorySettings $settings,
        int $plannedChapterId,
        int $userId,
    ): ?WritingRefusal {
        $state = $this->stateOf($planning, $plannedChapterId);
        if ($state === null || ! in_array($userId, $state->writerIds, true)) {
            return WritingRefusal::NotAssigned;
        }
        if ($activity->state !== ActivityState::ACTIVE) {
            return WritingRefusal::NotActive;
        }
        if ($state->isPublished) {
            return WritingRefusal::AlreadyPublished;
        }
        if (! $state->isInTurn) {
            return WritingRefusal::PreviousNotPublished;
        }
        if ($state->chapter->writing_ends_at->lessThanOrEqualTo(Carbon::now())) {
            return WritingRefusal::DeadlinePassed;
        }
        if ($settings?->base_story_id === null) {
            return WritingRefusal::NoStory;
        }

        $storyId = (int) $settings->base_story_id;
        if ($this->stories->getStory($storyId) === null) {
            return WritingRefusal::StoryUnavailable;
        }
        if ($settings->base_story_owner_id === null || ! $this->stories->isAuthor((int) $settings->base_story_owner_id, $storyId)) {
            return WritingRefusal::OwnerNotAuthor;
        }

        return null;
    }

    private function stateOf(Planning $planning, int $plannedChapterId): ?PlannedChapterState
    {
        foreach ($planning->chapters as $state) {
            if ((int) $state->chapter->id === $plannedChapterId) {
                return $state;
            }
        }

        return null;
    }

    private function checkNote(?string $authorNote, int $limit): void
    {
        Validator::make(
            ['author_note' => $authorNote],
            ['author_note' => ['nullable', 'maxstripped:' . $limit]],
            ['author_note.maxstripped' => __('collaborative-story::collaborative-story.writing.validation.note_max', ['max' => $limit])],
        )->validate();
    }
}
