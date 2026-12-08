<div>
    <x-admin-panel::card :title="__('admin-panel::messages.profile_information_title')" :description="__('admin-panel::messages.profile_information_description')">
        <form wire:submit="save" class="ap-profile__form" novalidate id="ap-profile-information">
            <x-admin-panel::input name="name" wire:model="name" :label="__('admin-panel::messages.profile_name')" autocomplete="name" required />
            <x-admin-panel::input name="email" type="email" wire:model="email" :label="__('admin-panel::messages.auth_email')" autocomplete="email" required />
        </form>

        <x-slot:footer>
            <x-admin-panel::button type="submit" form="ap-profile-information" wire:target="save">
                {{ __('admin-panel::messages.save') }}
            </x-admin-panel::button>
        </x-slot:footer>
    </x-admin-panel::card>
</div>
