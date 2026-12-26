@php
    /** @var \App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Models\WritingPanel $panel */
    /** @var \App\Domains\Calendar\Private\Models\Activity $activity */
    $lang = 'collaborative-story::collaborative-story.writing.';
    $clean = fn (?string $html) => \Mews\Purifier\Facades\Purifier::clean((string) $html, 'strict-with-links');
    $conflict = (int) session('cs_writing_conflict') === $panel->plannedChapterId;
    // After a conflict: the version shown beside the form. After any other error: the one
    // posted, null included. Otherwise the saved draft's. Never the current one after a
    // plain validation error, or an old text would silently replace a co-plume's.
    $fingerprint = $conflict
        ? $panel->fingerprint
        : (array_key_exists('base_fingerprint', (array) session()->getOldInput()) ? old('base_fingerprint') : $panel->fingerprint);
    $reason = $panel->refusal?->value ?? ($panel->isBlockDocument ? 'block_document' : null);
@endphp

<div class="surface-read p-6 rounded-lg flex flex-col gap-4" data-testid="cs-writing">
    @if($panel->isOpen())
        <h3 class="text-lg font-bold">{{ __($lang . 'form.heading', ['number' => $panel->number]) }}</h3>

        @if($conflict)
            <div class="rounded-lg border border-warning p-4 flex flex-col gap-2" data-testid="cs-writing-conflict">
                <p>{{ __($lang . 'form.conflict') }}</p>
                <h4 class="text-sm font-semibold">{{ __($lang . 'form.saved_version') }}</h4>
                <p class="font-semibold">{{ $panel->title }}</p>
                <div class="rich-content" data-testid="cs-writing-current">{!! $clean($panel->content) !!}</div>
                @if($panel->authorNote)
                    <div class="rich-content text-sm">{!! $clean($panel->authorNote) !!}</div>
                @endif
            </div>
        @endif

        <form method="POST" action="{{ route('collaborative-story.chapters.update', ['activity' => $activity->id, 'plannedChapterId' => $panel->plannedChapterId]) }}"
              class="flex flex-col gap-4" data-testid="cs-writing-form">
            @csrf
            @method('PUT')
            <input type="hidden" name="base_fingerprint" value="{{ $fingerprint ?? '' }}" data-testid="cs-writing-fingerprint">

            @if($conflict)
                <h4 class="text-sm font-semibold">{{ __($lang . 'form.your_version') }}</h4>
            @endif

            <div>
                <label for="cs_writing_title" class="block text-sm font-semibold">{{ __($lang . 'form.title') }}</label>
                <input type="text" id="cs_writing_title" name="title" maxlength="255" required
                       value="{{ old('title', $panel->title ?? '') }}"
                       class="block w-full rounded-md border-border surface-read text-on-surface">
                <x-shared::input-error :messages="$errors->get('title')" />
            </div>

            <div>
                <label for="cs-writing-content" class="block text-sm font-semibold">{{ __($lang . 'form.content') }}</label>
                <x-editor::rich-text id="cs-writing-content" name="content" toolbar="links" :nbLines="15"
                    :isMandatory="true"
                    :defaultValue="old('content', $panel->content ?? '')" />
                <x-shared::input-error :messages="$errors->get('content')" />
            </div>

            <div>
                <label for="cs-writing-note" class="block text-sm font-semibold">{{ __($lang . 'form.note') }}</label>
                <p class="text-sm text-fg/70">{{ __($lang . 'form.note_hint', ['max' => $panel->noteLimit]) }}</p>
                <x-editor::rich-text id="cs-writing-note" name="author_note" toolbar="narrative" :nbLines="5"
                    :defaultValue="old('author_note', $panel->authorNote ?? '')" />
                <x-shared::input-error :messages="$errors->get('author_note')" />
            </div>

            <div class="flex justify-end">
                <x-shared::button type="submit" color="primary" icon="save">{{ __($lang . 'form.save') }}</x-shared::button>
            </div>
        </form>
    @else
        <h3 class="text-lg font-bold">{{ __($lang . 'closed.heading', ['number' => $panel->number]) }}</h3>
        <p data-testid="cs-writing-closed">{{ __($lang . 'refusal.' . $reason) }}</p>

        @if($panel->hasText())
            <h4 class="text-sm font-semibold">{{ __($lang . 'closed.saved_text') }}</h4>
            <p class="font-semibold">{{ $panel->title }}</p>
            <div class="rich-content" data-testid="cs-writing-saved">{!! $clean($panel->content) !!}</div>
            @if($panel->authorNote)
                <div class="rich-content text-sm">{!! $clean($panel->authorNote) !!}</div>
            @endif
        @else
            <p class="text-sm text-fg/70">{{ __($lang . 'closed.no_text') }}</p>
        @endif
    @endif
</div>
