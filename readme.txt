=== EU VAT Guard for WooCommerce ===
Contributors: stormlabs, bytefarmer
Tags: reverse charge, vat, eu, tax, b2b
Requires: woocommerce
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.6.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Tax exemption and reverse charge VAT. VIES Validation of VAT numbers. Manage EU VAT numbers and company information for WooCommerce customers and B2B.

== Description ==

**EU VAT Guard for WooCommerce** is a powerful plugin that adds advanced EU VAT number management and validation to your WooCommerce store. It helps you collect, validate, and manage company VAT numbers for your B2B customers, ensuring compliance and a smooth checkout experience.

= Key Features =

* **Company Name & VAT Number Fields** - Adds company name and VAT number fields to registration, account, and checkout forms
* **EU VAT Number Validation** - Offline format validation for all EU VAT numbers with optional real-time VIES validation (uses European Commission's VIES service)
* **Automatic VAT Exemption** - Applies reverse charge VAT exemption for valid B2B transactions between EU member states
* **VAT Rate Importer** - Import current EU VAT rates for all 27 member states, including one reduced rate per country
* **WooCommerce Integration** - VAT numbers are saved to orders and displayed in admin and emails
* **Block Checkout Support** - Full compatibility with WooCommerce's new block-based checkout
* **Advanced Customization** - Custom labels, messages, and exemption rules
* **WPML Compatible** - Full multilingual support for international stores
* **PDF Integration** - Compatible with WooCommerce PDF Invoices & Packing Slips

= VAT Exemption Rules =

VAT exemption is automatically applied when ALL conditions are met:
* Customer provides a valid EU VAT number
* VAT number country differs from your store's base country
* Shipping method is NOT local pickup
* Billing and shipping countries match the VAT number country

= Supported Features =

* Classic WooCommerce checkout
* Block-based checkout (Cart & Checkout blocks)
* Customer registration and account pages
* Admin order management
* Email notifications
* All 27 EU member states VAT formats, plus Northern Ireland (XI)
* VIES real-time validation (optional)
* PDF invoice integration (WooCommerce PDF Invoices & Packing Slips)
* Advanced customization options
* WPML multilingual support
* Custom field labels and messages

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/eu-vat-guard-for-woocommerce/` or install via WordPress admin
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Go to **WooCommerce > VAT Guard** to configure settings
4. Choose which fields are required and enable VIES validation if desired

== Frequently Asked Questions ==

= Does this plugin work with WooCommerce blocks? =

Yes! The plugin fully supports both classic WooCommerce checkout and the new block-based checkout system.

= What VAT number formats are supported? =

All 27 EU member states VAT number formats are supported with proper validation, as well as Northern Ireland (XI) numbers, which follow EU VAT rules for goods under the Windsor Framework.

= Is VIES validation required? =

No, VIES validation is optional. You can use format-only validation or enable real-time VIES checking.

= Does this handle VAT exemptions automatically? =

Yes, the plugin automatically applies VAT exemptions for valid B2B transactions between different EU countries.

= Can I use EU VAT Guard when selling to Norway? =

The Norway update for EU VAT Guard Pro adds Norwegian organisation number validation, VAT handling for business and consumer orders, export evidence, and a registration threshold warning. It requires the free plugin version 1.6.0 or later. For VOEC-registered shops, consumer orders use your WooCommerce tax settings. See the **Go Pro** tab in the plugin for details.

== Screenshots ==

1. Admin settings page with easy configuration options
2. VAT number field on checkout page
3. Company and VAT fields on registration form
4. VAT information displayed in order admin

== Changelog ==

= 1.6.2 =
* Added an offer for fixed-price help with your shop's EU VAT setup to the plugin's admin pages.
* Removed the support and review bar from the top of the settings page. Both links remain on the Help tab.
* The settings page banner for Pro shows the main Pro features again, alongside the Norway update.

= 1.6.1 =
* Added the new EU VAT Guard shield logo to the WordPress admin menu and plugin settings page.

= 1.6.0 =
* Added extension hooks for the Norway update for EU VAT Guard Pro, along with a link to the Norway features from the Free settings page.
* Fixed guest VAT numbers disappearing when Block checkout reloads.
* Recalculate the VAT exemption when products are added to or removed from the cart.
* Apply the Require Company Name setting to both Classic and Block checkout.
* Allow the Norway update for Pro to apply consumer export treatment when Classic checkout hides the VAT number field.

= 1.5.6 =
* **Fixed** - Customers see an error message again when a VAT number is rejected by a cached VIES result (Pro) or by a validation add-on, instead of an empty error

= 1.5.5 =
* **New** - Northern Ireland (XI) VAT numbers are accepted, validated in VIES and exempted like EU VAT numbers (billing country United Kingdom)

= 1.5.4 =
* **Fixed** - VAT exemption notice is visible again in the block-based checkout order summary (WooCommerce 11.3+)
* **Improved** - Exemption notice is rendered through the WooCommerce order summary slot instead of DOM injection, and shown as a subtle text line
* **Removed** - Debug logging from block checkout VAT validation
* **Tested** - Compatibility with WordPress 7.2 and WooCommerce 11.3

= 1.5.3 =
* **Fixed** - VAT number and exemption status now appear on PDF invoices attached to order emails (WooCommerce PDF Invoices & Packing Slips), not only on invoices generated from the order screen

= 1.5.2 =
* **Fixed** - Guest VAT numbers are restored from the WooCommerce session when returning to classic checkout
* **Fixed** - Current session VAT edits, including a deliberately cleared field, take precedence over saved account VAT data
* **Improved** - VAT prefill preserves values supplied by earlier checkout filters

= 1.5.1 =
* **Added** - Optional company-based VAT field visibility in classic checkout, with matching required-field validation and exemption removal when company is empty
* **Added** - Custom company/VAT placeholders with WPML support and an option to remove both placeholders in classic checkout
* **Fixed** - Missing PHP SOAP support no longer causes a fatal error; VIES failures are logged without printing into checkout or API responses
* **Fixed** - VAT format validation accepts short Romanian numbers and rejects eleven-digit Belgian numbers while retaining nine-digit Belgian input support
* **Fixed** - Order VAT and exemption metadata use WooCommerce's order API; PDF helpers no longer restore stale exemption status from legacy postmeta

= 1.5.0 =
* **Updated** - EU VAT rate snapshot verified on 12 October 2026, with corrected rates for Czechia, Estonia, Finland, Lithuania, Romania and Slovakia and additional national special rates
* **Fixed** - Classic and Block Checkout apply VAT exemption before totals are calculated, including country and shipping-method changes
* **Fixed** - Additional checkout fields from other plugins preserve VAT exemption, order metadata and unrelated checkout errors
* **Fixed** - Corrected VAT-country notices clear after successful validation while payment and coupon errors remain visible
* **Fixed** - Clearing optional VAT removes stale session and customer VAT data and restores tax immediately
* **Fixed** - Admin order VAT edits validate eligibility instead of unconditionally granting exemption
* **Fixed** - Missing or inactive WooCommerce no longer causes a fatal error
* **Improved** - Documented rate import presets, product-specific and regional limits, and handling of obsolete tax rows

= 1.4.7 =
* **Fixed** - Prevented the VAT number field from appearing twice on the Account Details page when block checkout support is enabled
* **Fixed** - Kept WooCommerce's block checkout VAT field synchronized with the plugin's canonical customer VAT data, including when clearing the field

= 1.4.6 =
* **Changed** - Decreased PHP minimum version to 8.2

= 1.4.5 =
* **Fixed** - Greek VAT numbers now compare the EU VAT prefix `EL` against WooCommerce's Greece country code `GR` during billing, shipping, and exemption checks

= 1.4.4 =
* **Tested** - Compatibility with Wordress 6.9.4

= 1.4.3 =
* **Fixed** - VAT Rate Importer now resolves WooCommerce default reduced tax class in a translation-safe way (e.g. localized class names)
* **Changed** - VAT Rate Importer now imports only the primary reduced VAT rate per country into WooCommerce's default Reduced rate tax class
* **Improved** - Updated importer UI text and documentation to reflect current reduced-rate behavior

= 1.4.2 =
* **Fixed** - Prevented stale VAT numbers from being reinstated in block checkout when customers update VAT after guest orders or during checkout

= 1.4.1 =
* **Fixed** - Skip registration VAT/company validation for block checkout account creation (Store API)

= 1.4.0 =
* **Added** - New option to hide company and VAT fields from registration form while keeping them on checkout and account pages
* **Added** - Plugin compatibility option to override B2B plugins that interfere with VAT exemption (WooCommerce B2B, etc.)
* **Improved** - Smart context detection for B2B plugin override - only applies during checkout, cart, payment processing, and for logged-in users with VAT numbers
* **Improved** - More efficient hook registration - registration form hooks are only added when needed
* **Enhanced** - Better compatibility with third-party B2B plugins that modify VAT behavior
* **Technical** - Added conditional hook registration to improve performance when features are disabled

= 1.3.12 =
* **Improved**: Added an agressive init hook to override interfering plugins

= 1.3.11 =
* **Improved**: Added filter on woocommerce_order_is_vat_exempt to handle interfering plugins

= 1.3.10 =
* **Fixed** - Checkbox settings not saving properly on some server configurations
* **Fixed** - Options now properly initialize in database on plugin activation
* **Technical** - Added hidden input fields to ensure unchecked checkboxes submit '0' value
* **Technical** - Added activation hook to initialize all options with default values
* **Technical** - Added admin_init fallback to initialize missing options for existing installations
* **Improved** - Enhanced form reliability across different PHP/WordPress environments
* **Improved** - Increased priority of hooks for VAT exemption
* **Improved** - Translations

= 1.3.9 =
* **Fixed** - Checkbox settings not saving properly on some server configurations
* **Fixed** - Options now properly initialize in database on plugin activation
* **Technical** - Added hidden input fields to ensure unchecked checkboxes submit '0' value
* **Technical** - Added activation hook to initialize all options with default values
* **Technical** - Added admin_init fallback to initialize missing options for existing installations
* **Improved** - Enhanced form reliability across different PHP/WordPress environments

= 1.3.8 =
* **Fixed** - Block checkout setting now properly saves as string type for better compatibility
* **Technical** - Improved settings registration for block checkout option

= 1.3.7 =
* **Enhanced** - Completely redesigned Help & Support tab with comprehensive documentation
* **Improved** - Better organized admin interface with clearer navigation
* **Added** - Common questions section in Help tab for quick answers
* **Added** - Useful links section with direct access to documentation and resources
* **Enhanced** - More intuitive support and review prompts throughout admin interface

= 1.3.6 =
* **Improved** - Updated admin interface with direct links to WordPress.org support and reviews
* **Enhanced** - Better user experience for getting help and leaving feedback

= 1.3.5 =
* **Compatibility** - Tested and confirmed compatible with WordPress 6.9
* **Technical** - Updated version number for WordPress 6.9 release compatibility

= 1.3.4 =
* **Technical** - Removed duplicate PDF integration initialization from main class
* **Technical** - Improved code structure with PDF integration exclusively initialized through admin class
* **Technical** - Reduced redundant code execution during plugin initialization
* **Performance** - Optimized PDF integration to load only during AJAX requests when needed

= 1.3.3 =
* **Added** - VAT information now displays on order confirmation pages and My Account order views
* **Added** - Smart display logic: when block checkout is enabled, only shows VAT exemption status
* **Changed** - All meta keys now use `_eu_vat_guard_` prefix for better organization
* **Changed** - User meta keys: `vat_number` → `_eu_vat_guard_vat_number`, `company_name` → `_eu_vat_guard_company_name`
* **Changed** - Order meta keys: `billing_eu_vat_number` → `_eu_vat_guard_order_vat_number`, `billing_is_vat_exempt` → `_eu_vat_guard_order_vat_exempt`
* **Fixed** - Admin error notices now properly display when VAT validation fails in order editing
* **Fixed** - Undefined constant error in block checkout sanitize callback
* **Fixed** - VAT information now displays regardless of block support setting
* **Fixed** - VAT Rate Import database error

= 1.3.0 =
* **Major Code Refactoring** - Implemented proper PHP namespacing for all classes
* Added namespace `Stormlabs\EUVATGuard` to prevent conflicts with other plugins
* Added comprehensive plugin constants for better code organization
* Added option name constants for all WordPress options
* Added meta key constants for consistent data handling
* Improved code structure following WordPress best practices
* Enhanced backward compatibility with class aliases
* Added proper use statements for WordPress and WooCommerce classes
* Fixed admin order edit mode detection for VAT field display
* Improved VAT field display - now shows read-only when not in edit mode
* Updated all translation files (Dutch, French, German) with missing strings
* Added complete documentation for namespace changes and naming conventions
* Enhanced security and maintainability of codebase
* No breaking changes - fully backward compatible with existing installations

= 1.2.0 =
* Added VAT Rate Importer tool for importing current EU VAT rates
* Added comprehensive database of all 27 EU member states' VAT rates
* Added support for special VAT categories (food, books, pharmaceuticals, hotels)
* Added country selection interface with "Select All" functionality
* Added automatic WooCommerce tax rate creation and updating
* Added complete VAT rates overview table
* Changed admin menu structure to dedicated main menu
* Enhanced WooCommerce integration with smart country filtering

= 1.1.0 =
* Added Advanced settings tab with exemption rules customization
* Added custom field labels and exemption messages
* Added WPML compatibility for custom strings
* Added PDF invoice integration for WooCommerce PDF Invoices & Packing Slips
* Added PDF template helper functions
* Improved admin interface with separate option groups
* Fixed admin options not saving correctly between tabs
* Enhanced security with proper nonce verification suppression
* Updated text domain for better WordPress.org compatibility

= 1.0.0 =
* Initial release
* Company name and VAT number fields
* EU VAT number format validation
* Optional VIES real-time validation
* Automatic VAT exemption for B2B transactions
* WooCommerce block checkout support
* Admin settings interface

== Upgrade Notice ==

= 1.6.2 =
Adds an offer for fixed-price EU VAT setup help to the plugin's admin pages. No changes to checkout or VAT validation.

= 1.6.1 =
Adds the new EU VAT Guard shield logo to the WordPress admin menu and plugin settings page.

= 1.6.0 =
Improves checkout VAT recalculation, restores guest VAT numbers in Blocks, and adds support for the Norway update for EU VAT Guard Pro. The Require Company Name setting now also applies to Block checkout.

= 1.5.6 =
Shows an error message again when a VAT number is rejected by a cached VIES result.

= 1.5.5 =
Adds support for Northern Ireland (XI) VAT numbers.

= 1.5.4 =
Restores the VAT exemption notice in the block-based checkout on WooCommerce 11.3+ and adds WordPress 7.2 compatibility.

= 1.5.3 =
Fixes missing VAT number and exemption status on PDF invoices attached to order emails.

= 1.5.2 =
Fixes empty VAT fields when guests return to classic checkout. Restores session VAT values and preserves cleared fields instead of replacing them with saved account data.

= 1.5.1 =
Adds optional company-based VAT field visibility and custom placeholders in classic checkout. Fixes VIES error handling, Romanian and Belgian VAT formats, and order metadata access through WooCommerce's order API.

= 1.5.0 =
Updates EU VAT rates and fixes exemption, checkout totals, clearing and error handling. Existing WooCommerce tax rates are not changed automatically. Review obsolete rows before importing updated rates; reduced-rate presets must match your products.

= 1.4.7 =
Fixes duplicate VAT fields on Account Details and keeps customer VAT data synchronized with WooCommerce block checkout.

= 1.4.5 =
Fixed Greek VAT country matching for VAT numbers using the EU `EL` prefix with WooCommerce's `GR` country code.

= 1.4.3 =
Improved VAT Rate Importer reduced-rate handling for translated WooCommerce tax classes and aligned reduced-rate import behavior.

= 1.4.0 =
New features: Hide registration fields option and B2B plugin compatibility. Improved performance and third-party plugin compatibility.

= 1.3.13 =
Fixed pricing visible with VAT in shop with B2B plugin

= 1.3.12 =
Bug fix for block checkout setting registration. Recommended for all users.

= 1.3.11 =
Code quality improvement with cleaner form implementation. Recommended for all users.

= 1.3.10 =
Bug fix for checkbox settings not saving properly on some server configurations. Recommended for all users.

= 1.3.9 =
Code quality improvement with refactored settings sanitization. Recommended for all users.

= 1.3.9 =
Critical bug fix for checkbox settings not saving properly. Includes option initialization on activation. Recommended for all users.

= 1.3.8 =
Bug fix for block checkout setting compatibility. Recommended for all users.

= 1.3.7 =
Enhanced admin interface with comprehensive Help & Support tab, common questions, and better documentation access. Recommended for all users.

= 1.3.6 =
Minor admin interface improvement with better support and feedback links. Recommended for all users.

= 1.3.5 =
WordPress 6.9 compatibility update. Tested and confirmed working with the latest WordPress version.

= 1.3.4 =
Code optimization update: Improved plugin structure and performance with cleaner separation of concerns. Recommended for all users.

= 1.3.0 =
Major code refactoring with proper namespacing and improved code structure. Fully backward compatible. Includes translation updates and enhanced admin interface. Recommended for all users.

= 1.1.0 =
Major update with advanced customization options, PDF invoice integration, and WPML support. Recommended for all users.

= 1.0.0 =
Initial release of EU VAT Guard for WooCommerce.

== External Services ==

This plugin optionally uses the European Commission's VIES (VAT Information Exchange System) service for real-time VAT number validation.

**VIES Service Details:**
* **Service:** European Commission VIES VAT validation service
* **Purpose:** Real-time validation of EU VAT numbers to verify their authenticity
* **Data Sent:** Only the VAT number (country code and number) that customers enter during checkout, registration, or account updates
* **When Data is Sent:** Only when VIES validation is enabled in plugin settings AND a customer enters a VAT number
* **Service URL:** https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl
* **Privacy Policy:** https://ec.europa.eu/info/privacy-policy_en
* **Terms of Service:** https://ec.europa.eu/taxation_customs/vies/faq.html

**Important Notes:**
* VIES validation is completely optional and disabled by default
* No personal data (names, addresses, emails) is ever sent to VIES
* Only the VAT number itself is transmitted for validation
* The plugin works fully without VIES validation using offline format checking
* You can disable VIES validation at any time in the plugin settings

== Requirements ==

* WordPress 5.0 or higher
* WooCommerce 4.0 or higher
* PHP 8.2 or higher
* WooCommerce 8.9 or higher for the Block Checkout VAT field
* PHP SOAP extension (ext-soap), required only when VIES validation is enabled

== Support ==

For support, feature requests, or bug reports, please contact us through our website or the WordPress.org support forums.
