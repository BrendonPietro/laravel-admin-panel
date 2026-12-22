<?php

namespace BrendonPietro\AdminPanel\Access;

use Illuminate\Contracts\Cache\Repository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What each user may do (super admin flag and permission names), cached per
 * user. Any change to roles, their permissions or who has them calls flush(),
 * which moves every user to a new cache version.
 */
class PermissionCache
{
    protected const VERSION_KEY = 'admin-panel.access.version';

    /** @var array<string, array{super_admin: bool, permissions: list<string>}> */
    protected array $resolved = [];

    /**
     * Read once per request (the instance is scoped): every Gate check asks for
     * it, and a menu makes a hundred of them.
     */
    protected ?string $version = null;

    public function __construct(protected Repository $cache) {}

    /**
     * @return array{super_admin: bool, permissions: list<string>}
     */
    public function for(Model $user): array
    {
        // Users not saved yet have no roles.
        if (! $user->exists) {
            return ['super_admin' => false, 'permissions' => []];
        }

        $key = 'admin-panel.access.'.$this->version().'.'.$user->getMorphClass().'.'.$user->getKey();

        return $this->resolved[$key] ??= $this->cache->remember($key, now()->addDay(), fn () => $this->load($user));
    }

    /**
     * Inside a transaction, again when it ends: until the commit another request
     * still reads the old permissions, and may cache them under the version just
     * made; after a rollback, this one may have cached what was never saved.
     */
    public function flush(): void
    {
        $this->newVersion();

        if (DB::transactionLevel() > 0) {
            DB::afterCommit(fn () => $this->newVersion());
            DB::afterRollBack(fn () => $this->newVersion());
        }
    }

    protected function newVersion(): void
    {
        $this->version = Str::random(12);
        $this->cache->forever(self::VERSION_KEY, $this->version);
        $this->resolved = [];
    }

    protected function version(): string
    {
        return $this->version ??= $this->storedVersion();
    }

    protected function storedVersion(): string
    {
        $version = $this->cache->get(self::VERSION_KEY);

        if ($version === null) {
            // Parallel first requests (a dashboard's lazy widgets) agree on one
            // version: add() only writes when no other request did (atomic in the
            // stores that support it), the rest read the winner's.
            $candidate = Str::random(12);
            $this->cache->add(self::VERSION_KEY, $candidate, now()->addYear());
            $version = $this->cache->get(self::VERSION_KEY) ?? $candidate;
        }

        return $version;
    }

    /**
     * @return array{super_admin: bool, permissions: list<string>}
     */
    protected function load(Model $user): array
    {
        $roles = $user->roles()->with('permissions')->get();

        return [
            'super_admin' => $roles->contains('is_super_admin', true),
            'permissions' => $roles->flatMap->permissions->pluck('name')->unique()->sort()->values()->all(),
        ];
    }
}
