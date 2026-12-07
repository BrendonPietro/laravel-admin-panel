# Laravel Admin Panel

[![Tests](https://github.com/BrendonPietro/laravel-admin-panel/actions/workflows/tests.yml/badge.svg)](https://github.com/BrendonPietro/laravel-admin-panel/actions/workflows/tests.yml)

A fully custom, reusable admin panel for Laravel 13, built from scratch with no UI framework:

- SCSS design system (tokens, grid, utilities) with per-project theming (colors and logo)
- Blade + Livewire + Alpine.js components: layout, forms, tables, modals, toasts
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

## Testing

```bash
composer test
composer lint:test
```

## License

MIT. See [LICENSE.md](LICENSE.md).
