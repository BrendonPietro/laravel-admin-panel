@props([
    // Any theme color (primary, danger…), outline or ghost.
    'variant' => 'primary',
    // sm | lg
    'size' => null,
    'icon' => null,
    'href' => null,
    'type' => 'button',
    // Show a spinner and disable the button while its Livewire request runs.
    'loading' => true,
])

@php
    $wireClick = $attributes->whereStartsWith('wire:click')->first();
    $target = $attributes->get('wire:target') ?? ($wireClick ? trim(\Illuminate\Support\Str::before($wireClick, '(')) : null);
    $showsLoading = $loading && $href === null && ($wireClick !== null || $type === 'submit' || $attributes->has('wire:target'));
    // Whitespace and comments (e.g. from @if blocks) do not count as a label.
    $iconOnly = $icon && ! $slot->hasActualContent();

    $classes = [
        'ap-btn',
        'ap-btn--'.$variant,
        $size ? 'ap-btn--'.$size : null,
        $iconOnly ? 'ap-btn--icon' : null,
    ];
@endphp

@if ($href !== null)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>
        @if ($icon)
            <x-admin-panel::icon :name="$icon" size="sm" />
        @endif
        {{ $slot }}
    </a>
@else
    <button
        type="{{ $type }}"
        {{ $attributes->class($classes) }}
        @if ($showsLoading)
            wire:loading.attr="disabled"
            @if ($target && ! $attributes->has('wire:target')) wire:target="{{ $target }}" @endif
        @endif
    >
        @if ($showsLoading)
            <span class="ap-btn__spinner" wire:loading.inline-flex @if ($target) wire:target="{{ $target }}" @endif aria-hidden="true">
                <span class="ap-spinner ap-spinner--sm"></span>
            </span>
        @endif

        @if ($icon)
            <span class="ap-btn__icon" @if ($showsLoading) wire:loading.remove @if ($target) wire:target="{{ $target }}" @endif @endif>
                <x-admin-panel::icon :name="$icon" size="sm" />
            </span>
        @endif

        {{ $slot }}
    </button>
@endif
