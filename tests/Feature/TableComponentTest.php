<?php

namespace BrendonPietro\AdminPanel\Tests\Feature;

use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tests\Tables\Category;
use BrendonPietro\AdminPanel\Tests\Tables\CompactProductsTable;
use BrendonPietro\AdminPanel\Tests\Tables\NextStepProductsTable;
use BrendonPietro\AdminPanel\Tests\Tables\Product;
use BrendonPietro\AdminPanel\Tests\Tables\ProductsTable;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

class TableComponentTest extends TestCase
{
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

        $cakes = Category::create(['name' => 'Cakes']);
        $breads = Category::create(['name' => 'Breads']);

        Product::create(['name' => 'Carrot cake', 'category_id' => $cakes->id, 'price' => 123456, 'weight' => 1500, 'active' => true, 'status' => 'published', 'released_on' => '2026-01-10']);
        Product::create(['name' => 'Baguette', 'category_id' => $breads->id, 'price' => 900, 'weight' => 250, 'active' => false, 'status' => 'draft', 'released_on' => '2026-03-05']);
        Product::create(['name' => 'Apple pie', 'category_id' => $cakes->id, 'price' => 4500, 'active' => false, 'status' => 'published', 'released_on' => null]);
        Product::create(['name' => 'Old bun', 'category_id' => $breads->id, 'price' => 100, 'active' => false, 'status' => 'archived']);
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

    private function addProducts(int $count): void
    {
        for ($i = 1; $i <= $count; $i++) {
            Product::create(['name' => sprintf('Item %02d', $i), 'price' => $i, 'status' => 'draft']);
        }
    }

    public function test_it_renders_rows_sorted_by_the_default_column_within_the_query_scope(): void
    {
        $component = Livewire::test(ProductsTable::class);

        $this->assertSame(['Apple pie', 'Baguette', 'Carrot cake'], $this->names($component));

        $component
            ->assertSee('Products')
            ->assertSeeHtml('aria-sort="ascending"')
            ->assertSeeHtml('<td class="ap-table__cell--end" data-label="Price">$ 1,234.56</td>')
            ->assertSeeHtml('<span class="ap-badge ap-badge--success">Published</span>')
            ->assertSeeHtml('<span class="ap-badge ap-badge--warning">Draft</span>')
            ->assertSeeHtml('<span class="ap-sr-only">Yes</span>')
            ->assertSeeHtml('data-label="Released">2026-01-10</td>')
            ->assertSee('Showing 1–3 of 3')
            ->assertSee('3 results')
            // Hidden by default; the user can show it from the columns menu.
            ->assertDontSeeHtml('data-label="Weight"')
            ->assertDontSee('Old bun');
    }

    public function test_search_matches_columns_and_relations(): void
    {
        // "cake" matches a name and, through the relation, the "Cakes" category.
        $component = Livewire::test(ProductsTable::class)->set('search', '  cake ');

        $this->assertSame(['Apple pie', 'Carrot cake'], $this->names($component));
        $component->assertSet('search', 'cake');

        $component->set('search', 'bread');
        $this->assertSame(['Baguette'], $this->names($component));

        $component->set('search', 'nothing like this')
            ->assertSee('No results')
            ->assertSee('Clear search and filters')
            ->call('clearSearchAndFilters')
            ->assertSet('search', '');

        $this->assertCount(3, $this->names($component));
    }

    public function test_sorting_toggles_and_ignores_unknown_columns(): void
    {
        $component = Livewire::test(ProductsTable::class)->call('sortBy', 'price');

        $this->assertSame(['Baguette', 'Apple pie', 'Carrot cake'], $this->names($component));
        $component->assertSet('sort', 'price')->assertSet('direction', '');

        $component->call('sortBy', 'price');
        $this->assertSame(['Carrot cake', 'Apple pie', 'Baguette'], $this->names($component));
        $component->assertSet('direction', 'desc')->assertSeeHtml('aria-sort="descending"');

        // Columns that are not sortable (or do not exist) are ignored.
        $component->call('sortBy', 'active')->call('sortBy', 'password')->assertSet('sort', 'price');

        // Relation column with a custom sort; then back to the default keeps the URL clean.
        $component->call('sortUsing', 'category.name:desc');
        // Ties (same category) follow the key, in the same direction.
        $this->assertSame(['Apple pie', 'Carrot cake', 'Baguette'], $this->names($component));

        $component->call('sortUsing', 'name:asc')->assertSet('sort', '')->assertSet('direction', '');
    }

