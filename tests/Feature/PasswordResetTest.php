<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Auth\Notifications\ResetPassword;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

class PasswordResetTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    public function test_forgot_password_screen_is_rendered(): void
    {
        $this->get('/admin/forgot-password')
            ->assertOk()
            ->assertSee('action="'.route('admin-panel.password.email').'"', false)
            ->assertSee('Send link')
            ->assertSee(route('admin-panel.login'));
    }

    public function test_reset_link_is_sent_by_email(): void
    {
        Notification::fake();
        $user = $this->createUser();

        $this->from('/admin/forgot-password')
            ->post('/admin/forgot-password', ['email' => 'ada@example.com'])
            ->assertRedirect('/admin/forgot-password')
            ->assertSessionHas('status', 'If there is an account with this e-mail, we have sent it a link to reset the password.');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user) {
            return str_starts_with($notification->resetUrl($user), url('/admin/reset-password/'.$notification->token))
                && str_contains($notification->resetUrl($user), 'email=ada%40example.com');
        });
    }

    public function test_unknown_emails_get_the_same_answer(): void
    {
        Notification::fake();

        $this->post('/admin/forgot-password', ['email' => 'nobody@example.com'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'If there is an account with this e-mail, we have sent it a link to reset the password.');

        Notification::assertNothingSent();
    }

    public function test_status_message_is_shown_on_the_screen(): void
    {
        $this->withSession(['status' => 'Link sent.'])
            ->get('/admin/forgot-password')
            ->assertSee('role="status"', false)
            ->assertSee('Link sent.');
    }

    public function test_reset_email_uses_the_panel_layout_and_is_translated(): void
    {
        $this->app->setLocale('pt_BR');
        $user = $this->createUser();

        $mail = (new ResetPassword('secret-token'))->toMail($user);
        $html = (string) $mail->render();

        $this->assertSame('Acme Admin: redefinição de senha', $mail->subject);
        $this->assertStringContainsString('Olá, Ada Lovelace!', $html);
        $this->assertStringContainsString('Redefinir senha', $html);
        $this->assertStringContainsString('Este link expira em 60 minutos.', $html);
        $this->assertStringContainsString(e(route('admin-panel.password.reset', ['token' => 'secret-token', 'email' => 'ada@example.com'])), $html);
        $this->assertStringContainsString('Acme Admin', $html);
    }

    public function test_reset_screen_is_prefilled_with_the_email(): void
    {
        $this->get('/admin/reset-password/some-token?email=ada@example.com')
            ->assertOk()
            ->assertSee('name="token" value="some-token"', false)
            ->assertSee('value="ada@example.com"', false)
            ->assertSee('autocomplete="new-password"', false);
    }

    public function test_password_is_reset_with_a_valid_token(): void
    {
        $user = $this->createUser();
        $token = Password::broker()->createToken($user);

        $this->post('/admin/reset-password', [
            'token' => $token,
            'email' => 'ada@example.com',
            'password' => 'new-password-123',
            'password_confirmation' => 'new-password-123',
        ])->assertRedirect('/admin/login')
            ->assertSessionHas('status', 'Your password has been reset. You can sign in now.');

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
        $this->assertGuest();
    }

    public function test_invalid_token_is_rejected(): void
    {
        $user = $this->createUser();

        $this->from('/admin/reset-password/bad-token')
            ->post('/admin/reset-password', [
                'token' => 'bad-token',
                'email' => 'ada@example.com',
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])->assertRedirect('/admin/reset-password/bad-token')
            ->assertSessionHasErrors(['email' => 'This password reset link is invalid or has expired. Please ask for a new one.']);

        $this->assertTrue(Hash::check('correct-horse', $user->fresh()->password));
    }

    public function test_new_password_must_be_confirmed(): void
    {
        $user = $this->createUser();
        $token = Password::broker()->createToken($user);

        $this->post('/admin/reset-password', [
            'token' => $token,
            'email' => 'ada@example.com',
            'password' => 'new-password-123',
            'password_confirmation' => 'something-else',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('correct-horse', $user->fresh()->password));
    }
}
