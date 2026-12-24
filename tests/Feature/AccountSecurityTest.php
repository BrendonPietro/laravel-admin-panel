<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Auth\Jobs\SendRecoveryLink;
use BrendonPietro\AdminPanel\Auth\Recovery\RecoveryLink;
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Livewire\Access\UserForm;
use BrendonPietro\AdminPanel\Livewire\Audit\AuditLogsTable;
use BrendonPietro\AdminPanel\Livewire\Profile\UpdatePassword;
use BrendonPietro\AdminPanel\Livewire\Security\SecurityLogTable;
use BrendonPietro\AdminPanel\Livewire\Security\UserPassword;
use BrendonPietro\AdminPanel\Models\AuditLog;
use BrendonPietro\AdminPanel\Tests\Auth\User;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Email;

/**
 * admin-panel.account_security, signing in with the e-mail. AccountSecurityWithUsernameTest
 * runs the same tests signing in with a username.
 */
class AccountSecurityTest extends TestCase
{
    protected const LOGIN = 'ada@example.com';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('admin-panel.account_security.enabled', true);
        $app['config']->set('app.url', 'https://panel.example.com');
        $app['config']->set('mail.default', 'array');
        $app['config']->set('mail.from', ['address' => 'app@example.com', 'name' => 'App']);
        $app['config']->set('session.driver', 'array');
        $app['config']->set('queue.default', 'database');
        $app['config']->set('hashing.bcrypt.rounds', 4);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->createUsersTable();
        $this->createJobsTable();
    }

    protected function loginField(): string
    {
        return 'email';
    }

    protected function person(array $attributes = []): User
    {
        return $this->createUser($attributes);
    }

    protected function admin(): User
    {
        $admin = $this->createUser(['name' => 'Grace Hopper', 'email' => 'grace@example.com', 'password' => Hash::make('grace-password')]);
        $admin->syncRoles([$this->createRole('Owner', superAdmin: true)]);

        return $admin;
    }

    protected function manager(): User
    {
        $user = $this->createUser(['name' => 'Alan Turing', 'email' => 'alan@example.com']);
        $user->syncRoles([$this->createRole('Managers', ['users.view', 'users.create', 'users.update', 'users.delete', 'audit.view'])]);

        return $user;
    }

    protected function ask(?string $login = null): TestResponse
    {
        $response = $this->from('/admin/forgot-password')->post('/admin/forgot-password', ['login' => $login ?? static::LOGIN]);
        $this->work();

        return $response;
    }

    protected function work(string $queue = 'default'): void
    {
        Artisan::call('queue:work', ['--queue' => $queue, '--stop-when-empty' => true, '--sleep' => 0]);
    }

    /**
     * @return list<Email>
     */
    protected function mails(): array
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($sent) => $sent->getOriginalMessage())->all();
    }

    /**
     * What the last e-mail's link has after the "#".
     */
    protected function link(): string
    {
        preg_match('~https://panel\.example\.com/admin/reset-password#(\S+)~', collect($this->mails())->last()->getTextBody(), $found);

        return $found[1];
    }

    protected function open(string $link): static
    {
        $cookie = $this->post('/admin/reset-password', ['link' => $link])->assertRedirect('/admin/new-password')->getCookie(RecoveryLink::COOKIE);

        return $this->withCookie(RecoveryLink::COOKIE, $cookie->getValue());
    }

    protected function choose(string $password = 'brand-new-horse', ?string $confirmation = null): TestResponse
    {
        return $this->from('/admin/new-password')->post('/admin/new-password', [
            'password' => $password,
            'password_confirmation' => $confirmation ?? $password,
        ]);
    }

    protected function last(string $event): AuditLog
    {
        return AuditLog::query()->where('event', $event)->latest('id')->firstOrFail();
    }

    protected function assertSecretIsNowhere(string $secret): void
    {
        foreach (['audit_logs', 'password_reset_tokens', 'users'] as $table) {
            $this->assertStringNotContainsString($secret, DB::table($table)->get()->toJson(), $table);
        }
    }

    public function test_the_password_is_recovered_with_the_link_of_the_email(): void
    {
        $user = $this->person();
        $this->get('/admin/forgot-password')->assertOk()->assertSee('name="login"', false);

        $this->ask()->assertRedirect('/admin/forgot-password')->assertSessionHas('status', __('admin-panel::messages.recovery_answer'));

        $this->assertCount(1, $this->mails());
        $this->assertSame('ada@example.com', $this->mails()[0]->getTo()[0]->getAddress());
        $link = $this->link();
        $this->assertStringContainsString('https://panel.example.com/admin/reset-password#'.$link, $this->mails()[0]->getHtmlBody());
        $this->assertSecretIsNowhere(explode('.', $link)[0]);

        $this->get('/admin/reset-password')->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
        $this->open($link)->get('/admin/new-password')->assertOk()->assertSee('name="password"', false)
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertDontSee(explode('.', $link)[0]);
        $this->assertStringNotContainsString(explode('.', $link)[0], json_encode(session()->all()));

        $this->choose()->assertRedirect('/admin/login')->assertSessionHas('status');
        $this->assertGuest();
        $this->assertTrue(Hash::check('brand-new-horse', $user->fresh()->password));
        $this->assertSame(0, DB::table('password_reset_tokens')->count());

        $changed = $this->last('password_changed');
        $this->assertSame([(string) $user->id, (string) $user->id, ['via' => 'link']], [$changed->auditable_id, $changed->user_id, $changed->properties]);
        $this->assertSame(['outcome' => 'accepted'], $this->last('recovery_requested')->properties);
        $this->assertSame((string) $user->id, $this->last('recovery_sent')->auditable_id);
        $this->assertSame('127.0.0.0', $this->last('recovery_requested')->ip_address);
        $this->assertSecretIsNowhere('brand-new-horse');

        // The notice, with no link.
        $this->work();
        $this->assertCount(2, $this->mails());
        $this->assertStringNotContainsString('http', $this->mails()[1]->getTextBody());
    }

    public function test_the_answer_is_the_same_for_every_account(): void
    {
        $this->person();
        $this->createUser(['email' => 'off@example.com', 'active' => false]);
        $answers = [];

        foreach ([static::LOGIN, 'off@example.com', 'nobody@example.com', 'my-secret-password'] as $login) {
            $response = $this->ask($login);
            $answers[] = [$response->status(), $response->headers->get('Location'), session('status'), session('errors')];
            $this->flushSession();
        }

        $this->assertCount(1, array_unique(array_map('serialize', $answers)));
        $this->assertCount(1, $this->mails());
        $this->assertSame(
            ['accepted', 'inactive', 'unknown_account', 'unknown_account'],
            AuditLog::query()->where('event', 'recovery_requested')->orderBy('id')->get()->map(fn ($log) => $log->properties['outcome'])->all(),
        );
        $this->assertSecretIsNowhere('my-secret-password');
        $this->assertSecretIsNowhere('nobody@example.com');
    }

    public function test_the_work_is_left_to_the_queue_without_anything_readable_in_it(): void
    {
        config(['admin-panel.account_security.queue' => 'mail']);
        $this->person();

        $this->ask();
        $this->ask('my-secret-password');

        $this->assertCount(0, $this->mails());
        $this->assertSame(0, AuditLog::query()->where('event', 'recovery_requested')->count());
        $this->assertSame(['mail', 'mail'], DB::table('jobs')->pluck('queue')->all());
        $this->assertStringNotContainsString('my-secret-password', DB::table('jobs')->get()->toJson());

        $this->work('mail');

        $this->assertCount(1, $this->mails());
        $this->assertSame(['127.0.0.0', 'guest'], [$this->last('recovery_requested')->ip_address, $this->last('recovery_requested')->actor_type]);
    }

    public function test_without_a_queue_the_work_runs_after_the_answer(): void
    {
        config(['queue.default' => 'sync']);
        $this->person();

        $this->post('/admin/forgot-password', ['login' => static::LOGIN])->assertRedirect('/admin/forgot-password');

        $this->assertCount(1, $this->mails());
        $this->assertSame(0, DB::table('jobs')->count());
    }

    public function test_an_email_that_fails_is_tried_again_and_then_logged(): void
    {
        $user = $this->person();
        Mail::extend('broken', fn () => throw new TransportException('550 ada@example.com refused'));
        config(['mail.default' => 'broken', 'mail.mailers.broken' => ['transport' => 'broken']]);

        $this->ask();
        $this->assertSame(0, AuditLog::query()->where('event', 'recovery_failed')->count());

        $this->travel(2)->minutes();
        $this->work();
        $this->travel(6)->minutes();
        $this->work();

        $this->assertSame(['reason' => 'mail_server'], $this->last('recovery_failed')->properties);
        $this->assertSame((string) $user->id, $this->last('recovery_failed')->auditable_id);
        $this->assertSame(1, AuditLog::query()->where('event', 'recovery_requested')->count());
        $this->assertSame([0, 0, 0], [DB::table('jobs')->count(), DB::table('failed_jobs')->count(), DB::table('password_reset_tokens')->count()]);
    }

    public function test_nothing_is_written_to_a_log_file_in_production(): void
    {
        $this->app['env'] = 'production';
        $this->person();

        dispatch_sync(SendRecoveryLink::askedWith(static::LOGIN, request()));

        $this->assertSame(['reason' => 'mail_not_set_up'], $this->last('recovery_failed')->properties);
        $this->assertCount(0, $this->mails());
    }

    public function test_the_address_of_the_link_never_comes_from_the_request(): void
    {
        $this->person();

        $this->post('http://evil.example.org/admin/forgot-password', ['login' => static::LOGIN], ['X-Forwarded-Host' => 'evil.example.org']);
        $this->work();

        $this->assertStringNotContainsString('evil', $this->mails()[0]->toString());
        $this->assertNotSame('', $this->link());
    }

    public function test_a_link_works_once_and_a_new_one_replaces_it(): void
    {
        $this->person();
        $this->ask();
        $first = $this->link();
        $this->travel(2)->minutes();
        $this->ask();
        $second = $this->link();

        $this->open($first)->get('/admin/new-password')->assertOk()->assertDontSee('name="password"', false);
        $this->assertSame(['reason' => 'link_invalid'], $this->last('recovery_link_invalid')->properties);

        $this->open($second)->choose()->assertRedirect('/admin/login');
        $password = User::query()->first()->password;

        $this->open($second)->choose('another-horse-here')->assertRedirect('/admin/new-password');
        $this->assertSame($password, User::query()->first()->password);
    }

    public function test_expired_altered_and_foreign_links_are_refused(): void
    {
        $user = $this->person();
        $other = $this->createUser(['name' => 'Alan', 'email' => 'other@example.com']);
        $this->ask();
        [$token] = explode('.', $link = $this->link());

        foreach (["{$token}x.{$user->id}", "{$token}.{$other->id}", "{$token}.{$user->id}abc", "{$token}.999", $token, '.', "{$token}."] as $bad) {
            $this->open($bad)->choose()->assertRedirect('/admin/new-password');
            $this->get('/admin/new-password')->assertOk()->assertDontSee('name="password"', false);
        }

        $this->open($link);
        $this->travel(61)->minutes();
        $this->choose()->assertRedirect('/admin/new-password');
        $this->get('/admin/new-password')->assertDontSee('name="password"', false);
        $this->assertSame(['reason' => 'link_expired'], $this->last('recovery_link_invalid')->properties);

        $this->assertTrue(Hash::check('correct-horse', $user->fresh()->password));
        $this->assertTrue(Hash::check('correct-horse', $other->fresh()->password));
        $this->assertSecretIsNowhere($token);
    }

    public function test_a_link_ends_when_the_user_is_deactivated_or_the_email_or_password_changes(): void
    {
        $user = $this->person();
        $this->ask();
        $link = $this->link();

        $user->forceFill(['active' => false])->save();
        $this->open($link)->choose()->assertRedirect('/admin/new-password');
        $user->forceFill(['active' => true])->save();

        // Whoever gets the address later isn't opened by the old link.
        $user->forceFill(['email' => 'moved@example.com'])->save();
        $next = $this->createUser(['email' => 'ada@example.com']);
        $this->open(explode('.', $link)[0].'.'.$next->id)->choose()->assertRedirect('/admin/new-password');
        $this->assertSame(0, DB::table('password_reset_tokens')->count());
    }

    public function test_the_new_password_follows_the_rules_and_the_link_survives_a_mistake(): void
    {
        $this->person();
        $this->ask();
        $this->open($this->link());

        $this->choose('short')->assertRedirect('/admin/new-password')->assertSessionHasErrors('password');
        $this->choose('brand-new-horse', 'different')->assertSessionHasErrors('password');
        $this->choose()->assertRedirect('/admin/login');
    }

    public function test_requests_are_limited_for_each_account_and_address(): void
    {
        $this->person();

        // Right after another one.
        $this->ask();
        $this->ask()->assertSessionHas('status', __('admin-panel::messages.recovery_answer'));
        $this->assertCount(1, $this->mails());
        $this->assertSame(['outcome' => 'limited'], $this->last('recovery_requested')->properties);

        for ($i = 0; $i < 4; $i++) {
            $this->travel(2)->minutes();
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$i}"])->ask()->assertSessionHas('status', __('admin-panel::messages.recovery_answer'));
        }

        $this->assertCount(3, $this->mails());

        $this->withServerVariables(['REMOTE_ADDR' => '10.0.9.9']);
        for ($i = 0; $i < 5; $i++) {
            $this->ask('nobody@example.com')->assertSessionHasNoErrors();
        }
        $this->ask('nobody@example.com')->assertSessionHasErrors('login');
    }

    public function test_the_two_factor_authentication_stays_on(): void
    {
        $user = $this->person();
        app(EnableTwoFactorAuthentication::class)($user);
        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $secret = $user->fresh()->two_factor_secret;

        $this->ask();
        $this->open($this->link())->choose()->assertRedirect('/admin/login');

        $this->assertSame($secret, $user->fresh()->two_factor_secret);
        $this->post('/admin/login', [$this->loginField() => static::LOGIN, 'password' => 'brand-new-horse'])->assertRedirect('/admin/two-factor-challenge');
        $this->assertGuest();
    }

    public function test_a_new_password_ends_the_other_sessions_and_remember_me(): void
    {
        $user = $this->person();
        $this->post('/admin/login', [$this->loginField() => static::LOGIN, 'password' => 'correct-horse', 'remember' => '1']);
        $this->get('/admin/profile')->assertOk();
        $token = $user->fresh()->remember_token;

        $user->fresh()->forceFill(['password' => Hash::make('changed-elsewhere')])->save();
        $this->app['auth']->forgetGuards();

        $this->get('/admin/profile')->assertRedirect('/admin/login')->assertSessionHasErrors([$this->loginField() => __('admin-panel::messages.auth_password_was_changed')]);
        $this->assertGuest();
        $this->assertNotSame($token, $user->fresh()->remember_token);
    }

    public function test_renewing_does_not_keep_a_session_of_the_old_password(): void
    {
        $user = $this->createUser();
        $this->actingAs($user);
        $headers = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

        $this->get('/admin/session', $headers)->assertOk();

        // Changed elsewhere: by the person on another device, or by a super admin.
        $user->forceFill(['password' => Hash::make('another-long-password')])->save();

        $this->get('/admin/session', $headers)->assertUnauthorized();
    }

    public function test_changing_the_own_password_keeps_only_this_session(): void
    {
        $user = $this->person();
        $this->post('/admin/login', [$this->loginField() => static::LOGIN, 'password' => 'correct-horse']);
        $before = session()->all();

        Livewire::test(UpdatePassword::class)
            ->set('current_password', 'correct-horse')->set('password', 'brand-new-horse')->set('password_confirmation', 'brand-new-horse')
            ->call('save')->assertHasNoErrors();

        $this->assertSame(['via' => 'profile'], $this->last('password_changed')->properties);
        $security = app(AccountSecurity::class);
        $this->assertTrue($security->sessionIsCurrent(session()->driver(), $user->fresh()));

        session()->put($before);
        $this->assertFalse($security->sessionIsCurrent(session()->driver(), $user->fresh()));
    }

    public function test_a_super_admin_changes_the_password_of_others_giving_their_own(): void
    {
        $user = $this->person();
        $admin = $this->admin();
        $this->actingAs($admin);
        $token = $user->fresh()->remember_token;

        $this->get("/admin/users/{$user->id}/edit")->assertOk()->assertSeeLivewire(UserPassword::class)->assertDontSee('id="password"', false);
        $this->get("/admin/users/{$admin->id}/edit")->assertOk()->assertDontSeeLivewire(UserPassword::class);

        $form = Livewire::test(UserPassword::class, ['userKey' => $user->id])
            ->set('new_password', 'brand-new-horse')->set('new_password_confirmation', 'brand-new-horse')
            ->call('save')->assertHasErrors('own_password')
            ->set('own_password', 'wrong')->call('save')->assertHasErrors('own_password');
        $this->assertTrue(Hash::check('correct-horse', $user->fresh()->password));

        $form->set('own_password', 'grace-password')->call('save')->assertHasNoErrors()->assertSet('new_password', '')->assertSet('own_password', '');

        $this->assertTrue(Hash::check('brand-new-horse', $user->fresh()->password));
        $this->assertNotSame($token, $user->fresh()->remember_token);
        $log = $this->last('password_changed');
        $this->assertSame([(string) $user->id, (string) $admin->id, ['via' => 'admin']], [$log->auditable_id, $log->user_id, $log->properties]);
        $this->assertSecretIsNowhere('brand-new-horse');
    }

    public function test_the_own_password_can_only_be_tried_a_few_times(): void
    {
        $user = $this->person();
        $this->actingAs($this->admin());
        $form = Livewire::test(UserPassword::class, ['userKey' => $user->id])->set('new_password', 'brand-new-horse')->set('new_password_confirmation', 'brand-new-horse');

        for ($i = 0; $i < 5; $i++) {
            $form->set('own_password', 'wrong')->call('save');
        }

        $form->set('own_password', 'grace-password')->call('save')->assertHasErrors('own_password');
        $this->assertTrue(Hash::check('correct-horse', $user->fresh()->password));
    }

    public function test_a_super_admin_sends_the_link(): void
    {
        $user = $this->person();
        $admin = $this->admin();
        $this->actingAs($admin);

        Livewire::test(UserPassword::class, ['userKey' => $user->id])->call('sendLink')->call('sendLink');
        $this->assertSame(1, DB::table('jobs')->count());
        $this->work();

        $this->assertCount(1, $this->mails());
        $this->assertSame((string) $admin->id, $this->last('recovery_requested')->user_id);

        $user->forceFill(['active' => false])->save();
        Livewire::test(UserPassword::class, ['userKey' => $user->id])->assertDontSeeHtml('wire:click="sendLink"');
    }

    public function test_nobody_else_changes_the_password_of_others(): void
    {
        $user = $this->person();
        $manager = $this->manager();
        $this->actingAs($manager);

        $this->get("/admin/users/{$user->id}/edit")->assertOk()
            ->assertDontSeeLivewire(UserPassword::class)
            ->assertDontSee('type="password"', false);
        Livewire::test(UserPassword::class, ['userKey' => $user->id])->assertForbidden();

        Livewire::test(UserForm::class, ['userKey' => $user->id])
            ->set('password', 'brand-new-horse')->set('password_confirmation', 'brand-new-horse')
            ->call('save')->assertForbidden();

        // Nor through the e-mail the link goes to.
        Livewire::test(UserForm::class, ['userKey' => $user->id])
            ->set('name', 'Ada L.')->set('email', 'mine@example.com')->call('save')->assertHasNoErrors();

        $this->assertSame(['Ada L.', 'ada@example.com'], [$user->fresh()->name, $user->fresh()->email]);
        $this->assertTrue(Hash::check('correct-horse', $user->fresh()->password));
    }

    public function test_a_component_opened_by_a_super_admin_stops_working_without_the_role(): void
    {
        $user = $this->person();
        $admin = $this->admin();
        $this->actingAs($admin);
        $form = Livewire::test(UserPassword::class, ['userKey' => $user->id]);

        $admin->syncRoles([]);

        $form->call('sendLink')->assertForbidden();
    }

    public function test_the_screen_is_for_super_admins(): void
    {
        $this->actingAs($this->manager());
        $this->get('/admin/security')->assertForbidden();
        $this->get('/admin')->assertDontSee('/admin/security');
        Livewire::test(SecurityLogTable::class)->assertForbidden();

        $login = AuditLog::query()->create(['event' => 'login', 'actor_type' => 'user', 'created_at' => now()]);
        $this->get("/admin/audit/{$login->id}")->assertForbidden();
        Livewire::test(AuditLogsTable::class)->assertDontSee(route('admin-panel.audit.show', $login));
    }

    public function test_the_screen_shows_and_filters_what_happened(): void
    {
        $this->app->setLocale('pt_BR');
        $user = $this->person();
        $this->post('/admin/login', [$this->loginField() => static::LOGIN, 'password' => 'wrong-horse']);
        $this->post('/admin/login', [$this->loginField() => 'my-secret-password', 'password' => 'x']);
        $this->ask();
        $this->actingAs($this->admin());

        $this->get('/admin/security')->assertOk()->assertSee('Acessos e senhas');
        $this->get('/admin')->assertSee('/admin/security');

        $table = Livewire::test(SecurityLogTable::class)
            ->assertSee('Ada Lovelace')->assertSee('Link a caminho')->assertSee('Conta não encontrada')
            ->assertDontSee('my-secret-password');
        $rows = fn ($table) => substr_count($table->html(), '/admin/audit/');
        $all = $rows($table);

        $this->assertLessThan($all, $rows($table->set('filters.person', (string) $user->id)));
        $this->assertGreaterThan(0, $rows($table->set('filters.event', 'login_failed')));
        $this->assertSame(0, $rows($table->set('filters.event', 'login_locked')));
        $this->assertGreaterThan(0, $rows($table->set('filters.event', 'login_failed')->set('filters.person', 'unknown')));
    }

    public function test_locks_are_logged_once_and_what_was_typed_is_not(): void
    {
        Schema::create('cache', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->mediumText('value');
            $table->integer('expiration');
        });
        config(['cache.default' => 'database', 'cache.stores.database.connection' => 'testing']);
        $this->app->forgetInstance(RateLimiter::class);
        $user = $this->person();

        foreach ([static::LOGIN, 'my-secret-password'] as $login) {
            for ($i = 0; $i < 8; $i++) {
                $this->post('/admin/login', [$this->loginField() => $login, 'password' => 'wrong-horse']);
            }
        }

        $locks = AuditLog::query()->where('event', 'login_locked')->orderBy('id')->get();
        $this->assertSame([(string) $user->id, null], $locks->pluck('auditable_id')->all());
        $this->assertSame(['reason' => 'unknown_account'], $this->last('login_failed')->properties);
        $this->assertNull($this->last('login_failed')->auditable_label);
        $this->assertSecretIsNowhere('my-secret-password');
        $this->assertSecretIsNowhere('wrong-horse');
        $this->assertGreaterThan(0, DB::table('cache')->count());
        $this->assertStringNotContainsString('my-secret-password', DB::table('cache')->get()->toJson());
    }

    public function test_what_was_typed_before_the_mode_was_turned_on_is_not_shown(): void
    {
        $log = AuditLog::query()->create([
            'event' => 'login_failed', 'actor_type' => 'guest', 'auditable_label' => 'my-secret-password',
            'properties' => ['username' => 'my-secret-password', 'reason' => 'credentials'], 'created_at' => now(),
        ]);
        $this->actingAs($this->admin());

        $this->get("/admin/audit/{$log->id}")->assertOk()->assertDontSee('my-secret-password');
        Livewire::test(AuditLogsTable::class)->assertDontSee('my-secret-password');
        Livewire::test(SecurityLogTable::class)->assertDontSee('my-secret-password');
    }

    public function test_another_user_in_the_same_session_is_not_signed_out(): void
    {
        $this->actingAs($this->person())->get('/admin')->assertOk();
        $this->actingAs($this->admin())->get('/admin')->assertOk();
    }

    public function test_the_sender_is_the_one_the_app_chooses(): void
    {
        AdminPanel::mailFrom(fn () => new Address('studio@example.com', 'Studio'));
        $this->person();
        $this->ask();

        $this->assertSame('studio@example.com', $this->mails()[0]->getFrom()[0]->getAddress());
    }

    public function test_old_entries_are_pruned_by_their_own_retention(): void
    {
        foreach (['login' => 200, 'updated' => 200, 'login_failed' => 10] as $event => $days) {
            AuditLog::query()->create(['event' => $event, 'actor_type' => 'system', 'created_at' => now()->subDays($days)]);
        }

        Artisan::call('admin-panel:audit-prune', ['--security' => true]);
        $this->assertSame(['updated', 'login_failed'], AuditLog::query()->orderBy('id')->pluck('event')->all());

        Artisan::call('admin-panel:audit-prune', ['--days' => 100]);
        $this->assertSame(['login_failed'], AuditLog::query()->pluck('event')->all());
    }

    private function createJobsTable(): void
    {
        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
        config(['queue.connections.database.connection' => 'testing', 'queue.failed.database' => 'testing']);
    }
}
