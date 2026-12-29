<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use BrendonPietro\AdminPanel\Navigation\PageNavigation;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Facades\Gate;

class NavigationTest extends TestCase
{
    protected function defineRoutes($router): void
    {
        $router->middleware('web')->get('/admin/orders', fn () => view('test-orders'))->name('orders.index');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->signIn();
        $this->app['view']->addLocation(__DIR__.'/../fixtures/views');
        Gate::before(fn () => true);

        AdminPanel::menu(function (Menu $menu): void {
            $menu->add(
                MenuItem::make('Orders')->route('orders.index'),
                MenuItem::make('View site')->url('/'),
                MenuItem::make('Spreadsheet')->url('/admin/exports/3/download'),
            );
        });
    }

    public function test_it_is_off_by_default_and_the_menu_is_as_before(): void
    {
        $this->get('/admin/orders')
            ->assertOk()
            ->assertDontSee('wire:navigate', false)
            ->assertDontSee('name="ap-navigate"', false)
            ->assertDontSee("document.querySelector('.ap-sidebar__nav')", false);

        $this->assertFalse(PageNavigation::covers(url('admin/orders')));
    }

    public function test_a_published_config_without_the_key_keeps_it_off(): void
    {
        config(['admin-panel.navigate' => null]);

        $this->get('/admin/orders')->assertOk()->assertDontSee('wire:navigate', false);
    }

    public function test_the_menu_changes_screens_without_a_reload_when_on(): void
    {
        config(['admin-panel.navigate.enabled' => true]);

        $html = $this->get('/admin/orders')
            ->assertOk()
            ->assertSee('<meta name="ap-navigate" content="/admin"', false)
            ->assertSee("document.querySelector('.ap-sidebar__nav')", false)
            ->getContent();

        $link = fn (string $href) => preg_match('#<a\s+href="'.preg_quote($href, '#').'"[^>]*class="ap-nav__link[^>]*>#s', $html, $found) ? $found[0] : $this->fail("No menu link to {$href}.");

        $this->assertStringContainsString('wire:navigate.hover', $link(url('admin/orders')));
        // Leaves the panel, and a file: both load normally.
        $this->assertStringNotContainsString('wire:navigate', $link('/'));
        $this->assertStringNotContainsString('wire:navigate', $link('/admin/exports/3/download'));
    }

    public function test_only_screens_of_the_panel_are_covered(): void
    {
        config(['admin-panel.navigate.enabled' => true, 'admin-panel.navigate.except' => ['/orders/*/ticket', 'reports/pdf']]);

        foreach (['admin', 'admin/orders', 'admin/orders/3/edit', 'admin/orders?search=ana', 'admin/settings#brand'] as $path) {
            $this->assertTrue(PageNavigation::covers(url($path)), $path);
            $this->assertTrue(PageNavigation::covers('/'.$path), '/'.$path);
        }

        foreach (['/', 'administration', 'blog/admin', 'admin/login', 'admin/orders/3/ticket', 'admin/reports/pdf?from=1', 'admin/exports/9/download', 'admin/import/customers/template', 'admin/imports/4/errors'] as $path) {
            $this->assertFalse(PageNavigation::covers(url($path)), $path);
        }

        $this->assertFalse(PageNavigation::covers('https://example.org/admin/orders'));
        $this->assertFalse(PageNavigation::covers('#ap-main'));
        $this->assertFalse(PageNavigation::covers(null));
    }

    public function test_the_script_is_told_what_loads_normally(): void
    {
        config(['admin-panel.navigate.enabled' => true, 'admin-panel.navigate.except' => ['/orders/*/ticket']]);

        preg_match('/<meta name="ap-navigate"[^>]*data-except="([^"]*)"/', $this->get('/admin/orders')->getContent(), $found);

        $except = json_decode(html_entity_decode($found[1] ?? ''), true);

        $this->assertContains('orders/*/ticket', $except);
        $this->assertContains('exports/*/download', $except);
    }

    public function test_the_sign_in_screens_are_left_alone(): void
    {
        config(['admin-panel.navigate.enabled' => true]);
        // A guest: the acting user goes with the guards (signing out would write to the audit log).
        $this->app['auth']->forgetGuards();

        $this->get('/admin/login')->assertOk()->assertDontSee('name="ap-navigate"', false);
    }
}
