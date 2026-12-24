<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Testing\TestResponse;

class SessionRenewalTest extends TestCase
{
    private const PAGE = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    private function renew(): TestResponse
    {
        return $this->get('/admin/session', self::PAGE);
    }

    private function signInWithRememberMe(): TestResponse
    {
        $this->createUser();

        return $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse', 'remember' => '1'])->assertRedirect();
    }

    public function test_a_signed_in_page_gets_the_token_of_its_session(): void
    {
        $this->actingAs($this->createUser());

        $response = $this->renew()->assertOk();

        $this->assertSame(session()->token(), $response->json('token'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_a_guest_is_refused_without_a_redirect(): void
    {
        $this->renew()->assertUnauthorized()->assertHeaderMissing('Location');
    }

    public function test_renewing_is_not_remembered_as_the_previous_page(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/admin')->assertOk();
        $this->renew()->assertOk();

        $this->assertSame(url('/admin'), session()->previousUrl());
    }

    public function test_remember_me_signs_in_again_once_the_session_is_gone(): void
    {
        $cookie = Auth::guard('web')->getRecallerName();
        $remember = $this->signInWithRememberMe()->getCookie($cookie)->getValue();

        // The session is over: only the "remember me" cookie is left.
        $this->flushSession();
        Auth::forgetGuards();

        $this->withCookie($cookie, $remember)->withCredentials()->get('/admin/session', self::PAGE)->assertOk();
        $this->assertTrue(Auth::check());
    }

    public function test_a_deactivated_user_is_not_kept_in(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);
        $this->renew()->assertOk();

        $user->forceFill(['active' => false])->save();

        $this->renew()->assertUnauthorized();
        $this->assertFalse(Auth::check());
    }

    public function test_the_page_says_where_and_how_often_to_renew(): void
    {
        $this->actingAs($this->createUser());
        config(['session.lifetime' => 720]);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('<meta name="ap-session" content="'.route('admin-panel.session').'" data-login="'.route('admin-panel.login').'" data-logout="'.route('admin-panel.logout').'" data-every="600">', false);

        config(['session.lifetime' => 10]);

        $this->get('/admin')->assertSee('data-every="300"', false);

        Auth::forgetUser();

        $this->get('/admin/login')->assertDontSee('ap-session', false);
    }
}
