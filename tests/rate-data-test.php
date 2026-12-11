<?php
/**
 * VAT rate data tests for EU VAT Guard
 *
 * Sanity checks on the hardcoded EU VAT rate table in
 * VAT_Guard_Rate_Importer. Read-only: no tax rates are imported.
 *
 * @package Stormlabs\EUVATGuard
 */

namespace Stormlabs\EUVATGuard\Tests;

use Stormlabs\EUVATGuard\VAT_Guard_Rate_Importer;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Rate Data Test Class
 */
class Rate_Data_Test extends Test_Case {

	/**
	 * Run all rate data tests
	 *
	 * @return array Test results
	 */
	public function run_all_tests() {
		$this->results = array();

		$this->test_all_eu_countries_present();
		$this->test_rates_plausible();

		return $this->results;
	}

	/**
	 * Read the private rate table.
	 *
	 * @return array Country code => rate data.
	 */
	private function rates() {
		if ( ! class_exists( VAT_Guard_Rate_Importer::class ) ) {
			require_once EU_VAT_GUARD_PLUGIN_DIR . 'includes/class-vat-guard-rate-importer.php';
		}
		$property = new \ReflectionProperty( VAT_Guard_Rate_Importer::class, 'eu_vat_rates' );

		return $property->getValue();
	}

	/**
	 * The table covers exactly the EU member states WooCommerce knows.
	 */
	private function test_all_eu_countries_present() {
		$this->run_test(
			'Rate table covers all EU member states',
			function () {
				$table   = array_keys( $this->rates() );
				$eu      = WC()->countries->get_european_union_countries();
				$missing = array_diff( $eu, $table );
				$extra   = array_diff( $table, $eu );
				$this->assert_true( empty( $missing ), 'Missing countries: ' . implode( ', ', $missing ) );
				$this->assert_true( empty( $extra ), 'Unexpected countries: ' . implode( ', ', $extra ) );

				return count( $table ) . ' countries, matches WooCommerce EU list';
			}
		);
	}

	/**
	 * Standard rates are within the EU's allowed band; reduced rates are below them.
	 */
	private function test_rates_plausible() {
		$this->run_test(
			'Rates are plausible',
			function () {
				$problems = array();
				foreach ( $this->rates() as $code => $data ) {
					if ( empty( $data['country_name'] ) ) {
						$problems[] = "$code: no country name";
					}
					// The VAT Directive sets a 15% minimum; no member state exceeds 28%.
					$standard = $data['standard'] ?? null;
					if ( ! is_numeric( $standard ) || $standard < 15 || $standard > 28 ) {
						$problems[] = "$code: standard rate " . var_export( $standard, true ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- test output.
						continue;
					}
					foreach ( (array) ( $data['reduced'] ?? array() ) as $reduced ) {
						if ( ! is_numeric( $reduced ) || $reduced <= 0 || $reduced >= $standard ) {
							$problems[] = "$code: reduced rate $reduced vs standard $standard";
						}
					}
				}
				$this->assert_true( empty( $problems ), implode( '; ', $problems ) );

				return 'Standard 15-28%, reduced rates below standard';
			}
		);
	}
}
