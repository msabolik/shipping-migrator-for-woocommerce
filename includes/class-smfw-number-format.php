<?php
/**
 * Turns localised shipping costs into the plain numbers WooCommerce stores.
 *
 * @package Shipping_Migrator_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SMFW_Number_Format
 *
 * WooCommerce stores shipping costs as plain numbers: "." as the decimal
 * point and no thousand separator. Its admin turns what the shop manager
 * types into that form when a plain cost is saved
 * (`NumberUtil::sanitize_cost_in_current_locale()`), but cost formulas are
 * stored as typed, and older versions and other tools stored plain costs as
 * typed too. Such a value means something else at checkout:
 * `WC_Shipping_Flat_Rate::evaluate_cost()` reads every comma as a decimal
 * point, so a cost of "1,000" is charged as 1.
 *
 * This class turns a value written with a site's separators into the plain
 * form, so the export never carries separators and the import stores what
 * WooCommerce's admin would. It uses no WordPress function, so it can be
 * tested on its own (see tests/).
 *
 * A thousand separator is removed only where it groups digits by three after
 * a first group of one to three digits that does not start with 0, as in
 * "1,000" or "12.300.000". Anything else ("0.5", "1,5") is not a thousand
 * separator and is left for the decimal rules or reported. Values the export
 * writes are already plain, so reading them again changes nothing.
 */
class SMFW_Number_Format {

	/**
	 * The value is unchanged.
	 *
	 * @var string
	 */
	const SAME = 'same';

	/**
	 * The value was converted with the source's recorded separators.
	 *
	 * @var string
	 */
	const CONVERTED = 'converted';

	/**
	 * The value was converted by guessing: the file does not record the
	 * source's separators.
	 *
	 * @var string
	 */
	const GUESSED = 'guessed';

	/**
	 * The value is not a number in the source's format; it is unchanged.
	 *
	 * @var string
	 */
	const UNREADABLE = 'unreadable';

	/**
	 * Settings keys that hold a cost or an amount in WooCommerce's own
	 * methods: flat rate and local pickup `cost`, flat rate `no_class_cost`,
	 * free shipping `min_amount`. `class_cost_<term id>` is matched apart.
	 *
	 * @var string[]
	 */
	const COST_KEYS = array( 'cost', 'no_class_cost', 'min_amount' );

	/**
	 * Whether a method setting holds a cost, an amount or a cost formula.
	 *
	 * Decided by the key for WooCommerce's own methods, and by the field for
	 * any method: a price or decimal field, or a field that WooCommerce cleans
	 * with a method's `sanitize_cost()`.
	 *
	 * @param string     $key   Settings key.
	 * @param array|null $field The method's field definition, or null when the
	 *                          method has no such field (a class cost whose
	 *                          class does not exist on this site).
	 * @return bool
	 */
	public static function is_number_setting( $key, $field = null ) {
		if ( in_array( $key, self::COST_KEYS, true ) || 1 === preg_match( '/^class_cost_\d+$/', $key ) ) {
			return true;
		}

		if ( ! is_array( $field ) ) {
			return false;
		}

		if ( isset( $field['type'] ) && in_array( $field['type'], array( 'price', 'decimal' ), true ) ) {
			return true;
		}

		$callback = isset( $field['sanitize_callback'] ) ? $field['sanitize_callback'] : null;

		return is_array( $callback ) && isset( $callback[1] ) && 'sanitize_cost' === $callback[1];
	}

	/**
	 * Whether a value is a cost formula rather than a plain number.
	 *
	 * A formula holds a placeholder (`[qty]`, `[cost]`, `[fee ...]`) or an
	 * operator; a minus sign only counts as one after the first character.
	 *
	 * @param string $value Setting value.
	 * @return bool
	 */
	public static function is_formula( $value ) {
		$value = trim( $value );

		return 1 === preg_match( '/[\[\]+*\/]/', $value ) || false !== strpos( substr( $value, 1 ), '-' );
	}

	/**
	 * Convert a cost, amount or cost formula to WooCommerce's plain form.
	 *
	 * @param mixed      $value      Setting value. Only strings are converted.
	 * @param array|null $separators The source's `thousand` and `decimal`
	 *                               separators, or null when the file does not
	 *                               record them: then a comma followed by
	 *                               exactly three digits is read as a thousand
	 *                               separator.
	 * @return array {
	 *     @type mixed  $value  The converted value, or the original when it is
	 *                          unreadable.
	 *     @type string $status One of the class constants.
	 * }
	 */
	public static function normalize( $value, $separators ) {
		if ( ! is_string( $value ) || '' === trim( $value ) ) {
			return self::result( $value, self::SAME );
		}

		if ( self::is_formula( $value ) ) {
			return self::normalize_formula( $value, $separators );
		}

		return self::normalize_number( trim( $value ), $separators );
	}

