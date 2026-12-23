<?php

namespace BrendonPietro\AdminPanel\Console;

use BrendonPietro\AdminPanel\Access\SuperAdmins;
use BrendonPietro\AdminPanel\Auth\Usernames;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * Creates a user who can sign in to the panel (e.g. the first one):
 *
 *     php artisan admin-panel:user
 *     php artisan admin-panel:user --name="Ada Lovelace" --email=ada@example.com --password=secret-password --super-admin
 *
 * When users sign in with a username (admin-panel.auth.login), add --username=ada.
 */
#[AsCommand(name: 'admin-panel:user')]
class CreateUserCommand extends Command
{
    protected $signature = 'admin-panel:user
        {--name= : The user\'s name}
        {--username= : The username used to sign in, when users sign in with one}
        {--email= : The e-mail used to sign in, or to reset the password when users sign in with a username}
        {--password= : The password (asked for when omitted)}
        {--super-admin : Give the user the super admin role (allowed everything)}';

    protected $description = 'Create a user who can sign in to the admin panel';

    public function handle(): int
    {
        $model = $this->userModel();
        $interactive = $this->input->isInteractive();
        $withUsername = AdminPanel::signsInWithUsername();

        if (! $withUsername && $this->option('username') !== null) {
            $this->components->error(__('admin-panel::messages.username_not_used'));

            return self::FAILURE;
        }

        $input = [
            'name' => $this->option('name') ?? ($interactive ? text(
                label: __('admin-panel::messages.profile_name'),
                required: true,
            ) : null),
            ...($withUsername ? ['username' => Usernames::normalize($this->option('username') ?? ($interactive ? text(
                label: __('admin-panel::messages.auth_username'),
                required: true,
                validate: fn (string $value) => $this->firstError(['username' => Usernames::normalize($value)], $model, 'username'),
                hint: __('admin-panel::messages.username_hint'),
            ) : null))] : []),
            'email' => $this->option('email') ?? ($interactive ? text(
                label: __('admin-panel::messages.auth_email'),
                required: ! AdminPanel::emailIsOptional(),
                validate: fn (string $value) => $this->firstError(['email' => $value], $model, 'email'),
            ) : null),
            'password' => $this->option('password') ?? ($interactive ? password(
                label: __('admin-panel::messages.auth_password'),
                required: true,
                validate: fn (string $value) => $this->firstError(['password' => $value], $model, 'password'),
            ) : null),
        ];

        if ($withUsername && $input['email'] === '') {
            $input['email'] = null;
        }

        $validator = Validator::make($input, $this->rules($model), Usernames::messages(), [
            'name' => __('admin-panel::messages.profile_name'),
            'username' => __('admin-panel::messages.auth_username'),
            'email' => __('admin-panel::messages.auth_email'),
            'password' => __('admin-panel::messages.auth_password'),
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->components->error($error);
            }

            return self::FAILURE;
        }

        // The first user is usually the one who manages the others.
        $superAdmin = $this->option('super-admin') || ($interactive && confirm(
            label: __('admin-panel::messages.super_admin_question'),
            default: SuperAdmins::userKeys()->isEmpty(),
        ));

        $user = new $model;
        $user->forceFill([
            'name' => $input['name'],
            ...($withUsername ? ['username' => $input['username']] : []),
            'email' => $input['email'],
            'password' => Hash::make($input['password']),
        ])->save();

        if ($superAdmin && method_exists($user, 'syncRoles')) {
            $user->syncRoles([SuperAdmins::role()]);
        }

        $this->components->info(__($superAdmin ? 'admin-panel::messages.super_admin_created' : 'admin-panel::messages.user_created', ['email' => AdminPanel::loginName($user)]));

        return self::SUCCESS;
    }

    /**
     * @param  class-string<Model>  $model
     * @return array<string, array<int, mixed>>
     */
    protected function rules(string $model): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            ...(AdminPanel::signsInWithUsername() ? ['username' => Usernames::rules($model)] : []),
            'email' => [AdminPanel::emailIsOptional() ? 'nullable' : 'required', 'string', 'email', 'max:255', Rule::unique($model, 'email')],
            'password' => ['required', 'string', Password::defaults()],
        ];
    }

    /**
     * @param  array<string, string>  $input
     * @param  class-string<Model>  $model
     */
    protected function firstError(array $input, string $model, string $field): ?string
    {
        $validator = Validator::make($input, [$field => $this->rules($model)[$field]], Usernames::messages(), [
            'username' => __('admin-panel::messages.auth_username'),
            'email' => __('admin-panel::messages.auth_email'),
            'password' => __('admin-panel::messages.auth_password'),
        ]);

        return $validator->errors()->first($field) ?: null;
    }

    /**
     * The user model of the panel's guard.
     *
     * @return class-string<Model>
     */
    protected function userModel(): string
    {
        $guard = config('admin-panel.auth.guard');
        $provider = config("auth.guards.{$guard}.provider");
        $model = config("auth.providers.{$provider}.model");

        if (! is_string($model) || ! is_subclass_of($model, Model::class)) {
            throw new RuntimeException("The [{$guard}] guard does not use an Eloquent user model.");
        }

        return $model;
    }
}
