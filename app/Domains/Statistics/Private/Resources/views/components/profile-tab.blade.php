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

    $charts = [
        [__('statistics::profile.comments_written_over_time'), $stats->writtenSeries],
        [__('statistics::profile.comments_received_over_time'), $stats->receivedSeries],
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

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        @foreach ($charts as [$title, $series])
            @php $last = $series === [] ? null : $series[array_key_last($series)]; @endphp
            <section class="min-w-0 flex flex-col gap-2">
                <h2 class="text-lg font-semibold text-fg">{{ $title }}</h2>
                <x-statistics::line-chart
                    :data="$series"
                    :label="$title"
                    cumulative
                    color="rgb(var(--color-accent))"
                    background-color="rgba(var(--color-accent), 0.1)"
                    :role="$last ? 'img' : null"
                    :aria-label="$last ? __('statistics::profile.chart_summary', ['title' => $title, 'total' => $last->cumulativeValue]) : null"
                />
            </section>
        @endforeach
    </div>
</div>

@once
    @push('scripts')
        @vite('app/Domains/Statistics/Private/Resources/js/charts.js')
    @endpush
@endonce
