<form wire:submit="save" class="ap-access-form" novalidate>
    <x-admin-panel::card :title="__('admin-panel::messages.user_details')">
        <div class="ap-access-form__fields">
            <x-admin-panel::input name="name" wire:model="name" :label="__('admin-panel::messages.profile_name')" autocomplete="off" required />
            @if ($withUsername)
                <x-admin-panel::input name="username" wire:model="username" :label="__('admin-panel::messages.auth_username')" :hint="match (true) {
                    $usernameLocked => __('admin-panel::messages.username_locked'),
                    $usernameMissing => __('admin-panel::messages.username_missing'),
                    default => __('admin-panel::messages.username_hint'),
                }" autocomplete="off" autocapitalize="none" autocorrect="off" spellcheck="false" :disabled="$usernameLocked" :required="! $usernameMissing" />
                <x-admin-panel::input name="email" type="email" wire:model="email" :label="__('admin-panel::messages.auth_email')" :hint="match (true) {
                    $emailLocked => __('admin-panel::messages.email_locked'),
                    $emailOptional => __('admin-panel::messages.email_optional_hint'),
                    default => null,
                }" autocomplete="off" :disabled="$emailLocked" :required="! $emailOptional" />
            @else
                <x-admin-panel::input name="email" type="email" wire:model="email" :label="__('admin-panel::messages.auth_email')" :hint="$emailLocked ? __('admin-panel::messages.email_locked') : null" autocomplete="off" :disabled="$emailLocked" required />
            @endif
            @if ($withPassword)
                <x-admin-panel::input
                    name="password"
                    type="password"
                    wire:model="password"
                    :label="__('admin-panel::messages.auth_password')"
                    :hint="$editing ? __('admin-panel::messages.user_password_hint') : null"
                    autocomplete="new-password"
                    :required="! $editing"
                />
                <x-admin-panel::input name="password_confirmation" type="password" wire:model="password_confirmation" :label="__('admin-panel::messages.auth_confirm_password')" autocomplete="new-password" :required="! $editing" />
            @endif

            @if ($editing && ! $editingSelf)
                <x-admin-panel::toggle
                    name="active"
                    wire:model="active"
                    :checked="$active"
                    :label="__('admin-panel::messages.user_active')"
                    :hint="__('admin-panel::messages.user_active_hint')"
                />
            @endif
        </div>
    </x-admin-panel::card>

    <x-admin-panel::card :title="__('admin-panel::messages.roles')" :description="__('admin-panel::messages.user_roles_hint')">
        {{-- The card title already names the group: no second heading or legend. --}}
        <div role="group" aria-label="{{ __('admin-panel::messages.roles') }}" @class(['ap-access-form__roles', 'ap-field--invalid' => $errors->has('roles') || $errors->has('roles.*')])>

            @forelse ($roleOptions as $id => $roleName)
                <label class="ap-check" wire:key="role-{{ $id }}">
                    <input type="checkbox" class="ap-check__input" value="{{ $id }}" wire:model="roles">
                    <span>{{ $roleName }}</span>
                </label>
            @empty
                <p class="ap-text-muted">{{ __('admin-panel::messages.roles_empty') }}</p>
            @endforelse

            @error('roles')
                <p class="ap-field__error">{{ $message }}</p>
            @enderror
            @error('roles.*')
                <p class="ap-field__error">{{ $message }}</p>
            @enderror
        </div>
    </x-admin-panel::card>

    <div class="ap-access-form__actions">
        <x-admin-panel::button variant="ghost" :href="route('admin-panel.users.index')">{{ __('admin-panel::messages.cancel') }}</x-admin-panel::button>
        <x-admin-panel::button type="submit" wire:target="save">{{ __('admin-panel::messages.save') }}</x-admin-panel::button>
    </div>
</form>
