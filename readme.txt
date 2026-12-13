=== Shipping Migrator for WooCommerce ===
Contributors: msabolik
Donate link: https://github.com/sponsors/msabolik
Tags: woocommerce, shipping, shipping zones, export, import
Requires at least: 6.0
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 2.1.2
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Export and import WooCommerce shipping zones, methods, classes and settings between sites, with per-class costs remapped to the target's classes.

== Description ==

WooCommerce has no built-in export for its shipping configuration. Shipping Migrator for WooCommerce moves it from one site to another: shipping classes, zones with their locations (the "Locations not covered by your other zones" zone included), every shipping method instance with its settings, enabled state and order, and, if you opt in, the general shipping options.

Flat rate costs per shipping class are stored under the class's term ID, which differs from site to site. The import maps each one through the class's slug to the class on the target site, and lists every rewritten key in its log. A cost whose class does not exist on the target is skipped and flagged in the log, so it can never land on a different class. Missing classes are created only if you ask for it.

Costs are stored as plain numbers, the way WooCommerce stores them when you save a shipping method: the source's thousand separators are removed and its decimal separator becomes a point. A cost written as "1,000" would otherwise be charged as 1.

By default the import only adds, and skips zones whose name already exists. You can also have it update those zones: their locations, order and methods become those of the file. It never deletes a zone or a shipping class. A dry run, on by default, lists everything it would create, change or remove, down to each value, without writing anything.

The plugin works only for users who can manage WooCommerce, and it stores nothing of its own beyond a short-lived admin notice.

== Installation ==

1. In WordPress, go to Plugins > Add New Plugin, search for "Shipping Migrator for WooCommerce", then Install Now and Activate. WooCommerce must be active.
2. Open WooCommerce > Shipping Migrator.

You can also download the zip of any release from https://github.com/msabolik/shipping-migrator-for-woocommerce/releases and upload it under Plugins > Add New Plugin > Upload Plugin.

== Frequently Asked Questions ==

= Does it copy which products belong to which shipping class? =

No. It moves the shipping configuration, not the catalogue: it remaps the per-class costs and, if you check "Create missing shipping classes", creates the classes the site lacks, but assigning products to classes is part of your product import.

= What happens when I import the same file twice? =

With "Skip" chosen for existing zones (the default), zones whose name already exists are skipped whole, and the fallback zone gets no second method of a type it already has. With "Update", each of those zones is brought in line with the file: changed rates are applied, methods the file does not have are removed, and a second import changes nothing. Run it as a dry run first: the log lists every value that would change.

= Why does the log say a comma was read as a thousand separator? =

Files exported before version 2.1.0 do not record the source's number format. In their costs, a comma followed by exactly three digits ("1,000") is read as a thousand separator, and every value read this way is marked in the log, so you can check it. Export the file again with 2.1.0 or later to avoid the guess.

= Is the export file safe to share? =

It contains your store's shipping configuration and its address. Treat it like any other configuration backup.

== Changelog ==

= 2.1.2 =
* The admin screen and the import log use colons instead of long dashes.

= 2.1.1 =
* A dry run with "Create missing shipping classes" checked now lists the costs of the classes it would create and the "no class" cost and calculation type, as the import stores them, instead of reporting such methods as unchanged or those settings as skipped.
* The flat rate's "Shipping class costs" heading is no longer reported as a skipped setting.

= 2.1.0 =
* Costs are stored as plain numbers, as WooCommerce stores them when you save a shipping method. A cost copied as "1,000" was charged as 1. The export records the source's number format and writes plain numbers; older files are read with a guess that the log marks.
* Existing zones can now be updated from the file (locations, order, methods), not only skipped or copied.
* Missing shipping classes are created only when "Create missing shipping classes" is checked; otherwise their costs are skipped with a warning.
* The dry run lists every value it would store or change.

= 2.0.2 =
* After an import the screen reloads with the log, so refreshing the page no longer submits the file again.
* An expired form now shows WordPress's own "link expired" message instead of doing nothing.
* Two people importing at the same time each see their own log.
* The plugin loads only in the admin area.
* The screen's texts translate as whole sentences, and the import log indents each zone's methods again.

= 2.0.1 =
* Every value in an import file is now sanitised and validated before it is stored: method settings with each method's own WooCommerce field validation, general shipping options against the values WooCommerce allows, and zone locations, method types and shipping classes against what exists on the site. Anything that does not pass is skipped and listed in the import log.
* A per-class cost whose shipping class cannot be matched on the target site is now skipped instead of kept under its old class ID.

= 2.0.0 =
* Renamed from "WC Shipping Migrator" to "Shipping Migrator for WooCommerce" for the WordPress.org plugin directory, whose rules keep "WC" out of plugin names. The plugin folder, file and text domain are now shipping-migrator-for-woocommerce. Export files still move between all versions.
* Translations come from translate.wordpress.org.

= 1.2.1 =
* Declares compatibility with the WooCommerce Cart and Checkout blocks (the plugin does not touch them), so WooCommerce no longer lists it as possibly incompatible there.
* Tested with WordPress 7.1 and WooCommerce 11.3.

= 1.2.0 =
* First public release.
