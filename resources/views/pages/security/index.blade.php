<x-admin-panel::layout :title="__('admin-panel::messages.security')" :breadcrumbs="\BrendonPietro\AdminPanel\Facades\AdminPanel::trail([__('admin-panel::messages.security')], __('admin-panel::messages.access'))">
    <livewire:admin-panel.security.log-table />
</x-admin-panel::layout>
