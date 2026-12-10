<?php

namespace BrendonPietro\AdminPanel\Tests\Dashboard;

use BrendonPietro\AdminPanel\Dashboard\ListItem;
use BrendonPietro\AdminPanel\Dashboard\ListWidget;

class TeamList extends ListWidget
{
    protected static string $title = 'Newest members';

    protected static int $limit = 3;

    /** @var list<ListItem> */
    public static array $items = [];

    protected function items(): iterable
    {
        return static::$items;
    }

    protected function viewAllUrl(): ?string
    {
        return '/admin/users';
    }
}
