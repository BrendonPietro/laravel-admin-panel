<?php

namespace BrendonPietro\AdminPanel\Tests\Unit;

use BrendonPietro\AdminPanel\Access\PermissionCache;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PermissionCacheTest extends TestCase
{
    public function test_the_cache_is_read_once_however_many_checks_a_request_makes(): void
    {
        $store = new class extends ArrayStore
        {
            public int $reads = 0;

            public function get($key)
            {
                $this->reads++;

                return parent::get($key);
            }
        };

        $this->createUsersTable();
        $user = $this->createUser();
        $role = $this->createRole('Staff', ['users.view']);
        $user->syncRoles([$role]);
        $cache = new PermissionCache(new Repository($store));
        $cache->for($user);
        $reads = $store->reads;

        foreach (range(1, 50) as $check) {
            $this->assertContains('users.view', $cache->for($user)['permissions']);
        }

        $this->assertSame($reads, $store->reads);

        // A change in the same request is seen at once.
        $role->syncPermissionNames(['roles.view']);
        $cache->flush();
        $this->assertSame(['roles.view'], $cache->for($user)['permissions']);
    }

    public function test_a_change_inside_a_transaction_is_cleared_again_after_the_commit(): void
    {
        $store = new ArrayStore;
        $this->createUsersTable();
        $user = $this->createUser();
        $role = $this->createRole('Staff', ['users.view']);
        $user->syncRoles([$role]);
        $cache = new PermissionCache(new Repository($store));

        DB::transaction(function () use ($store, $user, $role, $cache): void {
            $role->syncPermissionNames(['roles.view']);
            $cache->flush();

            // Another request, before the commit: it still reads the old
            // permissions and caches them under the new version.
            $version = $store->get('admin-panel.access.version');
            $store->put("admin-panel.access.{$version}.{$user->getMorphClass()}.{$user->getKey()}", ['super_admin' => false, 'permissions' => ['users.view']], 3600);
        });

        $this->assertSame(['roles.view'], (new PermissionCache(new Repository($store)))->for($user)['permissions']);
    }

    public function test_what_was_read_in_a_rolled_back_transaction_is_not_kept(): void
    {
        $store = new ArrayStore;
        $this->createUsersTable();
        $user = $this->createUser();
        $role = $this->createRole('Staff', ['users.view']);
        $user->syncRoles([$role]);
        $cache = new PermissionCache(new Repository($store));

        try {
            DB::transaction(function () use ($user, $role, $cache): void {
                $role->syncPermissionNames(['roles.view']);
                $cache->flush();
                $this->assertSame(['roles.view'], $cache->for($user)['permissions']);

                throw new RuntimeException('Undo.');
            });
        } catch (RuntimeException) {
            // Rolled back.
        }

        $this->assertSame(['users.view'], $cache->for($user)['permissions']);
        $this->assertSame(['users.view'], (new PermissionCache(new Repository($store)))->for($user)['permissions']);
    }

    public function test_parallel_first_requests_agree_on_the_cache_version(): void
    {
        // Another request stores its version right after this one found none.
        $store = new class extends ArrayStore
        {
            public bool $raced = false;

            public function get($key)
            {
                if (! $this->raced && $key === 'admin-panel.access.version') {
                    $this->raced = true;
                    $this->put($key, 'other-request', 0);

                    return null;
                }

                return parent::get($key);
            }
        };

        $this->createUsersTable();
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Staff', ['users.view'])]);

        (new PermissionCache(new Repository($store)))->for($user);

        $this->assertTrue($store->raced);
        $this->assertSame('other-request', $store->get('admin-panel.access.version'));
        $this->assertNotNull($store->get('admin-panel.access.other-request.'.$user->getMorphClass().'.'.$user->getKey()));
    }
}
