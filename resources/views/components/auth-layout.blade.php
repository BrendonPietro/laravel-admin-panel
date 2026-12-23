{{-- Layout of the sign-in screens: a centered card with the brand. --}}
@props([
    'title',
    'description' => null,
])

@php
    $brand = config('admin-panel.brand');
    // Configs published before the option existed don't have the key.
    $signInLogo = $brand['sign_in_logo'] ?? null;
    $logo = $signInLogo ?: $brand['logo'];
    // Without a version for the dark theme, the same logo shows in both.
    $logoDark = $signInLogo ? ($brand['sign_in_logo_dark'] ?? null) : ($brand['logo_dark'] ?? null);
    $status = session('status');
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">

    <title>{{ $title }} · {{ $brand['name'] }}</title>

    <x-admin-panel::app-icons />
    <x-admin-panel::theme-script />

    @vite(config('admin-panel.vite.entries'), config('admin-panel.vite.build_directory'))
    @livewireStyles
</head>
<body class="ap-body ap-auth">
    <main class="ap-auth__main">
        <div class="ap-auth__brand">
            @if ($logo)
                <img
                    src="{{ \Illuminate\Support\Str::isUrl($logo) ? $logo : asset($logo) }}"
                    alt="{{ $brand['name'] }}"
                    @class(['ap-auth__logo', 'ap-auth__logo--sign-in' => (bool) $signInLogo, 'ap-logo--light' => (bool) $logoDark])
                >
                @if ($logoDark)
                    <img
                        src="{{ \Illuminate\Support\Str::isUrl($logoDark) ? $logoDark : asset($logoDark) }}"
                        alt="{{ $brand['name'] }}"
                        @class(['ap-auth__logo', 'ap-auth__logo--sign-in' => (bool) $signInLogo, 'ap-logo--dark'])
                    >
                @endif
            @else
                <span class="ap-auth__brand-name">{{ $brand['name'] }}</span>
            @endif
        </div>

        @if (config('admin-panel.sign_in_notice'))
            <p class="ap-notice ap-auth__notice" role="note">{{ __(config('admin-panel.sign_in_notice')) }}</p>
        @endif

        <section class="ap-auth__card" aria-labelledby="ap-auth-title">
            <header class="ap-auth__header">
                <h1 id="ap-auth-title" class="ap-auth__title">{{ $title }}</h1>
                @if ($description)
                    <p class="ap-auth__description">{{ $description }}</p>
                @endif
            </header>

            @if ($status)
                <div class="ap-alert ap-alert--success" role="status">
                    <x-admin-panel::icon name="circle-check" size="sm" />
                    <span>{{ $status }}</span>
                </div>
            @endif

            {{ $slot }}
        </section>

        @isset($footer)
            <div class="ap-auth__footer">{{ $footer }}</div>
        @endisset
    </main>

    @livewireScripts
</body>
</html>
