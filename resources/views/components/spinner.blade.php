@props([
    // sm | md | lg
    'size' => 'md',
    'label' => null,
    // Inside a control that already says what is happening (e.g. a button): hidden from screen readers.
    'decorative' => false,
])

@if ($decorative)
    <span {{ $attributes->class(['ap-spinner', 'ap-spinner--'.$size]) }} aria-hidden="true"></span>
@else
    <span {{ $attributes->class(['ap-spinner', 'ap-spinner--'.$size]) }} role="status">
        <span class="ap-sr-only">{{ $label ?? __('admin-panel::messages.loading') }}</span>
    </span>
@endif
