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

    /**
     * Danger actions default to a title with the number of rows:
     * "Delete 3 items?", or "Delete all 40 results?" when every matching row is selected.
     *
     * @return array{message: string, title: ?string, button: ?string}|null
     */
    public function getConfirmation(int $count = 1, bool $allMatching = false): ?array
    {
        $confirmation = parent::getConfirmation();

        if ($confirmation === null || ! $this->isDanger() || $this->confirmation['title'] !== null) {
            return $confirmation;
        }

        $confirmation['title'] = $allMatching
            ? (string) __('admin-panel::messages.table_bulk_delete_all_title', ['count' => $count])
            : trans_choice('admin-panel::messages.table_bulk_delete_title', $count, ['count' => $count]);

        return $confirmation;
    }
}
