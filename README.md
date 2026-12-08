# Laravel Admin Panel

[![Tests](https://github.com/BrendonPietro/laravel-admin-panel/actions/workflows/tests.yml/badge.svg)](https://github.com/BrendonPietro/laravel-admin-panel/actions/workflows/tests.yml)

A fully custom, reusable admin panel for Laravel 13, built from scratch with no UI framework:

- SCSS design system (tokens, grid, utilities) with per-project theming (colors and logo)
- Responsive layout: sidebar with a permission-aware menu, topbar, breadcrumbs, page header
- Blade + Livewire + Alpine.js components: forms, tables, modals, toasts
- Authentication (login, password reset, optional 2FA)
- Users, roles and permissions (own implementation, integrated with Laravel Gates/Policies)
- Audit log, typed settings
- Excel/CSV importer with downloadable templates, Excel/PDF exporter
- Dashboard widgets (Chart.js)
- Fully translatable (`en` and `pt_BR` included)

> **Status: in development.** The API is not stable yet and breaking changes may happen at any time.

## Requirements

- PHP 8.3, 8.4 or 8.5
- Laravel 13

## Installation

> The package is **not on Packagist yet**. Until the first stable release, install it straight from GitHub.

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
        "brendonpietro/laravel-admin-panel": "dev-main"
    }
}
```

Then run:

```bash
composer update brendonpietro/laravel-admin-panel
```

After the first stable release it will be published on Packagist, and installing will be just:

```bash
composer require brendonpietro/laravel-admin-panel
```

The service provider is registered automatically through package auto-discovery.

Publish the config file (optional):

```bash
php artisan vendor:publish --tag=admin-panel-config
```

Translations and views can be published with the `admin-panel-lang` and `admin-panel-views` tags.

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

Add the file to the `input` list of `laravel-vite-plugin` in `vite.config.js`. The panel layout loads the entries listed in `admin-panel.vite.entries` (default: `resources/scss/admin.scss`).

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

The brand name and logo shown in the sidebar come from `admin-panel.brand`.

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

## Icons

```blade
<x-admin-panel::icon name="package" />                 {{-- decorative, aria-hidden --}}
<x-admin-panel::icon name="x" label="Close" size="sm" /> {{-- announced to screen readers --}}
```

The package bundles a subset of [Lucide](https://lucide.dev) icons in [`resources/icons`](resources/icons) (ISC license, see [`resources/icons/LICENSE`](resources/icons/LICENSE)). Sizes: `xs`, `sm`, `lg`, `xl`. Add your own SVGs (or override bundled ones) by registering a directory:

```php
AdminPanel::icons(resource_path('icons'));
```

## Testing

```bash
composer test
composer lint:test
npm ci && npm run test:scss   # compiles the design system (default and custom theme)
```

## License

MIT. See [LICENSE.md](LICENSE.md). Bundled Lucide icons: ISC, see [resources/icons/LICENSE](resources/icons/LICENSE).
