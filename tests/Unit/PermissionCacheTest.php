<?php

namespace BrendonPietro\AdminPanel\Tests\Unit;

use BrendonPietro\AdminPanel\Access\PermissionCache;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;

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
