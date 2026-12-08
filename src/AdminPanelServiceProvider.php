<?php

namespace BrendonPietro\AdminPanel;

use BrendonPietro\AdminPanel\Access\PermissionCache;
use BrendonPietro\AdminPanel\Access\PermissionRegistry;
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
use BrendonPietro\AdminPanel\Feedback\ToastManager;
use BrendonPietro\AdminPanel\Http\ErrorPage;
use BrendonPietro\AdminPanel\Http\Middleware\Authenticate;
use BrendonPietro\AdminPanel\Http\Middleware\EnsureTwoFactorIsEnabled;
use BrendonPietro\AdminPanel\Icons\IconRegistry;
use BrendonPietro\AdminPanel\Livewire\Access\RoleForm;
use BrendonPietro\AdminPanel\Livewire\Access\RolesTable;
use BrendonPietro\AdminPanel\Livewire\Access\UserForm;
use BrendonPietro\AdminPanel\Livewire\Access\UsersTable;
use BrendonPietro\AdminPanel\Livewire\Profile\TwoFactorAuthentication;
use BrendonPietro\AdminPanel\Livewire\Profile\UpdatePassword;
use BrendonPietro\AdminPanel\Livewire\Profile\UpdateProfileInformation;
use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuGroup;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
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
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class AdminPanelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/admin-panel.php', 'admin-panel');

        $this->app->singleton(IconRegistry::class, fn () => new IconRegistry([__DIR__.'/../resources/icons']));
        $this->app->singleton(PermissionRegistry::class);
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

        $this->registerDefaultMenu();

        if ($this->app->runningInConsole()) {
            $this->commands([CreateUserCommand::class, MakeSuperAdminCommand::class]);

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

        config([
            'fortify.guard' => config('admin-panel.auth.guard'),
            'fortify.passwords' => config('admin-panel.auth.passwords'),
            'fortify.username' => 'email',
            'fortify.email' => 'email',
            'fortify.views' => false,
            'fortify.limiters.login' => null,
            'fortify.features' => array_values(array_filter([
                Features::resetPasswords(),
                $twoFactor ? Features::twoFactorAuthentication(['confirm' => true, 'confirmPassword' => false]) : null,
            ])),
            'fortify.pipelines.login' => array_values(array_filter([
                EnsureLoginIsNotThrottled::class,
                config('fortify.lowercase_usernames') ? CanonicalizeUsername::class : null,
                RedirectIfTwoFactorAuthenticatable::class,
                AttemptToAuthenticate::class,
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
        $this->app->singleton(ResetsUserPasswords::class, ResetUserPassword::class);
        $this->app->scoped(RedirectsIfTwoFactorAuthenticatable::class, RedirectIfTwoFactorAuthenticatable::class);

        RateLimiter::for('admin-panel.two-factor', fn (Request $request) => Limit::perMinute(5)
            ->by('admin-panel.two-factor|'.$request->session()->get('login.id').'|'.$request->ip())
            ->response(fn () => redirect()->route('admin-panel.two-factor.login')->withErrors([
                'code' => __('admin-panel::messages.auth_two_factor_throttle'),
            ])));

        RateLimiter::for('admin-panel.password-reset', fn (Request $request) => Limit::perMinute(5)
            ->by('admin-panel.password-reset|'.$request->ip())
            ->response(fn () => back()->withInput()->withErrors([
                'email' => __('admin-panel::messages.auth_reset_throttled'),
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

            if (config('admin-panel.access.enabled')) {
                $menu->add(
                    MenuGroup::make('admin-panel::messages.access')
                        ->sort(1000)
                        ->add(
                            MenuItem::make('admin-panel::messages.users')
                                ->route('admin-panel.users.index')
                                ->activeOn('admin-panel.users.*')
                                ->icon('users')
                                ->can('users.view'),
                            MenuItem::make('admin-panel::messages.roles')
                                ->route('admin-panel.roles.index')
                                ->activeOn('admin-panel.roles.*')
                                ->icon('shield')
                                ->can('roles.view'),
                        ),
                );
            }
        });
    }
}
