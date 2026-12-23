<div>
    <x-admin-panel::card :title="__('admin-panel::messages.profile_information_title')" :description="__($withUsername ? 'admin-panel::messages.profile_information_description_username' : 'admin-panel::messages.profile_information_description')">
        <form wire:submit="save" class="ap-profile__form" novalidate id="ap-profile-information">
            <x-admin-panel::input name="name" wire:model="name" :label="__('admin-panel::messages.profile_name')" autocomplete="name" required />
            @if ($withUsername)
                <x-admin-panel::input name="username" wire:model="username" :label="__('admin-panel::messages.auth_username')" :hint="$usernameRequired ? __('admin-panel::messages.username_hint') : __('admin-panel::messages.username_missing_own')" autocomplete="username" autocapitalize="none" autocorrect="off" spellcheck="false" :required="$usernameRequired" />
                <x-admin-panel::input name="email" type="email" wire:model="email" :label="__('admin-panel::messages.auth_email')" :hint="$emailOptional ? __('admin-panel::messages.email_optional_hint') : null" autocomplete="email" :required="! $emailOptional" />
            @else
                <x-admin-panel::input name="email" type="email" wire:model="email" :label="__('admin-panel::messages.auth_email')" autocomplete="email" required />
            @endif
        </form>

        <x-slot:footer>
            <x-admin-panel::button type="submit" form="ap-profile-information" wire:target="save">
                {{ __('admin-panel::messages.save') }}
            </x-admin-panel::button>
        </x-slot:footer>
    </x-admin-panel::card>
</div>
