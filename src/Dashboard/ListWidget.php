<?php

namespace BrendonPietro\AdminPanel\Dashboard;

/**
 * A short list of records:
 *
 *     class TodaysDeliveries extends ListWidget
 *     {
 *         protected static string $title = 'orders.deliveries_today';
 *         protected static int $limit = 5;
 *
 *         protected function items(): iterable
 *         {
 *             return Order::query()->dueToday()->limit(static::$limit)->get()
 *                 ->map(fn (Order $order) => ListItem::make($order->customer_name)->meta($order->time));
 *         }
 *
 *         protected function viewAllUrl(): ?string
 *         {
 *             return route('orders.index');
 *         }
 *     }
 */
abstract class ListWidget extends Widget
{
    protected static int $columns = 6;

    /** Most items shown; the rest are behind "View all". */
    protected static int $limit = 5;

    /** Translation key (or text) of the empty state; default: the panel's. */
    protected static ?string $emptyMessage = null;

    /** What the text on the right of the rows is, said once in the header (translation key or text). */
    protected static ?string $metaLabel = null;

    /**
     * @return iterable<ListItem>
     */
    abstract protected function items(): iterable;

    /** Link to the full list, shown under the items. */
    protected function viewAllUrl(): ?string
    {
        return null;
    }

    protected static function type(): string
    {
        return 'list';
    }

    protected function load(): mixed
    {
        $items = [];

        foreach ($this->items() as $item) {
            if (count($items) >= max(1, static::$limit)) {
                break;
            }

            $items[] = $item;
        }

        return $items;
    }

    protected function viewData(mixed $data): array
    {
        return [
            'items' => $data,
            'viewAllUrl' => $this->viewAllUrl(),
            'emptyMessage' => static::$emptyMessage === null ? null : (string) __(static::$emptyMessage),
            'metaLabel' => static::$metaLabel === null ? null : (string) __(static::$metaLabel),
        ];
    }

    protected function failedViewData(): array
    {
        return ['viewAllUrl' => $this->viewAllUrl()];
    }

    /** One skeleton row per item the list can show, plus the "View all" footer. */
    protected function placeholderData(): array
    {
        return ['rows' => max(1, static::$limit), 'viewAllUrl' => $this->viewAllUrl()];
    }
}
