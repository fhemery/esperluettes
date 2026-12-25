<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;

/**
 * A member's own sign-up to a collaborative-story activity. Availability is
 * plain text, never HTML. Callers check the sign-up window; this service does not.
 */
class CollaborativeStoryParticipantService
{
    public function participantFor(int $activityId, int $userId): ?CollaborativeStoryParticipant
    {
        return CollaborativeStoryParticipant::query()
            ->where('activity_id', $activityId)
            ->where('user_id', $userId)
            ->first();
    }

    /** Update-or-create, so a double submit is harmless. */
    public function join(int $activityId, int $userId, string $availability): CollaborativeStoryParticipant
    {
        return CollaborativeStoryParticipant::query()->updateOrCreate(
            ['activity_id' => $activityId, 'user_id' => $userId],
            ['availability' => $availability],
        );
    }

    public function updateAvailability(CollaborativeStoryParticipant $participant, string $availability): void
    {
        $participant->update(['availability' => $availability]);
    }

    public function leave(int $activityId, int $userId): void
    {
        CollaborativeStoryParticipant::query()
            ->where('activity_id', $activityId)
            ->where('user_id', $userId)
            ->delete();
    }

    /** Every sign-up of a user who was deactivated or deleted. */
    public function removeUser(int $userId): void
    {
        CollaborativeStoryParticipant::query()->where('user_id', $userId)->delete();
    }
}
