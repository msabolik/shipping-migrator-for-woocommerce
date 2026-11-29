<?php
/**
 * Plugin orchestrator: owns the collaborators and wires the hooks.
 *
 * @package Shipping_Migrator_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SMFW_Plugin
 *
 * Deliberately thin. It creates the three collaborators and connects them to
 * WordPress; all behaviour lives in those classes. Keeping the wiring in one
 * small file means you can see the plugin's entire surface area — every hook
 * it registers — at a glance.
 */
class SMFW_Plugin {

	/**
	 * Singleton instance.
	 *
	 * A singleton rather than a global because the hooks below must be
	 * registered exactly once; registering them twice would run an import
	 * twice against the same POST.
	 *
	 * @var SMFW_Plugin|null
	 */
	private static $instance = null;

	/**
	 * Export handler.
	 *
	 * @var SMFW_Exporter
	 */
	private $exporter;

	/**
	 * Import handler.
	 *
	 * @var SMFW_Importer
	 */
	private $importer;

	/**
	 * Admin screen renderer.
	 *
	 * @var SMFW_Admin_Page
	 */
	private $admin_page;

	/**
	 * Get (and lazily create) the singleton.
	 *
	 * @return SMFW_Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor: build collaborators and register hooks.
	 */
	private function __construct() {
		$this->exporter   = new SMFW_Exporter();
		$this->importer   = new SMFW_Importer();
		$this->admin_page = new SMFW_Admin_Page();

		$this->register_hooks();
	}

	/**
	 * Register every hook the plugin uses.
	 *
	 * @return void
	 */
	private function register_hooks() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this->admin_page, 'enqueue_assets' ) );

		// "Settings" shortcut on the Plugins screen.
		add_filter(
			'plugin_action_links_' . plugin_basename( SMFW_PLUGIN_FILE ),
			array( $this, 'add_action_links' )
		);
	}

	/**
	 * Add the admin screen and attach the form handlers to it.
	 *
	 * The handlers run on the screen's `load-{$hook_suffix}` action, as the
	 * Plugin Handbook recommends for forms on a custom admin page: it fires
	 * only for this screen, after WordPress has checked the menu capability
	 * and before any output, so the export can send download headers and the
	 * import can redirect. Each handler returns at once when the request is
	 * not its form.
	 *
	 * @return void
	 */
	public function register_menu() {
		$hook_suffix = $this->admin_page->register_menu();

		if ( ! $hook_suffix ) {
			return;
		}

		add_action( 'load-' . $hook_suffix, array( $this->exporter, 'maybe_handle_request' ) );
		add_action( 'load-' . $hook_suffix, array( $this->importer, 'maybe_handle_request' ) );
	}

	/**
	 * Add a direct link to the tool from the Plugins list.
	 *
	 * @param string[] $links Existing action links.
	 * @return string[] Modified links.
	 */
	public function add_action_links( $links ) {
		$settings_link = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'admin.php?page=' . SMFW_PAGE_SLUG ) ),
			esc_html__( 'Open Migrator', 'shipping-migrator-for-woocommerce' )
		);

		array_unshift( $links, $settings_link );

		return $links;
	}

	/**
	 * Prevent cloning of the singleton.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Prevent unserialising of the singleton.
	 *
	 * @throws Exception Always.
	 * @return void
	 */
	public function __wakeup() {
		throw new Exception( 'SMFW_Plugin cannot be unserialized.' );
	}
}
