<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Controllers;

use App\Domains\Auth\Public\Api\AuthPublicApi;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Requests\SaveAvailabilityRequest;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryParticipantService;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * A member's three write actions on their own sign-up. Each re-derives the
 * activity type, role restrictions and sign-up window itself: a forged POST
 * never went past a rendered page.
 */
class CollaborativeStoryParticipantController
{
    public function __construct(
        private readonly CollaborativeStoryParticipantService $service,
        private readonly CollaborativeStoryConfigService $config,
        private readonly AuthPublicApi $auth,
    ) {}

    public function store(SaveAvailabilityRequest $request, Activity $activity): RedirectResponse
    {
        $this->assertMayWrite($activity);

        $this->service->join($activity->id, (int) Auth::id(), $this->availability($request));

        return back()->with('success', __('collaborative-story::collaborative-story.flash.joined'));
    }

    public function update(SaveAvailabilityRequest $request, Activity $activity): RedirectResponse
    {
        $this->assertMayWrite($activity);

        $participant = $this->service->participantFor($activity->id, (int) Auth::id());
        if ($participant === null) {
            abort(403);
        }

        $this->service->updateAvailability($participant, $this->availability($request));

        return back()->with('success', __('collaborative-story::collaborative-story.flash.saved'));
    }

    public function destroy(Activity $activity): RedirectResponse
    {
        $this->assertMayWrite($activity);

        $this->service->leave($activity->id, (int) Auth::id());

        return back()->with('success', __('collaborative-story::collaborative-story.flash.left'));
    }

    /** The three checks every write shares: type (404), role restrictions (404), window (403). */
    private function assertMayWrite(Activity $activity): void
    {
        if ($activity->activity_type !== CollaborativeStoryRegistration::ACTIVITY_TYPE) {
            abort(404);
        }

        if (! $this->auth->hasAnyRole((array) ($activity->role_restrictions ?? []))) {
            abort(404);
        }

        if (! $this->config->isRegistrationOpen($activity)) {
            abort(403);
        }
    }

    private function availability(SaveAvailabilityRequest $request): string
    {
        return trim((string) $request->validated()['availability']);
    }
}
