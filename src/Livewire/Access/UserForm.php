<?php

namespace BrendonPietro\AdminPanel\Livewire\Access;

use BrendonPietro\AdminPanel\Access\SuperAdmins;
use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Auth\Usernames;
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
 * Creates or edits a user: name, username (when users sign in with it),
 * e-mail, password, roles and status.
 *
 * Only super admins may give super admin roles or edit super admins, and the
 * last active super admin keeps the role and stays active. Nobody deactivates
 * themselves. Only super admins change someone else's username.
 */
class UserForm extends Component
{
    public int|string|null $userKey = null;

    public string $name = '';

    public string $username = '';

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
        $this->username = AdminPanel::signsInWithUsername() ? (string) $user->username : '';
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
     * Whether the signed-in user may choose this user's username: anyone who may
     * create users does it for a new one (null); later, only the user and super admins.
     */
    public static function canChangeUsername(?Model $user): bool
    {
        return $user === null || AdminPanel::user()?->isSuperAdmin() || $user->is(AdminPanel::user());
    }

    /**
     * Whether the signed-in user may choose this user's e-mail. In the "account security"
     * mode it is where the recovery link goes: someone else's is for super admins.
     */
    public static function canChangeEmail(?Model $user): bool
    {
        return $user === null || ! AccountSecurity::enabled() || AccountSecurity::isSuperAdmin() || $user->is(AdminPanel::user());
    }

    /**
     * Whether the form has the password. In the "account security" mode it is only for new
     * users: the UserPassword component and "My profile" change the others'.
     */
    protected function setsPassword(): bool
    {
        return $this->userKey === null || ! AccountSecurity::enabled();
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
        $withUsername = AdminPanel::signsInWithUsername();
        $changesUsername = $withUsername && static::canChangeUsername($user);
        $changesEmail = static::canChangeEmail($user);
        abort_if(! $this->setsPassword() && $this->password !== '', 403);

        if (! $changesEmail) {
            $this->email = (string) $user->email;
        }

        $this->username = match (true) {
            $changesUsername => (string) Usernames::normalize($this->username),
            $withUsername => (string) $user->username,
            default => '',
        };

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:255'],
            // A username can be changed, never taken away; without one, the e-mail signs in.
            ...($changesUsername ? ['username' => Usernames::rules($model, $user === null || $user->username !== null, $this->userKey)] : []),
            'email' => ! $changesEmail ? ['nullable'] : [AdminPanel::emailIsOptional() && $this->username !== '' ? 'nullable' : 'required', 'string', 'email', 'max:255', Rule::unique($model, 'email')->ignore($this->userKey, (new $model)->getKeyName())],
            'password' => [$user === null ? 'required' : 'nullable', 'string', Password::defaults(), 'confirmed'],
            'roles' => ['array'],
            'roles.*' => [Rule::in(array_keys($roleOptions))],
        ], Usernames::messages(), [
            'name' => __('admin-panel::messages.profile_name'),
            'username' => __('admin-panel::messages.auth_username'),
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

        if ($withUsername) {
            $user->forceFill(['email' => $validated['email'] === '' ? null : $validated['email']]);
        }

        if ($changesUsername) {
            $user->forceFill(['username' => $this->username === '' ? null : $this->username]);
        }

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
        $withUsername = AdminPanel::signsInWithUsername();
        $user = $withUsername && $this->userKey !== null ? $this->user() : null;

        return view('admin-panel::livewire.access.user-form', [
            'withUsername' => $withUsername,
            'emailOptional' => AdminPanel::emailIsOptional(),
            'usernameLocked' => ! static::canChangeUsername($user),
            'emailLocked' => ! static::canChangeEmail($this->userKey !== null ? $this->user() : null),
            'withPassword' => $this->setsPassword(),
            'usernameMissing' => $user !== null && $user->username === null,
            'roleOptions' => $this->roleOptions(),
            'editing' => $this->userKey !== null,
            'editingSelf' => $this->userKey !== null && (string) $this->userKey === (string) AdminPanel::user()?->getAuthIdentifier(),
        ]);
    }
}
