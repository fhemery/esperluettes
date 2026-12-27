<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Controllers;

use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Requests\SavePlanningRequest;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPlanningService;
use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/** The planning form of the edit page. The rules, and the lock, are the service's. */
class CollaborativeStoryPlanningController
{
    public function __construct(private readonly CollaborativeStoryPlanningService $planning) {}

    public function update(SavePlanningRequest $request, Activity $activity): RedirectResponse
    {
        if ($activity->activity_type !== CollaborativeStoryRegistration::ACTIVITY_TYPE) {
            abort(404);
        }

        $data = $request->validated();
        $this->planning->save($activity->id, $data['chapters'] ?? [], $data['removed'] ?? [], (int) Auth::id());

        return redirect()->route('calendar.admin.activities.edit', $activity->id)
            ->with('success', __('collaborative-story::collaborative-story.planning.flash.saved'));
    }
}
