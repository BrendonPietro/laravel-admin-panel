@php
    $userName = auth()->user()?->name;
@endphp

<x-admin-panel::layout :title="__('admin-panel::messages.dashboard')">
    <div class="ap-grid">
        <x-admin-panel::card
            class="ap-col-12 ap-col-xl-8"
            :title="$userName ? __('admin-panel::messages.welcome_title', ['name' => $userName]) : __('admin-panel::messages.welcome_guest')"
        >
            <p class="ap-text-muted">{{ __('admin-panel::messages.welcome_text') }}</p>
        </x-admin-panel::card>
    </div>
</x-admin-panel::layout>
