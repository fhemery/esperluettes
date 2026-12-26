<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Models;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\WritingRefusal;

/**
 * What a plume sees of the chapter they write now: the saved text and either the
 * form (`refusal` null) or the reason it is closed. Only built for a current plume.
 */
final class WritingPanel
{
    public function __construct(
        public readonly int $plannedChapterId,
        public readonly int $number,
        public readonly ?WritingRefusal $refusal,
        public readonly ?string $title,
        public readonly ?string $content,
        public readonly ?string $authorNote,
        public readonly ?string $fingerprint,
        public readonly bool $isBlockDocument,
        public readonly int $noteLimit,
    ) {}

    /** The form is offered: writing is open and the saved text can be replaced. */
    public function isOpen(): bool
    {
        return $this->refusal === null && ! $this->isBlockDocument;
    }

    public function hasText(): bool
    {
        return $this->title !== null;
    }
}
