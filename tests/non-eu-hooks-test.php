<?php
/**
 * Extension hook tests for EU VAT Guard
 *
 * Covers the hooks Pro uses for non-EU destinations: the number-type registry
 * (eu_vat_guard_vat_number_types), country sets per number, the exemption
 * decision filter (also without a VAT number), and the legal basis stored on
 * orders with its notes.
 *
 * Every filter added here is removed at the end of its test. Orders are
 * created and permanently deleted; one test creates and deletes a user.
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
 * Non-EU Hooks Test Class
 */
class Non_EU_Hooks_Test extends Test_Case {

	/**
	 * Filters added by the running test: list of [hook, callback, priority].
	 *
	 * @var array
	 */
	private $filters = array();

	/**
	 * Numbers the fake validators received.
	 *
	 * @var string[]
	 */
	private $validated = array();

	/**
	 * Run all tests
	 *
	 * @return array Test results
	 */
	public function run_all_tests() {
		$this->results = array();

		if ( in_array( wc_get_base_location()['country'], array( 'NO', 'CH', 'LI' ), true ) ) {
			$this->add_result( 'Non-EU hooks', true, 'SKIPPED: shop is based in NO/CH/LI', true );
			return $this->results;
		}

		// Number types.
		$this->test_no_types_registered();
		$this->test_registered_type_validates();
		$this->test_type_error_messages();
		$this->test_eu_prefix_not_overridable();
		$this->test_country_sets();
		$this->test_country_map_filter();

		// Checkout decision.
		$this->test_che_number_billing_countries();
		$this->test_decision_filter_without_vat();
		$this->test_hidden_consumer_vat();
		$this->test_block_cart_updates();
		$this->test_decision_filter_not_run();
		$this->test_order_eligibility_filter();

		// Orders.
		$this->test_exempt_order_without_vat();
		$this->test_eu_order_basis();
		$this->test_account_vat_kept();
		$this->test_order_exemption_override();

		return $this->results;
	}

	private function test_hidden_consumer_vat() {
		$this->run_hook_test(
			'Private Classic buyer still receives a consumer decision',
			function () {
				$this->set_options( array( 'eu_vat_guard_hide_vat_without_company' => '1', 'eu_vat_guard_require_vat' => '1' ) );
				$seen = null;
				$this->filter( 'eu_vat_guard_exemption_decision', static function ( $result, $context ) use ( &$seen ) {
					$seen = $context['vat_number'];
					return true;
				}, 2 );
				$previous = WC()->session ? WC()->session->get( EU_VAT_GUARD_META_ORDER_VAT ) : null;
				$exempt   = WC()->customer && WC()->customer->get_is_vat_exempt();
				try {
					$guard = clone VAT_Guard::instance();
					$data  = $guard->prepare_checkout_vat_exemption(
						array( 'billing_country' => 'NO', 'billing_company' => '', EU_VAT_GUARD_META_ORDER_VAT => 'NO123456789' )
					);
					$this->assert_same( '', $seen, 'consumer decision with stale number removed' );
					$this->assert_same( '', $data[ EU_VAT_GUARD_META_ORDER_VAT ], 'posted number cleared' );
				} finally {
					if ( WC()->session ) {
						WC()->session->set( EU_VAT_GUARD_META_ORDER_VAT, $previous );
					}
					if ( WC()->customer ) {
						WC()->customer->set_is_vat_exempt( $exempt );
					}
				}
				return 'Conditional field preserves consumer decisions';
			}
		);
	}

