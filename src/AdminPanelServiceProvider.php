<?php

namespace BrendonPietro\AdminPanel;

use BrendonPietro\AdminPanel\Feedback\ToastManager;
use BrendonPietro\AdminPanel\Icons\IconRegistry;
use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class AdminPanelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/admin-panel.php', 'admin-panel');

        $this->app->singleton(IconRegistry::class, fn () => new IconRegistry([__DIR__.'/../resources/icons']));
        $this->app->singleton(AdminPanel::class);
        $this->app->scoped(Menu::class, fn ($app) => new Menu($app->make(AdminPanel::class)->menuBuilders()));
        $this->app->scoped(ToastManager::class, fn ($app) => new ToastManager($app->make('session.store')));
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'admin-panel');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'admin-panel');
        $this->loadRoutesFrom(__DIR__.'/../routes/web.php');

        Blade::componentNamespace('BrendonPietro\\AdminPanel\\View\\Components', 'admin-panel');

        $this->registerDefaultMenu();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/admin-panel.php' => config_path('admin-panel.php'),
            ], 'admin-panel-config');

            $this->publishes([
                __DIR__.'/../lang' => $this->app->langPath('vendor/admin-panel'),
            ], 'admin-panel-lang');

            $this->publishes([
                __DIR__.'/../resources/views' => resource_path('views/vendor/admin-panel'),
            ], 'admin-panel-views');
        }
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
        });
    }
}
