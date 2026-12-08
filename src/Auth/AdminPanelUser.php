<?php

namespace BrendonPietro\AdminPanel\Auth;

use BrendonPietro\AdminPanel\Access\PermissionCache;
use BrendonPietro\AdminPanel\Auth\Notifications\ResetPassword;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Use on the app's user model (next to Notifiable) to sign in to the panel:
 * roles and permissions, active or inactive status, two-factor
 * authentication and the panel's password reset e-mail.
 */
trait AdminPanelUser
{
    use TwoFactorAuthenticatable;

    public function initializeAdminPanelUser(): void
    {
        $this->mergeCasts(['active' => 'boolean']);
    }

    /**
     * Whether the user may sign in. Inactive users keep their data, and the
     * records linked to them, but can't use the panel.
     */
    public function isActive(): bool
    {
        return (bool) ($this->getAttribute('active') ?? true);
    }

    /**
     * @return BelongsToMany<Role, $this>
     */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id');
    }

    /**
     * Whether one of the user's roles is a super admin role (allowed everything).
     */
    public function isSuperAdmin(): bool
    {
        return app(PermissionCache::class)->for($this)['super_admin'];
    }

    /**
     * Whether the user has the permission (e.g. "orders.view") through a role.
     * Prefer $user->can('orders.view'), which also covers super admins.
     */
    public function hasPermission(string $permission): bool
    {
        $access = app(PermissionCache::class)->for($this);

        return $access['super_admin'] || in_array($permission, $access['permissions'], true);
    }

    public function hasRole(string|Role $role): bool
    {
        $name = $role instanceof Role ? $role->name : $role;

        return $this->roles->contains('name', $name);
    }

    /**
     * Replaces the user's roles (ids or models).
     *
     * @param  iterable<int|Role>  $roles
     */
    public function syncRoles(iterable $roles): void
    {
        $ids = collect($roles)->map(fn ($role) => $role instanceof Role ? $role->getKey() : (int) $role)->all();

        $this->roles()->sync($ids);
        $this->unsetRelation('roles');

        app(PermissionCache::class)->flush();
    }

    /**
     * Sends the password reset link with the panel's e-mail.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPassword($token));
    }
}
