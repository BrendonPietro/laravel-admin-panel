<x-admin-panel::layout :title="__('admin-panel::messages.users')" :breadcrumbs="\BrendonPietro\AdminPanel\Facades\AdminPanel::trail([__('admin-panel::messages.users')], __('admin-panel::messages.access'))">
    <livewire:admin-panel.access.users-table />
</x-admin-panel::layout>
