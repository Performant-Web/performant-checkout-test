<?php
/**
 * Step checkout_page (SPEC §9 #3).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Steps;

/**
 * Opens the checkout page and tells a classic checkout from a block one.
 */
final class Checkout implements Step {

	/**
	 * The result keys this step produces.
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array( 'checkout_page' );
	}

	/**
	 * Run the step.
	 *
	 * @param Context $ctx Run state.
	 * @return array<int, array{key: string, status: string, ms: int, cause: string, fix: string}>
	 */
	public function run( Context $ctx ): array {
		if ( wc_get_page_id( 'checkout' ) < 1 ) {
			return array( $this->line( 'fail', 0, 'No checkout page is set (WooCommerce → Settings → Advanced)' ) );
		}
		// The test never logs in or creates an account, so a members-only checkout cannot be tested (SPEC §12).
		if ( 'no' === get_option( 'woocommerce_enable_guest_checkout' ) ) {
			return array( $this->needs_login( 0, 'The checkout needs a logged-in customer (guest checkout is off)' ) );
		}
		$page = $ctx->loopback->request( 'GET', wc_get_page_permalink( 'checkout' ) );
		if ( 'pass' !== $page['status'] ) {
			return array( $this->line( $page['status'], $page['ms'], $page['cause'], $page['fix'] ) );
		}
		$body = $page['body'];
		if ( false !== strpos( $body, 'woocommerce-process-checkout-nonce' ) ) {
			$ctx->checkout_html     = $body;
			$ctx->is_block_checkout = false;
			return array( $this->line( 'pass', $page['ms'], '' ) );
		}
		if ( false !== strpos( $body, 'wp-block-woocommerce-checkout' ) ) {
			$ctx->checkout_html     = $body;
			$ctx->is_block_checkout = true;
			return array( $this->line( 'pass', $page['ms'], '' ) );
		}
		// WooCommerce's coming-soon mode shows visitors (and our loopback) this page in place of every page.
		if ( false !== strpos( $body, 'wp-block-woocommerce-coming-soon' ) ) {
			return array( $this->line( 'fail', $page['ms'], 'The store is in coming-soon mode, so visitors see no checkout', 'Launch the store (WooCommerce → Settings → Site visibility)' ) );
		}
		// A membership or other plugin can show a login form in place of the checkout.
		if ( false !== strpos( $body, 'woocommerce-form-login' ) ) {
			return array( $this->needs_login( $page['ms'], 'The checkout page asks the customer to log in' ) );
		}
		// A redirect to the cart (empty session) lands on a page with a cart and no checkout.
		$cart_markers = array( 'wp-block-woocommerce-cart', 'woocommerce-cart-form' );
		foreach ( $cart_markers as $marker ) {
			if ( false !== strpos( $body, $marker ) ) {
				return array( $this->line( 'fail', $page['ms'], 'The checkout sent us back to the cart' ) );
			}
		}
		return array( $this->line( 'fail', $page['ms'], 'The checkout page does not show a checkout' ) );
	}

	/**
	 * The blocked line for a checkout that needs a logged-in customer.
	 *
	 * @param int    $ms    Milliseconds.
	 * @param string $cause Cause.
	 * @return array{key: string, status: string, ms: int, cause: string, fix: string}
	 */
	private function needs_login( int $ms, string $cause ): array {
		return $this->line( 'blocked', $ms, $cause, 'Allow guest checkout (WooCommerce → Settings → Accounts & Privacy) so the test can place an order, or leave the schedule off.' );
	}

	/**
	 * Build the result line.
	 *
	 * @param string $status Status.
	 * @param int    $ms     Milliseconds.
	 * @param string $cause  Cause.
	 * @param string $fix    What to do about it.
	 * @return array{key: string, status: string, ms: int, cause: string, fix: string}
	 */
	private function line( string $status, int $ms, string $cause, string $fix = '' ): array {
		return array(
			'key'    => 'checkout_page',
			'status' => $status,
			'ms'     => $ms,
			'cause'  => $cause,
			'fix'    => $fix,
		);
	}
}
