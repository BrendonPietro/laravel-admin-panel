@props([
    'name' => null,
    'id' => null,
    'row' => null,
    'label' => null,
    'hint' => null,
    'checked' => false,
    'value' => '1',
    // Sent when the switch is off, so the field is always present in the request.
    'uncheckedValue' => '0',
])

@php
    use BrendonPietro\AdminPanel\Forms\Field;

    $field = Field::make($name, $id, $row, $errors ?? null);
    $current = $field->value(null);
    $isChecked = $current === null ? (bool) $checked : (string) $current === (string) $value;
    // In a repeater row the value may be a boolean or the submitted string ('1'/'0'), which x-model on a checkbox does not handle.
    $attrs = $field->controlAttributes($hint !== null, model: false);

    if ($field->inRow()) {
        $key = \Illuminate\Support\Js::from($field->row);
        $on = \Illuminate\Support\Js::from((string) $value);
        $off = \Illuminate\Support\Js::from($uncheckedValue);
        $attrs['x-bind:checked'] = "row[{$key}] === true || String(row[{$key}]) === {$on}";
        $attrs['x-on:change'] = "row[{$key}] = \$event.target.checked ? {$on} : {$off}";
    }

    $control = $attributes
        ->except('class')
        ->merge($attrs)
        ->merge(['type' => 'checkbox', 'role' => 'switch', 'value' => $value])
        ->class(['ap-switch__input']);
@endphp

<x-admin-panel::field :field="$field" :hint="$hint" :class="$attributes->get('class')">
    <div class="ap-switch">
        @if ($uncheckedValue !== null && ($name !== null || $field->inRow()))
            <input
                type="hidden"
                value="{{ $uncheckedValue }}"
                @if ($field->inRow()) x-bind:name="{{ $attrs['x-bind:name'] }}" @else name="{{ $name }}" @endif
            >
        @endif
        <input {{ $control }} @checked(! $field->inRow() && $isChecked)>
        @if ($label !== null)
            <label
                class="ap-switch__label"
                @if ($field->inRow()) x-bind:for="{{ $attrs['x-bind:id'] }}" @else for="{{ $field->id }}" @endif
            >{{ $label }}</label>
        @endif
    </div>
</x-admin-panel::field>
