<?php

namespace App\Domains\Comment\Public\Api\Contracts;

/**
 * A member's comments on one entity on one day (UTC, `Y-m-d`).
 * `roots` counts root comments only, `total` roots and replies.
 */
final readonly class CommentDailyCountDto
{
    public function __construct(
        public int $entityId,
        public string $day,
        public int $roots,
        public int $total,
    ) {
    }
}
