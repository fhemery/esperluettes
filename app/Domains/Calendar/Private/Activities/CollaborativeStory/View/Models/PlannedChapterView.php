<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Models;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\PlannedChapterStatus;
use Illuminate\Support\Carbon;

/**
 * What the activity page may know of one planned chapter. Built in PHP, already
 * filtered for the viewer: a draft's title and text have no field here, and the
 * title and URL are only set for a chapter published now that the viewer may read.
 * The draft URL and `noPlume` are filled for gestionnaires only.
 */
final class PlannedChapterView
{
    /**
     * @param list<string> $plumes current pseudonyms
     */
    public function __construct(
        public readonly int $number,
        public readonly array $plumes,
        public readonly Carbon $writingEndsAt,
        public readonly Carbon $publishesAt,
        public readonly PlannedChapterStatus $status,
        public readonly bool $mine,
        public readonly ?string $title,
        public readonly ?string $url,
        public readonly ?string $draftUrl,
        public readonly bool $noPlume,
        public readonly bool $isPublished,
    ) {}
}
