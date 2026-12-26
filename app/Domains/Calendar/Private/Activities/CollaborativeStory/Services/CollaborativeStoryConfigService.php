<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Services;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStorySettings;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityLock;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Calendar\Public\Contracts\ActivityState;
use App\Domains\Config\Public\Api\ConfigPublicApi;
use App\Domains\Shared\Contracts\ProfilePublicApi;
use App\Domains\Shared\Dto\ProfileDto;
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
 * story may be the base story: one of the official « Le Jardin » account (a site
 * parameter only admins change), or one the gestionnaire is the only author of.
 */
class CollaborativeStoryConfigService
{
    /** Site parameter `calendar.collaborative_story_garden_user_id`; 0 means not defined. */
    public const CONFIG_DOMAIN = 'calendar';
    public const GARDEN_PARAMETER = 'collaborative_story_garden_user_id';

    public const SOURCE_GARDEN = 'garden';
    public const SOURCE_OWN = 'own';

    private const LANG = 'collaborative-story::collaborative-story.validation.';

    public function __construct(
        private readonly StoryPublicApi $stories,
        private readonly ProfilePublicApi $profiles,
        private readonly ConfigPublicApi $config,
        private readonly ActivityLock $lock,
    ) {}

    /** `$lock`: read with `lockForUpdate()`, for a transaction that read before the activity lock. */
    public function settingsFor(int $activityId, bool $lock = false): ?CollaborativeStorySettings
    {
        return CollaborativeStorySettings::query()
            ->where('activity_id', $activityId)
            ->when($lock, fn ($q) => $q->lockForUpdate())
            ->first();
    }

    /** The account set in the site parameter, or null when none is set. */
    public function gardenUserId(): ?int
    {
        $id = (int) $this->config->getParameterValue(self::GARDEN_PARAMETER, self::CONFIG_DOMAIN);

        return $id > 0 ? $id : null;
    }

    /** The official « Le Jardin » account, or null when none is set or it is deactivated or gone. */
    public function gardenProfile(): ?ProfileDto
    {
        $id = $this->gardenUserId();

        return $id !== null ? $this->profiles->getPublicProfile($id) : null;
    }

    /**
     * Create or update the activity's settings row. Runs inside the activity's
     * transaction: a refusal is a ValidationException that rolls everything back.
     *
     * A changed story must match the chosen source (`story_source`): « Le Jardin »
     * among its authors, or the actor as its only author. An unchanged story is
     * kept as it is; an absent key keeps it, an empty one detaches it.
     *
     * @param array<string,mixed> $config the panel's validated fields
     */
    public function saveSettings(int $activityId, int $actorId, array $config): CollaborativeStorySettings
    {
        // The activity form may have changed nothing (no UPDATE, so no lock held): take it here,
        // then read the settings row under a lock too, as the transaction's snapshot is older.
        $this->lock->lock($activityId);
        $current = CollaborativeStorySettings::query()->where('activity_id', $activityId)->lockForUpdate()->first();
        $oldStory = $current?->base_story_id;
        $story = array_key_exists('base_story_id', $config)
            ? ($config['base_story_id'] === null ? null : (int) $config['base_story_id'])
            : $oldStory;

        if ($story !== $oldStory) {
            if ($current?->writing_started_at !== null) {
                $this->refuse('base_story_locked');
            }
            if ($story !== null && ($other = $this->otherActivityUsing($story, $activityId)) !== null) {
                $this->refuse('story_shared', ['name' => $other->name]);
            }
        }

        if ($story === null) {
            $owner = null;
        } elseif ($story !== $oldStory) {
            $owner = $this->ownerFor($story, $actorId, $config['story_source'] ?? null);
        } else {
            $owner = $current?->base_story_owner_id;
        }

        return CollaborativeStorySettings::query()->updateOrCreate(
            ['activity_id' => $activityId],
            [
                'registration_ends_at' => Carbon::parse($config['registration_ends_at']),
                'base_story_id' => $story,
                'base_story_owner_id' => $owner,
            ],
        );
    }

    /**
     * The stories a gestionnaire may pick: those of « Le Jardin », and their own
     * (not co-authored with anyone, and not already a « Le Jardin » story).
     *
     * @return array{own: UserStoryListItemDto[], garden: UserStoryListItemDto[]}
     */
    public function selectableStories(int $actorId): array
    {
        $gardenId = $this->gardenProfile()?->user_id;
        $garden = $gardenId !== null ? $this->stories->getStoriesForUser($gardenId) : [];
        $gardenIds = array_map(fn (UserStoryListItemDto $s) => $s->id, $garden);

        $own = array_values(array_filter(
            $this->stories->getStoriesForUser($actorId, excludeCoauthored: true),
            fn (UserStoryListItemDto $s) => ! in_array($s->id, $gardenIds, true),
        ));

        return ['own' => $own, 'garden' => $garden];
    }

    /**
     * Another unfinished collaborative activity using the story (finished: the end or
     * the archiving has passed; no end means unfinished), or null.
     */
    public function otherActivityUsing(int $storyId, int $exceptActivityId): ?Activity
    {
        $now = Carbon::now();

        return Activity::query()
            ->join('calendar_collaborative_story_settings as s', 's.activity_id', '=', 'calendar_activities.id')
            ->where('s.base_story_id', $storyId)
            ->where('calendar_activities.id', '!=', $exceptActivityId)
            ->where(fn ($q) => $q->whereNull('calendar_activities.active_ends_at')->orWhere('calendar_activities.active_ends_at', '>', $now))
            ->where(fn ($q) => $q->whereNull('calendar_activities.archived_at')->orWhere('calendar_activities.archived_at', '>', $now))
            ->orderBy('calendar_activities.id')
            ->select('calendar_activities.*')
            ->first();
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
     * The account that makes the story acceptable for the chosen source, or a
     * refusal. A deleted or unknown story has no authors.
     */
    private function ownerFor(int $storyId, int $actorId, ?string $source): int
    {
        $authors = $this->stories->getAuthorIds($storyId);

        if ($source === self::SOURCE_GARDEN) {
            $gardenId = $this->gardenProfile()?->user_id;
            if ($gardenId === null) {
                $this->refuse('garden_undefined');
            }

            return in_array($gardenId, $authors, true) ? $gardenId : $this->refuse('base_story_not_garden');
        }

        if ($source === self::SOURCE_OWN) {
            return $authors === [$actorId] ? $actorId : $this->refuse('base_story_not_own');
        }

        $this->refuse('story_source_required');
    }

    /** @param array<string,string> $replace */
    private function refuse(string $key, array $replace = []): never
    {
        throw ValidationException::withMessages(['collaborative_story.base_story_id' => __(self::LANG . $key, $replace)]);
    }
}
