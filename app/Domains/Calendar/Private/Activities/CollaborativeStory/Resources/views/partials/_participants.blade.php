@props([])

{{-- Edit page only: the gestionnaires' view of the sign-ups. Availability is private
     to its author and the gestionnaires, and always printed escaped. --}}
@php
    /** @var list<array{profile: \App\Domains\Shared\Dto\ProfileDto, availability: string, joinedAt: ?\Illuminate\Support\Carbon}> $participants */
    /** @var \App\Domains\Calendar\Private\Activities\CollaborativeStory\Support\Planning $planning */
    $lang = 'collaborative-story::collaborative-story.';

    // Chapter numbers of each plume, from the planning already read for the form.
    $chaptersOf = [];
    foreach ($planning->chapters as $state) {
        foreach ($state->writerIds as $userId) {
            $chaptersOf[$userId][] = $state->number;
        }
    }
@endphp

<div class="surface-bg p-6 rounded-lg flex flex-col gap-4 max-w-3xl" data-testid="cs-participants">
    <div class="flex flex-col gap-1">
        <h2 class="text-base font-semibold">
            {{ __($lang . 'config.participants_title') }}
            @if($participants !== [])
                <span class="text-fg/60 font-normal">· {{ __($lang . 'config.participants_count', ['count' => count($participants)]) }}</span>
            @endif
        </h2>
        @if($registrationOpen && $registrationEndsAt)
            <p class="text-sm text-success flex items-center gap-1" data-testid="cs-participants-registration-open">
                <span class="material-symbols-outlined text-base" aria-hidden="true">how_to_reg</span>
                {{ __($lang . 'registration_open_until', ['date' => $registrationEndsAt->isoFormat('LLL')]) }}
            </p>
        @else
            <p class="text-sm text-fg/70 flex items-center gap-1" data-testid="cs-participants-registration-closed">
                <span class="material-symbols-outlined text-base" aria-hidden="true">lock_clock</span>
                {{ __($lang . 'registration_closed') }}
            </p>
        @endif
        <p class="text-xs text-fg/60">{{ __($lang . 'config.participants_private') }}</p>
    </div>

    @if($participants === [])
        <p class="text-sm text-fg/70">{{ __($lang . 'config.participants_empty') }}</p>
    @else
        <ul class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            @foreach($participants as $entry)
                @php
                    $profile = $entry['profile'];
                    $numbers = $chaptersOf[$profile->user_id] ?? [];
                @endphp
                <li class="surface-read rounded-lg border border-border p-4 flex flex-col gap-3" data-participant="{{ $profile->user_id }}">
                    <div class="flex items-center gap-3">
                        <x-shared::avatar :url="$profile->avatar_url" :name="$profile->display_name" size="sm" />
                        <div class="flex flex-col min-w-0">
                            <a href="{{ route('profile.show', ['profile' => $profile->slug]) }}"
                               class="text-sm font-semibold truncate hover:underline">{{ $profile->display_name }}</a>
                            @if($entry['joinedAt'])
                                <span class="text-xs text-fg/60">{{ __($lang . 'config.participant_joined_at', ['date' => $entry['joinedAt']->isoFormat('LL')]) }}</span>
                            @endif
                        </div>
                    </div>

                    <p class="text-xs flex items-center gap-1 {{ $numbers === [] ? 'text-fg/60' : 'text-fg' }}">
                        <span class="material-symbols-outlined text-base" aria-hidden="true">edit_note</span>
                        @if($numbers === [])
                            {{ __($lang . 'config.participant_no_chapter') }}
                        @else
                            {{ __($lang . 'config.participant_chapters', ['numbers' => implode(', ', $numbers)]) }}
                        @endif
                    </p>

                    <div class="flex flex-col gap-1">
                        <span class="text-xs font-semibold uppercase tracking-wide text-fg/60">{{ __($lang . 'config.participant_availability') }}</span>
                        <p class="text-sm whitespace-pre-line break-words border-l-2 border-accent/50 pl-3">{{ $entry['availability'] }}</p>
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</div>
