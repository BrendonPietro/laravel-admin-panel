{{-- Money field: shows "1.234,56" and submits the amount in cents (integer). --}}
@props([
    'value' => null,
    'symbol' => null,
    'decimals' => null,
    'negative' => false,
])

<x-admin-panel::scaled-number
    :value="$value"
    :decimals="$decimals ?? config('admin-panel.forms.currency.decimals', 2)"
    :prefix="$symbol ?? config('admin-panel.forms.currency.symbol')"
    :negative="$negative"
    :attributes="$attributes"
/>
