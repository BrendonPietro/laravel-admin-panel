<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Livewire\Security\UserPassword;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use Livewire\Livewire;

/**
 * The same with admin-panel.auth.login = "username" and optional e-mails.
 */
class AccountSecurityWithUsernameTest extends AccountSecurityTest
{
    protected const LOGIN = 'ada';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('admin-panel.auth.login', 'username');
        $app['config']->set('admin-panel.auth.email_optional', true);
    }

    protected function setUp(): void
    {
        parent::setUp();

        (require __DIR__.'/../../database/optional/2026_01_01_000800_add_username_to_users_table.php')->up();
        (require __DIR__.'/../../database/optional/2026_01_01_000900_make_email_optional_on_users_table.php')->up();
    }

    protected function loginField(): string
    {
        return 'username';
    }

    protected function person(array $attributes = []): User
    {
        return parent::person(['username' => 'ada', ...$attributes]);
    }

    public function test_the_link_is_asked_for_with_the_email_too(): void
    {
        $this->person();

        $this->ask(' Ada@Example.com ');
        $this->travel(2)->minutes();
        $this->ask(' ADA ');

        $this->assertCount(2, $this->mails());
    }

    public function test_someone_without_an_email_gets_the_same_answer_and_no_link(): void
    {
        $user = $this->person(['email' => null]);

        $this->get('/admin/forgot-password')->assertSee(__('admin-panel::messages.recovery_without_email'));
        $this->ask()->assertSessionHas('status', __('admin-panel::messages.recovery_answer'));

        $this->assertCount(0, $this->mails());
        $this->assertSame(['outcome' => 'no_email'], $this->last('recovery_requested')->properties);

        // Only a super admin helps, by setting the password.
        $this->actingAs($this->admin());
        Livewire::test(UserPassword::class, ['userKey' => $user->id])
            ->assertDontSeeHtml('wire:click="sendLink"')
            ->call('sendLink')
            ->set('new_password', 'brand-new-horse')->set('new_password_confirmation', 'brand-new-horse')->set('own_password', 'grace-password')
            ->call('save')->assertHasNoErrors();
        $this->assertCount(0, $this->mails());
        $this->assertSame(['via' => 'admin'], $this->last('password_changed')->properties);
    }
}
