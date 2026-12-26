<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Support;

use RuntimeException;

class WritingRefusedException extends RuntimeException
{
    public function __construct(public readonly WritingRefusal $reason)
    {
        parent::__construct('Writing refused: ' . $reason->value);
    }
}
