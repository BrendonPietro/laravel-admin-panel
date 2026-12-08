@props([
    // text | circle | rect
    'shape' => 'text',
    // Number of text lines (shape "text").
    'lines' => 1,
    'width' => null,
    'height' => null,
])

@php
    $style = collect(['width' => $width, 'height' => $height])->filter()->map(fn ($value, $key) => "{$key}: {$value}")->implode('; ');
@endphp

{{-- Placeholder while content loads. Mark the region being loaded with aria-busy="true". --}}
@if ($shape === 'text' && (int) $lines > 1)
    <div {{ $attributes->class('ap-skeleton-group') }} aria-hidden="true">
        @for ($i = 1; $i <= (int) $lines; $i++)
            <span class="ap-skeleton ap-skeleton--text" @if ($i === (int) $lines) style="width: 60%" @endif></span>
        @endfor
    </div>
@else
    <span {{ $attributes->class(['ap-skeleton', 'ap-skeleton--'.$shape]) }} @if ($style) style="{{ $style }}" @endif aria-hidden="true"></span>
@endif
