<?php

namespace BrendonPietro\AdminPanel;

use BrendonPietro\AdminPanel\Access\PermissionCache;
use BrendonPietro\AdminPanel\Access\PermissionRegistry;
use BrendonPietro\AdminPanel\Audit\Auditor;
use BrendonPietro\AdminPanel\Audit\AuditRegistry;
use BrendonPietro\AdminPanel\Audit\SecurityEvents;
use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Auth\AttemptWithUsername;
use BrendonPietro\AdminPanel\Auth\PrivateLoginRateLimiter;
use BrendonPietro\AdminPanel\Auth\RedirectIfTwoFactorAuthenticatable;
use BrendonPietro\AdminPanel\Auth\ResetUserPassword;
use BrendonPietro\AdminPanel\Auth\Responses\FailedTwoFactorLoginResponse;
use BrendonPietro\AdminPanel\Auth\Responses\LockoutResponse;
use BrendonPietro\AdminPanel\Auth\Responses\LoginResponse;
use BrendonPietro\AdminPanel\Auth\Responses\LogoutResponse;
use BrendonPietro\AdminPanel\Auth\Responses\PasswordResetLinkResponse;
use BrendonPietro\AdminPanel\Auth\Responses\PasswordResetResponse;
use BrendonPietro\AdminPanel\Console\CreateUserCommand;
use BrendonPietro\AdminPanel\Console\MakeSuperAdminCommand;
use BrendonPietro\AdminPanel\Console\PruneAuditLogCommand;
use BrendonPietro\AdminPanel\Console\PruneSpreadsheetsCommand;
use BrendonPietro\AdminPanel\Dashboard\WidgetRegistry;
use BrendonPietro\AdminPanel\Feedback\ToastManager;
use BrendonPietro\AdminPanel\Http\ErrorPage;
use BrendonPietro\AdminPanel\Http\Middleware\Authenticate;
use BrendonPietro\AdminPanel\Http\Middleware\EnsureTwoFactorIsEnabled;
use BrendonPietro\AdminPanel\Icons\IconRegistry;
use BrendonPietro\AdminPanel\Imports\ImporterRegistry;
use BrendonPietro\AdminPanel\Livewire\Access\RoleForm;
use BrendonPietro\AdminPanel\Livewire\Access\RolesTable;
use BrendonPietro\AdminPanel\Livewire\Access\UserForm;
use BrendonPietro\AdminPanel\Livewire\Access\UsersTable;
use BrendonPietro\AdminPanel\Livewire\Audit\AuditLogsTable;
use BrendonPietro\AdminPanel\Livewire\Imports\ImportWizard;
use BrendonPietro\AdminPanel\Livewire\Profile\TwoFactorAuthentication;
use BrendonPietro\AdminPanel\Livewire\Profile\UpdatePassword;
use BrendonPietro\AdminPanel\Livewire\Profile\UpdateProfileInformation;
use BrendonPietro\AdminPanel\Livewire\Security\SecurityLogTable;
use BrendonPietro\AdminPanel\Livewire\Security\UserPassword;
use BrendonPietro\AdminPanel\Livewire\Settings\SettingsForm;
use BrendonPietro\AdminPanel\Models\Import;
use BrendonPietro\AdminPanel\Models\Role;
use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuGroup;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use BrendonPietro\AdminPanel\Settings\SettingsRegistry;
use BrendonPietro\AdminPanel\Settings\SettingsRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Actions\AttemptToAuthenticate;
use Laravel\Fortify\Actions\CanonicalizeUsername;
use Laravel\Fortify\Actions\EnsureLoginIsNotThrottled;
use Laravel\Fortify\Actions\PrepareAuthenticatedSession;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\FailedPasswordResetResponse;
use Laravel\Fortify\Contracts\FailedTwoFactorLoginResponse as FailedTwoFactorLoginResponseContract;
use Laravel\Fortify\Contracts\LockoutResponse as LockoutResponseContract;
use Laravel\Fortify\Contracts\LoginResponse as LoginResponseContract;
use Laravel\Fortify\Contracts\LogoutResponse as LogoutResponseContract;
use Laravel\Fortify\Contracts\PasswordResetResponse as PasswordResetResponseContract;
use Laravel\Fortify\Contracts\RedirectsIfTwoFactorAuthenticatable;
use Laravel\Fortify\Contracts\ResetsUserPasswords;
use Laravel\Fortify\Contracts\SuccessfulPasswordResetLinkRequestResponse;
use Laravel\Fortify\Contracts\TwoFactorLoginResponse;
use Laravel\Fortify\Features;
use Laravel\Fortify\Fortify;
use Laravel\Fortify\LoginRateLimiter;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AdminPanelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/admin-panel.php', 'admin-panel');

        $this->app->singleton(IconRegistry::class, fn () => new IconRegistry([__DIR__.'/../resources/icons']));
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(AuditRegistry::class);
        $this->app->singleton(SettingsRegistry::class);
        $this->app->singleton(ImporterRegistry::class);
        $this->app->singleton(WidgetRegistry::class);
        $this->app->scoped(AccountSecurity::class);
        $this->app->scoped(Auditor::class);
        $this->app->scoped(SettingsRepository::class);
        $this->app->scoped(PermissionCache::class);
        $this->app->singleton(AdminPanel::class);
        $this->app->scoped(Menu::class, fn ($app) => new Menu($app->make(AdminPanel::class)->menuBuilders()));
        $this->app->scoped(ToastManager::class, fn ($app) => new ToastManager($app->make('session.store')));

        // Before Fortify boots, which would register its own routes.
        Fortify::ignoreRoutes();
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'admin-panel');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'admin-panel');

        $this->configureFortify();
        $this->registerAuthentication();
        $this->registerAccess();
        $this->registerAudit();
        $this->registerSettings();
        $this->registerErrorPages();
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        Blade::componentNamespace('BrendonPietro\\AdminPanel\\View\\Components', 'admin-panel');

        Livewire::component('admin-panel.profile.information', UpdateProfileInformation::class);
        Livewire::component('admin-panel.profile.password', UpdatePassword::class);
        Livewire::component('admin-panel.profile.two-factor', TwoFactorAuthentication::class);
        Livewire::component('admin-panel.access.users-table', UsersTable::class);
        Livewire::component('admin-panel.access.user-form', UserForm::class);
        Livewire::component('admin-panel.access.roles-table', RolesTable::class);
        Livewire::component('admin-panel.access.role-form', RoleForm::class);
        Livewire::component('admin-panel.audit.logs-table', AuditLogsTable::class);
        Livewire::component('admin-panel.security.log-table', SecurityLogTable::class);
        Livewire::component('admin-panel.security.user-password', UserPassword::class);
        Livewire::component('admin-panel.settings.form', SettingsForm::class);
        Livewire::component('admin-panel.imports.wizard', ImportWizard::class);

        $this->registerDefaultMenu();

        if ($this->app->runningInConsole()) {
            $this->commands([CreateUserCommand::class, MakeSuperAdminCommand::class, PruneAuditLogCommand::class, PruneSpreadsheetsCommand::class]);

            $this->publishes([
                __DIR__.'/../config/admin-panel.php' => config_path('admin-panel.php'),
            ], 'admin-panel-config');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/admin-panel'),
            ], 'admin-panel-lang');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/admin-panel'),
            ], 'admin-panel-views');

            $this->publishesMigrations([
                __DIR__.'/../database/migrations' => database_path('migrations'),
            ], 'admin-panel-migrations');

            // Opt-in columns of the "username" login mode, each with its own tag.
            foreach ([
                'admin-panel-username-migration' => '2026_01_01_000800_add_username_to_users_table.php',
                'admin-panel-optional-email-migration' => '2026_01_01_000900_make_email_optional_on_users_table.php',
            ] as $tag => $migration) {
                $this->publishesMigrations([
                    __DIR__.'/../database/optional/'.$migration => database_path('migrations/'.$migration),
                ], $tag);
            }
        }
    }

    /**
     * The panel drives Laravel Fortify: its guard, password broker and features
     * come from admin-panel.auth, the screens are the panel's and Fortify's own
     * routes are replaced by the panel routes (see routes/web.php).
     */
    protected function configureFortify(): void
    {
        $twoFactor = (bool) config('admin-panel.auth.two_factor.enabled');
        $username = $this->app->make(AdminPanel::class)->signsInWithUsername();

        if ($username) {
            // The lock after too many attempts also finds the user whatever the case typed.
            config(['fortify.lowercase_usernames' => true]);
        }

        config([
            'fortify.guard' => config('admin-panel.auth.guard'),
            'fortify.passwords' => config('admin-panel.auth.passwords'),
            'fortify.username' => $username ? 'username' : 'email',
            'fortify.email' => 'email',
            'fortify.views' => false,
            'fortify.limiters.login' => null,
            'fortify.features' => array_values(array_filter([
                Features::resetPasswords(),
                $twoFactor ? Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => false]) : null,
            ])),
            'fortify.pipelines.login' => array_values(array_filter([
                EnsureLoginIsNotThrottled::class,
                ! $username && config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
                RedirectIfTwoFactorAuthenticatable::class,
                $username ? AttemptWithUsername::class : AttemptToAuthenticate::class,
                PrepareAuthenticatedSession::class,
            ])),
        ]);
    }

    protected function registerAuthentication(): void
    {
        // Bound at boot, after Fortify registered its defaults.
        $this->app->singleton(LoginResponseContract::class, LoginResponse::class);
        $this->app->singleton(TwoFactorLoginResponse::class, LoginResponse::class);
        $this->app->singleton(LogoutResponseContract::class, LogoutResponse::class);
        $this->app->singleton(LockoutResponseContract::class, LockoutResponse::class);
        $this->app->singleton(FailedTwoFactorLoginResponseContract::class, FailedTwoFactorLoginResponse::class);
        $this->app->bind(SuccessfulPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, PasswordResetLinkResponse::class);
        $this->app->bind(PasswordResetResponseContract::class, PasswordResetResponse::class);
        $this->app->bind(FailedPasswordResetResponse::class, PasswordResetResponse::class);
        if (AccountSecurity::enabled()) {
            $this->app->bind(LoginRateLimiter::class, PrivateLoginRateLimiter::class);
        }

        $this->app->singleton(ResetsUserPasswords::class, ResetUserPassword::class);
        $this->app->scoped(RedirectsIfTwoFactorAuthenticatable::class, RedirectIfTwoFactorAuthenticatable::class);

        RateLimiter::for('admin-panel.two-factor', fn (Request $request) => Limit::perMinute(5)
            ->by('admin-panel.two-factor|'.$request->session()->get('login.id').'|'.$request->ip())
            ->response(fn () => redirect()->route('admin-panel.two-factor.login')->withErrors([
                'code' => __('admin-panel::messages.auth_two_factor_throttle'),
            ])));

        RateLimiter::for('admin-panel.password-reset', function (Request $request) {
            $limit = fn (Limit $limit, string $key) => $limit
                ->by($key.'|'.$request->ip())
                ->response(fn () => back()->withInput()->withErrors([
                    AccountSecurity::enabled() ? 'login' : 'email' => __('admin-panel::messages.auth_reset_throttled'),
                ]));

            return array_filter([
                $limit(Limit::perMinute(5), 'admin-panel.password-reset'),
                AccountSecurity::enabled() ? $limit(Limit::perHour(20), 'admin-panel.password-reset-hour') : null,
            ]);
        });

        RateLimiter::for('admin-panel.recovery-link', fn (Request $request) => Limit::perMinute(20)
            ->by('admin-panel.recovery-link|'.$request->ip())
            ->response(fn () => redirect()->route('admin-panel.password.request')->withErrors([
                'login' => __('admin-panel::messages.auth_reset_throttled'),
            ])));

        // Panel pages and the app's own panel routes: ->middleware('admin-panel').
        $this->app->make(Router::class)->middlewareGroup('admin-panel', [
            ...config('admin-panel.middleware'),
            Authenticate::class.':'.config('admin-panel.auth.guard'),
            EnsureTwoFactorIsEnabled::class,
        ]);

        // Livewire requests made from panel pages check the login again.
        Livewire::addPersistentMiddleware([Authenticate::class]);
    }

    /**
     * Roles and permissions: super admins pass every Gate check; declared
     * permissions ("orders.view") pass when one of the user's roles has them.
     */
    protected function registerAccess(): void
    {
        Gate::before(function (mixed $user, string $ability) {
            if (! $user instanceof Model || ! method_exists($user, 'isSuperAdmin')) {
                return null;
            }

            if ($user->isSuperAdmin()) {
                return true;
            }

            return $this->app->make(PermissionRegistry::class)->has($ability) && $user->hasPermission($ability) ? true : null;
        });

        if (config('admin-panel.access.enabled')) {
            $this->app->make(AdminPanel::class)->permissions(function (PermissionRegistry $permissions) {
                $permissions->module('users', 'admin-panel::messages.users')->crud()->sort(1000);
                $permissions->module('roles', 'admin-panel::messages.roles')->crud()->sort(1001);
            });
        }
    }

    /**
     * Audit log: sign-in events of the panel guard, the audit.view
     * permission and the names of the package's own models.
     */
    protected function registerAudit(): void
    {
        Event::subscribe(SecurityEvents::class);

        $panel = $this->app->make(AdminPanel::class);

        $panel->auditing(function (AuditRegistry $audit) {
            $user = $audit->model(Role::userModel(), 'admin-panel::messages.user')->field('name');

            if ($this->app->make(AdminPanel::class)->signsInWithUsername()) {
                $user->field('username');
            }

            $user->field('email')
                ->field('active', null, 'boolean')
                ->field('roles');
            $audit->model(Role::class, 'admin-panel::messages.role')
                ->field('name')
                ->field('description')
                ->field('is_super_admin', null, 'boolean')
                ->field('permissions', null, fn (string $permission) => $this->app->make(PermissionRegistry::class)->label($permission));
            $audit->model(Import::class, 'admin-panel::messages.import')
                ->title(fn (Import $import) => $import->file_name);
        });

        if (config('admin-panel.audit.enabled')) {
            $panel->permissions(fn (PermissionRegistry $permissions) => $permissions
                ->module('audit', 'admin-panel::messages.audit')->action('view')->sort(1002));
        }
    }

    /**
     * Settings screen permissions: settings.view and settings.edit.
     */
    protected function registerSettings(): void
    {
        if (config('admin-panel.settings.enabled')) {
            $this->app->make(AdminPanel::class)->permissions(fn (PermissionRegistry $permissions) => $permissions
                ->module('settings', 'admin-panel::messages.settings')
                ->action('view')
                ->action('edit', 'admin-panel::messages.permission_update')
                ->sort(1003));
        }
    }

    /**
     * 403 and 404 responses of panel URLs use the panel's own pages.
     */
    protected function registerErrorPages(): void
    {
        $this->callAfterResolving(ExceptionHandler::class, function (ExceptionHandler $handler) {
            if (method_exists($handler, 'renderable')) {
                $handler->renderable(fn (HttpExceptionInterface $e, Request $request) => ErrorPage::render($e, $request));
            }
        });
    }

    protected function registerDefaultMenu(): void
    {
        $this->app->make(AdminPanel::class)->menu(function (Menu $menu) {
            if (config('admin-panel.dashboard.enabled')) {
                $menu->add(
                    MenuItem::make('admin-panel::messages.dashboard')
                        ->route('admin-panel.dashboard')
                        ->icon('layout-dashboard')
                        ->sort(-100),
                );
            }

            // The panel's own entries, by name: the app may place them elsewhere.
            $own = [];

            if (config('admin-panel.access.enabled')) {
                $own['users'] = MenuItem::make('admin-panel::messages.users')
                    ->route('admin-panel.users.index')
                    ->activeOn('admin-panel.users.*')
                    ->icon('users')
                    ->can('users.view');
                $own['roles'] = MenuItem::make('admin-panel::messages.roles')
                    ->route('admin-panel.roles.index')
                    ->activeOn('admin-panel.roles.*')
                    ->icon('shield')
                    ->can('roles.view');
            }

            if (config('admin-panel.audit.enabled')) {
                $own['audit'] = MenuItem::make('admin-panel::messages.audit')
                    ->route('admin-panel.audit.index')
                    ->activeOn('admin-panel.audit.*')
                    ->icon('rotate-ccw-clock')
                    ->can('audit.view');
            }

            if (AccountSecurity::enabled() && config('admin-panel.audit.enabled')) {
                $own['security'] = MenuItem::make('admin-panel::messages.security')
                    ->route('admin-panel.security.index')
                    ->icon('key-round')
                    ->visibleWhen(fn () => AccountSecurity::isSuperAdmin());
            }

            if (config('admin-panel.settings.enabled')) {
                $own['settings'] = MenuItem::make('admin-panel::messages.settings')
                    ->route('admin-panel.settings')
                    ->icon('settings')
                    ->can('settings.view');
            }

            $place = $this->app->make(AdminPanel::class)->ownMenuPlacement();

            if ($place !== null) {
                $place($menu, $own);

                return;
            }

            $access = array_values(array_diff_key($own, ['settings' => true]));

            if ($access !== []) {
                $menu->add(MenuGroup::make('admin-panel::messages.access')->sort(1000)->add(...$access));
            }

            if (isset($own['settings'])) {
                $menu->add($own['settings']->sort(2000));
            }
        });
    }
}
