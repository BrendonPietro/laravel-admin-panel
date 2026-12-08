<?php

namespace BrendonPietro\AdminPanel\Access;

use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Keeps at least one super admin: the panel refuses changes that would leave
 * no user with a super admin role.
 */
class SuperAdmins
{
    /**
     * Keys of the active users with a super admin role, optionally ignoring one role.
     *
     * @return Collection<int, int|string>
     */
    public static function userKeys(?int $exceptRole = null): Collection
    {
        $model = Role::userModel();
        $user = new $model;
        $users = $user->getTable();

        return DB::table('role_user')
            ->join('roles', 'roles.id', '=', 'role_user.role_id')
            ->join($users, $users.'.'.$user->getKeyName(), '=', 'role_user.user_id')
            ->where('roles.is_super_admin', true)
            ->where($users.'.active', true)
            ->when($exceptRole !== null, fn ($query) => $query->where('roles.id', '!=', $exceptRole))
            ->distinct()
            ->pluck('role_user.user_id');
    }

    /**
     * Whether the user is the only active super admin left.
     */
    public static function isLast(int|string $userKey): bool
    {
        $keys = static::userKeys()->map(fn ($key) => (string) $key);

        return $keys->count() === 1 && $keys->first() === (string) $userKey;
    }

    /**
     * Whether removing the role (or its super admin flag) leaves no super admin.
     */
    public static function dependOn(Role $role): bool
    {
        return $role->is_super_admin
            && static::userKeys()->isNotEmpty()
            && static::userKeys($role->id)->isEmpty();
    }

    /**
     * The role new super admins get: the first super admin role, created when missing.
     */
    public static function role(): Role
    {
        return Role::query()->where('is_super_admin', true)->orderBy('id')->first()
            ?? Role::query()->create([
                'name' => __('admin-panel::messages.super_admin_role'),
                'description' => __('admin-panel::messages.super_admin_role_description'),
                'is_super_admin' => true,
            ]);
    }
}
