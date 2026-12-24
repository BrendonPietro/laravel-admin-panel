<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Auth\AttemptWithUsername;
use BrendonPietro\AdminPanel\Auth\Notifications\ResetPassword;
use BrendonPietro\AdminPanel\Livewire\Access\UserForm;
use BrendonPietro\AdminPanel\Livewire\Access\UsersTable;
use BrendonPietro\AdminPanel\Livewire\Profile\TwoFactorAuthentication;
use BrendonPietro\AdminPanel\Livewire\Profile\UpdateProfileInformation;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;

/**
 * admin-panel.auth.login = "username", with and without optional e-mails.
 * The default mode is covered by the other tests and by LoginModeTest.
 */
class UsernameLoginTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('admin-panel.auth.login', 'username');
        $app['config']->set('admin-panel.auth.email_optional', true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();

        (require __DIR__.'/../../database/optional/2026_01_01_000800_add_username_to_users_table.php')->up();
        (require __DIR__.'/../../database/optional/2026_01_01_000900_make_email_optional_on_users_table.php')->up();
    }

    private function superAdmin(): User
    {
        $user = $this->createUser(['username' => 'ada']);
        $user->syncRoles([$this->createRole('Owner', superAdmin: true)]);

        return $user;
    }

    private function manager(): User
    {
        $user = $this->createUser(['name' => 'Grace Hopper', 'username' => 'grace', 'email' => 'grace@example.com']);
        $user->syncRoles([$this->createRole('Managers', ['users.view', 'users.create', 'users.update'])]);

        return $user;
    }

    private function signInWith(string $username, string $password = 'correct-horse')
    {
        return $this->from('/admin/login')->post('/admin/login', ['username' => $username, 'password' => $password]);
    }

    public function test_the_login_screen_asks_for_the_username(): void
    {
        $this->app->setLocale('pt_BR');

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('Nome de usuário')
            // The fields say it: no sentence repeating them under the title.
            ->assertDontSee('Use seu nome de usuário e senha para continuar.')
            ->assertSee('name="username"', false)
            ->assertSee('autocapitalize="none"', false)
            ->assertDontSee('name="email"', false);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function typedUsernames(): array
    {
        return ['as saved' => ['ada'], 'upper case' => ['ADA'], 'with spaces around' => ['  Ada ']];
    }

    #[DataProvider('typedUsernames')]
    public function test_users_sign_in_with_the_username_in_any_case(string $typed): void
    {
        $user = $this->createUser(['username' => 'ada']);

        $this->signInWith($typed)->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
        $this->get('/admin')->assertOk()->assertSee('Ada Lovelace')->assertDontSee('ada@example.com');
    }

    public function test_the_answer_never_says_whether_the_user_exists(): void
    {
        $this->createUser(['username' => 'ada']);
        $this->createUser(['email' => 'old@example.com']);
        $this->createUser(['username' => 'off', 'email' => 'off@example.com', 'active' => false]);

        foreach (['ada', 'nobody', 'off', 'old@example.com', 'nobody@example.com', '@'] as $username) {
            $this->signInWith($username, 'wrong')
                ->assertRedirect('/admin/login')
                ->assertSessionHasErrors(['username' => 'Incorrect username or password.']);
        }

        // With a username, the e-mail no longer signs in, even with the right password.
        $this->signInWith('ada@example.com')->assertSessionHasErrors(['username' => 'Incorrect username or password.']);
        $this->assertGuest();
    }

    public function test_users_without_a_username_sign_in_with_their_email(): void
    {
        $user = $this->createUser(['email' => 'Old.User@Example.com']);

        $this->signInWith('Old.User@Example.com')->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $this->get('/admin')->assertSee('Old.User@Example.com');
    }

    public function test_missing_fields_are_refused(): void
    {
        $this->from('/admin/login')->post('/admin/login', ['username' => '', 'password' => ''])->assertSessionHasErrors(['username', 'password']);
        $this->from('/admin/login')->post('/admin/login', ['username' => ['ada'], 'password' => 'x'])->assertSessionHasErrors('username');
        $this->from('/admin/login')->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'x'])->assertSessionHasErrors('username');
    }

    public function test_attempts_are_limited_whatever_the_case(): void
    {
        $this->createUser(['username' => 'ada']);

        foreach (['ada', 'Ada', 'aDa', 'adA', 'ADA'] as $username) {
            $this->signInWith($username, 'wrong');
        }

        $this->signInWith('ada')->assertSessionHasErrors('username');
        $this->assertStringStartsWith('Too many attempts.', session('errors')->first('username'));
        $this->assertGuest();
    }

    public function test_attempts_with_an_email_are_limited_too(): void
    {
        $this->createUser(['email' => 'old@example.com']);

        for ($i = 0; $i < 5; $i++) {
            $this->signInWith('old@example.com', 'wrong');
        }

        $this->signInWith('OLD@example.com')->assertSessionHasErrors('username');
        $this->assertStringStartsWith('Too many attempts.', session('errors')->first('username'));
    }

    public function test_inactive_users_cannot_sign_in(): void
    {
        $user = $this->createUser(['username' => 'ada', 'active' => false]);

        $this->signInWith('ada')->assertSessionHasErrors(['username' => 'This account is deactivated. Contact an administrator.']);
        $this->assertGuest();

        $this->actingAs($user);
        $this->get('/admin')->assertRedirect('/admin/login')->assertSessionHasErrors('username');
    }

    public function test_two_factor_authentication_works_with_and_without_a_username(): void
    {
        $secret = (new Google2FA)->generateSecretKey();
        $twoFactor = [
            'two_factor_secret' => Fortify::currentEncrypter()->encrypt($secret),
            'two_factor_recovery_codes' => Fortify::currentEncrypter()->encrypt('[]'),
            'two_factor_confirmed_at' => now(),
        ];
        $named = $this->createUser(['username' => 'ada', ...$twoFactor]);
        $this->createUser(['email' => 'old@example.com', ...$twoFactor]);

        $this->signInWith('old@example.com')->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();
        $this->signInWith('Ada')->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();

        $this->post('/admin/two-factor-challenge', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($named);
    }

    public function test_the_two_factor_qr_code_names_the_login(): void
    {
        $secret = Fortify::currentEncrypter()->encrypt((new Google2FA)->generateSecretKey());
        $named = $this->createUser(['username' => 'ada', 'email' => null, 'two_factor_secret' => $secret]);
        $this->assertStringContainsString('ada', $named->twoFactorQrCodeUrl());

        $old = $this->createUser(['email' => 'old@example.com', 'two_factor_secret' => $secret]);
        $this->actingAs($old);
        Livewire::test(TwoFactorAuthentication::class)->assertSee('<svg', false);
        $this->assertNull($old->username);
    }

    public function test_the_password_is_reset_by_email(): void
    {
        Notification::fake();
        $user = $this->createUser(['username' => 'ada']);
        $this->createUser(['username' => 'grace', 'email' => null]);

        $this->get('/admin/forgot-password')->assertOk()
            ->assertSee('name="email"', false)
            ->assertSee('If your account has no e-mail, ask an administrator for a new password.');
        $this->post('/admin/forgot-password', ['email' => ''])->assertSessionHasErrors('email');
        $this->post('/admin/forgot-password', ['email' => 'grace'])->assertSessionHasErrors('email');
        $this->post('/admin/forgot-password', ['email' => 'ada@example.com'])->assertSessionHasNoErrors();

        Notification::assertSentTimes(ResetPassword::class, 1);
        Notification::assertSentTo($user, function (ResetPassword $notification) {
            $this->post('/admin/reset-password', [
                'token' => $notification->token,
                'email' => 'ada@example.com',
                'password' => 'a-new-password',
                'password_confirmation' => 'a-new-password',
            ])->assertRedirect('/admin/login');

            return true;
        });

        $this->signInWith('ada', 'a-new-password')->assertRedirect('/admin');
    }

    public function test_users_are_created_without_an_email(): void
    {
        $this->actingAs($this->manager());

        $this->get('/admin/users/create')->assertOk()->assertSee('wire:model="username"', false);

        foreach (['Alan', 'joan'] as $username) {
            Livewire::test(UserForm::class)
                ->set('name', 'Alan Turing')
                ->set('username', $username)
                ->set('password', 'secret-password')
                ->set('password_confirmation', 'secret-password')
                ->call('save')
                ->assertHasNoErrors();
        }

        $user = User::where('username', 'alan')->firstOrFail();
        $this->assertNull($user->email);
        $this->assertSame('Alan Turing', $user->name);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidUsernames(): array
    {
        return [
            'missing' => ['', 'required'],
            'taken, in another case' => ['ADA', 'unique'],
            'with a space' => ['ada love', 'regex'],
            'an e-mail' => ['new@example.com', 'regex'],
            'with an accent' => ['joão', 'regex'],
            'starting with a dot' => ['.ada', 'regex'],
            'too short' => ['ab', 'min'],
            'too long' => [str_repeat('a', 51), 'max'],
        ];
    }

    #[DataProvider('invalidUsernames')]
    public function test_invalid_usernames_are_refused(string $username, string $rule): void
    {
        $this->actingAs($this->superAdmin());

        Livewire::test(UserForm::class)
            ->set('name', 'Someone')
            ->set('username', $username)
            ->set('password', 'secret-password')
            ->set('password_confirmation', 'secret-password')
            ->call('save')
            ->assertHasErrors(['username' => $rule]);

        $this->assertSame(1, User::count());
    }

    public function test_only_super_admins_change_the_username_of_others(): void
    {
        $owner = $this->superAdmin();
        $manager = $this->manager();
        $other = $this->createUser(['name' => 'Alan Turing', 'username' => 'alan', 'email' => 'alan@example.com']);

        $this->actingAs($manager);
        Livewire::test(UserForm::class, ['userKey' => $other->id])
            ->assertSet('username', 'alan')
            ->assertSee('Only a super admin or the user can change it.')
            ->set('username', 'hacked')
            ->set('name', 'Alan M. Turing')
            ->call('save')
            ->assertHasNoErrors();
        $this->assertSame(['alan', 'Alan M. Turing'], [$other->fresh()->username, $other->fresh()->name]);

        // Their own is fine.
        Livewire::test(UserForm::class, ['userKey' => $manager->id])->set('username', 'grace.h')->call('save')->assertHasNoErrors();
        $this->assertSame('grace.h', $manager->fresh()->username);

        $this->actingAs($owner);
        Livewire::test(UserForm::class, ['userKey' => $other->id])->set('username', '')->call('save')->assertHasErrors(['username' => 'required']);
        Livewire::test(UserForm::class, ['userKey' => $other->id])->set('username', 'Turing')->set('email', '')->call('save')->assertHasNoErrors();
        $this->assertSame(['turing', null], [$other->fresh()->username, $other->fresh()->email]);
    }

    public function test_users_without_a_username_keep_their_email(): void
    {
        $owner = $this->superAdmin();
        $manager = $this->manager();
        $old = $this->createUser(['name' => 'Old User', 'email' => 'old@example.com']);

        foreach ([$owner, $manager] as $editor) {
            $this->actingAs($editor);
            Livewire::test(UserForm::class, ['userKey' => $old->id])->set('email', '')->call('save')->assertHasErrors(['email' => 'required']);
            Livewire::test(UserForm::class, ['userKey' => $old->id])->set('name', 'Still Old')->call('save')->assertHasNoErrors();
        }

        $this->actingAs($old);
        Livewire::test(UpdateProfileInformation::class)
            ->assertSee('You sign in with your e-mail.')
            ->set('email', '')->call('save')->assertHasErrors(['email' => 'required']);
        $this->assertSame([null, 'old@example.com'], [$old->fresh()->username, $old->fresh()->email]);

        $this->actingAs($owner);
        Livewire::test(UserForm::class, ['userKey' => $old->id])->set('username', 'old')->call('save')->assertHasNoErrors();
        $this->assertSame('old', $old->fresh()->username);
    }

    public function test_users_change_their_username_and_email_on_the_profile(): void
    {
        $user = $this->createUser(['username' => 'ada']);
        $this->createUser(['username' => 'grace', 'email' => null]);
        $this->actingAs($user);

        $this->get('/admin/profile')->assertOk()
            ->assertSee('wire:model="username"', false)
            ->assertSee('<input type="text" name="username" value="ada"', false);

        Livewire::test(UpdateProfileInformation::class)
            ->assertSet('username', 'ada')
            ->set('username', 'GRACE')->call('save')->assertHasErrors(['username' => 'unique'])
            ->set('username', '')->call('save')->assertHasErrors(['username' => 'required'])
            ->set('username', 'Ada.Lovelace')->set('email', '')->call('save')->assertHasNoErrors();

        $this->assertSame(['ada.lovelace', null], [$user->fresh()->username, $user->fresh()->email]);
    }

    public function test_the_email_is_required_unless_it_is_optional(): void
    {
        config(['admin-panel.auth.email_optional' => false]);
        $this->actingAs($this->superAdmin());

        Livewire::test(UserForm::class)->set('username', 'alan')->call('save')->assertHasErrors(['email' => 'required']);
        Livewire::test(UpdateProfileInformation::class)->set('email', '')->call('save')->assertHasErrors(['email' => 'required']);
        $this->get('/admin/forgot-password')->assertDontSee('If your account has no e-mail');
    }

    public function test_users_are_listed_and_found_by_username(): void
    {
        $this->actingAs($this->superAdmin());
        $this->createUser(['name' => 'Alan Turing', 'username' => 'enigma', 'email' => null]);

        Livewire::test(UsersTable::class)
            ->assertSee('Username')
            ->assertSee('enigma')
            ->set('search', 'enigm')
            ->assertSee('Alan Turing')
            ->assertDontSee('ada@example.com');
    }

    public function test_the_audit_log_names_the_username(): void
    {
        $user = $this->createUser(['username' => 'ada']);

        $this->signInWith('ada', 'wrong');
        $this->assertSame(['username' => 'ada', 'reason' => 'username_credentials'], $this->lastFailure());

        $this->signInWith('someone', 'wrong');
        $this->assertSame('someone', AuditLog::query()->where('event', 'login_failed')->latest('id')->first()->auditable_label);

        $this->signInWith('old@example.com', 'wrong');
        $this->assertSame(['email' => 'old@example.com', 'reason' => 'username_credentials'], $this->lastFailure());

        $user->update(['username' => 'Lovelace']);
        $change = AuditLog::query()->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertSame(['username' => 'lovelace'], $change->new_values);
    }

    /**
     * @return array<string, mixed>
     */
    private function lastFailure(): array
    {
        return AuditLog::query()->where('event', 'login_failed')->latest('id')->firstOrFail()->properties;
    }

    public function test_the_commands_take_a_username(): void
    {
        $this->artisan('admin-panel:user', ['--name' => 'Ada', '--username' => 'Ada', '--password' => 'secret-password', '--no-interaction' => true])
            ->expectsOutputToContain('User ada created.')->assertSuccessful();
        $user = User::where('username', 'ada')->firstOrFail();
        $this->assertNull($user->email);
        $this->assertTrue(Hash::check('secret-password', $user->password));

        $this->artisan('admin-panel:user', ['--name' => 'Ada', '--username' => 'ADA', '--password' => 'secret-password', '--no-interaction' => true])->assertFailed();
        $this->artisan('admin-panel:user', ['--name' => 'Ada', '--email' => 'a@example.com', '--password' => 'secret-password', '--no-interaction' => true])->assertFailed();

        $this->artisan('admin-panel:user')
            ->expectsQuestion('Name', 'Grace Hopper')
            ->expectsQuestion('Username', 'Grace')
            ->expectsQuestion('E-mail', '')
            ->expectsQuestion('Password', 'secret-password')
            ->expectsConfirmation('Make this user a super admin (allowed everything)?', 'no')
            ->expectsOutputToContain('User grace created.')
            ->assertSuccessful();
        $this->assertNull(User::where('username', 'grace')->firstOrFail()->email);

        $this->artisan('admin-panel:super-admin', ['email' => 'GRACE'])->expectsOutputToContain('grace now has the Super admin role.')->assertSuccessful();
        $this->artisan('admin-panel:super-admin', ['email' => 'nobody'])->assertFailed();

        $this->createUser(['email' => 'old@example.com']);
        $this->artisan('admin-panel:super-admin', ['email' => 'old@example.com'])->assertSuccessful();
    }

    public function test_usernames_are_unique_in_the_database_and_saved_in_lower_case(): void
    {
        $this->assertSame('ada', $this->createUser(['username' => ' ADA '])->username);
        $this->assertNull($this->createUser(['username' => '', 'email' => 'one@example.com'])->username);
        $this->assertNull($this->createUser(['email' => 'two@example.com'])->username);

        $this->expectException(QueryException::class);
        $this->createUser(['username' => 'Ada', 'email' => 'three@example.com']);
    }

    public function test_the_migrations_roll_back_unless_someone_would_lose_their_login(): void
    {
        $user = $this->createUser(['username' => 'ada', 'email' => null]);
        $email = require __DIR__.'/../../database/optional/2026_01_01_000900_make_email_optional_on_users_table.php';

        try {
            $email->down();
            $this->fail('A user without an e-mail was ignored.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('no e-mail', $e->getMessage());
        }

        $user->update(['email' => 'ada@example.com']);
        $email->down();
        (require __DIR__.'/../../database/optional/2026_01_01_000800_add_username_to_users_table.php')->down();

        $this->assertFalse($user->getConnection()->getSchemaBuilder()->hasColumn('users', 'username'));
    }

    public function test_fortify_uses_the_username(): void
    {
        $this->assertSame('username', Fortify::username());
        $this->assertContains(AttemptWithUsername::class, config('fortify.pipelines.login'));
    }
}