	private function test_block_cart_updates() {
		$this->run_hook_test(
			'Block guest VAT restoration and cart recalculation',
			function () {
				if ( ! class_exists( '\\Stormlabs\\EUVATGuard\\VAT_Guard_Block_Integration' ) ) {
					throw new Skip_Test( 'Blocks disabled' );
				}
				$old = array( WC()->session, WC()->customer, WC()->cart );
				try {
					WC()->session  = new \WC_Session_Handler();
					WC()->customer = new \WC_Customer();
					WC()->customer->set_billing_country( 'NO' );
					WC()->cart = new class extends \WC_Cart {
						public function __construct() {}
						public function is_empty() { return false; }
						public function get_cart() { return array(); }
					};
					$block = new \Stormlabs\EUVATGuard\VAT_Guard_Block_Integration( VAT_Guard::instance() );
					WC()->customer->set_is_vat_exempt( true );
					$block->refresh_cart_exemption( WC()->cart );
					$this->assert_same( true, WC()->customer->get_is_vat_exempt(), 'unrelated cart unchanged' );
					$remove = true;
					$this->filter( 'eu_vat_guard_exemption_decision', static function () use ( &$remove ) {
						return $remove;
					} );
					foreach ( array( 'NO123456789', '' ) as $number ) {
						WC()->session->set( EU_VAT_GUARD_META_ORDER_VAT, $number );
						$this->assert_same( $number, $block->preload_vat_field( null, 'other', WC()->customer ), 'session default' );
					}
					foreach ( array( true, false ) as $remove ) {
						$block->refresh_cart_exemption( WC()->cart );
						$this->assert_same( $remove, WC()->customer->get_is_vat_exempt(), 'updated cart' );
					}
					$request = new \WP_REST_Request( 'POST', '/wc/store/v1/checkout' );
					$this->set_options( array( 'eu_vat_guard_require_company' => '1' ) );
					try {
						$block->handle_checkout_customer_update_store_api( WC()->customer, $request );
						throw new \Exception( 'Missing company accepted' );
					} catch ( \Automattic\WooCommerce\StoreApi\Exceptions\RouteException $error ) {
						$this->assert_same( 'eu_vat_guard_company_required', $error->getErrorCode(), 'missing company' );
					}
					$this->set_options( array( 'eu_vat_guard_require_company' => '0' ) );
					$block->handle_checkout_customer_update_store_api( WC()->customer, $request );
				} finally {
					list( WC()->session, WC()->customer, WC()->cart ) = $old;
				}
				return 'Restores guest edits, clears and re-evaluates exemption';
			}
		);
	}

	/**
	 * Run a test and remove its filters afterwards.
	 *
	 * @param string   $test_name Test name.
	 * @param callable $test      Test body.
	 */
	private function run_hook_test( $test_name, callable $test ) {
		$this->run_test(
			$test_name,
			function () use ( $test ) {
				$this->validated = array();
				$this->set_options(
					array(
						'eu_vat_guard_require_vies'      => '0',
						'eu_vat_guard_require_vat'       => '0',
						'eu_vat_guard_disable_exemption' => '0',
						'eu_vat_guard_pro_non_eu_no_enabled' => '0',
					)
				);
				try {
					return $test();
				} finally {
					foreach ( $this->filters as $filter ) {
						remove_filter( $filter[0], $filter[1], $filter[2] );
					}
					$this->filters = array();
				}
			}
		);
	}

	/**
	 * Add a filter that is removed when the test ends.
	 *
	 * @param string   $hook          Hook name.
	 * @param callable $callback      Callback.
	 * @param int      $accepted_args Number of arguments.
	 */
	private function filter( $hook, $callback, $accepted_args = 1 ) {
		add_filter( $hook, $callback, 10, $accepted_args );
		$this->filters[] = array( $hook, $callback, 10 );
	}

	/**
	 * Register fake NO and CHE number types.
	 *
	 * NO123456789 is valid, NO000000000 returns a WP_Error, anything else false.
	 * CHE numbers are valid and belong to CH and LI.
	 */
	private function register_types() {
		$this->filter(
			'eu_vat_guard_vat_number_types',
			function ( $types ) {
				$types['NO']  = array(
					'countries' => array( 'NO' ),
					'validate'  => function ( $vat ) {
						$this->validated[] = $vat;
						if ( 'NO000000000' === $vat ) {
							return new \WP_Error( 'unknown', 'Not found in the register.' );
						}
						return 'NO123456789' === $vat;
					},
				);
				$types['CHE'] = array(
					'countries' => array( 'ch', 'li' ),
					'validate'  => function ( $vat ) {
						$this->validated[] = $vat;
						return true;
					},
				);
				return $types;
			}
		);
	}

	/**
	 * Run the checkout decision and return [exempt, errors].
	 *
	 * @param string     $vat              VAT number.
	 * @param string     $billing_country  Billing country.
	 * @param string     $shipping_country Shipping country.
	 * @param array      $shipping_methods Shipping methods.
	 * @param array|null $postcodes        Postcodes.
	 * @return array
	 */
	private function checkout( $vat, $billing_country, $shipping_country = '', $shipping_methods = array( 'flat_rate:1' ), $postcodes = null ) {
		$customer        = WC()->customer;
		$previous_exempt = $customer ? $customer->get_is_vat_exempt() : false;
		$errors          = array();
		try {
			$exempt = VAT_Guard::instance()->validate_and_set_vat_exemption( $vat, $billing_country, $shipping_country, $errors, $shipping_methods, $postcodes );
		} finally {
			if ( $customer ) {
				$customer->set_is_vat_exempt( $previous_exempt );
			}
		}

		return array( $exempt, $errors );
	}

