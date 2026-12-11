<?php
/**
 * VAT exemption tests for EU VAT Guard
 *
 * Covers the reverse-charge decision at checkout
 * (VAT_Guard::validate_and_set_vat_exemption) and on orders
 * (VAT_Guard_Helper::is_order_eligible_for_vat_exemption,
 * VAT_Guard::override_order_vat_exempt_status).
 *
 * Orders built here are kept in memory and never saved.
 *
 * @package Stormlabs\EUVATGuard
 */

namespace Stormlabs\EUVATGuard\Tests;

use Stormlabs\EUVATGuard\VAT_Guard;
use Stormlabs\EUVATGuard\VAT_Guard_Helper;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * VAT Exemption Test Class
 */
class VAT_Exemption_Test extends Test_Case {

	/**
	 * Shop base country (WooCommerce code).
	 *
	 * @var string
	 */
	private $base_country;

	/**
	 * An EU country other than the shop's (WooCommerce code).
	 *
	 * @var string
	 */
	private $foreign_country;

	/**
	 * A valid-format VAT number from $foreign_country.
	 *
	 * @var string
	 */
	private $foreign_vat;

	/**
	 * Run all VAT exemption tests
	 *
	 * @return array Test results
	 */
	public function run_all_tests() {
		$this->results = array();

		$this->base_country    = wc_get_base_location()['country'];
		$this->foreign_country = 'DE' === $this->base_country ? 'NL' : 'DE';
		$this->foreign_vat     = VAT_Number_Test::VALID_FORMATS[ $this->foreign_country ];

		// Checkout decision.
		$this->test_cross_border_b2b_is_exempt();
		$this->test_domestic_b2b_not_exempt();
		$this->test_greek_el_prefix_is_exempt();
		$this->test_required_vat_missing();
		$this->test_optional_vat_missing();
		$this->test_invalid_vat_not_exempt();
		$this->test_billing_country_mismatch();
		$this->test_shipping_country_mismatch();
		$this->test_local_pickup_not_exempt();
		$this->test_exemption_disabled();

		// Order decision.
		$this->test_order_eligibility();
		$this->test_order_vat_number_lookup();
		$this->test_order_exempt_status_override();

		return $this->results;
	}

	/**
	 * Settings used by the checkout tests unless a test overrides them.
	 */
	private function default_settings() {
		$this->set_options(
			array(
				'eu_vat_guard_require_vies'      => '0',
				'eu_vat_guard_require_vat'       => '1',
				'eu_vat_guard_disable_exemption' => '0',
			)
		);
	}

	/**
	 * Run the checkout exemption decision and report the outcome.
	 *
	 * Runs the decision twice, with the customer starting as exempt and as not
	 * exempt, so a decision that forgets to update the customer is caught.
	 * Restores the customer's VAT exempt flag afterwards.
	 *
	 * @param string $vat              VAT number.
	 * @param string $billing_country  Billing country.
	 * @param string $shipping_country Shipping country.
	 * @param array  $shipping_methods Chosen shipping methods.
	 * @return array { exempt: bool, errors: string[], customer_exempt: bool[] }
	 */
	private function checkout( $vat, $billing_country, $shipping_country = '', $shipping_methods = array( 'flat_rate:1' ) ) {
		$customer        = WC()->customer;
		$previous_exempt = $customer ? $customer->get_is_vat_exempt() : false;
		$customer_exempt = array();

		foreach ( array( true, false ) as $start_exempt ) {
			if ( $customer ) {
				$customer->set_is_vat_exempt( $start_exempt );
			}
			$errors = array();
			$exempt = VAT_Guard::instance()->validate_and_set_vat_exemption( $vat, $billing_country, $shipping_country, $errors, $shipping_methods );
			if ( $customer ) {
				$customer_exempt[] = $customer->get_is_vat_exempt();
			}
		}

		if ( $customer ) {
			$customer->set_is_vat_exempt( $previous_exempt );
		}

		return array(
			'exempt'          => $exempt,
			'errors'          => $errors,
			'customer_exempt' => $customer_exempt,
		);
	}

