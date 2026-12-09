<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Access\PermissionRegistry;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;

class PermissionsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();

        AdminPanel::permissions(fn (PermissionRegistry $permissions) => $permissions
            ->module('orders', 'Orders')->crud()->action('export', 'Export'));
    }

    protected function defineRoutes($router): void
    {
        $router->middleware(['admin-panel', 'can:orders.view'])->get('/admin/orders', fn () => 'orders')->name('orders.index');
    }

    public function test_apps_declare_permissions_by_module_and_action(): void
    {
        $this->app->setLocale('pt_BR');
        $modules = AdminPanel::permissionRegistry()->modules();

        $this->assertSame(['orders', 'users', 'roles', 'audit', 'settings'], array_keys($modules));
        $this->assertSame([
            'orders.view' => 'Ver',
            'orders.create' => 'Criar',
            'orders.update' => 'Editar',
            'orders.delete' => 'Excluir',
            'orders.export' => 'Export',
        ], $modules['orders']->permissions());
        $this->assertSame('Usuários', $modules['users']->label());
        $this->assertTrue(AdminPanel::permissionRegistry()->has('roles.delete'));
        $this->assertFalse(AdminPanel::permissionRegistry()->has('orders.archive'));
    }

    public function test_roles_grant_permissions_through_gates(): void
    {
        $user = $this->createUser();
        $this->assertFalse($user->can('orders.view'));

        $user->syncRoles([$this->createRole('Sales', ['orders.view', 'orders.export'])]);

        $this->assertTrue($user->can('orders.view'));
        $this->assertTrue($user->can('orders.export'));
        $this->assertFalse($user->can('orders.delete'));
        $this->assertTrue($user->hasPermission('orders.export'));
        $this->assertTrue($user->hasRole('Sales'));
    }

    public function test_permissions_add_up_across_roles(): void
    {
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Sales', ['orders.view']), $this->createRole('Billing', ['orders.export'])]);

        $this->assertTrue($user->can('orders.view'));
        $this->assertTrue($user->can('orders.export'));
    }

    public function test_super_admins_pass_every_check(): void
    {
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Owner', superAdmin: true)]);

        $this->assertTrue($user->isSuperAdmin());
        $this->assertTrue($user->can('orders.delete'));
        $this->assertTrue($user->can('anything-the-app-defines'));
    }

    public function test_other_gates_still_decide_undeclared_abilities(): void
    {
        $user = $this->createUser();
        $this->app->make(Gate::class)->define('reports.view', fn () => true);

        $this->assertTrue($user->can('reports.view'));
        $this->assertFalse($user->can('orders.view'));
    }

    public function test_permissions_are_cached_and_refreshed_when_roles_change(): void
    {
        $user = $this->createUser();
        $role = $this->createRole('Sales', ['orders.view']);
        $user->syncRoles([$role]);

        $this->assertTrue($user->can('orders.view'));

        DB::enableQueryLog();
        $this->assertTrue($user->can('orders.view'));
        $this->assertFalse($user->can('orders.delete'));
        $this->assertSame([], DB::getQueryLog());

        $role->syncPermissionNames(['orders.delete']);
        $this->assertFalse($user->can('orders.view'));
        $this->assertTrue($user->can('orders.delete'));

        $role->update(['is_super_admin' => true]);
        $this->assertTrue($user->can('orders.view'));

        $role->delete();
        $this->assertFalse($user->fresh()->can('orders.delete'));
    }

    public function test_routes_and_blade_use_the_permissions(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);

        $this->get('/admin/orders')->assertForbidden();
        $this->assertSame('', trim(Blade::render('@can("orders.view") yes @endcan')));

        $user->syncRoles([$this->createRole('Sales', ['orders.view'])]);

        $this->get('/admin/orders')->assertOk();
        $this->assertSame('yes', trim(Blade::render('@can("orders.view") yes @endcan')));
    }

    public function test_menu_shows_the_access_screens_by_permission(): void
    {
        AdminPanel::menu(fn (Menu $menu) => $menu->add(MenuItem::make('Orders')->route('orders.index')->can('orders.view')));
        $user = $this->createUser();
        $this->actingAs($user);

        $this->get('/admin')->assertOk()->assertDontSee('/admin/users')->assertDontSee('/admin/orders');

        $user->syncRoles([$this->createRole('Sales', ['orders.view', 'users.view'])]);

        $this->get('/admin')
            ->assertSee(route('admin-panel.users.index'))
            ->assertSee(route('orders.index'))
            ->assertDontSee(route('admin-panel.roles.index'));
    }
}
