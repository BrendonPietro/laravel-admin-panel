<?php

namespace BrendonPietro\AdminPanel;

use Illuminate\Support\ServiceProvider;

class AdminPanelServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/admin-panel.php', 'admin-panel');
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(__DIR__.'/../lang', 'admin-panel');
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'admin-panel');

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
}
