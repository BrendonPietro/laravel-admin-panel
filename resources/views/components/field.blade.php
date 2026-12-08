{{--
    Label, hint and validation error around a form control.
    Used by the form components; $field is a BrendonPietro\AdminPanel\Forms\Field.
--}}
@props([
    'field',
    'label' => null,
    'hint' => null,
    'required' => false,
    // The control renders its own label (toggle) or the label names a group (repeater).
    'labelFor' => true,
])

@php
    $key = $field->inRow() ? \Illuminate\Support\Js::from($field->row) : null;
@endphp

<div
    {{ $attributes->class(['ap-field', 'ap-field--invalid' => $field->hasError()]) }}
    @if ($field->inRow()) x-bind:class="{ 'ap-field--invalid': rowError(index, {{ $key }}) }" @endif
>
    @if ($label !== null && $labelFor !== false)
        <label
            class="ap-label"
            @if ($field->inRow()) x-bind:for="fieldId(index, {{ $key }})" @else for="{{ $field->id }}" @endif
        >
            {{ $label }}
            @if ($required)
                <span class="ap-label__required" title="{{ __('admin-panel::messages.required') }}" aria-hidden="true">*</span>
            @endif
        </label>
    @elseif ($label !== null)
        <span class="ap-label" id="{{ $field->id }}-label">
            {{ $label }}
            @if ($required)
                <span class="ap-label__required" title="{{ __('admin-panel::messages.required') }}" aria-hidden="true">*</span>
            @endif
        </span>
    @endif

    {{ $slot }}

    @if ($hint !== null)
        <p
            class="ap-field__hint"
            @if ($field->inRow()) x-bind:id="fieldId(index, {{ $key }}) + '-hint'" @else id="{{ $field->hintId() }}" @endif
        >{{ $hint }}</p>
    @endif

    @if ($field->inRow())
        <p
            class="ap-field__error"
            x-bind:id="fieldId(index, {{ $key }}) + '-error'"
            x-show="rowError(index, {{ $key }})"
            x-text="rowError(index, {{ $key }})"
        ></p>
    @elseif ($field->hasError())
        <p class="ap-field__error" id="{{ $field->errorId() }}">{{ $field->error }}</p>
    @endif
</div>
