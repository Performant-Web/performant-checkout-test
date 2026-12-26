<?php
/**
 * The perfchk_skip_hook filter and the order hooks that fire on a test order (SPEC §9, §15 item 2).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Gateway;
use WC_Order;
use WP_UnitTestCase;

/**
 * Covers the filter's answers, its query cost, and the hooks a test order fires.
 */
class SkipHookTest extends WP_UnitTestCase {

	private const HOOKS = array(
		'woocommerce_new_order',
		'woocommerce_checkout_order_processed',
		'woocommerce_order_status_changed',
		'woocommerce_payment_complete',
		'woocommerce_order_status_processing',
		'woocommerce_order_status_completed',
	);

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		Gateway::register();
		Gateway::register_status();
	}

	/**
	 * Create an order the way Steps\Order ends up with one: saved with the marker, then moved to the test status.
	 *
	 * @param bool $test Whether it is a test order.
	 * @return WC_Order
	 */
	private function new_order( bool $test ): WC_Order {
		$order = new WC_Order();
		if ( $test ) {
			$order->update_meta_data( Gateway::ORDER_META, '1' );
		}
		$order->save();
		if ( $test ) {
			$order->update_status( Gateway::STATUS );
		}
		return $order;
	}

	private function skip( $in, $order ) {
		return apply_filters( 'perfchk_skip_hook', $in, 'woocommerce_order_status_changed', $order );
	}

	public function test_true_for_a_test_order_by_object_and_id() {
		$order = $this->new_order( true );

		$this->assertTrue( $this->skip( false, $order ) );
		$this->assertTrue( $this->skip( false, $order->get_id() ) );
	}

	public function test_false_for_an_ordinary_order_and_true_stays_true() {
		$order = $this->new_order( false );

		$this->assertFalse( $this->skip( false, $order ) );
		$this->assertFalse( $this->skip( false, $order->get_id() ) );
		$this->assertTrue( $this->skip( true, $order ) );
	}

	public function test_an_object_costs_no_query() {
		global $wpdb;
		$order  = $this->new_order( true );
		$before = $wpdb->num_queries;

		$this->skip( false, $order );

		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_hooks_that_fire_on_a_test_order() {
		$fired = array();
		foreach ( self::HOOKS as $hook ) {
			add_action(
				$hook,
				static function () use ( &$fired, $hook ) {
					$fired[ $hook ] = true;
				},
				10,
				0
			);
		}

		$this->new_order( true );

		// SPEC §15 item 2. The checkout-processed hook belongs to the classic form, not to saving the order.
		$this->assertSame(
			array( 'woocommerce_new_order', 'woocommerce_order_status_changed' ),
			array_keys( $fired )
		);
	}
}
