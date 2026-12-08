<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Auth;

class AuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    protected function defineRoutes($router): void
    {
        // An app page inside the panel.
        $router->middleware('admin-panel')->get('/admin/orders', fn () => 'orders')->name('orders.index');
    }

    public function test_guests_are_sent_to_the_login_screen(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/profile')->assertRedirect('/admin/login');
        $this->get('/admin/orders')->assertRedirect('/admin/login');
        $this->getJson('/admin/orders')->assertUnauthorized();
        $this->post('/admin/logout')->assertRedirect('/admin/login');
    }

    public function test_login_screen_is_rendered(): void
    {
        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('<title>Sign in · Acme Admin</title>', false)
            ->assertSee('action="'.route('admin-panel.login.store').'"', false)
            ->assertSee('name="email"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('name="remember"', false)
            ->assertSee(route('admin-panel.password.request'))
            ->assertDontSee('ap-sidebar');
    }

    public function test_login_screen_is_translated(): void
    {
        $this->app->setLocale('pt_BR');

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('<html lang="pt-BR">', false)
            ->assertSee('Lembrar de mim')
            ->assertSee('Esqueceu a senha?');
    }

    public function test_users_sign_in_with_email_and_password(): void
    {
        $user = $this->createUser();

        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse'])
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
        $this->get('/admin')->assertOk()->assertSee('Ada Lovelace');
    }

    public function test_users_go_back_to_the_page_they_asked_for(): void
    {
        $this->createUser();

        $this->get('/admin/orders')->assertRedirect('/admin/login');

        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse'])
            ->assertRedirect('/admin/orders');
    }

    public function test_home_after_login_is_configurable(): void
    {
        config(['admin-panel.auth.home' => '/admin/orders']);
        $this->createUser();

        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse'])
            ->assertRedirect('/admin/orders');
    }

    public function test_remember_me_sets_the_remember_cookie(): void
    {
        $this->createUser();

        $response = $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse', 'remember' => '1']);

        $response->assertCookie(Auth::guard('web')->getRecallerName());
    }

    public function test_wrong_credentials_are_rejected(): void
    {
        $this->createUser();

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'wrong'])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors(['email' => 'Incorrect e-mail or password.']);

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'nobody@example.com', 'password' => 'correct-horse'])
            ->assertSessionHasErrors(['email' => 'Incorrect e-mail or password.']);

        $this->assertGuest();
    }

    public function test_error_messages_are_translated(): void
    {
        $this->app->setLocale('pt_BR');
        $this->createUser();

        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'E-mail ou senha incorretos.']);
    }

    public function test_login_is_blocked_after_too_many_attempts(): void
    {
        $this->createUser();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'wrong']);
        }

        // Even the right password is refused while blocked.
        $response = $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse']);

        $response->assertSessionHasErrors('email');
        $this->assertMatchesRegularExpression('/^Too many attempts\. Please try again in \d+ seconds?\.$/', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_signed_in_users_skip_the_login_screen(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/admin/login')->assertRedirect('/admin');
        $this->get('/admin/forgot-password')->assertRedirect('/admin');
    }

    public function test_users_sign_out_from_the_user_menu(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/admin')
            ->assertSee('action="'.route('admin-panel.logout').'"', false)
            ->assertSee('href="'.route('admin-panel.profile').'"', false)
            ->assertSee('Sign out')
            ->assertSee('aria-controls="ap-user-menu"', false);

        $this->post('/admin/logout')->assertRedirect('/admin/login');

        $this->assertGuest();
    }

    public function test_inactive_users_cannot_sign_in(): void
    {
        $this->app->setLocale('pt_BR');
        $this->createUser(['active' => false]);

        $this->from('/admin/login')
            ->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse'])
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors(['email' => 'Esta conta está desativada. Fale com um administrador.']);

        $this->assertGuest();
    }

    public function test_inactive_users_with_a_wrong_password_get_the_usual_message(): void
    {
        $this->createUser(['active' => false]);

        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'wrong'])
            ->assertSessionHasErrors(['email' => 'Incorrect e-mail or password.']);
    }

    public function test_users_deactivated_while_signed_in_are_signed_out(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);

        $this->get('/admin/orders')->assertOk();

        $user->forceFill(['active' => false])->save();

        $this->get('/admin/orders')
            ->assertRedirect('/admin/login')
            ->assertSessionHasErrors(['email' => 'This account is deactivated. Contact an administrator.']);

        $this->assertGuest();
    }
}
