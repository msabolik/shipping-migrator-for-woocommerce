<?php
/**
 * Unit tests for the parts of the plugin that need no WordPress:
 * SMFW_Number_Format and SMFW_Class_Cost_Mapper.
 *
 * Run: php tests/run.php (the Lint workflow runs it on every pull request).
 * Exits 1 when a test fails.
 *
 * @package Shipping_Migrator_For_WooCommerce
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Command-line output, not HTML.
// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_var_export -- Shows values in failure messages.

// The plugin's files exit without it.
define( 'ABSPATH', __DIR__ . '/' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant, which the plugin's files check.

require dirname( __DIR__ ) . '/includes/class-smfw-number-format.php';
require dirname( __DIR__ ) . '/includes/class-smfw-class-cost-mapper.php';

$smfw_failures = 0;
$smfw_count    = 0;

/**
 * Compare a value with the expected one and report a difference.
 *
 * @param string $name     Test name.
 * @param mixed  $expected Expected value.
 * @param mixed  $actual   Actual value.
 * @return void
 */
function smfw_assert_same( $name, $expected, $actual ) {
	global $smfw_failures, $smfw_count;

	++$smfw_count;

	if ( $expected !== $actual ) {
		++$smfw_failures;
		echo 'FAIL ' . $name . "\n  expected: " . var_export( $expected, true ) . "\n  actual:   " . var_export( $actual, true ) . "\n";
	}
}

/**
 * Check one conversion: its value and its status.
 *
 * @param string     $value      Value as stored on the source.
 * @param array|null $separators Source separators, or null (an older file).
 * @param string     $expected   Expected value.
 * @param string     $status     Expected status.
 * @return void
 */
function smfw_assert_normalized( $value, $separators, $expected, $status ) {
	$result = SMFW_Number_Format::normalize( $value, $separators );
	$label  = null === $separators ? 'no separators' : '"' . $separators['thousand'] . '" and "' . $separators['decimal'] . '"';
	$name   = '"' . $value . '" with ' . $label;

	smfw_assert_same( $name, $expected, $result['value'] );
	smfw_assert_same( $name . ' (status)', $status, $result['status'] );

	// Reading a converted value again changes nothing: export files stay as they are.
	if ( SMFW_Number_Format::UNREADABLE !== $status ) {
		$again = SMFW_Number_Format::normalize( $result['value'], $separators );
		smfw_assert_same( $name . ' (read again)', $expected, $again['value'] );
	}
}

$smfw_comma_thousands = array(
	'thousand' => ',',
	'decimal'  => '.',
);
$smfw_dot_thousands   = array(
	'thousand' => '.',
	'decimal'  => ',',
);

// Thousand separators come out of plain costs, with the separators recorded and without.
foreach ( array( $smfw_comma_thousands, null ) as $smfw_separators ) {
	$smfw_status = null === $smfw_separators ? SMFW_Number_Format::GUESSED : SMFW_Number_Format::CONVERTED;

	smfw_assert_normalized( '1,000', $smfw_separators, '1000', $smfw_status );
	smfw_assert_normalized( '1,200', $smfw_separators, '1200', $smfw_status );
	smfw_assert_normalized( '2,000', $smfw_separators, '2000', $smfw_status );
	smfw_assert_normalized( '12,300', $smfw_separators, '12300', $smfw_status );
	smfw_assert_normalized( '1,234,567.50', $smfw_separators, '1234567.50', $smfw_status );
	smfw_assert_normalized( ' 1,000 ', $smfw_separators, '1000', $smfw_status );

	// Formulas: the thousand separator goes, between digits only.
	smfw_assert_normalized( '1,670 * [qty]', $smfw_separators, '1670 * [qty]', $smfw_status );
	smfw_assert_normalized( '[fee percent="10" min_fee="1,500"]', $smfw_separators, '[fee percent="10" min_fee="1500"]', $smfw_status );

	// Already plain: unchanged.
	smfw_assert_normalized( '0.1 * [qty]', $smfw_separators, '0.1 * [qty]', SMFW_Number_Format::SAME );
	smfw_assert_normalized( '740 * [qty]', $smfw_separators, '740 * [qty]', SMFW_Number_Format::SAME );
	smfw_assert_normalized( '10 + ( 2 * [qty] )', $smfw_separators, '10 + ( 2 * [qty] )', SMFW_Number_Format::SAME );
	smfw_assert_normalized( '1000', $smfw_separators, '1000', SMFW_Number_Format::SAME );
	smfw_assert_normalized( '1000.50', $smfw_separators, '1000.50', SMFW_Number_Format::SAME );
	smfw_assert_normalized( '0', $smfw_separators, '0', SMFW_Number_Format::SAME );
	smfw_assert_normalized( '-5', $smfw_separators, '-5', SMFW_Number_Format::SAME );
	smfw_assert_normalized( '', $smfw_separators, '', SMFW_Number_Format::SAME );

	// A comma before a fourth digit, or after a 0, does not group thousands.
	smfw_assert_normalized( '0,125 * [qty]', $smfw_separators, '0,125 * [qty]', SMFW_Number_Format::SAME );
	smfw_assert_normalized( '1,2345 * [qty]', $smfw_separators, '1,2345 * [qty]', SMFW_Number_Format::SAME );
}

