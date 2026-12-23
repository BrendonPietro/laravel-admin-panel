<div>
    <x-admin-panel::card :title="__('admin-panel::messages.profile_password_title')" :description="__('admin-panel::messages.profile_password_description')">
        <form wire:submit="save" class="ap-profile__form" novalidate id="ap-profile-password">
            {{-- Lets password managers tie the new password to the account. --}}
            <input type="{{ \BrendonPietro\AdminPanel\Facades\AdminPanel::signsInWithUsername() ? 'text' : 'email' }}" name="username" value="{{ \BrendonPietro\AdminPanel\Facades\AdminPanel::loginName(auth()->user()) }}" autocomplete="username" class="ap-sr-only" tabindex="-1" aria-hidden="true" readonly>

            <x-admin-panel::input name="current_password" type="password" wire:model="current_password" :label="__('admin-panel::messages.profile_current_password')" autocomplete="current-password" required />
            <x-admin-panel::input name="password" type="password" wire:model="password" :label="__('admin-panel::messages.profile_new_password')" autocomplete="new-password" required />
            <x-admin-panel::input name="password_confirmation" type="password" wire:model="password_confirmation" :label="__('admin-panel::messages.profile_confirm_password')" autocomplete="new-password" required />
        </form>

        <x-slot:footer>
            <x-admin-panel::button type="submit" form="ap-profile-password" wire:target="save">
                {{ __('admin-panel::messages.save') }}
            </x-admin-panel::button>
        </x-slot:footer>
    </x-admin-panel::card>
</div>
