<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Support;

use Illuminate\Support\Carbon;

/**
 * « Finished » for the one-story rule and the planning: the end or the archiving
 * has passed. Not `Activity::state`, which answers « draft » before anything else.
 */
final class ActivityFinished
{
    public static function check(?Carbon $endsAt, ?Carbon $archivedAt): bool
    {
        $now = Carbon::now();

        return ($endsAt !== null && $endsAt->lessThanOrEqualTo($now))
            || ($archivedAt !== null && $archivedAt->lessThanOrEqualTo($now));
    }
}
