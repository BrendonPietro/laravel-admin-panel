<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\Facades\Route;

class DashboardDisabledTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('admin-panel.dashboard.enabled', false);
        $app['config']->set('admin-panel.path', 'backoffice');
    }

    public function test_dashboard_route_and_menu_item_are_not_registered(): void
    {
        $this->assertFalse(Route::has('admin-panel.dashboard'));
        $this->assertSame([], $this->app->make(Menu::class)->visibleEntries($this->app->make(Gate::class)));
        $this->get('/backoffice')->assertNotFound();
    }
}
