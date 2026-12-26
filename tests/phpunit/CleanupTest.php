<?php
/**
 * Cleanup tests.
 *
 * @package Performant\CheckoutTest
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The tests fire WooCommerce's own filter.

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Cleanup;
use Performant\CheckoutTest\Gateway;
use WP_UnitTestCase;

/**
 * Covers deleting test orders, the sweeper and the Analytics exclusion (SPEC §12 F3).
 */
class CleanupTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'wc_create_order' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		Gateway::register_status();
		wp_clear_scheduled_hook( Cleanup::SWEEP_HOOK );
	}

	public function tear_down() {
		wp_clear_scheduled_hook( Cleanup::SWEEP_HOOK );
		parent::tear_down();
	}

	private function order( bool $test, int $age_seconds = 0 ): int {
		$order = wc_create_order();
		if ( $test ) {
			$order->update_meta_data( Gateway::ORDER_META, '1' );
		}
		$order->set_date_created( time() - $age_seconds );
		$order->save();
		return $order->get_id();
	}

	private function exists( int $id ): bool {
		return wc_get_order( $id ) instanceof \WC_Order;
	}

	public function test_run_finished_deletes_the_test_order_and_keeps_a_normal_one() {
		$test   = $this->order( true );
		$normal = $this->order( false );

		do_action( 'perfchk_run_finished', array( 'status' => 'pass' ) );

		$this->assertFalse( $this->exists( $test ) );
		$this->assertTrue( $this->exists( $normal ) );
		$this->assertNotFalse( wp_next_scheduled( Cleanup::SWEEP_HOOK ) );
	}

	public function test_a_cut_off_order_in_another_status_is_deleted_too() {
		$order = wc_get_order( $this->order( true ) );
		$order->set_status( 'pending' );
		$order->save();

		Cleanup::after_run();

		$this->assertFalse( $this->exists( $order->get_id() ) );
	}

	public function test_orders_in_the_test_and_draft_statuses_are_deleted() {
		// "any" leaves these two out: the test status is registered with exclude_from_search, the draft is internal.
		$ids = array();
		foreach ( array( Gateway::STATUS, 'wc-checkout-draft' ) as $status ) {
			$order = wc_get_order( $this->order( true ) );
			$order->set_status( $status );
			$order->save();
			$ids[] = $order->get_id();
		}

		Cleanup::after_run();

		foreach ( $ids as $id ) {
			$this->assertFalse( $this->exists( $id ), 'order ' . $id );
		}
	}

	public function test_a_sweep_deletes_the_20_oldest_and_schedules_another_batch() {
		$ids = array();
		for ( $i = 0; $i < 100; $i++ ) {
			// The first made is the oldest.
			$ids[] = $this->order( true, 2 * DAY_IN_SECONDS + ( 100 - $i ) * HOUR_IN_SECONDS );
		}
		$recent = $this->order( true, HOUR_IN_SECONDS );
		$normal = $this->order( false, 5 * DAY_IN_SECONDS );

		Cleanup::sweep();

		$left = array_filter( $ids, array( $this, 'exists' ) );
		$this->assertCount( 80, $left );
		$this->assertSame( array_slice( $ids, 20 ), array_values( $left ) );
		$this->assertTrue( $this->exists( $recent ) );
		$this->assertTrue( $this->exists( $normal ) );
		$next = wp_next_scheduled( Cleanup::SWEEP_HOOK );
		$this->assertNotFalse( $next );
		$this->assertGreaterThan( time(), $next );
		$this->assertLessThanOrEqual( time() + 5 * MINUTE_IN_SECONDS, $next );
	}

	public function test_a_partial_sweep_schedules_nothing_more() {
		$old = $this->order( true, 2 * DAY_IN_SECONDS );

		Cleanup::sweep();

		$this->assertFalse( $this->exists( $old ) );
		$this->assertFalse( wp_next_scheduled( Cleanup::SWEEP_HOOK ) );
	}

	public function test_test_orders_are_hidden_from_analytics_and_the_orders_list() {
		$this->assertContains( 'perfchk-test', apply_filters( 'woocommerce_analytics_excluded_statuses', array() ) );
		$this->assertContains( 'wc-perfchk-test', get_post_stati( array( 'show_in_admin_all_list' => false ) ) );
	}
}
