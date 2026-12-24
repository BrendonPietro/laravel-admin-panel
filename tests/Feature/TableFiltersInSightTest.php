<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tables\Filters\DateRangeFilter;
use BrendonPietro\AdminPanel\Tests\Tables\Category;
use BrendonPietro\AdminPanel\Tests\Tables\FiltersBehindTheButtonProductsTable;
use BrendonPietro\AdminPanel\Tests\Tables\FiltersInSightProductsTable;
use BrendonPietro\AdminPanel\Tests\Tables\Product;
use BrendonPietro\AdminPanel\Tests\Tables\ProductsTable;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class TableFiltersInSightTest extends TestCase
{
    private int $cakes;

    private int $breads;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('category_id')->nullable();
            $table->integer('price')->nullable();
            $table->integer('weight')->nullable();
            $table->boolean('active')->default(false);
            $table->string('status')->default('draft');
            $table->date('released_on')->nullable();
            $table->timestamps();
        });

        // A Wednesday.
        $this->travelTo(Carbon::parse('2026-03-11 10:00'));

        $this->cakes = Category::create(['name' => 'Cakes'])->id;
        $this->breads = Category::create(['name' => 'Breads'])->id;
        Category::create(['name' => 'Pies']);

        Product::create(['name' => 'Today', 'category_id' => $this->cakes, 'released_on' => '2026-03-11', 'status' => 'draft']);
        Product::create(['name' => 'Sunday', 'category_id' => $this->breads, 'released_on' => '2026-03-15', 'status' => 'published']);
        Product::create(['name' => 'Last Sunday', 'category_id' => $this->breads, 'released_on' => '2026-03-08', 'status' => 'published']);
        Product::create(['name' => 'April', 'category_id' => $this->cakes, 'released_on' => '2026-04-01', 'status' => 'published']);
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.default', 'testing');
    }

    /**
     * @return list<string>
     */
    private function names($component): array
    {
        preg_match_all('/data-label="Name">([^<]*)</', $component->html(), $matches);

        return $matches[1];
    }

    public function test_on_phones_the_primary_filters_stay_in_sight_by_default(): void
    {
        Livewire::test(FiltersInSightProductsTable::class)
            ->assertSeeHtml('ap-table-filterbar__more')
            ->assertDontSeeHtml('ap-table-toolbar__filters')
            ->assertDontSeeHtml('ap-table-filterbar--behind');
    }

    public function test_on_phones_every_filter_can_wait_behind_a_button(): void
    {
        config()->set('admin-panel.tables.filters_on_phones', 'button');

        Livewire::test(FiltersInSightProductsTable::class)
            ->assertSeeHtml('ap-table-toolbar__filters')
            ->assertSeeHtml('ap-table-filterbar--behind')
            ->assertDontSeeHtml('ap-table-filterbar__more')
            ->assertDontSeeHtml('ap-table-filterbar__item--secondary')
            // With something filtered, "Clear filters" stays in sight.
            ->set('filters.status', 'draft')
            // The state of the card is the same as before: the open filters stay open.
            ->assertSeeHtml('x-data="{ filtersOpen: false, more: false }"')
            ->assertSeeHtml('is-filtered')
            ->assertSee('Clear filters');
    }

    public function test_filters_show_above_the_table_without_the_button_or_the_chips(): void
    {
        $component = Livewire::test(FiltersInSightProductsTable::class)
            ->assertSeeHtml('class="ap-table-filterbar"')
            ->assertSeeHtml('placeholder="Name or category"')
            ->assertDontSeeHtml('x-on:click="filtersOpen')
            ->assertDontSee('Clear filters');

        $component->set('filters.status', 'published')
            ->assertDontSeeHtml('ap-table-chips')
            ->assertSee('Clear filters');
    }

    public function test_clear_filters_shows_for_a_search_too_and_clears_everything(): void
    {
        Livewire::test(FiltersInSightProductsTable::class)
            ->set('search', 'Sun')
            ->assertSee('Clear filters')
            ->set('filters.status', 'published')
            ->call('clearSearchAndFilters')
            ->assertSet('search', '')
            ->assertSet('filters', [])
            ->assertDontSee('Clear filters');
    }

    public function test_a_column_can_stay_on_one_line(): void
    {
        Livewire::test(FiltersInSightProductsTable::class)
            ->assertSeeHtml('<td class="ap-table__cell--start ap-table__cell--nowrap" data-label="Name">');
    }

    public function test_other_tables_keep_the_filters_behind_the_button(): void
    {
        Livewire::test(ProductsTable::class)
            ->assertSeeHtml('x-on:click="filtersOpen')
            ->assertDontSeeHtml('ap-table-filterbar');
    }

    public function test_the_config_puts_every_table_s_filters_in_sight(): void
    {
        config(['admin-panel.tables.filters_in_sight' => true]);

        Livewire::test(ProductsTable::class)
            ->assertSeeHtml('class="ap-table-filterbar"')
            ->assertDontSeeHtml('x-on:click="filtersOpen');

        // A table may still say no.
        Livewire::test(FiltersBehindTheButtonProductsTable::class)->assertDontSeeHtml('ap-table-filterbar');
    }

    public function test_filters_not_primary_wait_under_more_filters_on_phones(): void
    {
        $component = Livewire::test(FiltersInSightProductsTable::class)->assertSee('More filters');

        $this->assertSame(1, substr_count($component->html(), 'ap-table-filterbar__item--secondary'));
    }

    public function test_shortcuts_fill_the_range_and_the_one_in_use_clears_it(): void
    {
        $component = Livewire::test(FiltersInSightProductsTable::class)
            ->call('applyFilterShortcut', 'released_on', 'today')
            ->assertSet('filters.released_on', ['from' => '2026-03-11', 'until' => '2026-03-11']);
        $this->assertSame(['Today'], $this->names($component));
        $component->assertSeeHtml('aria-pressed="true"');

        // Monday to Sunday.
        $component->call('applyFilterShortcut', 'released_on', 'week')
            ->assertSet('filters.released_on', ['from' => '2026-03-09', 'until' => '2026-03-15']);
        $this->assertSame(['Sunday', 'Today'], $this->names($component));

        $component->call('applyFilterShortcut', 'released_on', 'month')
            ->assertSet('filters.released_on', ['from' => '2026-03-01', 'until' => '2026-03-31']);
        $this->assertCount(3, $this->names($component));

        $component->call('applyFilterShortcut', 'released_on', 'month')->assertSet('filters', []);
        $component->call('applyFilterShortcut', 'released_on', 'year')->assertSet('filters', []);
        $component->call('applyFilterShortcut', 'status', 'today')->assertSet('filters', []);
    }

    public function test_the_week_of_the_shortcut_can_start_on_sunday(): void
    {
        $filter = DateRangeFilter::make('released_on')->shortcuts(['week'], weekStartsOn: Carbon::SUNDAY);

        $this->assertSame(['week' => ['from' => '2026-03-08', 'until' => '2026-03-14']], $filter->getShortcuts());
    }

    public function test_the_search_filter_sends_only_the_chosen_option_and_searches_on_the_server(): void
    {
        $component = Livewire::test(FiltersInSightProductsTable::class)->assertDontSee('Pies');

        $component->call('searchFilterOptions', 'category', 'rea')
            ->assertReturned([['value' => (string) $this->breads, 'label' => 'Breads', 'disabled' => false]]);

        // Never more than the limit, whatever was typed.
        $component->call('searchFilterOptions', 'category', '')
            ->assertReturned(fn (array $options) => count($options) === 2);

        $component->set('filters.category', (string) $this->breads)->assertSee('Breads')->assertDontSee('Cakes</option>', false);
        $this->assertSame(['Last Sunday', 'Sunday'], $this->names($component));
    }

    public function test_the_search_filter_refuses_values_that_do_not_exist(): void
    {
        $component = Livewire::withQueryParams(['filters' => ['category' => '999']])
            ->test(FiltersInSightProductsTable::class)
            ->assertSet('filters', []);
        $this->assertCount(4, $this->names($component));

        $component->set('filters.category', "1' or 1=1")->assertSet('filters', []);
        $component->set('filters.category', ['1'])->assertSet('filters', []);
    }

    public function test_only_search_filters_can_be_searched(): void
    {
        $this->expectException(NotFoundHttpException::class);

        app(FiltersInSightProductsTable::class)->searchFilterOptions('status', 'd');
    }
}
