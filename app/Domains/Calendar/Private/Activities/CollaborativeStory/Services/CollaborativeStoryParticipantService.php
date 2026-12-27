<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use App\Domains\Shared\Dto\ProfileDto;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A member's own sign-up to a collaborative-story activity. Availability is
 * plain text, never HTML. Callers check the sign-up window; this service does not.
 */
class CollaborativeStoryParticipantService
{
    public function __construct(
        private readonly ProfilePublicApi $profiles,
        private readonly CollaborativeStoryPlanningService $planning,
        private readonly ActivityLock $lock,
        private readonly CollaborativeStoryNotifier $notifier,
    ) {}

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

    /**
     * Signs out, and releases the member from the activity's unpublished chapters.
     * Always under the activity lock, taken first: a planning save in flight cannot
     * make them a plume once they have left.
     */
    public function leave(int $activityId, int $userId): void
    {
        DB::transaction(function () use ($activityId, $userId) {
            $activity = $this->lock->lock($activityId);
            if ($activity !== null) {
                $this->tellCreator($activity, $this->planning->releaseWriter($activity, $userId), $userId);
            }
            CollaborativeStoryParticipant::query()
                ->where('activity_id', $activityId)
                ->where('user_id', $userId)
                ->delete();
        });
    }

    /** N6, once the departure is committed. @param list<int> $numbers */
    private function tellCreator(Activity $activity, array $numbers, int $departedId): void
    {
        if ($numbers !== []) {
            $this->notifier->afterCommit(fn () => $this->notifier->withoutWriter($activity, $numbers, $departedId));
        }
    }

    /**
     * Every sign-up of an activity with its owner's profile, sorted by pseudonym.
     * The only method returning other people's availability: the admin panel
     * calls it. Profiles come from one batched lookup; a sign-up whose account
     * has no public profile (deactivated) is left out.
     *
     * @return list<array{profile: ProfileDto, availability: string, joinedAt: ?Carbon}>
     */
    public function participantsForManagers(int $activityId): array
    {
        $rows = CollaborativeStoryParticipant::query()->where('activity_id', $activityId)->get();
        if ($rows->isEmpty()) {
            return [];
        }

        $profiles = $this->profiles->getPublicProfiles($rows->pluck('user_id')->all());

        return $rows
            ->filter(fn ($row) => isset($profiles[$row->user_id]))
            ->map(fn ($row) => [
                'profile' => $profiles[$row->user_id],
                'availability' => (string) $row->availability,
                'joinedAt' => $row->created_at,
            ])
            ->sortBy(fn (array $entry) => mb_strtolower($entry['profile']->display_name))
            ->values()
            ->all();
    }

    /**
     * Every sign-up of a user who was deactivated or deleted, and their unpublished
     * chapters. The activities are read before the transaction, then locked first in
     * ascending id order.
     */
    public function removeUser(int $userId): void
    {
        $activityIds = CollaborativeStoryParticipant::query()
            ->where('user_id', $userId)
            ->pluck('activity_id')
            ->map(fn ($id) => (int) $id)
            ->merge($this->planning->activityIdsOf($userId))
            ->unique()
            ->sort()
            ->values()
            ->all();

        DB::transaction(function () use ($userId, $activityIds) {
            foreach ($activityIds as $id) {
                $activity = $this->lock->lock($id);
                if ($activity !== null) {
                    $this->tellCreator($activity, $this->planning->releaseWriter($activity, $userId), $userId);
                }
            }
            CollaborativeStoryParticipant::query()->where('user_id', $userId)->delete();
        });
    }
}
