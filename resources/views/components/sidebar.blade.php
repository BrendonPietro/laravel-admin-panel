@php
    $logo = config('admin-panel.brand.logo');
    $logoUrl = $logo && ! str_starts_with($logo, 'http') && ! str_starts_with($logo, '//') ? asset($logo) : $logo;
    $homeUrl = Route::has('admin-panel.dashboard') ? route('admin-panel.dashboard') : url('/');
@endphp

<aside id="ap-sidebar" class="ap-sidebar" x-bind:class="{ 'is-open': sidebarOpen }">
    <div class="ap-sidebar__header">
        <a href="{{ $homeUrl }}" class="ap-sidebar__brand">
            @if ($logoUrl)
                <img src="{{ $logoUrl }}" alt="{{ config('admin-panel.brand.name') }}">
            @else
                <span>{{ config('admin-panel.brand.name') }}</span>
            @endif
        </a>

        <button
            type="button"
            class="ap-btn ap-btn--ghost ap-btn--icon ap-sidebar__close"
            x-ref="sidebarClose"
            x-on:click="closeSidebar()"
        >
            <x-admin-panel::icon name="x" :label="__('admin-panel::messages.close_menu')" />
        </button>
    </div>

    <nav class="ap-sidebar__nav" aria-label="{{ __('admin-panel::messages.main_navigation') }}">
        <ul class="ap-nav__list" role="list">
            @foreach ($entries as $entry)
                @if ($entry instanceof \BrendonPietro\AdminPanel\Navigation\MenuGroup)
                    <li class="ap-nav__group">
                        <p class="ap-nav__heading" id="ap-nav-group-{{ $loop->index }}">{{ $entry->label() }}</p>

                        <ul class="ap-nav__list" role="list" aria-labelledby="ap-nav-group-{{ $loop->index }}">
                            @foreach ($entry->visibleItems($gate) as $item)
                                <x-admin-panel::nav-item :item="$item" :gate="$gate" :request="$request" />
                            @endforeach
                        </ul>
                    </li>
                @else
                    <x-admin-panel::nav-item :item="$entry" :gate="$gate" :request="$request" />
                @endif
            @endforeach
        </ul>
    </nav>

    @isset($footer)
        <div class="ap-sidebar__footer">{{ $footer }}</div>
    @endisset
</aside>
