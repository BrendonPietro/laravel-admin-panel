@props([
    'name' => null,
    'id' => null,
    'row' => null,
    'label' => null,
    'hint' => null,
    // ['value' => 'Label'], [['value' => …, 'label' => …, 'disabled' => bool]] or a collection of either.
    'options' => [],
    'value' => null,
    // Text of the empty option; false to leave it out (single select only).
    'placeholder' => null,
    'multiple' => false,
    // Typeahead list instead of the native select (always on for multiple).
    'searchable' => false,
    // In a Livewire component, a searchable select that asks the server for its
    // options: [method, ...arguments]; the method gets what was typed as its last
    // argument. `options` then holds only the ones already chosen.
    'remoteSearch' => null,
    'required' => false,
    'inputClass' => null,
    // Name of an icon at the start of the native select.
    'icon' => null,
])

@php
    use BrendonPietro\AdminPanel\Forms\Field;

    $field = Field::make($name, $id, $row, $errors ?? null, includeNested: (bool) $multiple);
    $options = Field::options($options);
    $selected = Field::selectedValues($field->value($value));
    $placeholderText = $placeholder === false ? null : ($placeholder ?? __('admin-panel::messages.select_placeholder'));
    $custom = $multiple || $searchable || $remoteSearch !== null;
@endphp

<x-admin-panel::field :field="$field" :label="$label" :hint="$hint" :required="$required" :class="$attributes->get('class')">
    @if (! $custom)
        <div @class(['ap-control', 'ap-control--select', 'ap-control--icon' => (bool) $icon])>
            @if ($icon)
                <x-admin-panel::icon :name="$icon" class="ap-control__icon" />
            @endif
            <select
                {{ $attributes->except('class')->merge($field->controlAttributes($hint !== null))->merge(array_filter(['required' => $required ?: null]))->class(['ap-input', 'ap-select', $inputClass]) }}
            >
                @if ($placeholderText !== null)
                    <option value="">{{ $placeholderText }}</option>
                @endif
                @foreach ($options as $option)
                    <option value="{{ $option['value'] }}" @selected(! $field->inRow() && in_array($option['value'], $selected, true)) @disabled($option['disabled'])>{{ $option['label'] }}</option>
                @endforeach
            </select>
        </div>
    @else
        @php
            [$model, $rest] = Field::splitModel($attributes->except('class'));
            $search = collect($field->controlAttributes($hint !== null, model: false))->except(['name', 'x-bind:name'])->all();
            $rowKey = $field->inRow() ? \Illuminate\Support\Js::from($field->row) : null;
        @endphp

        <div
            class="ap-combobox"
            x-id="['ap-listbox']"
            x-data="apSelect({
                options: @js($options),
                multiple: @js((bool) $multiple),
                placeholder: @js($placeholderText ?? ''),
                removeLabel: @js(__('admin-panel::messages.remove_option', ['label' => ':label'])),
                remote: @js($remoteSearch),
            })"
            x-on:click.outside="close()"
            x-on:focusout="onFocusOut($event)"
        >
            {{-- The native select holds the value: it is what the form submits and what wire:model / x-model bind to. --}}
            <select
                x-ref="select"
                hidden
                tabindex="-1"
                aria-hidden="true"
                @if ($multiple) multiple @endif
                @if ($field->inRow())
                    x-bind:name="fieldName(index, {{ $rowKey }}){{ $multiple ? " + '[]'" : '' }}"
                    x-model="row[{{ $rowKey }}]"
                @elseif ($name !== null)
                    name="{{ $name }}{{ $multiple ? '[]' : '' }}"
                @endif
                {{ $model }}
            >
                @unless ($multiple)
                    <option value=""></option>
                @endunless
                @foreach ($options as $option)
                    <option value="{{ $option['value'] }}" @selected(! $field->inRow() && in_array($option['value'], $selected, true))>{{ $option['label'] }}</option>
                @endforeach
            </select>

            <div
                @class(['ap-input', 'ap-combobox__control', $inputClass])
                x-bind:class="{ 'is-open': open }"
                x-on:click="focusSearch()"
            >
                @if ($multiple)
                    <template x-for="value in selected" :key="value">
                        <span class="ap-chip">
                            <span x-text="labelOf(value)"></span>
                            <button
                                type="button"
                                class="ap-chip__remove"
                                x-bind:aria-label="removeLabelFor(value)"
                                x-on:click.stop="remove(value)"
                            ><x-admin-panel::icon name="x" size="xs" /></button>
                        </span>
                    </template>
                @endif

                <input
                    type="text"
                    x-ref="search"
                    class="ap-combobox__search"
                    role="combobox"
                    autocomplete="off"
                    aria-autocomplete="list"
                    x-bind:aria-expanded="open ? 'true' : 'false'"
                    x-bind:aria-controls="$id('ap-listbox')"
                    x-bind:aria-activedescendant="activeId()"
                    x-bind:value="inputText()"
                    x-bind:placeholder="placeholderText()"
                    x-on:input="search($event.target.value)"
                    x-on:keydown="onKeydown($event)"
                    @if ($required) aria-required="true" @endif
                    {{ $rest->merge($search) }}
                >

                @unless ($multiple || $required)
                    <button
                        type="button"
                        class="ap-combobox__clear"
                        x-show="selected.length"
                        x-cloak
                        aria-label="{{ __('admin-panel::messages.clear_selection') }}"
                        x-on:click.stop="clear()"
                    ><x-admin-panel::icon name="x" size="sm" /></button>
                @endunless

                <x-admin-panel::icon name="chevron-down" size="sm" class="ap-combobox__chevron" />
            </div>

            <ul
                class="ap-combobox__list"
                role="listbox"
                x-bind:id="$id('ap-listbox')"
                @if ($label !== null) aria-label="{{ $label }}" @endif
                @if ($multiple) aria-multiselectable="true" @endif
                x-show="open"
                x-cloak
                x-ref="list"
            >
                <template x-for="(option, i) in filtered" :key="option.value">
                    <li
                        class="ap-combobox__option"
                        role="option"
                        x-bind:id="$id('ap-listbox') + '-' + i"
                        x-bind:aria-selected="isSelected(option.value) ? 'true' : 'false'"
                        x-bind:aria-disabled="option.disabled ? 'true' : null"
                        x-bind:class="{ 'is-active': i === active }"
                        x-on:mousedown.prevent
                        x-on:click="choose(option)"
                        x-on:mousemove="active = i"
                    >
                        <x-admin-panel::icon name="check" size="sm" class="ap-combobox__check" />
                        <span x-text="option.label"></span>
                    </li>
                </template>
                <li class="ap-combobox__empty" role="presentation" x-show="filtered.length === 0 && ! searching">{{ __('admin-panel::messages.no_results') }}</li>
                @if ($remoteSearch !== null)
                    <li class="ap-combobox__empty" role="status" x-show="searching">{{ __('admin-panel::messages.searching') }}</li>
                @endif
            </ul>
        </div>
    @endif
</x-admin-panel::field>