    public function test_filters_apply_and_reject_values_not_declared(): void
    {
        $cakes = Category::where('name', 'Cakes')->value('id');

        $component = Livewire::test(ProductsTable::class)->set('filters.status', 'published');
        $this->assertSame(['Apple pie', 'Carrot cake'], $this->names($component));
        $component->assertSee('Status:')->assertSeeHtml('aria-label="Remove filter Status"');

        $component->set('filters.active', '1');
        $this->assertSame(['Carrot cake'], $this->names($component));

        $component->call('clearFilters')->set('filters.category', [(string) $cakes]);
        $this->assertSame(['Apple pie', 'Carrot cake'], $this->names($component));

        $component->call('clearFilters')->set('filters.released_on', ['from' => '2026-02-01', 'until' => '']);
        $this->assertSame(['Baguette'], $this->names($component));
        $component->assertSee('Released:')->assertSee('from 02/01/2026');

        // Values from a tampered URL never reach the query.
        $component->set('filters', ['status' => 'archived', 'active' => 'maybe', 'unknown' => 'x', 'released_on' => ['from' => '2026-02-31']])
            ->assertSet('filters', []);
        $this->assertCount(3, $this->names($component));

        $component->set('filters.status', 'draft')->call('removeFilter', 'status')->assertSet('filters', []);
    }

    public function test_date_range_chip_describes_the_range(): void
    {
        Livewire::test(ProductsTable::class)
            ->set('filters.released_on', ['from' => '2026-01-01', 'until' => '2026-01-31'])
            ->assertSee('01/01/2026 – 01/31/2026');
    }

    public function test_pagination_and_rows_per_page(): void
    {
        $this->addProducts(17);

        $component = Livewire::test(ProductsTable::class);
        $this->assertCount(15, $this->names($component));
        $component->assertSee('Showing 1–15 of 20')->assertSeeHtml('aria-current="page"');

        $component->call('nextPage');
        $this->assertCount(5, $this->names($component));
        $component->assertSee('Showing 16–20 of 20');

        // Searching goes back to the first page.
        $component->set('search', 'Item')->assertSee('Showing 1–15 of 17');

        $component->set('perPage', 30)->assertSet('perPage', 30);
        $this->assertCount(17, $this->names($component));

        // Not one of the options: back to the default.
        $component->set('perPage', 999)->assertSet('perPage', 0);
        $this->assertCount(15, $this->names($component));
    }

    public function test_url_state_is_cleaned_on_mount(): void
    {
        Livewire::withQueryParams(['q' => 'cake', 'sort' => 'secret', 'dir' => 'sideways', 'per_page' => 7, 'filters' => ['status' => 'published', 'evil' => '1']])
            ->test(ProductsTable::class)
            ->assertSet('search', 'cake')
            ->assertSet('sort', '')
            ->assertSet('direction', '')
            ->assertSet('perPage', 0)
            ->assertSet('filters', ['status' => 'published']);
    }

    public function test_row_actions_run_on_the_server_and_respect_visibility(): void
    {
        $baguette = Product::where('name', 'Baguette')->first();

        Livewire::test(ProductsTable::class)
            ->assertSeeHtml('href="/products/'.$baguette->id.'/edit"')
            ->assertSeeHtml('data-confirm="This cannot be undone."')
            ->assertSeeHtml('data-confirm-title="Delete Baguette?"')
            ->assertSeeHtml('data-confirm-variant="danger"')
            // Icon-only row buttons keep a square shape and an accessible name.
            ->assertSeeHtml('class="ap-btn ap-btn--danger ap-btn--sm ap-btn--icon"')
            ->assertSeeHtml('aria-label="Delete"')
            ->call('runAction', 'delete', (string) $baguette->id)
            ->assertDispatched('toast', type: 'success', message: 'Deleted Baguette');

        $this->assertNull(Product::find($baguette->id));
    }

