<?php
/**
 * VAT number tests for EU VAT Guard
 *
 * Covers VAT_Guard_Helper format validation, input normalisation, country
 * mapping, the validation filters and the live VIES service.
 *
 * @package Stormlabs\EUVATGuard
 */

namespace Stormlabs\EUVATGuard\Tests;

use Stormlabs\EUVATGuard\VAT_Guard_Helper;
use Stormlabs\EUVATGuard\VAT_Guard_VIES;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * VAT Number Test Class
 */
class VAT_Number_Test extends Test_Case {

	/**
	 * One VAT number per supported prefix that matches its format.
	 * Format-only examples: they are not real registrations.
	 *
	 * @var array
	 */
	const VALID_FORMATS = array(
		'AT' => 'ATU12345678',
		'BE' => 'BE0123456789',
		'BG' => 'BG123456789',
		'CY' => 'CY12345678L',
		'CZ' => 'CZ12345678',
		'DE' => 'DE123456789',
		'DK' => 'DK12345678',
		'EE' => 'EE123456789',
		'EL' => 'EL123456789',
		'ES' => 'ESA1234567B',
		'FI' => 'FI12345678',
		'FR' => 'FRAB123456789',
		'HR' => 'HR12345678901',
		'HU' => 'HU12345678',
		'IE' => 'IE1234567T',
		'IT' => 'IT12345678901',
		'LT' => 'LT123456789',
		'LU' => 'LU12345678',
		'LV' => 'LV12345678901',
		'MT' => 'MT12345678',
		'NL' => 'NL123456789B01',
		'PL' => 'PL1234567890',
		'PT' => 'PT123456789',
		'RO' => 'RO1234567',
		'SE' => 'SE123456789012',
		'SI' => 'SI12345678',
		'SK' => 'SK1234567890',
		'XI' => 'XI123456789',
	);

	/**
	 * Run all VAT number tests
	 *
	 * @return array Test results
	 */
	public function run_all_tests() {
		$this->results = array();

		// Format validation (VIES off, no network).
		$this->test_valid_formats_for_all_countries();
		$this->test_invalid_formats_rejected();
		$this->test_non_eu_prefixes_rejected();
		$this->test_input_normalisation();
		$this->test_sanitize_vat_field();

		// Country mapping.
		$this->test_vat_country_mapping();

		// Extension filters used by the Pro plugin.
		$this->test_pre_validate_filter_short_circuits();
		$this->test_validate_filter_can_reject();

		// Live VIES service (skipped when VIES is unreachable).
		$this->test_vies_valid_number();
		$this->test_vies_invalid_number();
		$this->test_vies_invalid_number_blocks_validation();

		return $this->results;
	}

	/**
	 * Every supported prefix accepts a correctly formatted number.
	 */
	private function test_valid_formats_for_all_countries() {
		$this->run_test(
			'Valid VAT formats (all 27 EU countries + XI)',
			function () {
				$this->set_options( array( 'eu_vat_guard_require_vies' => '0' ) );
				$rejected = array();
				foreach ( self::VALID_FORMATS as $vat ) {
					$error = null;
					if ( ! VAT_Guard_Helper::is_valid_eu_vat_number( $vat, $error ) ) {
						$rejected[] = $vat . ' (' . $error . ')';
					}
				}
				$this->assert_true( empty( $rejected ), 'Rejected valid formats: ' . implode( ', ', $rejected ) );

				return count( self::VALID_FORMATS ) . ' formats accepted';
			}
		);
	}

	/**
	 * Numbers with the wrong length or structure are rejected with a message.
	 */
	private function test_invalid_formats_rejected() {
		$this->run_test(
			'Invalid VAT formats rejected',
			function () {
				$this->set_options( array( 'eu_vat_guard_require_vies' => '0' ) );
				$invalid  = array(
					'DE12345678',     // 8 digits, needs 9.
					'DE1234567890',   // 10 digits.
					'ATU1234567',     // 7 digits after U.
					'AT12345678',     // Missing U.
					'NL123456789',    // Missing B + 2 digits.
					'FRIO123456789',  // I and O are not allowed in the French key.
					'BE012345678A',   // Letter in Belgian number.
					'CY123456789',    // Cyprus needs a trailing letter.
					'SE12345678901',  // 11 digits, needs 12.
					'BE',             // Prefix only.
					'',               // Empty.
				);
				$accepted = array();
				foreach ( $invalid as $vat ) {
					$error = null;
					if ( VAT_Guard_Helper::is_valid_eu_vat_number( $vat, $error ) ) {
						$accepted[] = '' === $vat ? '(empty)' : $vat;
					} elseif ( empty( $error ) ) {
						$accepted[] = $vat . ' (rejected without error message)';
					}
				}
				$this->assert_true( empty( $accepted ), 'Wrongly handled: ' . implode( ', ', $accepted ) );

				return count( $invalid ) . ' invalid formats rejected with an error message';
			}
		);
	}

