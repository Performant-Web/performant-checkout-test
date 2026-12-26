<?php
/**
 * Runner tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Runner;
use Performant\CheckoutTest\Store;
use Performant\CheckoutTest\Token;
use WP_UnitTestCase;

/**
 * Covers the Runner (SPEC §12 F1).
 */
class RunnerTest extends WP_UnitTestCase {

	/**
	 * Times perfchk_run_finished fired.
	 *
	 * @var int
	 */
	private int $fired = 0;

	public function set_up() {
		parent::set_up();
		Fake_Step::$script = array();
		Fake_Step::$calls  = 0;
		Fake_Step::$on_run = null;
		delete_option( Store::RESULTS );
		delete_transient( Runner::LOCK );
		$this->fired = 0;
		add_filter( 'perfchk_steps', array( $this, 'fake_steps' ) );
		add_action( 'perfchk_run_finished', array( $this, 'count_fired' ) );
	}

	/**
	 * The error_log setting before a test pointed it at a temp file.
	 *
	 * @var string|false|null
	 */
	private $old_error_log = null;

	public function tear_down() {
		if ( null !== $this->old_error_log ) {
			// phpcs:ignore WordPress.PHP.IniSet.Risky
			ini_set( 'error_log', (string) $this->old_error_log );
			$this->old_error_log = null;
		}
		delete_transient( Runner::LOCK );
		Token::revoke();
		parent::tear_down();
	}

	public function fake_steps() {
		return array( Fake_Step::class, 'Performant\\CheckoutTest\\Steps\\Missing' );
	}

	public function count_fired() {
		++$this->fired;
	}

	/**
	 * A runner that believes WooCommerce is active throughout, so failures keep their own status.
	 *
	 * @param callable|null $now Clock seam, or null for the real one.
	 */
	private function runner( ?callable $now = null ): Runner {
		return new Runner( static fn() => true, $now, static fn() => true );
	}

	private function status_of( array $row, string $key ): string {
		foreach ( $row['steps'] as $line ) {
			if ( $key === $line['key'] ) {
				return $line['status'];
			}
		}
		return '';
	}

	public function test_all_pass_stores_one_row() {
		$row = $this->runner()->run( 'manual' );
		$this->assertSame( 'pass', $row['status'] );
		$this->assertCount( 1, Store::results() );
		$this->assertSame( 5, $row['steps'][0]['ms'] );
		$this->assertSame( 5, $row['steps'][1]['ms'] );
		$this->assertSame( array_sum( array_column( $row['steps'], 'ms' ) ), $row['ms'] );
		$this->assertGreaterThan( 0, $row['ms'] );
		$this->assertSame( 'not_reached', $this->status_of( $row, 'thank_you' ) );
	}

	public function test_a_failing_step_stops_the_run() {
		Fake_Step::$script['cart_page'] = array( 'fail', 'No stock' );

		$row = $this->runner()->run( 'manual' );
		$this->assertSame( 'fail', $row['status'] );
		$this->assertSame( 'No stock', $row['cause'] );
		$this->assertSame( 'not_reached', $this->status_of( $row, 'checkout_page' ) );
		$this->assertSame( 1, Fake_Step::$calls );
	}

	public function test_a_blocked_line_stops_the_run_as_blocked() {
		Fake_Step::$script['cart_page'] = array( 'blocked', 'Firewall' );

		$row = $this->runner()->run( 'manual' );
		$this->assertSame( 'blocked', $row['status'] );
		$this->assertSame( 'not_reached', $this->status_of( $row, 'checkout_page' ) );
	}

	public function test_a_blocked_line_fix_reaches_the_row() {
		Fake_Step::$script['cart_page'] = array( 'blocked', 'Firewall', 'Allow requests from the site.' );
		$row                            = $this->runner()->run( 'manual' );
		$this->assertSame( 'Allow requests from the site.', $row['fix'] );
		$this->assertSame( '', $row['steps'][0]['fix'] );
	}

