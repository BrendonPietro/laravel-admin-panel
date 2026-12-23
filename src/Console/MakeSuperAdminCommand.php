<?php

namespace BrendonPietro\AdminPanel\Console;

use BrendonPietro\AdminPanel\Access\SuperAdmins;
use BrendonPietro\AdminPanel\Auth\Usernames;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Models\Role;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Gives an existing user the super admin role:
 *
 *     php artisan admin-panel:super-admin ada@example.com
 *     php artisan admin-panel:super-admin ada   (when users sign in with a username)
 */
#[AsCommand(name: 'admin-panel:super-admin')]
class MakeSuperAdminCommand extends Command
{
    protected $signature = 'admin-panel:super-admin {email : The e-mail (or username, when users sign in with it) of an existing user}';

    protected $description = 'Give an existing user the super admin role of the admin panel';

    public function handle(): int
    {
        $model = Role::userModel();
        $login = (string) $this->argument('email');
        $withUsername = AdminPanel::signsInWithUsername();
        $user = $withUsername && ! str_contains($login, '@')
            ? $model::query()->where('username', Usernames::normalize($login) ?? '')->first()
            : $model::query()->where('email', $login)->first();

        if ($user === null || ! method_exists($user, 'syncRoles')) {
            $this->components->error(__($withUsername ? 'admin-panel::messages.user_not_found_username' : 'admin-panel::messages.user_not_found', ['email' => $login]));

            return self::FAILURE;
        }

        $role = SuperAdmins::role();
        $user->syncRoles($user->roles()->pluck('roles.id')->push($role->getKey())->unique());

        $this->components->info(__('admin-panel::messages.super_admin_granted', ['email' => AdminPanel::loginName($user), 'role' => $role->name]));

        return self::SUCCESS;
    }
}
