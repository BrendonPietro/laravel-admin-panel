<?php

namespace BrendonPietro\AdminPanel\Tests\Unit;

use BrendonPietro\AdminPanel\Tables\Action;
use BrendonPietro\AdminPanel\Tables\BulkAction;
use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tables\Filters\BooleanFilter;
use BrendonPietro\AdminPanel\Tables\Filters\DateRangeFilter;
use BrendonPietro\AdminPanel\Tables\Filters\SelectFilter;
use BrendonPietro\AdminPanel\Tests\Tables\Product;
use BrendonPietro\AdminPanel\Tests\Tables\ProductStatus;
use BrendonPietro\AdminPanel\Tests\TestCase;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use LogicException;

class TableDefinitionsTest extends TestCase
{
    public function test_columns_format_values_as_text_for_display_and_exports(): void
    {
        $record = ['price' => 123456, 'weight' => 1500, 'filling' => 350, 'active' => false, 'status' => ProductStatus::Draft, 'at' => Carbon::parse('2026-12-08 14:05'), 'qty' => 1234.5];

        $this->assertSame('$ 1,234.56', Column::make('price')->money()->text($record));
        $this->assertSame('R$ 1,234.56', Column::make('price')->money('R$')->text($record));
        $this->assertSame('1.5 kg', Column::make('weight')->weight()->text($record));
        $this->assertSame('350 g', Column::make('filling')->weight('g')->text($record));
        $this->assertSame('No', Column::make('active')->boolean()->text($record));
        $this->assertSame('Draft', Column::make('status')->badge()->text($record));
        $this->assertSame('Rascunho', Column::make('status')->badge(labels: ['draft' => 'Rascunho'])->text($record));
        $this->assertSame('12/08/2026', Column::make('at')->date()->text($record));
        $this->assertSame('12/08/2026 2:05 PM', Column::make('at')->dateTime()->text($record));
        $this->assertSame('1,234.50', Column::make('qty')->number(2)->text($record));
        $this->assertSame('', Column::make('missing')->money()->text($record));
    }

    public function test_formats_follow_the_locale(): void
    {
        app()->setLocale('pt_BR');

        $record = ['price' => 123456, 'weight' => 1500, 'at' => '2026-12-08', 'active' => true];

        $this->assertSame('$ 1.234,56', Column::make('price')->money()->text($record));
        $this->assertSame('1,5 kg', Column::make('weight')->weight()->text($record));
        $this->assertSame('08/12/2026', Column::make('at')->date()->text($record));
        $this->assertSame('Sim', Column::make('active')->boolean()->text($record));
    }

    public function test_cells_escape_text_and_keep_html_from_formatters(): void
    {
        $record = ['name' => '<b>Cake</b>', 'status' => ProductStatus::Published];

        $this->assertSame('&lt;b&gt;Cake&lt;/b&gt;', Column::make('name')->render($record)->toHtml());
        $this->assertSame('&lt;i&gt;', Column::make('name')->format(fn () => '<i>')->render($record)->toHtml());
        $this->assertSame('<i>ok</i>', Column::make('name')->format(fn () => new HtmlString('<i>ok</i>'))->render($record)->toHtml());
        $this->assertSame('ok', Column::make('name')->format(fn () => new HtmlString('<i>ok</i>'))->text($record));
        $this->assertSame('<span class="ap-badge ap-badge--success">Published</span>', Column::make('status')->badge()->render($record)->toHtml());
        $this->assertSame('<span class="ap-badge ap-badge--danger">Published</span>', Column::make('status')->badge(['published' => 'danger'])->render($record)->toHtml());
        // Color names are sanitized before they become a class.
        $this->assertSame('<span class="ap-badge ap-badge--dangerx">Published</span>', Column::make('status')->badge(fn () => 'danger"x')->render($record)->toHtml());
        $this->assertStringContainsString('aria-hidden="true">—</span>', Column::make('nothing')->render($record)->toHtml());
    }

