@php
    /** @var \App\Domains\Calendar\Private\Models\Activity $activity */
    /** @var bool $registrationOpen */
    /** @var ?\Illuminate\Support\Carbon $registrationEndsAt */
@endphp

<div class="collaborative-story-activity flex flex-col gap-6">
    <div class="surface-read p-6 rounded-lg flex flex-col gap-2" data-testid="cs-registration">
        @if($registrationOpen)
            <p>{{ __('collaborative-story::collaborative-story.registration_open_until', ['date' => $registrationEndsAt->isoFormat('LLL')]) }}</p>
        @else
            <p>{{ __('collaborative-story::collaborative-story.registration_closed') }}</p>
        @endif
    </div>
</div>