// Without recorded separators, a comma that is left is the decimal point WooCommerce reads.
smfw_assert_normalized( '12,50', null, '12.50', SMFW_Number_Format::GUESSED );
smfw_assert_normalized( '1,000,5', null, '1000.5', SMFW_Number_Format::GUESSED );

// With "," as thousand separator, "1,5" is no number: reported, not guessed.
smfw_assert_normalized( '1,5', $smfw_comma_thousands, '1,5', SMFW_Number_Format::UNREADABLE );
smfw_assert_normalized( 'abc', $smfw_comma_thousands, 'abc', SMFW_Number_Format::UNREADABLE );
smfw_assert_normalized( 'abc', null, 'abc', SMFW_Number_Format::UNREADABLE );

// "." as thousand separator and "," as decimal separator.
smfw_assert_normalized( '1.000,50', $smfw_dot_thousands, '1000.50', SMFW_Number_Format::CONVERTED );
smfw_assert_normalized( '1.000', $smfw_dot_thousands, '1000', SMFW_Number_Format::CONVERTED );
smfw_assert_normalized( '12,5', $smfw_dot_thousands, '12.5', SMFW_Number_Format::CONVERTED );
smfw_assert_normalized( '1000.50', $smfw_dot_thousands, '1000.50', SMFW_Number_Format::SAME );
smfw_assert_normalized( '12.5', $smfw_dot_thousands, '12.5', SMFW_Number_Format::SAME );
smfw_assert_normalized( '1.670 * [qty]', $smfw_dot_thousands, '1670 * [qty]', SMFW_Number_Format::CONVERTED );
smfw_assert_normalized( '0.5 * [qty]', $smfw_dot_thousands, '0.5 * [qty]', SMFW_Number_Format::SAME );
smfw_assert_normalized( '2,5 * [qty]', $smfw_dot_thousands, '2,5 * [qty]', SMFW_Number_Format::SAME );

// A space or no thousand separator at all.
smfw_assert_normalized(
	'1 000,5',
	array(
		'thousand' => ' ',
		'decimal'  => ',',
	),
	'1000.5',
	SMFW_Number_Format::CONVERTED
);
smfw_assert_normalized(
	"1\u{00A0}000,5",
	array(
		'thousand' => "\u{00A0}",
		'decimal'  => ',',
	),
	'1000.5',
	SMFW_Number_Format::CONVERTED
);
smfw_assert_normalized(
	'1000,50',
	array(
		'thousand' => '',
		'decimal'  => ',',
	),
	'1000.50',
	SMFW_Number_Format::CONVERTED
);

// Values that are not strings are left alone.
smfw_assert_same( 'an integer', 1000, SMFW_Number_Format::normalize( 1000, null )['value'] );
smfw_assert_same( 'an array', array( '1,000' ), SMFW_Number_Format::normalize( array( '1,000' ), null )['value'] );

