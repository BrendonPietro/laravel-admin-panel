{{-- A save refused because the record changed meanwhile (GuardsStaleRecords). --}}
@props([
    // The component's $staleNotice.
    'notice' => null,
    // Livewire action that fills the screen with what is saved now.
    'reload' => 'reloadRecord',
    // Where the current version can be seen without leaving the screen.
    'viewUrl' => null,
])

@if ($notice !== null)
    <div
        {{ $attributes->class('ap-alert ap-alert--warning ap-stale') }}
        role="alert"
        tabindex="-1"
        wire:key="stale-{{ $notice['attempt'] }}"
        x-data
        x-init="$nextTick(() => { $el.scrollIntoView({ block: 'center' }); $el.focus({ preventScroll: true }) })"
        data-test="stale-notice"
    >
        <x-admin-panel::icon name="triangle-exclamation-point" size="sm" />
        <div class="ap-stale__body">
            <strong>{{ __('admin-panel::messages.stale_title') }}</strong>
            @foreach ($notice['messages'] as $message)
                <p>{{ $message }}</p>
            @endforeach
            <p>{{ __('admin-panel::messages.stale_kept') }}</p>
            <div class="ap-stale__actions">
                <x-admin-panel::button variant="outline" size="sm" wire:click="{{ $reload }}">{{ __('admin-panel::messages.stale_reload') }}</x-admin-panel::button>
                @if ($viewUrl !== null)
                    <a href="{{ $viewUrl }}" target="_blank" rel="noopener">{{ __('admin-panel::messages.stale_view') }}</a>
                @endif
            </div>
        </div>
    </div>
@endif
