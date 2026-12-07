<?php

namespace BrendonPietro\AdminPanel\Tests;

use BrendonPietro\AdminPanel\AdminPanelServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [
            AdminPanelServiceProvider::class,
        ];
    }
}