// Which settings hold costs.
smfw_assert_same( 'cost', true, SMFW_Number_Format::is_number_setting( 'cost' ) );
smfw_assert_same( 'no_class_cost', true, SMFW_Number_Format::is_number_setting( 'no_class_cost' ) );
smfw_assert_same( 'min_amount', true, SMFW_Number_Format::is_number_setting( 'min_amount' ) );
smfw_assert_same( 'class_cost_12', true, SMFW_Number_Format::is_number_setting( 'class_cost_12' ) );
smfw_assert_same( 'title', false, SMFW_Number_Format::is_number_setting( 'title', array( 'type' => 'text' ) ) );
smfw_assert_same( 'class_costs (a heading)', false, SMFW_Number_Format::is_number_setting( 'class_costs', array( 'type' => 'title' ) ) );
smfw_assert_same( 'a price field', true, SMFW_Number_Format::is_number_setting( 'fee', array( 'type' => 'price' ) ) );
smfw_assert_same( 'a decimal field', true, SMFW_Number_Format::is_number_setting( 'rate', array( 'type' => 'decimal' ) ) );
smfw_assert_same(
	'a field cleaned by sanitize_cost()',
	true,
	SMFW_Number_Format::is_number_setting(
		'handling',
		array(
			'type'              => 'text',
			'sanitize_callback' => array( new stdClass(), 'sanitize_cost' ),
		)
	)
);

// Formulas and plain numbers.
smfw_assert_same( 'formula with [qty]', true, SMFW_Number_Format::is_formula( '1670 * [qty]' ) );
smfw_assert_same( 'formula with +', true, SMFW_Number_Format::is_formula( '10 + 5' ) );
smfw_assert_same( 'formula with -', true, SMFW_Number_Format::is_formula( '10 - 5' ) );
smfw_assert_same( 'negative number', false, SMFW_Number_Format::is_formula( '-5' ) );
smfw_assert_same( 'plain number', false, SMFW_Number_Format::is_formula( '1,000' ) );

// Class costs move from the source's class IDs to this site's, by slug.
$smfw_source_classes = array(
	array(
		'term_id' => 4201,
		'slug'    => 'heavy',
	),
	array(
		'term_id' => 5102,
		'slug'    => 'bulky',
	),
);
$smfw_settings       = array(
	'title'           => 'Flat rate',
	'cost'            => '1000',
	'class_cost_4201' => '1670 * [qty]',
	'class_cost_5102' => '500',
	// No class with this ID in the file: deleted on the source.
	'class_cost_8803' => '700',
);

// This site has "heavy" as class 15, no "bulky", and another class with ID 8803.
$smfw_map = SMFW_Class_Cost_Mapper::map(
	$smfw_settings,
	$smfw_source_classes,
	array(
		'heavy'   => 15,
		'fragile' => 8803,
	)
);

smfw_assert_same(
	'class costs under this site\'s IDs',
	array(
		'title'         => 'Flat rate',
		'cost'          => '1000',
		'class_cost_15' => '1670 * [qty]',
	),
	$smfw_map['settings']
);
smfw_assert_same(
	'class cost events',
	array(
		array( SMFW_Class_Cost_Mapper::MAPPED, 'class_cost_4201', 'class_cost_15', 'heavy' ),
		array( SMFW_Class_Cost_Mapper::MISSING, 'class_cost_5102', '', 'bulky' ),
		array( SMFW_Class_Cost_Mapper::GONE, 'class_cost_8803', '', '' ),
	),
	array_map(
		static function ( $event ) {
			return array( $event['status'], $event['key'], $event['new_key'], $event['slug'] );
		},
		$smfw_map['events']
	)
);

// A class the import is about to create maps like any other once it is in
// the slug map (a dry run puts it there under a planned ID).
$smfw_map = SMFW_Class_Cost_Mapper::map(
	$smfw_settings,
	$smfw_source_classes,
	array(
		'heavy' => 15,
		'bulky' => PHP_INT_MAX,
	)
);

smfw_assert_same( 'planned class cost', '500', $smfw_map['settings'][ 'class_cost_' . PHP_INT_MAX ] );
smfw_assert_same( 'planned class event', SMFW_Class_Cost_Mapper::MAPPED, $smfw_map['events'][1]['status'] );

printf( "%d checks, %d failed.\n", $smfw_count, $smfw_failures );
exit( $smfw_failures > 0 ? 1 : 0 );
