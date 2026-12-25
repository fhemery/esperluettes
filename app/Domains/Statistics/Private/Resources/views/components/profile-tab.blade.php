{{-- The owner-facing visibility indicator is rendered by the profile page from
     the tab's ProfileTabPrivacy declaration, not here. --}}
@php
    $figures = [
        ['stat-stories', $stats->stories, __('statistics::profile.stories')],
        ['stat-chapters', $stats->chapters, __('statistics::profile.chapters')],
        ['stat-words', $stats->words, __('statistics::profile.words')],
        ['stat-comments-written', $stats->rootCommentsWritten, __('statistics::profile.root_comments_written')],
        ['stat-comments-total', $stats->totalCommentsWritten, __('statistics::profile.total_comments_written')],
        ['stat-comments-received', $stats->rootCommentsReceived, __('statistics::profile.root_comments_received')],
    ];
@endphp

<div class="flex flex-col gap-6" data-statistics-profile-tab>
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        @foreach ($figures as [$testId, $value, $label])
            <x-statistics::digit
                :value="$value"
                :label="$label"
                size="lg"
                data-test-id="{{ $testId }}"
                class="p-4 rounded border border-accent/30"
            />
        @endforeach
    </div>
</div>
