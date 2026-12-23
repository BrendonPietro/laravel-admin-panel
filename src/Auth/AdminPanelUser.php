<?php

namespace BrendonPietro\AdminPanel\Auth;

use BrendonPietro\AdminPanel\Access\PermissionCache;
use BrendonPietro\AdminPanel\Audit\Auditable;
use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Auth\Notifications\ResetPassword;
use BrendonPietro\AdminPanel\Auth\Recovery\RecoveryLink;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * Use on the app's user model (next to Notifiable) to sign in to the panel:
 * roles and permissions, active or inactive status, two-factor
 * authentication, the panel's password reset e-mail and the audit log
 * (changes to the user, its roles and its security events).
 */
trait AdminPanelUser
{
    use Auditable;
    use TwoFactorAuthenticatable;

    public static function bootAdminPanelUser(): void
    {
        static::saving(function (Model $user) {
            if (AdminPanel::signsInWithUsername() && $user->isDirty('username')) {
                $user->setAttribute('username', Usernames::normalize($user->getAttribute('username')));
            }

            // A new password ends "remember me" on every device.
            if (AccountSecurity::enabled() && $user->exists && $user->isDirty('password')) {
                $user->setRememberToken(Str::random(60));
            }
        });

        static::updated(function (Model $user) {
            if (AccountSecurity::enabled() && $user->wasChanged(['password', 'email'])) {
                $user->forgetRecoveryLinks();
            }

            $user->auditSecurityChanges();
        });
    }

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

    /**
     * Whether the user may open "My profile" (name, e-mail, password, two-step
     * sign-in). Override it for an account that several people share, e.g. a
     * public demonstration.
     */
    public function canEditProfile(): bool
    {
        return true;
    }

    public function hasRole(string|Role $role): bool
    {
        $name = $role instanceof Role ? $role->name : $role;

        return $this->roles->contains('name', $name);
    }

    /**
     * Replaces the user's roles (ids or models). The audit log gets the role
     * names before and after.
     *
     * @param  iterable<int|Role>  $roles
     */
    public function syncRoles(iterable $roles): void
    {
        $ids = collect($roles)->map(fn ($role) => $role instanceof Role ? $role->getKey() : (int) $role)->all();
        $before = $this->roles()->pluck('name')->sort()->values()->all();

        $this->roles()->sync($ids);
        $this->unsetRelation('roles');

        app(PermissionCache::class)->flush();

        $after = Role::query()->whereKey($ids)->pluck('name')->sort()->values()->all();

        if ($before !== $after) {
            app(Auditor::class)->record('updated', $this, ['roles' => $before], ['roles' => $after]);
        }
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

    /**
     * Attributes logged as their own events instead of a field change.
     *
     * @return list<string>
     */
    public function auditEventAttributes(): array
    {
        return ['active'];
    }

    /**
     * Security events: password changed, two-factor turned on or off, user
     * deactivated or reactivated.
     */
    protected function auditSecurityChanges(): void
    {
        $auditor = app(Auditor::class);
        $changes = $this->getChanges();

        if (! $auditor->enabled()) {
            return;
        }

        $events = [];

        if (array_key_exists('password', $changes)) {
            $events[] = 'password_changed';
        }

        if (array_key_exists('two_factor_confirmed_at', $changes)) {
            $events[] = $this->getAttribute('two_factor_confirmed_at') !== null ? 'two_factor_enabled' : 'two_factor_disabled';
        }

        if (array_key_exists('active', $changes)) {
            $events[] = $this->isActive() ? 'user_activated' : 'user_deactivated';
        }

        $via = AccountSecurity::enabled() ? app(AccountSecurity::class)->via() : null;

        // Without a signed-in user (e.g. the password reset link), the user acted on their own account.
        $actor = ($via === AccountSecurity::VIA_LINK ? $this : AdminPanel::user()) ?? ($auditor->request() ? $this : null);

        foreach ($events as $event) {
            $auditor->record($event, $this, properties: $event === 'password_changed' && $via !== null ? ['via' => $via] : [], actor: $actor);
        }
    }

    /**
     * A recovery link is for one password and one e-mail address: with either
     * changed it must not open the account, or the one that gets the address.
     */
    protected function forgetRecoveryLinks(): void
    {
        $broker = RecoveryLink::broker();

        foreach (array_unique(array_filter([$this->getAttribute('email'), $this->getRawOriginal('email')])) as $email) {
            $broker->deleteToken((clone $this)->forceFill(['email' => $email]));
        }
    }
}
