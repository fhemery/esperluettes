@props(['activity' => null])

@php
    $configService = app(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService::class);

    // The create form renders this panel with no activity yet.
    $settings = $activity ? $configService->settingsFor($activity->id) : null;

    $registrationEndsAt = old(
        'collaborative_story.registration_ends_at',
        $settings?->registration_ends_at?->format('Y-m-d\TH:i') ?? '',
    );

    $mayDesignate = $configService->mayDesignateGarden();
    $gardenId = $settings?->garden_user_id;
    $gardenProfile = $gardenId !== null
        ? app(\App\Domains\Shared\Contracts\ProfilePublicApi::class)->getPublicProfile($gardenId)
        : null;

    // The story list follows the *saved* designation.
    $selectable = $configService->selectableStories($settings, (int) auth()->id());
    $baseStoryId = $settings?->base_story_id;
    $baseStory = $configService->baseStoryFor($settings);
    $selectedStoryId = (string) old('collaborative_story.base_story_id', $baseStoryId ?? '');

    // The attached story stays listed even when this gestionnaire could not pick it.
    $offeredIds = array_map(fn ($s) => $s->id, array_merge($selectable['own'], $selectable['garden']));
    $attachedOutsideLists = $baseStoryId !== null && ! in_array($baseStoryId, $offeredIds, true);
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

    <div class="flex flex-col gap-2" data-testid="cs-garden-field">
        <span class="text-sm font-medium">{{ __('collaborative-story::collaborative-story.config.garden_label') }}</span>
        <p class="text-sm">
            @if($gardenId === null)
                {{ __('collaborative-story::collaborative-story.config.garden_none') }}
            @elseif($gardenProfile === null)
                {{ __('collaborative-story::collaborative-story.config.garden_missing') }}
            @else
                {{ __('collaborative-story::collaborative-story.config.garden_current', ['name' => $gardenProfile->display_name]) }}
            @endif
        </p>

        @if($mayDesignate)
            <p class="text-xs text-fg/60">{{ __('collaborative-story::collaborative-story.config.garden_pick_hint') }}</p>
            {{-- Always empty at load: nothing picked keeps the current account. --}}
            <div class="max-w-md">
                <x-profile::profile-and-role-picker :profiles-only="true" />
            </div>
            @if($gardenId !== null)
                <label class="inline-flex items-center gap-2 text-sm">
                    <input type="checkbox" name="collaborative_story[clear_garden]" value="1"
                        @checked(old('collaborative_story.clear_garden')) />
                    {{ __('collaborative-story::collaborative-story.config.garden_clear') }}
                </label>
            @endif
            <p class="text-xs text-fg/60">{{ __('collaborative-story::collaborative-story.config.garden_save_hint') }}</p>
        @endif
        <x-shared::input-error :messages="$errors->get('target_users')" class="mt-1" />
    </div>

    <div class="max-w-md">
        <x-shared::input-label for="cs_base_story_id">
            {{ __('collaborative-story::collaborative-story.config.base_story_label') }}
        </x-shared::input-label>
        <p class="text-xs text-fg/60">{{ __('collaborative-story::collaborative-story.config.base_story_hint') }}</p>
        <select id="cs_base_story_id" name="collaborative_story[base_story_id]"
            class="mt-1 block w-full rounded-md border-border bg-surface-read text-on-surface">
            <option value="">{{ __('collaborative-story::collaborative-story.config.base_story_none') }}</option>
            @if($attachedOutsideLists)
                <option value="{{ $baseStoryId }}" @selected($selectedStoryId === (string) $baseStoryId)>
                    {{ $baseStory?->title ?? __('collaborative-story::collaborative-story.config.base_story_deleted_option') }}
                </option>
            @endif
            @if($selectable['own'] !== [])
                <optgroup label="{{ __('collaborative-story::collaborative-story.config.base_story_group_own') }}">
                    @foreach($selectable['own'] as $story)
                        <option value="{{ $story->id }}" @selected($selectedStoryId === (string) $story->id)>{{ $story->title }}</option>
                    @endforeach
                </optgroup>
            @endif
            @if($selectable['garden'] !== [])
                <optgroup label="{{ __('collaborative-story::collaborative-story.config.base_story_group_garden') }}">
                    @foreach($selectable['garden'] as $story)
                        <option value="{{ $story->id }}" @selected($selectedStoryId === (string) $story->id)>{{ $story->title }}</option>
                    @endforeach
                </optgroup>
            @endif
        </select>
        @if($baseStoryId !== null && $baseStory === null)
            <p class="mt-1 text-sm text-error" data-testid="cs-base-story-deleted">{{ __('collaborative-story::collaborative-story.config.base_story_deleted') }}</p>
        @elseif($baseStory?->visibility === 'private')
            <p class="mt-1 text-sm text-warning" data-testid="cs-base-story-private">{{ __('collaborative-story::collaborative-story.config.base_story_private') }}</p>
        @endif
        <x-shared::input-error :messages="$errors->get('collaborative_story.base_story_id')" class="mt-1" />
    </div>
</div>

@if($activity)
    {{-- Edit only. Pushed after the activity form: the list needs no form of its own,
         but this keeps it out of the submitted fields. Availability is escaped. --}}
    @php
        $participantList = app(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryParticipantService::class)
            ->participantsForManagers($activity->id);
    @endphp
    @push('activity-config-extras')
        <div class="surface-bg p-6 rounded-lg flex flex-col gap-4 max-w-3xl" data-testid="cs-participants">
            <h2 class="text-base font-semibold">{{ __('collaborative-story::collaborative-story.config.participants_title') }}</h2>

            @if($participantList === [])
                <p class="text-sm text-fg/70">{{ __('collaborative-story::collaborative-story.config.participants_empty') }}</p>
            @else
                <p class="text-sm text-fg/70">
                    {{ __('collaborative-story::collaborative-story.config.participants_count', ['count' => count($participantList)]) }}
                </p>
                <ul class="flex flex-col gap-4">
                    @foreach($participantList as $entry)
                        <li class="flex flex-col gap-1">
                            <span class="flex items-center gap-2">
                                <x-shared::avatar :url="$entry['profile']->avatar_url" :name="$entry['profile']->display_name" size="sm" />
                                <span class="text-sm font-medium">{{ $entry['profile']->display_name }}</span>
                            </span>
                            <p class="text-sm whitespace-pre-line break-words">{{ $entry['availability'] }}</p>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endpush
@endif
