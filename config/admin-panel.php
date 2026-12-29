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
    | Changing screens without reloading
    |--------------------------------------------------------------------------
    |
    | Off by default. When `enabled`, the menu, the panel's links and the
    | redirects after saving change screens with Livewire's wire:navigate:
    | the header and the menu stay put, and the menu's pages are fetched ahead
    | on hover. Back and forward, sign-out, files and links that leave the
    | panel load normally. `except` lists what else must: paths after the
    | panel's, where * stands for anything ('orders-pdf', 'reports-*'). See
    | the README.
    |
    */

    'navigate' => [
        'enabled' => env('ADMIN_PANEL_NAVIGATE', false),
        'except' => [],
    ],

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
    | `login` is what users type to sign in: "email" or "username", which
    | needs the users.username column (see the README). `email_optional`
    | lets users with a username have no e-mail: they can't reset a
    | forgotten password by themselves.
    |
    */

    'auth' => [
        'guard' => env('ADMIN_PANEL_GUARD', 'web'),
        'passwords' => env('ADMIN_PANEL_PASSWORDS', 'users'),
        'home' => null,
        'login' => env('ADMIN_PANEL_LOGIN', 'email'),
        'email_optional' => env('ADMIN_PANEL_EMAIL_OPTIONAL', false),
        'two_factor' => [
            'enabled' => env('ADMIN_PANEL_TWO_FACTOR', true),
            'required' => env('ADMIN_PANEL_TWO_FACTOR_REQUIRED', false),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Account security
    |--------------------------------------------------------------------------
    |
    | Off by default. When `enabled`: the recovery link is asked for with the
    | username or the e-mail and sent by the queue (`queue_connection` and
    | `queue`, null = the app's default), at most `links_per_hour` for each
    | account; a new password signs out every other device and is told by
    | e-mail; only super admins change someone else's password; and they get
    | the "Sign-ins and passwords" screen. Its entries are deleted after
    | `retention_days` by `admin-panel:audit-prune` (null: only with the rest
    | of the audit log). `anonymize_ip` keeps IP addresses without their
    | last part. See the README.
    |
    */

    'account_security' => [
        'enabled' => env('ADMIN_PANEL_ACCOUNT_SECURITY', false),
        'queue_connection' => null,
        'queue' => null,
        'links_per_hour' => 3,
        'retention_days' => 180,
        'anonymize_ip' => true,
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
    | Imports
    |--------------------------------------------------------------------------
    |
    | Spreadsheet imports (AdminPanel::importer()). Files are kept in
    | `directory` on `disk` for the error report. Rows are read `chunk_size`
    | at a time; files with more than `queue_after_rows` rows are analyzed
    | and imported in the queue (`queue_connection` / `queue`, null = the
    | app's default) while the screen shows the progress.
    |
    */

    'imports' => [
        'disk' => 'local',
        'directory' => 'admin-panel/imports',
        'max_file_size_kb' => 10240,
        'chunk_size' => 500,
        'queue_after_rows' => 1000,
        'queue_connection' => null,
        'queue' => null,
        'preview_rows' => 10,
        'listed_errors' => 50,
        // Files of older imports are deleted by admin-panel:spreadsheets-prune (0 = keep).
        'keep_files_days' => 30,
    ],

    /*
    |--------------------------------------------------------------------------
    | Exports
    |--------------------------------------------------------------------------
    |
    | Table exports (TableComponent::exporting()). Rows are read `chunk_size`
    | at a time; exports with more than `queue_after_rows` rows are written
    | in the queue and kept in `directory` on `disk` for `keep_days` days
    | (admin-panel:spreadsheets-prune). PDFs are built in memory, so they are
    | limited to `pdf_max_rows`, and turn landscape above
    | `pdf_landscape_after_columns` columns.
    |
    */

    'exports' => [
        'disk' => 'local',
        'directory' => 'admin-panel/exports',
        'chunk_size' => 500,
        'queue_after_rows' => 1000,
        'queue_connection' => null,
        'queue' => null,
        'keep_days' => 7,
        'csv_delimiter' => ';',
        'pdf_max_rows' => 2000,
        'pdf_paper' => 'a4',
        'pdf_landscape_after_columns' => 6,
    ],

    /*
    |--------------------------------------------------------------------------
    | Spreadsheets
    |--------------------------------------------------------------------------
    |
    | Colors (RRGGBB) of the spreadsheets the panel writes: templates, error
    | reports and exports.
    |
    */

    'spreadsheets' => [
        'colors' => [
            'header_background' => '334155',
            'header_border' => '1E293B',
            'error_background' => 'FDE8E8',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Notices
    |--------------------------------------------------------------------------
    |
    | A standing note about the whole installation (e.g. "this is a
    | demonstration"): `notice` on every panel screen, `sign_in_notice` on the
    | sign-in screens. A text or a translation key; null shows nothing.
    |
    */

    'notice' => null,
    'sign_in_notice' => null,

    /*
    |--------------------------------------------------------------------------
    | Theme
    |--------------------------------------------------------------------------
    |
    | `dark_mode`: the panel and the sign-in screens have a dark theme. Until
    | the person chooses with the button in the header (in the user menu on
    | phones), it follows the device; the choice is kept in the browser. Its
    | colors come from the SCSS tokens (see the README). Set to false if the
    | app's own screens don't use the tokens yet.
    |
    */

    'theme' => [
        'dark_mode' => env('ADMIN_PANEL_DARK_MODE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Brand
    |--------------------------------------------------------------------------
    |
    | Name and logo shown in the header. `logo` is a URL or a path relative
    | to the public directory, made to be read on a light background; when
    | null, the name is shown instead. `logo_dark` takes its place in the
    | dark theme (without it, `logo` shows in both). `show_name` writes the
    | name beside the logo, on larger screens.
    |
    | `sign_in_logo` is a logo for the sign-in screens only, shown larger than
    | `logo` (e.g. the full logo with its tagline, too tall for the header),
    | with `sign_in_logo_dark` for the dark theme. When null, the sign-in
    | screens show `logo`, or the name.
    |
    | `app_icons` are the icons of the browser tab and of a phone's home
    | screen (URLs or paths in the public directory); what is left null gets
    | no tag. `png` maps a size in pixels to its file, `manifest` is a web app
    | manifest (where the 192, 512 and maskable icons are listed).
    |
    */

    'brand' => [
        'name' => env('ADMIN_PANEL_NAME', env('APP_NAME', 'Laravel')),
        'logo' => null,
        'logo_dark' => null,
        'show_name' => true,
        'sign_in_logo' => null,
        'sign_in_logo_dark' => null,
        'app_icons' => [
            'favicon' => null,      // favicon.ico
            'png' => [],            // [16 => 'icons/icon-16.png', 32 => 'icons/icon-32.png']
            'apple_touch' => null,  // 180 × 180
            'manifest' => null,
            'theme_color' => null,
        ],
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
    | Tables
    |--------------------------------------------------------------------------
    |
    | `filters_in_sight` shows the filters of every table above the rows at all
    | times, instead of behind the "Filters" button (the package's own screens
    | too). A table says otherwise with its `$filtersInSight` property.
    |
    | `filters_on_phones` says what happens to them on a phone: with `primary`,
    | the filters marked primary() stay in sight and the others wait under "More
    | filters"; with `button`, all of them wait behind a "Filters" button, so the
    | list starts near the top.
    |
    */

    'tables' => [
        'filters_in_sight' => false,
        'filters_on_phones' => 'primary',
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
    | The panel home (route "admin-panel.dashboard"): a grid of the widgets
    | listed here and added with AdminPanel::widgets() (classes extending
    | Dashboard\StatWidget, ListWidget or ChartWidget). Point `view` to an
    | app view to replace the page.
    |
    */

    'dashboard' => [
        'enabled' => true,
        'view' => 'admin-panel::pages.dashboard',
        'widgets' => [],
    ],

];
