<?php

namespace BrendonPietro\AdminPanel\Tests\Tables;

use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tables\Filters\DateRangeFilter;
use BrendonPietro\AdminPanel\Tables\Filters\SearchSelectFilter;
use BrendonPietro\AdminPanel\Tables\Filters\SelectFilter;

/**
 * Filters always in sight: two primary ones, one searched on the server and a
 * date range with shortcuts.
 */
class FiltersInSightProductsTable extends ProductsTable
{
    protected ?bool $filtersInSight = true;

    protected function columns(): array
    {
        return [Column::make('name', 'Name')->searchable()->sortable()->nowrap(), Column::make('price', 'Price')->money('$')];
    }

    protected function searchPlaceholder(): string
    {
        return 'Name or category';
    }

    protected function filters(): array
    {
        return [
            DateRangeFilter::make('released_on', 'Released')->shortcuts()->primary(),
            SelectFilter::make('status', 'Status')->options(['draft' => 'Draft', 'published' => 'Published'])->primary(),
            SearchSelectFilter::make('category', 'Category')->column('category_id')->limit(2)
                ->search(fn (string $term) => Category::query()->whereLike('name', "%{$term}%")->orderBy('name')->pluck('name', 'id'))
                ->selectedLabel(fn (string $id) => ctype_digit($id) ? Category::query()->whereKey($id)->value('name') : null),
        ];
    }
}
