{{-- Opened by the panel's script when a Livewire request answers 419: the session or its CSRF token expired. --}}
<x-admin-panel::modal name="admin-panel-session-expired" size="sm" :title="__('admin-panel::messages.session_expired_title')">
    <p>{{ __('admin-panel::messages.session_expired_text') }}</p>

    <x-slot:footer>
        <x-admin-panel::button variant="ghost" x-on:click="close()">
            {{ __('admin-panel::messages.close') }}
        </x-admin-panel::button>
        <x-admin-panel::button icon="refresh-cw" x-on:click="window.location.reload()">
            {{ __('admin-panel::messages.session_expired_reload') }}
        </x-admin-panel::button>
    </x-slot:footer>
</x-admin-panel::modal>
