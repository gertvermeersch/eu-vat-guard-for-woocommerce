<?php 

namespace Stormlabs\EUVATGuard;

if (!defined('ABSPATH')) {
    exit;
}

class VAT_Guard_Helper
{
	/**
	 * VAT prefixes validated by this plugin: the EU member states, plus XI for
	 * Northern Ireland (goods trade under the Windsor Framework).
	 */
	const EU_VAT_PREFIXES = array( 'AT', 'BE', 'BG', 'CY', 'CZ', 'DE', 'DK', 'EE', 'EL', 'ES', 'FI', 'FR', 'HR', 'HU', 'IE', 'IT', 'LT', 'LU', 'LV', 'MT', 'NL', 'PL', 'PT', 'RO', 'SE', 'SI', 'SK', 'XI' );

	/**
	 * Order meta key holding the legal basis of the order's VAT treatment.
	 */
	const META_ORDER_VAT_BASIS = '_eu_vat_guard_order_vat_basis';

	/**
	 * Basis recorded for an exemption based on a valid EU VAT number.
	 */
	const BASIS_EU_REVERSE_CHARGE = 'eu_reverse_charge';

	/**
	 * Basis recorded for an exemption without a VAT number when no extension names one.
	 */
	const BASIS_EXEMPT = 'exempt';

	/**
	 * Remove separators and uppercase a VAT number, as entered by a customer.
	 *
	 * @param string $vat VAT or business number.
	 * @return string
	 */
	public static function normalize_vat_number( $vat ) {
		return strtoupper( str_replace( array( ' ', '-', '.' ), '', (string) $vat ) );
	}

	/**
	 * Get the additional (non-EU) number types registered by extensions.
	 *
	 * Filter `eu_vat_guard_vat_number_types` receives an array keyed by number
	 * prefix (e.g. 'NO', 'GB', 'CHE'). Each entry needs:
	 * - 'countries': WooCommerce country codes the number belongs to.
	 * - 'validate':  callable( string $vat ): true|\WP_Error, given the normalised
	 *                number. It replaces the EU format check and VIES entirely.
	 * EU prefixes cannot be overridden. Longer prefixes are matched first.
	 *
	 * @return array<string, array{countries: string[], validate: callable}>
	 */
	public static function get_vat_number_types() {
		$types = apply_filters( 'eu_vat_guard_vat_number_types', array() );
		$valid = array();
		foreach ( is_array( $types ) ? $types : array() as $prefix => $type ) {
			$prefix = strtoupper( (string) $prefix );
			if ( ! preg_match( '/^[A-Z]{2,3}$/', $prefix ) || in_array( $prefix, self::EU_VAT_PREFIXES, true ) ) {
				continue;
			}
			if ( ! is_array( $type ) || empty( $type['countries'] ) || ! isset( $type['validate'] ) || ! is_callable( $type['validate'] ) ) {
				continue;
			}
			$valid[ $prefix ] = array(
				'countries' => array_values( array_map( 'strtoupper', (array) $type['countries'] ) ),
				'validate'  => $type['validate'],
			);
		}
		uksort(
			$valid,
			static function ( $a, $b ) {
				return strlen( $b ) - strlen( $a );
			}
		);

		return $valid;
	}

	/**
	 * Get the registered non-EU number type a VAT number belongs to.
	 *
	 * @param string $vat VAT or business number.
	 * @return string Registered prefix, or '' for EU (and unknown) numbers.
	 */
	public static function get_vat_number_type( $vat ) {
		$vat = self::normalize_vat_number( $vat );
		foreach ( array_keys( self::get_vat_number_types() ) as $prefix ) {
			if ( 0 === strpos( $vat, $prefix ) ) {
				return $prefix;
			}
		}

		return '';
	}

	/**
	 * Get the country prefix of a VAT number: a registered type's prefix, or the first two letters.
	 *
	 * @param string $vat VAT or business number.
	 * @return string
	 */
	public static function get_vat_prefix( $vat ) {
		$type = self::get_vat_number_type( $vat );

		return '' !== $type ? $type : substr( self::normalize_vat_number( $vat ), 0, 2 );
	}

