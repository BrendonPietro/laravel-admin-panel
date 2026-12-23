{{-- Browser tab and home screen icons (admin-panel.brand.app_icons). Also usable in the app's own pages. --}}
@php
    $icons = config('admin-panel.brand.app_icons') ?? [];
    $url = fn (?string $path) => blank($path) ? null : (\Illuminate\Support\Str::isUrl($path) ? $path : asset($path));
@endphp

@if ($favicon = $url($icons['favicon'] ?? null))
    <link rel="icon" href="{{ $favicon }}">
@endif
@foreach ($icons['png'] ?? [] as $size => $path)
    <link rel="icon" type="image/png" sizes="{{ $size }}x{{ $size }}" href="{{ $url($path) }}">
@endforeach
@if ($appleTouch = $url($icons['apple_touch'] ?? null))
    <link rel="apple-touch-icon" href="{{ $appleTouch }}">
@endif
@if ($manifest = $url($icons['manifest'] ?? null))
    <link rel="manifest" href="{{ $manifest }}">
@endif
@if ($themeColor = $icons['theme_color'] ?? null)
    <meta name="theme-color" content="{{ $themeColor }}">
@endif
