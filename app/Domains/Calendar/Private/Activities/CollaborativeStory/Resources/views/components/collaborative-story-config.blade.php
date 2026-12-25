@props(['activity' => null])

@php
    $configService = app(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService::class);

    // The create form renders this panel with no activity yet.
    $settings = $activity ? $configService->settingsFor($activity->id) : null;

    $registrationEndsAt = old(
        'collaborative_story.registration_ends_at',
        $settings?->registration_ends_at?->format('Y-m-d\TH:i') ?? '',
    );
@endphp

{{-- No HTML `required` here: every type's panel is rendered, hidden, in the create form. --}}
<div class="surface-bg p-6 rounded-lg flex flex-col gap-4 collaborative-story-config" data-testid="cs-config-panel">
    <h2 class="text-base font-semibold">{{ __('collaborative-story::collaborative-story.config.section_title') }}</h2>
    <p class="text-xs text-fg/60">{{ __('collaborative-story::collaborative-story.config.registration_hint') }}</p>

    <div class="max-w-sm">
        <x-shared::input-label for="cs_registration_ends_at" :required="true">
            {{ __('collaborative-story::collaborative-story.config.registration_ends_at') }}
        </x-shared::input-label>
        <x-shared::datetime-local-input id="cs_registration_ends_at" name="collaborative_story[registration_ends_at]"
            class="mt-1 block w-full" :value="$registrationEndsAt" />
        <x-shared::input-error :messages="$errors->get('collaborative_story.registration_ends_at')" class="mt-1" />
    </div>
</div>