    /**
     * Convert a VAT country prefix to the matching WooCommerce country code.
     *
     * Greece uses EL as its EU VAT prefix, while WooCommerce stores Greece as GR.
     * Northern Ireland uses XI for EU goods trade, while WooCommerce stores it as GB.
     *
     * @param string $vat_country VAT country prefix.
     * @return string WooCommerce country code.
     */
    public static function vat_country_to_woocommerce_country($vat_country)
    {
        $vat_country = strtoupper($vat_country);
		$map = apply_filters(
			'eu_vat_guard_vat_country_map',
			array(
				'EL' => 'GR',
				'XI' => 'GB',
			)
		);

		return is_array( $map ) && isset( $map[ $vat_country ] ) ? (string) $map[ $vat_country ] : $vat_country;
    }

	/**
	 * Get all WooCommerce countries a VAT number belongs to.
	 *
	 * EU numbers belong to one country. A registered type may cover several,
	 * e.g. Swiss UIDs (CHE) are used by businesses in Switzerland and Liechtenstein.
	 *
	 * @param string $vat VAT or business number.
	 * @return string[]
	 */
	public static function get_vat_woocommerce_countries( $vat ) {
		$type = self::get_vat_number_type( $vat );
		if ( '' !== $type ) {
			return self::get_vat_number_types()[ $type ]['countries'];
		}

		return array( self::vat_country_to_woocommerce_country( substr( self::normalize_vat_number( $vat ), 0, 2 ) ) );
	}

    /**
     * Get the WooCommerce country code represented by a VAT number.
     *
     * For numbers covering several countries this is the first one; use
     * get_vat_woocommerce_countries() for country checks.
     *
     * @param string $vat VAT number.
     * @return string WooCommerce country code.
     */
    public static function get_vat_woocommerce_country($vat)
    {
		return self::get_vat_woocommerce_countries( $vat )[0];
    }

	/**
	 * Error shown for an invalid number: mentions business numbers once non-EU types are registered.
	 *
	 * @return string
	 */
	public static function get_invalid_vat_message() {
		if ( empty( self::get_vat_number_types() ) ) {
			return __( 'Please enter a valid EU VAT number.', 'eu-vat-guard-for-woocommerce' );
		}

		return __( 'Please enter a valid VAT or business number.', 'eu-vat-guard-for-woocommerce' );
	}

