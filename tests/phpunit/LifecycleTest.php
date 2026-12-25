<?php
/**
 * Lifecycle tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Lifecycle;
use Performant\CheckoutTest\Store;
use WP_UnitTestCase;

/**
 * Covers deactivation.
 */
class LifecycleTest extends WP_UnitTestCase {

	public function test_deactivation_clears_the_event_and_transients_and_keeps_options() {
		Store::save_settings( array( 'schedule' => 'daily' ) );
		Store::set_product_id( 5 );
		wp_schedule_event( time() + 60, 'daily', 'perfchk_run' );
		set_transient( 'perfchk_lock', 1, 60 );
		set_transient( 'perfchk_token', 'x', 60 );

		Lifecycle::deactivate();

		$this->assertFalse( wp_next_scheduled( 'perfchk_run' ) );
		$this->assertFalse( get_transient( 'perfchk_lock' ) );
		$this->assertFalse( get_transient( 'perfchk_token' ) );
		$this->assertSame( 'daily', Store::schedule() );
		$this->assertSame( 5, Store::product_id() );
	}

	public function test_deactivation_clears_the_sweep() {
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'perfchk_sweep' );
		wp_schedule_single_event( time() + 300, 'perfchk_sweep' );

		Lifecycle::deactivate();

		$this->assertFalse( wp_next_scheduled( 'perfchk_sweep' ) );
	}
}
