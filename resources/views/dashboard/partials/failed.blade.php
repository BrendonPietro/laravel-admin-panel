{{-- Loading the widget threw an exception (reported to the app's log). --}}
<x-admin-panel::empty-state
    class="ap-empty-state--compact ap-widget__failed"
    icon="triangle-exclamation-point"
    :title="__('admin-panel::messages.widget_failed_title')"
    :description="__('admin-panel::messages.widget_failed_text')"
    role="alert"
>
    <x-slot:actions>
        <x-admin-panel::button variant="outline" size="sm" icon="refresh-cw" wire:click="$refresh">
            {{ __('admin-panel::messages.widget_retry') }}
        </x-admin-panel::button>
    </x-slot:actions>
</x-admin-panel::empty-state>
