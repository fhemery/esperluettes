<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Auth\Public\Api\AuthPublicApi;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\PlanningChangedNotification;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Notifications\WithoutWriterNotification;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Calendar\Public\Contracts\ActivityState;
use App\Domains\Notification\Public\Api\NotificationPublicApi;
use App\Domains\Notification\Public\Contracts\NotificationContent;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The plugin's only caller of `NotificationPublicApi`. It follows an action, so every
 * send goes through `afterCommit()`: never inside the transaction of a save or a
 * withdrawal, which a failed send must not undo.
 */
class CollaborativeStoryNotifier
{
    private const STAFF = [Roles::MODERATOR, Roles::ADMIN, Roles::TECH_ADMIN];

    public function __construct(
        private readonly NotificationPublicApi $notifications,
        private readonly ProfilePublicApi $profiles,
        private readonly AuthPublicApi $auth,
    ) {}

    /** Runs $send once the current transaction commits (now when there is none); reports what it throws. */
    public function afterCommit(Closure $send): void
    {
        DB::afterCommit(function () use ($send) {
            try {
                $send();
            } catch (Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * Of $userIds, those with a public profile, `user-confirmed` and one of the
     * activity's roles: the ones who can open the activity page.
     *
     * @param list<int> $userIds
     * @return list<int>
     */
    public function plumes(Activity $activity, array $userIds): array
    {
        $userIds = array_values(array_unique($userIds));

        return $this->holding($userIds, [Roles::USER_CONFIRMED], (array) ($activity->role_restrictions ?? []));
    }

    /** created_by_user_id, if it has a public profile and is moderator, admin or tech-admin. */
    public function creator(Activity $activity): ?int
    {
        $id = $activity->created_by_user_id !== null ? (int) $activity->created_by_user_id : null;
        if ($id === null) {
            return null;
        }

        return $this->holding([$id], self::STAFF) === [] ? null : $id;
    }

    /**
     * No-op on an empty list; createNotification() in a transaction.
     *
     * @param list<int> $userIds
     */
    public function send(array $userIds, NotificationContent $content, ?int $sourceUserId = null): void
    {
        if ($userIds === []) {
            return;
        }

        DB::transaction(fn () => $this->notifications->createNotification($userIds, $content, $sourceUserId));
    }

    /**
     * N1.
     *
     * @param array<int, list<array{kind: string, number: int}>> $changes by user id
     */
    public function planningChanged(Activity $activity, array $changes, ?int $actorId): void
    {
        if ($activity->state === ActivityState::DRAFT) {
            return;
        }

        if ($actorId !== null) {
            unset($changes[$actorId]);
        }
        foreach ($this->plumes($activity, array_keys($changes)) as $userId) {
            if (($changes[$userId] ?? []) !== []) {
                $this->send([$userId], new PlanningChangedNotification($activity->name, $activity->slug, $changes[$userId]));
            }
        }
    }

    /**
     * N6.
     *
     * @param list<int> $numbers
     */
    public function withoutWriter(Activity $activity, array $numbers, int $departedId): void
    {
        if (! in_array($activity->state, [ActivityState::PREVIEW, ActivityState::ACTIVE], true) || $numbers === []) {
            return;
        }

        $creator = $this->creator($activity);
        if ($creator === null || $creator === $departedId) {
            return;
        }

        $this->send([$creator], new WithoutWriterNotification($activity->name, $activity->id, $numbers));
    }

    /**
     * Users with a public profile holding one of $anyOf and, when given, one of $alsoAnyOf.
     *
     * @param list<int> $userIds
     * @param list<string> $anyOf
     * @param list<string>|null $alsoAnyOf
     * @return list<int>
     */
    private function holding(array $userIds, array $anyOf, ?array $alsoAnyOf = null): array
    {
        if ($userIds === []) {
            return [];
        }

        $profiles = $this->profiles->getPublicProfiles($userIds);
        $roles = $this->auth->getRolesByUserIds($userIds);
        $found = [];
        foreach ($userIds as $id) {
            if (($profiles[$id] ?? null) === null) {
                continue;
            }
            $slugs = array_map(fn ($role) => $role->slug, $roles[$id] ?? []);
            if (array_intersect($anyOf, $slugs) !== [] && ($alsoAnyOf === null || array_intersect($alsoAnyOf, $slugs) !== [])) {
                $found[] = (int) $id;
            }
        }

        return $found;
    }
}
