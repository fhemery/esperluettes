@php
    /** @var list<\App\Domains\Calendar\Private\Activities\CollaborativeStory\View\Models\PlannedChapterView> $planning */
    /** @var bool $isManager */
    /** @var \App\Domains\Calendar\Private\Models\Activity $activity */
    $lang = 'collaborative-story::collaborative-story.planning.';
@endphp

<div class="surface-read p-6 rounded-lg flex flex-col gap-4" data-testid="cs-planning">
    <h3 class="text-lg font-bold">{{ __($lang . 'form.title') }}</h3>

    @if($planning === [])
        <p data-testid="cs-plan-empty">{{ __($lang . 'page.empty') }}</p>
        @if($isManager)
            <a class="underline text-sm" data-testid="cs-plan-edit-link"
               href="{{ route('calendar.admin.activities.edit', $activity->id) }}">{{ __($lang . 'page.edit_link') }}</a>
        @endif
    @else
        <p class="text-sm text-fg/70">{{ __($lang . 'form.indicative') }}</p>

        <ol class="flex flex-col gap-3">
            @foreach($planning as $chapter)
                <li class="rounded-lg border p-4 flex flex-col gap-2 {{ $chapter->mine ? 'border-primary border-2' : 'border-border' }}"
                    data-testid="cs-plan-row" @if($chapter->mine) data-mine="1" @endif>
                    <div class="flex flex-wrap items-center gap-2">
                        <h4 class="text-sm font-semibold">{{ __($lang . 'form.chapter', ['number' => $chapter->number]) }}</h4>
                        <span class="text-xs rounded px-2 py-0.5 surface-read border border-border" data-testid="cs-plan-status">{{ $chapter->status->label() }}</span>
                        @if($chapter->mine)
                            <span class="text-xs rounded px-2 py-0.5 bg-primary/20" data-testid="cs-plan-mine">{{ __($lang . 'page.mine') }}</span>
                        @endif
                        @if($chapter->noPlume)
                            <span class="text-xs rounded px-2 py-0.5 bg-warning/20 text-warning" data-testid="cs-plan-no-plume">{{ __($lang . 'form.no_plume') }}</span>
                        @endif
                    </div>

                    @if($chapter->title !== null)
                        <p><a class="underline" data-testid="cs-plan-title" href="{{ $chapter->url }}">{{ $chapter->title }}</a></p>
                    @endif

                    <dl class="text-sm grid gap-1 sm:grid-cols-3">
                        <div>
                            <dt class="text-xs text-fg/60">{{ __($lang . 'form.plumes') }}</dt>
                            <dd data-testid="cs-plan-plumes">{{ $chapter->plumes === [] ? __($lang . 'page.unassigned') : implode(', ', $chapter->plumes) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-fg/60">{{ __($lang . 'form.writing_ends_at') }}</dt>
                            <dd><time x-data x-text="DateUtils.formatDateTime(@js($chapter->writingEndsAt->toIso8601String()))"></time></dd>
                        </div>
                        <div>
                            <dt class="text-xs text-fg/60">{{ __($lang . 'form.publishes_at') }}</dt>
                            <dd><time x-data x-text="DateUtils.formatDateTime(@js($chapter->publishesAt->toIso8601String()))"></time></dd>
                        </div>
                    </dl>

                    @if($chapter->draftUrl !== null)
                        <a class="text-xs underline" data-testid="cs-plan-draft-link" href="{{ $chapter->draftUrl }}">{{ __($lang . 'form.draft_link') }}</a>
                    @endif
                </li>
            @endforeach
        </ol>
    @endif
</div>
