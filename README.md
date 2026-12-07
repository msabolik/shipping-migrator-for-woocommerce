# Shipping Migrator for WooCommerce

Move WooCommerce shipping zones, methods, classes and their settings from one site to another — without rebuilding them by hand, and without the per-class costs silently pointing at the wrong classes.

![WordPress](https://img.shields.io/badge/WordPress-6.0%2B-21759b)
![WooCommerce](https://img.shields.io/badge/WooCommerce-7.0%2B-96588a)
![PHP](https://img.shields.io/badge/PHP-7.4%2B-777bb4)
![License](https://img.shields.io/badge/license-GPL--2.0--or--later-blue)

---

## The problem

WooCommerce has no built-in export for shipping configuration, and the reason it's awkward to add one is that the data lives in three different places:

| What | Where it's stored |
|---|---|
| Shipping classes | Terms in the `product_shipping_class` taxonomy |
| Zones, locations, methods | Custom tables (`woocommerce_shipping_zone*`) |
| Method instance settings | `wp_options`, keyed `woocommerce_{method}_{instance_id}_settings` |

A generic content exporter copies posts and terms. It doesn't touch custom tables, and even if it did, the instance IDs would collide with whatever already exists on the target.

**The part that actually bites is shipping class costs.** A flat rate method stores per-class costs as settings keys shaped like this:

```
class_cost_42  =>  "5.00"
```

`42` is the *term ID* of a shipping class **on the source site**. Term IDs come from an auto-increment column, so they're meaningless anywhere else — class 42 on the source might be a different class on the target, or might not exist at all.

Copy those settings verbatim and you get a shipping method that charges the wrong rates. It doesn't error. It doesn't warn. It just quietly bills customers incorrectly until somebody notices.

## How this solves it

Slugs are stable across installations; term IDs aren't. So the plugin exports classes together with their source term IDs, then resolves costs through a two-hop lookup on import:

```
old term ID  →  slug          (from the export file)
slug         →  new term ID   (from the target site)
```

Every rewritten key is reported in the import log:

```
↔ class_cost_42 → class_cost_17 (class "fragile")
↔ class_cost_51 → class_cost_23 (class "bulky")
⚠ class_cost_88 (class "cold-chain") — no matching class on this site, skipped
⚠ class_cost_93 — its class no longer exists on the source site, skipped
```

Keys that can't be resolved are **skipped and flagged**. Kept under the old ID, a cost would apply to whatever class happens to have that ID on the target site, or to none. The log line tells you which cost to set by hand.

Every other value in the file is checked before it is stored, too: method settings with each method's own WooCommerce field validation, general options against the values WooCommerce allows, and locations, method types and classes against what exists on the target site. Anything that fails is skipped and listed in the log.

### Costs are stored as plain numbers

WooCommerce stores costs with "." as decimal point and no thousand separator: its admin converts what you type when you save a plain cost. Cost formulas are stored as typed, and older versions and other tools stored plain costs as typed too. Such a value is charged wrongly: the flat rate's cost formula reads **every comma as a decimal point**, so "1,000" is charged as 1 and "1,670 * [qty]" as 1.67 per item.

So the export records the source's price separators (`number_format`) and writes costs as plain numbers, and the import converts each cost, class cost, minimum amount and price or decimal field from the source's format, then runs it through the method's own validation, as a save in wp-admin would:

| On the source | Separators | Stored |
|---|---|---|
| `1,000` | `,` thousands, `.` decimals | `1000` |
| `1.000,50` | `.` thousands, `,` decimals | `1000.50` |
| `1,670 * [qty]` | `,` thousands | `1670 * [qty]` |
| `0.1 * [qty]` | any | `0.1 * [qty]` |

In a formula only a thousand separator between digits (groups of three) is removed; everything else stays as typed. Files from before 2.1.0 do not record the separators: in their costs, a comma followed by exactly three digits is read as a thousand separator, and the log marks every value read this way.

## What it handles

- **Shipping classes** — the class definitions themselves (name, slug, description), created by slug if you check "Create missing shipping classes"; existing ones are left alone
- **Shipping zones** — name, sort order and all location rules (country, state, postcode, continent)
- **Zone 0** — the implicit "Locations not covered by your other zones" zone, whose methods are usually a store's fallback rates and are easy to lose in a migration. Guarded against duplication on re-import (it always exists, so it is never "skipped"), or updated like any other zone with "Update"
- **Shipping methods** — every instance with its full settings, enabled state and sort order
- **Shipping class costs** — remapped as described above
- **Costs** — stored as plain numbers, as described above
- **General shipping options** — opt-in, off by default
- **Cache invalidation** — WooCommerce shipping transients are flushed after import

## What it deliberately doesn't do

**It never deletes a zone or a shipping class.** By default the import only adds. Only when you choose to **update** existing zones does it remove something: the methods of those zones that the file does not have. A dry run lists each of them first.

**General settings are opt-in.** These options control which countries the store ships to. Importing them by default could stop a live store selling to its own market, so the checkbox starts unchecked.

## Requirements

- WordPress 6.0 or later
- WooCommerce 7.0 or later
- PHP 7.4 or later

## Installation

1. Download the latest release `.zip` from [Releases](https://github.com/msabolik/shipping-migrator-for-woocommerce/releases) (or, once it is listed, install it from the WordPress.org plugin directory)
2. **Plugins → Add New → Upload Plugin**
3. Activate
4. **WooCommerce → Shipping Migrator**

Or clone straight into your plugins directory:

```bash
cd wp-content/plugins
git clone https://github.com/msabolik/shipping-migrator-for-woocommerce.git
```

### Upgrading from 1.x

Until 1.2 the plugin was called **WC Shipping Migrator** (folder `wc-shipping-migrator`). WordPress.org keeps "WC" out of plugin names, so 2.0 is **Shipping Migrator for WooCommerce** in its own folder. WordPress sees it as a new plugin: deactivate and delete the old one, then install 2.0. The plugin keeps no settings of its own, so nothing is lost, and export files move between 1.x and 2.0 in both directions.

## Usage

### Export

Go to **WooCommerce → Shipping Migrator** on the source site and click **Export Shipping Settings**. You get a JSON file named for the source host and timestamp, for example:

```
wc-shipping-export-shop-example-com-2026-08-26-141530.json
```

The file is pretty-printed so you can read and diff it before importing. It contains your store's shipping configuration and its URL — treat it as you would any other configuration backup and don't commit it to a repository.

### Import

On the target site, go to the same screen, upload the file, and choose your options:

| Option | Default | What it does |
|---|---|---|
| **Dry run** | ✅ On | Produces the full log without writing anything |
| **Create missing shipping classes** | ⬜ Off | Creates the file's classes this site lacks; unchecked, their costs are skipped with a warning |
| **Zones that already exist here** | Skip | **Skip** them, **Update** them from the file, or **Add a copy** |
| **Import general shipping settings** | ⬜ Off | Overwrites shipping/selling country restrictions |

**Always dry-run first.** The log lists every class, zone, location and method that a real run would create, update, remove or skip, and every value it would store or change, with the value in the file when it was converted.

### What happens on re-import

| | Skip (default) | Update | Add a copy |
|---|---|---|---|
| Shipping classes | Skipped if the slug exists | Same | Same |
| Named zones | Skipped entirely, methods included | Locations, order and methods made those of the file | A second zone with the same name is created |
| Zone 0 methods | Skipped if a method of that type is already there | Made those of the file, like a named zone | Same as Skip |
| General settings | Overwritten, if opted in | Same | Same |

**Update** pairs the file's methods with the zone's by type, in their order: the first flat rate in the file updates the zone's first flat rate, and so on. Updated methods keep their instance IDs; their settings are replaced by the file's (fields the file does not set get their defaults). The file's other methods are added and the zone's other methods are removed. Importing the same file again changes nothing, and the log says so.

## How the remapping works

The interesting code is `SMFW_Class_Cost_Mapper::map()`.

Import runs in a fixed order, and the order is load-bearing:

1. **Shipping classes are imported first.** If you checked "Create missing shipping classes", any class in the file that doesn't already exist here (matched by slug) is created.
2. **The slug → term ID map is rebuilt** from the classes now present on this site — including the ones just created. Building this map before step 1 would miss them.
3. **Zones and methods are imported.** As each method's settings are written, every `class_cost_<digits>` key is passed through the two-hop lookup.

The regex is deliberately strict — `/^class_cost_(\d+)$/` — so a setting that merely happens to contain that substring is never touched. Anything that isn't an exact match passes through unmodified.

Zone 0 is special-cased throughout. `WC_Shipping_Zones::get_zones()` omits it because it isn't a real row that can be created or deleted, but it can still hold methods. The exporter adds it explicitly with an `is_zone_zero` flag; the importer sees the flag and attaches methods to the existing zone instead of trying to create one.

## Known limitations

- **Zone matching is by name.** Two zones with the same name on the target can't be told apart. WooCommerce stores no stable cross-site identifier for zones, so name is the only available handle.
- **Shipping classes are matched by slug.** Renaming a class between sites is fine; changing its slug isn't.
- **Product-to-class assignments are not migrated.** The plugin moves shipping *configuration*, not catalogue data. It rewires the per-class costs and, when "Create missing shipping classes" is checked, creates the classes the target lacks, but which products belong to which class is a product-level taxonomy relationship, and products are outside this plugin's scope. After importing, assign products to their classes with your usual product import, or in bulk from **Products → All Products**.
- **Existing classes are skipped, not updated.** If a class with the same slug already exists on the target, its name and description are left as they are. The slug is what the cost remapping needs, so a mismatched label is cosmetic — but it won't be reconciled for you.
- **Third-party method settings are validated, not remapped.** They go through the method's own field validation like any other, but if a shipping plugin stores its own references to local IDs — carrier accounts, package templates — those aren't rewritten. Only `class_cost_*` keys are understood.
- **Zones are updated only by name.** "Update" finds a zone by name, and pairs methods by type and order; a renamed zone is created anew, and a method moved between zones is removed from one and added to the other.
- **Zone 0 duplicate guard is by method type, not instance.** With "Skip" or "Add a copy", a method is skipped if zone 0 already contains one of that type. "Update" pairs them instead.
- **With "Add a copy", methods are always added.** The copy of a zone gets its own copy of each method.
- **Enabled state and sort order are written directly to the WooCommerce table.** No public API exists for setting these on an existing instance. The write is prefix-correct and fully format-bound, but it's a documented deviation from the CRUD layer.

## Project structure

```
shipping-migrator-for-woocommerce/
├── shipping-migrator-for-woocommerce.php   Bootstrap: header, constants, guards, boot
├── uninstall.php                   Removes the notice transient on deletion
├── includes/
│   ├── class-smfw-plugin.php       Wires hooks, owns the collaborators
│   ├── class-smfw-exporter.php     Reads config, streams the JSON download
│   ├── class-smfw-importer.php     Parses JSON, writes config, remaps IDs
│   ├── class-smfw-import-sanitizer.php  Sanitises and validates the imported data
│   ├── class-smfw-number-format.php     Converts costs to plain numbers
│   ├── class-smfw-class-cost-mapper.php Maps class costs to this site's class IDs
│   ├── class-smfw-admin-page.php   Renders the settings screen
│   └── class-smfw-notices.php      One-shot admin notice storage
├── assets/css/admin.css            Admin screen styles
├── tests/run.php                   Unit tests (php tests/run.php)
└── languages/                      Translation template
```

## Security notes

- Both handlers run only on the plugin's own screen and verify a nonce (`check_admin_referer()`) **and** the `manage_woocommerce` capability. A nonce proves the request came from the form; the capability check proves the user is allowed to do it. Both are required.
- The import redirects back to the screen when it is done (Post/Redirect/Get), so reloading the result never submits the file again.
- Every value in an import file is sanitised when the file is read and validated against the site before it is stored.
- Uploads are validated with `is_uploaded_file()` before being read, so a crafted request can't point the reader at an arbitrary server path.
- The importer only accepts general option keys from the exporter's allowlist, so a hand-edited JSON file can't be used to write arbitrary rows into `wp_options`.
- The one direct database write is prefix-correct and format-bound.

## Contributing

Issues and pull requests welcome. By opening a pull request you agree that your contribution is licensed under this repository's license, GPL-2.0-or-later. Please don't include code copied from other plugins or from anywhere without a GPL-compatible license; bundled third-party code is listed in [CREDITS.md](CREDITS.md).

The code follows the WordPress Coding Standards (tabs for indentation, Yoda conditions). Before you push, run the same checks as the Lint workflow does on every pull request:

```bash
.github/license-check.sh   # may this be published (license, headers, third-party code)
.github/wpcs.sh            # WordPress Coding Standards (.github/wpcs.sh fix fixes formatting)
php tests/run.php          # unit tests: number conversion and class cost mapping
```

A monthly Compatibility workflow compares the versions this plugin is tested with against the newest WordPress and WooCommerce and runs WordPress's Plugin Check.

## Security

Please report a security issue privately, not in a public issue: see [SECURITY.md](SECURITY.md).

## License

GPL-2.0-or-later. See [LICENSE](LICENSE). No third-party code is bundled ([CREDITS.md](CREDITS.md)).

Because this plugin calls WordPress and WooCommerce functions it's a derivative work of GPL code, so GPL is the only correct licence here — not a matter of preference.

## Author

**Marko Sabolić** — IT consultant, WooCommerce and Linux infrastructure.
[GitHub](https://github.com/msabolik) · [LinkedIn](https://www.linkedin.com/in/msabolik/)
