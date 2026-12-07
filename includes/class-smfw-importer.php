<?php
/**
 * Parses an export file and writes the configuration into this site.
 *
 * @package Shipping_Migrator_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SMFW_Importer
 *
 * By default the import only adds: it creates zones, methods and (if asked)
 * shipping classes, and skips a zone whose name already exists. With
 * "Update existing zones" it also brings a zone of the same name in line with
 * the file: its locations and order, and its methods, each updated in place,
 * added or removed. It never deletes a zone or a shipping class.
 *
 * Every method setting is stored as WooCommerce's admin would store it: costs
 * converted from the source's number format, class costs under this site's
 * class IDs, every value through the method's own field validation.
 *
 * Every run builds a human-readable log which is handed to SMFW_Notices and
 * displayed when the request redirects back to the screen. A dry run writes
 * nothing and logs everything a real run would do, down to each value it
 * would store or change.
 */
class SMFW_Importer {

	/**
	 * Indentation of a method's lines in the log.
	 *
	 * Kept out of the translatable strings, which must not start or end with
	 * whitespace; the log keeps it on screen (see assets/css/admin.css).
	 *
	 * @var string
	 */
	const INDENT = '  ';

	/**
	 * What to do with a zone whose name already exists here.
	 *
	 * @var string[]
	 */
	const EXISTING_ZONE_MODES = array( 'skip', 'update', 'add' );

	/**
	 * Accumulated log lines for this run.
	 *
	 * @var string[]
	 */
	private $log = array();

	/**
	 * Whether this run is a preview with no writes.
	 *
	 * @var bool
	 */
	private $dry_run = true;

	/**
	 * What to do with a zone whose name exists: skip, update or add (a copy).
	 *
	 * @var string
	 */
	private $existing_zones = 'skip';

	/**
	 * Whether shipping classes this site lacks are created.
	 *
	 * @var bool
	 */
	private $create_classes = false;

	/**
	 * Whether general shipping options should be overwritten.
	 *
	 * @var bool
	 */
	private $import_general = false;

	/**
	 * The source's number separators, or null when the file does not record them.
	 *
	 * @var array|null
	 */
	private $separators = null;

	/**
	 * The shipping classes listed in the file.
	 *
	 * @var array[]
	 */
	private $source_classes = array();

	/**
	 * Map of shipping class slug to term ID on THIS site.
	 *
	 * Rebuilt after classes are imported, because newly created classes need
	 * to be in the map before method costs are remapped against it.
	 *
	 * @var array<string,int>
	 */
	private $class_slug_to_id = array();

	/**
	 * Classes a dry run would create, each with `name`, `slug` and `description`.
	 *
	 * @var array[]
	 */
	private $planned_classes = array();

	/**
	 * The stand-in IDs a dry run gives the classes it would create: ID => slug.
	 *
	 * @var array<int,string>
	 */
	private $planned_ids = array();

