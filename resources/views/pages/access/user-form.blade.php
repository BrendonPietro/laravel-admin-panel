@php
    $title = __($userKey === null ? 'admin-panel::messages.user_new' : 'admin-panel::messages.user_edit');
@endphp

<x-admin-panel::layout :title="$title" :breadcrumbs="[['label' => __('admin-panel::messages.users'), 'url' => route('admin-panel.users.index')], $title]">
    <livewire:admin-panel.access.user-form :user-key="$userKey" />
</x-admin-panel::layout>
