<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;

class TwoFactorDisabledTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('admin-panel.auth.two_factor.enabled', false);
        $app['config']->set('admin-panel.auth.two_factor.required', true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    public function test_two_factor_can_be_turned_off_for_the_whole_panel(): void
    {
        $user = $this->createUser();
        app(EnableTwoFactorAuthentication::class)($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        $this->assertFalse(Route::has('admin-panel.two-factor.login'));

        // Not challenged, and "required" has no effect.
        $this->post('/admin/login', ['email' => 'ada@example.com', 'password' => 'correct-horse'])
            ->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);

        $this->get('/admin/profile')
            ->assertOk()
            ->assertDontSee('Two-factor authentication');
    }
}
