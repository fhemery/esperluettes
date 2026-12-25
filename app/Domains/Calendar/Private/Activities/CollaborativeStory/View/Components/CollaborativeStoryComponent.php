<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Components;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class CollaborativeStoryComponent extends Component
{
    public function __construct(
        public Activity $activity,
        private readonly CollaborativeStoryConfigService $configService,
    ) {}

    public function render(): View
    {
        return view('collaborative-story::components.collaborative-story', [
            'activity' => $this->activity,
            'registrationOpen' => $this->configService->isRegistrationOpen($this->activity),
            'registrationEndsAt' => $this->configService->settingsFor($this->activity->id)?->registration_ends_at,
        ]);
    }
}
