<?php
/**
 * Runner edge cases: WooCommerce deactivated during a run (SPEC §6.7, §8 F1, §12).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Alert;
use Performant\CheckoutTest\Runner;
use Performant\CheckoutTest\Store;
use Performant\CheckoutTest\Token;
use WP_UnitTestCase;

/**
 * A run that loses WooCommerce part-way is skipped, not failed.
 */
class RunnerEdgeTest extends WP_UnitTestCase {

	/**
	 * Mails captured by pre_wp_mail.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $mails = array();

	/**
	 * How many times the wc_still_active seam was called.
	 *
	 * @var int
	 */
	private int $seam_calls = 0;

	public function set_up() {
		parent::set_up();
		Fake_Step::$script = array();
		Fake_Step::$calls  = 0;
		Fake_Step::$on_run = null;
		delete_option( Store::RESULTS );
		delete_transient( Runner::LOCK );
		$this->mails      = array();
		$this->seam_calls = 0;
		add_filter( 'perfchk_steps', array( $this, 'fake_steps' ) );
		add_filter( 'pre_wp_mail', array( $this, 'capture' ), 10, 2 );
		Alert::register();
		Store::save_settings(
			array(
				'alert_enabled' => true,
				'alert_email'   => 'owner@example.com',
			)
		);
	}

	public function tear_down() {
		delete_transient( Runner::LOCK );
		Token::revoke();
		remove_filter( 'pre_wp_mail', array( $this, 'capture' ), 10 );
		remove_action( 'perfchk_run_finished', array( Alert::class, 'after_run' ), 10 );
		parent::tear_down();
	}

	public function fake_steps() {
		return array( Fake_Step::class );
	}

	/**
	 * Capture the mail instead of sending it.
	 *
	 * @param mixed $pre Value so far.
	 * @return bool
	 */
	public function capture( $pre ) {
		unset( $pre );
		$this->mails[] = array();
		return true;
	}

	/**
	 * The seam: WooCommerce is still active when $active is true.
	 *
	 * @param bool $active Answer to give.
	 */
	private function still_active( bool $active ): callable {
		return function () use ( $active ): bool {
			++$this->seam_calls;
			return $active;
		};
	}

	private function status_of( array $row, string $key ): string {
		foreach ( $row['steps'] as $line ) {
			if ( $key === $line['key'] ) {
				return $line['status'];
			}
		}
		return '';
	}

	public function test_a_failing_run_is_skipped_when_woocommerce_was_deactivated() {
		Fake_Step::$script['cart_page'] = array( 'fail', 'The cart page answered 500' );

		$row = ( new Runner( static fn() => true, null, $this->still_active( false ) ) )->run( 'schedule' );

		$this->assertSame( 'skipped', $row['status'] );
		$this->assertSame( 'WooCommerce was deactivated during the run', $row['cause'] );
		$this->assertSame( 'fail', $this->status_of( $row, 'cart_page' ), 'The lines stay as recorded.' );
		$this->assertSame( 1, $this->seam_calls );
		$this->assertCount( 0, $this->mails, 'A skipped run is not alerted.' );
	}

	public function test_a_failing_run_stays_fail_while_woocommerce_is_active() {
		Fake_Step::$script['cart_page'] = array( 'fail', 'The cart page answered 500' );

		$row = ( new Runner( static fn() => true, null, $this->still_active( true ) ) )->run( 'schedule' );

		$this->assertSame( 'fail', $row['status'] );
		$this->assertSame( 'The cart page answered 500', $row['cause'] );
		$this->assertSame( 1, $this->seam_calls );
		$this->assertCount( 1, $this->mails, 'The same failure with WooCommerce active is alerted.' );
	}

	public function test_a_blocked_run_is_skipped_when_woocommerce_was_deactivated() {
		Fake_Step::$script['cart_page'] = array( 'blocked', 'Firewall' );

		$row = ( new Runner( static fn() => true, null, $this->still_active( false ) ) )->run( 'manual' );

		$this->assertSame( 'skipped', $row['status'] );
		$this->assertCount( 0, $this->mails );
	}

	public function test_the_check_is_never_called_on_a_passing_run() {
		$row = ( new Runner( static fn() => true, null, $this->still_active( false ) ) )->run( 'manual' );

		$this->assertSame( 'pass', $row['status'] );
		$this->assertSame( 0, $this->seam_calls );
	}
}