    public function test_a_row_action_can_say_what_it_does_to_each_record(): void
    {
        Livewire::test(NextStepProductsTable::class)
            // Named for screen readers and in a tooltip, with its text for the cards of a phone.
            ->assertSeeHtml('aria-label="Publish Baguette"')
            ->assertSeeHtml('title="Publish Baguette"')
            ->assertSeeHtml('<span class="ap-table__labelled-text">Publish Baguette</span>')
            ->assertSeeHtml('ap-table__labelled')
            ->assertDontSeeHtml('ap-btn--sm ap-btn--icon');
    }

    public function test_the_secondary_actions_fold_under_more_when_there_are_a_few(): void
    {
        Livewire::test(NextStepProductsTable::class)
            ->assertSeeHtml('ap-table-more--folds')
            ->assertSeeHtml('ap-table-more__toggle')
            ->assertSee('More')
            // The secondary action inside, the main one after it, always in sight.
            ->assertSeeInOrder(['ap-table-more__panel', '/products/import', '/products/create'], false);

        // One secondary thing only (the columns): nothing to fold.
        Livewire::test(ProductsTable::class)->assertDontSeeHtml('ap-table-more__toggle');
    }

    public function test_phones_get_a_compact_card_only_when_the_table_asks(): void
    {
        Livewire::test(ProductsTable::class)
            ->assertDontSeeHtml('ap-table--compact')
            ->assertDontSeeHtml('ap-table__card')
            ->assertDontSeeHtml('ap-table-columns-menu--wide');

        $component = Livewire::test(CompactProductsTable::class)
            ->assertSeeHtml('ap-table--compact')
            ->assertSeeHtml('ap-table-columns-menu--wide');

        // One card per row, its values named for screen readers, in the order given.
        $this->assertSame(3, substr_count($component->html(), 'class="ap-table__card"'));
        $component->assertSeeInOrder([
            '<span class="ap-sr-only">Name: </span>Apple pie',
            '<span class="ap-sr-only">Price: </span>$ 45.00',
        ], false);
        // A column hidden in the table is still on the card; a value that exists
        // only there doesn't become a column, and an empty one is left out.
        $component
            ->assertSeeHtml('<span class="ap-sr-only">Weight: </span>1.5 kg')
            ->assertDontSeeHtml('data-label="Weight"')
            ->assertSeeHtml('<span class="ap-sr-only">Note: </span>In the shop')
            ->assertDontSeeHtml('data-label="Note"');
        $this->assertSame(1, substr_count($component->html(), 'Note: </span>'));
    }

    public function test_a_compact_card_naming_no_column_fails_loudly(): void
    {
        $this->expectExceptionMessage('has no column [nope] for its compact card');

        Livewire::test(new class extends ProductsTable
        {
            protected function compactCard(): array
            {
                return [['nope']];
            }
        });
    }

    public function test_date_columns_stay_on_one_line(): void
    {
        $this->assertStringContainsString('ap-table__cell--nowrap', Column::make('released_on')->date()->cellClass());
        $this->assertStringContainsString('ap-table__cell--nowrap', Column::make('created_at')->dateTime()->cellClass());
        $this->assertStringNotContainsString('ap-table__cell--nowrap', Column::make('name')->cellClass());
    }

    public function test_hidden_actions_and_rows_outside_the_query_cannot_be_run(): void
    {
        $active = Product::where('name', 'Carrot cake')->value('id');
        $archived = Product::where('name', 'Old bun')->value('id');

        // Hidden for this row, row outside the query, and a link (no handler).
        foreach ([['delete', $active], ['delete', $archived], ['edit', $active]] as [$action, $id]) {
            Livewire::test(ProductsTable::class)->call('runAction', $action, (string) $id)->assertForbidden();
        }

        Livewire::test(ProductsTable::class)->call('runAction', 'nope', (string) $active)->assertNotFound();

        $this->assertSame(4, Product::count());
    }

