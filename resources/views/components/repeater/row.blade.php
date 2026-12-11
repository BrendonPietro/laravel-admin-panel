@aware([
    'model' => null,
    'sortable' => true,
    'labels' => [],
    'itemLabel' => null,
])

@props([
    // The row's key in the property (the key of the loop).
    'key',
    // Values worked out on the server for this row (e.g. its cost), shown read-only.
    'summary' => null,
])

{{--
    A row of <x-admin-panel::repeater model="…"> (Livewire mode):

        @foreach ($items as $key => $item)
            <x-admin-panel::repeater.row :key="$key">
                <x-admin-panel::input name="items.{{ $key }}.quantity" wire:model.live.debounce.400ms="items.{{ $key }}.quantity" … />
                <x-slot:summary>{{ $item['cost'] }}</x-slot:summary>
            </x-admin-panel::repeater.row>
        @endforeach
--}}

@php
    use BrendonPietro\AdminPanel\Forms\RepeaterTexts;

    $component = \Livewire\Livewire::current();
    $keys = array_map('strval', array_keys((array) data_get($component, $model, [])));
    $definition = $component->repeaterDefinition($model);
    $key = (string) $key;
    $index = (int) array_search($key, $keys, true);
    $count = count($keys);
    $texts = RepeaterTexts::make((array) $labels, $itemLabel);

    // Built here rather than with Blade conditionals inside the tag, which break Livewire's morph markers.
    $rowAttributes = $attributes->class('ap-repeater__row')->merge(array_filter([
        'wire:key' => 'ap-repeater-'.$model.'-'.$key,
        // Alpine's x-sort (not wire:sort, whose item keys must be numbers): the key is a JS string.
        'x-sort:item' => $sortable ? \Illuminate\Support\Js::from($key)->toHtml() : null,
        'data-key' => $key,
    ]));
@endphp

<li {{ $rowAttributes }}>
    <div class="ap-repeater__header">
        @if ($sortable)
            <span class="ap-repeater__handle" x-sort:handle title="{{ __('admin-panel::messages.repeater_drag') }}" aria-hidden="true">
                <x-admin-panel::icon name="grip-vertical" size="sm" />
            </span>
        @endif
        <span class="ap-repeater__title">{{ RepeaterTexts::fill($texts['item'], $index) }}</span>
        <div class="ap-repeater__actions">
            @if ($sortable)
                <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm ap-btn--icon" data-action="up" @disabled($index === 0) aria-label="{{ RepeaterTexts::fill($texts['up'], $index) }}" x-on:click="move(@js($key), -1, 'up')">
                    <x-admin-panel::icon name="chevron-up" size="sm" />
                </button>
                <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm ap-btn--icon" data-action="down" @disabled($index === $count - 1) aria-label="{{ RepeaterTexts::fill($texts['down'], $index) }}" x-on:click="move(@js($key), 1, 'down')">
                    <x-admin-panel::icon name="chevron-down" size="sm" />
                </button>
            @endif
            <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm ap-btn--icon ap-repeater__remove" @disabled($count <= $definition->min) aria-label="{{ RepeaterTexts::fill($texts['remove'], $index) }}" x-on:click="remove(@js($key))">
                <x-admin-panel::icon name="trash" size="sm" />
            </button>
        </div>
    </div>
    <div class="ap-repeater__body">
        {{ $slot }}
    </div>
    @if ($summary !== null && trim((string) $summary) !== '')
        <div {{ $summary instanceof \Illuminate\View\ComponentSlot ? $summary->attributes->class('ap-repeater__summary') : 'class="ap-repeater__summary"' }}>{{ $summary }}</div>
    @endif
</li>
