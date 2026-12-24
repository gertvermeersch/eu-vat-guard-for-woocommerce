<?php
/**
 * Admin page tests.
 *
 * @package Stormlabs\EUVATGuard
 */

namespace Stormlabs\EUVATGuard\Tests;

use Stormlabs\EUVATGuard\VAT_Guard_Admin_UI;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once EU_VAT_GUARD_PLUGIN_DIR . 'includes/class-vat-guard-admin-ui.php';

/**
 * Covers the setup service offer on the plugin's admin pages.
 */
class Admin_Page_Test extends Test_Case {

	/**
	 * Run all tests.
	 *
	 * @return array
	 */
	public function run_all_tests() {
		$this->test_service_banner();

		return $this->results;
	}

	/**
	 * The offer links to the contact form and identifies its placement.
	 */
	private function test_service_banner() {
		$this->run_test(
			'Setup service offer links to the contact form',
			function () {
				ob_start();
				VAT_Guard_Admin_UI::service_banner( 'help' );
				$html = html_entity_decode( ob_get_clean() );

				$this->assert_same( true, str_contains( $html, 'href="https://stormlabs.be/contact/?' ), 'contact form link' );
				$this->assert_same( true, str_contains( $html, 'utm_content=help' ), 'placement in link' );

				return 'Offer links to the contact form with its placement';
			}
		);
	}
}
