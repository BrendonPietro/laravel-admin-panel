<?php

use BrendonPietro\AdminPanel\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::prefix(config('admin-panel.path'))
    ->middleware(config('admin-panel.middleware'))
    ->name('admin-panel.')
    ->group(function () {
        if (config('admin-panel.dashboard.enabled')) {
            Route::get('/', DashboardController::class)->name('dashboard');
        }
    });
