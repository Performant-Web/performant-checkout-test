<?php
/**
 * The performant_test payment method (SPEC §9 #8).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Gateway;

use Performant\CheckoutTest\Gateway;

/**
 * Takes no payment and contacts nobody. Loaded only inside the woocommerce_payment_gateways filter, so
 * nothing here extends a WooCommerce class when WooCommerce is absent.
 */
final class Method extends \WC_Payment_Gateway {

	/**
	 * Set the identity. No settings form; always enabled in code.
	 */
	public function __construct() {
		$this->id                 = Gateway::ID;
		$this->method_title       = __( 'Checkout test', 'performant-checkout-test' );
		$this->method_description = __( 'Used by the scheduled checkout test only. It never takes a payment.', 'performant-checkout-test' );
		$this->title              = $this->method_title;
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->form_fields        = array();
		$this->enabled            = 'yes';
	}

	/**
	 * Mark the order as a test and return success. Never calls payment_complete(): no stock change, no paid-order emails.
	 *
	 * @param int $order_id Order ID.
	 * @return array<string, string>
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return array( 'result' => 'failure' );
		}
		$order->update_status( Gateway::STATUS );
		return array(
			'result'   => 'success',
			'redirect' => $this->get_return_url( $order ),
		);
	}
}
