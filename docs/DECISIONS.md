# Decisions

One line per decision, newest first: `YYYY-MM-DD: what was decided and why`.

- 2026-12-07: A shipping class that the target site lacks is created only when "Create missing shipping classes" is
  checked (off by default); otherwise its costs are skipped with a warning. Existing zones can be updated from the
  file ("Update", not the default), so a re-import can correct zones an earlier import copied.
- 2026-11-24: The plugin will be published on WordPress.org, so it is renamed "Shipping Migrator for WooCommerce"
  (slug `shipping-migrator-for-woocommerce`): the directory keeps "WC" out of plugin names and slugs.
- 2026-11-24: The repository follows the owner's rules for public plugins (`CLAUDE.md`): licensing first (only code
  that may be published, under GPL-2.0-or-later), the WordPress and WooCommerce standards, and a monthly
  compatibility check against the newest WordPress and WooCommerce.
- 2026-11-30: No claude.ai session links in commits, pull requests, issues or comments (`CLAUDE.md`). The history was
  rewritten once to remove the earlier ones; co-author lines stay.
- 2026-11-30: The plugin was approved on WordPress.org. Its releases go there from a GitHub workflow when the owner
  publishes a GitHub release (tag `vX.Y.Z`), with the SVN password in a release-only environment, not by hand.
- 2026-12-13: No long dashes (U+2014) in any text in this repository: strings, docs, comments, changelog.
  Use a colon, comma, parentheses or a new sentence instead.
