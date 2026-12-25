<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Support\DateOrderRule;
use App\Domains\Calendar\Public\Api\ActivityRegistrationInterface;
use Illuminate\Support\Facades\Auth;

class CollaborativeStoryRegistration implements ActivityRegistrationInterface
{
    public const ACTIVITY_TYPE = 'collaborative-story';

    /** Where the config panel's own fields live in the activity form payload. */
    public const CONFIG_KEY = 'collaborative_story';

    public function displayComponentKey(): string
    {
        return 'collaborative-story::collaborative-story-component';
    }

    public function configComponentKey(): ?string
    {
        return 'collaborative-story::collaborative-story-config';
    }

    /**
     * The mandatory sign-up deadline, bounded by the activity's own dates, which
     * travel in the same payload. `bail` keeps a missing value on the translated
     * `required` message and hands the rest to DateOrderRule.
     */
    public function configRules(): array
    {
        return [
            self::CONFIG_KEY . '.registration_ends_at' => [
                'bail',
                'required',
                DateOrderRule::notBefore(
                    'preview_starts_at',
                    'collaborative-story::collaborative-story.validation.registration_ends_before_preview_start',
                ),
                DateOrderRule::notAfter(
                    'active_ends_at',
                    'collaborative-story::collaborative-story.validation.registration_ends_after_activity_end',
                ),
            ],
            self::CONFIG_KEY . '.base_story_id' => ['nullable', 'integer'],
            self::CONFIG_KEY . '.clear_garden' => ['nullable', 'boolean'],
            // Posted by the profile picker of the designation field.
            'target_users' => ['nullable', 'array'],
            'target_users.*' => ['integer'],
        ];
    }

    /** Runs inside the activity's transaction: the activity never exists without its settings row. */
    public function persistConfig(int $activityId, array $validated): void
    {
        $config = $validated[self::CONFIG_KEY] ?? null;
        if (! is_array($config)) {
            return;
        }

        app(CollaborativeStoryConfigService::class)->saveSettings(
            $activityId,
            (int) Auth::id(),
            $config,
            $validated['target_users'] ?? [],
        );
    }
}
