<?php
/**
 * Steps add_to_cart and cart_page (SPEC §9 #2).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Steps;

/**
 * Adds the test product through the Store API (as the block checkout does), then opens the cart page.
 */
final class Cart implements Step {

	/**
	 * The result keys this step produces.
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array( 'add_to_cart', 'cart_page' );
	}

	/**
	 * Run the step.
	 *
	 * @param Context $ctx Run state.
	 * @return array<int, array{key: string, status: string, ms: int, cause: string, fix: string}>
	 */
	public function run( Context $ctx ): array {
		$add = $this->add_to_cart( $ctx );
		if ( 'pass' !== $add['status'] ) {
			return array( $add );
		}
		return array( $add, $this->cart_page( $ctx ) );
	}

	/**
	 * Start the session, read the nonce and add the product.
	 *
	 * @param Context $ctx Run state.
	 * @return array{key: string, status: string, ms: int, cause: string, fix: string}
	 */
	private function add_to_cart( Context $ctx ): array {
		$start = $ctx->loopback->request( 'GET', rest_url( 'wc/store/v1/cart' ) );
		$ms    = $start['ms'];
		if ( 'pass' !== $start['status'] ) {
			return $this->line( 'add_to_cart', $start['status'], $ms, $start['cause'], $start['fix'] );
		}
		$ctx->store_api_nonce = $this->nonce( $start['headers'] );

		$add  = $ctx->loopback->request(
			'POST',
			rest_url( 'wc/store/v1/cart/add-item' ),
			array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'Nonce'        => $ctx->store_api_nonce,
				),
				'body'    => (string) wp_json_encode(
					array(
						'id'       => $ctx->product_id,
						'quantity' => 1,
					)
				),
			)
		);
		$ms  += $add['ms'];
		$data = json_decode( $add['body'], true );
		if ( 'pass' !== $add['status'] ) {
			$cause = is_array( $data ) && ! empty( $data['message'] ) ? (string) $data['message'] : $add['cause'];
			return $this->line( 'add_to_cart', $add['status'], $ms, $cause, $add['fix'] );
		}
		if ( ! $this->cart_has_product( $data, $ctx->product_id ) ) {
			return $this->line( 'add_to_cart', 'fail', $ms, 'The cart does not hold the test product after adding it' );
		}
		return $this->line( 'add_to_cart', 'pass', $ms, '' );
	}

	/**
	 * Open the cart page.
	 *
	 * @param Context $ctx Run state.
	 * @return array{key: string, status: string, ms: int, cause: string, fix: string}
	 */
	private function cart_page( Context $ctx ): array {
		if ( wc_get_page_id( 'cart' ) < 1 ) {
			return $this->line( 'cart_page', 'fail', 0, 'No cart page is set (WooCommerce → Settings → Advanced)' );
		}
		$page = $ctx->loopback->request( 'GET', wc_get_page_permalink( 'cart' ) );
		return $this->line( 'cart_page', $page['status'], $page['ms'], $page['cause'], $page['fix'] );
	}

	/**
	 * The Nonce response header, whatever its case.
	 *
	 * @param array<string,mixed> $headers Response headers.
	 */
	private function nonce( array $headers ): string {
		foreach ( $headers as $name => $value ) {
			if ( 'nonce' === strtolower( (string) $name ) ) {
				return (string) ( is_array( $value ) ? reset( $value ) : $value );
			}
		}
		return '';
	}

	/**
	 * Whether the Store API cart answer lists the product.
	 *
	 * @param mixed $data Decoded JSON.
	 * @param int   $id   Product ID.
	 */
	private function cart_has_product( $data, int $id ): bool {
		if ( ! is_array( $data ) || ! isset( $data['items'] ) || ! is_array( $data['items'] ) ) {
			return false;
		}
		foreach ( $data['items'] as $item ) {
			if ( is_array( $item ) && (int) ( $item['id'] ?? 0 ) === $id ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build a result line.
	 *
	 * @param string $key    Result key.
	 * @param string $status Status.
	 * @param int    $ms     Milliseconds.
	 * @param string $cause  Cause.
	 * @param string $fix    What to do about it.
	 * @return array{key: string, status: string, ms: int, cause: string, fix: string}
	 */
	private function line( string $key, string $status, int $ms, string $cause, string $fix = '' ): array {
		return array(
			'key'    => $key,
			'status' => $status,
			'ms'     => $ms,
			'cause'  => $cause,
			'fix'    => $fix,
		);
	}
}
