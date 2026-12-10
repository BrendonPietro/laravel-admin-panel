{{--
    Error state of a widget: loading it threw an exception (reported to the app's
    log), or ($lazy) the request loading its skeleton failed, in which case the
    panel's script retries that request.
--}}
<x-admin-panel::empty-state
    class="ap-empty-state--compact ap-widget__failed"
    icon="triangle-exclamation-point"
    :title="__('admin-panel::messages.widget_failed_title')"
    :description="__('admin-panel::messages.widget_failed_text')"
    role="alert"
>
    <x-slot:actions>
        @if ($lazy ?? false)
            <x-admin-panel::button variant="outline" size="sm" icon="refresh-cw" data-ap-widget-retry>
                {{ __('admin-panel::messages.widget_retry') }}
            </x-admin-panel::button>
        @else
            <x-admin-panel::button variant="outline" size="sm" icon="refresh-cw" wire:click="$refresh">
                {{ __('admin-panel::messages.widget_retry') }}
            </x-admin-panel::button>
        @endif
    </x-slot:actions>
</x-admin-panel::empty-state>
