<?php
/**
 * Order-number tests: a test order leaves a sequential-numbers counter unchanged (SPEC §6.5, §8 F3, §15 item 3).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Gateway;
use WC_Order;
use WP_UnitTestCase;

/**
 * Covers the order-number fixture and WooCommerce's own order ID after a test order.
 */
class OrderNumberTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		Gateway::register();
		delete_option( Fake_Order_Numbers::OPTION );
		Fake_Order_Numbers::register();
	}

	public function tear_down() {
		Fake_Order_Numbers::unregister();
		delete_option( Fake_Order_Numbers::OPTION );
		parent::tear_down();
	}

	/**
	 * Create and save a new order, marked as a test order before its first save when $test is true.
	 *
	 * @param bool $test Whether the order is a test order.
	 * @return WC_Order
	 */
	private function new_order( bool $test ): WC_Order {
		$order = new WC_Order();
		if ( $test ) {
			$order->update_meta_data( Gateway::ORDER_META, '1' );
		}
		$order->save();
		return $order;
	}

	public function test_test_order_leaves_the_counter_unchanged() {
		$order = $this->new_order( true );

		$this->assertSame( 0, Fake_Order_Numbers::current() );
		$this->assertSame( '', (string) $order->get_meta( Fake_Order_Numbers::META ) );
	}

	public function test_normal_order_advances_the_counter_by_one() {
		$order = $this->new_order( false );

		$this->assertSame( 1, Fake_Order_Numbers::current() );
		$this->assertSame( '1', (string) $order->get_meta( Fake_Order_Numbers::META ) );
	}

	public function test_woocommerce_order_id_advances_by_one_per_test_order() {
		$before = $this->new_order( false )->get_id();
		$test   = $this->new_order( true )->get_id();
		$after  = $this->new_order( false )->get_id();

		// The gap WooCommerce's own ID counter leaves for one test order, documented in SPEC §8 F3.
		$this->assertSame( $before + 1, $test, 'The test order takes the next WooCommerce ID.' );
		$this->assertSame( $test + 1, $after, 'The next normal order takes the ID after the test order.' );
	}
}
