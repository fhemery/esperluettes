@php
    /** @var \App\Domains\Calendar\Private\Models\Activity $activity */
    /** @var string $storyState */
    /** @var ?\App\Domains\Story\Public\Contracts\StorySummaryDto $story */
    /** @var bool $registrationOpen */
    /** @var ?\Illuminate\Support\Carbon $registrationEndsAt */
    /** @var bool $isConfirmed */
    /** @var ?\App\Domains\Calendar\Private\Activities\CollaborativeStory\Models\CollaborativeStoryParticipant $participant */
    $lang = 'collaborative-story::collaborative-story.';
@endphp

<div class="collaborative-story-activity flex flex-col gap-6">
    {{-- Story block. A story the viewer cannot read arrives as null: only its
         absence is shown, never its title. --}}
    <div class="surface-read p-6 rounded-lg flex flex-col gap-2" data-testid="cs-story">
        <h3 class="text-lg font-bold">{{ __($lang . 'story.title') }}</h3>
        @if($storyState === 'linked')
            <a href="{{ route('stories.show', ['slug' => $story->slug]) }}" class="underline" data-testid="cs-story-link">{{ $story->title }}</a>
        @elseif($storyState === 'unavailable')
            <p data-testid="cs-story-unavailable">{{ __($lang . 'story.unavailable') }}</p>
        @else
            <p data-testid="cs-story-tba">{{ __($lang . 'story.to_be_announced') }}</p>
        @endif
    </div>

    <div class="surface-read p-6 rounded-lg flex flex-col gap-2" data-testid="cs-registration">
        @if($registrationOpen)
            <p>{{ __($lang . 'registration_open_until', ['date' => $registrationEndsAt->isoFormat('LLL')]) }}</p>
        @else
            <p>{{ __($lang . 'registration_closed') }}</p>
        @endif
    </div>

    @if($planning !== null)
        @include('collaborative-story::partials._planning', ['planning' => $planning, 'isManager' => $isManager, 'activity' => $activity])
    @endif

    @if($writingPanel !== null)
        @include('collaborative-story::partials._writing', ['panel' => $writingPanel, 'activity' => $activity])
    @endif

    @if((session('cs_writing_refusal') || session('cs_writing_conflict')) && ! ($writingPanel?->isOpen()) && (old('title') || old('content') || old('author_note')))
        @include('collaborative-story::partials._typed-text', ['panel' => $writingPanel])
    @endif

    {{-- Sign-up. Every write endpoint re-checks the window: hiding a control here
         is presentation, not authorization. Only the viewer's own availability is
         ever loaded, and it is printed escaped. --}}
    @if(! $isConfirmed)
        <div class="surface-read p-6 rounded-lg" data-testid="cs-confirmed-only">
            <p>{{ __($lang . 'enrolment.confirmed_only') }}</p>
        </div>
    @elseif($participant && $registrationOpen)
        <div class="surface-read p-6 rounded-lg flex flex-col gap-4" data-testid="cs-edit-panel">
            <h3 class="text-lg font-bold">{{ __($lang . 'enrolment.availability_label') }}</h3>
            <p class="text-sm text-fg/70">{{ __($lang . 'enrolment.availability_hint') }}</p>

            <form method="POST" action="{{ route('collaborative-story.participants.update', $activity->id) }}"
                  class="flex flex-col gap-4">
                @csrf
                @method('PUT')

                <textarea id="cs_availability" name="availability" rows="5" maxlength="1000" required
                    class="block w-full rounded-md border-border surface-read text-on-surface">{{ old('availability', $participant->availability) }}</textarea>
                <x-shared::input-error :messages="$errors->get('availability')" />

                <div class="flex justify-end">
                    <x-shared::button type="submit" color="primary" icon="save">
                        {{ __($lang . 'enrolment.save_button') }}
                    </x-shared::button>
                </div>
            </form>

            <div class="border-t border-border pt-4 flex justify-end">
                <button type="button" class="text-sm text-error underline" data-testid="cs-leave-button"
                        x-data x-on:click="$dispatch('open-modal', 'cs-leave')">
                    {{ __($lang . 'enrolment.leave_button') }}
                </button>
            </div>

            <x-shared::confirm-modal
                name="cs-leave"
                :title="__($lang . 'enrolment.leave_confirm_title')"
                :body="__($lang . 'enrolment.leave_confirm_body') . ($hasOwnUnpublished ? ' ' . __($lang . 'enrolment.leave_confirm_chapters') : '')"
                :cancel="__($lang . 'enrolment.leave_confirm_cancel')"
                :confirm="__($lang . 'enrolment.leave_confirm_confirm')"
                :action="route('collaborative-story.participants.destroy', $activity->id)"
                method="DELETE"
            />
        </div>
    @elseif($participant)
        <div class="surface-read p-6 rounded-lg flex flex-col gap-2" data-testid="cs-read-only">
            <h3 class="text-lg font-bold">{{ __($lang . 'enrolment.availability_label') }}</h3>
            <p class="text-sm text-fg/70">{{ __($lang . 'enrolment.read_only') }}</p>
            <p class="whitespace-pre-line">{{ $participant->availability }}</p>
        </div>
    @elseif($registrationOpen)
        <div class="surface-read p-6 rounded-lg flex flex-col gap-4" data-testid="cs-join-panel">
            <h3 class="text-lg font-bold">{{ __($lang . 'enrolment.join_title') }}</h3>
            <p class="text-sm text-fg/70">{{ __($lang . 'enrolment.availability_hint') }}</p>

            <form method="POST" action="{{ route('collaborative-story.participants.store', $activity->id) }}"
                  class="flex flex-col gap-4">
                @csrf

                <textarea id="cs_availability" name="availability" rows="5" maxlength="1000" required
                    class="block w-full rounded-md border-border surface-read text-on-surface">{{ old('availability') }}</textarea>
                <x-shared::input-error :messages="$errors->get('availability')" />

                <div class="flex justify-end">
                    <x-shared::button type="submit" color="primary" icon="edit_note">
                        {{ __($lang . 'enrolment.join_button') }}
                    </x-shared::button>
                </div>
            </form>
        </div>
    @endif
</div>
