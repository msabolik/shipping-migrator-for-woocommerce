<?php
/**
 * Maps per-class costs from the source's class IDs to this site's.
 *
 * @package Shipping_Migrator_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SMFW_Class_Cost_Mapper
 *
 * A flat rate method stores its per-class costs under keys shaped like
 *
 *     class_cost_42 => "5.00"
 *
 * where 42 is the term ID of a shipping class ON THE SOURCE SITE. Term IDs
 * come from an auto-increment column, so on this site 42 is another class or
 * none, and WooCommerce only applies a cost whose key holds this site's ID of
 * the class. Slugs are the same on both sites, so each key goes through two
 * lookups:
 *
 *     source term ID → slug         (the classes listed in the export file)
 *     slug           → term ID here (this site's classes)
 *
 * A key is never kept under its old ID: on this site it would point at
 * another class or at none. Uses no WordPress function, so it can be tested
 * on its own (see tests/).
 */
class SMFW_Class_Cost_Mapper {

	/**
	 * The cost was moved to this site's ID of the class.
	 *
	 * @var string
	 */
	const MAPPED = 'mapped';

	/**
	 * The class does not exist here yet; the import creates it (dry run).
	 *
	 * @var string
	 */
	const PENDING = 'pending';

	/**
	 * The class does not exist on this site; the cost is left out.
	 *
	 * @var string
	 */
	const MISSING = 'missing';

	/**
	 * The file lists no class with this ID: the class was deleted on the
	 * source, so WooCommerce no longer uses the cost there either. Left out.
	 *
	 * @var string
	 */
	const GONE = 'gone';

	/**
	 * Map every `class_cost_<id>` key of a method's settings.
	 *
	 * @param array    $settings       Method settings from the file.
	 * @param array    $source_classes The file's classes, each with `term_id` and `slug`.
	 * @param array    $slug_to_id     This site's classes: slug => term ID.
	 * @param string[] $pending_slugs  Slugs of classes the import would create (dry run).
	 * @return array {
	 *     @type array $settings The settings, with class costs under this site's IDs.
	 *     @type array $pending  Costs of classes still to be created: slug => value.
	 *     @type array $events   One per class cost: `status` (a class constant),
	 *                           `key`, `new_key`, `slug` and `value`.
	 * }
	 */
	public static function map( array $settings, array $source_classes, array $slug_to_id, array $pending_slugs = array() ) {
		$id_to_slug = array();

		foreach ( $source_classes as $class ) {
			if ( ! empty( $class['term_id'] ) && ! empty( $class['slug'] ) ) {
				$id_to_slug[ (int) $class['term_id'] ] = (string) $class['slug'];
			}
		}

		$result = array(
			'settings' => array(),
			'pending'  => array(),
			'events'   => array(),
		);

		foreach ( $settings as $key => $value ) {
			// Only keys of the exact form class_cost_<digits>; everything else passes.
			if ( 1 !== preg_match( '/^class_cost_(\d+)$/', (string) $key, $matches ) ) {
				$result['settings'][ $key ] = $value;
				continue;
			}

			$old_id  = (int) $matches[1];
			$slug    = isset( $id_to_slug[ $old_id ] ) ? $id_to_slug[ $old_id ] : '';
			$new_key = '';

			if ( '' === $slug ) {
				$status = self::GONE;
			} elseif ( isset( $slug_to_id[ $slug ] ) ) {
				$status                         = self::MAPPED;
				$new_key                        = 'class_cost_' . (int) $slug_to_id[ $slug ];
				$result['settings'][ $new_key ] = $value;
			} elseif ( in_array( $slug, $pending_slugs, true ) ) {
				$status                     = self::PENDING;
				$result['pending'][ $slug ] = $value;
			} else {
				$status = self::MISSING;
			}

			$result['events'][] = array(
				'status'  => $status,
				'key'     => (string) $key,
				'new_key' => $new_key,
				'slug'    => $slug,
				'value'   => $value,
			);
		}

		return $result;
	}
}
