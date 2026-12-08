<?php

namespace BrendonPietro\AdminPanel\Console;

use BrendonPietro\AdminPanel\Access\SuperAdmins;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Gives an existing user the super admin role:
 *
 *     php artisan admin-panel:super-admin ada@example.com
 */
#[AsCommand(name: 'admin-panel:super-admin')]
class MakeSuperAdminCommand extends Command
{
    protected $signature = 'admin-panel:super-admin {email : The e-mail of an existing user}';

    protected $description = 'Give an existing user the super admin role of the admin panel';

    public function handle(): int
    {
        $model = Role::userModel();
        $user = $model::query()->where('email', $this->argument('email'))->first();

        if ($user === null || ! method_exists($user, 'syncRoles')) {
            $this->components->error(__('admin-panel::messages.user_not_found', ['email' => $this->argument('email')]));

            return self::FAILURE;
        }

        $role = SuperAdmins::role();
        $user->roles()->syncWithoutDetaching([$role->getKey()]);
        $user->syncRoles($user->roles()->pluck('roles.id'));

        $this->components->info(__('admin-panel::messages.super_admin_granted', ['email' => $user->email, 'role' => $role->name]));

        return self::SUCCESS;
    }
}
