# Changelog

## 3.2.0 (2026-12-13)

### Changed

- **Categories and tags (`FilterProp`) now enforce the permissions of their holder page** (#3).
  Until now `canView()`, `canEdit()`, `canDelete()` and `canCreate()` returned `true` for everyone,
  anonymous visitors included, unless an extension said otherwise. The CMS only reaches them through
  the holder's edit form, so this enforces what the CMS already implied, but any other way in (a
  custom endpoint, GraphQL or an API) inherited "everyone may". Now:
  - `canView()`: the member may view the holder page.
  - `canEdit()`, `canDelete()`: the member may edit the holder page.
  - `canCreate()`: the member may edit the holder page when one is known (pass it as
    `$context['Parent']`, as for `SiteTree::canCreate()`); otherwise the member needs CMS pages
    access (`CMS_ACCESS_CMSMain`, config `FilterProp.cms_permission_code`).
  - A category or tag whose holder no longer exists: CMS pages access for all four.
  - Extensions still decide first (`extendedCan()`), as in core; the current user is used when no
    member is passed.
- **An item's Categories and Tags fields offer creating a new one only when the member may create
  it** (`FilterProp::canCreate()` with the item's holder): an editor without edit rights on the
  holder can still pick existing categories and tags, but no longer adds new ones to the holder.
  This replaces the two `@TODO check privileges` on the `TagField`s.

### Added

- `FilterProp::getHolderPage()`: the holder page a category or tag belongs to, or null.

### Upgrading

- Nothing to do for a CMS set up as usual: an editor who can edit the holder page can still do
  everything with its categories and tags. Code that reads or writes categories or tags as another
  member, or as nobody (a front-end form, a task that checks `canEdit()`), now gets the holder's
  answer; grant it through an extension on `FilterProp` if that is what you want.

## 3.1.2 (2026-11-09)

### Fixed

- **Categories and tags are listed in the order they were added** (`FilterProp.default_sort`,
  `"ID" ASC`): in the holder's CMS grids and the front-end filter dropdowns. There was no sort, so
  the order was the database's: creation order on MySQL/MariaDB in practice, but not guaranteed,
  and on PostgreSQL an edited category could move to the end. Visible only where the database did
  not already return creation order.

### Tests

- The intermittent Silverstripe 6 browser failure of the inline-category spec (#6) was a race in
  the test helper, not row order: `saveDraft()` could return before the CMS had replaced the edit
  form, and on Silverstripe 6 the stale form still shows the inline-added row at the top. It now
  waits for the form to be replaced.

## 3.1.1 (2026-10-08)

### Fixed

- **The date archive works on PostgreSQL and SQLite.** The date filter used MySQL's `YEAR()`,
  `MONTH()` and `DAY()`, which those databases do not have, so filtering by date failed there
  (#4). It now matches the chosen year, month or day as a date range on
  `managed_object_date_field`, which also lets the database use an index on that field. Results on
  MySQL/MariaDB are unchanged for every date the archive dropdown and its URLs produce. A date that
  names no real period (month 13, 30 February, not a number, a day without a month, or a year
  outside 1000-9998) matches nothing.
- **Whether a field or tab named `Categories` is removed from the holder's CMS fields no longer
  depends on the date archive setting** (#5). It is now removed when the categories filter is
  available (`categories_active`), before the module places its own Categories grid, as already
  happened for Tags. A holder with `categories_active: false` keeps a `Categories` field of its own.

## 3.1.0 (2026-09-25)

Silverstripe 5 and 6 from one line (`main`, renamed from `master`). Silverstripe 4 is not
supported; projects on it can stay on the `2.0.x` tags.

### Upgrading

- **From 2.0.x (Silverstripe 5):** change your constraint to `^3.1`. Nothing to migrate in the
  database. If you applied the extensions by their SS3-era short names (`FilterableArchiveHolderExtension`
  and friends, as the old README showed), use the namespaced class names in the README's Setup section.
- **From 3.0.x (Silverstripe 6):** a `^3` constraint picks this up. Nothing to migrate.
- The module now requires `symbiote/silverstripe-gridfieldextensions` (`^4 || ^5`), which the
  holder's category/tag grids always used, and `silverstripe/cms` rather than only framework.
  Composer installs both.

### Fixed

- **An item page whose parent is not a holder no longer hangs.** `getHolderPage()` re-read the same
  parent on every pass of its loop, so for such an item (or one at the root of the site tree) the
  request, including the item's CMS edit form, ran until PHP's time limit. It now walks up the tree
  and finds a holder further up too.
- **Editing an item without a holder above it, and `getRelatedItems()` on it, no longer fatal.**
- **A `Datetime` date field keeps its time when the item is saved in the CMS.** The module always
  added a plain date field, which reset the time to 00:00:00 on every save. It now uses the field's
  own form field (a date field for a `Date`, a date-and-time field for a `Datetime`).
- **Silverstripe 6: the holder's filter settings respect their toggles again.** SS6 scaffolds page
  fields from extensions, so the label/unit fields and "items per page" showed even while switched
  off, and the categories/tags relations were scaffolded on items as well. Both extensions now
  exclude these from scaffolding (`scaffold_cms_fields_settings`).
- **Dropdown labels set in config on the holder class are used.** They were read from the
  extension's own config, so only the defaults (`Date`, `Categories`, `Tags`) ever showed.
- **Related items list each item once**, where one shares several tags/categories with this one.
- **The filter dropdowns build without a running controller** (a CLI task or queued job) instead of
  fataling.
- **Old `archive/2024/05` links filter again.** The route still existed but its year/month were
  never read, so it showed every item.
- **`FilterableArchiveFilter.ss` marks the active tag and date filters.** The tag wrapper closed its
  `class` attribute too early and both read the active value from the wrong scope, so the
  `tag-filtering`/`currently-filtering` classes never rendered.
- **English CMS labels load.** `lang/en.yml` was keyed `nl:`, so English fell back to the raw
  defaults (eg "DateTitle" instead of "Dates label").

### Changed

- Requires `silverstripe/cms ^5 || ^6`, `silverstripe/tagfield ^3 || ^4`,
  `symbiote/silverstripe-gridfieldextensions ^4 || ^5`, PHP `^8.1`.
- `composer.json` carries a `funding` entry.

### Removed

- `templates/GridFieldAddByDBField.ss`: an orphan. Its `GridFieldAddByDBField` class was deleted
  earlier (9a98395) and nothing in the module, in gridfieldextensions or in a known consumer theme
  renders it.
- `_config/upgrade.yml`: it mapped six SS3-era short names to namespaced classes that never existed
  on this line (see Upgrading above for the real class names), and without a `---` header block its
  `mappings:` key was loaded as ordinary config.

### Added

- A behavioural test suite (`tests/`) and CI across Silverstripe 5 and 6.
- A `LICENSE` file. The licence is unchanged (BSD-3-Clause, as `composer.json` always declared);
  the file names the copyright holders: Michael van Schaik (Restruct), Itayi Patrick Chito-voro and
  Bart van Irsel.
- README: setup with the current class names, every config option, the templates and the public API.

### Tested before release

- The suite passed on PHP 8.1 with Silverstripe 5 and on PHP 8.4 with Silverstripe 6 (independent
  verification run, 57 tests, before the non-page-owner tests were added), and with all 62 tests
  (216 assertions) on PHP 8.3 with Silverstripe 5 (PHPUnit 9) and 6 (PHPUnit 11).
- Known consumers: 6 composer-declared consumers, plus 11 trees with a checked-in pre-Composer copy
  (none can resolve 3.1.0).

## 3.0.2, 3.0.1, 3.0.0

Silverstripe 6 only (`silverstripe/framework ^6`).

## 2.0.11

Silverstripe 4 and 5.
