<?php

namespace BrendonPietro\AdminPanel\Tests\Tables;

use BrendonPietro\AdminPanel\Tables\Action;

/**
 * A row action that says the next step of each record, and a secondary header
 * action beside the main one.
 */
class NextStepProductsTable extends ProductsTable
{
    protected function headerActions(): array
    {
        return [
            Action::make('create', 'New product')->url(fn () => '/products/create'),
            Action::make('import', 'Import')->variant('outline')->url(fn () => '/products/import'),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('advance', 'Advance')
                ->icon('chevron-right')
                ->labelUsing(fn (Product $product) => "Publish {$product->name}")
                ->iconUsing(fn (Product $product) => $product->active ? 'check' : 'upload')
                ->textOnPhones()
                ->handle(fn (Product $product) => null),
        ];
    }
}
