<?php

declare(strict_types=1);

namespace App\Domains\Calendar\Private\Activities\CollaborativeStory\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Shape only: the dates, the plumes and every planning rule are the service's, which
 * checks them on the whole list under the activity lock.
 */
class SavePlanningRequest extends FormRequest
{
    protected $errorBag = 'planning';

    public function authorize(): bool
    {
        // The route's role middleware is the authorization.
        return true;
    }

    public function rules(): array
    {
        return [
            'chapters' => ['nullable', 'array', 'max:100'],
            'chapters.*' => ['array'],
            'chapters.*.writing_ends_at' => ['nullable', 'string', 'max:40'],
            'chapters.*.publishes_at' => ['nullable', 'string', 'max:40'],
            'chapters.*.user_ids' => ['nullable', 'array', 'max:200'],
            'chapters.*.user_ids.*' => ['integer'],
            'removed' => ['nullable', 'array', 'max:100'],
            'removed.*' => ['integer'],
        ];
    }
}
