<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | URL prefix under which the admin panel is served (e.g. /admin) and the
    | base middleware of every panel route. Panel pages also get the
    | "admin-panel" middleware group, which adds the login check (see Auth).
    |
    */

    'path' => env('ADMIN_PANEL_PATH', 'admin'),

    'middleware' => ['web'],

    /*
    |--------------------------------------------------------------------------
    | Error pages
    |--------------------------------------------------------------------------
    |
    | Shows "access denied" (403) and "page not found" (404) inside the panel
    | layout, in the panel language, for URLs under `path`. Unknown panel
    | URLs also require a signed-in user. Set to false to keep the app's own
    | error pages.
    |
    */

    'error_pages' => true,

    /*
    |--------------------------------------------------------------------------
    | Auth
    |--------------------------------------------------------------------------
    |
    | The panel signs users in with Laravel Fortify, on the screens of the
    | panel. `guard` and `passwords` name an auth guard and a password
    | broker from config/auth.php. `home` is where users land after signing
    | in (null: the panel home). Two-factor authentication (TOTP) can be
    | turned off, or be `required` before any panel page is shown.
    |
    */

    'auth' => [
        'guard' => env('ADMIN_PANEL_GUARD', 'web'),
        'passwords' => env('ADMIN_PANEL_PASSWORDS', 'users'),
        'home' => null,
        'two_factor' => [
            'enabled' => env('ADMIN_PANEL_TWO_FACTOR', true),
            'required' => env('ADMIN_PANEL_TWO_FACTOR_REQUIRED', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Users, roles and permissions
    |--------------------------------------------------------------------------
    |
    | Screens to manage users and roles, with the "Access" menu group and the
    | users.* and roles.* permissions. The app declares its own permissions
    | with AdminPanel::permissions() (see the README).
    |
    */

    'access' => [
        'enabled' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit log
    |--------------------------------------------------------------------------
    |
    | Who changed what and when: models with the Auditable trait (users and
    | roles already have it), sign-in and security events, settings changes
    | and the app's own events (AdminPanel::audit()). `exclude` lists
    | attributes never logged, besides each model's $hidden ones. Entries
    | older than `retention_days` are deleted by `admin-panel:audit-prune`
    | (null keeps them forever).
    |
    */

    'audit' => [
        'enabled' => env('ADMIN_PANEL_AUDIT', true),
        'retention_days' => 365,
        'exclude' => [
            'password',
            'remember_token',
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_confirmed_at',
            'created_at',
            'updated_at',
            'deleted_at',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Settings
    |--------------------------------------------------------------------------
    |
    | The settings screen for the values the app declares with
    | AdminPanel::settings(). Values are read with settings('group.name').
    |
    */

    'settings' => [
        'enabled' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Brand
    |--------------------------------------------------------------------------
    |
    | Name and logo shown in the sidebar. `logo` is a URL or a path relative
    | to the public directory; when null, the name is shown instead.
    |
    */

    'brand' => [
        'name' => env('ADMIN_PANEL_NAME', env('APP_NAME', 'Laravel')),
        'logo' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Assets
    |--------------------------------------------------------------------------
    |
    | Vite entry points loaded by the panel layout. The stylesheet must @use
    | the package's resources/scss/admin-panel.scss and the script must
    | import resources/js/admin-panel.js (see the README).
    |
    */

    'vite' => [
        'entries' => ['resources/scss/admin.scss', 'resources/js/admin.js'],
        'build_directory' => 'build',
    ],

    /*
    |--------------------------------------------------------------------------
    | Toasts
    |--------------------------------------------------------------------------
    |
    | `durations`: milliseconds each type stays on screen (null keeps it open
    | until closed). `limit`: how many toasts are stacked at most.
    | `session_keys`: plain Laravel flash keys also shown as toasts, so
    | redirect()->with('success', '…') works out of the box.
    |
    */

    'toasts' => [
        'durations' => [
            'success' => 5000,
            'info' => 5000,
            'warning' => 8000,
            'error' => null,
        ],
        'limit' => 5,
        'session_keys' => [
            'success' => 'success',
            'error' => 'error',
            'warning' => 'warning',
            'info' => 'info',
            'status' => 'success',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Forms
    |--------------------------------------------------------------------------
    |
    | <x-admin-panel::currency> stores amounts as integers in the minor unit
    | (cents when `decimals` is 2) and shows `symbol` before the field.
    | Decimal and thousands separators come from the translations.
    |
    */

    'forms' => [
        'currency' => [
            'symbol' => env('ADMIN_PANEL_CURRENCY_SYMBOL', '$'),
            'decimals' => 2,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Dashboard
    |--------------------------------------------------------------------------
    |
    | The panel home (route "admin-panel.dashboard"). Point `view` to an app
    | view to replace the placeholder page.
    |
    */

    'dashboard' => [
        'enabled' => true,
        'view' => 'admin-panel::pages.dashboard',
    ],

];