	/**
	 * Handle an import request.
	 *
	 * Same guard pattern as the exporter. The request always ends in a
	 * redirect back to the screen (Post/Redirect/Get), which shows the queued
	 * log: reloading the screen then cannot post the file a second time.
	 *
	 * @return void
	 */
	public function maybe_handle_request() {
		if ( ! isset( $_POST['smfw_import_nonce'] ) ) {
			return;
		}

		check_admin_referer( 'smfw_import', 'smfw_import_nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to import shipping settings.', 'shipping-migrator-for-woocommerce' ), 403 );
		}

		// Checkbox state. Unchecked boxes are absent from $_POST entirely,
		// so presence is the test.
		$this->dry_run        = ! empty( $_POST['smfw_dry_run'] );
		$this->create_classes = ! empty( $_POST['smfw_create_classes'] );
		$this->import_general = ! empty( $_POST['smfw_import_general'] );
		$this->log            = array();

		$mode                 = isset( $_POST['smfw_existing_zones'] ) ? sanitize_key( wp_unslash( $_POST['smfw_existing_zones'] ) ) : '';
		$this->existing_zones = in_array( $mode, self::EXISTING_ZONE_MODES, true ) ? $mode : 'skip';

		// Only the two fields this import uses are read, each as its type.
		$file = null;

		if ( isset( $_FILES['smfw_import_file']['tmp_name'], $_FILES['smfw_import_file']['error'] ) && is_string( $_FILES['smfw_import_file']['tmp_name'] ) ) {
			$file = array(
				// A path PHP chose, checked with is_uploaded_file() before it is
				// read; text sanitising could only alter a valid path.
				'tmp_name' => $_FILES['smfw_import_file']['tmp_name'], // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated by is_uploaded_file() in read_uploaded_file().
				'error'    => absint( $_FILES['smfw_import_file']['error'] ),
			);
		}

		$data = $this->read_uploaded_file( $file );

		// On null, read_uploaded_file() has already queued an explanatory notice.
		if ( null !== $data ) {
			$this->run( $data );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . SMFW_PAGE_SLUG ) );
		exit;
	}

	/**
	 * Validate, decode and sanitise the uploaded JSON file.
	 *
	 * The caller reads $_FILES only after it has verified the nonce and the
	 * capability, and passes the entry in.
	 *
	 * @param array|null $file The upload's `tmp_name` and `error`, or null when there is none.
	 * @return array|null Sanitised payload, or null when the upload is unusable.
	 */
	private function read_uploaded_file( $file ) {
		if ( empty( $file ) || ! isset( $file['tmp_name'] ) || '' === $file['tmp_name'] ) {
			SMFW_Notices::add( __( 'No file uploaded.', 'shipping-migrator-for-woocommerce' ), 'error' );
			return null;
		}

		// PHP reports upload problems (size limits, partial writes, missing
		// temp dir) through this code rather than by omitting the entry.
		if ( isset( $file['error'] ) && UPLOAD_ERR_OK !== (int) $file['error'] ) {
			SMFW_Notices::add(
				sprintf(
					/* translators: %d: PHP upload error code. */
					__( 'File upload failed with error code %d.', 'shipping-migrator-for-woocommerce' ),
					(int) $file['error']
				),
				'error'
			);
			return null;
		}

		$tmp_name = $file['tmp_name'];

		// Confirms the path really is a PHP upload and not an attacker-supplied
		// local path smuggled in to read an arbitrary server file.
		if ( ! is_uploaded_file( $tmp_name ) ) {
			SMFW_Notices::add( __( 'Upload validation failed.', 'shipping-migrator-for-woocommerce' ), 'error' );
			return null;
		}

		// WP_Filesystem would be the purist choice, but this reads a temp file
		// that PHP itself just wrote, where direct access is safe and avoids
		// requesting filesystem credentials mid-request.
		$json = file_get_contents( $tmp_name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $json || '' === $json ) {
			SMFW_Notices::add( __( 'Uploaded file was empty.', 'shipping-migrator-for-woocommerce' ), 'error' );
			return null;
		}

		$data = json_decode( $json, true );

		if ( ! is_array( $data ) || empty( $data['plugin'] ) || SMFW_FORMAT_ID !== $data['plugin'] ) {
			SMFW_Notices::add(
				__( 'Invalid export file. Make sure it was generated by Shipping Migrator for WooCommerce.', 'shipping-migrator-for-woocommerce' ),
				'error'
			);
			return null;
		}

		// Every field is sanitised here, before anything else reads the file.
		return SMFW_Import_Sanitizer::sanitize_payload( $data, $this->log );
	}

	/**
	 * Execute the import in order: classes, then zones, then general settings.
	 *
	 * Order matters. Shipping classes must exist before method settings are
	 * written, because the cost remapping resolves against the classes present
	 * on this site at that moment.
	 *
	 * @param array $data Decoded export payload.
	 * @return void
	 */
	private function run( array $data ) {
		$this->separators      = $data['number_format'];
		$this->source_classes  = $data['shipping_classes'];
		$this->planned_classes = array();

		$this->import_shipping_classes( $data );
		$this->refresh_class_slug_map();
		$this->import_shipping_zones( $data );

		// Drop the dry run's planned classes from WooCommerce's list.
		WC()->shipping()->shipping_classes = array();

		$this->import_general_settings( $data );
		$this->flush_shipping_caches();

		$prefix = $this->dry_run
			? __( '🔍 DRY RUN complete — nothing was changed.', 'shipping-migrator-for-woocommerce' )
			: __( '✅ Import complete!', 'shipping-migrator-for-woocommerce' );

		SMFW_Notices::add(
			$prefix . '<br><br>' . implode( '<br>', $this->log ),
			$this->dry_run ? 'info' : 'success'
		);
	}

	/**
	 * Create the shipping classes this site lacks, if the operator opted in.
	 *
	 * Matching is by slug, not name: names are human-editable and may have
	 * been translated or retyped, whereas slugs are what the rest of the
	 * remapping depends on. A class that is not created gets no costs: they
	 * are skipped and logged with each method.
	 *
	 * @param array $data Decoded export payload.
	 * @return void
	 */
	private function import_shipping_classes( array $data ) {
		$this->log[] = '<strong>' . esc_html__( '— Shipping Classes —', 'shipping-migrator-for-woocommerce' ) . '</strong>';

		if ( empty( $data['shipping_classes'] ) ) {
			$this->log[] = esc_html__( 'No shipping classes in export file.', 'shipping-migrator-for-woocommerce' );
			return;
		}

		foreach ( $data['shipping_classes'] as $class ) {
			$existing = get_term_by( 'slug', $class['slug'], 'product_shipping_class' );

			if ( $existing ) {
				$this->log[] = sprintf(
					/* translators: 1: class name, 2: class slug, 3: term ID. */
					esc_html__( '⏭ Class "%1$s" already exists (slug: %2$s, ID %3$d) — skipped.', 'shipping-migrator-for-woocommerce' ),
					esc_html( $class['name'] ),
					esc_html( $class['slug'] ),
					(int) $existing->term_id
				);
				continue;
			}

			if ( ! $this->create_classes ) {
				$this->log[] = sprintf(
					/* translators: 1: class name, 2: class slug. */
					esc_html__( '⚠ Class "%1$s" (slug: %2$s) does not exist on this site and "Create missing shipping classes" is not checked: not created, and its costs are skipped.', 'shipping-migrator-for-woocommerce' ),
					esc_html( $class['name'] ),
					esc_html( $class['slug'] )
				);
				continue;
			}

			if ( $this->dry_run ) {
				$this->planned_classes[] = $class;

				$this->log[] = sprintf(
					/* translators: 1: class name, 2: class slug. */
					esc_html__( '🔍 Would create class "%1$s" (slug: %2$s)', 'shipping-migrator-for-woocommerce' ),
					esc_html( $class['name'] ),
					esc_html( $class['slug'] )
				);
				continue;
			}

			$result = wp_insert_term(
				$class['name'],
				'product_shipping_class',
				array(
					'slug'        => $class['slug'],
					'description' => $class['description'],
				)
			);

			if ( is_wp_error( $result ) ) {
				$this->log[] = sprintf(
					/* translators: 1: class name, 2: error message. */
					esc_html__( '❌ Failed to create class "%1$s": %2$s', 'shipping-migrator-for-woocommerce' ),
					esc_html( $class['name'] ),
					esc_html( $result->get_error_message() )
				);
			} else {
				$this->log[] = sprintf(
					/* translators: 1: class name, 2: class slug, 3: term ID. */
					esc_html__( '✅ Created class "%1$s" (slug: %2$s, ID %3$d)', 'shipping-migrator-for-woocommerce' ),
					esc_html( $class['name'] ),
					esc_html( $class['slug'] ),
					(int) $result['term_id']
				);
			}
		}
	}

	/**
	 * Rebuild the slug → term ID map from the classes now present on this site.
	 *
	 * Called after class import so freshly created classes are included. A dry
	 * run creates none, so it adds the classes it would create under stand-in
	 * IDs, counting down from PHP_INT_MAX, which no term reaches. Methods then
	 * get the same fields as after a real import (the flat rate's class costs,
	 * "no class" cost and calculation type exist only on a site with classes),
	 * and the preview shows what the import would store.
	 *
	 * @return void
	 */
	private function refresh_class_slug_map() {
		$this->class_slug_to_id = array();
		$this->planned_ids      = array();

		// WooCommerce caches the class list for the request, and the flat rate
		// method builds its class_cost_<id> fields from it. Classes created a
		// moment ago must be in it before methods are validated.
		WC()->shipping()->shipping_classes = array();

		$terms = get_terms(
			array(
				'taxonomy'   => 'product_shipping_class',
				'hide_empty' => false,
			)
		);

		if ( is_wp_error( $terms ) ) {
			return;
		}

		foreach ( $terms as $term ) {
			$this->class_slug_to_id[ $term->slug ] = (int) $term->term_id;
		}

		if ( ! $this->planned_classes ) {
			return;
		}

		foreach ( $this->planned_classes as $i => $class ) {
			$id      = PHP_INT_MAX - $i;
			$terms[] = new WP_Term(
				(object) array(
					'term_id'     => $id,
					'name'        => $class['name'],
					'slug'        => $class['slug'],
					'description' => $class['description'],
					'taxonomy'    => 'product_shipping_class',
				)
			);

			$this->class_slug_to_id[ $class['slug'] ] = $id;
			$this->planned_ids[ $id ]                 = $class['slug'];
		}

		WC()->shipping()->shipping_classes = $terms;
	}

	/**
	 * Create, skip or update each zone, with its methods.
	 *
	 * @param array $data Decoded export payload.
	 * @return void
	 */
	private function import_shipping_zones( array $data ) {
		$this->log[] = '';
		$this->log[] = '<strong>' . esc_html__( '— Shipping Zones —', 'shipping-migrator-for-woocommerce' ) . '</strong>';

		if ( empty( $data['shipping_zones'] ) ) {
			$this->log[] = esc_html__( 'No shipping zones in export file.', 'shipping-migrator-for-woocommerce' );
			return;
		}

		foreach ( $data['shipping_zones'] as $zone_data ) {
			if ( $zone_data['is_zone_zero'] ) {
				// Zone 0 cannot be created or duplicated — it is always there.
				// Only its methods are importable.
				$this->log[] = sprintf(
					/* translators: %s: zone name. */
					esc_html__( 'ℹ Zone 0 ("%s") — default zone, importing methods only.', 'shipping-migrator-for-woocommerce' ),
					esc_html( $zone_data['name'] )
				);

				if ( 'update' === $this->existing_zones ) {
					$this->update_zone_methods( new WC_Shipping_Zone( 0 ), $zone_data['methods'] );
				} else {
					$this->import_zone_methods( new WC_Shipping_Zone( 0 ), $zone_data['methods'], true );
				}
				continue;
			}

			$existing_zone = 'add' === $this->existing_zones ? null : $this->find_zone_by_name( $zone_data['name'] );

			if ( $existing_zone && 'update' === $this->existing_zones ) {
				$this->update_zone( $existing_zone, $zone_data );
				continue;
			}

			if ( $existing_zone ) {
				$this->log[] = sprintf(
					/* translators: 1: zone name, 2: zone ID. */
					esc_html__( '⏭ Zone "%1$s" already exists (ID %2$d) — skipped.', 'shipping-migrator-for-woocommerce' ),
					esc_html( $zone_data['name'] ),
					(int) $existing_zone->get_id()
				);
				continue;
			}

			$this->create_zone( $zone_data );
		}
	}

	/**
	 * Create a zone with its locations and methods.
	 *
	 * @param array $zone_data Sanitised zone from the file.
	 * @return void
	 */
	private function create_zone( array $zone_data ) {
		$locations = $this->filter_locations( $zone_data['name'], $zone_data['locations'] );

		if ( $this->dry_run ) {
			$this->log[] = sprintf(
				/* translators: 1: zone name, 2: location count, 3: method count. */
				esc_html__( '🔍 Would create zone "%1$s" with %2$d location(s), %3$d method(s)', 'shipping-migrator-for-woocommerce' ),
				esc_html( $zone_data['name'] ),
				count( $locations ),
				count( $zone_data['methods'] )
			);

			$this->import_zone_methods( null, $zone_data['methods'] );
			return;
		}

		$zone = new WC_Shipping_Zone();
		$zone->set_zone_name( $zone_data['name'] );
		$zone->set_zone_order( $zone_data['order'] );
		$zone->set_locations( $locations );
		$zone->save();

		$this->log[] = sprintf(
			/* translators: 1: zone name, 2: zone ID, 3: location count. */
			esc_html__( '✅ Created zone "%1$s" (ID %2$d) with %3$d location(s)', 'shipping-migrator-for-woocommerce' ),
			esc_html( $zone_data['name'] ),
			(int) $zone->get_id(),
			count( $locations )
		);

		$this->import_zone_methods( $zone, $zone_data['methods'] );
	}

	/**
	 * Bring an existing zone in line with the file: order, locations, methods.
	 *
	 * @param WC_Shipping_Zone $zone      The zone on this site with the file zone's name.
	 * @param array            $zone_data Sanitised zone from the file.
	 * @return void
	 */
	private function update_zone( WC_Shipping_Zone $zone, array $zone_data ) {
		$locations = $this->filter_locations( $zone_data['name'], $zone_data['locations'] );
		$current   = array();
		$wanted    = array();

		foreach ( $zone->get_zone_locations( 'edit' ) as $location ) {
			$current[] = $location->type . ':' . $location->code;
		}

		foreach ( $locations as $location ) {
			$wanted[] = $location['type'] . ':' . $location['code'];
		}

		$added   = array_diff( $wanted, $current );
		$removed = array_diff( $current, $wanted );
		$changes = array();

		if ( (int) $zone->get_zone_order( 'edit' ) !== (int) $zone_data['order'] ) {
			$changes[] = sprintf(
				/* translators: 1: current order, 2: new order. */
				esc_html__( 'Order: %1$d → %2$d', 'shipping-migrator-for-woocommerce' ),
				(int) $zone->get_zone_order( 'edit' ),
				(int) $zone_data['order']
			);
		}

		if ( $added ) {
			$changes[] = sprintf(
				/* translators: %s: list of locations, such as "country:DE, state:US:CA". */
				esc_html__( 'Locations added: %s', 'shipping-migrator-for-woocommerce' ),
				esc_html( implode( ', ', $added ) )
			);
		}

		if ( $removed ) {
			$changes[] = sprintf(
				/* translators: %s: list of locations, such as "country:DE, state:US:CA". */
				esc_html__( 'Locations removed: %s', 'shipping-migrator-for-woocommerce' ),
				esc_html( implode( ', ', $removed ) )
			);
		}

		if ( ! $changes ) {
			/* translators: 1: zone name, 2: zone ID. */
			$message = esc_html__( '✔ Zone "%1$s" (ID %2$d) — locations and order unchanged', 'shipping-migrator-for-woocommerce' );
		} elseif ( $this->dry_run ) {
			/* translators: 1: zone name, 2: zone ID. */
			$message = esc_html__( '🔍 Would update zone "%1$s" (ID %2$d)', 'shipping-migrator-for-woocommerce' );
		} else {
			/* translators: 1: zone name, 2: zone ID. */
			$message = esc_html__( '✏ Updated zone "%1$s" (ID %2$d)', 'shipping-migrator-for-woocommerce' );

			$zone->set_zone_order( $zone_data['order'] );
			$zone->set_locations( $locations );
			$zone->save();
		}

		$this->log[] = sprintf( $message, esc_html( $zone_data['name'] ), (int) $zone->get_id() );

		foreach ( $changes as $change ) {
			$this->log[] = self::INDENT . $change;
		}

		$this->update_zone_methods( $zone, $zone_data['methods'] );
	}

	/**
	 * Add the file's methods to a zone.
	 *
	 * @param WC_Shipping_Zone|null $zone             Target zone; null in a dry run for a zone not yet created.
	 * @param array                 $methods          Sanitised methods from the file.
	 * @param bool                  $guard_duplicates Skip methods whose type is already
	 *                                                present in the zone. Used for zone 0.
	 * @return void
	 */
	private function import_zone_methods( $zone, array $methods, $guard_duplicates = false ) {
		/*
		 * Zone 0 needs a duplicate guard that the other zones do not.
		 *
		 * Named zones are protected by the "Skip" choice for existing zones: if
		 * the zone already exists, the whole iteration is skipped before we get
		 * here. Zone 0 cannot work that way — it always exists, so without a
		 * guard every re-import would append another copy of its methods.
		 *
		 * The snapshot is taken once, BEFORE the loop, so that methods added
		 * during this run do not cause later methods from the same file to be
		 * skipped. Without that, a file legitimately containing two flat rates
		 * would only ever import the first.
		 *
		 * Known trade-off: matching is by method type, not by instance. If the
		 * zone already has a flat rate and the file brings two, neither is
		 * added. "Update existing zones" pairs them up instead.
		 */
		$existing_method_ids = array();

		if ( $guard_duplicates && $zone ) {
			// No arguments: returns disabled methods too, so a disabled
			// instance still counts as present and is not duplicated.
			foreach ( $zone->get_shipping_methods() as $existing_method ) {
				$existing_method_ids[] = $existing_method->id;
			}
		}

		foreach ( $methods as $method_data ) {
			if ( ! $this->check_method_type( $method_data ) ) {
				continue;
			}

			if ( in_array( $method_data['method_id'], $existing_method_ids, true ) ) {
				$this->log[] = self::INDENT . sprintf(
					/* translators: 1: method title, 2: method ID. */
					esc_html__( '⏭ Method "%1$s" (%2$s) already present in this zone — skipped to avoid a duplicate.', 'shipping-migrator-for-woocommerce' ),
					esc_html( $method_data['title'] ),
					esc_html( $method_data['method_id'] )
				);
				continue;
			}

			$this->add_method( $zone, $method_data );
		}
	}

	/**
	 * Make a zone's methods those of the file.
	 *
	 * The file's methods (in the source's order, as exported) and the zone's
	 * are paired by type, in their order: the
	 * first flat rate in the file updates the zone's first flat rate, and so
	 * on. A file method without a partner is added; a zone method without one
	 * is removed. Instance IDs of updated methods stay the same.
	 *
	 * @param WC_Shipping_Zone $zone    Existing zone (zone 0 included).
	 * @param array            $methods Sanitised methods from the file.
	 * @return void
	 */
	private function update_zone_methods( WC_Shipping_Zone $zone, array $methods ) {
		$current = array();

		foreach ( $zone->get_shipping_methods() as $instance ) {
			$current[ $instance->id ][] = $instance;
		}

		foreach ( $methods as $method_data ) {
			if ( ! $this->check_method_type( $method_data ) ) {
				continue;
			}

			if ( ! empty( $current[ $method_data['method_id'] ] ) ) {
				$this->update_method( array_shift( $current[ $method_data['method_id'] ] ), $method_data );
			} else {
				$this->add_method( $zone, $method_data );
			}
		}

		foreach ( $current as $instances ) {
			foreach ( $instances as $instance ) {
				$this->remove_method( $zone, $instance );
			}
		}
	}

	/**
	 * Whether a method type from the file is registered on this site; logs it if not.
	 *
	 * @param array $method_data Sanitised method from the file.
	 * @return bool
	 */
	private function check_method_type( array $method_data ) {
		if ( SMFW_Import_Sanitizer::is_known_method( $method_data['method_id'] ) ) {
			return true;
		}

		$this->log[] = self::INDENT . sprintf(
			/* translators: 1: method title, 2: method ID. */
			esc_html__( '⏭ Method "%1$s" (%2$s) is not available on this site — skipped.', 'shipping-migrator-for-woocommerce' ),
			esc_html( $method_data['title'] ),
			esc_html( $method_data['method_id'] )
		);

		return false;
	}

	/**
	 * Add one method to a zone, with its settings, state and order.
	 *
	 * @param WC_Shipping_Zone|null $zone        Target zone; null in a dry run for a zone not yet created.
	 * @param array                 $method_data Sanitised method from the file.
	 * @return void
	 */
	private function add_method( $zone, array $method_data ) {
		if ( $this->dry_run ) {
			$this->log[] = self::INDENT . sprintf(
				/* translators: 1: method ID, 2: method title. */
				esc_html__( '🔍 Would add method "%1$s" — %2$s', 'shipping-migrator-for-woocommerce' ),
				esc_html( $method_data['method_id'] ),
				esc_html( $method_data['title'] )
			);

			$method = $this->make_method( $method_data['method_id'] );

			if ( $method ) {
				$prepared = $this->prepare_settings( $method, $method_data );
				$this->log_details( $prepared['lines'] );
				$this->log_details( $this->describe_values( $prepared, array() ) );
			}
			return;
		}

		// Creates the row and returns the new instance ID, which is what
		// every subsequent write is keyed on.
		$instance_id = $zone->add_shipping_method( $method_data['method_id'] );
		$method      = $instance_id ? WC_Shipping_Zones::get_shipping_method( $instance_id ) : false;

		if ( ! $method instanceof WC_Shipping_Method ) {
			$this->log[] = self::INDENT . sprintf(
				/* translators: %s: method ID. */
				esc_html__( '❌ Failed to add method "%s"', 'shipping-migrator-for-woocommerce' ),
				esc_html( $method_data['method_id'] )
			);
			return;
		}

		$prepared = $this->prepare_settings( $method, $method_data );

		update_option( $method->get_instance_option_key(), $prepared['settings'], 'yes' );
		$this->set_method_state( $instance_id, $method_data );

		$this->log[] = self::INDENT . sprintf(
			/* translators: 1: method title, 2: method ID, 3: enabled or disabled, 4: instance ID. */
			esc_html__( '✅ Added method "%1$s" (%2$s, instance %4$d) — %3$s', 'shipping-migrator-for-woocommerce' ),
			esc_html( $method_data['title'] ),
			esc_html( $method_data['method_id'] ),
			$this->is_method_enabled( $method_data )
				? esc_html__( 'enabled', 'shipping-migrator-for-woocommerce' )
				: esc_html__( 'disabled', 'shipping-migrator-for-woocommerce' ),
			(int) $instance_id
		);
		$this->log_details( $prepared['lines'] );
		$this->log_details( $this->describe_values( $prepared, array() ) );
	}

	/**
	 * Replace an existing method's settings, state and order with the file's.
	 *
	 * @param WC_Shipping_Method $method      The method on this site.
	 * @param array              $method_data Its partner in the file.
	 * @return void
	 */
	private function update_method( WC_Shipping_Method $method, array $method_data ) {
		$prepared = $this->prepare_settings( $method, $method_data );
		$stored   = get_option( $method->get_instance_option_key(), array() );
		$changes  = $this->describe_values( $prepared, is_array( $stored ) ? $stored : array() );

		$enabled = $this->is_method_enabled( $method_data );

		if ( ( 'yes' === $method->enabled ) !== $enabled ) {
			$changes[] = $enabled
				? esc_html__( 'Enabled: no → yes', 'shipping-migrator-for-woocommerce' )
				: esc_html__( 'Enabled: yes → no', 'shipping-migrator-for-woocommerce' );
		}

		if ( (int) $method->method_order !== (int) $method_data['order'] ) {
			$changes[] = sprintf(
				/* translators: 1: current order, 2: new order. */
				esc_html__( 'Order: %1$d → %2$d', 'shipping-migrator-for-woocommerce' ),
				(int) $method->method_order,
				(int) $method_data['order']
			);
		}

		if ( ! $changes ) {
			/* translators: 1: method title, 2: method ID, 3: instance ID. */
			$message = esc_html__( '✔ Method "%1$s" (%2$s, instance %3$d) — unchanged', 'shipping-migrator-for-woocommerce' );
		} elseif ( $this->dry_run ) {
			/* translators: 1: method title, 2: method ID, 3: instance ID. */
			$message = esc_html__( '🔍 Would update method "%1$s" (%2$s, instance %3$d)', 'shipping-migrator-for-woocommerce' );
		} else {
			/* translators: 1: method title, 2: method ID, 3: instance ID. */
			$message = esc_html__( '✏ Updated method "%1$s" (%2$s, instance %3$d)', 'shipping-migrator-for-woocommerce' );

			update_option( $method->get_instance_option_key(), $prepared['settings'], 'yes' );
			$this->set_method_state( $method->get_instance_id(), $method_data );
		}

		$this->log[] = self::INDENT . sprintf(
			$message,
			esc_html( $method_data['title'] ),
			esc_html( $method_data['method_id'] ),
			(int) $method->get_instance_id()
		);
		$this->log_details( $prepared['lines'] );
		$this->log_details( $changes );
	}

	/**
	 * Remove a method that the zone has and the file does not.
	 *
	 * WC_Shipping_Zone::delete_shipping_method() removes the method's row;
	 * its settings option is removed here, as WooCommerce's admin does when a
	 * method is deleted.
	 *
	 * @param WC_Shipping_Zone   $zone   The zone.
	 * @param WC_Shipping_Method $method The method to remove.
	 * @return void
	 */
	private function remove_method( WC_Shipping_Zone $zone, WC_Shipping_Method $method ) {
		if ( $this->dry_run ) {
			/* translators: 1: method title, 2: method ID, 3: instance ID. */
			$message = esc_html__( '🔍 Would remove method "%1$s" (%2$s, instance %3$d) — not in the file', 'shipping-migrator-for-woocommerce' );
		} else {
			/* translators: 1: method title, 2: method ID, 3: instance ID. */
			$message    = esc_html__( '🗑 Removed method "%1$s" (%2$s, instance %3$d) — not in the file', 'shipping-migrator-for-woocommerce' );
			$option_key = $method->get_instance_option_key();

			if ( $zone->delete_shipping_method( $method->get_instance_id() ) && '' !== $option_key ) {
				delete_option( $option_key );
			}
		}

		$this->log[] = self::INDENT . sprintf(
			$message,
			esc_html( $method->get_title() ),
			esc_html( $method->id ),
			(int) $method->get_instance_id()
		);
	}

	/**
	 * A method object without an instance, to check settings in a dry run.
	 *
	 * WooCommerce builds the same kind of object itself when it loads its
	 * shipping methods: instance 0 reads no instance settings and writes none.
	 *
	 * @param string $method_id Registered method type.
	 * @return WC_Shipping_Method|null
	 */
	private function make_method( $method_id ) {
		$class_names = WC()->shipping()->get_shipping_method_class_names();
		$class_name  = isset( $class_names[ $method_id ] ) ? $class_names[ $method_id ] : '';

		if ( is_object( $class_name ) ) {
			$class_name = get_class( $class_name );
		}

		if ( ! is_string( $class_name ) || ! class_exists( $class_name ) ) {
			return null;
		}

		$method = new $class_name( 0 );

		return $method instanceof WC_Shipping_Method ? $method : null;
	}

	/**
	 * Work out the settings to store for a method, as its admin would store them.
	 *
	 * Class costs are moved to this site's class IDs, then every value goes
	 * through SMFW_Import_Sanitizer::validate_method_settings(): costs are
	 * converted from the source's number format and checked by the method's
	 * own field validation.
	 *
	 * @param WC_Shipping_Method $method      The method to check against.
	 * @param array              $method_data Sanitised method from the file.
	 * @return array {
	 *     @type array    $settings  Complete settings to store.
	 *     @type string[] $file_keys The keys the file sets, as stored here.
	 *     @type array    $converted Values the number conversion changed: key => `from`, `status`.
	 *     @type string[] $lines     Log lines: class cost mapping and warnings.
	 * }
	 */
	private function prepare_settings( WC_Shipping_Method $method, array $method_data ) {
		$mapped    = SMFW_Class_Cost_Mapper::map( $method_data['settings'], $this->source_classes, $this->class_slug_to_id );
		$lines     = array();
		$converted = array();

		foreach ( $mapped['events'] as $event ) {
			$lines[] = $this->describe_class_cost( $event );
		}

		$settings = SMFW_Import_Sanitizer::validate_method_settings( $method, $mapped['settings'], $this->separators, $lines, $converted );

		// Warnings name keys; a dry run's stand-in class IDs mean nothing.
		$labels = array();
		foreach ( $this->planned_ids as $id => $slug ) {
			$labels[ 'class_cost_' . $id ] = esc_html( $this->key_label( 'class_cost_' . $id ) );
		}
		foreach ( $lines as $i => $line ) {
			$lines[ $i ] = strtr( $line, $labels );
		}

		// Headings are stored empty, as WooCommerce stores them, but are no
		// setting to report.
		$headings = array();
		foreach ( $method->get_instance_form_fields() as $key => $field ) {
			if ( 'title' === $method->get_field_type( $field ) ) {
				$headings[] = $key;
			}
		}

		return array(
			'settings'  => $settings,
			'file_keys' => array_diff( array_keys( array_intersect_key( $settings, $mapped['settings'] ) ), $headings ),
			'headings'  => $headings,
			'converted' => $converted,
			'lines'     => $lines,
		);
	}

	/**
	 * One log line for a class cost's mapping.
	 *
	 * @param array $event An event from SMFW_Class_Cost_Mapper::map().
	 * @return string
	 */
	private function describe_class_cost( array $event ) {
		switch ( $event['status'] ) {
			case SMFW_Class_Cost_Mapper::MAPPED:
				if ( $this->planned_slug( $event['new_key'] ) ) {
					return sprintf(
						/* translators: 1: original key, 2: class slug. */
						esc_html__( '↔ %1$s → the class "%2$s" this import creates', 'shipping-migrator-for-woocommerce' ),
						esc_html( $event['key'] ),
						esc_html( $event['slug'] )
					);
				}

				return sprintf(
					/* translators: 1: original key, 2: new key, 3: class slug. */
					esc_html__( '↔ %1$s → %2$s (class "%3$s")', 'shipping-migrator-for-woocommerce' ),
					esc_html( $event['key'] ),
					esc_html( $event['new_key'] ),
					esc_html( $event['slug'] )
				);

			case SMFW_Class_Cost_Mapper::MISSING:
				return sprintf(
					/* translators: 1: settings key, 2: class slug. */
					esc_html__( '⚠ %1$s (class "%2$s") — no matching class on this site, skipped', 'shipping-migrator-for-woocommerce' ),
					esc_html( $event['key'] ),
					esc_html( $event['slug'] )
				);
		}

		return sprintf(
			/* translators: %s: settings key. */
			esc_html__( '⚠ %s — its class no longer exists on the source site, skipped', 'shipping-migrator-for-woocommerce' ),
			esc_html( $event['key'] )
		);
	}

	/**
	 * Log lines for a method's values.
	 *
	 * Without stored settings (a new method), one line per value the file
	 * sets. With them (an updated method), one line per value that changes,
	 * including the ones that are removed.
	 *
	 * @param array $prepared From prepare_settings().
	 * @param array $stored   The method's current settings, or none.
	 * @return string[]
	 */
	private function describe_values( array $prepared, array $stored ) {
		$lines    = array();
		$settings = $prepared['settings'];

		if ( ! $stored ) {
			foreach ( $prepared['file_keys'] as $key ) {
				$lines[] = sprintf(
					/* translators: 1: settings key, 2: value. */
					esc_html__( '%1$s: %2$s', 'shipping-migrator-for-woocommerce' ),
					esc_html( $this->key_label( $key ) ),
					esc_html( $this->format_value( $settings[ $key ] ) )
				) . $this->describe_conversion( $prepared['converted'], $key );
			}

			return $lines;
		}

		foreach ( array_diff_key( $settings, array_flip( $prepared['headings'] ) ) as $key => $value ) {
			if ( array_key_exists( $key, $stored ) && $this->format_value( $stored[ $key ] ) === $this->format_value( $value ) ) {
				continue;
			}

			$lines[] = sprintf(
				/* translators: 1: settings key, 2: current value, 3: new value. */
				esc_html__( '%1$s: %2$s → %3$s', 'shipping-migrator-for-woocommerce' ),
				esc_html( $this->key_label( $key ) ),
				array_key_exists( $key, $stored ) ? esc_html( $this->format_value( $stored[ $key ] ) ) : esc_html__( '(not set)', 'shipping-migrator-for-woocommerce' ),
				esc_html( $this->format_value( $value ) )
			) . $this->describe_conversion( $prepared['converted'], $key );
		}

		foreach ( array_diff_key( $stored, $settings ) as $key => $value ) {
			$lines[] = sprintf(
				/* translators: 1: settings key, 2: current value. */
				esc_html__( '%1$s: %2$s → removed', 'shipping-migrator-for-woocommerce' ),
				esc_html( $key ),
				esc_html( $this->format_value( $value ) )
			);
		}

		return $lines;
	}

	/**
	 * The slug of the class a dry run would create, for a class cost key under
	 * its stand-in ID.
	 *
	 * @param string $key Settings key.
	 * @return string The slug, or '' when the key is not such a class cost.
	 */
	private function planned_slug( $key ) {
		if ( 1 !== preg_match( '/^class_cost_(\d+)$/', (string) $key, $matches ) ) {
			return '';
		}

		$id = (int) $matches[1];

		return isset( $this->planned_ids[ $id ] ) ? $this->planned_ids[ $id ] : '';
	}

	/**
	 * A settings key as the log shows it: the cost of a class a dry run would
	 * create is named by its slug, as its stand-in ID means nothing.
	 *
	 * @param string $key Settings key.
	 * @return string
	 */
	private function key_label( $key ) {
		$slug = $this->planned_slug( $key );

		if ( '' === $slug ) {
			return (string) $key;
		}

		return sprintf(
			/* translators: %s: class slug. */
			__( 'cost of the new class "%s"', 'shipping-migrator-for-woocommerce' ),
			$slug
		);
	}

	/**
	 * A note on how the number conversion changed a value, or ''.
	 *
	 * @param array  $converted Conversions: key => `from`, `status`.
	 * @param string $key       Settings key.
	 * @return string
	 */
	private function describe_conversion( array $converted, $key ) {
		if ( ! isset( $converted[ $key ] ) ) {
			return '';
		}

		$from = esc_html( $this->format_value( $converted[ $key ]['from'] ) );

		if ( SMFW_Number_Format::GUESSED === $converted[ $key ]['status'] ) {
			/* translators: %s: value in the file. */
			return ' ' . sprintf( esc_html__( '(file: %s; the comma was read as a thousand separator)', 'shipping-migrator-for-woocommerce' ), $from );
		}

		/* translators: %s: value in the file. */
		return ' ' . sprintf( esc_html__( '(file: %s, in the source\'s number format)', 'shipping-migrator-for-woocommerce' ), $from );
	}

	/**
	 * A settings value as text for the log, quoted so that "" and " " show.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	private function format_value( $value ) {
		if ( is_array( $value ) ) {
			$value = implode( ', ', array_map( 'strval', $value ) );
		} elseif ( is_bool( $value ) ) {
			$value = $value ? 'yes' : 'no';
		}

		return '"' . (string) $value . '"';
	}

	/**
	 * Add detail lines under a method in the log.
	 *
	 * @param string[] $lines Escaped lines.
	 * @return void
	 */
	private function log_details( array $lines ) {
		foreach ( $lines as $line ) {
			$this->log[] = self::INDENT . self::INDENT . $line;
		}
	}


	/**
	 * Write a method instance's enabled flag and sort order.
	 *
	 * WooCommerce exposes no public API for setting these on an existing
	 * instance — add_shipping_method() always creates the row enabled and at
	 * the end of the order. A direct table write is the available option; the
	 * table name is prefixed properly and every value is format-bound, so this
	 * is safe despite bypassing the CRUD layer.
	 *
	 * @param int   $instance_id Method instance ID.
	 * @param array $method_data Exported method definition.
	 * @return void
	 */
	private function set_method_state( $instance_id, array $method_data ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No WooCommerce API exists for this; see docblock.
		$wpdb->update(
			$wpdb->prefix . 'woocommerce_shipping_zone_methods',
			array(
				'is_enabled'   => $this->is_method_enabled( $method_data ) ? 1 : 0,
				'method_order' => isset( $method_data['order'] ) ? (int) $method_data['order'] : 0,
			),
			array( 'instance_id' => (int) $instance_id ),
			array( '%d', '%d' ),
			array( '%d' )
		);
	}

	/**
	 * Whether the exported method was enabled.
	 *
	 * The file may hold 'yes' or a boolean; SMFW_Import_Sanitizer has already
	 * turned either into a boolean.
	 *
	 * @param array $method_data Sanitised method definition.
	 * @return bool
	 */
	private function is_method_enabled( array $method_data ) {
		return true === $method_data['enabled'];
	}

	/**
	 * Overwrite the general shipping options, if the operator opted in.
	 *
	 * Opt-in rather than default because these options govern which countries
	 * the store will ship to. Silently importing them could stop a live store
	 * selling to its own market.
	 *
	 * @param array $data Decoded export payload.
	 * @return void
	 */
	private function import_general_settings( array $data ) {
		$this->log[] = '';
		$this->log[] = '<strong>' . esc_html__( '— General Shipping Settings —', 'shipping-migrator-for-woocommerce' ) . '</strong>';

		if ( ! $this->import_general ) {
			$this->log[] = esc_html__( '⏭ Skipped — "Import general shipping settings" was not checked.', 'shipping-migrator-for-woocommerce' );
			return;
		}

		if ( empty( $data['shipping_settings'] ) ) {
			$this->log[] = esc_html__( 'No general shipping settings in export file.', 'shipping-migrator-for-woocommerce' );
			return;
		}

		foreach ( $data['shipping_settings'] as $key => $value ) {
			// Only options from the exporter's allowlist are accepted, so a
			// hand-edited file cannot use this path to write arbitrary options.
			if ( ! in_array( $key, SMFW_Exporter::GENERAL_SETTING_KEYS, true ) ) {
				$this->log[] = sprintf(
					/* translators: %s: option name. */
					esc_html__( '⚠ %s — not a recognised shipping option, skipped.', 'shipping-migrator-for-woocommerce' ),
					esc_html( $key )
				);
				continue;
			}

			$value = SMFW_Import_Sanitizer::sanitize_general_setting( $key, $value );

			if ( null === $value ) {
				$this->log[] = sprintf(
					/* translators: %s: option name. */
					esc_html__( '⚠ %s — not a valid value for this option on this site, skipped.', 'shipping-migrator-for-woocommerce' ),
					esc_html( $key )
				);
				continue;
			}

			if ( $this->dry_run ) {
				$this->log[] = sprintf(
					/* translators: %s: option name. */
					esc_html__( '🔍 Would set %s', 'shipping-migrator-for-woocommerce' ),
					esc_html( $key )
				);
				continue;
			}

			update_option( $key, $value );

			$this->log[] = sprintf(
				/* translators: %s: option name. */
				esc_html__( '✅ Updated %s', 'shipping-migrator-for-woocommerce' ),
				esc_html( $key )
			);
		}
	}

	/**
	 * Invalidate WooCommerce's cached shipping data.
	 *
	 * WooCommerce caches available rates keyed by a "transient version"
	 * string. Without bumping it, a shopper's cached rates would keep being
	 * served from before the import and the new zones would appear to have
	 * done nothing.
	 *
	 * @return void
	 */
	private function flush_shipping_caches() {
		if ( $this->dry_run ) {
			return;
		}

		WC_Cache_Helper::get_transient_version( 'shipping', true );
		delete_transient( 'wc_shipping_method_count' );

		$this->log[] = '';
		$this->log[] = esc_html__( '🧹 WooCommerce shipping transients cleared.', 'shipping-migrator-for-woocommerce' );
	}

	/**
	 * Keep the zone locations that exist on this site, logging the others.
	 *
	 * @param string $zone_name Zone name, for the log.
	 * @param array  $locations Sanitised locations from the file.
	 * @return array Valid locations.
	 */
	private function filter_locations( $zone_name, array $locations ) {
		$valid = array();

		foreach ( $locations as $location ) {
			if ( SMFW_Import_Sanitizer::is_valid_location( $location ) ) {
				$valid[] = $location;
				continue;
			}

			$this->log[] = sprintf(
				/* translators: 1: location type, 2: location code, 3: zone name. */
				esc_html__( '⚠ Location %1$s "%2$s" of zone "%3$s" does not exist on this site — skipped.', 'shipping-migrator-for-woocommerce' ),
				esc_html( $location['type'] ),
				esc_html( $location['code'] ),
				esc_html( $zone_name )
			);
		}

		return $valid;
	}

	/**
	 * Find an existing zone by name, case-insensitively.
	 *
	 * Name is the only practical handle: zone IDs differ between sites and
	 * WooCommerce stores no stable identifier of its own.
	 *
	 * @param string $name Zone name to look for.
	 * @return WC_Shipping_Zone|null
	 */
	private function find_zone_by_name( $name ) {
		foreach ( WC_Shipping_Zones::get_zones() as $zone ) {
			if ( strtolower( $zone['zone_name'] ) === strtolower( $name ) ) {
				return new WC_Shipping_Zone( $zone['id'] );
			}
		}

		return null;
	}
}
