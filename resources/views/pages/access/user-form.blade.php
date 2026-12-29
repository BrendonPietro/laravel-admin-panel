@php
    $title = __($userKey === null ? 'admin-panel::messages.user_new' : 'admin-panel::messages.user_edit');
@endphp

<x-admin-panel::layout :title="$title" :breadcrumbs="\BrendonPietro\AdminPanel\Facades\AdminPanel::trail([['label' => __('admin-panel::messages.users'), 'url' => route('admin-panel.users.index')], $title])">
    <livewire:admin-panel.access.user-form :user-key="$userKey" />

    @if ($userKey !== null && \BrendonPietro\AdminPanel\Auth\AccountSecurity::enabled() && \BrendonPietro\AdminPanel\Auth\AccountSecurity::isSuperAdmin() && (string) $userKey !== (string) \BrendonPietro\AdminPanel\Facades\AdminPanel::user()->getAuthIdentifier())
        <livewire:admin-panel.security.user-password :user-key="$userKey" />
    @endif
</x-admin-panel::layout>
