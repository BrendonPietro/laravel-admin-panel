<?php

namespace BrendonPietro\AdminPanel\Tests\Dashboard;

use BrendonPietro\AdminPanel\Dashboard\ListWidget;
use RuntimeException;

class BrokenList extends ListWidget
{
    protected static string $title = 'Broken';

    protected function items(): iterable
    {
        throw new RuntimeException('The database is down.');
    }
}
