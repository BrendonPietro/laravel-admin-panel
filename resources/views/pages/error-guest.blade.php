{{-- 403 and 404 pages for visitors who aren't signed in (see BrendonPietro\AdminPanel\Http\ErrorPage). --}}
<x-admin-panel::auth-layout
    :title="__('admin-panel::messages.error_'.$status.'_title')"
    :description="__('admin-panel::messages.error_'.$status.'_message')"
>
    <x-admin-panel::button :href="\BrendonPietro\AdminPanel\Facades\AdminPanel::homeUrl()" icon="house" class="ap-w-full">
        {{ __('admin-panel::messages.error_back_home') }}
    </x-admin-panel::button>
</x-admin-panel::auth-layout>
