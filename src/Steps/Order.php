<?php
/**
 * Step order_created (SPEC §9 #5).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Steps;

use Performant\CheckoutTest\Gateway;

/**
 * Places the test order with the test gateway, through the Store API (block checkout) or wc-ajax (classic).
 */
final class Order implements Step {

	/**
	 * The result keys this step produces.
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array( 'order_created' );
	}

	/**
	 * The test customer: a fake name, a reserved-domain email and the store's own address (SPEC §13).
	 *
	 * @return array<string, string>
	 */
	public static function address(): array {
		$countries = WC()->countries;
		$address   = array(
			'first_name' => 'Checkout',
			'last_name'  => 'Test',
			'company'    => '',
			'address_1'  => (string) $countries->get_base_address(),
			'address_2'  => (string) $countries->get_base_address_2(),
			'city'       => (string) $countries->get_base_city(),
			'state'      => (string) $countries->get_base_state(),
			'postcode'   => (string) $countries->get_base_postcode(),
			'country'    => (string) $countries->get_base_country(),
			'email'      => 'checkout-test@example.com',
			'phone'      => '0000000000',
		);
		/**
		 * Filters the address the checkout test orders with (it is also used for shipping rates).
		 *
		 * @param array<string, string> $address first_name, last_name, company, address_1, address_2, city, state, postcode, country, email, phone.
		 */
		$filtered = (array) apply_filters( 'perfchk_address', $address );
		return array_map( 'strval', array_merge( $address, $filtered ) );
	}

	/**
	 * Run the step.
	 *
	 * @param Context $ctx Run state.
	 * @return array<int, array{key: string, status: string, ms: int, cause: string}>
	 */
	public function run( Context $ctx ): array {
		$answer = $ctx->is_block_checkout ? $this->store_api( $ctx ) : $this->classic( $ctx );
		$data   = json_decode( $answer['body'], true );
		$data   = is_array( $data ) ? $data : array();
		$url    = (string) ( $data['payment_result']['redirect_url'] ?? $data['redirect'] ?? '' );
		$id     = (int) ( $data['order_id'] ?? ( preg_match( '#order-received/(\d+)#', $url, $m ) ? $m[1] : 0 ) );
		$failed = 'pass' !== $answer['status'] || ( isset( $data['result'] ) && 'success' !== $data['result'] );

		if ( $failed || $id < 1 ) {
			$woo = $this->woo_text( $data );
			if ( '' === $woo && 'blocked' === $answer['status'] ) {
				return array( $this->line( 'blocked', $answer['ms'], $answer['cause'] ) );
			}
			return array( $this->line( 'fail', $answer['ms'], $this->cause( $woo, $answer['cause'] ) ) );
		}
		$ctx->order_id           = $id;
		$ctx->order_received_url = $url;
		return array( $this->line( 'pass', $answer['ms'], '' ) );
	}

	/**
	 * Place the order through the Store API, as the block checkout does.
	 *
	 * @param Context $ctx Run state.
	 * @return array{status: string, code: int, ms: int, cause: string, fix: string, body: string, headers: array<string,mixed>}
	 */
	private function store_api( Context $ctx ): array {
		$address  = self::address();
		$shipping = $address;
		unset( $shipping['email'] );
		return $ctx->loopback->request(
			'POST',
			rest_url( 'wc/store/v1/checkout' ),
			array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'Nonce'        => $ctx->store_api_nonce,
				),
				'body'    => (string) wp_json_encode(
					array(
						'billing_address'  => $address,
						'shipping_address' => $shipping,
						'payment_method'   => Gateway::ID,
					)
				),
			)
		);
	}

	/**
	 * Place the order through wc-ajax=checkout, as the classic checkout form does.
	 *
	 * @param Context $ctx Run state.
	 * @return array{status: string, code: int, ms: int, cause: string, fix: string, body: string, headers: array<string,mixed>}
	 */
	private function classic( Context $ctx ): array {
		$fields = array();
		foreach ( self::address() as $name => $value ) {
			$fields[ 'billing_' . $name ] = $value;
			if ( 'email' !== $name && 'phone' !== $name ) {
				$fields[ 'shipping_' . $name ] = $value;
			}
		}
		$fields['payment_method']                     = Gateway::ID;
		$fields['terms']                              = '1';
		$fields['woocommerce-process-checkout-nonce'] = $this->classic_nonce( $ctx->checkout_html );
		return $ctx->loopback->request(
			'POST',
			add_query_arg( 'wc-ajax', 'checkout', home_url( '/' ) ),
			array( 'body' => $fields )
		);
	}

	/**
	 * The checkout form's nonce, read from the page the Checkout step fetched.
	 *
	 * @param string $html Checkout page HTML.
	 */
	private function classic_nonce( string $html ): string {
		if ( preg_match( '/<input[^>]*name=["\']woocommerce-process-checkout-nonce["\'][^>]*>/i', $html, $input )
			&& preg_match( '/value=["\']([^"\']*)["\']/i', $input[0], $value ) ) {
			return $value[1];
		}
		return '';
	}

	/**
	 * WooCommerce's own error text: the Store API's message, or the classic messages HTML as text.
	 *
	 * @param array<string, mixed> $data Decoded answer.
	 */
	private function woo_text( array $data ): string {
		if ( ! empty( $data['message'] ) && is_string( $data['message'] ) ) {
			return $data['message'];
		}
		if ( ! empty( $data['messages'] ) && is_string( $data['messages'] ) ) {
			return trim( (string) preg_replace( '/\s+/', ' ', html_entity_decode( wp_strip_all_tags( $data['messages'] ), ENT_QUOTES ) ) );
		}
		return '';
	}

	/**
	 * The cause: WooCommerce's text verbatim, except a required field we cannot fill is named (SPEC §12).
	 *
	 * @param string $text     WooCommerce's error text, or empty.
	 * @param string $fallback The loopback's classification.
	 */
	private function cause( string $text, string $fallback ): string {
		if ( preg_match( '/^(.+?) is a required field\.?/u', $text, $field ) ) {
			return 'Checkout needs a field we cannot fill: ' . $field[1];
		}
		if ( '' !== $text ) {
			return $text;
		}
		return '' !== $fallback ? $fallback : 'The checkout answered without an order';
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
			'key'    => 'order_created',
			'status' => $status,
			'ms'     => $ms,
			'cause'  => $cause,
		);
	}
}
