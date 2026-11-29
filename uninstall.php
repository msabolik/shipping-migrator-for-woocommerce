<?php
/**
 * Runs when the plugin is deleted from the Plugins screen.
 *
 * The plugin stores almost nothing of its own: shipping zones, methods and
 * classes are WooCommerce data and must survive uninstallation. The only
 * plugin-owned data is a one-minute admin notice transient per user.
 *
 * The one of the user deleting the plugin is removed here, as is the shared
 * one versions before 2.0.2 used. Any other user's expires within a minute,
 * and WordPress deletes expired transients itself, so there is no need to
 * look through every user or, on a multisite network, every site.
 *
 * Nothing else is removed. Deleting a migration tool must never delete the
 * configuration it migrated.
 *
 * @package Shipping_Migrator_For_WooCommerce
 */

// WordPress defines this constant only when it is genuinely running an
// uninstall. Without the guard, hitting this file directly would execute it.
defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_transient( 'smfw_admin_notice_' . get_current_user_id() );
delete_transient( 'smfw_admin_notice' );
