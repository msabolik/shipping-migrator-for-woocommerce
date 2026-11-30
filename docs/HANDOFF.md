# Handoff

Updated by every pull request. The next Claude session starts here. This repository is public: write for any reader.

## State

- Version 2.0.2 (merged and uploaded to the WordPress.org review on 2026-11-29, waiting for the reviewer): checked against the Plugin Handbook and the Plugins Team's common issues on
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
- `CLAUDE.md`: no claude.ai session links in commits, pull requests, issues or comments (2026-11-30).

## Next steps

1. WordPress.org review: 2.0.2 is uploaded and the owner replies in the review email thread. The reviewer's next
   round may raise more issues: fix them all in one pull request, bump the version, and give the owner the zip to
   upload plus a brief reply. Do not send status requests (the review email asks not to, unless a month passes).
2. After approval, releases go to the directory's SVN: a workflow for that comes once the plugin is approved.
3. WordPress 7.2 is due on 2026-12-08: the next Compatibility run opens the issue "Compatibility check" for it.
4. WooCommerce 11.6 will require PHP 8.1 (developer advisory of 2026-09-29). Raising `Requires PHP`, `Requires at
   least` (6.0) or `WC requires at least` (7.0) is the owner's decision.

## Open questions for the owner

- None.
