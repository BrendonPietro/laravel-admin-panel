<?php

namespace BrendonPietro\AdminPanel\Tests\Tables;

use BrendonPietro\AdminPanel\Tables\Column;

/**
 * A compact card on phones: columns by name, one hidden in the table, and a
 * value that exists only on the card.
 */
class CompactProductsTable extends ProductsTable
{
    protected function compactCard(): array
    {
        return [
            ['name', 'price'],
            ['weight', Column::make('note', 'Note')->value(fn (Product $product) => $product->active ? 'In the shop' : '')->format(fn (string $value) => $value)],
        ];
    }
}