	/**
	 * Non-EU countries are refused, including GB since Brexit.
	 */
	private function test_non_eu_prefixes_rejected() {
		$this->run_test(
			'Non-EU VAT prefixes rejected (GB, US, CH, NO, GR)',
			function () {
				$this->set_options( array( 'eu_vat_guard_require_vies' => '0' ) );
				// GR is Greece's ISO code; Greek VAT numbers use EL.
				foreach ( array( 'GB123456789', 'US123456789', 'CHE123456789', 'NO123456789', 'GR123456789' ) as $vat ) {
					$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( $vat ), $vat );
				}

				return 'All non-EU prefixes rejected';
			}
		);
	}

	/**
	 * Spaces, dots, dashes and lowercase are tolerated.
	 */
	private function test_input_normalisation() {
		$this->run_test(
			'VAT input normalisation (spaces, dots, dashes, lowercase)',
			function () {
				$this->set_options( array( 'eu_vat_guard_require_vies' => '0' ) );
				foreach ( array( 'be 0123.456.789', 'de-123-456-789', 'nl123456789b01', ' FR AB 123456789 ' ) as $vat ) {
					$this->assert_same( true, VAT_Guard_Helper::is_valid_eu_vat_number( $vat ), "'$vat'" );
				}

				return 'Formatted input accepted';
			}
		);
	}

	/**
	 * The field sanitiser keeps only uppercase letters and digits.
	 */
	private function test_sanitize_vat_field() {
		$this->run_test(
			'sanitize_vat_field()',
			function () {
				$cases = array(
					'be 0123.456.789' => 'BE0123456789',
					'nl-123/456_789b01' => 'NL123456789B01',
					''                => '',
					'<b>DE123</b>'    => 'BDE123B',
				);
				foreach ( $cases as $input => $expected ) {
					$this->assert_same( $expected, VAT_Guard_Helper::sanitize_vat_field( $input ), "sanitize('$input')" );
				}

				return count( $cases ) . ' inputs sanitised as expected';
			}
		);
	}

	/**
	 * VAT prefixes map to WooCommerce country codes (EL -> GR, XI -> GB).
	 */
	private function test_vat_country_mapping() {
		$this->run_test(
			'VAT prefix to WooCommerce country mapping',
			function () {
				$this->assert_same( 'GR', VAT_Guard_Helper::vat_country_to_woocommerce_country( 'EL' ), 'EL' );
				$this->assert_same( 'GR', VAT_Guard_Helper::vat_country_to_woocommerce_country( 'el' ), 'el (lowercase)' );
				$this->assert_same( 'GB', VAT_Guard_Helper::vat_country_to_woocommerce_country( 'XI' ), 'XI' );
				$this->assert_same( 'DE', VAT_Guard_Helper::vat_country_to_woocommerce_country( 'DE' ), 'DE' );
				$this->assert_same( 'GR', VAT_Guard_Helper::get_vat_woocommerce_country( 'el 123.456.789' ), 'get_vat_woocommerce_country(EL...)' );
				$this->assert_same( 'BE', VAT_Guard_Helper::get_vat_woocommerce_country( 'BE0123456789' ), 'get_vat_woocommerce_country(BE...)' );

				return 'EL->GR, XI->GB, others unchanged';
			}
		);
	}

	/**
	 * The pre-validate filter (used by Pro's VIES cache) skips VIES entirely.
	 */
	private function test_pre_validate_filter_short_circuits() {
		$this->run_test(
			'eu_vat_guard_pre_validate_vat_number short-circuits VIES',
			function () {
				// VIES required but unreachable-proof: the filter answers first.
				$this->set_options( array( 'eu_vat_guard_require_vies' => '1' ) );
				$answer = true;
				$filter = static function () use ( &$answer ) {
					return $answer;
				};
				add_filter( 'eu_vat_guard_pre_validate_vat_number', $filter, PHP_INT_MAX );
				try {
					$this->assert_same( true, VAT_Guard_Helper::is_valid_eu_vat_number( 'DE123456789' ), 'filter returns true' );
					// A cached "invalid" (Pro's VIES cache) must still explain why.
					$answer = false;
					$error  = null;
					$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( 'DE123456789', $error ), 'filter returns false' );
					$this->assert_true( ! empty( $error ), 'Rejected by pre-validate filter without an error message' );
					// A badly formatted number is rejected before the filter runs.
					$answer = true;
					$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( 'DE123' ), 'bad format with filter true' );
				} finally {
					remove_filter( 'eu_vat_guard_pre_validate_vat_number', $filter, PHP_INT_MAX );
				}

				return 'Filter result used; format check still runs first';
			}
		);
	}

	/**
	 * The post-validation filter can reject a number.
	 */
	private function test_validate_filter_can_reject() {
		$this->run_test(
			'eu_vat_guard_validate_vat_number can reject',
			function () {
				$this->set_options( array( 'eu_vat_guard_require_vies' => '0' ) );
				$filter = '__return_false';
				add_filter( 'eu_vat_guard_validate_vat_number', $filter, PHP_INT_MAX );
				try {
					$error = null;
					$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( 'DE123456789', $error ), 'filtered result' );
					$this->assert_true( ! empty( $error ), 'Rejected by validate filter without an error message' );
				} finally {
					remove_filter( 'eu_vat_guard_validate_vat_number', $filter, PHP_INT_MAX );
				}

				return 'Filter result respected';
			}
		);
	}

	/**
	 * Load the VIES class (normally loaded on 'init' by VAT_Guard).
	 */
	private function load_vies() {
		if ( ! class_exists( VAT_Guard_VIES::class ) ) {
			require_once EU_VAT_GUARD_PLUGIN_DIR . 'includes/class-vat-guard-vies.php';
		}
	}

	/**
	 * Query VIES, skipping the test when the service cannot be reached.
	 *
	 * @param string $country Country prefix.
	 * @param string $number  Number without prefix.
	 * @return bool
	 * @throws Skip_Test When VIES is unavailable.
	 */
	private function vies( $country, $number ) {
		$this->load_vies();
		$result = VAT_Guard_VIES::check_vat( $country, $number );
		if ( null === $result ) {
			throw new Skip_Test( 'VIES service unavailable (or PHP SOAP extension missing)' );
		}

		return $result;
	}

	/**
	 * A real, publicly listed VAT number is valid in VIES.
	 */
	private function test_vies_valid_number() {
		$this->run_test(
			'VIES: registered number is valid',
			function () {
				// Google Ireland Ltd, a publicly listed registration.
				$this->assert_same( true, $this->vies( 'IE', '6388047V' ), 'VIES result for IE6388047V' );

				return 'IE6388047V valid';
			}
		);
	}

	/**
	 * A well-formed but unregistered number is invalid in VIES.
	 */
	private function test_vies_invalid_number() {
		$this->run_test(
			'VIES: unregistered number is invalid',
			function () {
				$this->assert_same( false, $this->vies( 'DE', '000000000' ), 'VIES result for DE000000000' );

				return 'DE000000000 invalid';
			}
		);
	}

	/**
	 * With VIES required, a number VIES rejects fails validation with a message.
	 */
	private function test_vies_invalid_number_blocks_validation() {
		$this->run_test(
			'VIES required: unregistered number fails validation',
			function () {
				$this->vies( 'DE', '000000000' ); // Skip when VIES is down.
				$this->set_options( array( 'eu_vat_guard_require_vies' => '1' ) );
				// Bypass any cache (e.g. Pro's) so the real VIES path runs.
				$no_cache = static function () {
					return null;
				};
				add_filter( 'eu_vat_guard_pre_validate_vat_number', $no_cache, PHP_INT_MAX );
				try {
					$error = null;
					$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( 'DE000000000', $error ), 'validation result' );
					$this->assert_true( ! empty( $error ), 'No error message set' );
				} finally {
					remove_filter( 'eu_vat_guard_pre_validate_vat_number', $no_cache, PHP_INT_MAX );
				}

				return 'Rejected with message: ' . $error;
			}
		);
	}
}
