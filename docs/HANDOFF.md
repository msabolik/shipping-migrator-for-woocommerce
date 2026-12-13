# Handoff

Updated by every pull request. The next Claude session starts here. This repository is public: write for any reader.

## State

- Version 2.1.2 (merged and released on WordPress.org on 2026-12-13 through the workflow, with the zip attached to
  the GitHub release; it also publishes the readme's `Donate link`): no long dashes (U+2014) anywhere in the repository, at the owner's
  request. Translatable strings use a colon where they had a dash, and the import log's three section headings
  ("Shipping Classes", "Shipping Zones", "General Shipping Settings") lost the dashes around them; README, changelog
  headings (`## [x.y.z] - date`) and code comments were reworded. `languages/shipping-migrator-for-woocommerce.pot`
  regenerated with WP-CLI 2.12.0 (102 strings), which also brings in 2.1.1's `cost of the new class "%s"`. Checked
  in the session: license check, PHP lint, WPCS (0 findings), unit tests (173 checks). No logic changed.
- Version 2.1.1 (merged and released on WordPress.org on 2026-12-07 through the workflow, with the zip attached to the
  GitHub release): three corrections to the import log. A dry run
  with "Create missing shipping classes" gives the classes it would create stand-in IDs (counting down from
  `PHP_INT_MAX`) and puts them in WooCommerce's class list for the request
  (`WC()->shipping()->shipping_classes`, reset after the zones step), so methods get the fields they have after the
  real import: the flat rate's `class_cost_<id>`, `no_class_cost` and `type` exist only on a site with shipping
  classes. The preview then lists those costs (named by the class's slug, never by the stand-in ID) instead of
  "unchanged" and "not a setting … skipped". The mapper's `PENDING` status is gone: a planned class maps like any
  other. Title-type fields (the flat rate's `class_costs` heading) are stored empty, as WooCommerce stores them,
  without a warning and without a line in the list of changes. Checked in the session: WPCS, the unit tests, and the
  stubbed smoke test of a site without classes (dry run without and with class creation, the real import, then a
  dry run reporting the method unchanged; the dry run listed the same values the import stored).
- Version 2.1.0 (merged and released on WordPress.org on 2026-12-07 through the workflow, with the zip attached to the
  GitHub release): costs are stored as plain numbers, and existing zones can be updated.
  `includes/class-smfw-number-format.php` converts costs, class costs, minimum amounts, price and decimal fields and
  cost formulas from the source's price separators, which the export now records (`number_format`) and writes out
  already converted; files without them are read with a guess (a comma followed by exactly three digits is a
  thousand separator) that the log marks. `includes/class-smfw-class-cost-mapper.php` maps `class_cost_<id>` by
  slug (taken out of the importer). The import screen has "Create missing shipping classes" (off by default; then
  such costs are skipped with a warning) and a choice for zones that already exist: Skip (default), Update (locations,
  order, methods paired by type and order, updated in place, added or removed, zone 0 included) or Add a copy. The
  dry run lists every value it would store or change. `tests/run.php` (no WordPress needed) tests the conversion and
  the mapping; the Lint workflow runs it on PHP 7.4 and the newest PHP. Checked in the session: WPCS, the unit tests,
  and the importer's paths (dry run, update twice, skip, add, class creation) against stubbed WordPress and
  WooCommerce classes written from WooCommerce 11.3.1's source. Before the release the owner tested the release zip
  on two WordPress 7.1 + WooCommerce 11.3 sites: export, dry run and import with "Update" (classes not created); a
  second import reported every zone and method unchanged.
- Version 2.0.2 (approved on WordPress.org and released there on 2026-11-30, the first release through the workflow): checked against the Plugin Handbook and the Plugins Team's common issues on
  developer.wordpress.org, and against the WordPress Codex (its "I18n for WordPress Developers" still has rules of
  its own: no translatable string starts or ends with whitespace, sentences are translated whole with their
  `<strong>` inside and `wp_kses()` on output). The forms are handled on the screen's `load-{$hook_suffix}` action (not `admin_init`),
  nonces with `check_admin_referer()`, the import ends in a redirect (Post/Redirect/Get), the notice transient is per
  user (`smfw_admin_notice_<user id>`), the plugin loads only when `is_admin()`, the header description is under 140
  characters, and the readme, README and admin screen no longer say that an unmatched class cost is kept. Tested on
  WordPress 7.1 + WooCommerce 11.3 with WP_DEBUG: export, expired nonce, a user without access, dry run and import
  with the redirect, per-user notices, a hostile file, front-end loading, uninstall; Plugin Check finds no errors.
- Version 2.0.1 (merged 2026-11-28): every imported value is sanitised and validated.
  `includes/class-smfw-import-sanitizer.php` does it in two passes: right after the file is decoded (format fields
  only, typed, strings sanitised), and before each write against the site (method settings through the method's own
  WooCommerce field validators, general options against WooCommerce's allowed values, zone locations, method types).
- Version 2.0.0 (released 2026-11-24): renamed from "WC Shipping Migrator" (slug `wc-shipping-migrator`, prefix `wcsm`) to
  "Shipping Migrator for WooCommerce" (slug and text domain `shipping-migrator-for-woocommerce`, prefix `smfw`), for
  the WordPress.org plugin directory, whose rules keep "WC" out of plugin names and slugs. The export format id stays
  `wc-shipping-migrator`, so files move between 1.x and 2.0. The plugin no longer calls `load_plugin_textdomain()`:
  WordPress loads its translations. `CREDITS.md` stays out of the release zip (Plugin Check expects no such file).
- Checks: Lint on every pull request (`.github/license-check.sh`, PHP syntax on PHP 7.4 and the newest PHP, the
  WordPress Coding Standards with an empty baseline); the Compatibility workflow on the 3rd of every month (tested-up-to
  values, WPCS, WordPress's Plugin Check on the release zip).
- Tested up to WordPress 7.1 and WooCommerce 11.3 (read: the WordPress 7.0 and 7.1 field guides and the WooCommerce
  developer advisories from 9.0 to 11.3; nothing touches the APIs this plugin uses).
- Releases reach WordPress.org through `.github/workflows/wordpress-org.yml` (`.github/wordpress-org-release.sh`),
  tested against a local SVN repository: a first release and a second one that removes a file go through; a
  version already released and one that does not match the plugin are refused.
- Checked after the 2.1.0 release (2026-12-07): the release zip is byte for byte `git archive v2.1.0` (no `tests/`,
  `docs/`, `.github/`); header, `SMFW_VERSION`, `Stable tag` and the changelogs agree; Plugin Check 2.2.0 with every
  check, experimental and low severity included, finds nothing on the release zip (WordPress 7.1, WooCommerce
  11.3); WPCS 0 findings; the unit tests pass; the directory shows 2.1.0. A smoke test of the release zip on two
  clean sites with WP_DEBUG (source with "." and "," as separators): export, dry run, import with "Create missing
  shipping classes" and "Update", then the same import again: costs stored as plain numbers (`1000.50`), class
  costs remapped, nothing in debug.log from the plugin. `languages/shipping-migrator-for-woocommerce.pot`
  regenerated with WP-CLI (104 strings, no warnings).
- GitHub Sponsors (2026-12-13): `.github/FUNDING.yml` shows the repository's Sponsor button; `readme.txt` has
  `Donate link: https://github.com/sponsors/msabolik`, which the directory shows from the next release (see Next
  steps, item 6). No version bump: nothing in the plugin changed.
- `CLAUDE.md`: no claude.ai session links in commits, pull requests, issues or comments (2026-11-30).

## Next steps

1. The plugin is approved on WordPress.org (2026-11-30). Releasing is publishing a GitHub release for the tag
   `vX.Y.Z`: `.github/workflows/wordpress-org.yml` puts it in SVN (`trunk/` and `tags/X.Y.Z`) and attaches the zip.
   Its SVN password is the secret `SVN_PASSWORD` of the environment `wordpress-org` (release tags `v*` only), set
   by the owner. 2.0.2 went out through it on 2026-11-30, 2.1.0 and 2.1.1 on 2026-12-07, 2.1.2 on 2026-12-13.
2. The directory page has no banner, icon or screenshots yet: they go in SVN's `assets/` folder (the Plugin
   Assets handbook page), which this workflow does not touch. Adding them is the owner's choice.
3. WordPress 7.2 is due on 2026-12-08: the next Compatibility run opens the issue "Compatibility check" for it.
4. WooCommerce 11.6 will require PHP 8.1 (developer advisory of 2026-09-29). Raising `Requires PHP`, `Requires at
   least` (6.0) or `WC requires at least` (7.0) is the owner's decision.
5. Next release (behaviour, so a version bump): the "General Shipping Settings" part of the import log says
   "Updated" for every option, even when its value is already the file's (a second import of the same file shows
   zones and methods as unchanged, but the options as updated). Compare before `update_option()` and log
   "unchanged" as the zones do.
6. A change to `readme.txt` alone (for example `Tested up to` once WordPress 7.2 is out) reaches the directory only
   with the next release: the directory shows the readme of `tags/<Stable tag>/`, and the release workflow never
   changes a published tag. A readme-only update would need its own step that commits `readme.txt` to `trunk/` and
   to the stable tag; that, and the directory's banner and icon in `assets/`, are the owner's choice. The FAQ answer
   on products and classes (it no longer says classes are always created) goes out with 2.1.1.
## Open questions for the owner

- None.
