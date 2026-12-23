<div class="ap-access-form">
    <x-admin-panel::card :title="__('admin-panel::messages.user_password_title')" :description="__('admin-panel::messages.user_password_text')">
        <form wire:submit="save" id="ap-user-password" class="ap-access-form__fields" novalidate>
            {{-- Lets password managers tie the new password to this account. --}}
            <input type="text" name="username" value="{{ $login }}" autocomplete="username" class="ap-sr-only" tabindex="-1" aria-hidden="true" readonly>

            <x-admin-panel::input name="new_password" type="password" wire:model="new_password" :label="__('admin-panel::messages.auth_new_password')" autocomplete="new-password" required />
            <x-admin-panel::input name="new_password_confirmation" type="password" wire:model="new_password_confirmation" :label="__('admin-panel::messages.auth_confirm_password')" autocomplete="new-password" required />
            <x-admin-panel::input name="own_password" type="password" wire:model="own_password" :label="__('admin-panel::messages.user_password_own')" :hint="__('admin-panel::messages.user_password_own_hint')" autocomplete="off" required />
        </form>

        @unless ($canReceiveLink)
            <p class="ap-text-muted">{{ __('admin-panel::messages.user_password_no_link') }}</p>
        @endunless

        <x-slot:footer>
            @if ($canReceiveLink)
                <x-admin-panel::button variant="outline" icon="mail" wire:click="sendLink" wire:target="sendLink">{{ __('admin-panel::messages.user_password_send_link') }}</x-admin-panel::button>
            @endif
            <x-admin-panel::button type="submit" form="ap-user-password" wire:target="save">{{ __('admin-panel::messages.user_password_save') }}</x-admin-panel::button>
        </x-slot:footer>
    </x-admin-panel::card>
</div>
