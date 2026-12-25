<?php

namespace App\Domains\Story\Public\Contracts;

/**
 * A counted chapter: published, live, in a live public or community story.
 */
final readonly class AuthoredChapterDto
{
    public function __construct(
        public int $id,
        public int $storyId,
        public int $wordCount,
    ) {
    }
}
