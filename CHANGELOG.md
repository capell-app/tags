# Changelog

All notable changes to `capell-app/tags` will be documented in this file.

## Unreleased

- Adding Tags to a site without Blog no longer makes every admin screen end in a server error. Tags is on the Settings screen there, as it is with Blog.
- With the Core release that shortens the admin menu, Tags is listed on the Settings screen.
- Adding Tags, or a package that needs it such as Blog, to a site that is already installed now gives the tag tables all their columns. Some were missing, and the home page could answer 500. To repair a site this has already happened to, run `php artisan capell:tags-install` on every copy of it, production included: deploying the code or running `php artisan migrate` does not repair it.
- Renamed the "Total Taggables" column to "Used by" and replaced the Tags page subheading with a plain description.
- Added an Export usage row action that downloads a tag's actor-scoped usage as a CSV, escaping spreadsheet formulas and counting records the actor cannot view without naming them.
- Added an idempotent standalone status migration that preserves host-owned tag status columns.
- Authorized custom tag-management bulk actions and added defense-in-depth policy checks during destructive merges and page-tag updates.
- Preserved multilingual source slugs as merge aliases and added canonical slug resolution for consumers that provide public tag routes.
- Added admin slug uniqueness validation scoped by locale, tag type, and site.

### 2026-06-04

- Bound the admin tag `type` field to `TagTypeEnum` through an enum-backed Select instead of free text.
- Updated tag factories to generate only supported enum-backed tag types.
- Declared Tags taxonomy capabilities and the `tags` cache tag in `capell.json`.
- Updated docs and tests for the enum-backed type and manifest capability contracts.

- Prepared package metadata and documentation for ongoing Capell 0.0.x package work.

## 2026-06-03

- Improved marketplace and Composer metadata for the Tags package.
- Promoted existing product screenshots into the package manifest.
- Added real Tags package health diagnostics for storage tables, tag model configuration, install status, and admin resource registration.