	/**
	 * Without registered types, non-EU numbers are rejected with the EU message.
	 */
	private function test_no_types_registered() {
		$this->run_hook_test(
			'Number types: none registered',
			function () {
				$error = '';
				$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( 'NO123456789', $error ), 'NO number' );
				$this->assert_same( __( 'Please enter a valid EU VAT number.', 'eu-vat-guard-for-woocommerce' ), $error, 'error message' );
				$this->assert_same( '', VAT_Guard_Helper::get_vat_number_type( 'NO123456789' ), 'type' );
				$this->assert_same( 'NO', VAT_Guard_Helper::get_vat_prefix( 'NO 123 456 789' ), 'prefix' );

				return 'NO rejected, EU wording kept';
			}
		);
	}

	/**
	 * A registered type receives the normalised number and replaces the EU checks.
	 */
	private function test_registered_type_validates() {
		$this->run_hook_test(
			'Number types: registered validator decides',
			function () {
				$this->register_types();
				$this->set_options( array( 'eu_vat_guard_require_vies' => '1' ) );
				$this->assert_same( true, VAT_Guard_Helper::is_valid_eu_vat_number( 'no 123.456-789' ), 'NO valid number' );
				$this->assert_same( array( 'NO123456789' ), $this->validated, 'number passed to validator' );
				$this->assert_same( 'NO', VAT_Guard_Helper::get_vat_number_type( 'no123456789' ), 'type' );

				return 'Validator called with NO123456789, VIES skipped';
			}
		);
	}

	/**
	 * Validator errors reach the customer; the generic text mentions business numbers.
	 */
	private function test_type_error_messages() {
		$this->run_hook_test(
			'Number types: error messages',
			function () {
				$this->register_types();
				$error = '';
				$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( 'NO000000000', $error ), 'unknown NO number' );
				$this->assert_same( 'Not found in the register.', $error, 'WP_Error message' );
				$error = '';
				$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( 'NO111111111', $error ), 'invalid NO number' );
				$this->assert_same( __( 'Please enter a valid VAT or business number.', 'eu-vat-guard-for-woocommerce' ), $error, 'generic message' );
				$error = '';
				$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( 'US123456789', $error ), 'unregistered prefix' );
				$this->assert_same( __( 'Please enter a valid VAT or business number.', 'eu-vat-guard-for-woocommerce' ), $error, 'unknown prefix message' );

				return 'WP_Error text shown; generic text names business numbers';
			}
		);
	}

	/**
	 * EU prefixes keep the EU format check and VIES.
	 */
	private function test_eu_prefix_not_overridable() {
		$this->run_hook_test(
			'Number types: EU prefixes cannot be overridden',
			function () {
				$this->filter(
					'eu_vat_guard_vat_number_types',
					static function ( $types ) {
						$types['DE'] = array(
							'countries' => array( 'DE' ),
							'validate'  => '__return_true',
						);
						return $types;
					}
				);
				$this->assert_same( array(), VAT_Guard_Helper::get_vat_number_types(), 'registered types' );
				$this->assert_same( false, VAT_Guard_Helper::is_valid_eu_vat_number( 'DE12' ), 'malformed DE number' );

				return 'DE entry ignored';
			}
		);
	}

	/**
	 * Numbers map to a set of WooCommerce countries.
	 */
	private function test_country_sets() {
		$this->run_hook_test(
			'Number types: country sets',
			function () {
				$this->register_types();
				$this->assert_same( array( 'CH', 'LI' ), VAT_Guard_Helper::get_vat_woocommerce_countries( 'CHE-123.456.789' ), 'CHE countries' );
				$this->assert_same( 'CHE', VAT_Guard_Helper::get_vat_prefix( 'CHE123456789' ), 'CHE prefix' );
				$this->assert_same( 'CH', VAT_Guard_Helper::get_vat_woocommerce_country( 'CHE123456789' ), 'CHE first country' );
				$this->assert_same( array( 'GR' ), VAT_Guard_Helper::get_vat_woocommerce_countries( 'EL123456789' ), 'EL countries' );
				$this->assert_same( array( 'GB' ), VAT_Guard_Helper::get_vat_woocommerce_countries( 'XI123456789' ), 'XI countries' );

				return 'CHE → CH, LI; EL → GR; XI → GB';
			}
		);
	}

	/**
	 * The prefix map can be extended.
	 */
	private function test_country_map_filter() {
		$this->run_hook_test(
			'Number types: country map filter',
			function () {
				$this->filter(
					'eu_vat_guard_vat_country_map',
					static function ( $map ) {
						$map['QQ'] = 'NO';
						return $map;
					}
				);
				$this->assert_same( 'NO', VAT_Guard_Helper::vat_country_to_woocommerce_country( 'qq' ), 'mapped prefix' );
				$this->assert_same( 'GR', VAT_Guard_Helper::vat_country_to_woocommerce_country( 'EL' ), 'default entry kept' );

				return 'QQ → NO, EL → GR';
			}
		);
	}

	/**
	 * CHE numbers accept Liechtenstein billing and reject other countries.
	 */
	private function test_che_number_billing_countries() {
		$this->run_hook_test(
			'Checkout: CHE number with LI billing',
			function () {
				$this->register_types();
				list( $exempt, $errors ) = $this->checkout( 'CHE123456789', 'LI', 'LI' );
				$this->assert_same( array(), $errors, 'LI errors' );
				$this->assert_same( true, $exempt, 'LI exemption' );

				list( $exempt, $errors ) = $this->checkout( 'CHE123456789', 'DE', 'DE' );
				$this->assert_same( false, $exempt, 'DE exemption' );
				$this->assert_same( array( __( 'The billing country must match the country of the VAT number.', 'eu-vat-guard-for-woocommerce' ) ), $errors, 'DE errors' );

				return 'LI accepted, DE rejected';
			}
		);
	}

	/**
	 * The decision filter runs without a VAT number and can exempt.
	 */
	private function test_decision_filter_without_vat() {
		$this->run_hook_test(
			'Checkout: decision filter without VAT number',
			function () {
				$seen = array();
				$this->filter(
					'eu_vat_guard_exemption_decision',
					static function ( $is_exempt, $context ) use ( &$seen ) {
						$seen[] = array( $is_exempt, $context );
						return 'NO' === $context['destination_country'];
					},
					2
				);
				list( $exempt, $errors ) = $this->checkout(
					'',
					'NO',
					'',
					array( 'flat_rate:1' ),
					array(
						'billing'  => '0150',
						'shipping' => '',
					)
				);
				$this->assert_same( array(), $errors, 'errors' );
				$this->assert_same( true, $exempt, 'exemption' );
				$this->assert_same( 1, count( $seen ), 'filter calls' );
				$this->assert_same( false, $seen[0][0], 'default decision' );
				$this->assert_same( '', $seen[0][1]['vat_number'], 'context vat_number' );
				$this->assert_same( 'NO', $seen[0][1]['destination_country'], 'context destination_country' );
				$this->assert_same( '0150', $seen[0][1]['destination_postcode'], 'billing postcode used without shipping country' );

				$seen = array();
				$this->checkout(
					'',
					'NO',
					'GB',
					array( 'flat_rate:1' ),
					array(
						'billing'  => '0150',
						'shipping' => 'bt1 1aa',
					)
				);
				$this->assert_same( 'GB', $seen[0][1]['destination_country'], 'shipping country is the destination' );
				$this->assert_same( 'BT1 1AA', $seen[0][1]['destination_postcode'], 'shipping postcode, uppercased' );

				return 'Consumer to NO exempted by the filter';
			}
		);
	}

	/**
	 * The decision filter does not run on errors, local pickup or disabled exemption.
	 */
	private function test_decision_filter_not_run() {
		$this->run_hook_test(
			'Checkout: decision filter skipped on errors and pickup',
			function () {
				$calls = 0;
				$this->filter(
					'eu_vat_guard_exemption_decision',
					static function () use ( &$calls ) {
						++$calls;
						return true;
					}
				);

				list( $exempt ) = $this->checkout( 'DE12', 'DE', 'DE' );
				$this->assert_same( false, $exempt, 'invalid number' );
				list( $exempt ) = $this->checkout( '', 'NO', 'NO', array( 'local_pickup:3' ) );
				$this->assert_same( false, $exempt, 'local pickup' );
				$this->set_options( array( 'eu_vat_guard_require_vat' => '1' ) );
				list( $exempt ) = $this->checkout( '', 'NO', 'NO' );
				$this->assert_same( false, $exempt, 'required number missing' );
				$this->set_options( array( 'eu_vat_guard_disable_exemption' => '1' ) );
				list( $exempt ) = $this->checkout( '', 'NO', 'NO' );
				$this->assert_same( false, $exempt, 'exemption disabled' );
				$this->assert_same( 0, $calls, 'filter calls' );

				return 'Filter not consulted in any of the 4 cases';
			}
		);
	}

	/**
	 * Order eligibility (admin edit) uses the same filter, with the order.
	 */
	private function test_order_eligibility_filter() {
		$this->run_hook_test(
			'Order eligibility: decision filter',
			function () {
				$seen = array();
				$this->filter(
					'eu_vat_guard_exemption_decision',
					static function ( $is_exempt, $context ) use ( &$seen ) {
						$seen = $context;
						return true;
					},
					2
				);
				$order = new \WC_Order();
				$order->set_billing_country( 'NO' );
				$order->set_billing_postcode( '0150' );
				$this->assert_same( true, VAT_Guard_Helper::is_order_eligible_for_vat_exemption( $order, '' ), 'eligible' );
				$this->assert_same( 'NO', $seen['destination_country'], 'destination' );
				$this->assert_same( '0150', $seen['destination_postcode'], 'postcode' );
				$this->assert_true( $order === $seen['order'], 'context order' );

				return 'Order without VAT number exempted by the filter';
			}
		);
	}

	/**
	 * Create an order to NO and run the classic checkout save on it.
	 *
	 * @param string $vat       Posted VAT number.
	 * @param bool   $is_exempt Customer exemption decided at checkout.
	 * @param array  $fired     Receives exemption hook arguments.
	 * @param int    $user_id   Customer ID for the order.
	 * @param string $country   Billing and shipping country.
	 * @return \WC_Order
	 * @throws Skip_Test When no customer object exists.
	 * @throws \Exception When the order cannot be created.
	 */
	private function save_order( $vat, $is_exempt, &$fired, $user_id = 0, $country = 'NO' ) {
		$customer = WC()->customer;
		if ( ! $customer ) {
			throw new Skip_Test( 'No WooCommerce customer object in this context' );
		}
		$order = wc_create_order( array( 'customer_id' => $user_id ) );
		if ( is_wp_error( $order ) || ! $order ) {
			throw new \Exception( 'Failed to create test order' );
		}
		$order->set_billing_country( $country );
		$order->set_shipping_country( $country );
		$order->save();

		$fired    = array();
		$listener = static function ( $order_id, $data ) use ( &$fired ) {
			$fired = $data;
		};
		add_action( 'eu_vat_guard_vat_exemption_applied', $listener, 10, 2 );
		$previous_exempt = $customer->get_is_vat_exempt();
		$previous_post   = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- test setup.
		try {
			$customer->set_is_vat_exempt( $is_exempt );
			$_POST[ EU_VAT_GUARD_META_ORDER_VAT ] = $vat;
			VAT_Guard::instance()->save_checkout_vat_field( $order->get_id() );
		} finally {
			$_POST = $previous_post;
			$customer->set_is_vat_exempt( $previous_exempt );
			remove_action( 'eu_vat_guard_vat_exemption_applied', $listener, 10 );
		}

		return wc_get_order( $order->get_id() );
	}

	/**
	 * A consumer exemption is stored with its basis and note.
	 */
	private function test_exempt_order_without_vat() {
		$this->run_hook_test(
			'Order storage: exemption without VAT number',
			function () {
				$fired = array();
				$order = $this->save_order( '', true, $fired );
				try {
					$this->assert_same( 'yes', $order->get_meta( EU_VAT_GUARD_META_ORDER_EXEMPT ), 'stored exemption' );
					$this->assert_same( 'exempt', VAT_Guard_Helper::get_order_vat_basis( $order ), 'default basis' );
					$this->assert_same( true, VAT_Guard_Helper::is_order_exempt_by_plugin( $order ), 'exempt by plugin' );
					$this->assert_same( '', $fired['vat_number'] ?? null, 'hook VAT number' );
					$this->assert_same( 'exempt', $fired['vat_basis'] ?? null, 'hook basis' );
					$this->assert_same( VAT_Guard_Helper::get_exemption_message(), VAT_Guard_Helper::get_order_exemption_message( $order ), 'message without note' );
				} finally {
					$order->delete( true );
				}

				$this->filter(
					'eu_vat_guard_order_vat_basis',
					static function ( $basis, $order, $is_exempt ) {
						return $is_exempt && 'NO' === $order->get_shipping_country() ? 'export' : $basis;
					},
					3
				);
				$this->filter(
					'eu_vat_guard_vat_basis_notes',
					static function ( $notes ) {
						$notes['export'] = 'Export — VAT exempt';
						return $notes;
					}
				);
				$order = $this->save_order( '', true, $fired );
				try {
					$this->assert_same( 'export', VAT_Guard_Helper::get_order_vat_basis( $order ), 'filtered basis' );
					$this->assert_same( 'export', $fired['vat_basis'] ?? null, 'hook basis' );
					$this->assert_same( 'Export — VAT exempt', VAT_Guard_Helper::get_order_exemption_message( $order ), 'basis note' );
				} finally {
					$order->delete( true );
				}

				return "Stored with basis 'exempt', or 'export' with its note";
			}
		);
	}

	/**
	 * EU orders get the reverse-charge basis and keep the configured message.
	 */
	private function test_eu_order_basis() {
		$this->run_hook_test(
			'Order storage: EU exemption basis',
			function () {
				$country = 'DE' === wc_get_base_location()['country'] ? 'NL' : 'DE';
				$vat     = VAT_Number_Test::VALID_FORMATS[ $country ];
				$fired   = array();
				$order   = $this->save_order( $vat, true, $fired, 0, $country );
				try {
					$this->assert_same( 'eu_reverse_charge', VAT_Guard_Helper::get_order_vat_basis( $order ), 'basis' );
					$this->assert_same( VAT_Guard_Helper::get_exemption_message(), VAT_Guard_Helper::get_order_exemption_message( $order ), 'message' );
				} finally {
					$order->delete( true );
				}

				$order = $this->save_order( $vat, false, $fired, 0, $country );
				try {
					$this->assert_same( '', VAT_Guard_Helper::get_order_vat_basis( $order ), 'basis when not exempt' );
				} finally {
					$order->delete( true );
				}

				return "eu_reverse_charge when exempt, none otherwise";
			}
		);
	}

	/**
	 * An exemption without a number keeps the customer's saved VAT number.
	 */
	private function test_account_vat_kept() {
		$this->run_hook_test(
			'Order storage: account VAT number kept',
			function () {
				$user_id = wp_insert_user(
					array(
						'user_login' => 'eu_vat_guard_test_' . wp_generate_password( 8, false ),
						'user_pass'  => wp_generate_password(),
						'role'       => 'customer',
					)
				);
				if ( is_wp_error( $user_id ) ) {
					throw new \Exception( 'Failed to create test user' );
				}
				$order = false;
				try {
					update_user_meta( $user_id, EU_VAT_GUARD_META_VAT_NUMBER, 'DE123456789' );
					$fired = array();
					$order = $this->save_order( '', true, $fired, $user_id );
					$this->assert_same( 'DE123456789', get_user_meta( $user_id, EU_VAT_GUARD_META_VAT_NUMBER, true ), 'account VAT number' );
				} finally {
					if ( $order ) {
						$order->delete( true );
					}
					require_once ABSPATH . 'wp-admin/includes/user.php';
					wp_delete_user( $user_id );
				}

				return 'Saved VAT number untouched';
			}
		);
	}

	/**
	 * WooCommerce's order exemption follows the stored basis when there is no number.
	 */
	private function test_order_exemption_override() {
		$this->run_hook_test(
			'Order exemption: basis without VAT number',
			function () {
				$order = new \WC_Order();
				$order->update_meta_data( EU_VAT_GUARD_META_ORDER_EXEMPT, 'yes' );
				$this->assert_same( false, VAT_Guard::instance()->override_order_vat_exempt_status( false, $order ), 'without basis' );
				$order->update_meta_data( VAT_Guard_Helper::META_ORDER_VAT_BASIS, 'export' );
				$this->assert_same( true, VAT_Guard::instance()->override_order_vat_exempt_status( false, $order ), 'with basis' );

				return "'yes' counts once a basis is recorded";
			}
		);
	}
}