	/**
	 * Assert a checkout outcome.
	 *
	 * @param array  $result        Result of checkout().
	 * @param bool   $exempt        Expected exemption.
	 * @param bool   $expect_errors Whether error messages are expected.
	 * @param string $what          Description.
	 */
	private function assert_checkout( $result, $exempt, $expect_errors, $what ) {
		$this->assert_same( $exempt, $result['exempt'], "$what: exemption" );
		foreach ( $result['customer_exempt'] as $customer_exempt ) {
			$this->assert_same( $exempt, $customer_exempt, "$what: customer VAT exempt flag" );
		}
		if ( $expect_errors ) {
			$this->assert_true( ! empty( array_filter( $result['errors'] ) ), "$what: expected an error message, got none" );
		} else {
			$this->assert_same( array(), $result['errors'], "$what: error messages" );
		}
	}

	/**
	 * Valid VAT from another EU country, same billing and shipping country: exempt.
	 */
	private function test_cross_border_b2b_is_exempt() {
		$this->run_test(
			'Checkout: cross-border B2B is VAT exempt',
			function () {
				$this->default_settings();
				$c = $this->foreign_country;
				$this->assert_checkout( $this->checkout( $this->foreign_vat, $c, $c ), true, false, 'billing+shipping ' . $c );
				$this->assert_checkout( $this->checkout( $this->foreign_vat, $c, '' ), true, false, 'no shipping country' );

				return "{$this->foreign_vat} from {$this->base_country} shop: exempt";
			}
		);
	}

	/**
	 * VAT number from the shop's own country: VAT charged, no error.
	 */
	private function test_domestic_b2b_not_exempt() {
		$this->run_test(
			'Checkout: domestic B2B is not exempt',
			function () {
				$this->default_settings();
				$prefix = 'GR' === $this->base_country ? 'EL' : $this->base_country;
				if ( ! isset( VAT_Number_Test::VALID_FORMATS[ $prefix ] ) ) {
					throw new Skip_Test( "Shop base country {$this->base_country} is not an EU VAT country" );
				}
				$vat = VAT_Number_Test::VALID_FORMATS[ $prefix ];
				$this->assert_checkout( $this->checkout( $vat, $this->base_country, $this->base_country ), false, false, $vat );

				return "$vat in {$this->base_country} shop: VAT charged";
			}
		);
	}

	/**
	 * Greek VAT numbers use EL while WooCommerce uses GR.
	 */
	private function test_greek_el_prefix_is_exempt() {
		$this->run_test(
			'Checkout: Greek EL prefix matches billing country GR',
			function () {
				if ( 'GR' === $this->base_country ) {
					throw new Skip_Test( 'Shop is based in Greece' );
				}
				$this->default_settings();
				$this->assert_checkout( $this->checkout( 'EL123456789', 'GR', 'GR' ), true, false, 'EL123456789 / GR' );

				return 'EL VAT with GR address: exempt';
			}
		);
	}

	/**
	 * VAT required but not entered: error, no exemption.
	 */
	private function test_required_vat_missing() {
		$this->run_test(
			'Checkout: required VAT missing gives an error',
			function () {
				$this->default_settings();
				$this->assert_checkout( $this->checkout( '', $this->foreign_country ), false, true, 'empty VAT' );

				return 'Error shown, no exemption';
			}
		);
	}

	/**
	 * VAT optional and not entered (B2C): no error, no exemption.
	 */
	private function test_optional_vat_missing() {
		$this->run_test(
			'Checkout: optional VAT missing (B2C) is not exempt',
			function () {
				$this->default_settings();
				$this->set_options( array( 'eu_vat_guard_require_vat' => '0' ) );
				$this->assert_checkout( $this->checkout( '', $this->foreign_country ), false, false, 'empty VAT' );

				return 'No error, VAT charged';
			}
		);
	}

	/**
	 * Badly formatted VAT: error, no exemption.
	 */
	private function test_invalid_vat_not_exempt() {
		$this->run_test(
			'Checkout: invalid VAT number gives an error',
			function () {
				$this->default_settings();
				$c = $this->foreign_country;
				$this->assert_checkout( $this->checkout( $c . '123', $c, $c ), false, true, $c . '123' );

				return 'Error shown, no exemption';
			}
		);
	}

