<?php
/**
 * A sequential-numbers plugin, reduced to what SPEC §6.5 needs: a counter that gives each order the next number.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

/**
 * Numbers every new order from an option counter, except an order the plugin marks as a test order
 * through the perfchk_is_test_order filter (the contract in Gateway::is_test_order()).
 */
class Fake_Order_Numbers {

	public const OPTION = 'perfchk_test_order_number';
	public const META   = '_perfchk_test_order_number';

	/**
	 * Hook the numbering on WooCommerce's new-order action.
	 */
	public static function register(): void {
		add_action( 'woocommerce_new_order', array( self::class, 'number_order' ), 10, 2 );
	}

	/**
	 * Remove the numbering hook.
	 */
	public static function unregister(): void {
		remove_action( 'woocommerce_new_order', array( self::class, 'number_order' ), 10 );
	}

	/**
	 * Give the order the next number, unless the order is a test order.
	 *
	 * @param int                  $order_id The new order's ID.
	 * @param \WC_Order|mixed|null $order    The new order.
	 */
	public static function number_order( $order_id, $order = null ): void {
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		if ( apply_filters( 'perfchk_is_test_order', false, $order ) ) {
			return;
		}
		$next = self::current() + 1;
		update_option( self::OPTION, $next, false );
		$order->update_meta_data( self::META, (string) $next );
		$order->save();
	}

	/**
	 * The last number handed out.
	 *
	 * @return int
	 */
	public static function current(): int {
		return (int) get_option( self::OPTION, 0 );
	}
}
