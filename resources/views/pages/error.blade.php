{{-- 403 and 404 pages of the panel (see BrendonPietro\AdminPanel\Http\ErrorPage). --}}
<x-admin-panel::layout :title="__('admin-panel::messages.error_'.$status.'_title')">
    <x-admin-panel::card>
        <x-admin-panel::empty-state
            :icon="$status === 403 ? 'lock' : 'search'"
            :title="__('admin-panel::messages.error_code', ['code' => $status])"
            :description="__('admin-panel::messages.error_'.$status.'_message')"
        >
            <x-slot:actions>
                <x-admin-panel::button :href="\BrendonPietro\AdminPanel\Facades\AdminPanel::homeUrl()" icon="house">
                    {{ __('admin-panel::messages.error_back_home') }}
                </x-admin-panel::button>
            </x-slot:actions>
        </x-admin-panel::empty-state>
    </x-admin-panel::card>
</x-admin-panel::layout>
