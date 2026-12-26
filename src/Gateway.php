<?php
/**
 * The test payment gateway's wiring (SPEC §9 #8).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

use Performant\CheckoutTest\Gateway\Method;

/**
 * Adds the performant_test gateway only to a request carrying a valid run token, marks the order that
 * request creates, and registers the status the order ends in. Without the token header every filter
 * returns at once and makes no query.
 */
final class Gateway {

	public const ID         = 'performant_test';
	public const STATUS     = 'wc-perfchk-test';
	public const ORDER_META = '_perfchk_test';

	/**
	 * Hook the filters.
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'register_status' ) );
		add_filter( 'wc_order_statuses', array( self::class, 'add_status' ) );
		add_filter( 'woocommerce_payment_gateways', array( self::class, 'add_gateway' ) );
		add_action( 'woocommerce_checkout_create_order', array( self::class, 'mark_order' ) );
		add_action( 'woocommerce_store_api_checkout_update_order_from_request', array( self::class, 'mark_order' ) );
		add_filter( 'perfchk_is_test_order', array( self::class, 'is_test_order' ), 10, 2 );
		add_filter( 'perfchk_skip_hook', array( self::class, 'skip_hook' ), 10, 3 );
	}

	/**
	 * Register the order status the test order ends in. Hiding it from Orders and Analytics is Cleanup's job.
	 */
	public static function register_status(): void {
		register_post_status(
			self::STATUS,
			array(
				'label'                     => _x( 'Checkout test', 'order status', 'performant-checkout-test' ),
				'public'                    => false,
				'exclude_from_search'       => true,
				'show_in_admin_all_list'    => false,
				'show_in_admin_status_list' => false,
			)
		);
	}

	/**
	 * Let WooCommerce accept the status.
	 *
	 * @param mixed $statuses Order statuses.
	 * @return mixed
	 */
	public static function add_status( $statuses ) {
		if ( is_array( $statuses ) ) {
			$statuses[ self::STATUS ] = _x( 'Checkout test', 'order status', 'performant-checkout-test' );
		}
		return $statuses;
	}

	/**
	 * Add the gateway class, only for a request with a valid token.
	 *
	 * @param mixed $gateways Gateway class names or objects.
	 * @return mixed
	 */
	public static function add_gateway( $gateways ) {
		if ( is_array( $gateways ) && Token::request_is_test() ) {
			$gateways[] = Method::class;
		}
		return $gateways;
	}

	/**
	 * Mark the order before its first save, when the request carries a valid token.
	 *
	 * @param \WC_Order $order The order being created.
	 */
	public static function mark_order( $order ): void {
		if ( $order instanceof \WC_Order && Token::request_is_test() ) {
			$order->update_meta_data( self::ORDER_META, '1' );
		}
	}

	/**
	 * Whether an order is the plugin's test order. Order-number plugins read this through
	 * apply_filters( 'perfchk_is_test_order', false, $order ) so a test order never uses a real number.
	 *
	 * @param mixed $is_test Current answer.
	 * @param mixed $order   The order.
	 * @return bool
	 */
	public static function is_test_order( $is_test, $order = null ): bool {
		if ( $order instanceof \WC_Order && '1' === (string) $order->get_meta( self::ORDER_META ) ) {
			return true;
		}
		return (bool) $is_test;
	}

	/**
	 * Answer the perfchk_skip_hook filter: true when the order is the plugin's test order.
	 *
	 * Another plugin calls this at the top of an order-hook callback and returns early on true:
	 *
	 *     if ( apply_filters( 'perfchk_skip_hook', false, 'woocommerce_order_status_changed', $order ) ) {
	 *         return;
	 *     }
	 *
	 * A WC_Order object costs no query; an order ID costs one wc_get_order().
	 *
	 * @param mixed  $skip      Current answer; a true is never turned back to false.
	 * @param string $hook_name The hook the caller is about to handle.
	 * @param mixed  $order     A WC_Order or an order ID.
	 * @return bool
	 */
	public static function skip_hook( $skip, $hook_name = '', $order = null ): bool {
		unset( $hook_name );
		if ( $skip ) {
			return true;
		}
		if ( is_numeric( $order ) && function_exists( 'wc_get_order' ) ) {
			$order = wc_get_order( (int) $order );
		}
		if ( ! $order instanceof \WC_Order ) {
			return false;
		}
		return self::STATUS === 'wc-' . $order->get_status( 'edit' ) || '1' === (string) $order->get_meta( self::ORDER_META );
	}
}
