<?php

use BrendonPietro\AdminPanel\Auth\AccountSecurity;
use BrendonPietro\AdminPanel\Http\Controllers\AccessPageController;
use BrendonPietro\AdminPanel\Http\Controllers\AuditPageController;
use BrendonPietro\AdminPanel\Http\Controllers\Auth\AuthPageController;
use BrendonPietro\AdminPanel\Http\Controllers\Auth\RecoveryController;
use BrendonPietro\AdminPanel\Http\Controllers\DashboardController;
use BrendonPietro\AdminPanel\Http\Controllers\ExportController;
use BrendonPietro\AdminPanel\Http\Controllers\ImportController;
use BrendonPietro\AdminPanel\Http\Controllers\ProfileController;
use BrendonPietro\AdminPanel\Http\Controllers\SecurityPageController;
use BrendonPietro\AdminPanel\Http\Controllers\SessionController;
use BrendonPietro\AdminPanel\Http\Controllers\SettingsPageController;
use BrendonPietro\AdminPanel\Http\Middleware\RedirectIfAuthenticated;
use Illuminate\Support\Facades\Route;
use Laravel\Fortify\Http\Controllers\AuthenticatedSessionController;
use Laravel\Fortify\Http\Controllers\NewPasswordController;
use Laravel\Fortify\Http\Controllers\PasswordResetLinkController;
use Laravel\Fortify\Http\Controllers\TwoFactorAuthenticatedSessionController;

Route::prefix(config('admin-panel.path'))
    ->name('admin-panel.')
    ->group(function () {
        $accountSecurity = AccountSecurity::enabled();

        // Sign-in screens (guests only). The POST routes are handled by Laravel Fortify.
        Route::middleware([...config('admin-panel.middleware'), RedirectIfAuthenticated::class])->group(function () use ($accountSecurity) {
            Route::get('login', [AuthPageController::class, 'login'])->name('login');
            Route::post('login', [AuthenticatedSessionController::class, 'store'])->name('login.store');

            Route::get('forgot-password', [AuthPageController::class, 'forgotPassword'])->name('password.request');
            Route::post('forgot-password', [$accountSecurity ? RecoveryController::class : PasswordResetLinkController::class, 'store'])
                ->middleware('throttle:admin-panel.password-reset')
                ->name('password.email');

            if (! $accountSecurity) {
                Route::get('reset-password/{token}', [AuthPageController::class, 'resetPassword'])->name('password.reset');
                Route::post('reset-password', [NewPasswordController::class, 'store'])->name('password.update');
            }

            if (config('admin-panel.auth.two_factor.enabled')) {
                Route::get('two-factor-challenge', [AuthPageController::class, 'twoFactorChallenge'])->name('two-factor.login');
                Route::post('two-factor-challenge', [TwoFactorAuthenticatedSessionController::class, 'store'])
                    ->middleware('throttle:admin-panel.two-factor')
                    ->name('two-factor.login.store');
            }
        });

        // The recovery link, whoever is signed in on this browser.
        if ($accountSecurity) {
            Route::controller(RecoveryController::class)->middleware(config('admin-panel.middleware'))->group(function () {
                Route::get('reset-password', 'link')->name('password.reset');
                Route::get('new-password', 'edit')->name('password.choose');

                Route::middleware('throttle:admin-panel.recovery-link')->group(function () {
                    Route::post('reset-password', 'open')->name('password.open');
                    Route::post('new-password', 'update')->name('password.update');
                });
            });
        }

        // Panel pages: the "admin-panel" middleware group requires a signed-in user.
        Route::middleware('admin-panel')->group(function () use ($accountSecurity) {
            Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

            Route::get('profile', ProfileController::class)->name('profile');

            // Renews the session of an open panel (resources/js/session.js).
            Route::get('session', SessionController::class)->name('session');

            if (config('admin-panel.dashboard.enabled')) {
                Route::get('/', DashboardController::class)->name('dashboard');
            }

            if (config('admin-panel.access.enabled')) {
                Route::controller(AccessPageController::class)->group(function () {
                    Route::get('users', 'users')->middleware('can:users.view')->name('users.index');
                    Route::get('users/create', 'createUser')->middleware('can:users.create')->name('users.create');
                    Route::get('users/{user}/edit', 'editUser')->middleware('can:users.update')->name('users.edit');

                    Route::get('roles', 'roles')->middleware('can:roles.view')->name('roles.index');
                    Route::get('roles/create', 'createRole')->middleware('can:roles.create')->name('roles.create');
                    Route::get('roles/{role}/edit', 'editRole')->middleware('can:roles.update')->name('roles.edit');
                });
            }

            if (config('admin-panel.audit.enabled')) {
                Route::controller(AuditPageController::class)->middleware('can:audit.view')->group(function () {
                    Route::get('audit', 'index')->name('audit.index');
                    Route::get('audit/{log}', 'show')->whereNumber('log')->name('audit.show');
                });
            }

            if ($accountSecurity && config('admin-panel.audit.enabled')) {
                Route::get('security', SecurityPageController::class)->name('security.index');
            }

            if (config('admin-panel.settings.enabled')) {
                Route::get('settings', SettingsPageController::class)->middleware('can:settings.view')->name('settings');
            }

            // Spreadsheet imports (each importer checks its own permission).
            Route::controller(ImportController::class)->group(function () {
                Route::get('import/{importer}', 'show')->name('imports.show');
                Route::get('import/{importer}/template', 'template')->name('imports.template');
                Route::get('imports/{import}/errors', 'errors')->whereNumber('import')->name('imports.errors');
            });

            // The signed-in user's queued table exports.
            Route::controller(ExportController::class)->group(function () {
                Route::get('exports', 'index')->name('exports.index');
                Route::get('exports/{export}/download', 'download')->whereNumber('export')->name('exports.download');
            });

            // Unknown panel URLs: matched after every other route (the app's too),
            // so guests go to the login and users get the panel's 404 page.
            if (config('admin-panel.error_pages')) {
                Route::fallback(fn () => abort(404))->name('fallback');
            }
        });
    });
