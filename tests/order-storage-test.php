<?php
/**
 * Order storage tests for EU VAT Guard
 *
 * Covers VAT_Guard::save_checkout_vat_field(): the VAT number and the
 * exemption decision stored on the order, and the hooks the Pro plugin
 * listens to. Creates real orders and deletes them afterwards.
 *
 * @package Stormlabs\EUVATGuard
 */

namespace Stormlabs\EUVATGuard\Tests;

use Stormlabs\EUVATGuard\VAT_Guard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Order Storage Test Class
 */
class Order_Storage_Test extends Test_Case {

	/**
	 * Run all order storage tests
	 *
	 * @return array Test results
	 */
	public function run_all_tests() {
		$this->results = array();

		$this->test_exempt_order_saved();
		$this->test_non_exempt_order_saved();
		$this->test_order_without_vat_untouched();

		return $this->results;
	}

	/**
	 * Create an order, run save_checkout_vat_field() on it and return the reloaded order.
	 *
	 * The VAT number is passed the way classic checkout does when no earlier
	 * validation result is cached: through $_POST. The order is deleted by
	 * the caller via delete_order().
	 *
	 * @param string $vat             VAT number posted at checkout.
	 * @param bool   $customer_exempt Customer exemption decided at checkout.
	 * @param array  $fired           Receives the hooks fired: hook name => args.
	 * @return \WC_Order
	 * @throws \Exception When the order cannot be created.
	 */
	private function save_order( $vat, $customer_exempt, &$fired ) {
		$country = 'DE' === wc_get_base_location()['country'] ? 'NL' : 'DE';
		$order   = wc_create_order();
		if ( is_wp_error( $order ) || ! $order ) {
			throw new \Exception( 'Failed to create test order' );
		}
		$order->set_billing_country( $country );
		$order->set_shipping_country( $country );
		$order->save();

		$fired    = array();
		$listener = static function ( ...$args ) use ( &$fired ) {
			$fired[ current_action() ] = $args;
		};
		add_action( 'eu_vat_guard_vat_exemption_applied', $listener, 10, 2 );
		add_action( 'eu_vat_guard_customer_vat_updated', $listener, 10, 2 );

		$customer        = WC()->customer;
		$previous_exempt = $customer ? $customer->get_is_vat_exempt() : false;
		$previous_post   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- test setup.

		try {
			if ( $customer ) {
				$customer->set_is_vat_exempt( $customer_exempt );
			}
			$_POST[ EU_VAT_GUARD_META_ORDER_VAT ] = $vat;

			VAT_Guard::instance()->save_checkout_vat_field( $order->get_id() );
		} finally {
			$_POST = $previous_post;
			if ( $customer ) {
				$customer->set_is_vat_exempt( $previous_exempt );
			}
			remove_action( 'eu_vat_guard_vat_exemption_applied', $listener, 10 );
			remove_action( 'eu_vat_guard_customer_vat_updated', $listener, 10 );
		}

		return wc_get_order( $order->get_id() );
	}

	/**
	 * Permanently delete a test order.
	 *
	 * @param \WC_Order|false $order Order.
	 */
	private function delete_order( $order ) {
		if ( $order ) {
			$order->delete( true );
		}
	}

	/**
	 * Exempt checkout: VAT number and 'yes' stored, Pro notified.
	 */
	private function test_exempt_order_saved() {
		$this->run_test(
			'Order storage: exempt order',
			function () {
				if ( ! WC()->customer ) {
					throw new Skip_Test( 'No WooCommerce customer object in this context' );
				}
				$fired = array();
				$order = $this->save_order( 'DE123456789', true, $fired );
				try {
					$this->assert_same( 'DE123456789', $order->get_meta( EU_VAT_GUARD_META_ORDER_VAT ), 'stored VAT number' );
					$this->assert_same( 'yes', $order->get_meta( EU_VAT_GUARD_META_ORDER_EXEMPT ), 'stored exemption' );
					$this->assert_same( 'yes', $order->get_meta( 'billing_is_vat_exempt' ), 'WooCommerce exemption meta' );
					$this->assert_true( isset( $fired['eu_vat_guard_vat_exemption_applied'] ), 'eu_vat_guard_vat_exemption_applied not fired' );
					$this->assert_same( $order->get_id(), $fired['eu_vat_guard_vat_exemption_applied'][0], 'hook order ID' );
					$this->assert_same( 'DE123456789', $fired['eu_vat_guard_vat_exemption_applied'][1]['vat_number'], 'hook VAT number' );
				} finally {
					$this->delete_order( $order );
				}

				return 'VAT number + exemption stored, Pro hook fired';
			}
		);
	}

	/**
	 * Non-exempt checkout with a VAT number: 'no' stored, Pro not notified.
	 */
	private function test_non_exempt_order_saved() {
		$this->run_test(
			'Order storage: non-exempt order with VAT number',
			function () {
				$fired = array();
				$order = $this->save_order( 'DE123456789', false, $fired );
				try {
					$this->assert_same( 'DE123456789', $order->get_meta( EU_VAT_GUARD_META_ORDER_VAT ), 'stored VAT number' );
					$this->assert_same( 'no', $order->get_meta( EU_VAT_GUARD_META_ORDER_EXEMPT ), 'stored exemption' );
					$this->assert_true( ! isset( $fired['eu_vat_guard_vat_exemption_applied'] ), 'exemption hook fired for a non-exempt order' );
				} finally {
					$this->delete_order( $order );
				}

				return "VAT number stored with exemption 'no'";
			}
		);
	}

	/**
	 * Checkout without a VAT number leaves the order alone.
	 */
	private function test_order_without_vat_untouched() {
		$this->run_test(
			'Order storage: order without VAT number',
			function () {
				$fired = array();
				$order = $this->save_order( '', false, $fired );
				try {
					$this->assert_same( '', $order->get_meta( EU_VAT_GUARD_META_ORDER_VAT ), 'stored VAT number' );
					$this->assert_same( '', $order->get_meta( EU_VAT_GUARD_META_ORDER_EXEMPT ), 'stored exemption' );
					$this->assert_same( array(), $fired, 'hooks fired' );
				} finally {
					$this->delete_order( $order );
				}

				return 'No VAT meta stored';
			}
		);
	}
}
