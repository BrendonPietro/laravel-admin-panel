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
    @if (\BrendonPietro\AdminPanel\Facades\AdminPanel::user() !== null && Route::has('admin-panel.session'))
        {{-- Keeps this page signed in: every 10 minutes, sooner with a shorter session. --}}
        <meta name="ap-session" content="{{ route('admin-panel.session') }}" data-login="{{ route('admin-panel.login') }}" data-logout="{{ route('admin-panel.logout') }}" data-every="{{ max(30, min(600, (int) config('session.lifetime') * 30)) }}">
    @endif
    @if (\BrendonPietro\AdminPanel\Navigation\PageNavigation::enabled())
        {{-- Screens change without a reload (resources/js/navigate.js); a new version of the assets reloads. --}}
        <meta name="ap-navigate" content="{{ \BrendonPietro\AdminPanel\Navigation\PageNavigation::path() }}" data-except="{{ json_encode(\BrendonPietro\AdminPanel\Navigation\PageNavigation::except()) }}" data-version="{{ app(\Illuminate\Foundation\Vite::class)->manifestHash(config('admin-panel.vite.build_directory')) }}">
    @endif

    <title>{{ $title ? $title.' · ' : '' }}{{ config('admin-panel.brand.name') }}</title>

    <x-admin-panel::app-icons />
    <x-admin-panel::theme-script menu />
    <x-admin-panel::early-clicks />

    @vite(config('admin-panel.vite.entries'), config('admin-panel.vite.build_directory'))
    @livewireStyles

    {{ $head ?? '' }}
</head>
<body class="ap-body">
    <a href="#ap-main" class="ap-skip-link">{{ __('admin-panel::messages.skip_to_content') }}</a>

    <div class="ap-shell ap-shell--header" x-data="apShell" x-on:keydown.escape.window="closeSidebar()">
        <x-admin-panel::topbar>
            {{ $topbar ?? '' }}
        </x-admin-panel::topbar>

        <x-admin-panel::sidebar>
            @isset($sidebarFooter)
                <x-slot:footer>{{ $sidebarFooter }}</x-slot:footer>
            @endisset
        </x-admin-panel::sidebar>

        <div class="ap-shell__overlay" x-bind:class="{ 'is-open': sidebarOpen }" x-on:click="closeSidebar()" aria-hidden="true"></div>

        {{-- Under an open drawer the page takes no focus. --}}
        <div class="ap-shell__main" x-effect="$el.inert = sidebarOpen">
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
