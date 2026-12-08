@props([
    'icon' => 'inbox',
    'title' => null,
    'description' => null,
])

<div {{ $attributes->class('ap-empty-state') }}>
    @if ($icon)
        <span class="ap-empty-state__icon" aria-hidden="true">
            <x-admin-panel::icon :name="$icon" size="lg" />
        </span>
    @endif

    <h3 class="ap-empty-state__title">{{ $title ?? __('admin-panel::messages.empty_title') }}</h3>

    @if ($description || $slot->isNotEmpty())
        <div class="ap-empty-state__description">
            {{ $description ?? $slot }}
        </div>
    @endif

    @isset($actions)
        <div class="ap-empty-state__actions">{{ $actions }}</div>
    @endisset
</div>
