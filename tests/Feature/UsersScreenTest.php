<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Livewire\Access\UserForm;
use BrendonPietro\AdminPanel\Livewire\Access\UsersTable;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

class UsersScreenTest extends TestCase
{
    private Role $superAdmin;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();

        $this->superAdmin = $this->createRole('Owner', superAdmin: true);
        $this->admin = $this->createUser();
        $this->admin->syncRoles([$this->superAdmin]);
    }

    private function manager(array $permissions = ['users.view', 'users.create', 'users.update', 'users.delete']): User
    {
        $user = $this->createUser(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
        $user->syncRoles([$this->createRole('Managers', $permissions)]);

        return $user;
    }

    public function test_users_screen_needs_the_permission(): void
    {
        $this->actingAs($this->createUser(['email' => 'nobody@example.com']));

        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/users/create')->assertForbidden();
        $this->get('/admin/roles')->assertForbidden();
    }

    public function test_users_are_listed_with_their_roles(): void
    {
        $this->app->setLocale('pt_BR');
        $this->actingAs($this->admin);

        $this->get('/admin/users')
            ->assertOk()
            ->assertSee('<title>Usuários · Acme Admin</title>', false)
            ->assertSee('ada@example.com')
            ->assertSee('Owner')
            ->assertSee('Novo usuário')
            ->assertSee('aria-current="page"', false);
    }

    public function test_users_are_created_with_roles(): void
    {
        $this->actingAs($this->admin);
        $sales = $this->createRole('Sales', ['users.view']);

        Livewire::test(UserForm::class)
            ->set('name', 'Grace Hopper')
            ->set('email', 'grace@example.com')
            ->set('password', 'secret-password')
            ->set('password_confirmation', 'secret-password')
            ->set('roles', [(string) $sales->id])
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin-panel.users.index'));

        $user = User::where('email', 'grace@example.com')->firstOrFail();
        $this->assertTrue(Hash::check('secret-password', $user->password));
        $this->assertTrue($user->hasRole('Sales'));
        $this->assertTrue($user->can('users.view'));
    }

    public function test_new_users_need_a_password_and_a_unique_email(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(UserForm::class)
            ->set('name', 'Ada Again')
            ->set('email', 'ada@example.com')
            ->call('save')
            ->assertHasErrors(['email' => 'unique', 'password' => 'required']);
    }

    public function test_editing_keeps_the_password_when_left_blank(): void
    {
        $this->actingAs($this->admin);
        $user = $this->createUser(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);

        $this->get(route('admin-panel.users.edit', $user->id))->assertOk()->assertSee('Edit user');

        Livewire::test(UserForm::class, ['userKey' => $user->id])
            ->assertSet('name', 'Grace Hopper')
            ->set('name', 'Grace B. Hopper')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Grace B. Hopper', $user->fresh()->name);
        $this->assertTrue(Hash::check('correct-horse', $user->fresh()->password));
    }

    public function test_only_super_admins_give_super_admin_roles(): void
    {
        $manager = $this->manager();
        $this->actingAs($manager);
        $other = $this->createUser(['name' => 'Alan Turing', 'email' => 'alan@example.com']);

        Livewire::test(UserForm::class, ['userKey' => $other->id])
            ->assertDontSee('Owner')
            ->set('roles', [(string) $this->superAdmin->id])
            ->call('save')
            ->assertHasErrors(['roles.0']);

        $this->assertFalse($other->fresh()->isSuperAdmin());
    }

    public function test_only_super_admins_edit_super_admins(): void
    {
        $this->actingAs($this->manager());

        $this->get(route('admin-panel.users.edit', $this->admin->id))->assertForbidden();

        Livewire::test(UsersTable::class)
            ->assertSee('ada@example.com')
            ->call('runAction', 'delete', (string) $this->admin->id)
            ->assertForbidden();
    }

    public function test_the_last_super_admin_keeps_the_role(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(UserForm::class, ['userKey' => $this->admin->id])
            ->set('roles', [])
            ->call('save')
            ->assertHasErrors(['roles']);

        $this->assertTrue($this->admin->fresh()->isSuperAdmin());
    }

    public function test_users_are_deleted_but_not_themselves(): void
    {
        $this->actingAs($this->admin);
        $other = $this->createUser(['name' => 'Alan Turing', 'email' => 'alan@example.com']);

        Livewire::test(UsersTable::class)
            ->call('runAction', 'delete', (string) $other->id)
            ->assertDispatched('toast', type: 'success', message: 'User deleted.');

        $this->assertNull($other->fresh());

        Livewire::test(UsersTable::class)
            ->call('runAction', 'delete', (string) $this->admin->id)
            ->assertForbidden();
    }

    public function test_users_are_filtered_by_role(): void
    {
        $this->actingAs($this->admin);
        $this->manager();

        Livewire::test(UsersTable::class)
            ->set('filters.role', (string) $this->superAdmin->id)
            ->assertSee('ada@example.com')
            ->assertDontSee('grace@example.com');
    }
}
