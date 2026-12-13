# Changelog

All notable changes to this project are documented here.

The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [2.1.2] - 2026-12-13

### Changed
- The admin screen and the import log use colons instead of long dashes, and
  the log's section headings ("Shipping Classes", "Shipping Zones", "General
  Shipping Settings") no longer have dashes around them. Translations of the
  changed strings need updating.

## [2.1.1] - 2026-12-07

### Fixed
- A dry run with "Create missing shipping classes" now shows what the import
  would store. It counted the classes it would create as absent, so a method
  that only gained their costs was reported as unchanged, and the flat rate's
  "no class" cost and calculation type (fields WooCommerce shows only on a
  site with shipping classes) were reported as skipped although the import
  stores them. The costs of those classes are named by the class's slug.
- The flat rate's "Shipping class costs" heading is no longer reported as a
  skipped setting, nor as a changed value.

## [2.1.0] - 2026-12-07

### Fixed
- Costs are stored as plain numbers, as WooCommerce's admin stores them when a
  shipping method is saved: "." as decimal point and no thousand separator.
  A cost copied as "1,000" was read by WooCommerce's cost formula as 1, since
  it reads every comma as a decimal point. The import converts flat rate
  costs, class costs and "no class" costs, local pickup costs, free shipping
  minimum amounts and every price or decimal field of a method from the
  source's number format, then runs them through the method's own validation.
  In cost formulas (with `[qty]`, `[cost]`, `[fee]` or an operator) only the
  thousand separator between digits is removed. The log marks every value it
  converted.
- On an update, a method's settings are replaced by the file's, so class
  costs left under another site's class IDs by an earlier import are removed.

### Added
- The export records the source's price thousand and decimal separators
  (`number_format`) and writes costs as plain numbers. Files from earlier
  versions have no `number_format`: in their costs, a comma followed by exactly
  three digits is read as a thousand separator, and the log marks each value
  read this way.
- "Zones that already exist here": skip them (the default), update them, or
  add a copy. Update makes a zone's locations, order and methods those of the
  file, the zone "Locations not covered by your other zones" included: its
  methods are paired with the file's by type and order and updated in place,
  the file's other methods are added and the zone's other methods removed.
- "Create missing shipping classes", off by default. Unchecked, the import
  creates no class: a cost whose class this site lacks is skipped and listed
  as a warning.
- The dry run lists every value it would store or change: each setting of a
  method it would add, and each change, with old and new value, of a method
  it would update.
- Unit tests for the number conversion and the class cost mapping
  (`tests/run.php`), run by the Lint workflow.

### Changed
- "Skip existing zones" is now the "Skip" choice of "Zones that already exist
  here"; unchecking it is now "Add a copy".
- Shipping classes are no longer created unless "Create missing shipping
  classes" is checked.
- A method's settings are the file's values plus the defaults of the fields
  the file does not set, as before; on an update, settings the method had
  that the file does not set are not kept.

## [2.0.2] - 2026-11-29

Checked against the Plugin Handbook and the Plugins Team's list of common
issues on developer.wordpress.org, and against the WordPress Codex.

### Changed
- The export and import forms are handled on the screen's own
  `load-{$hook_suffix}` action, as the Plugin Handbook recommends for forms on
  a custom admin page, instead of on `admin_init` for every admin request.
- The import ends with a redirect back to the screen (Post/Redirect/Get), so
  reloading the result does not submit the file again.
- Nonces are checked with `check_admin_referer()`: an expired or forged form
  shows WordPress's "link expired" screen (403) instead of doing nothing, and a
  user without the capability gets a 403 message.
- The admin notice is stored per user.
- The plugin loads only in the admin area (`is_admin()`).
- The admin stylesheet is matched against the hook suffix WordPress returned
  for the screen rather than one built by hand.
- The export reads each method's settings through
  `WC_Shipping_Method::get_instance_option_key()`.
- The plugin header's description is shorter than the 140 characters the
  Handbook allows.
- `uninstall.php` no longer switches to every site of a network: the notice
  transient expires within a minute and WordPress removes it.
- The screen's labels and notes are translatable as whole sentences, with
  their emphasis inside the string (kept safe with `wp_kses()`), instead of
  separately translated fragments joined together, as the Codex's "I18n for
  WordPress Developers" asks.
