<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Components;

use App\Domains\Auth\Public\Api\AuthPublicApi;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryParticipantService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryWritingService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Models\PlanningViewBuilder;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Story\Public\Api\StoryPublicApi;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\Component;

class CollaborativeStoryComponent extends Component
{
    public function __construct(
        public Activity $activity,
        private readonly CollaborativeStoryConfigService $configService,
        private readonly CollaborativeStoryParticipantService $participants,
        private readonly AuthPublicApi $auth,
        private readonly StoryPublicApi $stories,
        private readonly PlanningViewBuilder $planning,
        private readonly CollaborativeStoryWritingService $writing,
    ) {}

    public function render(): View
    {
        $userId = (int) Auth::id();
        $settings = $this->configService->settingsFor($this->activity->id);

        // linked | to_be_announced | unavailable. The story is only handed to the
        // view when the viewer may read it: a private title never reaches Blade.
        $storyState = 'to_be_announced';
        $story = null;
        if ($settings?->base_story_id !== null) {
            $found = $this->configService->baseStoryFor($settings);
            if ($found === null) {
                $storyState = 'unavailable';
            } elseif ($this->stories->canRead($userId > 0 ? $userId : null, $found->id)) {
                $storyState = 'linked';
                $story = $found;
            }
        }

        $participant = $userId > 0 ? $this->participants->participantFor($this->activity->id, $userId) : null;
        $isConfirmed = $userId > 0 && $this->auth->hasAnyRole([Roles::USER_CONFIRMED, Roles::MODERATOR, Roles::ADMIN, Roles::TECH_ADMIN]);
        $isManager = $userId > 0 && $this->auth->hasAnyRole([Roles::MODERATOR, Roles::ADMIN, Roles::TECH_ADMIN]);

        // The planning is built only for a confirmed participant or a gestionnaire.
        $planning = ($isConfirmed && ($participant !== null || $isManager))
            ? $this->planning->for($this->activity, $userId, $isManager)
            : null;

        // Only a confirmed current plume gets the writing panel.
        $writingPanel = $isConfirmed ? $this->writing->panelFor($this->activity, $userId) : null;

        return view('collaborative-story::components.collaborative-story', [
            'storyState' => $storyState,
            'story' => $story,
            'activity' => $this->activity,
            'registrationOpen' => $this->configService->isRegistrationOpen($this->activity),
            'registrationEndsAt' => $this->configService->settingsFor($this->activity->id)?->registration_ends_at,
            'isConfirmed' => $isConfirmed,
            'isManager' => $isManager,
            'planning' => $planning,
            'writingPanel' => $writingPanel,
            'hasOwnUnpublished' => collect($planning ?? [])->contains(fn ($c) => $c->mine && ! $c->isPublished),
            // Only the viewer's own row is ever loaded.
            'participant' => $participant,
        ]);
    }
}
