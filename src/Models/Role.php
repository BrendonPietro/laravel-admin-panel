<?php

namespace BrendonPietro\AdminPanel\Models;

use BrendonPietro\AdminPanel\Access\PermissionCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

/**
 * A set of permissions given to users. A super admin role passes every check.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property bool $is_super_admin
 */
class Role extends Model
{
    protected $fillable = ['name', 'description', 'is_super_admin'];

    protected function casts(): array
    {
        return ['is_super_admin' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Any change to a role may change what its users can do.
        static::saved(fn () => app(PermissionCache::class)->flush());
        static::deleted(fn () => app(PermissionCache::class)->flush());
    }

    /**
     * @return BelongsToMany<Permission, $this>
     */
    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    /**
     * @return BelongsToMany<Model, $this>
     */
    public function users(): BelongsToMany
    {
        return $this->belongsToMany(static::userModel(), 'role_user');
    }

    /**
     * Replaces the role's permissions by name, creating the missing permission rows.
     *
     * @param  iterable<string>  $names
     */
    public function syncPermissionNames(iterable $names): void
    {
        $names = Collection::make($names)->unique()->values();

        $existing = Permission::query()->whereIn('name', $names)->pluck('id', 'name');

        $ids = $names->map(fn (string $name) => $existing[$name] ?? Permission::query()->create(['name' => $name])->id);

        $this->permissions()->sync($ids->all());

        app(PermissionCache::class)->flush();
    }

    /**
     * @return list<string>
     */
    public function permissionNames(): array
    {
        return $this->permissions->pluck('name')->sort()->values()->all();
    }

    /**
     * The user model of the panel's guard.
     *
     * @return class-string<Model>
     */
    public static function userModel(): string
    {
        $guard = config('admin-panel.auth.guard');
        $provider = config("auth.guards.{$guard}.provider");

        return config("auth.providers.{$provider}.model");
    }
}
