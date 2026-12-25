<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Auth\Public\Api\AuthPublicApi;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Calendar\Public\Contracts\ActivityState;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use App\Domains\Story\Public\Api\StoryPublicApi;
use App\Domains\Story\Public\Contracts\StorySummaryDto;
use App\Domains\Story\Public\Contracts\UserStoryListItemDto;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * What the admin configures on a collaborative-story activity, and the sign-up
 * window predicate every participant-facing screen consults.
 *
 * The only writer of the settings row, and so the one place that enforces which
 * story may be the base story (own story or one of « Le Jardin ») and that only
 * admins touch the « Le Jardin » designation.
 */
class CollaborativeStoryConfigService
{
    private const LANG = 'collaborative-story::collaborative-story.validation.';

    public function __construct(
        private readonly AuthPublicApi $auth,
        private readonly StoryPublicApi $stories,
        private readonly ProfilePublicApi $profiles,
    ) {}

    public function settingsFor(int $activityId): ?CollaborativeStorySettings
    {
        return CollaborativeStorySettings::query()->where('activity_id', $activityId)->first();
    }

    /** Only admins and tech-admins set, change or remove the « Le Jardin » designation. */
    public function mayDesignateGarden(): bool
    {
        return $this->auth->hasAnyRole([Roles::ADMIN, Roles::TECH_ADMIN]);
    }

    /**
     * Create or update the activity's settings row. Runs inside the activity's
     * transaction: a refusal is a ValidationException that rolls everything back.
     *
     * @param array<string,mixed> $config the panel's validated fields
     * @param array<int,mixed> $designatedUserIds accounts picked in the designation field
     */
    public function saveSettings(int $activityId, int $actorId, array $config, array $designatedUserIds): CollaborativeStorySettings
    {
        $current = $this->settingsFor($activityId);
        $oldGarden = $current?->garden_user_id;

        // 1. Designation: removal, else a picked account, else unchanged.
        $picked = array_values(array_unique(array_map('intval', $designatedUserIds)));
        if (count($picked) > 1) {
            $this->refuse('target_users', 'garden_too_many');
        }
        $garden = match (true) {
            ! empty($config['clear_garden']) => null,
            $picked !== [] => $picked[0],
            default => $oldGarden,
        };
        $gardenChanged = $garden !== $oldGarden;
        if ($gardenChanged && ! $this->mayDesignateGarden()) {
            $this->refuse('target_users', 'garden_not_allowed');
        }
        if ($gardenChanged && $garden !== null && $this->profiles->getPublicProfile($garden) === null) {
            $this->refuse('target_users', 'garden_unknown');
        }

        // 2–4. Base story: an absent key keeps it, an empty one detaches it.
        $oldStory = $current?->base_story_id;
        $story = array_key_exists('base_story_id', $config)
            ? ($config['base_story_id'] === null ? null : (int) $config['base_story_id'])
            : $oldStory;

        if ($story === null) {
            $owner = null;
        } elseif ($story !== $oldStory) {
            $owner = $this->ownerFor($story, $actorId, $garden)
                ?? $this->refuse('collaborative_story.base_story_id', 'base_story_not_allowed');
        } else {
            $owner = $current?->base_story_owner_id;
            if ($gardenChanged && $owner !== null && $owner === $oldGarden) {
                $owner = $this->ownerFor($story, $actorId, $garden)
                    ?? $this->refuse('collaborative_story.base_story_id', 'base_story_depends_on_garden');
            }
        }

        return CollaborativeStorySettings::query()->updateOrCreate(
            ['activity_id' => $activityId],
            [
                'registration_ends_at' => Carbon::parse($config['registration_ends_at']),
                'garden_user_id' => $garden,
                'base_story_id' => $story,
                'base_story_owner_id' => $owner,
            ],
        );
    }

    /**
     * The stories a gestionnaire may pick: their own (not co-authored with
     * anyone) and those of the *saved* « Le Jardin » account.
     *
     * @return array{own: UserStoryListItemDto[], garden: UserStoryListItemDto[]}
     */
    public function selectableStories(?CollaborativeStorySettings $settings, int $actorId): array
    {
        $gardenId = $settings?->garden_user_id;
        $garden = $gardenId !== null ? $this->stories->getStoriesForUser($gardenId) : [];
        $gardenIds = array_map(fn (UserStoryListItemDto $s) => $s->id, $garden);

        $own = array_values(array_filter(
            $this->stories->getStoriesForUser($actorId, excludeCoauthored: true),
            fn (UserStoryListItemDto $s) => ! in_array($s->id, $gardenIds, true),
        ));

        return ['own' => $own, 'garden' => $garden];
    }

    /** The attached story, or null when none is attached or it no longer exists. */
    public function baseStoryFor(?CollaborativeStorySettings $settings): ?StorySummaryDto
    {
        $storyId = $settings?->base_story_id;

        return $storyId !== null ? $this->stories->getStory($storyId) : null;
    }

    /**
     * Open in preview or active, until the deadline. A missing settings row
     * means closed (fail-safe).
     */
    public function isRegistrationOpen(Activity $activity): bool
    {
        if (! in_array($activity->state, [ActivityState::PREVIEW, ActivityState::ACTIVE], true)) {
            return false;
        }

        $settings = $this->settingsFor($activity->id);
        if ($settings === null) {
            return false;
        }

        return Carbon::now()->lessThan($settings->registration_ends_at);
    }

    /**
     * The account that makes the story acceptable: « Le Jardin » when it is one
     * of its authors, the actor when they are its only author, else none.
     * A deleted or unknown story has no authors.
     */
    private function ownerFor(int $storyId, int $actorId, ?int $gardenId): ?int
    {
        $authors = $this->stories->getAuthorIds($storyId);

        if ($gardenId !== null && in_array($gardenId, $authors, true)) {
            return $gardenId;
        }

        return $authors === [$actorId] ? $actorId : null;
    }

    private function refuse(string $field, string $key): never
    {
        throw ValidationException::withMessages([$field => __(self::LANG . $key)]);
    }
}
