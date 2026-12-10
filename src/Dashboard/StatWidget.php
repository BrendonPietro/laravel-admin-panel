<?php

namespace BrendonPietro\AdminPanel\Dashboard;

/**
 * A number with its change against the previous period:
 *
 *     class SalesThisMonth extends StatWidget
 *     {
 *         protected static string $title = 'sales.this_month';
 *
 *         protected function stat(): Stat
 *         {
 *             return Stat::make($this->total(now()))->money()
 *                 ->previous($this->total(now()->subMonth()))
 *                 ->icon('wallet');
 *         }
 *     }
 */
abstract class StatWidget extends Widget
{
    protected static int $columns = 3;

    /** Set when stat() adds a sparkline: the skeleton keeps its room, so the card does not grow on load. */
    protected static bool $withSparkline = false;

    abstract protected function stat(): Stat;

    protected static function type(): string
    {
        return 'stat';
    }

    protected function load(): mixed
    {
        return $this->stat();
    }

    protected function viewData(mixed $data): array
    {
        /** @var Stat $data */
        return [
            'stat' => $data,
            'delta' => $data->delta(),
            'sparkline' => $data->sparklineChart(static::title()),
        ];
    }

    protected function placeholderData(): array
    {
        return ['withSparkline' => static::$withSparkline];
    }
}