- No translatable string starts with spaces any more: the indentation of a
  zone's method lines in the import log is added outside the translation.

### Fixed
- The import log's indentation of methods and their settings now shows; the
  screen used to collapse it.
- The readme and the admin screen's notes still said that a per-class cost
  whose class cannot be matched is kept; since 2.0.1 it is skipped.

## [2.0.1] - 2026-11-28

### Changed
- An import file is sanitised and validated before anything in it is stored.
  Right after the file is read, only the fields of the export format are kept,
  each cast to its type, with every string sanitised. Before each write, values
  are checked against the site: method settings go through the method's own
  WooCommerce field validation (as when its settings form is saved, including
  cost formulas and select options), general shipping options must be values
  WooCommerce allows, zone locations must be countries, states or continents
  WooCommerce knows, and method types must be registered. Whatever fails is
  skipped and listed in the import log, the dry run included.
- A method's settings now include WooCommerce's defaults for the fields the
  file does not set, as when the method is added by hand.
- A `class_cost_<id>` key whose shipping class cannot be matched on the target
  site is skipped. Kept, it would point at whatever class has that ID there.

## [2.0.0] - 2026-11-24

### Changed
- Renamed from "WC Shipping Migrator" to "Shipping Migrator for WooCommerce" for
  the WordPress.org plugin directory, whose rules keep "WC" out of plugin names
  and slugs. The plugin folder and main file, the text domain and the admin
  page are now `shipping-migrator-for-woocommerce`, and the code prefix is
  `smfw` (was `wcsm`). A site with 1.x installed deletes it and installs 2.0:
  the plugin stores no settings of its own, so nothing is lost.
- Export files are unchanged and move between 1.x and 2.0 in both directions.

### Removed
- The plugin no longer loads its translations itself: WordPress loads them
  (from translate.wordpress.org) on its own.

## [1.2.1] - 2026-11-24

### Added
- Compatibility with the WooCommerce Cart and Checkout blocks is declared (the
  plugin does not touch them), so WooCommerce no longer lists it as possibly
  incompatible there.
- `readme.txt` in the WordPress plugin format, `SECURITY.md` (how to report a
  vulnerability privately) and `CREDITS.md` (no third-party code is bundled).

### Changed
- Tested with WordPress 7.1 and WooCommerce 11.3 (`WC tested up to: 11.3`).
- The import reads the uploaded file's `$_FILES` entry right after its nonce and
  capability checks and passes it on, instead of reading it in a helper.

## [1.2.0] - 2026-08-26

First public release.

### Added
- Full internationalisation: all user-facing strings are translatable, with a
  `.pot` template in `languages/`.
- `uninstall.php` to clean up the plugin's transient on deletion.
- Explicit WooCommerce HPOS compatibility declaration, so the plugin is no
  longer listed as incompatible under Settings → Advanced → Features.
- Runtime guard and admin notice when WooCommerce is missing or inactive.
- "Open Migrator" shortcut on the Plugins screen.
- Allowlist check on import for general shipping options, so a hand-edited
  export file cannot write arbitrary `wp_options` rows.
- Upload hardening: `is_uploaded_file()` validation and PHP upload error
  reporting.

### Changed
- Split the single-file plugin into a class-per-responsibility structure under
  `includes/`.
- Moved the inline `<style>` block to `assets/css/admin.css`, enqueued only on
  the plugin's own admin screen.
- Nonce values are now unslashed and sanitised before verification.
- `date()` replaced with `gmdate()` for export filenames.
- Capability check added to the page renderer as defence in depth.

### Fixed
- Export filename no longer depends on server timezone configuration.
- Zone 0 methods are no longer duplicated on re-import. Zone 0 always exists,
  so the "Skip existing zones" option cannot protect it; a method is now
  skipped when the zone already contains one of that type. The check runs
  against a snapshot taken before the import loop, so a file that legitimately
  contains two methods of the same type into an empty zone still imports both.

## [1.1.0] - Internal

### Added
- Shipping class cost remapping (`class_cost_XX`) via slug matching.
- Dry-run mode.
- Skip-existing-zones option.
- Opt-in import of general shipping settings.

## [1.0.0] - Internal

Initial working version: export and import of shipping zones, methods,
classes and settings.