	public function test_a_pass_row_has_an_empty_fix() {
		$row = $this->runner()->run( 'manual' );
		$this->assertSame( '', $row['fix'] );
	}

	public function test_a_held_lock_skips_without_calling_a_step() {
		set_transient( Runner::LOCK, 'cart_page', 120 );
		$before = did_action( 'perfchk_run_finished' );
		$row    = $this->runner()->run( 'schedule' );
		$this->assertSame( 'skipped', $row['status'] );
		$this->assertSame( 'Already running', $row['cause'] );
		$this->assertSame( 0, Fake_Step::$calls );
		$this->assertNotFalse( get_transient( Runner::LOCK ), 'The other run keeps its lock.' );
		$this->assertStoredSkip( 'Already running', $before );
	}

	public function test_without_woocommerce_the_run_is_skipped() {
		$before = did_action( 'perfchk_run_finished' );
		$row    = ( new Runner( static fn() => false ) )->run( 'manual' );
		$this->assertSame( 'skipped', $row['status'] );
		$this->assertSame( 'WooCommerce is not active', $row['cause'] );
		$this->assertSame( 0, Fake_Step::$calls );
		$this->assertStoredSkip( 'WooCommerce is not active', $before );
	}

	public function test_without_woocommerce_nothing_is_logged() {
		$file                = wp_tempnam( 'perfchk-log' );
		$this->old_error_log = ini_get( 'error_log' );
		// phpcs:ignore WordPress.PHP.IniSet.Risky
		ini_set( 'error_log', $file );

		( new Runner( static fn() => false ) )->run( 'manual' );

		clearstatcache();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$logged = (string) file_get_contents( $file );
		wp_delete_file( $file );
		$this->assertSame( '', $logged, 'A skipped run logs no error (SPEC §8 F1).' );
	}

	/**
	 * One skipped row was stored with its cause, and the action fired once more.
	 *
	 * @param string $cause  Expected cause.
	 * @param int    $before did_action() before the run.
	 */
	private function assertStoredSkip( string $cause, int $before ): void {
		$rows = Store::results();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'skipped', $rows[0]['status'] );
		$this->assertSame( $cause, $rows[0]['cause'] );
		$this->assertSame( $before + 1, did_action( 'perfchk_run_finished' ) );
	}

	public function test_lock_and_token_are_gone_and_the_action_fired_once() {
		$this->runner()->run( 'manual' );
		$this->assertFalse( get_transient( Runner::LOCK ) );
		$this->assertFalse( get_transient( Token::TRANSIENT ) );
		$this->assertSame( 1, $this->fired );
	}

	public function test_a_throwing_step_fails_the_line_and_cleans_up() {
		Fake_Step::$on_run = static function () {
			throw new \RuntimeException( 'Boom' );
		};

		$row = $this->runner()->run( 'manual' );
		$this->assertSame( 'fail', $row['status'] );
		$this->assertSame( 'Boom', $row['cause'] );
		$this->assertSame( 'fail', $this->status_of( $row, 'add_to_cart' ) );
		$this->assertFalse( get_transient( Runner::LOCK ) );
		$this->assertFalse( get_transient( Token::TRANSIENT ) );
		$this->assertSame( 1, $this->fired );
	}

	public function test_a_run_over_60_seconds_fails_with_the_limit_cause() {
		$clock = 1000.0;

		Fake_Step::$on_run = static function () use ( &$clock ) {
			$clock += 61;
		};

		$now = static function () use ( &$clock ) {
			return $clock;
		};

		$row = $this->runner( $now )->run( 'manual' );
		$this->assertSame( 'fail', $row['status'] );
		$this->assertSame( 'The run took longer than 60 s', $row['cause'] );
		$this->assertSame( 'not_reached', $this->status_of( $row, 'checkout_page' ) );
	}

	public function test_a_run_without_a_path_stores_default() {
		$row = $this->runner()->run( 'manual' );
		$this->assertSame( 'default', $row['path'] );
		$this->assertSame( 'default', Store::results()[0]['path'] );
	}
}
