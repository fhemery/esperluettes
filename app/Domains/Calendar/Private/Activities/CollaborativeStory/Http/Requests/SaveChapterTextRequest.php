<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Requests;

use App\Domains\Calendar\Private\Models\Activity;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A plume's text. No field chooses the story, its owner account or the Story
 * chapter: those come from the settings row and the planning. The note limit less
 * the mention, the blank-text and the sanitising rules are the services'.
 */
class SaveChapterTextRequest extends FormRequest
{
    private const LANG = 'collaborative-story::collaborative-story.writing.validation.';

    public function authorize(): bool
    {
        // Who may write is the writing service's, under the activity lock.
        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required_trimmed', 'string', 'max:255'],
            'content' => ['required', 'string'],
            'author_note' => ['nullable', 'string', 'maxstripped:1000'],
            'base_fingerprint' => ['nullable', 'string', 'max:128'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required_trimmed' => __(self::LANG . 'title_required'),
            'title.max' => __(self::LANG . 'title_max'),
            'content.required' => __(self::LANG . 'content_required'),
            'author_note.maxstripped' => __(self::LANG . 'note_max', ['max' => 1000]),
        ];
    }

    /** Back to the activity's page, never `back()`. */
    protected function getRedirectUrl(): string
    {
        $activity = $this->route('activity');

        return $activity instanceof Activity
            ? route('calendar.activities.show', $activity->slug)
            : parent::getRedirectUrl();
    }
}