    /**
     * Validate EU VAT number structure and optionally VIES check
     * @param string $vat The VAT number (with country code)
     * @param bool $require_vies Whether to require VIES validation
     * @param array &$error_message If invalid, set to error message string
     * @return bool
     */
    public static function is_valid_eu_vat_number($vat, &$error_message = null)
    {
		$vat          = self::normalize_vat_number( $vat );
		$require_vies = get_option( 'eu_vat_guard_require_vies', 0 );

		// Registered non-EU number types replace the EU format check and VIES entirely.
		$type = self::get_vat_number_type( $vat );
		if ( '' !== $type ) {
			$result = call_user_func( self::get_vat_number_types()[ $type ]['validate'], $vat );
			if ( true === $result ) {
				return true;
			}
			$error_message = is_wp_error( $result ) && '' !== $result->get_error_message() ? $result->get_error_message() : self::get_invalid_vat_message();
			return false;
		}

		$country = substr( $vat, 0, 2 );
		if ( ! in_array( $country, self::EU_VAT_PREFIXES, true ) ) {
			$error_message = self::get_invalid_vat_message();
			return false;
		}
        // VAT number regex patterns for all EU countries
        $patterns = [
            'AT' => '/^ATU\d{8}$/',                  // Austria
			'BE' => '/^BE\d{9,10}$/',                  // Belgium - 9 legacy or 10 digits.
            'BG' => '/^BG\d{9,10}$/',                // Bulgaria - 9 or 10 digits
            'CY' => '/^CY\d{8}[A-Z]$/',              // Cyprus - 8 digits + 1 letter
            'CZ' => '/^CZ\d{8,10}$/',                // Czech Republic - 8, 9, or 10 digits
            'DE' => '/^DE\d{9}$/',                   // Germany - 9 digits
            'DK' => '/^DK\d{8}$/',                   // Denmark - 8 digits
            'EE' => '/^EE\d{9}$/',                   // Estonia - 9 digits
            'EL' => '/^EL\d{9}$/',                   // Greece - 9 digits
            'ES' => '/^ES[A-Z0-9]\d{7}[A-Z0-9]$/',  // Spain - letter/digit + 7 digits + letter/digit
            'FI' => '/^FI\d{8}$/',                   // Finland - 8 digits
            'FR' => '/^FR[A-HJ-NP-Z0-9]{2}\d{9}$/', // France - 2 chars + 9 digits
            'HR' => '/^HR\d{11}$/',                  // Croatia - 11 digits
            'HU' => '/^HU\d{8}$/',                   // Hungary - 8 digits
            'IE' => '/^IE(\d{7}[A-W]|\d[A-Z]\d{5}[A-W])[A-I]?$/', // Ireland - multiple formats
            'IT' => '/^IT\d{11}$/',                  // Italy - 11 digits
            'LT' => '/^LT(\d{9}|\d{12})$/',          // Lithuania - 9 or 12 digits
            'LU' => '/^LU\d{8}$/',                   // Luxembourg - 8 digits
            'LV' => '/^LV\d{11}$/',                  // Latvia - 11 digits
            'MT' => '/^MT\d{8}$/',                   // Malta - 8 digits
            'NL' => '/^NL\d{9}B\d{2}$/',             // Netherlands - 9 digits + B + 2 digits
            'PL' => '/^PL\d{10}$/',                  // Poland - 10 digits
            'PT' => '/^PT\d{9}$/',                   // Portugal - 9 digits
            'RO' => '/^RO\d{2,10}$/',                // Romania - 2 to 10 digits
            'SE' => '/^SE\d{12}$/',                  // Sweden - 12 digits (not ending in 01)
            'SI' => '/^SI\d{8}$/',                   // Slovenia - 8 digits
            'SK' => '/^SK\d{10}$/',                  // Slovakia - 10 digits
            'XI' => '/^XI(\d{9}|\d{12})$/',          // Northern Ireland - 9 or 12 digits
        ];
        if (isset($patterns[$country]) && preg_match($patterns[$country], $vat) !== 1) {
            $error_message = __('Please enter a valid EU VAT number.', 'eu-vat-guard-for-woocommerce');
            return false;
        }
        // Short-circuit hook — allows Pro plugin (or others) to return a cached result
        $pre = apply_filters('eu_vat_guard_pre_validate_vat_number', null, $vat);
        if ($pre !== null) {
            if (!$pre) {
                // Same message as a live check, so a cached VIES rejection reads the same.
                $error_message = $require_vies
                    ? __('This VAT number is not valid according to the VIES service.', 'eu-vat-guard-for-woocommerce')
                    : __('Please enter a valid EU VAT number.', 'eu-vat-guard-for-woocommerce');
            }
            return (bool) $pre;
        }

        // VIES check if required
        if ($require_vies) {
            $ignore_vies_error = get_option('eu_vat_guard_ignore_vies_error', 0);
            $number = substr($vat, 2);
			// Several totals passes can share a SOAP lookup within this request.
			static $lookups = array();
			if ( ! array_key_exists( $vat, $lookups ) ) {
				$lookups[ $vat ] = VAT_Guard_VIES::check_vat( $country, $number );
			}
			$vies_result = $lookups[ $vat ];
            if ($vies_result === false) {
                $error_message = __('This VAT number is not valid according to the VIES service.', 'eu-vat-guard-for-woocommerce');
                return false;
            } elseif ($vies_result === null) {
                if ($ignore_vies_error) {
                    // Allow checkout if VIES is unavailable and option is enabled
                    return true;
                }
                $error_message = __('VAT number validation is currently unavailable. Please try again later or contact the website owner.', 'eu-vat-guard-for-woocommerce');
                return false;
            }
        }

        // Allow Pro plugin to enhance VAT validation
        $enhanced_result = apply_filters('eu_vat_guard_validate_vat_number', true, $vat, $country);
        if (!$enhanced_result) {
            $error_message = __('Please enter a valid EU VAT number.', 'eu-vat-guard-for-woocommerce');
        }

        return $enhanced_result;
    }

