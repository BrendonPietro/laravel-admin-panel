<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Auth\AttemptWithUsername;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Livewire\Access\UserForm;
use BrendonPietro\AdminPanel\Livewire\Profile\UpdateProfileInformation;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;

/**
 * Without choosing a login mode, users sign in with their e-mail and nothing
 * asks for (or needs) the username column.
 */
class LoginModeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
    }

    public function test_the_email_is_the_default(): void
    {
        $this->assertFalse(AdminPanel::signsInWithUsername());
        $this->assertFalse(AdminPanel::emailIsOptional());
        $this->assertSame('email', Fortify::username());
        $this->assertFalse(config('fortify.lowercase_usernames'));
        $this->assertContains(AttemptToAuthenticate::class, config('fortify.pipelines.login'));
        $this->assertNotContains(AttemptWithUsername::class, config('fortify.pipelines.login'));
    }

    public function test_configs_published_before_the_option_keep_the_email(): void
    {
        $auth = config('admin-panel.auth');
        unset($auth['login'], $auth['email_optional']);
        config(['admin-panel.auth' => $auth]);

        $this->assertFalse(AdminPanel::signsInWithUsername());
        $this->get('/admin/login')->assertOk()->assertSee('name="email"', false)->assertDontSee('name="username"', false);
    }

    public function test_an_optional_email_needs_the_username_mode(): void
    {
        config(['admin-panel.auth.email_optional' => true]);
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Owner', superAdmin: true)]);
        $this->actingAs($user);

        Livewire::test(UserForm::class)->assertDontSee('Username')->call('save')->assertHasErrors(['email' => 'required'])->assertHasNoErrors('username');
        Livewire::test(UpdateProfileInformation::class)->assertDontSee('Username')->set('email', '')->call('save')->assertHasErrors(['email' => 'required']);
    }

    public function test_the_screens_work_without_the_username_column(): void
    {
        $this->assertFalse(Schema::hasColumn('users', 'username'));
        $user = $this->createUser();
        $user->syncRoles([$this->createRole('Owner', superAdmin: true)]);
        $this->actingAs($user);

        foreach (['/admin', '/admin/profile', '/admin/users', '/admin/users/create', "/admin/users/{$user->id}/edit"] as $url) {
            $this->get($url)->assertOk()->assertDontSee('wire:model="username"', false);
        }

        Livewire::test(UpdateProfileInformation::class)->set('username', 'ignored')->set('name', 'Ada L.')->call('save')->assertHasNoErrors();
        Livewire::test(UserForm::class, ['userKey' => $user->id])->set('username', 'ignored')->set('name', 'Ada B.')->call('save')->assertHasNoErrors();
        $this->assertSame('Ada B.', $user->fresh()->name);
    }

    public function test_the_username_option_of_the_command_needs_the_username_mode(): void
    {
        $this->artisan('admin-panel:user', [
            '--name' => 'Ada', '--username' => 'ada', '--email' => 'ada@example.com', '--password' => 'secret-password', '--no-interaction' => true,
        ])->expectsOutputToContain('--username only works when')->assertFailed();
    }

    public function test_an_unknown_mode_is_refused(): void
    {
        config(['admin-panel.auth.login' => 'phone']);

        $this->expectException(InvalidArgumentException::class);
        AdminPanel::signsInWithUsername();
    }

    public function test_the_new_columns_have_their_own_publish_tags(): void
    {
        $usual = implode(' ', array_keys(ServiceProvider::pathsToPublish(null, 'admin-panel-migrations')));
        $this->assertStringNotContainsString('optional', $usual);
        $this->assertSame([], glob(__DIR__.'/../../database/migrations/*username*'));

        foreach (['admin-panel-username-migration', 'admin-panel-optional-email-migration'] as $tag) {
            $paths = array_keys(ServiceProvider::pathsToPublish(null, $tag));
            $this->assertCount(1, $paths);
            $this->assertFileExists($paths[0]);
        }
    }
}
