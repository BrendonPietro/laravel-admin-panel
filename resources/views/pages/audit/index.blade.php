<x-admin-panel::layout :title="__('admin-panel::messages.audit')" :breadcrumbs="\BrendonPietro\AdminPanel\Facades\AdminPanel::trail([__('admin-panel::messages.audit')], __('admin-panel::messages.access'))">
    <livewire:admin-panel.audit.logs-table />
</x-admin-panel::layout>