    public function test_columns_read_relations_and_computed_values(): void
    {
        $record = ['category' => ['name' => 'Cakes'], 'price' => 10, 'qty' => 3];

        $this->assertSame('Cakes', Column::make('category.name')->text($record));
        $this->assertSame('Category Name', Column::make('category.name')->label());
        $this->assertSame('30', Column::make('total')->value(fn ($row) => $row['price'] * $row['qty'])->text($record));
    }

    public function test_relation_columns_need_a_sort_callback(): void
    {
        $this->expectException(LogicException::class);

        Column::make('category.name')->sortable()->applySort(Product::query(), 'asc');
    }

    public function test_filters_normalize_untrusted_values(): void
    {
        $select = SelectFilter::make('status')->options(['draft' => 'Draft', 'paid' => 'Paid']);
        $multiple = SelectFilter::make('tags')->options([1 => 'One', 2 => 'Two'])->multiple();
        $boolean = BooleanFilter::make('active');
        $range = DateRangeFilter::make('day');

        $this->assertSame('paid', $select->normalize('paid'));
        $this->assertSame('', $select->normalize('hacked'));
        $this->assertSame('', $select->normalize(['paid']));
        $this->assertSame(['1', '2'], $multiple->normalize(['1', 2, '2', '3', ['x']]));
        $this->assertSame([], $multiple->normalize('nope'));
        $this->assertSame('1', $boolean->normalize(true));
        $this->assertSame('0', $boolean->normalize('0'));
        $this->assertSame('', $boolean->normalize('yes'));
        $this->assertSame(['from' => '2026-02-01', 'until' => ''], $range->normalize(['from' => '2026-02-01', 'until' => '2026-02-30']));
        $this->assertSame(['from' => '', 'until' => ''], $range->normalize('2026-02-01'));

        $this->assertSame('Paid', $select->describe('paid'));
        $this->assertSame('One, Two', $multiple->describe(['1', '2']));
        $this->assertSame('No', $boolean->describe('0'));
    }

    public function test_bulk_delete_confirmation_title_counts_the_rows(): void
    {
        $delete = BulkAction::make('delete', 'Delete')->danger()->confirm();

        $this->assertSame('Delete 1 item?', $delete->getConfirmation(1)['title']);
        $this->assertSame('Delete 5 items?', $delete->getConfirmation(5)['title']);
        $this->assertSame('Delete all 40 results?', $delete->getConfirmation(40, allMatching: true)['title']);

        // An explicit title wins, and other bulk actions keep the generic one.
        $this->assertSame('Remove them?', BulkAction::make('delete')->danger()->confirm(title: 'Remove them?')->getConfirmation(5)['title']);
        $this->assertSame('Are you sure?', BulkAction::make('publish')->confirm()->getConfirmation(5)['title']);

        app()->setLocale('pt_BR');

        $this->assertSame('Excluir 1 item?', $delete->getConfirmation(1)['title']);
        $this->assertSame('Excluir 2 itens?', $delete->getConfirmation(2)['title']);
        $this->assertSame('Excluir todos os 40 resultados?', $delete->getConfirmation(40, allMatching: true)['title']);
    }

    public function test_action_confirmation_defaults_depend_on_the_variant(): void
    {
        $this->assertNull(Action::make('edit')->getConfirmation());

        $this->assertSame(
            ['message' => 'Please confirm that you want to continue.', 'title' => 'Are you sure?', 'button' => null],
            Action::make('publish')->confirm()->getConfirmation(),
        );

        $this->assertSame(
            ['message' => 'Gone for good.', 'title' => 'Delete this item?', 'button' => 'Remove'],
            Action::make('remove', 'Remove')->danger()->confirm('Gone for good.')->getConfirmation(),
        );
    }

    public function test_row_confirmation_texts_can_name_the_record(): void
    {
        $action = Action::make('remove', 'Remove')->danger()->confirm(
            fn (object $record) => "Remove {$record->name} (<b>)?",
            button: fn (object $record) => "Remove {$record->name}",
        );

        $this->assertSame(
            ['message' => 'Remove Baguette (<b>)?', 'title' => 'Delete this item?', 'button' => 'Remove Baguette'],
            $action->confirmationFor((object) ['name' => 'Baguette']),
        );
    }
}
