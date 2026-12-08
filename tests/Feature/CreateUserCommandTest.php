<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Hash;

class CreateUserCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    public function test_user_is_created_from_options(): void
    {
        $this->artisan('admin-panel:user', [
            '--name' => 'Ada Lovelace',
            '--email' => 'ada@example.com',
            '--password' => 'secret-password',
            '--no-interaction' => true,
        ])->expectsOutputToContain('User ada@example.com created.')->assertSuccessful();

        $user = User::where('email', 'ada@example.com')->firstOrFail();
        $this->assertSame('Ada Lovelace', $user->name);
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_missing_or_invalid_options_fail_without_interaction(): void
    {
        $this->createUser();

        $this->artisan('admin-panel:user', [
            '--name' => 'Ada Again',
            '--email' => 'ada@example.com',
            '--password' => 'short',
            '--no-interaction' => true,
        ])->expectsOutputToContain('has already been taken.')->assertFailed();

        $this->artisan('admin-panel:user', ['--email' => 'grace@example.com', '--no-interaction' => true])
            ->assertFailed();

        $this->assertSame(1, User::count());
    }

    public function test_user_is_created_interactively(): void
    {
        $this->artisan('admin-panel:user')
            ->expectsQuestion('Name', 'Grace Hopper')
            ->expectsQuestion('E-mail', 'grace@example.com')
            ->expectsQuestion('Password', 'secret-password')
            ->expectsConfirmation('Make this user a super admin (allowed everything)?', 'yes')
            ->expectsOutputToContain('Super admin grace@example.com created.')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('secret-password', User::where('email', 'grace@example.com')->value('password')));
        $this->assertTrue(User::where('email', 'grace@example.com')->first()->isSuperAdmin());
    }

    public function test_super_admin_option_gives_the_super_admin_role(): void
    {
        $this->artisan('admin-panel:user', [
            '--name' => 'Ada Lovelace',
            '--email' => 'ada@example.com',
            '--password' => 'secret-password',
            '--super-admin' => true,
            '--no-interaction' => true,
        ])->expectsOutputToContain('Super admin ada@example.com created.')->assertSuccessful();

        $user = User::where('email', 'ada@example.com')->firstOrFail();
        $this->assertTrue($user->isSuperAdmin());
        $this->assertSame('Super admin', $user->roles->first()->name);
    }

    public function test_existing_users_are_made_super_admins(): void
    {
        $user = $this->createUser();

        $this->artisan('admin-panel:super-admin', ['email' => 'ada@example.com'])
            ->expectsOutputToContain('ada@example.com now has the Super admin role.')
            ->assertSuccessful();

        $this->assertTrue($user->fresh()->isSuperAdmin());

        $this->artisan('admin-panel:super-admin', ['email' => 'nobody@example.com'])->assertFailed();
    }
}
