# Changelog

All notable changes to this package. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and versions follow [Semantic Versioning](https://semver.org/): a change that breaks an app using the
package only ships in a new major version.

## [1.0.0] - 2026-12-23

First stable release. Requires PHP 8.4 or 8.5 and Laravel 13.

### Added

#### Layout and design system

- SCSS design system (tokens, grid, utilities) themed by each app, with no UI framework.
- Responsive layout with a permission-aware sidebar menu, topbar, breadcrumbs and Lucide icons;
  apps add their own icons.
- Modals, confirmation dialog, toasts, empty and loading states, buttons.
- 403 and 404 pages inside the panel; a standing notice for the whole installation and for the
  sign-in screens.
- `brand.logo`, `brand.sign_in_logo` for the sign-in screens and `brand.app_icons` for the browser
  tab and a phone's home screen (also as `<x-admin-panel::app-icons />`).
- English and Brazilian Portuguese.

#### Forms

- Text, textarea, toggle, native and searchable select (single or multiple, with search keywords and
  a server-side search in Livewire), money and weight as integers, masks (phone, CPF/CNPJ, CEP),
  image upload and repeater, in regular forms and in Livewire.
- Refusing to save over a change made while the screen was open.

#### Tables

- Livewire data table with search, filters, sorting, pagination, row and bulk actions, chosen
  columns, `nowrap()` columns, card layout on phones and state in the URL.
- Filters always in sight (per table or for every table), with the ones that stay on phones,
  date-range shortcuts and `SearchSelectFilter` for long lists.
- Export to Excel, CSV and PDF, queued when large.

#### Accounts and access

- Sign-in with Laravel Fortify: by e-mail or by username (`auth.login`), password reset by e-mail,
  optional two-factor authentication and a lock after wrong attempts.
- Users, roles and permissions of its own on Laravel's Gates, with super admins, lockable profiles
  and deactivation instead of deletion.
- `admin-panel:user` and `admin-panel:super-admin` commands.
- Opt-in account security (`account_security.enabled`): password recovery by username
  or e-mail, sent by the queue with single-use links; a new password signs out the other devices and
  is told by e-mail; only super admins change someone else's password; a "Sign-ins and passwords"
  screen; IP addresses kept without their last part. `AdminPanel::mailFrom()` sets the sender.

#### Records of what was done, settings and data

- Audit log of model, relation, security, settings and app events, with pruning.
- Typed settings declared by the app, edited on one screen.
- Spreadsheet imports with a downloadable template, column mapping, preview and error report; rows
  that exist are kept unless asked to update.

#### Dashboard

- Stat, list and chart (Chart.js) widgets, loaded lazily, with permissions.
