<form wire:submit="save" class="ap-access-form" novalidate>
    <x-admin-panel::card :title="__('admin-panel::messages.role_details')">
        <div class="ap-access-form__fields">
            <x-admin-panel::input name="name" wire:model="name" :label="__('admin-panel::messages.role_name')" autocomplete="off" required />
            <x-admin-panel::input name="description" wire:model="description" :label="__('admin-panel::messages.role_description')" autocomplete="off" />

            @if ($canSetSuperAdmin)
                <x-admin-panel::toggle
                    name="is_super_admin"
                    wire:model.live="is_super_admin"
                    :checked="$is_super_admin"
                    :label="__('admin-panel::messages.super_admin')"
                    :hint="__('admin-panel::messages.super_admin_hint')"
                />
            @endif
        </div>
    </x-admin-panel::card>

    <x-admin-panel::card :title="__('admin-panel::messages.permissions')" :description="__('admin-panel::messages.permissions_hint')">
        @if ($is_super_admin)
            <div class="ap-alert ap-alert--info">
                <x-admin-panel::icon name="shield-check" size="sm" />
                <span>{{ __('admin-panel::messages.super_admin_all_permissions') }}</span>
            </div>
        @elseif ($modules === [])
            <p class="ap-text-muted">{{ __('admin-panel::messages.permissions_empty') }}</p>
        @else
            @error('permissions.*')
                <p class="ap-field__error">{{ $message }}</p>
            @enderror

            <div class="ap-permission-matrix">
                <table class="ap-permission-matrix__table">
                    <caption class="ap-sr-only">{{ __('admin-panel::messages.permissions') }}</caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ __('admin-panel::messages.permission_module') }}</th>
                            @foreach ($standardActions as $action)
                                <th scope="col" class="ap-permission-matrix__action">{{ __('admin-panel::messages.permission_'.$action) }}</th>
                            @endforeach
                            <th scope="col">{{ __('admin-panel::messages.permission_other') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($modules as $module)
                            @php
                                $modulePermissions = array_keys($module->permissions());
                                $allSelected = array_diff($modulePermissions, $permissions) === [];
                                $custom = array_diff($module->actionNames(), $standardActions);
                            @endphp
                            <tr wire:key="module-{{ $module->name }}">
                                <th scope="row">
                                    <span class="ap-permission-matrix__module">{{ $module->label() }}</span>
                                    <button type="button" class="ap-link-button ap-permission-matrix__toggle" wire:click="toggleModule(@js($module->name))">
                                        {{ $allSelected ? __('admin-panel::messages.permissions_clear_module') : __('admin-panel::messages.permissions_select_module') }}
                                        <span class="ap-sr-only">{{ $module->label() }}</span>
                                    </button>
                                </th>
                                @foreach ($standardActions as $action)
                                    <td class="ap-permission-matrix__action" data-label="{{ __('admin-panel::messages.permission_'.$action) }}">
                                        @if (in_array($action, $module->actionNames(), true))
                                            <input
                                                type="checkbox"
                                                class="ap-check__input"
                                                value="{{ $module->permission($action) }}"
                                                wire:model.live="permissions"
                                                aria-label="{{ $module->actionLabel($action) }} · {{ $module->label() }}"
                                            >
                                        @else
                                            <span class="ap-text-muted" aria-hidden="true">—</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="ap-permission-matrix__other">
                                    @foreach ($custom as $action)
                                        <label class="ap-check">
                                            <input
                                                type="checkbox"
                                                class="ap-check__input"
                                                value="{{ $module->permission($action) }}"
                                                wire:model.live="permissions"
                                                aria-label="{{ $module->actionLabel($action) }} · {{ $module->label() }}"
                                            >
                                            <span>{{ $module->actionLabel($action) }}</span>
                                        </label>
                                    @endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @error('is_super_admin')
            <p class="ap-field__error">{{ $message }}</p>
        @enderror
    </x-admin-panel::card>

    <div class="ap-access-form__actions">
        <x-admin-panel::button variant="ghost" :href="route('admin-panel.roles.index')">{{ __('admin-panel::messages.cancel') }}</x-admin-panel::button>
        <x-admin-panel::button type="submit" wire:target="save">{{ __('admin-panel::messages.save') }}</x-admin-panel::button>
    </div>
</form>
