@props([
    // Opened/closed with the open-modal / close-modal events carrying this name.
    'name',
    'title' => null,
    'description' => null,
    // sm | md | lg
    'size' => 'md',
    'open' => false,
    // When false, only the footer buttons (or a close-modal event) close it.
    'closeable' => true,
])

@php
    $id = 'ap-modal-'.\Illuminate\Support\Str::slug($name);
    $hasTitle = $title !== null || isset($heading);
@endphp

<div
    x-data="apModal(@js($name), @js((bool) $open), @js((bool) $closeable))"
    x-on:open-modal.window="handleOpen($event)"
    x-on:close-modal.window="handleClose($event)"
    {{ $attributes->class('ap-modal-root') }}
>
    <div class="ap-modal" x-show="isOpen" @unless ($open) x-cloak @endunless x-transition.opacity.duration.150ms>
        <div class="ap-modal__backdrop" aria-hidden="true" x-on:click="close()"></div>

        <div
            id="{{ $id }}"
            @class(['ap-modal__panel', 'ap-modal__panel--'.$size])
            role="dialog"
            aria-modal="true"
            @if ($hasTitle) aria-labelledby="{{ $id }}-title" @endif
            @if ($description) aria-describedby="{{ $id }}-description" @endif
            tabindex="-1"
            x-show="isOpen"
            x-trap.inert="isOpen"
            x-ap-scroll-lock="isOpen"
            x-on:keydown.escape.stop="close()"
            x-transition:enter="ap-modal__panel--enter"
            x-transition:enter-start="ap-modal__panel--entering"
            x-transition:leave-end="ap-modal__panel--entering"
        >
            @if ($hasTitle || $closeable)
                <header class="ap-modal__header">
                    <div class="ap-modal__heading">
                        @if ($hasTitle)
                            <h2 id="{{ $id }}-title" class="ap-modal__title">{{ $heading ?? $title }}</h2>
                        @endif
                        @if ($description)
                            <p id="{{ $id }}-description" class="ap-modal__description">{{ $description }}</p>
                        @endif
                    </div>

                    @if ($closeable)
                        <button type="button" class="ap-btn ap-btn--ghost ap-btn--icon ap-btn--sm ap-modal__close" x-on:click="close()">
                            <x-admin-panel::icon name="x" :label="__('admin-panel::messages.close')" />
                        </button>
                    @endif
                </header>
            @endif

            <div class="ap-modal__body">
                {{ $slot }}
            </div>

            @isset($footer)
                <footer class="ap-modal__footer">{{ $footer }}</footer>
            @endisset
        </div>
    </div>
</div>
