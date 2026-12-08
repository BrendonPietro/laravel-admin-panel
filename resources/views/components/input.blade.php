@props([
    'name' => null,
    'id' => null,
    // Column of the enclosing repeater row (instead of name).
    'row' => null,
    'label' => null,
    'hint' => null,
    // text, email, password, number, tel, url, search, date, time, datetime-local…
    'type' => 'text',
    'value' => null,
    'prefix' => null,
    'suffix' => null,
    // A preset (phone, cpf, cnpj, cpf-cnpj, cep, or one registered in AdminPanel.masks) or a pattern: 9 digit, a letter, * any.
    'mask' => null,
    'required' => false,
    'inputClass' => null,
])

@php
    use BrendonPietro\AdminPanel\Forms\Field;

    $field = Field::make($name, $id, $row, $errors ?? null);
    $value = $type === 'password' ? null : $field->value($value);

    if ($value instanceof \DateTimeInterface) {
        $value = $value->format(match ($type) {
            'time' => 'H:i',
            'datetime-local' => 'Y-m-d\TH:i',
            'month' => 'Y-m',
            default => 'Y-m-d',
        });
    }

    $inputMode = match (true) {
        $mask === null => null,
        $mask === 'phone' => 'tel',
        in_array($mask, ['cpf', 'cnpj', 'cpf-cnpj', 'cep'], true) => 'numeric',
        (bool) preg_match('/^[9\W]+$/', $mask) => 'numeric',
        default => null,
    };

    $control = $attributes
        ->except('class')
        ->merge($field->controlAttributes($hint !== null))
        ->merge(array_filter([
            'type' => $type,
            'required' => $required ?: null,
            'inputmode' => $inputMode,
            'x-mask:dynamic' => $mask !== null ? 'AdminPanel.mask('.\Illuminate\Support\Js::from($mask).', $input)' : null,
        ]))
        ->class(['ap-input', $inputClass]);
@endphp

<x-admin-panel::field :field="$field" :label="$label" :hint="$hint" :required="$required" :class="$attributes->get('class')">
    @if ($prefix !== null || $suffix !== null)
        <div class="ap-input-group">
            @if ($prefix !== null)
                <span class="ap-input-group__addon">{{ $prefix }}</span>
            @endif
            <input {{ $control }} @if (! $field->inRow() && $value !== null && ! is_array($value)) value="{{ $value }}" @endif>
            @if ($suffix !== null)
                <span class="ap-input-group__addon">{{ $suffix }}</span>
            @endif
        </div>
    @else
        <input {{ $control }} @if (! $field->inRow() && $value !== null && ! is_array($value)) value="{{ $value }}" @endif>
    @endif
</x-admin-panel::field>
