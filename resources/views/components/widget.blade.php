@props([
    'widgetKey',
    // stat | list | chart
    'type',
    'title' => '',
    // Seconds between refreshes (Livewire polling); null: none.
    'pollEvery' => null,
    // Still loading (the skeleton).
    'busy' => false,
])

{{-- Frame of a dashboard widget: a card with the title, optional header actions and footer. --}}
<section
    {{ $attributes->class(['ap-card', 'ap-widget', 'ap-widget--'.$type, 'is-loading' => $busy]) }}
    id="ap-widget-{{ $widgetKey }}"
    @if ($title !== '') aria-labelledby="ap-widget-{{ $widgetKey }}-title" @endif
    @if ($busy) aria-busy="true" @endif
    @if ($pollEvery) wire:poll.{{ (int) $pollEvery }}s @endif
>
    @if ($title !== '' || isset($actions))
        <header class="ap-widget__header">
            @if ($title !== '')
                <h2 class="ap-widget__title" id="ap-widget-{{ $widgetKey }}-title">{{ $title }}</h2>
            @endif

            {{ $actions ?? '' }}
        </header>
    @endif

    <div class="ap-widget__body">
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="ap-widget__footer">{{ $footer }}</footer>
    @endisset
</section>
