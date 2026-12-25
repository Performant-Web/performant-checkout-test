<?php
/**
 * The state one run passes from step to step.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Steps;

use Performant\CheckoutTest\Loopback;

/**
 * Holds the loopback, the product and what earlier steps found for later ones.
 */
final class Context {

	/**
	 * The loopback client for this run.
	 *
	 * @var Loopback
	 */
	public Loopback $loopback;

	/**
	 * The hidden test product's ID.
	 *
	 * @var int
	 */
	public int $product_id;

	/**
	 * The checkout page HTML.
	 *
	 * @var string
	 */
	public string $checkout_html = '';

	/**
	 * Whether the checkout is the block checkout.
	 *
	 * @var bool
	 */
	public bool $is_block_checkout = false;

	/**
	 * The Store API nonce, for the block checkout.
	 *
	 * @var string
	 */
	public string $store_api_nonce = '';

	/**
	 * The test order's ID, 0 until created.
	 *
	 * @var int
	 */
	public int $order_id = 0;

	/**
	 * The order-received URL, empty until the order exists.
	 *
	 * @var string
	 */
	public string $order_received_url = '';

	/**
	 * Constructor.
	 *
	 * @param Loopback $loopback   The loopback client.
	 * @param int      $product_id The test product's ID.
	 */
	public function __construct( Loopback $loopback, int $product_id ) {
		$this->loopback   = $loopback;
		$this->product_id = $product_id;
	}
}
