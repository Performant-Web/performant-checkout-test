<?php
/**
 * Step thank_you (SPEC §9 #6).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Steps;

/**
 * Opens the test order's order-received page and looks for its order number.
 */
final class ThankYou implements Step {

	/**
	 * The result keys this step produces.
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array( 'thank_you' );
	}

	/**
	 * Run the step.
	 *
	 * @param Context $ctx Run state.
	 * @return array<int, array{key: string, status: string, ms: int, cause: string}>
	 */
	public function run( Context $ctx ): array {
		if ( '' === $ctx->order_received_url ) {
			return array( $this->line( 'fail', 0, 'The checkout did not say where its thank-you page is' ) );
		}
		$page = $ctx->loopback->request( 'GET', $ctx->order_received_url );
		if ( 'pass' !== $page['status'] ) {
			return array( $this->line( $page['status'], $page['ms'], $page['cause'] ) );
		}
		if ( false === strpos( $page['body'], $this->order_number( $ctx->order_id ) ) ) {
			return array( $this->line( 'fail', $page['ms'], 'The thank-you page does not show the order number' ) );
		}
		return array( $this->line( 'pass', $page['ms'], '' ) );
	}

	/**
	 * The number the store shows for the order (a sequential-numbers plugin may change it).
	 *
	 * @param int $order_id Order ID.
	 */
	private function order_number( int $order_id ): string {
		$order = $order_id > 0 ? wc_get_order( $order_id ) : false;
		return $order ? (string) $order->get_order_number() : (string) $order_id;
	}

	/**
	 * Build the result line.
	 *
	 * @param string $status Status.
	 * @param int    $ms     Milliseconds.
	 * @param string $cause  Cause.
	 * @return array{key: string, status: string, ms: int, cause: string}
	 */
	private function line( string $status, int $ms, string $cause ): array {
		return array(
			'key'    => 'thank_you',
			'status' => $status,
			'ms'     => $ms,
			'cause'  => $cause,
		);
	}
}
