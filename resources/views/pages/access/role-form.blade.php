@php
    $title = __($roleId === null ? 'admin-panel::messages.role_new' : 'admin-panel::messages.role_edit');
@endphp

<x-admin-panel::layout :title="$title" :breadcrumbs="[['label' => __('admin-panel::messages.roles'), 'url' => route('admin-panel.roles.index')], $title]">
    <livewire:admin-panel.access.role-form :role-id="$roleId" />
</x-admin-panel::layout>
