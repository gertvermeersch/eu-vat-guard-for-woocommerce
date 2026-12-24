# EU VAT Guard - Tests

Automated tests that run against a local WordPress + WooCommerce install with this plugin active.
Same format as the Pro plugin's tests. The folder is excluded from releases by `.distignore`.

## Running

```bash
php tests/run-tests.php        # from the plugin folder
```

Exit code `0` = all passed, `1` = a test failed. The git `pre-push` hook (`.githooks/pre-push`) runs this and blocks the push on failure. Enable the hook once per clone with `git config core.hooksPath .githooks`.

## Test files

| File | Covers |
|---|---|
| `vat-number-test.php` | VAT format per country, input normalisation, country mapping (EL→GR, XI→GB), validation filters, live VIES |
| `vat-exemption-test.php` | Checkout exemption decision (cross-border, domestic, country mismatch, local pickup, settings) and order-level eligibility |
| `order-storage-test.php` | VAT number and exemption saved on the order, hooks fired for Pro |
| `rate-data-test.php` | EU VAT rate table: all member states present, rates plausible |
| `non-eu-hooks-test.php` | Hooks for Pro's non-EU destinations: guest VAT restoration, cart exemption changes, hidden VAT fields, number-type registry, country sets, exemption decision filter (with and without a VAT number), legal basis and notes on orders |
| `admin-page-test.php` | Setup service offer on the plugin's admin pages |
| `test-case.php` | Shared base class: results, assertions, setting overrides |
| `run-tests.php` | CLI runner |

## Side effects

- **Settings:** tests override plugin settings with `pre_option_*` filters for the duration of one test. Stored settings are never changed.
- **Orders and users:** `order-storage-test.php` and `non-eu-hooks-test.php` create real orders and permanently delete them at the end of each test. `non-eu-hooks-test.php` also creates and deletes one customer account. All other order tests use unsaved orders.
- **Network:** the VIES tests call the live EU VIES service. When it is unreachable they are reported as `SKIP` and do not fail the run.

## Writing a test

Add a private method to the relevant class and call it from `run_all_tests()`:

```php
private function test_something() {
	$this->run_test(
		'Short description',
		function () {
			$this->set_options( array( 'eu_vat_guard_require_vies' => '0' ) );
			$this->assert_same( true, VAT_Guard_Helper::is_valid_eu_vat_number( 'DE123456789' ), 'DE format' );

			return 'Message shown on success';
		}
	);
}
```

Throw `Skip_Test` to skip a test when a precondition is missing.
