# Laravel Admin Panel

[![Tests](https://github.com/BrendonPietro/laravel-admin-panel/actions/workflows/tests.yml/badge.svg)](https://github.com/BrendonPietro/laravel-admin-panel/actions/workflows/tests.yml)

A fully custom, reusable admin panel for Laravel 13, built from scratch with no UI framework:

- SCSS design system (tokens, grid, utilities) with per-project theming (colors and logo), light and dark
- Responsive layout: header, menu that opens and closes with collapsible sections, breadcrumbs, page header
- Blade + Livewire + Alpine.js components: forms, tables, modals, toasts
- Authentication (login, password reset, optional 2FA)
- Users, roles and permissions (own implementation, integrated with Laravel Gates/Policies)
- Audit log, typed settings
- Excel/CSV importer with downloadable templates, Excel/PDF exporter
- Dashboard widgets (Chart.js)
- Fully translatable (`en` and `pt_BR` included)

Versions follow [semantic versioning](https://semver.org/): a change that breaks an app using the package only ships in a new major version. Every change is in the [CHANGELOG](CHANGELOG.md).

## Screenshots

From a demonstration app with made-up data, themed by that app.

| Sign-in | Dashboard |
|---|---|
| ![Sign-in screen](docs/screenshots/sign-in.png) | ![Dashboard with widgets and charts](docs/screenshots/dashboard.png) |

| Dark theme |
|---|
| ![The same dashboard in the dark theme](docs/screenshots/dashboard-dark.png) |

| Table with filters in sight | Role permissions |
|---|---|
| ![Data table with search and filters above the rows](docs/screenshots/table.png) | ![Permission matrix of a role](docs/screenshots/roles.png) |

| Audit log | On a phone |
|---|---|
| ![Audit log list](docs/screenshots/audit.png) | <img src="docs/screenshots/table-phone.png" alt="The same table on a phone, one card per row" width="260"> <img src="docs/screenshots/dashboard-phone.png" alt="The dashboard on a phone" width="260"> |

## Requirements

- PHP 8.4 or 8.5
- Laravel 13

## Installation

> The package is **not on Packagist**: install it straight from GitHub.

Add the repository and the requirement to your app's `composer.json`:

```json
{
    "repositories": [
        {
            "type": "vcs",
            "url": "https://github.com/BrendonPietro/laravel-admin-panel"
        }
    ],
    "require": {
        "brendonpietro/laravel-admin-panel": "^1.0"
    }
}
```

Then run:

```bash
composer update brendonpietro/laravel-admin-panel
```

The service provider is registered automatically through package auto-discovery.

Publish the config file (optional):

```bash
php artisan vendor:publish --tag=admin-panel-config
```

Translations and views can be published with the `admin-panel-lang` and `admin-panel-views` tags.

## Upgrading from 1.0.0

1.1.0 changes how the panel looks. No view, token or option was removed; views you published keep the old layout. Rebuild your assets (`npm run build`) and check:

- **The logo.** `brand.logo` moved from the dark sidebar to the light header. A logo made for a dark background vanishes there: give one for light backgrounds as `logo`, and the light drawing as `logo_dark` for the dark theme.
- **The dark theme**, on by default and following the device. Open your own screens in it: fixed colors need the tokens (`ap.token('surface')`, `ap.token('text-color')`…).

To turn the dark theme off:

```dotenv
ADMIN_PANEL_DARK_MODE=false
```

or, in a published `config/admin-panel.php`, `'theme' => ['dark_mode' => false]`.

## Styles and theming

The package ships SCSS sources, compiled by your app's Vite. Install `sass` (`npm install -D sass`), create `resources/scss/admin.scss` and pass any token from [`resources/scss/_settings.scss`](resources/scss/_settings.scss) to theme the panel:

```scss
@use '../../vendor/brendonpietro/laravel-admin-panel/resources/scss/admin-panel' as ap with (
    $primary: #0f3d5e,
    $accent: #e76f51,
    $sidebar-bg: #0f3d5e,
    $sidebar-accent: #e76f51,
);
```

Create `resources/js/admin.js` too, which loads the panel's script (modals, confirmation dialog, toasts and dashboard charts; it registers Alpine components and relies on the Alpine bundled with Livewire; dashboard charts also need Chart.js, see [Chart.js setup](#chartjs-setup)):

```js
import '../../vendor/brendonpietro/laravel-admin-panel/resources/js/admin-panel.js';
```

Add both files to the `input` list of `laravel-vite-plugin` in `vite.config.js`. The panel layout loads the entries listed in `admin-panel.vite.entries` (default: `resources/scss/admin.scss` and `resources/js/admin.js`).

`$primary` alone is enough: surfaces, texts, the sidebar, the header and the whole dark theme are derived from it, with the contrast of WCAG AA. Give any other token to have it as you want:

| Tokens | What they paint |
|---|---|
| `$body-bg`, `$surface`, `$field-bg`, `$surface-muted` | page and header, cards and dialogs, fields and open lists, hover |
| `$text-color`, `$text-muted`, `$text-quiet` | text, secondary text, captions and the icons inside fields |
| `$border-color`, `$control-border`, `$selected-bg` | dividers, the border of checkboxes and radios, selected rows |
| `$primary-text`, `$focus-ring-color`, `$option-hover-bg` | the primary color as text and icon, the focus ring, hover in menus and open lists |
| `$topbar-bg`, `$topbar-color`, `$topbar-border-color` | the header |
| `$sidebar-bg`, `$sidebar-fg`, `$sidebar-accent` | the menu and its badges |
| `$field-height`, `$field-line-height` (and `…-small-screens`) | every measure of a field and button comes from these two |
| `$card-radius`, `$toast-radius`, `$topbar-height`, `$sidebar-width`, `$topbar-logo-height` | shapes and frame |
| `$contrast-colors` | the text on a theme color, e.g. `('primary': #faf6ef)` |

### Dark theme

The panel and the sign-in screens have a dark theme. Until the person chooses with the button in the header (an item of the user menu on phones), it follows the device; the choice stays in the browser, and the page opens in the right theme with no flash. Printing, PDFs and e-mails are always light.

At night the header takes the page color and the menu the card color. A dark `primary` may be only a button fill: text, links, icons and rings then take `primary-text`, a lighter tone of it, unless you give `link-color` or `focus-ring-color`.

Its colors are derived from the light ones. Give your own, by the name of the `--ap-*` token without the prefix, in one map; what depends on a given color follows it:

```scss
@use '../../vendor/brendonpietro/laravel-admin-panel/resources/scss/admin-panel' as ap with (
    $primary: #0f766e,
    $dark: (
        'body-bg': #101312,
        'surface': #171b1a,
        'primary': #7dd3c8,
    ),
);
```

Your own screens follow the theme when their styles use the tokens (`ap.token('surface')`, `ap.token('text-color')`, `ap.token('primary-100')`…): fixed colors stay as written. Turn the dark theme off with `admin-panel.theme.dark_mode` while some screen is not ready. A chart built by your own script can redraw on the `ap:theme-changed` window event.

Every token is also available at runtime as a CSS custom property (`--ap-primary`, `--ap-primary-600`, `--ap-space-4`…), and the forwarded helpers can be used in your own SCSS: `ap.token('primary-600')`, `@include ap.up('md') { … }`.

All classes are prefixed with `ap-`: layout (`ap-grid`, `ap-col-md-6`), components (`ap-card`, `ap-btn ap-btn--primary`) and utilities (`ap-mt-4`, `ap-d-md-flex`, `ap-text-muted`).

## Layout

Wrap panel pages in the layout component. The sidebar, topbar, page title and breadcrumbs (with a link to the panel home) come with it:

```blade
<x-admin-panel::layout title="Orders" :breadcrumbs="['Orders']">
    <x-slot:actions>
        <a href="{{ route('orders.create') }}" class="ap-btn ap-btn--primary">New order</a>
    </x-slot:actions>

    <x-admin-panel::card title="Today">
        …
    </x-admin-panel::card>
</x-admin-panel::layout>
```

Breadcrumb items are strings or `['label' => …, 'url' => …]` arrays; the last one is the current page. Other slots: `head`, `scripts`, `topbar` and `sidebarFooter`.

The header holds the menu button, the logo and name, the theme switch and the user. On large screens the button tucks the menu away (the choice stays in the browser) and only the content scrolls; on small ones the menu slides over the page and closes with the button, a click on the page or Esc. Titled menu groups open and close: the group of the current page opens by itself, the others stay as they were left.

The brand comes from `admin-panel.brand`. `logo` is shown in the header, so make it for a light background; `logo_dark` takes its place in the dark theme, and `show_name` writes the name beside it on large screens. `brand.sign_in_logo` (with `sign_in_logo_dark`) puts another logo on the sign-in screens, shown larger (up to 16 × 11 rem), with the brand name as its alternative text; without it, those screens show `brand.logo` or the name.

Inputs and native selects take an `icon` at their start:

```blade
<x-admin-panel::input name="email" type="email" label="E-mail" icon="mail" />
```

A field shows its state at its end by itself: a warning when invalid, a lock when read-only, a calendar for dates. A prefix or suffix (`R$`, `kg`) sits inside the field.

The icons of the browser tab and of a phone's home screen come from `brand.app_icons` (URLs or paths in `public/`; what is left out gets no tag):

```php
'app_icons' => [
    'favicon' => 'favicon.ico',
    'png' => [16 => 'icons/icon-16.png', 32 => 'icons/icon-32.png'],
    'apple_touch' => 'icons/apple-touch-icon.png',
    'manifest' => 'icons/manifest.webmanifest', // lists the 192, 512 and maskable icons
    'theme_color' => '#ffffff',
],
```

The panel's screens include them by themselves; `<x-admin-panel::app-icons />` puts the same tags in the app's own pages.

### Changing screens without reloading

Off by default. Turn it on and the panel changes screens with Livewire's `wire:navigate`: the header and the menu stay put, only the content changes.

```php
'navigate' => [
    'enabled' => true,          // or ADMIN_PANEL_NAVIGATE=true in .env
    'except' => ['orders/*/pdf'], // paths after the panel's that must load normally
],
```

Rebuild your assets (`npm run build`). What it does:

- The menu's entries are fetched ahead when the pointer rests on them. Other links are not, since a link may do something when it is opened.
- Every link to a panel page changes screens this way, and so do the redirects of Livewire components (after saving, for instance).
- The menu keeps its scroll, with the current page's entry in sight, also when a page is opened by its address. The group of the current page opens by itself and closes again when the person leaves it, unless they had opened it; what they opened or closed by hand stays so. The theme and the tucked menu stay as they were.
- The content takes the focus and screen readers hear the new page's title.
- These load normally: back and forward (the copy kept in memory would show old records), forms posted by the browser (sign-out), links with `target` or `download`, links to other sites or outside the panel, the panel's own file downloads, and what you list in `except` or mark with `data-ap-reload` (on the link or around it).
- When the answer is not a panel page (the session ended, the app's own error page, a file) or the assets changed, the page is loaded again as usual.

Before turning it on, check the app's own scripts: a page is no longer a fresh start. Register Alpine components and listeners once (on `alpine:init`), not on `DOMContentLoaded`; inline scripts in a page run again on each visit; a timer or a listener on `window` or `document` started by a screen has to be stopped when it goes (use an Alpine component's `destroy()`). List in `except` every address that answers with a file, and any that changes something when opened.

## Authentication

The panel signs users in with [Laravel Fortify](https://github.com/laravel/fortify) as the backend (password hashing and reset, rate limiting, TOTP two-factor authentication), on the panel's own screens:

- sign in with e-mail (or a [username](#signing-in-with-a-username)) and password, with "remember me" and a lock after 5 wrong attempts per minute;
- "forgot password" e-mail with a reset link (the e-mail uses the panel's layout and translations);
- optional two-factor authentication per user: QR code plus a confirmation code to turn it on, 8 recovery codes, and the password to turn it off or see the codes;
- "My profile" page (user menu in the topbar): name, e-mail, password and two-factor authentication;
- sign out from the user menu.

There is no public sign-up: users are created with a command (and later from the panel itself).

**1. Prepare the user model.** Use the `AdminPanelUser` trait next to `Notifiable`:

```php
use BrendonPietro\AdminPanel\Auth\AdminPanelUser;

class User extends Authenticatable
{
    use AdminPanelUser, Notifiable;
}
```

**2. Add the two-factor and `active` columns** to the `users` table (the same tag publishes the roles and permissions tables):

```bash
php artisan vendor:publish --tag=admin-panel-migrations
php artisan migrate
```

After updating the package, publishing again copies every migration with new dates, including the ones you already ran: keep only the new ones.

**3. Create the first user**, interactively or with options (`--super-admin` gives the super admin role, see below):

```bash
php artisan admin-panel:user
php artisan admin-panel:user --name="Ada Lovelace" --email=ada@example.com --password="a long password" --super-admin
```

Configure mail delivery as usual (`MAIL_MAILER=log` writes the e-mails to the log during development).

### Signing in with a username

By default users sign in with their e-mail. To use a username instead, publish and run its migration, which adds a nullable, unique `users.username` column, **before** changing the option:

```bash
php artisan vendor:publish --tag=admin-panel-username-migration
php artisan migrate
```

```php
'auth' => [
    // ...
    'login' => 'username',
],
```

- **Usernames** have 3 to 50 letters without accents, numbers, dots, hyphens and underscores, and start with a letter or a number. Upper and lower case are the same: they are saved in lower case. The user's name stays a separate field.
- **Existing users** have no username yet and keep signing in with their e-mail, typed in the same field, until they get one on the users screen or on "My profile". From then on only the username signs them in. A username can be changed, but not taken away.
- **Who changes it**: whoever creates the user chooses it; later, only the user and super admins.
- The username is on the login, users and profile screens, in the users search and in the audit log. The lock after wrong attempts, the two-factor authentication and the inactive users work as before, and the error message doesn't tell whether the user exists.
- The commands take it too: `admin-panel:user --name="Ada Lovelace" --username=ada` and `admin-panel:super-admin ada`.
- "Forgot password" still goes by e-mail.

Users may also have **no e-mail** (e.g. a shared computer, or people who won't give a personal one). It needs a second migration, which makes `users.email` nullable, and `'email_optional' => true`:

```bash
php artisan vendor:publish --tag=admin-panel-optional-email-migration
php artisan migrate
```

Someone without an e-mail can't reset a forgotten password: a user who may edit them (a super admin, with [account security](#account-security)) sets a new one on the users screen. Code of the app that uses `$user->email` must expect `null`, and so must going back to the e-mail login: give everyone an e-mail first.

Apps that published the package's views need to publish the sign-in, user and profile ones again to get the new field.

### Account security

Off by default. `'account_security' => ['enabled' => true]` (or `ADMIN_PANEL_ACCOUNT_SECURITY=true`) changes how passwords are recovered and changed:

- **Forgot password** takes the e-mail or, in the "username" mode, the username too. The answer is always the same, whether or not the account exists, is active or has an e-mail, and everything that depends on it runs in the queue. Without a queue (`sync`) it runs after the answer is sent.
- **The link** is built on `app.url`, never on the request's `Host`. Its token comes after the `#`, so it is in no server log and no `Referer`; only its hash is saved. It works once, for `auth.passwords.*.expire` minutes, and ends when a new one is asked for or the password or e-mail changes. Opening it needs JavaScript.
- **Limits**: 5 requests a minute and 20 an hour from an IP address, and `links_per_hour` (3) for each account, one a minute.
- **A new password** signs out every other device, "remember me" included, keeps the two-factor authentication on and is told by e-mail. Recovering it doesn't sign in.
- **Only super admins change someone else's password**, on the user's page and giving their own, or send the recovery link from there. Whoever has `users.update` no longer sees a password field, nor changes the e-mail of others, which is where the link goes. Everyone changes their own on "My profile".
- **"Sign-ins and passwords"**, in the "Access" menu, only for super admins: sign-ins, wrong attempts, locks, recovery requests, e-mails sent or failed, links refused and password changes (by whom and how), filtered by person, event and period. These entries also leave the audit screen of who isn't a super admin. What was typed to sign in or recover is never saved, because people type their password there by mistake.
- **IP addresses** in the audit log lose their last part (`anonymize_ip`), and these entries are deleted after `retention_days` (180) by `admin-panel:audit-prune`, or by `admin-panel:audit-prune --security` alone.

Run a queue worker for `account_security.queue` and set up a mail server: in production, the `log` and `array` mailers are refused, since they would keep the link. Another sender than `mail.from`, in both modes:

```php
AdminPanel::mailFrom(fn () => new Address(settings('mail.address'), settings('mail.name')));
```

People already signed in stay signed in when the mode is turned on. Links sent before it stop working: ask for a new one.

### Staying signed in

An open panel doesn't expire. While the page is visible it renews the session every 10 minutes (sooner if `session.lifetime` is shorter than 20), again when the person comes back to the tab, and before sending anything from a page that sat longer than that. A request refused for a lost session is sent once more after renewing; with "remember me" the person doesn't notice.

Only when they really have to sign in again does a notice show. The page stays as it was, with what they typed: they sign in on another tab and come back.

Renewing is a panel request like any other, so a deactivated user, a password changed elsewhere (account security) or a required second factor are refused. How long a closed or idle panel stays signed in is Laravel's `SESSION_LIFETIME`.

Note that Laravel's sign-out gives the user a new "remember me" token, so signing out on one device ends "remember me" on the others.

### Protected routes

Every panel route requires a signed-in user. Put your own panel pages in the `admin-panel` middleware group, which adds the login check (and the two-factor requirement, when on) to `admin-panel.middleware`:

```php
Route::middleware('admin-panel')->prefix('admin')->group(function () {
    Route::get('orders', OrderController::class)->name('orders.index');
});
```

Guests are sent to `admin-panel.login` and come back to the page they asked for after signing in.

### Error pages

Under `admin-panel.path`, "access denied" (403) and "page not found" (404) are shown inside the panel layout, in the panel language, with a button back to the panel home. Unknown panel URLs also require a signed-in user, so guests go to the login screen. JSON requests and the app's other URLs keep the app's own error handling. Set `admin-panel.error_pages` to `false` to turn this off.

### Options

```php
'auth' => [
    'guard' => env('ADMIN_PANEL_GUARD', 'web'),          // auth guard (config/auth.php)
    'passwords' => env('ADMIN_PANEL_PASSWORDS', 'users'), // password broker (config/auth.php)
    'home' => null,                                       // where users land after signing in; null: the panel home
    'login' => env('ADMIN_PANEL_LOGIN', 'email'),         // what users type to sign in: "email" or "username"
    'email_optional' => env('ADMIN_PANEL_EMAIL_OPTIONAL', false), // users with a username may have no e-mail
    'two_factor' => [
        'enabled' => env('ADMIN_PANEL_TWO_FACTOR', true),             // false hides it everywhere
        'required' => env('ADMIN_PANEL_TWO_FACTOR_REQUIRED', false), // users without it are sent to their profile
    ],
],
```

The URL prefix of the sign-in screens is `admin-panel.path`, like the rest of the panel. The new password rules follow `Password::defaults()`, which the app can set in a service provider.

> The panel takes over Fortify in the app: it sets Fortify's guard, password broker and features, and replaces Fortify's routes with its own. Don't use Fortify for another login in the same app.

## Users, roles and permissions

An own implementation (no third-party permission package), built on Laravel's Gates:

- the app declares **permissions by module and action**: view, create, update, delete, plus custom actions;
- **roles** hold a set of permissions; users have one or more roles; a **super admin** role is allowed everything;
- permissions are plain Gate abilities (`orders.view`), so `$user->can()`, `@can`, `Gate::authorize()`, the `can:` route middleware and the sidebar menu (`->can()`) all work with them;
- what each user may do is **cached**, and the cache is refreshed whenever a role, its permissions or a user's roles change;
- **Users** and **Roles** screens (menu group "Access"), with a permission matrix per role.

Publish and run the migrations (`roles`, `permissions`, `permission_role`, `role_user`, plus `audit_logs`, `settings`, `imports` and `exports` for the audit log, settings, imports and exports) if you haven't yet:

```bash
php artisan vendor:publish --tag=admin-panel-migrations
php artisan migrate
```

The `AdminPanelUser` trait (see Authentication) adds `roles()`, `syncRoles()`, `hasRole()`, `hasPermission()`, `isSuperAdmin()` and `isActive()` to the user model.

### Active and inactive users

Deactivate users instead of deleting them, to keep their history and the records linked to them. Inactive users can't sign in (the login screen says the account is deactivated), and users deactivated while signed in are signed out on their next request. The Users screen shows the status, filters by it and has deactivate and reactivate actions; the user form has an "Active user" switch. The status is the `active` column of the `users` table.

### Declaring permissions

In a service provider's `boot()` method:

```php
use BrendonPietro\AdminPanel\Access\PermissionRegistry;
use BrendonPietro\AdminPanel\Facades\AdminPanel;

AdminPanel::permissions(function (PermissionRegistry $permissions) {
    $permissions->module('orders', 'orders.title')   // label: plain text or a translation key
        ->crud()                                      // orders.view, orders.create, orders.update, orders.delete
        ->actions(['export']);                       // orders.export (import and export have built-in labels)
});
```

Then protect routes, menu items and actions with them:

```php
Route::middleware(['admin-panel', 'can:orders.view'])->get('admin/orders', OrderController::class);

MenuItem::make('orders.title')->route('orders.index')->can('orders.view');

@can('orders.export') … @endcan
```

The package declares `users.*`, `roles.*`, `audit.view`, `settings.view` and `settings.edit` for its own screens. Abilities that are not declared are left to the app's own Gates and policies, except for super admins, who pass every check.

### Super admins

Create the first user as a super admin, or promote an existing one:

```bash
php artisan admin-panel:user --super-admin
php artisan admin-panel:super-admin ada@example.com
```

To keep the panel manageable, only super admins can give or edit super admin roles and edit super admins, users can't deactivate or delete themselves, and the last active super admin can't lose the role or be deactivated.

Set `admin-panel.access.enabled` to `false` to leave out the Users and Roles screens (roles and permissions keep working).

## Audit log

Who changed what and when, with the values before and after. The **Audit** screen (menu group "Access", permission `audit.view`) lists every entry, newest first, with filters by user, record type, event and period, and a details page that shows the changes field by field.

Publish and run the migrations (`audit_logs`) if you haven't yet:

```bash
php artisan vendor:publish --tag=admin-panel-migrations
php artisan migrate
```

What goes in:

- **model changes**: created, updated (only the fields that changed), deleted and, with soft deletes, restored, for models with the `Auditable` trait. Users and roles already have it;
- **relation changes**: a user's roles and a role's permissions, shown as added and removed;
- **security events** of the panel guard: sign-in, failed sign-in (with the e-mail or username used and the reason, never the password), sign-out, password change, two-factor authentication turned on or off, new recovery codes, user deactivated or reactivated;
- **settings changes** (see Settings);
- **the app's own events**, with `AdminPanel::audit()`.

Each entry keeps who did it (the signed-in user; "System" for commands and jobs; "Not signed in" for visitors, such as failed sign-ins), when, the IP address, the browser and the URL. The user's name and the record's title are kept too, so entries still read well after they are deleted.

```php
use BrendonPietro\AdminPanel\Audit\Auditable;

class Order extends Model
{
    use Auditable;

    // Never logged, besides admin-panel.audit.exclude and the model's $hidden attributes.
    protected array $auditExclude = ['internal_notes'];
}
```

Passwords, remember tokens, two-factor secrets and recovery codes are never logged (`admin-panel.audit.exclude`), and neither are the model's `$hidden` attributes.

Name models, fields, formats and events for the audit screens:

```php
use BrendonPietro\AdminPanel\Audit\AuditRegistry;
use BrendonPietro\AdminPanel\Facades\AdminPanel;

AdminPanel::auditing(function (AuditRegistry $audit) {
    $audit->model(Order::class, 'orders.title')                 // label: plain text or a translation key
        ->title(fn (Order $order) => '#'.$order->number)        // record title (default: name, title or email)
        ->field('total', 'orders.total', 'money')               // cents shown as money
        ->field('weight', 'orders.weight', 'weight')            // grams shown as kg
        ->field('status', 'orders.status', fn ($value) => __("orders.status_{$value}"));

    $audit->event('order.confirmed', 'orders.confirmed');
});

AdminPanel::audit('order.confirmed', $order, ['total' => $order->total]);
```

Formats: `money`, `weight`, `number`, `boolean`, `date`, `datetime` or a closure. Run work without logging (seeders, imports) inside `AdminPanel::withoutAuditing(fn () => …)`.

Entries older than `admin-panel.audit.retention_days` (365 by default; `null` keeps them forever) are deleted by a command. Schedule it in `routes/console.php`:

```php
Schedule::command('admin-panel:audit-prune')->daily();
```

Set `admin-panel.audit.enabled` to `false` (or `ADMIN_PANEL_AUDIT=false`) to turn the audit log off.

## Settings

Typed key-value settings the app declares in groups, edited on the **Settings** screen (permissions `settings.view` and `settings.edit`; one section per group, with the Save button in a bar fixed to the bottom of the screen), cached and read with `settings()`. Every change goes to the audit log.

Publish and run the migrations (`settings`) if you haven't yet, then declare the settings in a service provider's `boot()` method:

```php
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Settings\SettingsGroup;
use BrendonPietro\AdminPanel\Settings\SettingsRegistry;

AdminPanel::settings(function (SettingsRegistry $settings) {
    $settings->group('store', 'settings.store', function (SettingsGroup $group) {
        $group->phone('phone', 'settings.phone')->rules(['required'])->hint('settings.phone_hint');
        $group->boolean('open', 'settings.open')->default(true);
        $group->select('channel', 'settings.channel', ['phone' => 'settings.phone', 'email' => 'settings.email']);
    });

    $settings->group('pricing', 'settings.pricing', function (SettingsGroup $group) {
        $group->money('hourly_rate', 'settings.hourly_rate')->default(5000);   // cents
        $group->weight('max_weight', 'settings.max_weight')->default(10000);   // grams
        $group->number('margin', 'settings.margin')->default(1.5);
        $group->date('price_review', 'settings.price_review');
        $group->list('cities', 'settings.cities');                              // one per line on the screen
        $group->json('extra', 'settings.extra');
    });
});
```

Each group is a section of the screen and the prefix of its keys. Types: `text` (`->multiline()` for a textarea), `phone` (the forms' phone mask; stored as digits only, e.g. `19999990000`), `number`, `boolean`, `money` (cents), `weight` (grams, `->unit('g')` to show grams), `date`, `list`, `json` and `select`. Each setting takes `->default()`, `->rules()` (added to the type's own validation) and `->hint()`.

```php
settings('store.phone');                   // '19999990000' (digits only)
settings('pricing.hourly_rate');           // 5000 (int, cents)
settings('pricing.price_review');          // CarbonImmutable or null
settings('pricing.cities');                // ['Springfield', …]
settings()->set('store.open', false);      // saved, cached and logged
settings()->setMany([...]);                // one audit log entry for all the changes
```

Values are cached in one cache entry, refreshed on every write; call `settings()->flush()` after changing the `settings` table directly. Set `admin-panel.settings.enabled` to `false` to leave out the Settings screen.

## Sidebar menu

Register menu entries in a service provider. Builders run on each request, so `route()`, translations and the current user are available. Labels can be translation keys.

```php
use BrendonPietro\AdminPanel\Facades\AdminPanel;
use BrendonPietro\AdminPanel\Navigation\Menu;
use BrendonPietro\AdminPanel\Navigation\MenuGroup;
use BrendonPietro\AdminPanel\Navigation\MenuItem;

AdminPanel::menu(function (Menu $menu) {
    $menu->group('menu.sales', fn (MenuGroup $group) => $group->add(
        MenuItem::make('menu.orders')
            ->route('orders.index')       // active on orders.index and orders.index.*
            ->activeOn('orders.*')        // or choose the route patterns yourself
            ->icon('package')
            ->can('viewAny', Order::class) // hidden when the Gate denies it
            ->badge(fn () => Order::pending()->count()),
    ));

    $menu->add(
        MenuItem::make('menu.stock')->icon('list')->sort(20)->children([
            MenuItem::make('menu.items')->route('items.index'),
            MenuItem::make('menu.packaging')->route('packaging.index'),
        ]),
    );
});
```

Items are hidden when the Gate ability fails (`can()`) or a `visibleWhen()` callback returns false; groups and parents without visible items are hidden too. Entries are ordered by `sort()`, then by registration order. The panel home ("Dashboard", route `admin-panel.dashboard`) is added by the package; set `admin-panel.dashboard.view` to render your own page there.

### Placing the panel's own entries

Users, roles, audit, sign-ins and settings come with the package: the first four in an "Access" group, settings at the end. To put them elsewhere:

```php
AdminPanel::placeOwnMenuItems(function (Menu $menu, array $items) {
    // $items: the enabled ones, by name (users, roles, audit, security, settings).
    $menu->add(MenuGroup::make('menu.setup')->sort(900)->add(
        MenuItem::make('menu.units')->route('units.index'),
        ...array_values($items),
    ));
}, section: 'menu.setup');
```

Each entry keeps its own permission. `section` (a translation key or text) is what their screens then show in the breadcrumbs; without the call, the menu and the trails are unchanged. An item you leave out of the callback is simply not in the menu.

## Icons

```blade
<x-admin-panel::icon name="package" />                 {{-- decorative, aria-hidden --}}
<x-admin-panel::icon name="x" label="Close" size="sm" /> {{-- announced to screen readers --}}
```

The package bundles a subset of [Lucide](https://lucide.dev) icons in [`resources/icons`](resources/icons) (ISC license, see [`resources/icons/LICENSE`](resources/icons/LICENSE)). Sizes: `xs`, `sm`, `lg`, `xl`. Add your own SVGs (or override bundled ones) by registering a directory:

```php
AdminPanel::icons(resource_path('icons'));
```

## Feedback components

### Modal

```blade
<x-admin-panel::button x-data x-on:click="$dispatch('open-modal', { name: 'edit-order' })">Edit</x-admin-panel::button>

<x-admin-panel::modal name="edit-order" title="Edit order" description="Optional subtitle" size="lg">
    …

    <x-slot:footer>
        <x-admin-panel::button variant="outline" x-on:click="close()">Cancel</x-admin-panel::button>
        <x-admin-panel::button wire:click="save">Save</x-admin-panel::button>
    </x-slot:footer>
</x-admin-panel::modal>
```

Sizes: `sm`, `md` (default) and `lg`; on small screens the modal opens as a full-width sheet at the bottom. Open or close it by name with the `open-modal` / `close-modal` window events, from JS (`AdminPanel.openModal('edit-order')`) or from Livewire (see below). It uses `role="dialog"` and `aria-modal`, traps focus, closes on Esc, the backdrop or the close button, locks page scroll (without shifting anything) and gives focus back to the element that opened it. Props: `open` (render it open) and `closeable` (set to `false` to hide the close button and ignore Esc and backdrop clicks).

### Confirmation

The layout includes one shared confirmation dialog. Add `data-confirm` to a form, button or link; the action only goes ahead after the user confirms. It works with plain forms and with `wire:click`:

```blade
<form method="POST" action="{{ route('orders.destroy', $order) }}" data-confirm="This order will be deleted." data-confirm-variant="danger">
    @csrf @method('DELETE')
    <x-admin-panel::button type="submit" variant="danger" icon="trash">Delete</x-admin-panel::button>
</form>

<x-admin-panel::button wire:click="archive" data-confirm="Archive this order?" data-confirm-title="Archive" data-confirm-button="Archive">Archive</x-admin-panel::button>
```

Attributes: `data-confirm` (message), `data-confirm-title`, `data-confirm-button`, `data-confirm-cancel` and `data-confirm-variant` (`primary` or `danger`). Texts default to the package translations. From JS, `AdminPanel.confirm({ title, message, confirmText, cancelText, variant })` returns a promise that resolves to `true` or `false`.

### Toasts

Toasts stack in the top corner (at the bottom on small screens), inside an `aria-live` region. Types: `success`, `info`, `warning` and `error`. They close by themselves after the time set for their type in `admin-panel.toasts.durations` (`null` keeps them until closed, the default for errors), pause while hovered or focused, and can always be closed by hand.

From PHP, flashed to the session and shown on the next page:

```php
use BrendonPietro\AdminPanel\Facades\AdminPanel;

AdminPanel::toast()->success(__('orders.saved'));
AdminPanel::toast()->error(__('orders.failed'), title: __('orders.error_title'));
AdminPanel::toast()->info('Exporting…', duration: 10000);

return redirect()->route('orders.index');
```

Plain flashes such as `->with('success', '…')` or `->with('status', '…')` become toasts too; the mapping lives in `admin-panel.toasts.session_keys`.

From JS:

```js
AdminPanel.toast.success('Saved.');
AdminPanel.toast({ type: 'warning', title: 'Heads up', message: 'Stock is low.', duration: 8000 });
```

Or dispatch a `toast` window event with `{ type, message, title, duration }`.

### Livewire

Use the `InteractsWithFeedback` trait in your components:

```php
use BrendonPietro\AdminPanel\Livewire\Concerns\InteractsWithFeedback;

class Orders extends Component
{
    use InteractsWithFeedback;

    public function save(): void
    {
        // …
        $this->toast('success', __('orders.saved'));
        $this->closeModal('edit-order');
    }

    public function askToDelete(int $id): void
    {
        // Opens the confirmation dialog; delete($id) runs only if the user confirms.
        $this->confirmAction('delete', [$id], message: __('orders.delete_confirm'), variant: 'danger');
    }

    public function delete(int $id): void { /* … */ }
}
```

`openModal($name)` is also available.

### States and buttons

```blade
<x-admin-panel::empty-state icon="package" title="No orders yet" description="New orders show up here.">
    <x-slot:actions>
        <x-admin-panel::button icon="plus" href="{{ route('orders.create') }}">New order</x-admin-panel::button>
    </x-slot:actions>
</x-admin-panel::empty-state>

<x-admin-panel::spinner size="sm" />          {{-- role="status" with a "Loading…" label; add :decorative="true" to hide it --}}
<x-admin-panel::skeleton :lines="3" />
<x-admin-panel::skeleton shape="circle" width="3rem" height="3rem" />

<x-admin-panel::button wire:click="save" icon="check">Save</x-admin-panel::button>
```

The button renders an `<a>` when given `href`. Variants: any theme color, `outline` and `ghost`; sizes `sm` and `lg`. Buttons with `wire:click` (or `type="submit"`) show a spinner and are disabled while their Livewire request runs; set `wire:target` to watch another action, or `:loading="false"` to turn it off.

## Forms

Every field takes `name`, `label`, `hint`, `required` and `value`, and renders the label, the hint and the validation error for its name (`items[0][qty]` reads the `items.0.qty` error). After a failed validation the old input wins over `value`. The `class` attribute goes to the field wrapper, so fields can sit in the grid; every other attribute (`wire:model`, `placeholder`, `autocomplete`, `x-on:…`) goes to the control.

```blade
<form method="POST" action="{{ route('products.store') }}" enctype="multipart/form-data">
    @csrf
    <div class="ap-grid">
        <x-admin-panel::input class="ap-col-md-6" name="name" label="Name" required />
        <x-admin-panel::input class="ap-col-md-6" name="email" type="email" label="E-mail" />
        <x-admin-panel::input class="ap-col-md-4" name="phone" label="Phone" mask="phone" />
        <x-admin-panel::input class="ap-col-md-4" name="delivery_date" type="date" label="Delivery" :value="$order->delivery_date" />
        <x-admin-panel::input class="ap-col-md-4" name="stock" type="number" label="Stock" min="0" suffix="units" />
        <x-admin-panel::textarea class="ap-col-12" name="notes" label="Notes" maxlength="500" counter autosize />
        <x-admin-panel::toggle class="ap-col-12" name="active" label="Active" hint="Shown on the site" :checked="$product->active" />
    </div>
</form>
```

- **Input**: any native type (`text`, `email`, `number`, `date`, `time`, `datetime-local`…; date values may be `DateTimeInterface`), with optional `prefix` / `suffix`. Passwords never echo a value.
- **Masks**: `mask="phone"`, `cpf`, `cnpj`, `cpf-cnpj` and `cep` are built in (Brazilian formats); any other value is an [Alpine mask](https://alpinejs.dev/plugins/mask) pattern (`9` digit, `a` letter, `*` letter or digit). Register your own from JS: `AdminPanel.masks.plate = 'aaa-9*99'` or a function `(input) => pattern`. Values are submitted as shown (with the mask).
  - `phone` drops the country code or a trunk 0 before masking, as numbers are often pasted: `+55 19 97119-3794`, `5519971193794` and `019 97119-3794` all become `(19) 97119-3794` (eleven digits starting with 55 are kept: 55 is also an area code). On the server, `BrendonPietro\AdminPanel\Formatting\Phone::digits()` applies the same rule and `Phone::format()` masks stored digits; phone settings use both.
  - `cnpj` and `cpf-cnpj` accept the alphanumeric CNPJ issued from July 2026 (`12.ABC.345/01DE-35`, letters in the first 12 characters, numeric check digits), turn letters into capitals while typing, and use the regular keyboard (a numeric one has no letters).
- **Textarea**: `autosize` grows with the content; `counter` shows `count/maxlength`.
- **Toggle**: a `role="switch"` checkbox that also sends `unchecked-value` (default `0`) when off.

### Select

```blade
{{-- Native select --}}
<x-admin-panel::select name="status" label="Status" :options="['draft' => 'Draft', 'paid' => 'Paid']" />

{{-- Typeahead --}}
<x-admin-panel::select name="category_id" label="Category" searchable :options="$categories->pluck('name', 'id')" />

{{-- Multiple, with chips --}}
<x-admin-panel::select name="tags" label="Tags" multiple :options="$tags" :value="$product->tags->pluck('id')" />
```

`options` accepts a `value => label` map, a list of `['value' => …, 'label' => …, 'disabled' => bool, 'keywords' => […]]`, or a collection of either. The searchable variants filter by the label and the `keywords` (more terms the option is found by, such as a nickname or a phone in digits), ignoring accents and case; a query made only of digits and phone or document punctuation also matches by its digits, so `998765432` and `+55 19 99876-5432` both find an option showing `(19) 99876-5432`:

```blade
<x-admin-panel::select name="customer_id" searchable :options="$customers->map(fn ($customer) => [
    'value' => $customer->id,
    'label' => $customer->name,
    'keywords' => [$customer->nickname, $customer->phone, '55'.$customer->phone],
])" />
```

 `placeholder` sets the empty option text (`false` removes it). The searchable and multiple variants are an accessible combobox (keyboard: arrows, Home/End, Enter, Esc, Backspace removes the last chip) over a hidden native select, which is what the form submits (`tags[]`) and what `wire:model` binds to.

### Money and weight

```blade
<x-admin-panel::currency name="price" label="Price" :value="$product->price" />      {{-- 1234.56 shown, 123456 submitted --}}
<x-admin-panel::weight name="weight" label="Weight" :value="$order->weight" />        {{-- 1.5 kg shown, 1500 submitted --}}
<x-admin-panel::weight name="filling" label="Filling" unit="g" :value="350" />
```

Both store integers in the minor unit (cents, grams), so values never go through floats. The user types with the locale's decimal separator (from the translations); a period typed where the locale uses a comma is read as the decimal point unless the number is grouped the locale's way — a first group of 1 to 3 digits without a leading zero, then groups of 3 ("0.5" and "0.125" are decimals, "1.000" and "1.250" are thousands). While the user types, a line under the field shows how the text is read when it could surprise ("1.25" → "= 1,25 kg", and always for a number with a thousands separator and no decimal one). The formatted text is restored on blur, and the bound value follows what is on screen, even after a Livewire re-render. The currency symbol and decimals come from `admin-panel.forms.currency` (`ADMIN_PANEL_CURRENCY_SYMBOL`); pass `symbol` or `decimals` to override per field, and `negative` to allow negative amounts. `wire:model` binds the integer.

### Image upload

```blade
<x-admin-panel::image-upload
    name="photos"
    label="Photos"
    :existing="$product->photos->map(fn ($photo) => ['id' => $photo->id, 'url' => $photo->url])"
    :max="8"
/>
```

Shows previews of saved and new images; the user adds files (button or drag and drop), removes them and sets the order by dragging or with the arrow buttons (the first one is marked as the cover). Use it in a regular `multipart/form-data` form (`:multiple="false"` for a single image); for Livewire, see [Image upload in Livewire](#image-upload-in-livewire). Validate the files as usual (`'photos.*' => ['image', 'max:4096']`) and read the result in the chosen order:

```php
use BrendonPietro\AdminPanel\Forms\UploadedImages;
use Illuminate\Http\UploadedFile;

$images = UploadedImages::fromRequest($request, 'photos');

foreach ($images->items() as $position => $item) {
    $item instanceof UploadedFile
        ? $product->photos()->create(['path' => $item->store('photos'), 'position' => $position])
        : $product->photos()->whereKey($item)->update(['position' => $position]);
}

$product->photos()->whereKey($images->removed())->delete();
```

`kept()` and `newFiles()` give each kind on its own. After a failed validation, removals and the order of saved images are kept; new files must be chosen again (browsers do not allow re-filling file inputs).

### Repeater

```blade
<x-admin-panel::repeater
    name="items"
    label="Items"
    :items="$order->items->map->only(['product_id', 'quantity', 'price'])"
    :blank="['product_id' => '', 'quantity' => 1, 'price' => null]"
    :min="1"
    :max="20"
    item-label="Item :number"
>
    <div class="ap-grid">
        <x-admin-panel::select class="ap-col-md-6" row="product_id" label="Product" searchable :options="$products" />
        <x-admin-panel::input class="ap-col-md-2" row="quantity" type="number" label="Qty" min="1" />
        <x-admin-panel::currency class="ap-col-md-4" row="price" label="Price" />
    </div>
</x-admin-panel::repeater>
```

Inside a repeater, fields take `row="column"` instead of `name`: they are submitted as `items[0][quantity]`, `items[1][quantity]`… and show the errors of `items.N.quantity` on the right row. Rows can be added, removed (down to `min`) and reordered by dragging the handle or with the arrow buttons; changes are announced to screen readers. `input`, `textarea`, `toggle`, `select`, `currency` and `weight` work in rows. For Livewire, see [Repeater in Livewire](#repeater-in-livewire).

The buttons and announcements say "item" by default. Name the rows with `labels`, one text per key (`item`, `add`, `remove`, `up`, `down`, `empty`, `added`, `removed`; `:number` is the row position). Each text is given whole, so languages that inflect words keep their agreement; keys left out keep the defaults, and `item-label` / `add-label` still work:

```blade
<x-admin-panel::repeater name="addresses" :labels="[
    'item' => __('customers.address_number'),       // Address :number
    'add' => __('customers.add_address'),
    'remove' => __('customers.remove_address'),     // Remove address :number
    'up' => __('customers.move_address_up'),
    'down' => __('customers.move_address_down'),
    'empty' => __('customers.no_addresses'),
    'added' => __('customers.address_added'),
    'removed' => __('customers.address_removed'),
]">
```

### Forms in Livewire

Put `wire:model` on the field as on a native control. The searchable and multiple selects bind the hidden native select, and money and weight bind the integer. Modifiers work as usual: with `wire:model.live.blur` a money field syncs when the user leaves it, and a select syncs on each pick. When the component changes a bound property on the server (a product sets the price, the weight recalculates the total), the fields show the new value: chips and the selected label follow the select, and money and weight reformat the integer. A value the user is still typing is not rewritten while it already matches the property. The same goes for `x-model` bound to an Alpine property.

```php
public ?int $productId = null;

public int $price = 0;

public function updatedProductId(): void
{
    $this->price = Product::find($this->productId)?->price ?? 0;
}
```

```blade
<x-admin-panel::select name="product_id" label="Product" searchable :options="$products" wire:model.live="productId" />
<x-admin-panel::currency name="price" label="Price" wire:model="price" />
```

#### Repeater in Livewire

Give the repeater `model` (the property holding the rows) and loop over the rows yourself with `<x-admin-panel::repeater.row>`. The component uses `WithRepeaters` and marks the property with `#[Repeater]`:

```php
use BrendonPietro\AdminPanel\Livewire\Attributes\Repeater;
use BrendonPietro\AdminPanel\Livewire\Concerns\WithRepeaters;

class OrderForm extends Component
{
    use WithRepeaters;

    #[Repeater(
        min: 1,
        max: 20,
        blank: ['product_id' => '', 'quantity' => 1, 'price' => 0, 'total' => 0],
        casts: ['product_id' => 'int', 'quantity' => 'int', 'price' => 'int', 'total' => 'int'],
    )]
    public array $items = [];

    public function mount(Order $order): void
    {
        $this->items = $order->items->map->only(['product_id', 'quantity', 'price', 'total'])->all();
    }

    // A field of a row changed (wire:model), or a row was added ($field is then null).
    protected function updatedRepeaterRow(string $repeater, string $key, ?string $field): void
    {
        $row = $this->items[$key];
        $this->items[$key]['total'] = (int) $row['quantity'] * (int) $row['price'];
    }

    public function save(): void
    {
        $this->validate(['items.*.product_id' => ['required'], 'items.*.quantity' => ['required', 'integer', 'min:1']]);

        $this->order->items()->createMany($this->repeaterRows('items')); // a plain list, in order
    }
}
```

```blade
<x-admin-panel::repeater model="items" label="Items" :labels="['item' => 'Item :number', 'add' => 'Add item']">
    @foreach ($items as $key => $item)
        <x-admin-panel::repeater.row :key="$key">
            <div class="ap-grid">
                <x-admin-panel::select class="ap-col-md-6" name="items.{{ $key }}.product_id" wire:model.live="items.{{ $key }}.product_id" label="Product" :options="$products" />
                <x-admin-panel::input class="ap-col-md-2" name="items.{{ $key }}.quantity" wire:model.live.debounce.400ms="items.{{ $key }}.quantity" type="number" label="Qty" />
                <x-admin-panel::currency class="ap-col-md-4" name="items.{{ $key }}.price" wire:model.blur="items.{{ $key }}.price" label="Price" />
            </div>
            <x-slot:summary>Total: {{ money($item['total']) }}</x-slot:summary>
        </x-admin-panel::repeater.row>
    @endforeach

    <x-slot:footer>Order total: {{ money(array_sum(array_column($items, 'total'))) }}</x-slot:footer>
</x-admin-panel::repeater>
```

- The rows are keyed by a UUID (`[key => row]`, in display order). Fields bind `items.{key}.column`, so their paths never change when rows are added, removed or reordered (arrow buttons or dragging; the drag uses Alpine `x-sort` because `wire:sort:item` only takes numeric keys): rows don't get mixed up and the user keeps what they typed and the focus. A plain list set in `mount()` or later gets its keys automatically.
- Pick the sync per field: `wire:model.live` (with `.debounce` for typing) to recalculate as the user types, `.blur` to wait until they leave the field, plain `wire:model` to send with the next action.
- `updatedRepeaterRow()` is where the derived values of a row are worked out on the server. Show them in the row's `summary` slot and totals in the repeater's `footer` slot.
- Give each field `name="items.{key}.column"` so it shows the error of that row and column; errors stay on their row when rows move, and leave with a removed row. Validate with `items.*.column` rules as usual.
- Rows are added, removed and reordered by the repeater actions only: the browser can change the fields of existing rows, never the list itself. After an action of the component (e.g. `save`) fails validation, the focus goes to the first invalid field of the component; the panel's own row and image actions don't move it.
- `#[Repeater]` options: `min` (blank rows are added up to it and rows can't be removed below it), `max`, `blank` (values of a new row), `initialRow` (start with one blank row when the list is empty) and `casts`. The limits are enforced on the server.
- `casts` (field => `int`, `float`, `string` or `bool`): the browser sends every field as a string (`"10000"`), so without a cast an edited field and one that was never touched reach the app with different types. Declared fields are cast on mount, after each change (before `updatedRepeaterRow()` runs) and in `repeaterRows()`. An empty value becomes `null`; a value that can't be read as the type (`"2.5"` for `int`, `"abc"`) is kept as it is, so your validation rules refuse it instead of it being silently rounded. Cast the number inputs (`scaled-number`, `currency`) to `int`: they send whole numbers in the smallest unit.
- The `labels`, `item-label`, `add-label` and `sortable` props work as in regular forms.

#### Image upload in Livewire

Give the upload `model` and use `WithImageUploads` (which brings Livewire's `WithFileUploads`). The limit, size and types come from the `#[ImageUpload]` attribute and are checked on the server for every file:

```php
use BrendonPietro\AdminPanel\Livewire\Attributes\ImageUpload;
use BrendonPietro\AdminPanel\Livewire\Concerns\WithImageUploads;

class ProductForm extends Component
{
    use WithImageUploads;

    #[ImageUpload(max: 8, maxSize: 4096, mimes: ['jpg', 'jpeg', 'png', 'webp'])]
    public array $photos = [];

    public function mount(Product $product): void
    {
        $this->fillImages('photos', $product->photos->map(fn ($photo) => ['id' => $photo->id, 'url' => $photo->url, 'alt' => $photo->alt]));
    }

    public function save(): void
    {
        $images = $this->uploadedImages('photos'); // the same UploadedImages as in regular forms

        foreach ($images->items() as $position => $item) {
            $item instanceof UploadedFile // a Livewire TemporaryUploadedFile
                ? $this->product->photos()->create(['path' => $item->store('photos'), 'position' => $position])
                : $this->product->photos()->whereKey($item)->update(['position' => $position]);
        }

        $this->product->photos()->whereKey($images->removed())->delete();

        $this->resetImages('photos'); // empties the list and deletes the temporary files left
    }
}
```

```blade
<x-admin-panel::image-upload model="photos" label="Photos" />
```

- Files go up one at a time, each with a preview and a progress bar. A file of another type, larger than `maxSize` (kilobytes) or over `max` is refused with a message naming it; the browser checks first, and the server checks again. `max: 1` makes it a single image, replaced by the next one picked.
- Saved and new images share one list: the user removes them and sets the order with the arrows or by dragging (the first is the cover). `uploadedImages()` gives the new files and the kept ids in the final order, plus the removed ids. The package never touches your tables: storing, ordering and deleting is up to the app, as in regular forms. Check that the ids belong to the record being edited before using them.
- Only uploads and the image actions change the property and the removed ids; the browser can't set them.
- Temporary files follow Livewire's rules: they live in `livewire-tmp` on the disk set by `livewire.temporary_file_upload.disk`, files older than 24 hours are deleted on the next upload (local disks), and S3 needs a lifecycle rule (`php artisan livewire:configure-s3-upload-cleanup`). Removing a new image deletes its temporary file at once, and `resetImages()` deletes the ones still there after saving. Livewire's own upload limit (`livewire.temporary_file_upload.rules`, 12 MB by default) must be at least `maxSize`.

#### Not saving over someone else's change

`GuardsStaleRecords` refuses a save when the record changed after the screen was opened: the screen says who changed it and when (from the audit log), keeps what was typed and offers to reload. The component says what it writes and how the audit log knows the record:

```php
use BrendonPietro\AdminPanel\Livewire\Concerns\GuardsStaleRecords;

class ProductForm extends Component
{
    use GuardsStaleRecords;

    public function mount(int $productId): void
    {
        $this->productId = $productId;
        $this->openRecord(); // before reading the record to fill the form
        $this->name = Product::query()->findOrFail($productId)->name;
    }

    public function save(): void
    {
        if ($this->refusesStaleRecord()) { // before validating
            return;
        }

        $this->validate([...]);

        $saved = $this->saveUnlessStale(
            hold: fn () => Product::query()->lockForUpdate()->find($this->productId),
            save: fn () => ...,
        );
    }

    public function reloadRecord(): void
    {
        $this->redirectRoute('products.edit', $this->productId);
    }

    protected function recordState(): ?array // null when the record is gone
    {
        return Product::query()->find($this->productId)?->only('name');
    }

    protected function guardedRecord(): array // [model, null], or [type, audit label]
    {
        return [(new Product)->forceFill(['id' => $this->productId]), null];
    }
}
```

```blade
<x-admin-panel::stale-notice :notice="$staleNotice" :view-url="route('products.show', $productId)" />
```

- `recordState()` returns only what the screen writes: a change to anything else doesn't block it.
- When some saves write more than the record (the one that follows it too, say), name it in `partStates()`, say in `writtenParts()` which the save being made writes and give in `partRecords()` the other records whose audit entries say who changed it.
- `saveUnlessStale()` checks again inside a transaction, after `hold`'s row lock, so two saves at the same moment don't both pass. `hold` must be the first read of the transaction.
- A screen with several records (inline editing) can use `ShowsStaleNotice` with `RecordChange::mark()` and `RecordChange::since()`.

A regular (not Livewire) form works the same way. The `edit` action opens the version **before** reading the record to fill the form, and the form carries it:

```php
$version = RecordVersion::open(fn () => $this->state($product->id));
$product->refresh();
```

```blade
<x-admin-panel::stale-notice :notice="session(\BrendonPietro\AdminPanel\Forms\StaleForm::NOTICE)" :reload-url="route('products.edit', $product)" />
<form …>
    <x-admin-panel::record-version :version="$version" />
```

The `update` action saves only over what that version is, and otherwise goes back with what was typed (chosen files can't be kept: say so in the notice's slot):

```php
$saved = RecordVersion::saveIfCurrent(
    hold: fn () => Product::query()->lockForUpdate()->find($product->id),
    asOpened: StaleForm::version($request)->matches(...),
    state: fn () => $this->state($product->id),
    save: fn () => $product->update($request->validated()),
    record: $product,
);

if ($saved !== true) {
    return redirect()->route('products.edit', $product)
        ->withInput()
        ->with(StaleForm::NOTICE, StaleForm::refuse($request, $product, gone: $saved === null));
}
```

## Tables

A Livewire data table with search, filters, sorting, pagination, row and bulk actions, and columns the user can show or hide. Extend `TableComponent` and declare the query, columns, filters and actions:

```php
use BrendonPietro\AdminPanel\Tables\Action;
use BrendonPietro\AdminPanel\Tables\BulkAction;
use BrendonPietro\AdminPanel\Tables\Column;
use BrendonPietro\AdminPanel\Tables\Filters\BooleanFilter;
use BrendonPietro\AdminPanel\Tables\Filters\DateRangeFilter;
use BrendonPietro\AdminPanel\Tables\Filters\SelectFilter;
use BrendonPietro\AdminPanel\Tables\TableComponent;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class ProductsTable extends TableComponent
{
    protected ?string $defaultSort = 'name';

    protected function query(): Builder
    {
        return Product::query()->with('category');
    }

    protected function columns(): array
    {
        return [
            Column::make('name', __('products.name'))->searchable()->sortable()->toggleable(false),
            Column::make('category.name', __('products.category'))->searchable(),
            Column::make('price', __('products.price'))->money()->sortable(),
            Column::make('weight', __('products.weight'))->weight()->hiddenByDefault(),
            Column::make('active', __('products.active'))->boolean(),
            Column::make('status', __('products.status'))->badge(['draft' => 'warning', 'published' => 'success']),
            Column::make('created_at', __('products.created_at'))->date()->sortable(),
        ];
    }

    protected function filters(): array
    {
        return [
            SelectFilter::make('status', __('products.status'))->options(['draft' => '…', 'published' => '…']),
            SelectFilter::make('category', __('products.category'))->column('category_id')->multiple()->options($categories),
            BooleanFilter::make('active', __('products.active')),
            DateRangeFilter::make('created_at', __('products.created_at')),
        ];
    }

    protected function actions(): array
    {
        return [
            Action::make('edit', __('Edit'))->icon('pencil')->url(fn (Product $product) => route('products.edit', $product)),
            Action::make('delete', __('Delete'))->icon('trash')->danger()->confirm()
                ->visible(fn (Product $product) => auth()->user()->can('delete', $product))
                ->handle(function (Product $product) {
                    $product->delete();
                    $this->toast('success', __('products.deleted'));
                }),
        ];
    }

    protected function bulkActions(): array
    {
        return [
            BulkAction::make('delete', __('Delete'))->icon('trash')->danger()->confirm()
                ->visible(fn () => auth()->user()->can('delete', Product::class))
                ->handle(fn (Collection $products) => $products->each->delete()),
        ];
    }

    protected function headerActions(): array
    {
        return [Action::make('create', __('products.new'))->icon('plus')->url(fn () => route('products.create'))];
    }
}
```

```blade
<x-admin-panel::layout :title="__('products.title')">
    <livewire:products-table />
</x-admin-panel::layout>
```

**Columns.** `name` is an attribute or a dotted relation path (`category.name`). Types: text (default), `money()` (cents, with the configured currency symbol), `weight()` (grams, `kg` or `g`), `number($decimals)`, `boolean()`, `date()` / `dateTime()` (formats from the translations, or pass one), and `badge($colors, $labels)`; backed enums show their `label()` and `color()` methods when they have them. `format(fn ($value, $record) => …)` returns text (escaped) or an `HtmlString`; `view('…')` renders a Blade view with `$record` and `$value`; `value(fn ($record) => …)` computes the value. `nowrap()` keeps a value on one line. `searchable()` and `sortable()` accept a closure for computed columns (`fn (Builder $query, string $term)` / `fn (Builder $query, string $direction)`); relation columns need one to be sorted. Columns can be hidden by the user unless `toggleable(false)`; `hiddenByDefault()` starts them hidden. The user's choice is kept in the session.

**Filters.** `SelectFilter` (`multiple()`, `searchable()`), `BooleanFilter` (all / yes / no, `labels()` to rename) and `DateRangeFilter` (from / until, inclusive). They filter the column with their name; use `column()` for another one, or `query(fn (Builder $query, $value) => …)` for anything else. Active filters show as chips the user can remove.

**Filters in sight.** By default the filters wait behind the "Filters" button. A table with `$filtersInSight` (or every table, with `admin-panel.tables.filters_in_sight`) shows them above the rows at all times, with a "Clear filters" button (it clears the search too) while the list is filtered. On phones, mark the filters that stay in sight with `primary()`; the others go under "More filters" (with none marked, all of them stay). With `admin-panel.tables.filters_on_phones` set to `button`, all of them wait behind a "Filters" button instead, and the list starts near the top. Either way, the columns, export and secondary header actions fold under "More" on phones.

```php
protected ?bool $filtersInSight = true; // null follows the config

protected function filters(): array
{
    return [
        DateRangeFilter::make('delivery_date', __('orders.delivery_date'))->shortcuts()->primary(),
        SelectFilter::make('status', __('orders.status'))->options(OrderStatus::options())->primary(),
        SearchSelectFilter::make('customer', __('orders.customer'))->column('customer_id')
            ->search(fn (string $term) => Customer::query()->whereLike('name', "%{$term}%")->orderBy('name')->limit(20)->pluck('name', 'id'))
            ->selectedLabel(fn (string $id) => Customer::query()->whereKey($id)->value('name')),
    ];
}
```

`shortcuts()` adds "Today", "This week" and "This month" buttons to a date range (weeks start on Monday; `weekStartsOn:` changes it); the one in use clears the range. `SearchSelectFilter` is for long lists: `search()` returns the options for what was typed (`''` when the list opens, at most `limit()`, 20 by default), and only the chosen option is sent with the page. `selectedLabel()` also checks the value that comes in the URL: when it returns null, the filter is ignored. The same remote search works in any Livewire form with `<x-admin-panel::select searchable :remote-search="['method', 'argument']" …>`.

`searchPlaceholder()` says what the search looks for. A table whose default order is not one column (no `$defaultSort`, the order set in `filteredQuery()`) can name it with `defaultSortLabel()`, offered in the sort select of small screens.

**Actions.** Row actions are links (`url()`) or server actions (`handle()`); `confirm()` asks first (the delete texts are the default for `danger()` actions; the message, title and button may be closures that receive the row's record, e.g. `->confirm(fn (Product $product) => __('products.delete_confirm', ['name' => $product->name]))`), and `visible()` hides them per row. An action whose meaning changes with the record says so with `labelUsing()` and `iconUsing()` (the label names the icon, in its tooltip and to screen readers), and `textOnPhones()` shows that label beside the icon on the cards of a phone: `Action::make('advance')->labelUsing(fn (Order $order) => $order->nextStepLabel())->iconUsing(fn (Order $order) => $order->nextStepIcon())->textOnPhones()`. Server actions reload the record through `query()` and check `visible()` again before running, so the table's query is the scope of everything it can touch. Bulk actions receive the selected records (or every record matching the search and filters, when the user selects them all) loaded the same way. `headerActions()` adds links to the toolbar and to the empty state.

**State.** Search (`q`), sort (`sort`, `dir`), filters, page and rows per page (`per_page`) live in the URL, so a filtered list can be bookmarked or shared; values that do not match the declared columns and filters are dropped. Other settings: `$defaultSort`, `$defaultDirection`, `$perPageOptions` (the first is the default), `label()` (accessible name), `emptyStateTitle()`, `emptyStateDescription()` and `emptyStateIcon()`. `filteredQuery()` returns the query with the current search, filters and sort (see [Table exports](#table-exports)). Use one table per page (the URL keys are shared).

On small screens each row becomes a card with label / value pairs, and a select replaces the sortable headers. `.ap-table` and `.ap-badge` can also be used on their own in plain Blade lists.

**Tablets.** Below the `xl` breakpoint a list never scrolls sideways: when the table is wider than its card, each row becomes a block of labelled values, as many side by side as fit, and the headings stay on top as sort buttons. A table of your own gets the same with `x-data x-ap-fit-table` on the element that would scroll, `data-label` on its cells and the `ap-table` class.

**Compact cards.** A list with many columns makes tall cards on a phone. `compactCard()` replaces the label / value pairs with a few lines of the table's choice; it is empty, and the cards unchanged, by default.

```php
protected function compactCard(): array
{
    return [
        ['name', 'price'],                  // the headline: start … end
        ['category.name', 'created_at'],
        ['status', Column::make('stock', __('products.stock'))->value(fn (Product $product) => $product->stock)->number()],
    ];
}
```

A value is the name of a declared column, or a `Column` made only for the card (not in the table, the columns menu or exports); what renders empty is left out. Each value is named for screen readers by its column's label, so make the text stand on its own for those who see it. The card shows what the table chose whatever the columns menu says, and phones don't offer that menu. The row actions stay below: the one with `textOnPhones()` leads as a button, the icons keep to the end.

## Spreadsheet imports

Publish and run the migrations (`imports`, and `exports` for table exports) if you haven't yet. Declare an importer per entity and register it in a service provider's `boot()`:

```php
use BrendonPietro\AdminPanel\Imports\ImportColumn;
use BrendonPietro\AdminPanel\Imports\Importer;

class ProductImporter extends Importer
{
    public static function key(): string { return 'products'; }          // URL and permission: products.import

    public function label(): string { return __('products.title'); }

    public function model(): ?string { return Product::class; }

    public function uniqueBy(): ?string { return 'code'; }               // create or update by code (null: always create)

    public function columns(): array
    {
        return [
            ImportColumn::make('code', __('products.code'))->required()->rules('max:20')->example('P-100')->hint(__('products.code_hint')),
            ImportColumn::make('name', __('products.name'))->required()->example('Blue mug', 'Red plate')->aliases(['description']),
            ImportColumn::make('price', __('products.price'))->money()->required()->rules('min:0')->example(1990),
            ImportColumn::make('weight', __('products.weight'))->weight()->example(1500),
            ImportColumn::make('active', __('products.active'))->boolean()->default(true),
            ImportColumn::make('released_on', __('products.released_on'))->date(),
            ImportColumn::make('status', __('products.status'))->select(['draft' => 'Draft', 'published' => 'Published']),
            ImportColumn::make('category_id', __('products.category'))
                ->using(fn (?string $name) => Category::query()->where('name', $name)->value('id')),
        ];
    }
}

AdminPanel::importer(ProductImporter::class);
```

The import screen is at `AdminPanel::importUrl(ProductImporter::class)` (e.g. a header action of the table). It works in steps:

1. **File:** `.xlsx` or `.csv` (the CSV separator — `;`, `,`, tab or `|` — and the encoding, UTF-8 or Windows-1252, are detected). A template can be downloaded: a data sheet with the highlighted header and one or two example rows, and an "Instructions" sheet with each column, how to fill it, whether it is required, an example and the hint. An `.xlsx` that says it has more rows or columns than Excel allows (1,048,576 and 16,384) is refused before it is read (a file of 1 KB can name row 20,000,000), and so is one with an invalid dimension.
2. **Columns:** spreadsheet columns are matched to fields by name (label, field or alias; case, accents and punctuation ignored), so spreadsheets that are not the template work too. The user can change the match or leave fields out.
3. **Check:** every row is converted and validated, and the screen shows how many are valid, have errors, and will be created or updated, the first rows and the errors per row.
4. **Import:** "only the valid rows" (rows with errors are skipped) or "all or nothing" (one transaction; refused while there are errors).

**Types.** Cells are read as people type them in the current locale: `money()` "1.234,56" → 123456 cents; `weight()` "1,5" kg → 1500 grams (`weight('g')` for grams); `number($decimals)`; `integer()`; `boolean()` (yes/no, sim/não, 1/0, x…); `date()` in the translation's format (dd/mm/yyyy in pt_BR, also yyyy-mm-dd and Excel date cells) → `Y-m-d`; `select($options)` by value or label. Blank cells take the `default()`. A value that does not fit the type is an error of the row.

**Validation.** `required()` and `rules()` (Laravel rules) run on the converted values, with the column labels in the messages; `validateRow(array $data)` adds checks between columns (return `field => message`). With `uniqueBy()`, a key repeated in the file is an error. `using(fn ($value, array $row) => …)` transforms a valid value before saving (e.g. a name into an id).

**Saving.** By default each row is `forceFill()`ed into the model (`find()` looks the record up by `uniqueBy()`); override `save(array $data, ?Model $existing)` to do more. Only the mapped columns are saved, and when a row updates a record its blank cells keep the values the record already has (defaults apply to new records). Saves go through Eloquent, so audited models log each change.

**Errors.** The error report has the rows with errors of the spreadsheet that was sent, with an "Errors" column, to fix and send again (the valid rows are left out, so they are not imported twice).

**Large files.** Rows are read in chunks (`imports.chunk_size`). Files with more than `imports.queue_after_rows` rows are checked and imported by a queued job while the screen shows a progress bar (run a queue worker). Import and export jobs may run for up to an hour (`timeout` 3600, one try): set the queue connection's `retry_after` above that (e.g. 3700), or a long job is picked up again while it is still running. Each import is recorded in the `imports` table (who, when, file, mode and totals), appears in the importer's recent imports, and its result is logged in the audit log. Files are kept on `imports.disk`; `admin-panel:spreadsheets-prune` deletes those older than `imports.keep_files_days`.

**Permission.** `<key>.import` (`importer::permission()` to change it) is declared automatically and added to the module of the same name.

## Table exports

Turn on the Export menu of a table with `exporting()`:

```php
use BrendonPietro\AdminPanel\Exports\TableExport;

protected function exporting(): ?TableExport
{
    return TableExport::make('products.export')        // permission
        ->title(__('products.title'))                  // PDF title, sheet and file name
        ->formats(['xlsx', 'csv', 'pdf']);             // default: all three
}
```

Declare the permission with the module (`->actions(['export'])`; `import` and `export` have built-in labels). The export has the rows of the current search, filters and sort (`filteredQuery()`), with the visible columns (`exportable(false)` leaves a column out):

- **Excel:** highlighted, frozen header and fitted column widths; money, weight and numbers are real numbers with a number format (money in units with the currency symbol, weight in kg), dates are dates. Columns with `format()` export their text.
- **CSV:** `;` separator (`exports.csv_delimiter`), UTF-8 with BOM, numbers without symbol or thousands separator in the locale's decimal format, so spreadsheets read them as numbers.
- **PDF** (Dompdf): header with the logo (a local file in `brand.logo`) or the panel name, the title, date and time, the filters and search in use and who generated it; "Page X of Y" on every page; landscape when there are more than `exports.pdf_landscape_after_columns` columns. PDFs are built in memory, so they are limited to `exports.pdf_max_rows` rows.

Rows are read in chunks (`exports.chunk_size`). Exports with more than `exports.queue_after_rows` rows are written by a queued job with the table's state at that moment; the file downloads by itself when it is ready (if the user is still on the page) and is listed in **My exports** (`admin-panel.exports.index`, each user sees only their own) for `exports.keep_days` days (`admin-panel:spreadsheets-prune`). Every export is logged in the audit log with the table, format, number of rows and filters.

Schedule the pruning in `routes/console.php`:

```php
Schedule::command('admin-panel:spreadsheets-prune')->daily();
```

## Dashboard

The panel home (`admin-panel.dashboard`) is a grid of widgets the app declares. Extend `StatWidget`, `ListWidget` or `ChartWidget` (namespace `BrendonPietro\AdminPanel\Dashboard`) and register the classes in a service provider (or list them in `admin-panel.dashboard.widgets`):

```php
AdminPanel::widgets([SalesThisMonth::class, TodaysDeliveries::class, SalesByMonth::class]);
```

Each widget sets, as static properties:

| Property | Default | |
|---|---|---|
| `$title` | `''` | Translation key, shown through `__()` in the user's language (see below) |
| `$permission` | `null` | Gate ability needed to see it (e.g. `reports.view`); hidden from users without it |
| `$columns` | 3 (stat), 6 (list, chart) | Width from large screens up, in columns of 12. Phones: full width; tablets: half (up to 6) or full |
| `$order` | `0` | Lower first; equal orders keep the registration order (config first) |
| `$lazy` | `true` | Load after the page with a skeleton (Livewire lazy loading, each widget in its own request) |
| `$cacheFor` | `null` | Seconds to cache the data (shared by all users, per language and filter; override `cacheKey()` to vary it) |
| `$pollEvery` | `null` | Seconds between refreshes while the page is open |

Titles, empty messages and filter names are translation keys, like every string of the panel: keep the text in the app's `lang/` files.

When loading throws, the widget shows an error state with a "Try again" button and the exception is reported; the rest of the page is unaffected. If the request loading a lazy widget fails (server error, network, expired session), its skeleton turns into that same error state, and "Try again" repeats the request. An expired session or CSRF token (HTTP 419) on any Livewire request of the panel opens the panel's notice, with a button to reload the page, instead of Livewire's browser dialog. With no widgets (or none the user may see), the home shows a friendly empty state.

Cards in a row of the grid share its height: charts grow into the room, lists keep "View all" at the bottom.

### Stat

A number, with its change against the previous period:

```php
use BrendonPietro\AdminPanel\Dashboard\Stat;
use BrendonPietro\AdminPanel\Dashboard\StatWidget;

class SalesThisMonth extends StatWidget
{
    protected static string $title = 'sales.this_month';
    protected static ?string $permission = 'sales.view';
    protected static ?int $cacheFor = 300;

    protected function stat(): Stat
    {
        return Stat::make($this->total(now()))       // cents
            ->money()                                 // or ->weight() (grams), ->number(), ->percent()
            ->previous($this->total(now()->subMonth()))
            ->increaseIsGood()                        // false for costs, late orders…
            ->description(__('sales.vs_last_month'))
            ->icon('wallet')
            ->url(route('orders.index'))              // the whole card becomes a link
            ->sparkline($this->dailyTotals());        // optional small line, oldest first
    }
}
```

With its strings in the app's lang files:

```php
// lang/en/sales.php (and lang/pt_BR/sales.php…)
return [
    'this_month' => 'Sales this month',
    'vs_last_month' => 'compared with last month',
];
```

If `stat()` adds a sparkline, also set `protected static bool $withSparkline = true;` so the skeleton keeps its room and the card does not grow when it loads.

The change is shown in % with an arrow, green when it is good news and red when it is not. It is relative to the size of the previous value, so it also reads right with negatives (from −100 to −50 is +50%). A previous value of 0 shows "new" instead of a percentage. The formats are the same as the tables' (`R$ 1.234,56`, `1,5 kg`).

### List

```php
use BrendonPietro\AdminPanel\Dashboard\ListItem;
use BrendonPietro\AdminPanel\Dashboard\ListWidget;

class TodaysDeliveries extends ListWidget
{
    protected static string $title = 'orders.deliveries_today';
    protected static int $limit = 5;                          // the rest is behind "View all"
    protected static ?string $emptyMessage = 'orders.no_deliveries_today';
    protected static ?string $metaLabel = 'orders.to_receive';  // says once what the right side is

    protected function items(): iterable
    {
        return Order::query()->dueToday()->limit(static::$limit)->get()->map(
            fn (Order $order) => ListItem::make($order->customer_name)
                ->subtitle($order->summary)
                ->meta($order->delivery_at->format('H:i'))   // right side: a time, an amount…
                ->badge(__('orders.ready'), 'success')       // neutral, primary, success, warning, danger, info
                ->url(route('orders.show', $order)),
        );
    }

    protected function viewAllUrl(): ?string
    {
        return route('orders.index');
    }
}
```

### Chart

Line, bar (optionally stacked) and doughnut charts, drawn with [Chart.js](https://www.chartjs.org/) from data built in PHP:

```php
use BrendonPietro\AdminPanel\Dashboard\Chart;
use BrendonPietro\AdminPanel\Dashboard\ChartWidget;

class SalesByMonth extends ChartWidget
{
    protected static string $title = 'sales.by_month';
    protected static int $columns = 8;

    // Optional: a select in the header that reloads only this widget. The first one is the default.
    protected function filters(): array
    {
        return [
            '12m' => 'admin-panel::messages.widget_period_12m',
            '30d' => 'admin-panel::messages.widget_period_30d',
        ];
    }

    protected function chart(?string $filter): Chart
    {
        return Chart::line()                                  // or Chart::bar()->stacked(), Chart::doughnut()
            ->labels(['Jan', 'Feb', 'Mar'])
            ->dataset(__('sales.revenue'), [1250000, 980000, 1430000])
            ->dataset(__('sales.costs'), [800000, 750000, null], color: 'danger')
            ->money();                                        // values in cents; or ->weight(), ->number(), ->percent()
    }
}
```

Each dataset has one value per label (`null` leaves a gap). The browser receives `Chart::toArray()`:

```json
{
    "type": "line",
    "stacked": false,
    "sparkline": false,
    "locale": "pt-BR",
    "labels": ["Jan", "Feb", "Mar"],
    "datasets": [
        { "label": "Revenue", "data": [1250000, 980000, 1430000], "color": null },
        { "label": "Costs", "data": [800000, 750000, null], "color": "danger" }
    ],
    "format": { "type": "money", "scale": 2, "minDecimals": 2, "maxDecimals": 2, "prefix": "R$ ", "suffix": "" }
}
```

Values stay in their unit (cents, grams); the browser divides them by 10^`scale` and formats them with `Intl.NumberFormat` in the app's locale, on the axis and in the tooltips, like the PHP formatter does.

**Colors** come from the theme, never from the script: series take `--ap-chart-1`…`--ap-chart-8` in order (a doughnut colors its slices with them). By default the palette is derived from the theme colors (primary, accent and their shades, secondary, info, success); set your own with `$chart-colors: (#00255f, #f59e0b, …)` in the SCSS `@use … with (…)`. A dataset's `color` pins a palette position (`color: 3`) or a theme color name (`color: 'danger'`).

**Accessibility:** the canvas has an `aria-label` with the title and the chart type, and the same data follows in a visually hidden table. Animations are off for users who prefer reduced motion. Charts fill their card, redraw when it resizes and are destroyed when Livewire replaces them (new filter, navigation).

### Chart.js setup

Chart.js is loaded only on pages that have a chart (a dynamic `import()` from the panel's script, as a separate chunk), and only the line, bar and doughnut parts are registered, so the rest of Chart.js is left out of the bundle. Install it in the app:

```bash
npm install chart.js
```

When the package is installed through a Composer **path repository** (a symlink), Vite resolves `chart.js` from the package folder instead of the app. Tell it to use the app's copy in `vite.config.js`:

```js
export default defineConfig({
    // ...
    resolve: {
        dedupe: ['chart.js'],
    },
});
```

### Threaded servers (Apache mod_php on Windows)

Lazy widgets load in parallel requests. Under a threaded PHP server, such as Apache with mod_php on Windows (Laragon, XAMPP), Laravel's default of copying `.env` into the process environment with `putenv()` is not thread-safe: a request that ends clears those variables while another one is still reading them, and that one runs with the defaults (another session cookie, app key and database), failing with 419, 404 or 500. Keep the values per request by calling, at the top of the app's `bootstrap/app.php`:

```php
Illuminate\Support\Env::disablePutenv();
```

Cached configuration (`php artisan config:cache`, as in production) does not read `.env` per request and is not affected; neither is PHP-FPM or `php artisan serve`.

## Testing

```bash
composer test
composer lint:test
npm ci && npm run test:scss   # compiles the design system (default and custom theme)
npm run test:js               # form, chart and widget scripts (node:test)
```

## License

MIT. See [LICENSE.md](LICENSE.md). Bundled Lucide icons: ISC, see [resources/icons/LICENSE](resources/icons/LICENSE).
