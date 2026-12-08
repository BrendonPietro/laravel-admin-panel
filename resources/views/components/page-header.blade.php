@props([
    'title' => null,
    'description' => null,
    'breadcrumbs' => [],
])

<div {{ $attributes->class('ap-page-header') }}>
    <div class="ap-page-header__heading">
        @if ($breadcrumbs)
            <x-admin-panel::breadcrumbs :items="$breadcrumbs" />
        @endif

        @if ($title)
            <h1 class="ap-page-header__title">{{ $title }}</h1>
        @endif

        @if ($description)
            <p class="ap-page-header__description">{{ $description }}</p>
        @endif
    </div>

    @isset($actions)
        <div class="ap-page-header__actions">{{ $actions }}</div>
    @endisset
</div>
