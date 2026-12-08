{{-- Weight field: submits grams (integer); shown in kg ("1,5") or g ("1500"). --}}
@props([
    'value' => null,
    // kg | g
    'unit' => 'kg',
])

<x-admin-panel::scaled-number
    :value="$value"
    :decimals="$unit === 'g' ? 0 : 3"
    :min-decimals="0"
    :suffix="$unit === 'g' ? 'g' : 'kg'"
    :attributes="$attributes"
/>
