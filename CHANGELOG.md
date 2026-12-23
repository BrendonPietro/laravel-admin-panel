# Changelog

All notable changes to this package. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and versions follow [Semantic Versioning](https://semver.org/): a change that breaks an app using the
package only ships in a new major version.

## [Unreleased]

### Added

- Signing in with a username instead of the e-mail (`admin-panel.auth.login`), with opt-in migrations
  for the `users.username` column and for users without an e-mail. Off by default.
- `admin-panel.brand.sign_in_logo`: a logo for the sign-in screens only, shown larger than the
  sidebar's `brand.logo`.
- `admin-panel.brand.app_icons`: favicon, PNG icons, Apple touch icon, web app manifest and theme
  color in the head of every panel screen, also available as `<x-admin-panel::app-icons />`.
- Tables can keep their filters in sight (`$filtersInSight`, or `admin-panel.tables.filters_in_sight`
  for every table), with `Filter::primary()` for phones and a "Clear filters" button.
- `DateRangeFilter::shortcuts()`: today, this week and this month.
- `SearchSelectFilter`: a filter searched on the server, without sending the whole list; the
  `<x-admin-panel::select>` takes `remote-search` in Livewire forms.
- `TableComponent::searchPlaceholder()` and `defaultSortLabel()`.
- `Column::nowrap()`.
