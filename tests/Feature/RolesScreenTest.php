<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Access\PermissionRegistry;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Livewire\Access\RoleForm;
use BrendonPietro\AdminPanel\Livewire\Access\RolesTable;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Livewire\Livewire;

class RolesScreenTest extends TestCase
{
    private Role $superAdmin;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();

        AdminPanel::permissions(fn (PermissionRegistry $permissions) => $permissions
            ->module('orders', 'Orders')->crud()->action('export', 'Export'));

        $this->superAdmin = $this->createRole('Owner', superAdmin: true);
        $this->admin = $this->createUser();
        $this->admin->syncRoles([$this->superAdmin]);
    }

    public function test_roles_are_listed(): void
    {
        $this->app->setLocale('pt_BR');
        $this->actingAs($this->admin);
        $this->createRole('Sales', ['orders.view', 'orders.create']);

        $this->get('/admin/roles')
            ->assertOk()
            ->assertSee('<title>Perfis · Acme Admin</title>', false)
            ->assertSee('Owner')
            ->assertSee('Sales')
            ->assertSee('Todas')
            ->assertSee('Novo perfil');
    }

    public function test_permission_matrix_lists_modules_and_actions(): void
    {
        $this->actingAs($this->admin);

        $this->get('/admin/roles/create')
            ->assertOk()
            ->assertSee('Orders')
            ->assertSee('Export')
            ->assertSee('value="orders.view"', false)
            ->assertSee('value="users.delete"', false)
            ->assertSee('aria-label="View · Orders"', false);
    }

    public function test_roles_are_created_with_permissions(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(RoleForm::class)
            ->set('name', 'Sales')
            ->set('description', 'Takes orders')
            ->set('permissions', ['orders.view', 'orders.export'])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin-panel.roles.index'));

        $role = Role::where('name', 'Sales')->firstOrFail();
        $this->assertSame(['orders.export', 'orders.view'], $role->permissionNames());
        $this->assertFalse($role->is_super_admin);
    }

    public function test_module_permissions_are_selected_at_once(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(RoleForm::class)
            ->set('permissions', ['users.view'])
            ->call('toggleModule', 'orders')
            ->assertSet('permissions', ['users.view', 'orders.view', 'orders.create', 'orders.update', 'orders.delete', 'orders.export'])
            ->call('toggleModule', 'orders')
            ->assertSet('permissions', ['users.view']);
    }

    public function test_unknown_permissions_are_rejected(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(RoleForm::class)
            ->set('name', 'Sales')
            ->set('permissions', ['orders.view', 'orders.archive'])
            ->call('save')
            ->assertHasErrors(['permissions.1']);
    }

    public function test_editing_a_role_changes_what_its_users_can_do(): void
    {
        $this->actingAs($this->admin);
        $role = $this->createRole('Sales', ['orders.view']);
        $user = $this->createUser(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
        $user->syncRoles([$role]);
        $this->assertFalse($user->can('orders.export'));

        Livewire::test(RoleForm::class, ['roleId' => $role->id])
            ->assertSet('permissions', ['orders.view'])
            ->set('permissions', ['orders.view', 'orders.export'])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue($user->can('orders.export'));
    }

    public function test_only_super_admins_manage_super_admin_roles(): void
    {
        $manager = $this->createUser(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
        $manager->syncRoles([$this->createRole('Managers', ['roles.view', 'roles.create', 'roles.update', 'roles.delete'])]);
        $this->actingAs($manager);

        $this->get(route('admin-panel.roles.edit', $this->superAdmin))->assertForbidden();

        Livewire::test(RoleForm::class)
            ->assertDontSee('Allowed everything, including permissions added later.')
            ->set('name', 'Sneaky')
            ->set('is_super_admin', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse(Role::where('name', 'Sneaky')->firstOrFail()->is_super_admin);

        Livewire::test(RolesTable::class)
            ->call('runAction', 'delete', (string) $this->superAdmin->id)
            ->assertForbidden();
    }

    public function test_the_last_super_admin_role_cannot_be_removed(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(RoleForm::class, ['roleId' => $this->superAdmin->id])
            ->set('is_super_admin', false)
            ->call('save')
            ->assertHasErrors(['is_super_admin']);

        Livewire::test(RolesTable::class)
            ->call('runAction', 'delete', (string) $this->superAdmin->id)
            ->assertDispatched('toast', type: 'error');

        $this->assertTrue($this->superAdmin->fresh()->is_super_admin);
    }

    public function test_roles_are_deleted(): void
    {
        $this->actingAs($this->admin);
        $role = $this->createRole('Sales', ['orders.view']);

        Livewire::test(RolesTable::class)
            ->call('runAction', 'delete', (string) $role->id)
            ->assertDispatched('toast', type: 'success', message: 'Role deleted.');

        $this->assertNull($role->fresh());
    }
}
