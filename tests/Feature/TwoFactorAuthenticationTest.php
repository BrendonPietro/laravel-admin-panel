<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Livewire\Profile\TwoFactorAuthentication;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorAuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    private function userWithTwoFactor(): User
    {
        $user = $this->createUser();
        app(EnableTwoFactorAuthentication::class)($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        return $user->fresh();
    }

    private function currentCode(User $user): string
    {
        return app(Google2FA::class)->getCurrentOtp(Fortify::currentEncrypter()->decrypt($user->two_factor_secret));
    }

    private function login(): TestResponse
    {
        return $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse', 'remember' => '1']);
    }

    // Challenge at sign-in -------------------------------------------------------------

    public function test_users_with_two_factor_are_challenged_after_the_password(): void
    {
        $user = $this->userWithTwoFactor();

        $this->login()->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();
        $this->assertSame($user->id, session('login.id'));

        $this->get('/admin/two-factor-challenge')
            ->assertOk()
            ->assertSee('autocomplete="one-time-code"', false)
            ->assertSee('name="recovery_code"', false)
            ->assertSee('Use a recovery code');
    }

    public function test_users_without_two_factor_are_not_challenged(): void
    {
        $user = $this->createUser();

        $this->login()->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
    }

    public function test_unconfirmed_setup_does_not_challenge(): void
    {
        $user = $this->createUser();
        app(EnableTwoFactorAuthentication::class)($user);

        $this->login()->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
    }

    public function test_valid_code_completes_the_sign_in(): void
    {
        $user = $this->userWithTwoFactor();
        $this->login();

        $this->post('/admin/two-factor-challenge', ['code' => $this->currentCode($user)])
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
    }

    public function test_invalid_code_is_rejected(): void
    {
        $this->userWithTwoFactor();
        $this->login();

        $this->post('/admin/two-factor-challenge', ['code' => '000000'])
            ->assertRedirect('/admin/two-factor-challenge')
            ->assertSessionHasErrors(['code' => 'The code is invalid or has expired.']);

        $this->assertGuest();
    }

    public function test_recovery_code_signs_in_once(): void
    {
        $user = $this->userWithTwoFactor();
        $code = $user->recoveryCodes()[0];
        $this->login();

        $this->post('/admin/two-factor-challenge', ['recovery_code' => $code])->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
        $this->assertNotContains($code, $user->fresh()->recoveryCodes());
        $this->assertCount(8, $user->fresh()->recoveryCodes());
    }

    public function test_invalid_recovery_code_keeps_the_recovery_field_open(): void
    {
        $this->app->setLocale('pt_BR');
        $this->userWithTwoFactor();
        $this->login();

        $this->post('/admin/two-factor-challenge', ['recovery_code' => 'not-a-code'])
            ->assertSessionHasErrors(['recovery_code' => 'Código de recuperação inválido.']);

        $this->get('/admin/two-factor-challenge')->assertSee('recovery: true', false);
        $this->assertGuest();
    }

    public function test_challenge_needs_a_pending_sign_in(): void
    {
        $this->get('/admin/two-factor-challenge')->assertRedirect('/admin/login');
        $this->post('/admin/two-factor-challenge', ['code' => '123456'])->assertRedirect('/admin/login');
    }

    public function test_challenge_is_throttled(): void
    {
        $this->userWithTwoFactor();
        $this->login();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/two-factor-challenge', ['code' => '000000']);
        }

        $this->post('/admin/two-factor-challenge', ['code' => '000000'])
            ->assertRedirect('/admin/two-factor-challenge')
            ->assertSessionHasErrors(['code' => 'Too many attempts. Please wait a minute and try again.']);
    }

    // Profile ----------------------------------------------------------------------

    public function test_two_factor_is_turned_on_with_a_qr_code_and_a_code(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);

        $component = Livewire::test(TwoFactorAuthentication::class)
            ->assertSee('Turn on')
            ->call('enable')
            ->assertSee('<svg', false)
            ->assertSee('QR code to set up the authenticator app');

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);

        $component->set('code', '000000')
            ->call('confirm')
            ->assertHasErrors(['code']);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);

        $component->set('code', $this->currentCode($user))
            ->call('confirm')
            ->assertHasNoErrors()
            ->assertSet('showingRecoveryCodes', true)
            ->assertSee($user->fresh()->recoveryCodes()[0])
            ->assertSee('Turn off')
            ->assertDispatched('toast');

        $this->assertNotNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_setup_can_be_cancelled(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);

        Livewire::test(TwoFactorAuthentication::class)
            ->call('enable')
            ->call('cancel')
            ->assertSee('Turn on');

        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_turning_off_asks_for_the_password(): void
    {
        $user = $this->userWithTwoFactor();
        $this->actingAs($user);

        $component = Livewire::test(TwoFactorAuthentication::class)
            ->call('askPassword', 'disable')
            ->assertDispatched('open-modal', name: 'admin-panel-confirm-password')
            ->set('password', 'wrong')
            ->call('confirmPassword')
            ->assertHasErrors(['password']);

        $this->assertNotNull($user->fresh()->two_factor_secret);

        $component->set('password', 'correct-horse')
            ->call('confirmPassword')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal', name: 'admin-panel-confirm-password')
            ->assertSee('Turn on');

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);
    }

    public function test_recovery_codes_are_shown_and_replaced_after_the_password(): void
    {
        $user = $this->userWithTwoFactor();
        $old = $user->recoveryCodes();
        $this->actingAs($user);

        $component = Livewire::test(TwoFactorAuthentication::class)
            ->assertDontSee($old[0])
            ->call('askPassword', 'showRecoveryCodes')
            ->set('password', 'correct-horse')
            ->call('confirmPassword')
            ->assertSee($old[0]);

        $component->call('askPassword', 'regenerateRecoveryCodes')
            ->set('password', 'correct-horse')
            ->call('confirmPassword')
            ->assertDontSee($old[0]);

        $this->assertNotSame($old, $user->fresh()->recoveryCodes());
    }

    public function test_only_known_actions_can_ask_for_the_password(): void
    {
        $this->actingAs($this->userWithTwoFactor());

        Livewire::test(TwoFactorAuthentication::class)
            ->call('askPassword', 'enable')
            ->assertNotFound();
    }

    public function test_password_confirmation_is_throttled(): void
    {
        $user = $this->userWithTwoFactor();
        $this->actingAs($user);

        $component = Livewire::test(TwoFactorAuthentication::class)->call('askPassword', 'disable');

        for ($i = 0; $i < 5; $i++) {
            $component->set('password', 'wrong')->call('confirmPassword');
        }

        $component->set('password', 'correct-horse')->call('confirmPassword')->assertHasErrors(['password']);
        $this->assertNotNull($user->fresh()->two_factor_secret);
    }

    public function test_profile_shows_the_two_factor_section(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/admin/profile')
            ->assertOk()
            ->assertSee('<title>My profile · Acme Admin</title>', false)
            ->assertSee('Two-factor authentication')
            ->assertSee('Off');
    }
}
