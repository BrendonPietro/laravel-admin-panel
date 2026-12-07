<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\AdminPanelServiceProvider;
use BrendonPietro\AdminPanel\Tests\TestCase;

class ServiceProviderTest extends TestCase
{
    public function test_service_provider_is_loaded(): void
    {
        $this->assertArrayHasKey(AdminPanelServiceProvider::class, $this->app->getLoadedProviders());
    }

    public function test_config_is_merged(): void
    {
        $this->assertSame('admin', config('admin-panel.path'));
    }

    public function test_translations_are_loaded(): void
    {
        $this->app->setLocale('pt_BR');
        $this->assertSame('Painel administrativo', __('admin-panel::messages.panel'));

        $this->app->setLocale('en');
        $this->assertSame('Admin panel', __('admin-panel::messages.panel'));
    }
}
