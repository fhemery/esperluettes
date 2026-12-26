@php
    /** @var ?\App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Models\WritingPanel $panel */
    $lang = 'collaborative-story::collaborative-story.writing.';
    $clean = fn (?string $html) => \Mews\Purifier\Facades\Purifier::clean((string) $html, 'strict-with-links');
    $refusal = session('cs_writing_refusal');
@endphp

{{-- What a plume typed and could not save, to copy. Printed through the sanitiser:
     it is old input, i.e. raw request data. --}}
<div class="surface-read p-6 rounded-lg flex flex-col gap-3" data-testid="cs-typed-text">
    @if($panel === null && $refusal)
        <p data-testid="cs-writing-refusal">{{ __($lang . 'refusal.' . $refusal) }}</p>
    @endif
    <h3 class="text-lg font-bold">{{ __($lang . 'closed.typed') }}</h3>
    @if(old('title'))
        <p class="font-semibold" data-testid="cs-typed-title">{{ old('title') }}</p>
    @endif
    @if(old('content'))
        <div class="rich-content" data-testid="cs-typed-content">{!! $clean(old('content')) !!}</div>
    @endif
    @if(old('author_note'))
        <div class="rich-content text-sm" data-testid="cs-typed-note">{!! $clean(old('author_note')) !!}</div>
    @endif
</div>
