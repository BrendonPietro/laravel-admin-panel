<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Livewire\Profile\UpdatePassword;
use BrendonPietro\AdminPanel\Livewire\Profile\UpdateProfileInformation;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

class ProfileTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    public function test_a_locked_profile_can_be_neither_opened_nor_changed(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);
        $this->get('/admin')->assertOk()->assertSee('/admin/profile', false);

        $locked = new class extends User
        {
            protected $table = 'users';

            public function canEditProfile(): bool
            {
                return false;
            }
        };
        $this->actingAs($locked->newQuery()->findOrFail($user->id));

        $this->get('/admin')->assertOk()->assertDontSee('/admin/profile', false);
        $this->get('/admin/profile')->assertForbidden();
        Livewire::test(UpdatePassword::class)->assertForbidden();
        Livewire::test(UpdateProfileInformation::class)->assertForbidden();
    }

    public function test_the_standing_notices_show_where_they_belong(): void
    {
        config(['admin-panel.notice' => 'Nothing here is real.', 'admin-panel.sign_in_notice' => 'Come in and look around.']);

        $this->get('/admin/login')->assertOk()->assertSee('Come in and look around.')->assertDontSee('Nothing here is real.');
        $this->actingAs($this->createUser())->get('/admin')->assertOk()->assertSee('Nothing here is real.');
    }

    public function test_profile_page_has_the_profile_and_password_forms(): void
    {
        $this->app->setLocale('pt_BR');
        $this->actingAs($this->createUser());

        $this->get('/admin/profile')
            ->assertOk()
            ->assertSee('<title>Meu perfil · Acme Admin</title>', false)
            ->assertSee('wire:model="name"', false)
            ->assertSee('Senha atual')
            ->assertSee('Verificação em duas etapas');
    }

    public function test_name_and_email_are_updated(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);

        Livewire::test(UpdateProfileInformation::class)
            ->assertSet('name', 'Ada Lovelace')
            ->assertSet('email', 'ada@example.com')
            ->set('name', 'Ada King')
            ->set('email', 'ada.king@example.com')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('toast', type: 'success', message: 'Profile saved.');

        $this->assertSame('Ada King', $user->fresh()->name);
        $this->assertSame('ada.king@example.com', $user->fresh()->email);
    }

    public function test_email_must_be_valid_and_unique(): void
    {
        $this->createUser(['email' => 'grace@example.com', 'name' => 'Grace Hopper']);
        $this->actingAs($this->createUser());

        Livewire::test(UpdateProfileInformation::class)
            ->set('email', 'grace@example.com')
            ->call('save')
            ->assertHasErrors(['email' => 'unique'])
            ->set('email', 'not-an-email')
            ->call('save')
            ->assertHasErrors(['email' => 'email'])
            ->set('email', 'ada@example.com')
            ->set('name', '')
            ->call('save')
            ->assertHasErrors(['name' => 'required']);
    }

    public function test_password_is_changed_with_the_current_password(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);

        Livewire::test(UpdatePassword::class)
            ->set('current_password', 'wrong')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('save')
            ->assertHasErrors(['current_password']);

        $this->assertTrue(Hash::check('correct-horse', $user->fresh()->password));

        Livewire::test(UpdatePassword::class)
            ->set('current_password', 'correct-horse')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'new-password-123')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('current_password', '')
            ->assertSet('password', '')
            ->assertDispatched('toast', type: 'success', message: 'Password changed.');

        $this->assertTrue(Hash::check('new-password-123', $user->fresh()->password));
    }

    public function test_new_password_must_be_confirmed(): void
    {
        $this->actingAs($this->createUser());

        Livewire::test(UpdatePassword::class)
            ->set('current_password', 'correct-horse')
            ->set('password', 'new-password-123')
            ->set('password_confirmation', 'different')
            ->call('save')
            ->assertHasErrors(['password' => 'confirmed']);
    }

    public function test_profile_components_need_a_signed_in_user(): void
    {
        Livewire::test(UpdateProfileInformation::class)->assertForbidden();
        Livewire::test(UpdatePassword::class)->call('save')->assertForbidden();
    }
}
