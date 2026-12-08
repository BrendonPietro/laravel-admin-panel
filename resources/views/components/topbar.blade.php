@php
    $user = auth()->user();
    $userName = $user?->name ?? $user?->email;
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
            <div class="ap-topbar__user">
                <span class="ap-avatar" aria-hidden="true">{{ $initials }}</span>
                <span class="ap-topbar__user-name">{{ $userName }}</span>
            </div>
        </div>
    @endif
</header>
