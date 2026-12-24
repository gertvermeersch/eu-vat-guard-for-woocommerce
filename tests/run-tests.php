<?php
/**
 * CLI Test Runner for EU VAT Guard
 *
 * Run this file from command line: php tests/run-tests.php
 * Or via WP-CLI: wp eval-file wp-content/plugins/eu-vat-guard-for-woocommerce/tests/run-tests.php
 *
 * Exits with 1 when any test fails, so it can gate a git push.
 *
 * @package Stormlabs\EUVATGuard
 */

// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- CLI output.

if ( 'cli' !== PHP_SAPI ) {
	exit( 1 );
}

// Load WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	$eu_vat_guard_wp_load = dirname( __DIR__, 4 ) . '/wp-load.php';
	if ( ! file_exists( $eu_vat_guard_wp_load ) ) {
		fwrite( STDERR, "Error: could not find wp-load.php at $eu_vat_guard_wp_load\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
		exit( 1 );
	}
	require_once $eu_vat_guard_wp_load;
}

if ( ! defined( 'EU_VAT_GUARD_VERSION' ) ) {
	fwrite( STDERR, "Error: EU VAT Guard is not active on this site.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	exit( 1 );
}
if ( ! class_exists( 'WooCommerce' ) ) {
	fwrite( STDERR, "Error: WooCommerce is not active on this site.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI output.
	exit( 1 );
}

// Load all test classes.
require_once __DIR__ . '/test-case.php';
require_once __DIR__ . '/vat-number-test.php';
require_once __DIR__ . '/vat-exemption-test.php';
require_once __DIR__ . '/order-storage-test.php';
require_once __DIR__ . '/rate-data-test.php';
require_once __DIR__ . '/non-eu-hooks-test.php';
require_once __DIR__ . '/admin-page-test.php';

$eu_vat_guard_suites = array(
	'VAT Number Tests'    => new Stormlabs\EUVATGuard\Tests\VAT_Number_Test(),
	'VAT Exemption Tests' => new Stormlabs\EUVATGuard\Tests\VAT_Exemption_Test(),
	'Order Storage Tests' => new Stormlabs\EUVATGuard\Tests\Order_Storage_Test(),
	'Rate Data Tests'     => new Stormlabs\EUVATGuard\Tests\Rate_Data_Test(),
	'Non-EU Hook Tests'   => new Stormlabs\EUVATGuard\Tests\Non_EU_Hooks_Test(),
	'Admin Page Tests'    => new Stormlabs\EUVATGuard\Tests\Admin_Page_Test(),
);

echo "\n";
echo "========================================\n";
echo 'EU VAT Guard ' . EU_VAT_GUARD_VERSION . " - Tests\n";
echo "========================================\n\n";

$eu_vat_guard_results = array();
$eu_vat_guard_summary = array(
	'total'   => 0,
	'passed'  => 0,
	'failed'  => 0,
	'skipped' => 0,
);

foreach ( $eu_vat_guard_suites as $eu_vat_guard_label => $eu_vat_guard_suite ) {
	echo "Running $eu_vat_guard_label...\n";
	$eu_vat_guard_results = array_merge( $eu_vat_guard_results, $eu_vat_guard_suite->run_all_tests() );
	foreach ( $eu_vat_guard_suite->get_summary() as $eu_vat_guard_key => $eu_vat_guard_value ) {
		if ( isset( $eu_vat_guard_summary[ $eu_vat_guard_key ] ) ) {
			$eu_vat_guard_summary[ $eu_vat_guard_key ] += $eu_vat_guard_value;
		}
	}
}
$eu_vat_guard_summary['success_rate'] = $eu_vat_guard_summary['total'] > 0
	? round( ( $eu_vat_guard_summary['passed'] / $eu_vat_guard_summary['total'] ) * 100, 2 )
	: 0;

// Display results in CLI format.
echo "\nTest Results:\n";
echo "-------------\n\n";

foreach ( $eu_vat_guard_results as $eu_vat_guard_result ) {
	if ( $eu_vat_guard_result['skipped'] ) {
		$eu_vat_guard_status = '- SKIP';
		$eu_vat_guard_color  = "\033[33m"; // Yellow.
	} elseif ( $eu_vat_guard_result['passed'] ) {
		$eu_vat_guard_status = '✓ PASS';
		$eu_vat_guard_color  = "\033[32m"; // Green.
	} else {
		$eu_vat_guard_status = '✗ FAIL';
		$eu_vat_guard_color  = "\033[31m"; // Red.
	}

	printf(
		"%s%-8s%s %s\n   %s\n\n",
		$eu_vat_guard_color,
		$eu_vat_guard_status,
		"\033[0m",
		$eu_vat_guard_result['test'],
		$eu_vat_guard_result['message']
	);
}

// Display summary.
echo "========================================\n";
echo "Summary:\n";
echo "--------\n";
printf( "Total Tests:   %d\n", $eu_vat_guard_summary['total'] );
printf( "Passed:        \033[32m%d\033[0m (of which skipped: %d)\n", $eu_vat_guard_summary['passed'], $eu_vat_guard_summary['skipped'] );
printf( "Failed:        \033[31m%d\033[0m\n", $eu_vat_guard_summary['failed'] );
printf( "Success Rate:  %.2f%%\n", $eu_vat_guard_summary['success_rate'] );
echo "========================================\n\n";

// Exit with appropriate code.
exit( $eu_vat_guard_summary['failed'] > 0 ? 1 : 0 );