    public function test_bulk_actions_run_on_the_selected_rows(): void
    {
        $baguette = (string) Product::where('name', 'Baguette')->value('id');
        $archived = (string) Product::where('name', 'Old bun')->value('id');

        Livewire::test(ProductsTable::class)
            ->assertDontSee('Activate')
            ->set('selected', [$baguette, $archived])
            ->assertSee('2 selected')
            ->assertSee('Activate')
            // Visible only for the app; hidden() bulk actions are not shown.
            ->assertDontSee('Hidden')
            ->call('runBulkAction', 'activate')
            ->assertDispatched('toast', message: 'Activated 1')
            ->assertSet('selected', []);

        $this->assertTrue(Product::find($baguette)->active);
        // Outside the table's query: untouched.
        $this->assertFalse(Product::find($archived)->active);

        Livewire::test(ProductsTable::class)->set('selected', [$baguette])->call('runBulkAction', 'hidden')->assertForbidden();
    }

    public function test_select_page_and_all_matching_rows(): void
    {
        $this->addProducts(17);

        $component = Livewire::test(ProductsTable::class)->call('togglePage');
        $this->assertCount(15, $component->get('selected'));
        $component->assertSee('15 selected')->assertSee('Select all 20 results');

        $component->call('togglePage')->assertSet('selected', []);

        $component->set('filters.status', 'draft')->call('togglePage')->call('selectAllMatching')
            ->assertSet('selectsAllMatching', true)
            ->assertSee('All 18 results selected')
            ->call('runBulkAction', 'activate')
            ->assertDispatched('toast', message: 'Activated 18')
            ->assertSet('selectsAllMatching', false);

        $this->assertSame(19, Product::where('active', true)->count());
    }

    public function test_bulk_delete_confirmation_counts_the_selected_rows(): void
    {
        $this->addProducts(17);

        $keys = Product::query()->where('status', '!=', 'archived')->orderBy('id')->limit(2)->pluck('id')->map(fn ($id) => (string) $id)->all();

        $component = Livewire::test(ProductsTable::class)
            ->set('selected', [$keys[0]])
            ->assertSeeHtml('data-confirm-title="Delete 1 item?"')
            ->set('selected', $keys)
            ->assertSeeHtml('data-confirm-title="Delete 2 items?"')
            ->assertSeeHtml('data-confirm="This cannot be undone."')
            ->assertSeeHtml('data-confirm-variant="danger"');

        $component->set('filters.status', 'draft')->call('togglePage')->call('selectAllMatching')
            ->assertSeeHtml('data-confirm-title="Delete all 18 results?"')
            ->call('runBulkAction', 'delete');

        $this->assertSame(0, Product::where('status', 'draft')->count());
        $this->assertSame(3, Product::count());
    }

    public function test_columns_can_be_shown_and_hidden_and_the_choice_is_kept(): void
    {
        Livewire::test(ProductsTable::class)
            ->call('toggleColumn', 'weight')
            ->assertSeeHtml('data-label="Weight">1.5 kg</td>')
            ->call('toggleColumn', 'price')
            ->assertDontSeeHtml('data-label="Price"')
            // Not toggleable, or unknown: ignored.
            ->call('toggleColumn', 'name')
            ->call('toggleColumn', 'secret')
            ->assertSet('hiddenColumns', ['price']);

        // A new visit keeps the choice (session).
        $component = Livewire::test(ProductsTable::class)->assertSet('hiddenColumns', ['price']);

        $component->call('resetColumns')->assertSet('hiddenColumns', ['weight'])->assertSeeHtml('data-label="Price"');
    }

    public function test_empty_table_shows_the_empty_state_with_header_actions(): void
    {
        Product::query()->delete();

        Livewire::test(ProductsTable::class)
            ->assertSee('Nothing here yet')
            ->assertSeeHtml('href="/products/create"')
            ->assertDontSeeHtml('<table')
            ->assertDontSee('Showing');
    }

    public function test_a_page_emptied_by_an_action_falls_back_to_the_last_page(): void
    {
        $this->addProducts(14);

        $component = Livewire::test(ProductsTable::class)->call('gotoPage', 2);
        $this->assertCount(2, $this->names($component));

        Product::where('name', 'like', 'Item%')->where('price', '>', 12)->delete();

        $component->call('$refresh');
        $this->assertCount(15, $this->names($component));
        $component->assertSee('Showing 1–15 of 15');
    }
}
