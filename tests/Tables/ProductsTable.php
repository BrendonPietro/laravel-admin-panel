<?php

namespace BrendonPietro\AdminPanel\Tests\Tables;

use BrendonPietro\AdminPanel\Tables\Action;
use BrendonPietro\AdminPanel\Tables\BulkAction;
use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tables\Filters\BooleanFilter;
use BrendonPietro\AdminPanel\Tables\Filters\DateRangeFilter;
use BrendonPietro\AdminPanel\Tables\Filters\SelectFilter;
use BrendonPietro\AdminPanel\Tables\TableComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProductsTable extends TableComponent
{
    protected ?string $defaultSort = 'name';

    protected function query(): Builder
    {
        // Archived products are out of this table's scope.
        return Product::query()->with('category')->where('status', '!=', ProductStatus::Archived);
    }

    protected function label(): string
    {
        return 'Products';
    }

    protected function columns(): array
    {
        return [
            Column::make('name', 'Name')->searchable()->sortable()->toggleable(false),
            Column::make('category.name', 'Category')->searchable()->sortable(
                fn (Builder $query, string $direction) => $query->orderBy(
                    Category::select('name')->whereColumn('categories.id', 'products.category_id'),
                    $direction,
                ),
            ),
            Column::make('price', 'Price')->money('$')->sortable(),
            Column::make('weight', 'Weight')->weight()->hiddenByDefault(),
            Column::make('active', 'Active')->boolean(),
            Column::make('status', 'Status')->badge(),
            Column::make('released_on', 'Released')->date('Y-m-d')->sortable(),
        ];
    }

    protected function filters(): array
    {
        return [
            SelectFilter::make('status', 'Status')->options(['draft' => 'Draft', 'published' => 'Published']),
            SelectFilter::make('category', 'Category')->column('category_id')->multiple()
                ->options(Category::query()->orderBy('name')->pluck('name', 'id')),
            BooleanFilter::make('active', 'Active'),
            DateRangeFilter::make('released_on', 'Released'),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('edit', 'Edit')->icon('pencil')->url(fn (Product $product) => '/products/'.$product->id.'/edit'),
            Action::make('delete', 'Delete')->icon('trash')->danger()->confirm(title: fn (Product $product) => "Delete {$product->name}?")
                ->visible(fn (Product $product) => ! $product->active)
                ->handle(function (Product $product) {
                    $product->delete();
                    $this->toast('success', 'Deleted '.$product->name);
                }),
        ];
    }

    protected function bulkActions(): array
    {
        return [
            BulkAction::make('activate', 'Activate')->handle(function (Collection $products) {
                Product::query()->whereKey($products->modelKeys())->update(['active' => true]);
                $this->toast('success', 'Activated '.$products->count());
            }),
            BulkAction::make('delete', 'Delete')->icon('trash')->danger()->confirm()
                ->handle(fn (Collection $products) => Product::query()->whereKey($products->modelKeys())->delete()),
            BulkAction::make('hidden', 'Hidden')->visible(false)->handle(fn () => null),
        ];
    }

    protected function headerActions(): array
    {
        return [
            Action::make('create', 'New product')->icon('plus')->url(fn () => '/products/create'),
        ];
    }
}
