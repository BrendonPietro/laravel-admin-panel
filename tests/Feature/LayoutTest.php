<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuGroup;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;

class LayoutTest extends TestCase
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
    }

    public function test_dashboard_renders_the_panel_shell(): void
    {
        $this->get('/admin')
            ->assertOk()
            ->assertSee('<title>Dashboard · Acme Admin</title>', false)
            ->assertSee('class="ap-shell ap-shell--header"', false)
            ->assertSee('id="ap-sidebar"', false)
            ->assertSee('Acme Admin')
            ->assertSee('Skip to content')
            ->assertSee('aria-current="page"', false)
            ->assertSee('<h1 class="ap-page-header__title">Dashboard</h1>', false);
    }

    public function test_clicks_made_while_the_page_loads_are_held_until_the_panel_starts(): void
    {
        $html = $this->get('/admin')->assertOk()->getContent();

        $script = strpos($html, "document.addEventListener('livewire:initialized'");

        // An inline script, before the panel's own assets.
        $this->assertNotFalse($script);
        $this->assertLessThan(strpos($html, '</head>'), $script);
        $this->assertStringContainsString('@click', $html);
    }

    public function test_panel_is_translated(): void
    {
        $this->app->setLocale('pt_BR');

        $this->get('/admin')
            ->assertOk()
            ->assertSee('<html lang="pt-BR">', false)
            ->assertSee('Pular para o conteúdo')
            ->assertSee('Abrir menu');
    }

    public function test_path_is_configurable(): void
    {
        $this->assertSame(url('/admin'), route('admin-panel.dashboard'));
    }

    public function test_app_menu_entries_are_rendered_and_filtered_by_permission(): void
    {
        Gate::define('view-orders', fn ($user = null) => true);
        Gate::define('view-finance', fn ($user = null) => false);

        AdminPanel::menu(function (Menu $menu) {
            $menu->group('Sales', fn (MenuGroup $group) => $group->add(
                MenuItem::make('Orders')->route('orders.index')->icon('package')->can('view-orders')->badge(4),
            ));
            $menu->group('Finance', fn (MenuGroup $group) => $group->add(
                MenuItem::make('Bills')->url('/admin/bills')->can('view-finance'),
            ));
        });

        $response = $this->get('/admin/orders')->assertOk();

        $response->assertSee('Sales');
        $response->assertSee('Orders');
        $response->assertSee('<span class="ap-nav__badge">4</span>', false);
        $response->assertDontSee('Finance');
        $response->assertDontSee('Bills');

        // Orders is the active item, not the dashboard.
        $this->assertMatchesRegularExpression(
            '/<a\s+href="[^"]*\/admin\/orders"\s+class="ap-nav__link is-active"\s+aria-current="page"/',
            $response->getContent(),
        );
    }

    public function test_page_header_shows_breadcrumbs_and_actions(): void
    {
        $response = $this->get('/admin/orders')->assertOk();

        $response->assertSee('aria-label="Breadcrumbs"', false);
        $response->assertSee('Home');
        $response->assertSee('<span aria-current="page">Order list</span>', false);
        $response->assertSee('New order');
    }

    public function test_signed_in_user_is_shown_in_the_topbar(): void
    {
        $user = new User;
        $user->forceFill(['id' => 1, 'name' => 'Ada Lovelace', 'email' => 'ada@example.com']);

        $this->actingAs($user)
            ->get('/admin')
            ->assertOk()
            ->assertSee('Ada Lovelace')
            ->assertSee('>AL</span>', false)
            ->assertSee('Welcome, Ada Lovelace');
    }

    public function test_brand_logo_replaces_the_name(): void
    {
        config(['admin-panel.brand.logo' => 'images/logo.svg']);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('<img src="'.asset('images/logo.svg').'" alt="Acme Admin">', false);
    }

    public function test_the_sign_in_logo_shows_on_the_sign_in_screen_only(): void
    {
        config(['admin-panel.brand.sign_in_logo' => 'images/full-logo.png']);

        $this->get('/admin')->assertOk()->assertDontSee('full-logo.png', false);

        Auth::forgetUser();

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('src="'.asset('images/full-logo.png').'"', false)
            ->assertSee('alt="Acme Admin"', false)
            ->assertSee('ap-auth__logo--sign-in', false)
            ->assertDontSee('ap-auth__brand-name', false);
    }

    public function test_the_sign_in_screen_falls_back_to_the_logo_and_then_to_the_name(): void
    {
        Auth::forgetUser();

        $this->get('/admin/login')->assertOk()->assertSee('<span class="ap-auth__brand-name">Acme Admin</span>', false);

        config(['admin-panel.brand.logo' => 'images/logo.svg']);

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('src="'.asset('images/logo.svg').'"', false)
            ->assertDontSee('ap-auth__logo--sign-in', false);
    }

    public function test_app_icons_are_in_the_head_of_panel_and_sign_in_screens(): void
    {
        config(['admin-panel.brand.app_icons' => [
            'favicon' => 'brand/favicon.ico',
            'png' => [16 => 'brand/icon-16.png', 32 => 'brand/icon-32.png'],
            'apple_touch' => 'brand/apple-touch-icon.png',
            'manifest' => 'brand/manifest.webmanifest',
            'theme_color' => '#aabbcc',
        ]]);

        $tags = [
            '<link rel="icon" href="'.asset('brand/favicon.ico').'">',
            '<link rel="icon" type="image/png" sizes="16x16" href="'.asset('brand/icon-16.png').'">',
            '<link rel="icon" type="image/png" sizes="32x32" href="'.asset('brand/icon-32.png').'">',
            '<link rel="apple-touch-icon" href="'.asset('brand/apple-touch-icon.png').'">',
            '<link rel="manifest" href="'.asset('brand/manifest.webmanifest').'">',
            '<meta name="theme-color" content="#aabbcc">',
        ];

        $this->get('/admin')->assertOk()->assertSeeInOrder($tags, false);

        Auth::forgetUser();

        $this->get('/admin/login')->assertOk()->assertSeeInOrder($tags, false);
    }

    public function test_no_icon_tags_without_the_option(): void
    {
        foreach ([config('admin-panel.brand.app_icons'), null] as $icons) {
            config(['admin-panel.brand.app_icons' => $icons]);

            $this->get('/admin')
                ->assertOk()
                ->assertDontSee('rel="icon"', false)
                ->assertDontSee('rel="manifest"', false)
                ->assertDontSee('theme-color', false);
        }
    }

    public function test_the_header_shows_the_logo_of_each_theme_and_the_name_if_asked(): void
    {
        config(['admin-panel.brand.logo' => 'images/logo.png', 'admin-panel.brand.logo_dark' => 'images/logo-dark.png']);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('<img src="'.asset('images/logo.png').'" alt="" class="ap-topbar__logo ap-logo--light">', false)
            ->assertSee('<img src="'.asset('images/logo-dark.png').'" alt="" class="ap-topbar__logo ap-logo--dark">', false)
            ->assertSee('<span class="ap-topbar__name">Acme Admin</span>', false);

        config(['admin-panel.brand.show_name' => false, 'admin-panel.brand.logo_dark' => null]);

        $this->get('/admin')
            ->assertOk()
            ->assertSee('<img src="'.asset('images/logo.png').'" alt="Acme Admin" class="ap-topbar__logo">', false)
            ->assertDontSee('ap-topbar__name', false)
            ->assertDontSee('ap-logo--dark', false);
    }

    public function test_the_sign_in_screen_has_a_logo_for_the_dark_theme(): void
    {
        config(['admin-panel.brand.sign_in_logo' => 'images/full.png', 'admin-panel.brand.sign_in_logo_dark' => 'images/full-dark.png']);
        Auth::forgetUser();

        $this->get('/admin/login')
            ->assertOk()
            ->assertSee('src="'.asset('images/full-dark.png').'"', false)
            ->assertSee('ap-logo--dark', false);
    }

    public function test_panel_and_sign_in_screens_set_the_theme_before_the_page_is_painted(): void
    {
        $html = $this->get('/admin')->assertOk()->getContent();

        $this->assertLessThan(strpos($html, '</head>'), strpos($html, 'prefers-color-scheme: dark'));
        $this->assertStringContainsString('ap-sidebar', $html);
        // The header's switch and the item of the user menu on phones.
        $this->assertSame(2, substr_count($html, 'data-ap-theme-toggle'."\n") + substr_count($html, 'data-ap-theme-toggle>'));

        Auth::forgetUser();

        $this->get('/admin/login')->assertOk()->assertSee('prefers-color-scheme: dark', false);
    }

    public function test_dark_mode_can_be_turned_off(): void
    {
        config(['admin-panel.theme.dark_mode' => false]);

        $this->get('/admin')
            ->assertOk()
            ->assertDontSee('prefers-color-scheme', false)
            ->assertDontSee('data-ap-theme-toggle', false);
    }

    public function test_the_section_of_the_current_page_opens_and_the_others_start_closed(): void
    {
        AdminPanel::menu(function (Menu $menu) {
            $menu->group('Sales', fn (MenuGroup $group) => $group->add(MenuItem::make('Orders')->route('orders.index')));
            $menu->group('Stock', fn (MenuGroup $group) => $group->add(MenuItem::make('Items')->url('/admin/items')));
        });

        $html = $this->get('/admin/orders')->assertOk()->getContent();
        $key = fn (string $label) => MenuGroup::make($label)->key();

        $this->assertMatchesRegularExpression('/data-ap-nav-toggle="'.$key('Sales').'"\s+data-ap-current\s+aria-expanded="true"/', $html);
        $this->assertMatchesRegularExpression('/data-ap-nav-toggle="'.$key('Stock').'"\s+aria-expanded="false"/', $html);
    }

    public function test_breadcrumbs_component_can_skip_home(): void
    {
        $html = Blade::render('<x-admin-panel::breadcrumbs :items="[[\'label\' => \'Orders\', \'url\' => \'/orders\'], \'Edit\']" :home="false" />');

        $this->assertStringNotContainsString('Home', $html);
        $this->assertStringContainsString('<a href="/orders">', $html);
        $this->assertStringContainsString('<span aria-current="page">Edit</span>', $html);
    }

    public function test_a_menu_group_named_like_its_page_shows_once_in_the_breadcrumbs(): void
    {
        $render = fn (string $items) => Blade::render('<x-admin-panel::breadcrumbs :items="'.$items.'" :home="false" />');

        // Group "Orders" › page "Orders": only the page.
        $html = $render("['Orders', 'Orders']");
        $this->assertSame(1, substr_count($html, 'Orders'));
        $this->assertStringContainsString('<span aria-current="page">Orders</span>', $html);

        // Group "Orders" › list "orders" (linked) › edit: the link stays.
        $html = $render("['Orders', ['label' => 'orders', 'url' => '/orders'], 'Edit 2026-0001']");
        $this->assertSame(0, substr_count($html, 'Orders'));
        $this->assertMatchesRegularExpression('#<a href="/orders">\s*orders\s*</a>#', $html);
        $this->assertStringContainsString('<span aria-current="page">Edit 2026-0001</span>', $html);

        // Different labels, or the same label apart, all show.
        $html = $render("['Access', 'Users', 'Access']");
        $this->assertSame(2, substr_count($html, 'Access'));
    }
}
