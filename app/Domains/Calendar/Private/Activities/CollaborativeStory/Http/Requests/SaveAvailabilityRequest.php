<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The payload behind signing up and editing availability. Authorization is the
 * controller's job: it depends on the activity, not on the payload.
 */
class SaveAvailabilityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'availability' => ['required', 'string', 'max:1000'],
        ];
    }

    public function messages(): array
    {
        return [
            'availability.required' => __('collaborative-story::collaborative-story.validation.availability_required'),
            'availability.max' => __('collaborative-story::collaborative-story.validation.availability_max'),
        ];
    }
}
