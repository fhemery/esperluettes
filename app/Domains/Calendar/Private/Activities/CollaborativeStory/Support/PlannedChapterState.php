<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Support;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\PlannedChapter;
use App\Domains\Story\Public\Contracts\StoryChapterDto;
use Illuminate\Support\Carbon;

/** One planned chapter with everything read about it. */
final class PlannedChapterState
{
    /**
     * @param list<int> $writerIds
     */
    public function __construct(
        public readonly PlannedChapter $chapter,
        public readonly int $number,
        public readonly array $writerIds,
        public readonly ?StoryChapterDto $story,
        public readonly bool $isPublished,
        public readonly bool $hasText,
        public readonly bool $isInTurn,
        public readonly PlannedChapterStatus $status,
    ) {}

    /** When it really was first published, else the date planned for it. */
    public function publicationMoment(): Carbon
    {
        $real = $this->chapter->published_at
            ?? ($this->story?->firstPublishedAt !== null ? Carbon::instance($this->story->firstPublishedAt) : null);

        return $real ?? $this->chapter->publishes_at;
    }
}
