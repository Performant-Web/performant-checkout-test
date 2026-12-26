<?php
/**
 * Activity Log hook tests (SPEC §9 #17).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Hooks\ActivityLog;
use WP_UnitTestCase;

/**
 * One event per run when perflog_record() exists; nothing otherwise.
 */
class ActivityLogTest extends WP_UnitTestCase {

	/**
	 * Events the double received.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public static array $events = array();

	/**
	 * Whether the double throws.
	 *
	 * @var bool
	 */
	public static bool $throw = false;

	public function set_up(): void {
		parent::set_up();
		self::$events = array();
		self::$throw  = false;
		ActivityLog::register();
	}

	public function tear_down(): void {
		remove_action( 'perfchk_run_finished', array( ActivityLog::class, 'after_run' ), 30 );
		parent::tear_down();
	}

	/**
	 * Load the global double (a function cannot be undefined, so the no-double test runs apart).
	 */
	private function double(): void {
		require_once __DIR__ . '/Fake_Perflog.php';
	}

	/**
	 * A result row.
	 *
	 * @param string $status Overall status.
	 * @param string $cause  Cause.
	 * @return array<string, mixed>
	 */
	private function row( string $status, string $cause = '' ): array {
		$steps   = array();
		$steps[] = array(
			'key'    => 'cart_page',
			'status' => 'pass',
		);
		if ( 'fail' === $status ) {
			$steps[] = array(
				'key'    => 'shipping_rates',
				'status' => 'fail',
				'cause'  => $cause,
			);
		}
		return array(
			'trigger' => 'manual',
			'status'  => $status,
			'cause'   => $cause,
			'ms'      => 420,
			'steps'   => $steps,
		);
	}

	public function test_fail_row_records_one_event(): void {
		$this->double();
		do_action( 'perfchk_run_finished', $this->row( 'fail', 'No rates came back.' ) );

		$this->assertCount( 1, self::$events );
		$event = self::$events[0];
		$this->assertSame( 'checkout_test', $event['type'] );
		$this->assertSame( 'fail', $event['action'] );
		$this->assertStringContainsString( 'Shipping rates', $event['summary'] );
		$this->assertStringContainsString( 'No rates came back.', $event['summary'] );
		$this->assertSame( 'shipping_rates', $event['data']['step'] );
		$this->assertSame( 420, $event['data']['ms'] );
	}

	public function test_pass_row_records_pass(): void {
		$this->double();
		do_action( 'perfchk_run_finished', $this->row( 'pass' ) );

		$this->assertSame( 'pass', self::$events[0]['action'] );
		$this->assertSame( 'Checkout test passed', self::$events[0]['summary'] );
		$this->assertSame( '', self::$events[0]['data']['step'] );
	}

	public function test_a_throwing_log_does_not_stop_other_callbacks(): void {
		$this->double();
		self::$throw = true;
		$later       = 0;
		add_action(
			'perfchk_run_finished',
			static function () use ( &$later ): void {
				++$later;
			},
			40
		);
		do_action( 'perfchk_run_finished', $this->row( 'pass' ) );

		$this->assertSame( 1, $later );
	}

	/**
	 * Without Activity Log: no error, no query.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_without_the_plugin_nothing_happens_and_no_query_runs(): void {
		$this->assertFalse( function_exists( 'perflog_record' ) );
		// The plugin's other listeners (Alert, Cleanup) read options; only ours is on trial.
		remove_all_actions( 'perfchk_run_finished' );
		ActivityLog::register();
		global $wpdb;
		$before = $wpdb->num_queries;
		do_action( 'perfchk_run_finished', $this->row( 'fail', 'x' ) );
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
