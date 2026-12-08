{{--
    Decimal input backed by an integer in a minor unit (cents, grams).
    Used by <x-admin-panel::currency> and <x-admin-panel::weight>.
--}}
@props([
    'name' => null,
    'id' => null,
    'row' => null,
    'label' => null,
    'hint' => null,
    // Integer in the minor unit.
    'value' => null,
    'decimals' => 2,
    'minDecimals' => null,
    'prefix' => null,
    'suffix' => null,
    'negative' => false,
    'required' => false,
    'inputClass' => null,
])

@php
    use BrendonPietro\AdminPanel\Forms\Field;
    use BrendonPietro\AdminPanel\Forms\ScaledNumber;

    $field = Field::make($name, $id, $row, $errors ?? null);
    $format = ScaledNumber::fromLang((int) $decimals, $minDecimals !== null ? (int) $minDecimals : null);
    $units = $field->value($value);
    $units = is_numeric($units) ? (int) round((float) $units) : null;

    [$model, $rest] = Field::splitModel($attributes->except('class'));
    $visible = collect($field->controlAttributes($hint !== null, model: false))->except(['name', 'x-bind:name'])->all();
    $rowKey = $field->inRow() ? \Illuminate\Support\Js::from($field->row) : null;
@endphp

<x-admin-panel::field :field="$field" :label="$label" :hint="$hint" :required="$required" :class="$attributes->get('class')">
    <div
        class="ap-input-group"
        x-data="apScaledNumber(@js($format->toArray() + ['negative' => (bool) $negative]), @js($field->inRow() ? '' : $format->format($units)))"
    >
        @if ($prefix !== null)
            <span class="ap-input-group__addon">{{ $prefix }}</span>
        @endif
        <input
            type="text"
            inputmode="decimal"
            autocomplete="off"
            x-model="display"
            x-on:input="sync()"
            x-on:blur="normalize()"
            @if ($required) required @endif
            {{ $rest->merge($visible)->class(['ap-input', $inputClass]) }}
        >
        <input
            type="hidden"
            x-ref="value"
            @if ($field->inRow())
                x-bind:name="fieldName(index, {{ $rowKey }})"
                x-model="row[{{ $rowKey }}]"
            @else
                @if ($name !== null) name="{{ $name }}" @endif
                value="{{ $units }}"
            @endif
            {{ $model }}
        >
        @if ($suffix !== null)
            <span class="ap-input-group__addon">{{ $suffix }}</span>
        @endif
    </div>
</x-admin-panel::field>
