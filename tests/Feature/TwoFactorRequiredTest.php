<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Livewire\Profile\TwoFactorAuthentication;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Livewire\Livewire;

class TwoFactorRequiredTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('admin-panel.auth.two_factor.required', true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    public function test_users_without_two_factor_are_sent_to_their_profile(): void
    {
        $this->actingAs($this->createUser());

        $this->get('/admin')->assertRedirect('/admin/profile');

        $this->get('/admin/profile')
            ->assertOk()
            ->assertSee('Two-factor authentication is required. Turn it on to keep using the panel.');

        $this->post('/admin/logout')->assertRedirect('/admin/login');
    }

    public function test_users_with_two_factor_use_the_panel_but_cannot_turn_it_off(): void
    {
        $user = $this->createUser();
        app(EnableTwoFactorAuthentication::class)($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $this->actingAs($user->fresh());

        $this->get('/admin')->assertOk();

        Livewire::test(TwoFactorAuthentication::class)
            ->assertDontSee('Turn off')
            ->call('askPassword', 'disable')
            ->set('password', 'correct-horse')
            ->call('confirmPassword')
            ->assertForbidden();

        $this->assertNotNull($user->fresh()->two_factor_secret);
    }
}
