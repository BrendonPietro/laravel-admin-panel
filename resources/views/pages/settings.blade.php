{{-- A trail only when the app put the settings in a section of its own. --}}
<x-admin-panel::layout :title="__('admin-panel::messages.settings')" :breadcrumbs="\BrendonPietro\AdminPanel\Facades\AdminPanel::ownMenuSection() === null ? [] : \BrendonPietro\AdminPanel\Facades\AdminPanel::trail([__('admin-panel::messages.settings')])">
    <livewire:admin-panel.settings.form />
</x-admin-panel::layout>