	/**
	 * Check order exemption eligibility after the VAT number has been validated.
	 *
	 * Reads only order data and settings; does not change customer or session state.
	 * An absent shipping country falls back to the billing country.
	 *
	 * @param \WC_Order $order      Order being edited.
	 * @param string    $vat_number Validated VAT number including its country prefix.
	 * @return bool
	 */
	public static function is_order_eligible_for_vat_exemption( $order, $vat_number ) {
		if ( get_option( EU_VAT_GUARD_OPTION_DISABLE_EXEMPTION, false ) ) {
			return false;
		}

		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's local pickup extension point.
		$pickup_methods = apply_filters( 'woocommerce_local_pickup_methods', array( 'legacy_local_pickup', 'local_pickup', 'pickup_location' ) );
		foreach ( $order->get_shipping_methods() as $shipping_method ) {
			if ( in_array( $shipping_method->get_method_id(), $pickup_methods, true ) ) {
				return false;
			}
		}

		$billing_country  = strtoupper( $order->get_billing_country() );
		$shipping_country = strtoupper( $order->get_shipping_country() );
		$base_country     = wc_get_base_location()['country'];
		$is_exempt        = false;

		if ( '' !== $vat_number ) {
			$vat_countries = self::get_vat_woocommerce_countries( $vat_number );
			$is_exempt     = in_array( $billing_country, $vat_countries, true )
				&& ! in_array( $base_country, $vat_countries, true )
				&& ( '' === $shipping_country || in_array( $shipping_country, $vat_countries, true ) );
		}

		$use_shipping = '' !== $shipping_country;

		return (bool) apply_filters(
			'eu_vat_guard_exemption_decision',
			$is_exempt,
			array(
				'vat_number'           => '' !== $vat_number ? self::normalize_vat_number( $vat_number ) : '',
				'vat_type'             => '' !== $vat_number ? self::get_vat_number_type( $vat_number ) : '',
				'billing_country'      => $billing_country,
				'shipping_country'     => $shipping_country,
				'destination_country'  => $use_shipping ? $shipping_country : $billing_country,
				'destination_postcode' => strtoupper( (string) ( $use_shipping ? $order->get_shipping_postcode() : $order->get_billing_postcode() ) ),
				'shop_base_country'    => $base_country,
				'order'                => $order,
			)
		);
	}

	/**
	 * Whether this plugin exempted the order.
	 *
	 * An exemption counts when it rests on a VAT number, or on a recorded legal
	 * basis (e.g. an export to a consumer, decided by an extension).
	 *
	 * @param \WC_Order $order Order to check.
	 * @return bool
	 */
	public static function is_order_exempt_by_plugin( $order ) {
		if ( 'yes' !== $order->get_meta( EU_VAT_GUARD_META_ORDER_EXEMPT ) ) {
			return false;
		}

		return '' !== self::get_order_vat_number( $order ) || '' !== self::get_order_vat_basis( $order );
	}

	/**
	 * Get the legal basis recorded on an order.
	 *
	 * @param \WC_Order $order Order to read.
	 * @return string Basis key, or '' when none is recorded.
	 */
	public static function get_order_vat_basis( $order ) {
		$basis = $order->get_meta( self::META_ORDER_VAT_BASIS );

		return is_string( $basis ) ? $basis : '';
	}

