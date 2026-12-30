<x-admin-panel::layout :title="__('admin-panel::messages.roles')" :breadcrumbs="\BrendonPietro\AdminPanel\Facades\AdminPanel::trail([__('admin-panel::messages.roles')], __('admin-panel::messages.access'))">
    <livewire:admin-panel.access.roles-table />
</x-admin-panel::layout>
