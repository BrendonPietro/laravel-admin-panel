@props([
    'name' => null,
    'id' => null,
    'row' => null,
    'label' => null,
    'hint' => null,
    'value' => null,
    'rows' => 3,
    // Grow with the content instead of scrolling.
    'autosize' => false,
    // Shows a character counter (the limit itself comes from maxlength).
    'counter' => false,
    'required' => false,
    'inputClass' => null,
])

@php
    use BrendonPietro\AdminPanel\Forms\Field;

    $field = Field::make($name, $id, $row, $errors ?? null);
    $value = $field->value($value);
    $maxlength = $attributes->get('maxlength');
    $enhanced = $autosize || ($counter && $maxlength);

    $control = $attributes
        ->except('class')
        ->merge($field->controlAttributes($hint !== null))
        ->merge(array_filter([
            'rows' => $rows,
            'required' => $required ?: null,
            'x-ref' => $enhanced ? 'textarea' : null,
            'x-on:input' => $enhanced ? 'update()' : null,
        ]))
        ->class(['ap-input', 'ap-textarea', 'ap-textarea--autosize' => $autosize, $inputClass]);
@endphp

<x-admin-panel::field :field="$field" :label="$label" :hint="$hint" :required="$required" :class="$attributes->get('class')">
    @if ($enhanced)
        <div class="ap-textarea-wrap" x-data="apTextarea(@js((bool) $autosize))">
            <textarea {{ $control }}>{{ $field->inRow() ? '' : $value }}</textarea>
            @if ($counter && $maxlength)
                <span
                    class="ap-field__counter"
                    x-text="@js(__('admin-panel::messages.characters', ['count' => '__COUNT__', 'max' => $maxlength])).replace('__COUNT__', count)"
                >{{ __('admin-panel::messages.characters', ['count' => mb_strlen((string) $value), 'max' => $maxlength]) }}</span>
            @endif
        </div>
    @else
        <textarea {{ $control }}>{{ $field->inRow() ? '' : $value }}</textarea>
    @endif
</x-admin-panel::field>
