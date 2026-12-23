@props([
    'title' => null,
    'description' => null,
    'breadcrumbs' => [],
])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $title ? $title.' · ' : '' }}{{ config('admin-panel.brand.name') }}</title>

    <x-admin-panel::app-icons />
    <x-admin-panel::early-clicks />

    @vite(config('admin-panel.vite.entries'), config('admin-panel.vite.build_directory'))
    @livewireStyles

    {{ $head ?? '' }}
</head>
<body class="ap-body">
    <a href="#ap-main" class="ap-skip-link">{{ __('admin-panel::messages.skip_to_content') }}</a>

    <div
        class="ap-shell"
        x-data="{
            sidebarOpen: false,
            openSidebar() {
                this.sidebarOpen = true;
                this.$nextTick(() => this.$refs.sidebarClose.focus());
            },
            closeSidebar() {
                if (! this.sidebarOpen) return;
                this.sidebarOpen = false;
                this.$nextTick(() => this.$refs.sidebarToggle.focus());
            },
        }"
        x-on:keydown.escape.window="closeSidebar()"
    >
        <x-admin-panel::sidebar>
            @isset($sidebarFooter)
                <x-slot:footer>{{ $sidebarFooter }}</x-slot:footer>
            @endisset
        </x-admin-panel::sidebar>

        <div class="ap-shell__overlay" x-show="sidebarOpen" x-transition.opacity x-on:click="closeSidebar()" x-cloak></div>

        <div class="ap-shell__main">
            <x-admin-panel::topbar>
                {{ $topbar ?? '' }}
            </x-admin-panel::topbar>

            <main id="ap-main" class="ap-main" tabindex="-1">
                @if (config('admin-panel.notice'))
                    <p class="ap-notice" role="note">{{ __(config('admin-panel.notice')) }}</p>
                @endif

                @if ($title || $breadcrumbs || isset($actions))
                    <x-admin-panel::page-header :title="$title" :description="$description" :breadcrumbs="$breadcrumbs">
                        @isset($actions)
                            <x-slot:actions>{{ $actions }}</x-slot:actions>
                        @endisset
                    </x-admin-panel::page-header>
                @endif

                {{ $slot }}
            </main>
        </div>
    </div>

    <x-admin-panel::toasts />
    <x-admin-panel::confirm-dialog />
    <x-admin-panel::session-expired />

    @livewireScripts
    {{ $scripts ?? '' }}
</body>
</html>
