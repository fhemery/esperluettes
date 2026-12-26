<?php

declare(strict_types=1);

namespace App\Domains\Story\Private\Support;

/**
 * The authored fields of a chapter save, already sanitised and resolved.
 */
final class ChapterFields
{
    /**
     * @param array<int,array<string,mixed>>|null $contentBlocks
     */
    public function __construct(
        public readonly string $title,
        public readonly ?string $authorNote,
        public readonly string $content,
        public readonly ?array $contentBlocks,
    ) {}
}
