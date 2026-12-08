<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    |
    | URL prefix under which the admin panel is served (e.g. /admin) and the
    | middleware applied to every panel route. Authentication is added to
    | this list once the panel's login is in place.
    |
    */

    'path' => env('ADMIN_PANEL_PATH', 'admin'),

    'middleware' => ['web'],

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
    | the package's resources/scss/admin-panel.scss (see the README).
    |
    */

    'vite' => [
        'entries' => ['resources/scss/admin.scss'],
        'build_directory' => 'build',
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
