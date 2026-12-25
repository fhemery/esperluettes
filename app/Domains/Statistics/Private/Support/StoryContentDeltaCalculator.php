<?php

namespace App\Domains\Statistics\Private\Support;

use App\Domains\Events\Public\Contracts\DomainEvent;
use App\Domains\Story\Public\Events\ChapterCreated;
use App\Domains\Story\Public\Events\ChapterDeleted;
use App\Domains\Story\Public\Events\ChapterUpdated;
use App\Domains\Story\Public\Events\StoryCreated;
use App\Domains\Story\Public\Events\StoryDeleted;

/**
 * Global-scope deltas of the story content statistics.
 */
final class StoryContentDeltaCalculator
{
    /**
     * @return array<mixed, float|int>|null
     */
    public function forStories(DomainEvent $event): ?array
    {
        if ($event instanceof StoryCreated) {
            return [null => 1];
        }

        if ($event instanceof StoryDeleted) {
            return [null => -1];
        }

        return null;
    }

    /**
     * @return array<mixed, float|int>|null
     */
    public function forChapters(DomainEvent $event): ?array
    {
        if ($event instanceof ChapterCreated) {
            return [null => 1];
        }

        if ($event instanceof ChapterDeleted) {
            return [null => -1];
        }

        if ($event instanceof StoryDeleted) {
            $delta = -count($event->chapters);

            if ($delta === 0) {
                return null;
            }

            return [null => $delta];
        }

        return null;
    }

    /**
     * @return array<mixed, float|int>|null
     */
    public function forWords(DomainEvent $event): ?array
    {
        if ($event instanceof ChapterCreated) {
            return [null => $event->chapter->wordCount];
        }

        if ($event instanceof ChapterDeleted) {
            return [null => -$event->chapter->wordCount];
        }

        if ($event instanceof ChapterUpdated) {
            $delta = $event->after->wordCount - $event->before->wordCount;

            if ($delta === 0) {
                return null;
            }

            return [null => $delta];
        }

        if ($event instanceof StoryDeleted) {
            $delta = -array_sum(array_map(
                fn ($chapter) => $chapter->wordCount,
                $event->chapters,
            ));

            if ($delta === 0) {
                return null;
            }

            return [null => $delta];
        }

        return null;
    }
}
