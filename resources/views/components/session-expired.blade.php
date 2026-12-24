{{--
    Opened by the panel's script only when the person has to sign in again. The
    page stays as it is: signing in on another tab and coming back renews it.
--}}
<x-admin-panel::modal name="admin-panel-session-expired" size="sm" :title="__('admin-panel::messages.session_expired_title')">
    <p data-ap-session-restored="{{ __('admin-panel::messages.session_restored') }}">{{ __('admin-panel::messages.session_expired_text') }}</p>

    <x-slot:footer>
        <x-admin-panel::button variant="ghost" x-on:click="close()">
            {{ __('admin-panel::messages.close') }}
        </x-admin-panel::button>
        @if (Route::has('admin-panel.login'))
            <x-admin-panel::button :href="route('admin-panel.login')" target="_blank" rel="noopener" icon="external-link">
                {{ __('admin-panel::messages.session_expired_login') }}
            </x-admin-panel::button>
        @endif
    </x-slot:footer>
</x-admin-panel::modal>
