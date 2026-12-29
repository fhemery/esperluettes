<?php

declare(strict_types=1);

namespace App\Domains\Story\Private\Services;

use App\Domains\Story\Private\Models\Chapter;
use App\Domains\Story\Private\Models\Story;
use App\Domains\Story\Private\Support\ChapterFields;
use App\Domains\Story\Private\Support\ChapterHtml;
use App\Domains\Story\Public\Contracts\ChapterDraftDto;
use App\Domains\Story\Public\Contracts\ChapterDraftException;
use App\Domains\Story\Public\Contracts\ChapterDraftRefusal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Reads and writes the unpublished chapters of a story for another domain
 * (collaborative writing). Its checks hold whatever the caller checked: it
 * never reads or changes a chapter that readers have had, spends no credit,
 * and never names who may call it.
 */
class ChapterDraftService
{
    public function __construct(
        private readonly ChapterService $chapters,
    ) {}

    /** Null when the story is unavailable, the chapter missing or published once. */
    public function read(int $storyId, int $ownerId, int $chapterId): ?ChapterDraftDto
    {
        $story = $this->availableStory($storyId, $ownerId);
        if (!$story) {
            return null;
        }

        $chapter = Chapter::query()->whereKey($chapterId)->where('story_id', $story->id)->first();
        if (!$chapter || $this->wasEverPublished($chapter)) {
            return null;
        }

        return $this->toDto($chapter);
    }

    /**
     * @throws ChapterDraftException when Story refuses the save
     * @throws ValidationException on a blank title or text, a title over 255 or a note over 1000
     */
    public function save(
        int $storyId,
        int $ownerId,
        int $actingUserId,
        ?int $chapterId,
        string $title,
        string $content,
        ?string $authorNote,
        ?string $baseFingerprint,
    ): ChapterDraftDto {
        return DB::transaction(function () use ($storyId, $ownerId, $actingUserId, $chapterId, $title, $content, $authorNote, $baseFingerprint) {
            $story = $this->availableStory($storyId, $ownerId);
            if (!$story) {
                throw new ChapterDraftException(ChapterDraftRefusal::StoryUnavailable);
            }

            $chapter = null;
            if ($chapterId !== null) {
                $chapter = Chapter::query()->whereKey($chapterId)->lockForUpdate()->first();
                if (!$chapter || (int) $chapter->story_id !== (int) $story->id) {
                    throw new ChapterDraftException(ChapterDraftRefusal::ChapterMissing);
                }
                if ($this->wasEverPublished($chapter)) {
                    throw new ChapterDraftException(ChapterDraftRefusal::AlreadyPublished);
                }
                if ($this->isBlockDocument($chapter)) {
                    throw new ChapterDraftException(ChapterDraftRefusal::BlockDocument);
                }
                if ($baseFingerprint === null || !hash_equals($this->fingerprint($chapter), $baseFingerprint)) {
                    throw new ChapterDraftException(ChapterDraftRefusal::Stale);
                }
            }

            $fields = new ChapterFields(
                title: trim($title),
                authorNote: ChapterHtml::cleanNote($authorNote),
                content: ChapterHtml::clean($content),
                contentBlocks: null,
            );
            $this->validate($fields);

            $saved = $chapter === null
                ? $this->chapters->persistNewChapter($story, $fields, false, null, $actingUserId)
                : $this->chapters->persistChapterChanges($story, $chapter, $fields, false, $chapter->publish_at, $actingUserId);

            return $this->toDto($saved);
        });
    }

    /**
     * Publishes a never-published chapter now, like a scheduled publication.
     * False, with nothing changed, when the story is unavailable or `$ownerId`
     * is not an author, the chapter is missing, of another story, ever
     * published, has its own `publish_at`, or has a blank text.
     */
    public function publish(int $storyId, int $ownerId, int $chapterId): bool
    {
        return DB::transaction(function () use ($storyId, $ownerId, $chapterId) {
            if (!$this->availableStory($storyId, $ownerId)) {
                return false;
            }

            $chapter = Chapter::query()->whereKey($chapterId)->lockForUpdate()->first();
            if (
                !$chapter
                || (int) $chapter->story_id !== $storyId
                || $this->wasEverPublished($chapter)
                || $chapter->publish_at !== null
                || $this->isBlank((string) $chapter->content)
            ) {
                return false;
            }

            $this->chapters->publishScheduledChapter($chapter);

            return true;
        });
    }

    /**
     * Appends `$line`, escaped, as one paragraph after the note of a chapter
     * published once. No event, `last_edited_at` untouched. False when the
     * chapter is missing, of another story or never published.
     */
    public function appendCredit(int $storyId, int $chapterId, string $line): bool
    {
        return DB::transaction(function () use ($storyId, $chapterId, $line) {
            $chapter = Chapter::query()->whereKey($chapterId)->lockForUpdate()->first();
            if (!$chapter || (int) $chapter->story_id !== $storyId || $chapter->first_published_at === null) {
                return false;
            }

            $paragraph = '<p>' . e($line) . '</p>';
            $note = (string) ($chapter->author_note ?? '');
            $chapter->author_note = trim(strip_tags($note)) === '' ? $paragraph : $note . $paragraph;
            $chapter->save();

            return true;
        });
    }

    /** Not soft-deleted, and `$ownerId` is among its authors. */
    private function availableStory(int $storyId, int $ownerId): ?Story
    {
        $story = Story::query()->find($storyId);

        return $story && $story->isAuthor($ownerId) ? $story : null;
    }

    private function wasEverPublished(Chapter $chapter): bool
    {
        return $chapter->status === Chapter::STATUS_PUBLISHED || $chapter->first_published_at !== null;
    }

    private function isBlockDocument(Chapter $chapter): bool
    {
        return is_array($chapter->content_blocks) && $chapter->content_blocks !== [];
    }

    private function fingerprint(Chapter $chapter): string
    {
        return hash('sha256', (string) json_encode([
            (string) $chapter->title,
            (string) $chapter->content,
            $chapter->author_note,
            $chapter->content_blocks,
        ]));
    }

    private function validate(ChapterFields $fields): void
    {
        $validator = Validator::make(
            ['title' => $fields->title, 'author_note' => $fields->authorNote],
            ['title' => ['max:255'], 'author_note' => ['nullable', 'maxstripped:1000']],
            [
                'title.max' => __('story::validation.chapter.title.max'),
                'author_note.maxstripped' => __('story::validation.chapter.author_note_too_long'),
            ],
        );
        $validator->after(function ($v) use ($fields) {
            if ($this->isBlank($fields->title)) {
                $v->errors()->add('title', __('story::validation.chapter.title.required'));
            }
            if ($this->isBlank($fields->content)) {
                $v->errors()->add('content', __('story::validation.chapter.content.required'));
            }
        });
        $validator->validate();
    }

    /** Nothing left once tags are stripped, entities decoded and spaces (U+00A0 too) trimmed. */
    private function isBlank(string $html): bool
    {
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_match('/[^\s\x{00A0}]/u', $text) !== 1;
    }

    private function toDto(Chapter $chapter): ChapterDraftDto
    {
        return new ChapterDraftDto(
            id: (int) $chapter->id,
            title: (string) $chapter->title,
            content: (string) $chapter->content,
            authorNote: $chapter->author_note,
            fingerprint: $this->fingerprint($chapter),
            isBlockDocument: $this->isBlockDocument($chapter),
            isBlank: $this->isBlank((string) $chapter->content),
        );
    }
}
