<?php

namespace BrendonPietro\AdminPanel\Tests\Dashboard;

use BrendonPietro\AdminPanel\Dashboard\Chart;
use BrendonPietro\AdminPanel\Dashboard\ChartWidget;

class SalesChart extends ChartWidget
{
    protected static string $title = 'Sales by month';

    protected static ?int $cacheFor = 60;

    public static int $loads = 0;

    public static bool $empty = false;

    protected function filters(): array
    {
        return ['3m' => 'admin-panel::messages.widget_period_30d', '12m' => 'admin-panel::messages.widget_period_12m'];
    }

    protected function chart(?string $filter): Chart
    {
        static::$loads++;

        $months = $filter === '12m' ? 12 : 3;

        return Chart::line()
            ->labels(array_map(fn (int $month) => 'M'.$month, range(1, $months)))
            ->dataset('Sales', static::$empty ? array_fill(0, $months, null) : array_map(fn (int $month) => $month * 10000, range(1, $months)))
            ->money();
    }
}
