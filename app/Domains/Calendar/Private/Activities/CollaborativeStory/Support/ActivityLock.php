<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Support;

use App\Domains\Calendar\Private\Models\Activity;

/**
 * The one mutex of the plugin: locks the activity row and re-reads it. Call it as
 * the first statement of a transaction (MySQL fixes the snapshot at the first
 * ordinary read). Order: activity row, then chapter row, never the reverse.
 */
class ActivityLock
{
    /** The locked, fresh activity, or null when it no longer exists. */
    public function lock(int $activityId): ?Activity
    {
        return Activity::query()->whereKey($activityId)->lockForUpdate()->first();
    }
}
