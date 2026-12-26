@props([])

{{-- Edit page only, pushed after the activity form: it has its own <form> and its own
     error bag. Rows are rendered here; « Ajouter » clones the <template> below, with
     `__KEY__` replaced by `new-N`. No HTML `required` in the template. Dates are posted
     in UTC (the datetime component converts on submit), so `old()` is the same string. --}}
@php
    $lang = 'collaborative-story::collaborative-story.planning.form.';
    $bag = $errors->getBag('planning');
    $fmt = fn ($date) => $date?->format('Y-m-d\TH:i') ?? '';
    $hasOld = old('chapters') !== null || old('removed') !== null;
    $oldRows = (array) old('chapters', []);
    $oldRemoved = array_map('intval', (array) old('removed', []));

    $newKeys = array_values(array_filter(array_keys($oldRows), fn ($k) => str_starts_with((string) $k, 'new-')));
    $highest = 0;
    foreach ($newKeys as $k) {
        $highest = max($highest, (int) substr((string) $k, 4));
    }
@endphp

<form method="POST" action="{{ route('calendar.admin.collaborative-story.planning.update', $activity) }}"
      class="surface-bg p-6 rounded-lg flex flex-col gap-4 max-w-3xl" data-testid="cs-planning"
      x-data="{
          next: {{ $highest + 1 }},
          count: 5,
          rowCount: {{ count($planning->chapters) + count($newKeys) }},
          add() {
              const html = this.$refs.template.innerHTML.replaceAll('__KEY__', 'new-' + this.next);
              this.next++;
              this.$refs.rows.insertAdjacentHTML('beforeend', html);
              this.rowCount++;
          },
          prepare() {
              const n = Math.max(1, Math.min(50, parseInt(this.count, 10) || 1));
              for (let i = 0; i < n; i++) this.add();
          },
      }">
    @csrf
    @method('PUT')

    <h2 class="text-base font-semibold">{{ __($lang . 'title') }}</h2>
    <p class="text-xs text-fg/60" data-testid="cs-planning-indicative">{{ __($lang . 'indicative') }}</p>
    <x-shared::input-error :messages="$bag->get('planning')" class="mt-1" data-testid="cs-planning-errors" />

    @if($closed)
        <p class="text-sm text-warning">{{ __($lang . 'closed') }}</p>
    @endif

    @if($planning->isEmpty() && $newKeys === [] && ! $closed)
        <div class="flex flex-wrap items-end gap-2" x-ref="prepareBox" x-show="rowCount === 0">
            <div>
                <x-shared::input-label for="cs_planning_count">{{ __($lang . 'count_label') }}</x-shared::input-label>
                <input id="cs_planning_count" type="number" min="1" max="50" x-model="count"
                    class="mt-1 block w-28 rounded-md border-border surface-read text-on-surface" />
            </div>
            <x-shared::button type="button" color="neutral" x-on:click="prepare()">{{ __($lang . 'prepare') }}</x-shared::button>
        </div>
    @elseif($planning->isEmpty() && $newKeys === [])
        <p class="text-sm text-fg/70">{{ __($lang . 'empty') }}</p>
    @endif

    <ol class="flex flex-col gap-3" x-ref="rows">
        @foreach($planning->chapters as $state)
            @php
                $key = (string) $state->chapter->id;
                $row = $oldRows[$key] ?? $oldRows[$state->chapter->id] ?? null;
            @endphp
            @include('collaborative-story::partials._planning-row', [
                'key' => $key,
                'state' => $state,
                'number' => $state->number,
                'ends' => $row['writing_ends_at'] ?? $fmt($state->chapter->writing_ends_at),
                'publishes' => $row['publishes_at'] ?? $fmt($state->chapter->publishes_at),
                'userIds' => $hasOld && $row !== null ? array_map('intval', (array) ($row['user_ids'] ?? [])) : $state->writerIds,
                'removed' => in_array($state->chapter->id, $oldRemoved, true),
                'participants' => $participants,
                'bag' => $bag,
                'storySlug' => $storySlug,
                'closed' => $closed,
            ])
        @endforeach
        @foreach($newKeys as $key)
            @include('collaborative-story::partials._planning-row', [
                'key' => (string) $key,
                'ends' => $oldRows[$key]['writing_ends_at'] ?? '',
                'publishes' => $oldRows[$key]['publishes_at'] ?? '',
                'userIds' => array_map('intval', (array) ($oldRows[$key]['user_ids'] ?? [])),
                'participants' => $participants,
                'bag' => $bag,
            ])
        @endforeach
    </ol>

    @unless($closed)
        <template x-ref="template">
            @include('collaborative-story::partials._planning-row', [
                'key' => '__KEY__',
                'participants' => $participants,
                'bag' => $bag,
            ])
        </template>

        <div class="flex flex-wrap gap-3">
            <x-shared::button type="button" color="neutral" x-on:click="add()" data-testid="cs-planning-add">{{ __($lang . 'add') }}</x-shared::button>
            <x-shared::button type="submit" color="primary" data-testid="cs-planning-save">{{ __($lang . 'save') }}</x-shared::button>
        </div>
    @endunless
</form>
