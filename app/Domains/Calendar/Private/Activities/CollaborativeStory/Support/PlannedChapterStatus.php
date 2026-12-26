<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Support;

/** Status of a planned chapter; the label is in the `planning.status` lang group. */
enum PlannedChapterStatus: string
{
    case Published = 'published';
    case Withdrawn = 'withdrawn';
    case Late = 'late';
    case Upcoming = 'upcoming';
    case Written = 'written';
    case Writing = 'writing';

    public function label(): string
    {
        return __('collaborative-story::collaborative-story.planning.status.' . $this->value);
    }
}
