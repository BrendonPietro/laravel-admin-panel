<?php

namespace BrendonPietro\AdminPanel\Tests\Unit;

use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuGroup;
use BrendonPietro\AdminPanel\Navigation\MenuItem;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

class MenuTest extends TestCase
{
    private function gate(): Gate
    {
        return $this->app->make(Gate::class);
    }

    /**
     * @param  array<int, mixed>  $entries
     * @return array<int, string>
     */
    private function labels(array $entries): array
    {
        return array_map(fn (MenuItem|MenuGroup $entry) => $entry->label(), $entries);
    }

    public function test_builders_run_lazily_and_only_once(): void
    {
        $runs = 0;
        $menu = new Menu([function (Menu $menu) use (&$runs) {
            $runs++;
            $menu->add(MenuItem::make('Orders')->url('/orders'));
        }]);

        $this->assertSame(0, $runs);

        $menu->entries();
        $menu->entries();

        $this->assertSame(1, $runs);
        $this->assertCount(1, $menu->entries());
    }

    public function test_entries_are_sorted_by_sort_then_registration_order(): void
    {
        $menu = new Menu([fn (Menu $menu) => $menu->add(
            MenuItem::make('C')->url('/c')->sort(10),
            MenuItem::make('A')->url('/a'),
            MenuItem::make('B')->url('/b'),
            MenuItem::make('First')->url('/first')->sort(-5),
        )]);

        $this->assertSame(['First', 'A', 'B', 'C'], $this->labels($menu->visibleEntries($this->gate())));
    }

    public function test_items_are_filtered_by_gate_ability(): void
    {
        $this->gate()->define('view-orders', fn ($user = null) => true);
        $this->gate()->define('view-finance', fn ($user = null) => false);

        $menu = new Menu([fn (Menu $menu) => $menu->add(
            MenuItem::make('Orders')->url('/orders')->can('view-orders'),
            MenuItem::make('Finance')->url('/finance')->can('view-finance'),
            MenuItem::make('Undefined ability')->url('/x')->can('not-defined'),
            MenuItem::make('Public')->url('/public'),
        )]);

        $this->assertSame(['Orders', 'Public'], $this->labels($menu->visibleEntries($this->gate())));
    }

    public function test_visible_when_callback_hides_items(): void
    {
        $menu = new Menu([fn (Menu $menu) => $menu->add(
            MenuItem::make('Shown')->url('/a')->visibleWhen(fn () => true),
            MenuItem::make('Hidden')->url('/b')->visibleWhen(fn () => false),
        )]);

        $this->assertSame(['Shown'], $this->labels($menu->visibleEntries($this->gate())));
    }

    public function test_groups_without_visible_items_are_dropped(): void
    {
        $this->gate()->define('nope', fn ($user = null) => false);

        $menu = new Menu([function (Menu $menu) {
            $menu->group('Sales', fn (MenuGroup $group) => $group->add(MenuItem::make('Orders')->url('/orders')));
            $menu->group('Finance', fn (MenuGroup $group) => $group->add(MenuItem::make('Bills')->url('/bills')->can('nope')));
            $menu->group('Empty');
        }]);

        $this->assertSame(['Sales'], $this->labels($menu->visibleEntries($this->gate())));
    }

    public function test_group_ability_hides_the_whole_group(): void
    {
        $this->gate()->define('nope', fn ($user = null) => false);

        $menu = new Menu([fn (Menu $menu) => $menu->group('Admin', fn (MenuGroup $group) => $group
            ->can('nope')
            ->add(MenuItem::make('Users')->url('/users')))]);

        $this->assertSame([], $menu->visibleEntries($this->gate()));
    }

    public function test_parent_is_hidden_when_no_child_is_visible(): void
    {
        $this->gate()->define('nope', fn ($user = null) => false);

        $parent = MenuItem::make('Stock')->children([
            MenuItem::make('Items')->url('/items')->can('nope'),
        ]);

        $this->assertFalse($parent->isVisible($this->gate()));

        $parent->children([MenuItem::make('Items')->url('/items')]);

        $this->assertTrue($parent->isVisible($this->gate()));
    }

    public function test_item_resolves_route_url_and_active_state(): void
    {
        Route::get('/orders', fn () => 'ok')->name('orders.index');
        Route::get('/orders/{order}', fn () => 'ok')->name('orders.show');
        Route::get('/customers', fn () => 'ok')->name('customers.index');

        $item = MenuItem::make('Orders')->route('orders.index')->activeOn('orders.*');

        $this->assertSame(url('/orders'), $item->getUrl());
        $this->assertTrue($item->isActive($this->requestFor('/orders/5')));
        $this->assertFalse($item->isActive($this->requestFor('/customers')));
    }

    public function test_route_item_is_active_on_its_own_route_by_default(): void
    {
        Route::get('/customers', fn () => 'ok')->name('customers');
        Route::get('/customers/new', fn () => 'ok')->name('customers.create');
        Route::get('/orders', fn () => 'ok')->name('orders');

        $item = MenuItem::make('Customers')->route('customers');

        $this->assertTrue($item->isActive($this->requestFor('/customers')));
        $this->assertTrue($item->isActive($this->requestFor('/customers/new')));
        $this->assertFalse($item->isActive($this->requestFor('/orders')));
    }

    public function test_parent_is_active_when_a_child_is_active(): void
    {
        Route::get('/items', fn () => 'ok')->name('items');
        Route::get('/other', fn () => 'ok')->name('other');

        $parent = MenuItem::make('Stock')->children([MenuItem::make('Items')->route('items')]);

        $this->assertTrue($parent->isActive($this->requestFor('/items')));
        $this->assertFalse($parent->isActive($this->requestFor('/other')));
    }

    public function test_url_item_is_active_on_the_same_url(): void
    {
        $item = MenuItem::make('Docs')->url('/docs');

        $this->assertTrue($item->isActive(Request::create('/docs')));
        $this->assertFalse($item->isActive(Request::create('/docs/other')));
    }

    public function test_badge_accepts_closures_and_hides_empty_values(): void
    {
        $this->assertSame(3, MenuItem::make('A')->badge(fn () => 3)->getBadge());
        $this->assertNull(MenuItem::make('B')->badge(0)->getBadge());
        $this->assertNull(MenuItem::make('C')->getBadge());
    }

    public function test_labels_are_translated_when_rendered(): void
    {
        $item = MenuItem::make('admin-panel::messages.dashboard');

        $this->app->setLocale('pt_BR');
        $this->assertSame('Painel', $item->label());

        $this->app->setLocale('en');
        $this->assertSame('Dashboard', $item->label());
    }

    private function requestFor(string $uri): Request
    {
        $request = Request::create($uri);
        $request->setRouteResolver(fn () => Route::getRoutes()->match($request));

        return $request;
    }
}
