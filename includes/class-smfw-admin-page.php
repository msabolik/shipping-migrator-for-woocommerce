<?php
/**
 * Renders the Shipping Migrator admin screen.
 *
 * @package Shipping_Migrator_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SMFW_Admin_Page
 *
 * Pure presentation. Form submissions are handled before this screen
 * renders (see SMFW_Plugin::register_menu()); an import then redirects back
 * here, so the screen only has a queued notice to display.
 */
class SMFW_Admin_Page {

	/**
	 * The markup allowed in the screen's translated strings.
	 *
	 * Emphasis stays inside the sentence it belongs to, so translators get
	 * whole sentences; wp_kses() keeps a translation from adding other markup.
	 *
	 * @var array
	 */
	const INLINE_HTML = array( 'strong' => array() );

	/**
	 * The screen's hook suffix, as add_submenu_page() returned it.
	 *
	 * @var string
	 */
	private $hook_suffix = '';

	/**
	 * Register the submenu entry under WooCommerce.
	 *
	 * `manage_woocommerce` is the right capability here rather than
	 * `manage_options`: shop managers configure shipping, and they do not
	 * hold `manage_options`.
	 *
	 * @return string|false The screen's hook suffix, or false without access.
	 */
	public function register_menu() {
		$this->hook_suffix = (string) add_submenu_page(
			'woocommerce',
			__( 'Shipping Migrator', 'shipping-migrator-for-woocommerce' ),
			__( 'Shipping Migrator', 'shipping-migrator-for-woocommerce' ),
			'manage_woocommerce',
			SMFW_PAGE_SLUG,
			array( $this, 'render' )
		);

		return '' !== $this->hook_suffix ? $this->hook_suffix : false;
	}

	/**
	 * Enqueue the admin stylesheet, but only on our own screen.
	 *
	 * Loading it globally would push plugin CSS into every admin page, which
	 * is the single most common way plugins break unrelated screens.
	 *
	 * @param string $hook_suffix Current admin page identifier.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		// The suffix WordPress returned, not one built by hand: it depends on
		// the parent menu's title, which a translation can change.
		if ( '' === $this->hook_suffix || $this->hook_suffix !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style(
			'smfw-admin',
			SMFW_PLUGIN_URL . 'assets/css/admin.css',
			array(),
			SMFW_VERSION
		);
	}

	/**
	 * Output the screen.
	 *
	 * @return void
	 */
	public function render() {
		// Defence in depth: the menu already restricts access, but a direct
		// hit on the callback should not bypass the capability check.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'shipping-migrator-for-woocommerce' ) );
		}

		$notice      = SMFW_Notices::pull();
		$zone_count  = SMFW_Exporter::count_zones();
		$class_count = SMFW_Exporter::count_classes();
		?>
		<div class="wrap smfw-wrap">
			<h1><?php esc_html_e( '🚚 Shipping Migrator for WooCommerce', 'shipping-migrator-for-woocommerce' ); ?></h1>

