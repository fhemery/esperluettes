@props(['key'])

<div role="tabpanel" id="activity-panel-{{ $key }}" aria-labelledby="activity-tab-{{ $key }}"
    x-show="tab === @js($key)" x-cloak class="flex flex-col gap-6">
    {{ $slot }}
</div>
