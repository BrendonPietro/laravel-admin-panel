# Changelog

All notable changes to this package. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and versions follow [Semantic Versioning](https://semver.org/): a change that breaks an app using the
package only ships in a new major version.

## [Unreleased]

Upgrading from 1.1.0: rebuild your assets (`npm run build`). Published views keep working: those of `tables.table`, `topbar`, `modal` and `confirm-dialog` keep their old motion, and a published `tables.table` has no compact card and does not reflow.

### Security

- Requires `openspout/openspout` 5.20.2 or newer: earlier 5.x releases could run out of memory reading a crafted spreadsheet (GHSA-7g7f-p94m-g5hm, GHSA-pq3h-25qj-3r5g).

### Added

- `AdminPanel::placeOwnMenuItems()`: the app puts the users, roles, audit, sign-ins and settings entries where it wants, and their screens show that section in the breadcrumbs. Nothing changes without it.
- Changing screens without reloading the page, with Livewire's `wire:navigate` (`admin-panel.navigate`, off by default): the header and the menu stay put, the menu keeps its scroll, with the current page in sight, and its groups as the person left them, the menu's pages are fetched ahead on hover, and redirects after saving don't reload either. Read "Changing screens without reloading" in the README before turning it on: the app's scripts must not count on a fresh page.
- Compact cards on phones: `TableComponent::compactCard()` names what goes on each line, by column or with a `Column` made only for the card. Off by default. The action shown with its text leads as a button, and phones don't offer the columns menu.
- Lists don't scroll sideways on tablets: below the `xl` breakpoint, one that is wider than its card turns each row into a block of labelled values, with the sort buttons on top (`x-ap-fit-table`, for the app's own tables too: cells need `data-label`).
- `$transition-easing-enter` (`--ap-transition-easing-enter`).

### Changed

- Dialogs and toasts come in with that easing. Toasts never had an entrance before: the transition written on them did not run inside their list.
- Dropdown menus open out of their button, from 96% with a fade, in 150ms.
- Progress bars grow with `transform: scaleX()` instead of `width`. The moving end of the import bar is now straight: the track rounds the ends.
- From tablets to small laptops, table headings and row actions may take two lines, and the cells are closer.

### Fixed

- The menu draws the line between sections before an entry on its own that follows one, too: it used to read as part of the section.
- On phones, the columns and export menus under "More" no longer leave the screen on the left.

## [1.1.0] - 2026-12-24

The panel's new look, with a dark theme.

### Upgrading from 1.0.0

No view, token or option was removed, and views you published keep working with the old layout.
Rebuild your assets (`npm run build`) and check two things:

1. **`brand.logo` moved to the header.** It showed on the dark sidebar; it now shows on a light
   header. Look at it there: a logo made for a dark background vanishes. Give a logo for light
   backgrounds as `logo` and, if you want one for the dark theme, the light drawing as `logo_dark`.
2. **The dark theme is on**, following the device until the person chooses. Open your own screens
   in it: fixed colors (white backgrounds, hex text colors, images drawn for white) need the
   tokens (`ap.token('surface')`, `ap.token('text-color')`…). To keep the panel light only, set
   `ADMIN_PANEL_DARK_MODE=false` in `.env`, or add `'theme' => ['dark_mode' => false]` to
   `config/admin-panel.php`.

### Added

- Dark theme for the panel and the sign-in screens, following the device until the person chooses;
  its colors are derived from the light ones or given in the `$dark` SCSS map. Charts redraw at
  once. Turn it off with `admin-panel.theme.dark_mode`.
- A theme from `$primary` alone: surfaces, texts, sidebar, header and dark theme with the contrast
  of WCAG AA.
- Tokens for fields (`$field-bg`, `$text-quiet`, `$control-border`, field height and line),
  selected rows, header, card and toast corners, and `$contrast-colors`.
- `brand.logo_dark`, `brand.sign_in_logo_dark` and `brand.show_name`.
- An `icon` prop on inputs and native selects; icons for invalid, read-only and date fields.
- Menu groups open and close, and the menu can be tucked away on large screens; both are remembered.
- `tables.filters_on_phones`: with `button`, every filter waits behind a "Filters" button on
  phones, so the list starts near the top (`primary`, the default, keeps the primary ones in sight).
- Row actions can say what they do to each record: `labelUsing()`, `iconUsing()` and
  `textOnPhones()`.
- `ListWidget::$metaLabel` names once, in the header, the figures on the right of the rows.
- Every button answers the press.
- An open panel stays signed in: it renews the session every 10 minutes while visible and on coming
  back, and before sending anything it sat on (new route `admin-panel.session`).

### Changed

- On phones, the columns, export and secondary header actions of a table fold under "More".
- Date columns stay on one line.
- The sign-in screen has no sentence under its title (the strings stay for published views).
- "From" and "Until" sit under the fields of a date range, which line up with the other filters;
  the sort icon follows the name in right-aligned columns too.
- Motion: on a large screen the menu takes 200ms and the content changes place once, under it;
  the menu doesn't animate when the window crosses the breakpoint; the page dims at the pace of
  the drawer; check and radio marks grow from 90% with a fade; with animations turned off the
  spinner fades in place instead of stopping.
- The menu has 8px on each side of the lines between its sections.

- The header runs over the menu, across the page; on large screens only the content scrolls.
- In the dark theme the header takes the page color and the menu the card color.
- `brand.logo` is now shown in the header, on the light background, instead of the dark sidebar:
  a logo made for a dark background needs to move to `logo_dark`.
- The dark theme is on by default: screens of the app with fixed colors need the tokens, or set
  `theme.dark_mode` to false.
- Fields and buttons: pill shaped, with light and shadow for an edge; 40px high (44px on phones).
  Own checkboxes and radios; open lists styled where the browser allows it.
- Cards, tables and dialogs with 24px corners; no accent bars on the active menu item or on toasts;
  no underlined links.
- Derived defaults replace the fixed gray ones for surfaces, texts and sidebar; the header is 4.5rem
  and the sidebar 18rem.
- Views published before this version keep the old layout (menu over the full height) and do not
  renew the session.
- The notice of an ended session no longer asks to reload, which lost what was typed: it offers to
  sign in on another tab. A published `session-expired` view keeps the old one.

### Fixed

- A request that failed (no connection, an ended session) left its button disabled.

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
