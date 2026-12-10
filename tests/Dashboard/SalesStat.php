<?php

namespace BrendonPietro\AdminPanel\Tests\Dashboard;

use BrendonPietro\AdminPanel\Dashboard\Stat;
use BrendonPietro\AdminPanel\Dashboard\StatWidget;

class SalesStat extends StatWidget
{
    // A translation key (lines added by the test).
    protected static string $title = 'dashboard-test.sales_title';

    protected static int $order = 10;

    protected static ?int $pollEvery = 30;

    protected function stat(): Stat
    {
        return Stat::make(123456)->money()->previous(100000)
            ->description('vs. last month')->icon('wallet')->url('/admin/orders')
            ->sparkline([90000, 100000, 123456]);
    }
}
