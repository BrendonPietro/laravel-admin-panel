@php
    $user = \BrendonPietro\AdminPanel\Facades\AdminPanel::user() ?? auth()->user();
    $userLogin = \BrendonPietro\AdminPanel\Facades\AdminPanel::loginName($user);
    $userName = $user?->name ?? $userLogin;
    $initials = $userName
        ? collect(preg_split('/\s+/', trim($userName)))->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('')
        : null;
@endphp

<header class="ap-topbar">
    <div class="ap-topbar__start">
        <button
            type="button"
            class="ap-btn ap-btn--ghost ap-btn--icon ap-topbar__toggle"
            x-ref="sidebarToggle"
            x-on:click="openSidebar()"
            aria-controls="ap-sidebar"
            x-bind:aria-expanded="sidebarOpen.toString()"
            aria-expanded="false"
        >
            <x-admin-panel::icon name="menu" :label="__('admin-panel::messages.open_menu')" />
        </button>

        {{ $slot }}
    </div>

    @if ($userName)
        <div class="ap-topbar__end">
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

                <div class="ap-popover__panel ap-user-menu__panel" id="ap-user-menu" x-show="open" x-cloak x-transition.opacity>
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
        </div>
    @endif
</header>
