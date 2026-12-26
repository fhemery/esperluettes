@props([
    'key',
    'label',
    // A number shown beside the label, e.g. a count of sign-ups.
    'badge' => null,
    // The tab the edit page opens on, when no error points elsewhere.
    'default' => false,
])

{{-- One tab of the admin edit page (pages.admin.activities.edit). A type pushes
     its tabs to `activity-admin-tabs` and their panels, `<x-calendar::admin-tab-panel>`,
     to `activity-admin-tab-panels`. --}}
<button type="button" role="tab" data-tab="{{ $key }}"{{ $default ? ' data-default' : '' }}
    id="activity-tab-{{ $key }}" aria-controls="activity-panel-{{ $key }}" data-testid="activity-tab-{{ $key }}"
    x-bind:aria-selected="tab === @js($key) ? 'true' : 'false'"
    x-bind:tabindex="tab === @js($key) ? '0' : '-1'"
    x-on:click="tab = @js($key)"
    x-on:keydown.arrow-right.prevent="const b = [...$el.parentElement.querySelectorAll('[role=tab]')]; const n = b[(b.indexOf($el) + 1) % b.length]; n.focus(); n.click();"
    x-on:keydown.arrow-left.prevent="const b = [...$el.parentElement.querySelectorAll('[role=tab]')]; const p = b[(b.indexOf($el) - 1 + b.length) % b.length]; p.focus(); p.click();"
    class="shrink-0 inline-flex items-center gap-2 whitespace-nowrap py-3 px-3 border-b-2 focus:outline-hidden focus-visible:ring-2 focus-visible:ring-accent"
    x-bind:class="tab === @js($key) ? 'border-accent font-bold text-fg' : 'border-transparent text-fg/70 hover:text-fg'">
    {{ $label }}
    @if($badge !== null)
        <x-shared::badge size="xs" color="accent" data-testid="activity-tab-badge">{{ $badge }}</x-shared::badge>
    @endif
</button>
