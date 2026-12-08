<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tests\TestCase;

class CustomGuardTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('auth.guards.admin', ['driver' => 'session', 'provider' => 'users']);
        $app['config']->set('admin-panel.auth.guard', 'admin');
        $app['config']->set('admin-panel.path', 'backoffice');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    public function test_panel_uses_the_configured_guard_and_prefix(): void
    {
        $user = $this->createUser();

        $this->assertSame('admin', config('fortify.guard'));
        $this->assertSame(url('/backoffice/login'), route('admin-panel.login'));

        // Signed in to the app's default guard only: still a guest for the panel.
        $this->actingAs($user, 'web')->get('/backoffice')->assertRedirect('/backoffice/login');

        $this->post('/backoffice/login', ['email' => 'ada@example.com', 'password' => 'correct-horse'])
            ->assertRedirect('/backoffice');

        $this->assertAuthenticatedAs($user, 'admin');
        $this->get('/backoffice')->assertOk();
    }
}
