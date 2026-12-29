<?php

declare(strict_types=1);

namespace App\Domains\Story\Public\Contracts;

/**
 * The text of a chapter never published. The only DTO carrying an unpublished
 * text: never hand it to anyone the caller has not authorised to read it.
 */
final class ChapterDraftDto
{
    public function __construct(
        public readonly int $id,
        public readonly string $title,
        public readonly string $content,
        public readonly ?string $authorNote,
        /** Opaque; changes whenever title, text or note change, whoever saves. */
        public readonly string $fingerprint,
        public readonly bool $isBlockDocument,
        /** Nothing left in the text once tags and spaces are removed: the test publication uses (an image alone is blank). */
        public readonly bool $isBlank,
    ) {}
}
