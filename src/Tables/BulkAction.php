<?php

namespace BrendonPietro\AdminPanel\Tables;

/**
 * An action on the selected rows (or on every row matching the search and
 * filters, when the user selects them all). The handler receives an Eloquent
 * collection loaded through the table's query():
 *
 *     BulkAction::make('delete', __('Delete'))->icon('trash')->danger()
 *         ->confirm(__('products.bulk_delete_confirm'))
 *         ->handle(function (Collection $products) {
 *             $products->each->delete();
 *             $this->toast('success', __('products.deleted'));
 *         }),
 *
 * visible() takes no arguments here: fn () => auth()->user()->can('delete', Product::class).
 */
class BulkAction extends Action
{
    protected string $variant = 'outline';
}
