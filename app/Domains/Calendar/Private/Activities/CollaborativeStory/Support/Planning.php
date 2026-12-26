<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Support;

/** The planning of an activity, in order. */
final class Planning
{
    /**
     * @param list<PlannedChapterState> $chapters
     */
    public function __construct(public readonly array $chapters) {}

    public function isEmpty(): bool
    {
        return $this->chapters === [];
    }

    /** The first chapter never published, whatever the activity's state. */
    public function firstUnpublished(): ?PlannedChapterState
    {
        foreach ($this->chapters as $state) {
            if (! $state->isPublished) {
                return $state;
            }
        }

        return null;
    }

    public function inTurn(): ?PlannedChapterState
    {
        foreach ($this->chapters as $state) {
            if ($state->isInTurn) {
                return $state;
            }
        }

        return null;
    }
}
