<x-admin-panel::layout :title="__('admin-panel::messages.profile')">
    <div class="ap-profile">
        <livewire:admin-panel.profile.information />
        <livewire:admin-panel.profile.password />

        @if (\BrendonPietro\AdminPanel\Facades\AdminPanel::twoFactorEnabled() && \BrendonPietro\AdminPanel\Facades\AdminPanel::supportsTwoFactor(auth()->user()))
            <livewire:admin-panel.profile.two-factor />
        @endif
    </div>
</x-admin-panel::layout>