	/**
	 * Determine and store the legal basis of an order's VAT treatment.
	 *
	 * Default: a valid VAT number gives `eu_reverse_charge`; an exemption without
	 * one gives `exempt`; no exemption gives no basis. Extensions name other bases
	 * (e.g. `export`, `outside_scope`) through `eu_vat_guard_order_vat_basis`.
	 * The order is not saved here.
	 *
	 * @param \WC_Order $order     Order to update.
	 * @param bool      $is_exempt Whether the order is VAT exempt.
	 * @return string Stored basis key, or '' when the meta was removed.
	 */
	public static function update_order_vat_basis( $order, $is_exempt ) {
		$basis = '';
		if ( $is_exempt ) {
			$basis = '' !== self::get_order_vat_number( $order ) ? self::BASIS_EU_REVERSE_CHARGE : self::BASIS_EXEMPT;
		}
		$basis = sanitize_key( (string) apply_filters( 'eu_vat_guard_order_vat_basis', $basis, $order, (bool) $is_exempt ) );

		if ( '' === $basis ) {
			$order->delete_meta_data( self::META_ORDER_VAT_BASIS );
		} else {
			$order->update_meta_data( self::META_ORDER_VAT_BASIS, $basis );
		}

		return $basis;
	}

	/**
	 * Invoice notes per legal basis, shown instead of the generic exemption message.
	 *
	 * Filter `eu_vat_guard_vat_basis_notes` adds notes for extension bases. Bases
	 * without a note (including `eu_reverse_charge`) show the exemption message
	 * configured in the settings.
	 *
	 * @return array<string, string>
	 */
	public static function get_vat_basis_notes() {
		$notes = apply_filters( 'eu_vat_guard_vat_basis_notes', array() );

		return is_array( $notes ) ? array_filter( array_map( 'strval', $notes ) ) : array();
	}

	/**
	 * Get the basis note of an order, if its basis has one.
	 *
	 * @param \WC_Order $order Order to read.
	 * @return string Note, or '' when the basis has none.
	 */
	public static function get_order_vat_basis_note( $order ) {
		$notes = self::get_vat_basis_notes();
		$basis = self::get_order_vat_basis( $order );

		return '' !== $basis && isset( $notes[ $basis ] ) ? $notes[ $basis ] : '';
	}

	/**
	 * Exemption text for an order: its basis note, or the configured exemption message.
	 *
	 * @param \WC_Order $order Order to read.
	 * @return string
	 */
	public static function get_order_exemption_message( $order ) {
		$note = self::get_order_vat_basis_note( $order );

		return '' !== $note ? $note : self::get_exemption_message();
	}

	/**
	 * Get VAT from the authoritative order datastore, including Blocks-only orders.
	 *
	 * WooCommerce handles both HPOS and legacy postmeta through the order object.
	 * Reading postmeta separately can restore a stale VAT number after HPOS clears it.
	 *
	 * @param \WC_Order $order Order to read.
	 * @return string VAT number or an empty string.
	 */
	public static function get_order_vat_number( $order ) {
		$vat = $order->get_meta( EU_VAT_GUARD_META_ORDER_VAT );
		if ( empty( $vat ) ) {
			$vat = $order->get_meta( EU_VAT_GUARD_META_BLOCK_VAT );
		}

		return is_string( $vat ) ? $vat : '';
	}

     /**
     * Get custom company label or default (WPML compatible)
     */
    public static function get_company_label()
    {
        $custom_label = get_option('eu_vat_guard_company_label', '');
        if (!empty($custom_label)) {
            // Make custom string translatable with WPML
            return self::translate_custom_string($custom_label, 'Company Label');
        }
        return __('Company Name', 'eu-vat-guard-for-woocommerce');
    }

    /**
     * Get custom VAT label or default (WPML compatible)
     */
    public static function get_vat_label()
    {
        $custom_label = get_option('eu_vat_guard_vat_label', '');
        if (!empty($custom_label)) {
            // Make custom string translatable with WPML
            return self::translate_custom_string($custom_label, 'VAT Label');
        }
        return __('VAT Number', 'eu-vat-guard-for-woocommerce');
    }

