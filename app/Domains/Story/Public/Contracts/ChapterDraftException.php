<?php

declare(strict_types=1);

namespace App\Domains\Story\Public\Contracts;

use RuntimeException;

class ChapterDraftException extends RuntimeException
{
    public function __construct(public readonly ChapterDraftRefusal $reason)
    {
        parent::__construct('Chapter draft refused: ' . $reason->value);
    }
}