			<?php if ( $notice ) : ?>
				<div class="notice notice-<?php echo esc_attr( $notice['type'] ); ?> is-dismissible smfw-notice-log">
					<?php
					/*
					 * The import log is assembled from translated strings that
					 * were escaped as they were built, plus <br> and <strong>
					 * formatting. wp_kses_post() permits that formatting while
					 * stripping anything unexpected.
					 */
					?>
					<p><?php echo wp_kses_post( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="smfw-card">
				<h2><?php esc_html_e( '📤 Export Shipping Settings', 'shipping-migrator-for-woocommerce' ); ?></h2>
				<p>
					<?php
					esc_html_e(
						'Download a JSON file containing all shipping zones, methods, classes and settings from this site.',
						'shipping-migrator-for-woocommerce'
					);
					?>
				</p>

				<div class="smfw-stats">
					<div class="smfw-stat">
						<span class="num"><?php echo esc_html( (string) $zone_count ); ?></span>
						<span class="label"><?php esc_html_e( 'Shipping Zones', 'shipping-migrator-for-woocommerce' ); ?></span>
					</div>
					<div class="smfw-stat">
						<span class="num"><?php echo esc_html( (string) $class_count ); ?></span>
						<span class="label"><?php esc_html_e( 'Shipping Classes', 'shipping-migrator-for-woocommerce' ); ?></span>
					</div>
				</div>

				<form method="post">
					<?php wp_nonce_field( 'smfw_export', 'smfw_export_nonce' ); ?>
					<?php
					submit_button(
						__( 'Export Shipping Settings', 'shipping-migrator-for-woocommerce' ),
						'primary',
						'smfw_export',
						false
					);
					?>
				</form>
			</div>

			<div class="smfw-card">
				<h2><?php esc_html_e( '📥 Import Shipping Settings', 'shipping-migrator-for-woocommerce' ); ?></h2>
				<p>
					<?php
					esc_html_e(
						'Upload a JSON file previously exported from another site to import its shipping configuration here.',
						'shipping-migrator-for-woocommerce'
					);
					?>
				</p>

				<?php // enctype is required or the browser will not send the file. ?>
				<form method="post" enctype="multipart/form-data">
					<?php wp_nonce_field( 'smfw_import', 'smfw_import_nonce' ); ?>

					<p>
						<label for="smfw_import_file">
							<strong><?php esc_html_e( 'Select export file (.json):', 'shipping-migrator-for-woocommerce' ); ?></strong>
						</label>
						<br>
						<input type="file" name="smfw_import_file" id="smfw_import_file" accept=".json" required>
					</p>

					<div class="smfw-options">
						<label>
							<input type="checkbox" name="smfw_dry_run" value="1" checked>
							<?php echo wp_kses( __( '<strong>Dry run</strong> — preview what will be imported without making changes', 'shipping-migrator-for-woocommerce' ), self::INLINE_HTML ); ?>
						</label>
						<label>
							<input type="checkbox" name="smfw_create_classes" value="1">
							<?php echo wp_kses( __( "<strong>Create missing shipping classes</strong> — create the file's classes that this site lacks (matched by slug); unchecked, their costs are skipped and listed as warnings", 'shipping-migrator-for-woocommerce' ), self::INLINE_HTML ); ?>
						</label>
						<fieldset>
							<legend><strong><?php esc_html_e( 'Zones that already exist here (matched by name):', 'shipping-migrator-for-woocommerce' ); ?></strong></legend>
							<label>
								<input type="radio" name="smfw_existing_zones" value="skip" checked>
								<?php echo wp_kses( __( '<strong>Skip</strong> — leave them as they are', 'shipping-migrator-for-woocommerce' ), self::INLINE_HTML ); ?>
							</label>
							<label>
								<input type="radio" name="smfw_existing_zones" value="update">
								<?php echo wp_kses( __( '<strong>Update</strong> — make their locations, order and methods those of the file: methods are updated in place, added, or removed when the file does not have them (also for the zone "Locations not covered by your other zones")', 'shipping-migrator-for-woocommerce' ), self::INLINE_HTML ); ?>
							</label>
							<label>
								<input type="radio" name="smfw_existing_zones" value="add">
								<?php echo wp_kses( __( '<strong>Add a copy</strong> — create a second zone with the same name', 'shipping-migrator-for-woocommerce' ), self::INLINE_HTML ); ?>
							</label>
						</fieldset>
						<label>
							<input type="checkbox" name="smfw_import_general" value="1">
							<?php
							echo wp_kses(
								__( "<strong>Import general shipping settings</strong> — overwrite this site's selling/shipping country restrictions and other general options (leave unchecked to import only zones, methods and classes)", 'shipping-migrator-for-woocommerce' ),
								self::INLINE_HTML
							);
							?>
						</label>
					</div>

					<?php
					submit_button(
						__( 'Import Shipping Settings', 'shipping-migrator-for-woocommerce' ),
						'primary',
						'smfw_import',
						false
					);
					?>
				</form>
			</div>

			<div class="smfw-card">
				<h2><?php esc_html_e( 'ℹ️ Notes', 'shipping-migrator-for-woocommerce' ); ?></h2>
				<ul class="smfw-notes">
					<li>
						<?php echo wp_kses( __( 'Always run a <strong>dry run</strong> first to preview changes before committing.', 'shipping-migrator-for-woocommerce' ), self::INLINE_HTML ); ?>
					</li>
					<li>
						<?php
						echo wp_kses(
							__( '<strong>Shipping class costs</strong> are automatically remapped between sites using slug matching. The import log shows each cost key that was rewritten. If a class cannot be matched, its cost is skipped and flagged with a warning.', 'shipping-migrator-for-woocommerce' ),
							self::INLINE_HTML
						);
						?>
					</li>
					<li>
						<?php
						echo wp_kses(
							__( '<strong>Costs</strong> are stored as plain numbers, as WooCommerce stores them when you save a shipping method: the source\'s thousand separators are removed and its decimal separator becomes a point. The log marks each value it converted.', 'shipping-migrator-for-woocommerce' ),
							self::INLINE_HTML
						);
						?>
					</li>
					<li>
						<?php
						echo wp_kses(
							__( '<strong>Zone 0</strong> ("Locations not covered by your other zones") always exists — the plugin imports its methods but will not duplicate the zone itself.', 'shipping-migrator-for-woocommerce' ),
							self::INLINE_HTML
						);
						?>
					</li>
					<li><?php esc_html_e( 'WooCommerce shipping transients are cleared automatically after an import.', 'shipping-migrator-for-woocommerce' ); ?></li>
					<li>
						<?php echo wp_kses( __( 'Unless you choose to <strong>update</strong> existing zones, the import only adds to this site\'s shipping configuration. It never deletes a zone or a shipping class.', 'shipping-migrator-for-woocommerce' ), self::INLINE_HTML ); ?>
					</li>
				</ul>
			</div>
		</div>
		<?php
	}
}
