<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Livewire\Access\UserForm;
use BrendonPietro\AdminPanel\Livewire\Access\UsersTable;
use BrendonPietro\AdminPanel\Livewire\Profile\TwoFactorAuthentication;
use BrendonPietro\AdminPanel\Livewire\Profile\UpdatePassword;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Password;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

class SecurityEventsAuditTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    /**
     * @return list<string>
     */
    private function events(): array
    {
        return AuditLog::query()->orderBy('id')->pluck('event')->all();
    }

    private function last(string $event): AuditLog
    {
        return AuditLog::query()->where('event', $event)->latest('id')->firstOrFail();
    }

    private function admin(): User
    {
        $admin = $this->createUser(['name' => 'Grace Hopper', 'email' => 'grace@example.com']);
        $admin->syncRoles([$this->createRole('Owner', superAdmin: true)]);

        return $admin;
    }

    public function test_sign_in_and_sign_out_are_logged(): void
    {
        $user = $this->createUser();

        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse']);
        $login = $this->last('login');
        $this->assertSame((string) $user->id, $login->auditable_id);
        $this->assertSame((string) $user->id, $login->user_id);
        $this->assertSame('Ada Lovelace', $login->auditable_label);

        $this->post('/admin/logout');
        $logout = $this->last('logout');
        $this->assertSame(AuditLog::ACTOR_USER, $logout->actor_type);
        $this->assertSame((string) $user->id, $logout->user_id);
    }

    public function test_failed_sign_ins_keep_the_email_but_never_the_password(): void
    {
        $user = $this->createUser();

        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'wrong-horse']);
        $known = $this->last('login_failed');
        $this->assertSame((string) $user->id, $known->auditable_id);
        $this->assertSame(['email' => 'ada@example.com', 'reason' => 'credentials'], $known->properties);
        $this->assertSame(AuditLog::ACTOR_GUEST, $known->actor_type);

        $this->post('/admin/login', ['email' => 'nobody@example.com', 'password' => 'wrong-horse']);
        $unknown = $this->last('login_failed');
        $this->assertNull($unknown->auditable_id);
        $this->assertSame('nobody@example.com', $unknown->auditable_label);

        $this->assertStringNotContainsString('wrong-horse', AuditLog::query()->get()->toJson());
    }

    public function test_inactive_users_signing_in_are_logged_with_the_reason(): void
    {
        $this->app->setLocale('pt_BR');
        $this->createUser(['active' => false]);

        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse']);

        $log = $this->last('login_failed');
        $this->assertSame('inactive', $log->properties['reason']);
        $this->assertNotContains('login', $this->events());

        $this->actingAs($this->admin())->get('/admin/audit/'.$log->id)
            ->assertOk()
            ->assertSee('Falha ao entrar')
            ->assertSee('Usuário inativo')
            ->assertSee('E-mail usado');
    }

    public function test_wrong_two_factor_codes_are_logged(): void
    {
        $user = $this->createUser();
        app(EnableTwoFactorAuthentication::class)($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse']);
        $this->post('/admin/two-factor-challenge', ['code' => '000000']);

        $log = $this->last('login_failed');
        $this->assertSame(['reason' => 'two_factor'], $log->properties);
        $this->assertSame((string) $user->id, $log->auditable_id);
        $this->assertNotContains('login', $this->events());
    }

    public function test_events_of_other_guards_are_ignored(): void
    {
        $user = $this->createUser();

        event(new Login('api', $user, false));
        event(new Failed('api', $user, ['email' => 'ada@example.com']));

        $this->assertSame([], array_values(array_diff($this->events(), ['created'])));
    }

    public function test_password_changes_are_logged_without_the_password(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);

        Livewire::test(UpdatePassword::class)
            ->set('current_password', 'correct-horse')
            ->set('password', 'new-secret-horse')
            ->set('password_confirmation', 'new-secret-horse')
            ->call('save')
            ->assertHasNoErrors();

        $log = $this->last('password_changed');
        $this->assertSame((string) $user->id, $log->auditable_id);
        $this->assertSame((string) $user->id, $log->user_id);
        $this->assertNull($log->old_values);
        $this->assertNull($log->new_values);
        $this->assertNotContains('updated', $this->events());
    }

    public function test_password_resets_are_logged_as_the_user(): void
    {
        $user = $this->createUser();
        $token = Password::broker()->createToken($user);

        $this->post('/admin/reset-password', [
            'token' => $token,
            'email' => 'ada@example.com',
            'password' => 'new-secret-horse',
            'password_confirmation' => 'new-secret-horse',
        ]);

        $log = $this->last('password_changed');
        $this->assertSame(AuditLog::ACTOR_USER, $log->actor_type);
        $this->assertSame((string) $user->id, $log->user_id);
    }

    public function test_two_factor_changes_are_logged(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);

        $component = Livewire::test(TwoFactorAuthentication::class)->call('enable');
        $this->assertNotContains('two_factor_enabled', $this->events());

        $secret = Fortify::currentEncrypter()->decrypt($user->fresh()->two_factor_secret);
        $component->set('code', app(Google2FA::class)->getCurrentOtp($secret))->call('confirm');
        $this->assertSame((string) $user->id, $this->last('two_factor_enabled')->user_id);

        $component->call('askPassword', 'regenerateRecoveryCodes')->set('password', 'correct-horse')->call('confirmPassword');
        $this->last('two_factor_recovery_codes_generated');

        $component->call('askPassword', 'disable')->set('password', 'correct-horse')->call('confirmPassword');
        $this->last('two_factor_disabled');

        $this->assertNotContains('updated', $this->events());
        $this->assertStringNotContainsString($secret, AuditLog::query()->get()->toJson());
    }

    public function test_deactivating_and_reactivating_users_is_logged(): void
    {
        $admin = $this->admin();
        $user = $this->createUser();
        $this->actingAs($admin);

        Livewire::test(UsersTable::class)->call('runAction', 'deactivate', (string) $user->id);
        $deactivated = $this->last('user_deactivated');
        $this->assertSame((string) $user->id, $deactivated->auditable_id);
        $this->assertSame('Grace Hopper', $deactivated->user_name);

        Livewire::test(UserForm::class, ['userKey' => $user->id])->set('active', true)->call('save')->assertHasNoErrors();
        $this->last('user_activated');
    }
}
