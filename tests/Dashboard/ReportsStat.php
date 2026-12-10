<?php

namespace BrendonPietro\AdminPanel\Tests\Dashboard;

use BrendonPietro\AdminPanel\Dashboard\Stat;
use BrendonPietro\AdminPanel\Dashboard\StatWidget;

/** Needs a permission, comes first and renders with the page. */
class ReportsStat extends StatWidget
{
    protected static string $title = 'Late payments';

    protected static ?string $permission = 'reports.view';

    protected static int $order = -5;

    protected static bool $lazy = false;

    protected function stat(): Stat
    {
        return Stat::make(3)->previous(0)->increaseIsGood(false);
    }
}
