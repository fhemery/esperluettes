<x-admin::layout>
    <div class="flex flex-col gap-6 max-w-3xl">
        <div class="flex items-center gap-4">
            <a href="{{ route('calendar.admin.activities.index') }}" class="text-fg/60 hover:text-fg">
                <span class="material-symbols-outlined">arrow_back</span>
            </a>
            <x-shared::title>{{ __('calendar::admin.activities.edit_title') }}</x-shared::title>
        </div>

        {{-- Rendered first, into a buffer: the type's config component, inside the
             form, pushes its tabs while it renders, and the tab bar comes above. --}}
        @php ob_start(); @endphp
        <form method="POST" action="{{ route('calendar.admin.activities.update', $activity) }}"
              class="flex flex-col gap-6"
              enctype="multipart/form-data">
            @csrf
            @method('PUT')
            @include('calendar::pages.admin.activities._form', ['activity' => $activity])
        </form>

        {{-- Panels an activity type manages through its own routes: they need
             their own <form>, which cannot nest inside the one above. --}}
        @stack('activity-config-extras')
        @php $parameters = ob_get_clean(); @endphp

        @if(trim($__env->yieldPushContent('activity-admin-tabs')) === '')
            {!! $parameters !!}
        @else
            {{-- A type's tabs come first, then « Paramètres ». It opens on the tab the
                 type marks `data-default`, else on « Paramètres »; on « Paramètres »
                 whenever the activity form came back with errors. Its panel stays first
                 in the DOM, so the activity form is still the page's first form. --}}
            <div class="flex flex-col gap-6"
                 x-data="{ tab: @js($errors->any() ? 'parameters' : null) }"
                 x-init="tab ??= ($el.querySelector('[role=tab][data-default]')?.dataset.tab ?? 'parameters')">
                <nav class="flex overflow-x-auto border-b border-border" role="tablist"
                     aria-label="{{ __('calendar::admin.tabs.label') }}">
                    @stack('activity-admin-tabs')
                    <x-calendar::admin-tab key="parameters" :label="__('calendar::admin.tabs.parameters')" />
                </nav>

                <x-calendar::admin-tab-panel key="parameters">{!! $parameters !!}</x-calendar::admin-tab-panel>
                @stack('activity-admin-tab-panels')
            </div>
        @endif
    </div>
</x-admin::layout>
