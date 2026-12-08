<?php

namespace BrendonPietro\AdminPanel\Livewire\Access;

use BrendonPietro\AdminPanel\Access\SuperAdmins;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Component;

/**
 * Creates or edits a user: name, e-mail, password, roles and status.
 *
 * Only super admins may give super admin roles or edit super admins, and the
 * last active super admin keeps the role and stays active. Nobody deactivates
 * themselves.
 */
class UserForm extends Component
{
    public int|string|null $userKey = null;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $password_confirmation = '';

    /** @var list<string> */
    public array $roles = [];

    public bool $active = true;

    public function mount(int|string|null $userKey = null): void
    {
        $this->userKey = $userKey;

        if ($userKey === null) {
            Gate::authorize('users.create');

            return;
        }

        $user = $this->user();

        Gate::authorize('users.update');
        abort_unless(static::canManage($user), 403);

        $this->name = (string) $user->name;
        $this->email = (string) $user->email;
        $this->roles = $user->roles->pluck('id')->map(fn ($id) => (string) $id)->all();
        $this->active = AdminPanel::isActive($user);
    }

    /**
     * Whether the signed-in user may edit (or delete) this user.
     */
    public static function canManage(Model $user): bool
    {
        return AdminPanel::user()?->isSuperAdmin() || ! $user->isSuperAdmin();
    }

    /**
     * Why the signed-in user can't deactivate this user, or null when they can.
     */
    public static function deactivationError(Model $user): ?string
    {
        if ($user->is(AdminPanel::user())) {
            return __('admin-panel::messages.user_deactivate_self');
        }

        if (AdminPanel::isActive($user) && $user->isSuperAdmin() && SuperAdmins::isLast($user->getKey())) {
            return __('admin-panel::messages.last_super_admin');
        }

        return null;
    }

    public function save(): void
    {
        $user = $this->userKey === null ? null : $this->user();

        Gate::authorize($user === null ? 'users.create' : 'users.update');
        abort_if($user !== null && ! static::canManage($user), 403);

        $model = Role::userModel();
        $roleOptions = $this->roleOptions();

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique($model, 'email')->ignore($this->userKey, (new $model)->getKeyName())],
            'password' => [$user === null ? 'required' : 'nullable', 'string', Password::defaults(), 'confirmed'],
            'roles' => ['array'],
            'roles.*' => [Rule::in(array_keys($roleOptions))],
        ], attributes: [
            'name' => __('admin-panel::messages.profile_name'),
            'email' => __('admin-panel::messages.auth_email'),
            'password' => __('admin-panel::messages.auth_password'),
            'roles' => __('admin-panel::messages.roles'),
            'roles.*' => __('admin-panel::messages.role'),
        ]);

        $roleIds = array_map('intval', $validated['roles']);
        $keepsSuperAdmin = Role::query()->whereKey($roleIds)->where('is_super_admin', true)->exists();

        if ($user?->isSuperAdmin() && ! $keepsSuperAdmin && SuperAdmins::isLast($user->getKey())) {
            $this->addError('roles', __('admin-panel::messages.last_super_admin'));

            return;
        }

        $active = $user === null || $this->active;

        if ($user !== null && ! $active && AdminPanel::isActive($user) && ($error = static::deactivationError($user)) !== null) {
            $this->addError('active', $error);

            return;
        }

        $user ??= new $model;
        $user->forceFill(['name' => $validated['name'], 'email' => $validated['email'], 'active' => $active]);

        if ($validated['password'] !== null && $validated['password'] !== '') {
            $user->forceFill(['password' => Hash::make($validated['password'])]);
        }

        $user->save();
        $user->syncRoles($roleIds);

        AdminPanel::toast()->success(__($this->userKey === null ? 'admin-panel::messages.user_created_toast' : 'admin-panel::messages.user_saved'));

        $this->redirectRoute('admin-panel.users.index');
    }

    /**
     * Roles the signed-in user may give: super admin roles only for super admins.
     *
     * @return array<string, string> id => name
     */
    protected function roleOptions(): array
    {
        return Role::query()
            ->when(! AdminPanel::user()?->isSuperAdmin(), fn ($query) => $query->where('is_super_admin', false))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->mapWithKeys(fn ($name, $id) => [(string) $id => $name])
            ->all();
    }

    protected function user(): Model
    {
        return Role::userModel()::query()->with('roles')->findOrFail($this->userKey);
    }

    public function render(): View
    {
        return view('admin-panel::livewire.access.user-form', [
            'roleOptions' => $this->roleOptions(),
            'editing' => $this->userKey !== null,
            'editingSelf' => $this->userKey !== null && (string) $this->userKey === (string) AdminPanel::user()?->getAuthIdentifier(),
        ]);
    }
}