	/**
	 * Remove the thousand separator from a formula, between digits only.
	 *
	 * Decimal separators stay as they are: WooCommerce reads both "." and ","
	 * as a decimal point in a formula.
	 *
	 * @param string     $value      Formula.
	 * @param array|null $separators Source separators, or null.
	 * @return array See normalize().
	 */
	private static function normalize_formula( $value, $separators ) {
		$thousand = null === $separators ? ',' : $separators['thousand'];

		if ( '' === $thousand ) {
			return self::result( $value, self::SAME );
		}

		$plain = self::remove_grouping( $value, $thousand );

		if ( null === $plain ) {
			return self::result( $value, self::UNREADABLE );
		}

		return self::result( $plain, self::status( $value, $plain, $separators ) );
	}

	/**
	 * Convert a plain number to "." as decimal point and no thousand separator.
	 *
	 * @param string     $value      Trimmed number.
	 * @param array|null $separators Source separators, or null.
	 * @return array See normalize().
	 */
	private static function normalize_number( $value, $separators ) {
		if ( null === $separators ) {
			$plain = self::remove_grouping( $value, ',' );

			// A comma that is left is a decimal point, as WooCommerce reads it.
			if ( null !== $plain && 1 === substr_count( $plain, ',' ) ) {
				$plain = str_replace( ',', '.', $plain );
			}

			if ( null === $plain || ! self::is_plain( $plain ) ) {
				return self::result( $value, self::UNREADABLE );
			}

			return self::result( $plain, self::status( $value, $plain, $separators ) );
		}

		$thousand = $separators['thousand'];
		$decimal  = $separators['decimal'];
		$integer  = '\d+';

		if ( '' !== $thousand ) {
			$integer = '[1-9]\d{0,2}(?:' . preg_quote( $thousand, '/' ) . '\d{3})+|\d+';
		}

		$localised = '/^-?(?:' . $integer . ')(?:' . preg_quote( $decimal, '/' ) . '\d+)?$/u';

		if ( 1 === preg_match( $localised, $value ) ) {
			$plain = '' !== $thousand ? str_replace( $thousand, '', $value ) : $value;
			$plain = str_replace( $decimal, '.', $plain );

			return self::result( $plain, self::status( $value, $plain, $separators ) );
		}

		// Already plain, as WooCommerce stores costs since it de-localises them.
		if ( self::is_plain( $value ) ) {
			return self::result( $value, self::SAME );
		}

		return self::result( $value, self::UNREADABLE );
	}

	/**
	 * Remove a thousand separator wherever it groups digits by three.
	 *
	 * @param string $value    Number or formula.
	 * @param string $thousand Thousand separator.
	 * @return string|null The value without it, or null on invalid UTF-8.
	 */
	private static function remove_grouping( $value, $thousand ) {
		$separator = preg_quote( $thousand, '/' );

		return preg_replace_callback(
			'/(?<![\d.,])[1-9]\d{0,2}(?:' . $separator . '\d{3})+(?!\d)/u',
			static function ( $matches ) use ( $thousand ) {
				return str_replace( $thousand, '', $matches[0] );
			},
			$value
		);
	}

	/**
	 * Whether a value is a plain number: digits, and "." as decimal point.
	 *
	 * @param string $value Value.
	 * @return bool
	 */
	private static function is_plain( $value ) {
		return 1 === preg_match( '/^-?\d+(?:\.\d+)?$/', $value );
	}

	/**
	 * The status of a conversion.
	 *
	 * @param string     $before     Value before.
	 * @param string     $after      Value after.
	 * @param array|null $separators Source separators, or null when guessed.
	 * @return string
	 */
	private static function status( $before, $after, $separators ) {
		if ( trim( $before ) === $after || $before === $after ) {
			return self::SAME;
		}

		return null === $separators ? self::GUESSED : self::CONVERTED;
	}

	/**
	 * Build a result.
	 *
	 * @param mixed  $value  Value.
	 * @param string $status Status.
	 * @return array
	 */
	private static function result( $value, $status ) {
		return array(
			'value'  => $value,
			'status' => $status,
		);
	}
}
