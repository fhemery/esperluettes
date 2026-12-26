@props([
    'key',
    'state' => null,
    'ends' => '',
    'publishes' => '',
    'userIds' => [],
    'removed' => false,
    'participants' => [],
    'bag',
    'storySlug' => null,
    'closed' => false,
    'number' => null,
])

{{-- One chapter of the planning. A published chapter (or any, once the activity is
     finished) is text: no input, nothing posted. `$key` is the planned chapter's id,
     `new-N` for a new one, or `__KEY__` in the template cloned by « Ajouter ». --}}
@php
    $lang = 'collaborative-story::collaborative-story.planning.form.';
    $frozen = $closed || ($state?->isPublished ?? false);
    $writerNames = collect($participants)->filter(fn ($p) => in_array($p->user_id, $state?->writerIds ?? [], true))->map(fn ($p) => $p->display_name)->all();
@endphp

<li class="rounded-lg border border-border p-4 flex flex-col gap-3" data-planning-row data-testid="cs-planning-row"
    @if($state) data-chapter-id="{{ $state->chapter->id }}" @endif
    @unless($frozen) x-data="{ removed: @js($removed), confirming: false }" @endunless>
    <div class="flex flex-wrap items-center gap-2">
        <h3 class="text-sm font-semibold">
            {{ $number !== null ? __($lang . 'chapter', ['number' => $number]) : __($lang . 'new_chapter') }}
        </h3>
        @if($state)
            <span class="text-xs rounded px-2 py-0.5 surface-read" data-testid="cs-planning-status">{{ $state->status->label() }}</span>
            @if($state->isInTurn && $state->writerIds === [])
                <span class="text-xs rounded px-2 py-0.5 bg-warning/20 text-warning" data-testid="cs-planning-no-plume">{{ __($lang . 'no_plume') }}</span>
            @endif
            @if($state->story !== null && $storySlug !== null)
                <a class="text-xs underline" data-testid="cs-planning-draft-link"
                   href="{{ route('chapters.show', ['storySlug' => $storySlug, 'chapterSlug' => $state->story->slug]) }}">{{ __($lang . 'draft_link') }}</a>
            @endif
        @endif
    </div>

    @if($frozen)
        <dl class="text-sm grid gap-1 sm:grid-cols-2" data-testid="cs-planning-frozen">
            <div>
                <dt class="text-xs text-fg/60">{{ __($lang . 'writing_ends_at') }}</dt>
                <dd><time x-data x-text="DateUtils.formatDateTime(@js($state->chapter->writing_ends_at->toIso8601String()))"></time></dd>
            </div>
            <div>
                <dt class="text-xs text-fg/60">{{ __($lang . 'publishes_at') }}</dt>
                <dd><time x-data x-text="DateUtils.formatDateTime(@js($state->chapter->publishes_at->toIso8601String()))"></time></dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs text-fg/60">{{ __($lang . 'plumes') }}</dt>
                <dd>{{ $writerNames === [] ? '—' : implode(', ', $writerNames) }}</dd>
            </div>
        </dl>
        @if($state->isPublished)
            <p class="text-xs text-fg/60">{{ __($lang . 'published_note') }}</p>
        @endif
    @else
        <div x-show="removed" class="flex flex-col gap-2" @unless($removed) style="display: none" @endunless>
            <p class="text-sm">{{ __($lang . 'removed') }}</p>
            <button type="button" class="text-sm underline self-start" x-on:click="removed = false">{{ __($lang . 'undo_remove') }}</button>
            @if($state)
                <input type="hidden" name="removed[]" value="{{ $state->chapter->id }}" x-bind:disabled="!removed" @disabled(! $removed)>
            @endif
        </div>

        <div x-show="!removed" class="flex flex-col gap-3" @if($removed) style="display: none" @endif>
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <x-shared::input-label for="cs_planning_{{ $key }}_ends">{{ __($lang . 'writing_ends_at') }}</x-shared::input-label>
                    <x-shared::datetime-local-input id="cs_planning_{{ $key }}_ends" name="chapters[{{ $key }}][writing_ends_at]"
                        class="mt-1 block w-full" :value="$ends" />
                    <x-shared::input-error :messages="$bag->get('chapters.' . $key . '.writing_ends_at')" class="mt-1" />
                </div>
                <div>
                    <x-shared::input-label for="cs_planning_{{ $key }}_publishes">{{ __($lang . 'publishes_at') }}</x-shared::input-label>
                    <x-shared::datetime-local-input id="cs_planning_{{ $key }}_publishes" name="chapters[{{ $key }}][publishes_at]"
                        class="mt-1 block w-full" :value="$publishes" />
                    <x-shared::input-error :messages="$bag->get('chapters.' . $key . '.publishes_at')" class="mt-1" />
                </div>
            </div>

            <fieldset class="flex flex-col gap-1" data-testid="cs-planning-plumes">
                <legend class="text-sm font-medium">{{ __($lang . 'plumes') }}</legend>
                @forelse($participants as $participant)
                    <label class="inline-flex items-center gap-2 text-sm">
                        <input type="checkbox" name="chapters[{{ $key }}][user_ids][]" value="{{ $participant->user_id }}"
                            @checked(in_array($participant->user_id, $userIds, true)) />
                        {{ $participant->display_name }}
                    </label>
                @empty
                    <p class="text-xs text-fg/60">{{ __($lang . 'no_participants') }}</p>
                @endforelse
                <x-shared::input-error :messages="$bag->get('chapters.' . $key . '.user_ids')" class="mt-1" />
            </fieldset>

            @if($state === null)
                <button type="button" class="text-sm underline self-start"
                    x-on:click="rowCount--; $el.closest('[data-planning-row]').remove()">{{ __($lang . 'remove') }}</button>
            @else
                <div class="flex flex-col gap-2" data-testid="cs-planning-remove">
                    <button type="button" class="text-sm underline self-start" x-show="!confirming" x-on:click="confirming = true">{{ __($lang . 'remove') }}</button>
                    <div x-show="confirming" style="display: none" class="flex flex-col gap-2">
                        <p class="text-sm">{{ __($lang . 'remove_confirm') }}</p>
                        @if($state->hasText)
                            <p class="text-sm text-warning" data-testid="cs-planning-remove-text">{{ __($lang . 'remove_confirm_with_text') }}</p>
                        @endif
                        <div class="flex gap-3">
                            <button type="button" class="text-sm underline" x-on:click="removed = true; confirming = false">{{ __($lang . 'remove_yes') }}</button>
                            <button type="button" class="text-sm underline" x-on:click="confirming = false">{{ __($lang . 'remove_no') }}</button>
                        </div>
                    </div>
                </div>
            @endif
        </div>
    @endif
</li>
