<?php
/**
 * Shared base for EU VAT Guard test classes.
 *
 * Gives every test class the same result format as the Pro plugin's tests
 * (test, passed, message) plus small assertion and settings helpers.
 *
 * @package Stormlabs\EUVATGuard
 */

namespace Stormlabs\EUVATGuard\Tests;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thrown by a test to mark itself as skipped (e.g. VIES unavailable).
 */
class Skip_Test extends \Exception {}

/**
 * Base test class
 */
abstract class Test_Case {

	/**
	 * Test results
	 *
	 * @var array
	 */
	protected $results = array();

	/**
	 * Option overrides active for the running test: option name => filter callback.
	 *
	 * @var array
	 */
	private $option_overrides = array();

	/**
	 * Run all tests of this class
	 *
	 * @return array Test results
	 */
	abstract public function run_all_tests();

	/**
	 * Run one test, record its result and undo any option overrides.
	 *
	 * @param string   $test_name Human-readable test name.
	 * @param callable $test      Test body; returns a success message.
	 */
	protected function run_test( $test_name, callable $test ) {
		try {
			$message = $test();
			$this->add_result( $test_name, true, $message ? $message : 'OK' );
		} catch ( Skip_Test $e ) {
			$this->add_result( $test_name, true, 'SKIPPED: ' . $e->getMessage(), true );
		} catch ( \Throwable $e ) {
			$this->add_result( $test_name, false, $e->getMessage() );
		} finally {
			$this->restore_options();
		}
	}

	/**
	 * Override settings for the current test without writing to the database.
	 *
	 * Uses WordPress' pre_option_{name} filter, so stored values are never touched.
	 * Overrides are removed automatically when the test ends.
	 *
	 * @param array $options Option name => value.
	 */
	protected function set_options( array $options ) {
		foreach ( $options as $name => $value ) {
			if ( isset( $this->option_overrides[ $name ] ) ) {
				remove_filter( 'pre_option_' . $name, $this->option_overrides[ $name ], PHP_INT_MAX );
			}
			$callback = static function () use ( $value ) {
				return $value;
			};
			add_filter( 'pre_option_' . $name, $callback, PHP_INT_MAX );
			$this->option_overrides[ $name ] = $callback;
		}
	}

	/**
	 * Remove all option overrides set by set_options().
	 */
	protected function restore_options() {
		foreach ( $this->option_overrides as $name => $callback ) {
			remove_filter( 'pre_option_' . $name, $callback, PHP_INT_MAX );
		}
		$this->option_overrides = array();
	}

	/**
	 * Fail when the two values are not identical.
	 *
	 * @param mixed  $expected Expected value.
	 * @param mixed  $actual   Actual value.
	 * @param string $what     Description used in the failure message.
	 * @throws \Exception When the values differ.
	 */
	protected function assert_same( $expected, $actual, $what ) {
		if ( $expected !== $actual ) {
			throw new \Exception(
				sprintf(
					'%s: expected %s, got %s',
					$what,
					var_export( $expected, true ), // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- test output.
					var_export( $actual, true ) // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_var_export -- test output.
				)
			);
		}
	}

	/**
	 * Fail when the condition is false.
	 *
	 * @param bool   $condition Condition that must hold.
	 * @param string $what      Failure message.
	 * @throws \Exception When the condition is false.
	 */
	protected function assert_true( $condition, $what ) {
		if ( ! $condition ) {
			throw new \Exception( $what );
		}
	}

	/**
	 * Add test result
	 *
	 * @param string $test_name Test name.
	 * @param bool   $passed    Whether test passed.
	 * @param string $message   Result message.
	 * @param bool   $skipped   Whether the test was skipped.
	 */
	protected function add_result( $test_name, $passed, $message, $skipped = false ) {
		$this->results[] = array(
			'test'    => $test_name,
			'passed'  => $passed,
			'skipped' => $skipped,
			'message' => $message,
		);
	}

	/**
	 * Get test summary
	 *
	 * @return array Summary statistics
	 */
	public function get_summary() {
		$total   = count( $this->results );
		$passed  = count( wp_list_filter( $this->results, array( 'passed' => true ) ) );
		$skipped = count( wp_list_filter( $this->results, array( 'skipped' => true ) ) );

		return array(
			'total'        => $total,
			'passed'       => $passed,
			'failed'       => $total - $passed,
			'skipped'      => $skipped,
			'success_rate' => $total > 0 ? round( ( $passed / $total ) * 100, 2 ) : 0,
		);
	}
}
