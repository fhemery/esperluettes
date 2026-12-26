<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Controllers;

use App\Domains\Auth\Public\Api\AuthPublicApi;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\CollaborativeStoryRegistration;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Requests\SaveChapterTextRequest;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryWritingService;
use App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\WritingRefusedException;
use App\Domains\Calendar\Private\Models\Activity;
use App\Domains\Story\Public\Contracts\ChapterDraftException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

/**
 * A plume's save. Always back to the activity's page with what they typed: a
 * chapter removed or closed while they wrote must not cost them their text.
 */
class CollaborativeStoryWritingController
{
    public function __construct(
        private readonly CollaborativeStoryWritingService $writing,
        private readonly AuthPublicApi $auth,
    ) {}

    public function update(SaveChapterTextRequest $request, Activity $activity, int $plannedChapterId): RedirectResponse
    {
        if ($activity->activity_type !== CollaborativeStoryRegistration::ACTIVITY_TYPE) {
            abort(404);
        }
        if (! $this->auth->hasAnyRole((array) ($activity->role_restrictions ?? []))) {
            abort(404);
        }

        $data = $request->validated();
        $page = redirect()->route('calendar.activities.show', $activity->slug);

        try {
            $this->writing->save(
                $activity->id,
                $plannedChapterId,
                (int) Auth::id(),
                (string) $data['title'],
                (string) $data['content'],
                $data['author_note'] ?? null,
                $data['base_fingerprint'] ?? null,
            );
        } catch (WritingRefusedException $e) {
            return $page->withInput()->with('cs_writing_refusal', $e->reason->value);
        } catch (ChapterDraftException) {
            // Only `Stale` reaches here: the text changed since the form was loaded.
            return $page->withInput()->with('cs_writing_conflict', $plannedChapterId);
        } catch (ValidationException $e) {
            return $page->withInput()->withErrors($e->errors());
        }

        return $page->with('success', __('collaborative-story::collaborative-story.writing.flash.saved'));
    }
}
