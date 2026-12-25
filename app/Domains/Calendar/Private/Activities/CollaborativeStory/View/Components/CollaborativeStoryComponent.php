<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Components;

use App\Domains\Auth\Public\Api\AuthPublicApi;
use App\Domains\Auth\Public\Api\Roles;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryParticipantService;
use App\Domains\Calendar\Private\Models\Activity;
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
    ) {}

    public function render(): View
    {
        $userId = (int) Auth::id();

        return view('collaborative-story::components.collaborative-story', [
            'activity' => $this->activity,
            'registrationOpen' => $this->configService->isRegistrationOpen($this->activity),
            'registrationEndsAt' => $this->configService->settingsFor($this->activity->id)?->registration_ends_at,
            'isConfirmed' => $userId > 0 && $this->auth->hasAnyRole([Roles::USER_CONFIRMED, Roles::MODERATOR, Roles::ADMIN, Roles::TECH_ADMIN]),
            // Only the viewer's own row is ever loaded.
            'participant' => $userId > 0 ? $this->participants->participantFor($this->activity->id, $userId) : null,
        ]);
    }
}
