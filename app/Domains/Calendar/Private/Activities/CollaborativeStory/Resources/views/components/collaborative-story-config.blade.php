@props(['activity' => null])

@php
    $configService = app(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryConfigService::class);

    // The create form renders this panel with no activity yet.
    $settings = $activity ? $configService->settingsFor($activity->id) : null;

    $registrationEndsAt = old(
        'collaborative_story.registration_ends_at',
        $settings?->registration_ends_at?->format('Y-m-d\TH:i') ?? '',
    );

    // « Le Jardin » is a site parameter, set by an admin in the configuration page.
    $gardenConfigured = $configService->gardenUserId() !== null;
    $garden = $configService->gardenProfile();

    $selectable = $configService->selectableStories((int) auth()->id());
    $baseStoryId = $settings?->base_story_id;
    $baseStory = $configService->baseStoryFor($settings);
    $selectedStoryId = (string) old('collaborative_story.base_story_id', $baseStoryId ?? '');
    $attachedFromGarden = $baseStoryId !== null && $garden !== null && $settings->base_story_owner_id === $garden->user_id;

    $source = old('collaborative_story.story_source')
        ?? match (true) {
            $attachedFromGarden => 'garden',
            $baseStoryId !== null => 'own',
            $garden !== null => 'garden',
            default => 'own',
        };
    if ($garden === null) {
        $source = 'own';
    }

    // The attached story stays listed, in the list of its source, even when this
    // gestionnaire could not have picked it (a colleague's own story, a deleted one).
    $offeredIds = array_map(fn ($s) => $s->id, array_merge($selectable['own'], $selectable['garden']));
    $attachedOutsideLists = $baseStoryId !== null && ! in_array($baseStoryId, $offeredIds, true);
    $lists = [
        'garden' => ['stories' => $selectable['garden'], 'extra' => $attachedOutsideLists && $attachedFromGarden],
        'own' => ['stories' => $selectable['own'], 'extra' => $attachedOutsideLists && ! $attachedFromGarden],
    ];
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

    @php
        $writingStarted = $settings?->writing_started_at !== null;
        $otherActivity = ($activity && $baseStoryId !== null)
            ? $configService->otherActivityUsing($baseStoryId, $activity->id)
            : null;
    @endphp

    @if($otherActivity)
        <p class="text-sm text-warning" data-testid="cs-story-shared">
            {{ __('collaborative-story::collaborative-story.config.base_story_shared_warning', ['name' => $otherActivity->name]) }}
        </p>
    @endif

    @if($writingStarted)
        {{-- No field is posted: an absent base_story_id means « keep » (and the service refuses a forged change). --}}
        <div class="max-w-md flex flex-col gap-1" data-testid="cs-story-locked">
            <p class="text-sm font-medium">{{ __('collaborative-story::collaborative-story.config.base_story_label') }}</p>
            <p class="text-sm">{{ $baseStory?->title ?? __('collaborative-story::collaborative-story.config.base_story_deleted_option') }}</p>
            <p class="text-xs text-fg/60">{{ __('collaborative-story::collaborative-story.validation.base_story_locked') }}</p>
        </div>
    @else
    {{-- Only the select of the chosen source is enabled, so only it is posted. --}}
    <fieldset class="max-w-md flex flex-col gap-2" x-data="{ source: @js($source) }" data-testid="cs-story-field">
        <legend class="text-sm font-medium">{{ __('collaborative-story::collaborative-story.config.base_story_label') }}</legend>
        <p class="text-xs text-fg/60">{{ __('collaborative-story::collaborative-story.config.base_story_hint') }}</p>

        <label class="inline-flex items-center gap-2 text-sm">
            <input type="radio" name="collaborative_story[story_source]" value="garden" x-model="source"
                @checked($source === 'garden') @disabled($garden === null) />
            @if($garden !== null)
                {{ __('collaborative-story::collaborative-story.config.source_garden', ['name' => $garden->display_name]) }}
            @else
                {{ __('collaborative-story::collaborative-story.config.source_garden_plain') }}
            @endif
        </label>
        @if(! $gardenConfigured)
            <p class="text-sm text-warning" data-testid="cs-garden-undefined">{{ __('collaborative-story::collaborative-story.config.garden_undefined') }}</p>
        @elseif($garden === null)
            <p class="text-sm text-warning" data-testid="cs-garden-missing">{{ __('collaborative-story::collaborative-story.config.garden_missing') }}</p>
        @endif

        <label class="inline-flex items-center gap-2 text-sm">
            <input type="radio" name="collaborative_story[story_source]" value="own" x-model="source"
                @checked($source === 'own') />
            {{ __('collaborative-story::collaborative-story.config.source_own') }}
        </label>

        @foreach($lists as $key => $list)
            @continue($key === 'garden' && $garden === null)
            <div x-show="source === '{{ $key }}'" @if($source !== $key) style="display: none" @endif>
                <x-shared::input-label for="cs_base_story_{{ $key }}">
                    {{ __('collaborative-story::collaborative-story.config.base_story_' . $key . '_label') }}
                </x-shared::input-label>
                <select id="cs_base_story_{{ $key }}" name="collaborative_story[base_story_id]"
                    x-bind:disabled="source !== '{{ $key }}'" @disabled($source !== $key)
                    class="mt-1 block w-full rounded-md border-border surface-read text-on-surface">
                    <option value="">{{ __('collaborative-story::collaborative-story.config.base_story_none') }}</option>
                    @if($list['extra'])
                        <option value="{{ $baseStoryId }}" @selected($selectedStoryId === (string) $baseStoryId)>
                            {{ $baseStory?->title ?? __('collaborative-story::collaborative-story.config.base_story_deleted_option') }}
                        </option>
                    @endif
                    @foreach($list['stories'] as $story)
                        <option value="{{ $story->id }}" @selected($selectedStoryId === (string) $story->id)>{{ $story->title }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach

        @if($baseStoryId !== null && $baseStory === null)
            <p class="mt-1 text-sm text-error" data-testid="cs-base-story-deleted">{{ __('collaborative-story::collaborative-story.config.base_story_deleted') }}</p>
        @elseif($baseStory?->visibility === 'private')
            <p class="mt-1 text-sm text-warning" data-testid="cs-base-story-private">{{ __('collaborative-story::collaborative-story.config.base_story_private') }}</p>
        @endif
        <x-shared::input-error :messages="$errors->get('collaborative_story.base_story_id')" class="mt-1" />
    </fieldset>
    @endif
</div>

@if($activity)
    {{-- Edit only: the planning and the sign-ups are tabs of the edit page, in that
         order, before « Paramètres ». They are outside the activity form: the planning
         has its own form and route, so saving the activity does not touch it. --}}
    @php
        $participantList = app(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryParticipantService::class)
            ->participantsForManagers($activity->id);
        $planning = app(\App\Domains\Calendar\Private\Activities\CollaborativeStory\Services\CollaborativeStoryPlanningReader::class)->read($activity);
        $planningParticipants = array_map(fn ($entry) => $entry['profile'], $participantList);
        $planningClosed = \App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\ActivityFinished::check($activity->active_ends_at, $activity->archived_at);
        $registrationOpen = $configService->isRegistrationOpen($activity);

        // The tab opened first follows the life of the activity: « Paramètres » while
        // nobody has signed up, the sign-ups while registration runs, then the planning.
        $defaultTab = match (true) {
            $errors->getBag('planning')->any(), ! $planning->isEmpty() => 'planning',
            $participantList === [] => null,
            $registrationOpen => 'participants',
            default => 'planning',
        };
    @endphp
    @push('activity-admin-tabs')
        <x-calendar::admin-tab key="planning" :label="__('collaborative-story::collaborative-story.config.tab_planning')"
            :default="$defaultTab === 'planning'" />
        <x-calendar::admin-tab key="participants" :label="__('collaborative-story::collaborative-story.config.tab_participants')"
            :badge="count($participantList)" :default="$defaultTab === 'participants'" />
    @endpush
    @push('activity-admin-tab-panels')
        <x-calendar::admin-tab-panel key="planning">
            @include('collaborative-story::partials._planning-form', [
                'activity' => $activity,
                'planning' => $planning,
                'participants' => $planningParticipants,
                'storySlug' => $baseStory?->slug,
                'closed' => $planningClosed,
            ])
        </x-calendar::admin-tab-panel>
        <x-calendar::admin-tab-panel key="participants">
            @include('collaborative-story::partials._participants', [
                'participants' => $participantList,
                'planning' => $planning,
                'registrationOpen' => $registrationOpen,
                'registrationEndsAt' => $settings?->registration_ends_at,
            ])
        </x-calendar::admin-tab-panel>
    @endpush
@endif