	/**
	 * Billing country differs from the VAT country: error, no exemption.
	 */
	private function test_billing_country_mismatch() {
		$this->run_test(
			'Checkout: billing country must match VAT country',
			function () {
				$this->default_settings();
				$other = 'FR' === $this->foreign_country ? 'IT' : 'FR';
				$this->assert_checkout( $this->checkout( $this->foreign_vat, $other, $this->foreign_country ), false, true, "billing $other" );

				return 'Error shown, no exemption';
			}
		);
	}

	/**
	 * Shipping country differs from the VAT country: error, no exemption.
	 */
	private function test_shipping_country_mismatch() {
		$this->run_test(
			'Checkout: shipping country must match VAT country',
			function () {
				$this->default_settings();
				$other = 'FR' === $this->foreign_country ? 'IT' : 'FR';
				$this->assert_checkout( $this->checkout( $this->foreign_vat, $this->foreign_country, $other ), false, true, "shipping $other" );

				return 'Error shown, no exemption';
			}
		);
	}

	/**
	 * Local pickup means the supply happens in the shop's country: VAT charged.
	 */
	private function test_local_pickup_not_exempt() {
		$this->run_test(
			'Checkout: local pickup is never exempt',
			function () {
				$this->default_settings();
				$c = $this->foreign_country;
				$this->assert_checkout( $this->checkout( $this->foreign_vat, $c, $c, array( 'local_pickup:3' ) ), false, false, 'local_pickup:3' );
				$this->assert_checkout( $this->checkout( $this->foreign_vat, $c, $c, array( 'local_pickup' ) ), false, false, 'local_pickup' );

				return 'VAT charged for local pickup';
			}
		);
	}

	/**
	 * With exemption switched off, VAT is charged but bad numbers still error.
	 */
	private function test_exemption_disabled() {
		$this->run_test(
			'Checkout: exemption disabled in settings',
			function () {
				$this->default_settings();
				$this->set_options( array( 'eu_vat_guard_disable_exemption' => '1' ) );
				$c = $this->foreign_country;
				$this->assert_checkout( $this->checkout( $this->foreign_vat, $c, $c ), false, false, 'valid VAT' );
				$this->assert_checkout( $this->checkout( $c . '123', $c, $c ), false, true, 'invalid VAT' );

				return 'No exemption; invalid numbers still rejected';
			}
		);
	}

	/**
	 * Build an unsaved order.
	 *
	 * @param string $billing  Billing country.
	 * @param string $shipping Shipping country.
	 * @param string $method   Shipping method ID, or '' for none.
	 * @return \WC_Order
	 */
	private function make_order( $billing, $shipping, $method = 'flat_rate' ) {
		$order = new \WC_Order();
		$order->set_billing_country( $billing );
		$order->set_shipping_country( $shipping );
		if ( '' !== $method ) {
			$item = new \WC_Order_Item_Shipping();
			$item->set_method_id( $method );
			$order->add_item( $item );
		}

		return $order;
	}

