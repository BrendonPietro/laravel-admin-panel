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
                    @php
                        $items = $entry->visibleItems($gate);
                        // The section of the current page opens by itself; the others stay as they were left.
                        $current = collect($items)->contains(fn ($item) => $item->isActive($request));
                    @endphp
                    <li class="ap-nav__group ap-nav__group--collapsible">
                        <button
                            type="button"
                            class="ap-nav__toggle"
                            id="ap-nav-group-{{ $loop->index }}"
                            data-ap-nav-toggle="{{ $entry->key() }}"
                            @if ($current) data-ap-current @endif
                            aria-expanded="{{ $current ? 'true' : 'false' }}"
                            aria-controls="ap-nav-group-{{ $loop->index }}-items"
                        >
                            <span class="ap-nav__label">{{ $entry->label() }}</span>
                            <x-admin-panel::icon name="chevron-down" size="sm" />
                        </button>

                        <div class="ap-nav__collapse" id="ap-nav-group-{{ $loop->index }}-items">
                            <ul class="ap-nav__list" role="list" aria-labelledby="ap-nav-group-{{ $loop->index }}">
                                @foreach ($items as $item)
                                    <x-admin-panel::nav-item :item="$item" :gate="$gate" :request="$request" />
                                @endforeach
                            </ul>
                        </div>
                    </li>
                @else
                    <x-admin-panel::nav-item :item="$entry" :gate="$gate" :request="$request" />
                @endif
            @endforeach
        </ul>
    </nav>

    {{-- The sections left open, before the first paint. --}}
    <script>
        (() => {
            let stored = {};

            try {
                stored = JSON.parse(localStorage.getItem('ap-nav-groups')) || {};
            } catch {}

            document.querySelectorAll('[data-ap-nav-toggle]:not([data-ap-current])').forEach((button) => {
                if (stored[button.dataset.apNavToggle]) {
                    button.setAttribute('aria-expanded', 'true');
                }
            });
@if (\BrendonPietro\AdminPanel\Navigation\PageNavigation::enabled())

            // The menu stays where it is between screens: opened by its address, it starts
            // with the current page in sight (only the menu scrolls).
            const nav = document.querySelector('.ap-sidebar__nav');
            const current = nav?.querySelector('[aria-current="page"]');

            if (current) {
                const box = nav.getBoundingClientRect();
                const row = current.getBoundingClientRect();

                if (row.top < box.top || row.bottom > box.bottom) {
                    nav.scrollTop += row.top - box.top - (box.height - row.height) / 2;
                }
            }
@endif
        })();
    </script>

    @isset($footer)
        <div class="ap-sidebar__footer">{{ $footer }}</div>
    @endisset
</aside>
