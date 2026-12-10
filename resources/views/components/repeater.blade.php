@props([
    'name',
    'label' => null,
    'hint' => null,
    // Initial rows: list of arrays (old input wins after a failed validation).
    'items' => [],
    // Values of a new row.
    'blank' => [],
    'min' => 0,
    'max' => null,
    'sortable' => true,
    // Row title, ":number" is replaced by the position.
    'itemLabel' => null,
    'addLabel' => null,
    // Texts naming what the rows are, by key: item, add, remove, up, down, empty,
    // added, removed (":number" is the row position), e.g. ['add' => 'Add address'].
    'labels' => [],
])

@php
    use BrendonPietro\AdminPanel\Forms\Field;

    $field = Field::make($name, null, null, $errors ?? null);
    $rows = $field->value($items);
    $rows = collect($rows instanceof \Illuminate\Contracts\Support\Arrayable ? $rows->toArray() : (array) $rows)
        ->map(fn ($row) => $row instanceof \Illuminate\Contracts\Support\Arrayable ? $row->toArray() : (array) $row)
        ->values()
        ->all();

    $texts = array_merge([
        'item' => $itemLabel ?? __('admin-panel::messages.repeater_item', ['number' => ':number']),
        'add' => $addLabel ?? __('admin-panel::messages.repeater_add'),
        'remove' => __('admin-panel::messages.repeater_remove', ['number' => ':number']),
        'up' => __('admin-panel::messages.repeater_move_up', ['number' => ':number']),
        'down' => __('admin-panel::messages.repeater_move_down', ['number' => ':number']),
        'empty' => __('admin-panel::messages.repeater_empty'),
        'added' => __('admin-panel::messages.repeater_added'),
        'removed' => __('admin-panel::messages.repeater_removed'),
        'moved' => __('admin-panel::messages.moved_to', ['position' => ':position']),
    ], array_filter((array) $labels, fn ($text) => $text !== null && $text !== ''));

    $labels = collect($texts)->except(['add', 'empty'])->all();
@endphp

<x-admin-panel::field :field="$field" :label="$label" :hint="$hint" :label-for="false" :class="$attributes->get('class')">
    <div
        class="ap-repeater"
        role="group"
        @if ($label !== null) aria-labelledby="{{ $field->id }}-label" @endif
        x-data="apRepeater({
            name: @js($name),
            rows: @js($rows),
            blank: @js((object) $blank),
            min: @js((int) $min),
            max: @js($max !== null ? (int) $max : null),
            errors: @js((object) Field::rowErrors($errors ?? null, $name)),
            labels: @js($labels),
        })"
        {{ $attributes->except('class') }}
    >
        <ol class="ap-repeater__list" @if ($sortable) x-sort="sort($key, $position)" @endif>
            <template x-for="(row, index) in rows" :key="row._key">
                <li class="ap-repeater__row" x-sort:item="row._key" x-bind:data-key="row._key">
                    <div class="ap-repeater__header">
                        @if ($sortable)
                            <span class="ap-repeater__handle" x-sort:handle title="{{ __('admin-panel::messages.repeater_drag') }}" aria-hidden="true">
                                <x-admin-panel::icon name="grip-vertical" size="sm" />
                            </span>
                        @endif
                        <span class="ap-repeater__title" x-text="label('item', index)"></span>
                        <div class="ap-repeater__actions">
                            @if ($sortable)
                                <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm ap-btn--icon" data-action="up" x-bind:disabled="index === 0" x-bind:aria-label="label('up', index)" x-on:click="move(index, -1, 'up')">
                                    <x-admin-panel::icon name="chevron-up" size="sm" />
                                </button>
                                <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm ap-btn--icon" data-action="down" x-bind:disabled="index === rows.length - 1" x-bind:aria-label="label('down', index)" x-on:click="move(index, 1, 'down')">
                                    <x-admin-panel::icon name="chevron-down" size="sm" />
                                </button>
                            @endif
                            <button type="button" class="ap-btn ap-btn--ghost ap-btn--sm ap-btn--icon ap-repeater__remove" x-bind:disabled="rows.length <= min" x-bind:aria-label="label('remove', index)" x-on:click="remove(index)">
                                <x-admin-panel::icon name="trash" size="sm" />
                            </button>
                        </div>
                    </div>
                    <div class="ap-repeater__body">
                        {{ $slot }}
                    </div>
                </li>
            </template>
        </ol>

        <p class="ap-repeater__empty" x-show="rows.length === 0" @if (count($rows)) x-cloak @endif>{{ $texts['empty'] }}</p>

        <div class="ap-repeater__footer">
            <button type="button" class="ap-btn ap-btn--outline ap-btn--sm" x-ref="add" x-bind:disabled="max !== null && rows.length >= max" x-on:click="add()">
                <x-admin-panel::icon name="plus" size="sm" />
                {{ $texts['add'] }}
            </button>
        </div>

        <div class="ap-sr-only" aria-live="polite" x-text="announcement"></div>
    </div>
</x-admin-panel::field>