	/**
	 * Order-level eligibility (used when editing orders in the admin).
	 */
	private function test_order_eligibility() {
		$this->run_test(
			'Order: exemption eligibility rules',
			function () {
				$this->set_options( array( 'eu_vat_guard_disable_exemption' => '0' ) );
				$c     = $this->foreign_country;
				$vat   = $this->foreign_vat;
				$other = 'FR' === $c ? 'IT' : 'FR';

				$this->assert_same( true, VAT_Guard_Helper::is_order_eligible_for_vat_exemption( $this->make_order( $c, $c ), $vat ), 'cross-border' );
				$this->assert_same( true, VAT_Guard_Helper::is_order_eligible_for_vat_exemption( $this->make_order( $c, '' ), $vat ), 'no shipping country' );
				$this->assert_same( false, VAT_Guard_Helper::is_order_eligible_for_vat_exemption( $this->make_order( $c, $c ), '' ), 'no VAT number' );
				$this->assert_same( false, VAT_Guard_Helper::is_order_eligible_for_vat_exemption( $this->make_order( $other, $c ), $vat ), 'billing mismatch' );
				$this->assert_same( false, VAT_Guard_Helper::is_order_eligible_for_vat_exemption( $this->make_order( $c, $other ), $vat ), 'shipping mismatch' );
				$this->assert_same( false, VAT_Guard_Helper::is_order_eligible_for_vat_exemption( $this->make_order( $c, $c, 'local_pickup' ), $vat ), 'local pickup' );

				$prefix = 'GR' === $this->base_country ? 'EL' : $this->base_country;
				if ( isset( VAT_Number_Test::VALID_FORMATS[ $prefix ] ) ) {
					$b = $this->base_country;
					$this->assert_same( false, VAT_Guard_Helper::is_order_eligible_for_vat_exemption( $this->make_order( $b, $b ), VAT_Number_Test::VALID_FORMATS[ $prefix ] ), 'domestic' );
				}

				$this->set_options( array( EU_VAT_GUARD_OPTION_DISABLE_EXEMPTION => '1' ) );
				$this->assert_same( false, VAT_Guard_Helper::is_order_eligible_for_vat_exemption( $this->make_order( $c, $c ), $vat ), 'exemption disabled' );

				return 'Cross-border eligible; mismatch, pickup, domestic, disabled not';
			}
		);
	}

	/**
	 * VAT number is read from classic checkout meta, falling back to block checkout meta.
	 */
	private function test_order_vat_number_lookup() {
		$this->run_test(
			'Order: VAT number from classic or block checkout meta',
			function () {
				$order = new \WC_Order();
				$this->assert_same( '', VAT_Guard_Helper::get_order_vat_number( $order ), 'no meta' );

				$order->update_meta_data( EU_VAT_GUARD_META_BLOCK_VAT, 'NL123456789B01' );
				$this->assert_same( 'NL123456789B01', VAT_Guard_Helper::get_order_vat_number( $order ), 'block meta only' );

				$order->update_meta_data( EU_VAT_GUARD_META_ORDER_VAT, 'DE123456789' );
				$this->assert_same( 'DE123456789', VAT_Guard_Helper::get_order_vat_number( $order ), 'classic meta wins' );

				return 'Classic meta preferred, block meta as fallback';
			}
		);
	}

	/**
	 * The stored exemption decision overrides WooCommerce's order flag.
	 */
	private function test_order_exempt_status_override() {
		$this->run_test(
			'Order: stored exemption overrides WooCommerce flag',
			function () {
				$this->set_options( array( 'eu_vat_guard_disable_exemption' => '0' ) );
				$guard = VAT_Guard::instance();

				$order = new \WC_Order();
				$this->assert_same( true, $guard->override_order_vat_exempt_status( true, $order ), 'no decision stored, passes through true' );
				$this->assert_same( false, $guard->override_order_vat_exempt_status( false, $order ), 'no decision stored, passes through false' );

				$order->update_meta_data( EU_VAT_GUARD_META_ORDER_EXEMPT, 'yes' );
				$this->assert_same( false, $guard->override_order_vat_exempt_status( false, $order ), "'yes' without VAT number" );

				$order->update_meta_data( EU_VAT_GUARD_META_ORDER_VAT, $this->foreign_vat );
				$this->assert_same( true, $guard->override_order_vat_exempt_status( false, $order ), "'yes' with VAT number" );

				$order->update_meta_data( EU_VAT_GUARD_META_ORDER_EXEMPT, 'no' );
				$this->assert_same( false, $guard->override_order_vat_exempt_status( true, $order ), "'no'" );

				$this->set_options( array( 'eu_vat_guard_disable_exemption' => '1' ) );
				$order->update_meta_data( EU_VAT_GUARD_META_ORDER_EXEMPT, 'yes' );
				$this->assert_same( false, $guard->override_order_vat_exempt_status( false, $order ), 'exemption disabled' );

				return 'yes/no respected; ignored when exemption disabled';
			}
		);
	}
}
