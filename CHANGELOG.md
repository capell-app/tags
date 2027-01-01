# Changelog

All notable changes to `capell-app/tags` will be documented in this file.

## Unreleased

- When you change the slug of a tag, its old address now leads to the new one, in each language. Before, it answered "Page not found". A tag that takes an old address has it from then on.
- A tag keeps its slug, and so its address, when it is renamed. A slug you typed stays as you typed it. A copy of a tag gets a slug of its own, in each of its languages.
- A tag without a site is shared by every site and is changed by whoever looks after every site, with **Featured** in the list too. Whoever looks after some sites chooses the site of a new tag.
- A tag typed in capitals, such as `NEWS` beside `News`, is the same tag. Two names with the same slug, such as `C++` and `C#`, get one address each. Saving an article or a page with such a tag was refused.
- Tags without a name in your admin language are shown by the name they have when you merge tags or manage the tags of pages.
- Saving a tag asks the database whether its slug is free, instead of loading every tag.
- Merging tags says in plain words which tag you keep and what changes.
- An article keeps its tags while it is in the bin, and has them again when you restore it. **Used by** counts it meanwhile, so its tags are not listed as unused. They come off when the article is deleted for good. The same holds for every record of your own that uses the `HasTags` trait of this package and goes into the bin first.
- Lists, clean-ups and links between tables find their rows through an index. Run the new migration.
- Names are shown exactly as typed in headings, lists and pickers, also when they hold signs such as `<` or `&`.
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
