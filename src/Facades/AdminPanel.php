<?php

namespace BrendonPietro\AdminPanel\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \BrendonPietro\AdminPanel\AdminPanel menu(\Closure $builder)
 * @method static array<int, \Closure> menuBuilders()
 * @method static \BrendonPietro\AdminPanel\AdminPanel icons(string $directory)
 * @method static \BrendonPietro\AdminPanel\Icons\IconRegistry iconRegistry()
 *
 * @see \BrendonPietro\AdminPanel\AdminPanel
 */
class AdminPanel extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \BrendonPietro\AdminPanel\AdminPanel::class;
    }
}