	/**
	 * Get the classic checkout company placeholder (WPML compatible).
	 *
	 * @return string
	 */
	public static function get_company_placeholder() {
		if ( get_option( 'eu_vat_guard_hide_checkout_placeholders', '0' ) ) {
			return '';
		}
		$placeholder = get_option( 'eu_vat_guard_company_placeholder', '' );
		return '' !== $placeholder ? self::translate_custom_string( $placeholder, 'Company Placeholder' ) : self::get_company_label();
	}

	/**
	 * Get the classic checkout VAT placeholder (WPML compatible).
	 *
	 * @return string
	 */
	public static function get_vat_placeholder() {
		if ( get_option( 'eu_vat_guard_hide_checkout_placeholders', '0' ) ) {
			return '';
		}
		$placeholder = get_option( 'eu_vat_guard_vat_placeholder', '' );
		return '' !== $placeholder ? self::translate_custom_string( $placeholder, 'VAT Placeholder' ) : self::get_vat_label();
	}

    /**
     * Get custom exemption message or default (WPML compatible)
     */
    public static function get_exemption_message()
    {
        $custom_message = get_option('eu_vat_guard_exemption_message', '');
        if (!empty($custom_message)) {
            // Make custom string translatable with WPML
            return self::translate_custom_string($custom_message, 'Exemption Message');
        }
        return __('VAT exempt for this order', 'eu-vat-guard-for-woocommerce');
    }

    /**
     * Translate custom string with WPML if available
     */
    private static function translate_custom_string($string, $name)
    {
        // Check if WPML is active and has string translation
        if (function_exists('icl_t')) {
            // Register string for translation if not already registered
            if (function_exists('icl_register_string')) {
                icl_register_string('EU VAT Guard', $name, $string);
            }
            // Return translated string
            return icl_t('EU VAT Guard', $name, $string);
        }

        // Fallback: return original string if WPML not available
        return $string;
    }

     /**
     * Check if current AJAX call is from admin dashboard (not checkout)
     * This helps distinguish between checkout AJAX calls and admin dashboard AJAX calls
     * 
     * @return bool True if this is an admin dashboard AJAX call
     */
    public static function is_admin_dashboard_ajax()
    {
        if (!wp_doing_ajax()) {
            return false; //no ajax call
        }

        // Check for checkout-related AJAX actions that should be allowed
        $checkout_ajax_actions = array(
            'woocommerce_update_order_review',
            'woocommerce_checkout',
            'woocommerce_apply_coupon',
            'woocommerce_remove_coupon',
            'woocommerce_update_shipping_method',
            'wc_ajax_update_order_review',
            'wc_ajax_checkout',
            'wc_ajax_apply_coupon',
            'wc_ajax_remove_coupon'
        );

        $action = isset($_REQUEST['action']) ? sanitize_text_field(wp_unslash($_REQUEST['action'])) : '';

        // If it's a checkout-related AJAX action, it's not an admin dashboard call
        if (in_array($action, $checkout_ajax_actions, true)) {
            return false; //customer facing ajax call
        }

        // Check if we're in admin context with non-checkout AJAX
        // This catches admin dashboard AJAX calls that we want to exclude
        return is_admin() && !in_array($action, $checkout_ajax_actions, true); //different call on admin section
    }


        /**
     * Sanitize VAT field input
     * Removes dots, spaces, and other non-alphanumeric characters
     * Converts to uppercase
     * @param string $value The VAT number to sanitize
     * @return string The sanitized VAT number
     */
    public static function sanitize_vat_field($value)
    {
        if (empty($value)) {
            return '';
        }

        // Remove dots, spaces, dashes, and other non-alphanumeric characters
        // Keep only letters and numbers
        $sanitized = preg_replace('/[^A-Za-z0-9]/', '', $value);

        // Convert to uppercase
        return strtoupper($sanitized);
    }
}
