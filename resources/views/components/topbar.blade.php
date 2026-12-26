@php
    $user = \BrendonPietro\AdminPanel\Facades\AdminPanel::user() ?? auth()->user();
    $userLogin = \BrendonPietro\AdminPanel\Facades\AdminPanel::loginName($user);
    $userName = $user?->name ?? $userLogin;
    $initials = $userName
        ? collect(preg_split('/\s+/', trim($userName)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('')
        : null;

    $brand = config('admin-panel.brand');
    $asset = fn (?string $path) => blank($path) ? null : (\Illuminate\Support\Str::isUrl($path) || str_starts_with($path, '//') ? $path : asset($path));
    // Configs published before these options existed don't have the keys.
    $logo = $asset($brand['logo'] ?? null);
    $logoDark = $asset($brand['logo_dark'] ?? null);
    $showName = $logo === null || ($brand['show_name'] ?? true);
    $homeUrl = Route::has('admin-panel.dashboard') ? route('admin-panel.dashboard') : url('/');
    $darkMode = config('admin-panel.theme.dark_mode', true);
@endphp

<header class="ap-topbar">
    <div class="ap-topbar__start">
        <button
            type="button"
            class="ap-btn ap-btn--ghost ap-btn--icon ap-topbar__toggle"
            x-ref="sidebarToggle"
            x-on:click="typeof toggleSidebar === 'function' ? toggleSidebar() : openSidebar()"
            aria-controls="ap-sidebar"
            x-bind:aria-expanded="String(typeof expanded === 'boolean' ? expanded : sidebarOpen)"
            aria-expanded="false"
            x-bind:aria-label="(typeof expanded === 'boolean' ? expanded : sidebarOpen) ? @js(__('admin-panel::messages.close_menu')) : @js(__('admin-panel::messages.open_menu'))"
            aria-label="{{ __('admin-panel::messages.open_menu') }}"
        >
            <x-admin-panel::icon name="menu" />
        </button>

        <a href="{{ $homeUrl }}" class="ap-topbar__brand">
            @if ($logo)
                <img src="{{ $logo }}" alt="{{ $showName ? '' : $brand['name'] }}" @class(['ap-topbar__logo', 'ap-logo--light' => $logoDark !== null])>
                @if ($logoDark)
                    <img src="{{ $logoDark }}" alt="{{ $showName ? '' : $brand['name'] }}" class="ap-topbar__logo ap-logo--dark">
                @endif
            @endif
            @if ($showName)
                <span class="ap-topbar__name">{{ $brand['name'] }}</span>
            @endif
        </a>
    </div>

    <div class="ap-topbar__middle">
        {{ $slot }}
    </div>

    <div class="ap-topbar__end">
        @if ($darkMode)
            <button
                type="button"
                class="ap-btn ap-btn--ghost ap-btn--icon ap-theme-toggle"
                data-ap-theme-toggle
                aria-pressed="false"
                aria-label="{{ __('admin-panel::messages.dark_mode') }}"
                title="{{ __('admin-panel::messages.dark_mode') }}"
            >
                <span class="ap-theme-icons" aria-hidden="true">
                    <x-admin-panel::icon name="moon" class="ap-theme-icons__moon" />
                    <x-admin-panel::icon name="sun" class="ap-theme-icons__sun" />
                </span>
            </button>
        @endif

        @if ($userName)
            <div
                class="ap-popover ap-user-menu"
                x-data="{ open: false }"
                x-on:keydown.escape.stop="open = false; $refs.userButton.focus()"
                x-on:click.outside="open = false"
            >
                <button
                    type="button"
                    class="ap-topbar__user"
                    x-ref="userButton"
                    x-on:click="open = ! open"
                    x-bind:aria-expanded="open.toString()"
                    aria-expanded="false"
                    aria-controls="ap-user-menu"
                    aria-haspopup="true"
                >
                    <span class="ap-avatar" aria-hidden="true">{{ $initials }}</span>
                    <span class="ap-topbar__user-name">{{ $userName }}</span>
                    <span class="ap-sr-only">{{ __('admin-panel::messages.user_menu') }}</span>
                    <x-admin-panel::icon name="chevron-down" size="sm" />
                </button>

                <div class="ap-popover__panel ap-user-menu__panel" id="ap-user-menu" x-show="open" x-cloak x-transition:enter-start="ap-popover__panel--closed" x-transition:leave-end="ap-popover__panel--closed">
                    <div class="ap-user-menu__header">
                        <span class="ap-user-menu__name">{{ $userName }}</span>
                        @if ($userLogin && $userLogin !== $userName)
                            <span class="ap-user-menu__email">{{ $userLogin }}</span>
                        @endif
                    </div>

                    @if (\Illuminate\Support\Facades\Route::has('admin-panel.profile') && \BrendonPietro\AdminPanel\Facades\AdminPanel::canEditProfile())
                        <a href="{{ route('admin-panel.profile') }}" class="ap-user-menu__item">
                            <x-admin-panel::icon name="circle-user" size="sm" />
                            {{ __('admin-panel::messages.profile') }}
                        </a>
                    @endif

                    @if ($darkMode)
                        <button type="button" class="ap-user-menu__item ap-user-menu__theme" data-ap-theme-toggle>
                            <span class="ap-theme-icons" aria-hidden="true">
                                <x-admin-panel::icon name="moon" size="sm" class="ap-theme-icons__moon" />
                                <x-admin-panel::icon name="sun" size="sm" class="ap-theme-icons__sun" />
                            </span>
                            <span class="ap-theme-label--light">{{ __('admin-panel::messages.dark_mode') }}</span>
                            <span class="ap-theme-label--dark">{{ __('admin-panel::messages.light_mode') }}</span>
                        </button>
                    @endif

                    @if (\Illuminate\Support\Facades\Route::has('admin-panel.logout'))
                        <form method="POST" action="{{ route('admin-panel.logout') }}" class="ap-user-menu__form">
                            @csrf
                            <button type="submit" class="ap-user-menu__item">
                                <x-admin-panel::icon name="log-out" size="sm" />
                                {{ __('admin-panel::messages.logout') }}
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @endif
    </div>
</header>
