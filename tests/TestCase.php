<?php

namespace BrendonPietro\AdminPanel\Tests;

use BrendonPietro\AdminPanel\AdminPanelServiceProvider;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Laravel\Fortify\FortifyServiceProvider;
use Livewire\LivewireServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        // Views are rendered without compiled assets.
        $this->withoutVite();
    }

    protected function getPackageProviders($app): array
    {
        return [
            LivewireServiceProvider::class,
            FortifyServiceProvider::class,
            AdminPanelServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('a', 32)));
        $app['config']->set('admin-panel.brand.name', 'Acme Admin');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('cache.default', 'array');
    }

    /**
     * Creates the users table (with the two-factor and active columns) and the access, audit log and settings tables of the package migrations.
     */
    protected function createUsersTable(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->rememberToken();
            $table->timestamps();
        });

        (require __DIR__.'/../database/migrations/2026_01_01_000000_add_two_factor_columns_to_users_table.php')->up();

        (require __DIR__.'/../database/migrations/2026_01_01_000100_create_access_tables.php')->up();

        (require __DIR__.'/../database/migrations/2026_01_01_000200_add_active_column_to_users_table.php')->up();

        (require __DIR__.'/../database/migrations/2026_01_01_000300_create_audit_logs_table.php')->up();

        (require __DIR__.'/../database/migrations/2026_01_01_000400_create_settings_table.php')->up();

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function createUser(array $attributes = []): User
    {
        return User::forceCreate([
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'password' => Hash::make('correct-horse'),
            ...$attributes,
        ]);
    }

    /**
     * A user signed in to the panel, without touching the database.
     */
    protected function signIn(?User $user = null): User
    {
        $user ??= new User(['name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

        $this->actingAs($user);

        return $user;
    }

    /**
     * Creates a role with the given permissions.
     *
     * @param  list<string>  $permissions
     */
    protected function createRole(string $name, array $permissions = [], bool $superAdmin = false): Role
    {
        $role = Role::query()->create(['name' => $name, 'is_super_admin' => $superAdmin]);
        $role->syncPermissionNames($permissions);

        return $role;
    }
}
