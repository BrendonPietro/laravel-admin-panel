<?php

namespace BrendonPietro\AdminPanel\Livewire\Access;

use BrendonPietro\AdminPanel\Access\PermissionModule;
use BrendonPietro\AdminPanel\Access\PermissionRegistry;
use BrendonPietro\AdminPanel\Access\SuperAdmins;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Creates or edits a role: name, description, super admin flag and the
 * permission matrix (modules × actions declared with AdminPanel::permissions()).
 */
class RoleForm extends Component
{
    public ?int $roleId = null;

    public string $name = '';

    public string $description = '';

    public bool $is_super_admin = false;

    /** @var list<string> */
    public array $permissions = [];

    public function mount(?int $roleId = null): void
    {
        $this->roleId = $roleId;

        if ($roleId === null) {
            Gate::authorize('roles.create');

            return;
        }

        $role = $this->role();

        Gate::authorize('roles.update');
        abort_unless(static::canManage($role), 403);

        $this->name = $role->name;
        $this->description = (string) $role->description;
        $this->is_super_admin = $role->is_super_admin;
        $this->permissions = array_values(array_intersect($role->permissionNames(), $this->registry()->all()));
    }

    /**
     * Super admin roles are managed by super admins only.
     */
    public static function canManage(Role $role): bool
    {
        return ! $role->is_super_admin || (bool) AdminPanel::user()?->isSuperAdmin();
    }

    public function save(): void
    {
        $role = $this->roleId === null ? null : $this->role();

        Gate::authorize($role === null ? 'roles.create' : 'roles.update');
        abort_if($role !== null && ! static::canManage($role), 403);

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique(Role::class, 'name')->ignore($this->roleId)],
            'description' => ['nullable', 'string', 'max:255'],
            'is_super_admin' => ['boolean'],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in($this->registry()->all())],
        ], attributes: [
            'name' => __('admin-panel::messages.role_name'),
            'description' => __('admin-panel::messages.role_description'),
            'permissions' => __('admin-panel::messages.permissions'),
        ]);

        // Only super admins create or remove super admin roles.
        $superAdmin = AdminPanel::user()?->isSuperAdmin() ? $validated['is_super_admin'] : false;

        if ($role !== null && ! $superAdmin && SuperAdmins::dependOn($role)) {
            $this->addError('is_super_admin', __('admin-panel::messages.last_super_admin_role'));

            return;
        }

        $role ??= new Role;
        $role->fill([
            'name' => $validated['name'],
            'description' => $validated['description'] ?: null,
            'is_super_admin' => $superAdmin,
        ])->save();

        $role->syncPermissionNames($superAdmin ? [] : $validated['permissions']);

        AdminPanel::toast()->success(__($this->roleId === null ? 'admin-panel::messages.role_created' : 'admin-panel::messages.role_saved'));

        $this->redirectRoute('admin-panel.roles.index');
    }

    /**
     * Selects every permission of the module, or clears them when all are selected.
     */
    public function toggleModule(string $module): void
    {
        $modules = $this->registry()->modules();
        abort_unless(isset($modules[$module]), 404);

        $names = array_keys($modules[$module]->permissions());
        $this->permissions = array_diff($names, $this->permissions) === []
            ? array_values(array_diff($this->permissions, $names))
            : array_values(array_unique([...$this->permissions, ...$names]));
    }

    protected function role(): Role
    {
        return Role::query()->findOrFail($this->roleId);
    }

    protected function registry(): PermissionRegistry
    {
        return AdminPanel::permissionRegistry();
    }

    public function render(): View
    {
        $modules = $this->registry()->modules();

        return view('admin-panel::livewire.access.role-form', [
            'modules' => $modules,
            'standardActions' => PermissionModule::STANDARD_ACTIONS,
            'canSetSuperAdmin' => (bool) AdminPanel::user()?->isSuperAdmin(),
            'editing' => $this->roleId !== null,
        ]);
    }
}
