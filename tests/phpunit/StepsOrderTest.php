<?php
/**
 * Order and ThankYou step tests (SPEC §8 F2, §9 #5 and #6).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Loopback;
use Performant\CheckoutTest\Steps\Context;
use Performant\CheckoutTest\Steps\Order;
use Performant\CheckoutTest\Steps\ThankYou;
use WP_UnitTestCase;

/**
 * Canned pre_http_request answers drive both steps; the requests sent are recorded.
 */
class StepsOrderTest extends WP_UnitTestCase {

	/**
	 * Answers by URL fragment ("POST " prefix for POST).
	 *
	 * @var array<string, array>
	 */
	private array $routes = array();

	/**
	 * Requests sent, in order: array{method, url, args}.
	 *
	 * @var array<int, array{method: string, url: string, args: array}>
	 */
	private array $sent = array();

	public function set_up() {
		parent::set_up();
		$this->routes = array();
		$this->sent   = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				unset( $pre );
				$this->sent[] = array(
					'method' => $args['method'],
					'url'    => $url,
					'args'   => $args,
				);
				foreach ( $this->routes as $needle => $answer ) {
					$is_post = 0 === strpos( $needle, 'POST ' );
					if ( ( 'POST' === $args['method'] ) !== $is_post ) {
						continue;
					}
					if ( false !== strpos( rawurldecode( $url ), str_replace( 'POST ', '', $needle ) ) ) {
						return $answer;
					}
				}
				return $this->answer( 404 );
			},
			10,
			3
		);
	}

	private function answer( int $code, string $body = '' ): array {
		return array(
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'headers'  => array(),
			'body'     => $body,
			'cookies'  => array(),
		);
	}

	private function ctx( bool $block ): Context {
		$ctx                    = new Context( new Loopback( 'tok' ), 42 );
		$ctx->is_block_checkout = $block;
		$ctx->store_api_nonce   = 'n0nce';
		$ctx->checkout_html     = '<input type="hidden" id="woocommerce-process-checkout-nonce" name="woocommerce-process-checkout-nonce" value="abc123" />';
		return $ctx;
	}

	private function received_url(): string {
		return home_url( '/checkout/order-received/123/?key=wc_order_x' );
	}

	private function store_api_success(): string {
		return (string) wp_json_encode(
			array(
				'order_id'       => 123,
				'payment_result' => array( 'redirect_url' => $this->received_url() ),
			)
		);
	}

	private function classic_success(): string {
		return (string) wp_json_encode(
			array(
				'result'   => 'success',
				'order_id' => 123,
				'redirect' => $this->received_url(),
			)
		);
	}

	private function classic_failure( string $messages ): string {
		return (string) wp_json_encode(
			array(
				'result'   => 'failure',
				'messages' => $messages,
			)
		);
	}

	/** The body of the last POST, as an array. */
	private function posted(): array {
		$posts = array_values( array_filter( $this->sent, static fn( $r ) => 'POST' === $r['method'] ) );
		$this->assertNotEmpty( $posts );
		$body = end( $posts )['args']['body'];
		return is_array( $body ) ? $body : (array) json_decode( (string) $body, true );
	}

	public function test_block_success_passes_both_lines() {
		$this->routes = array(
			'POST wc/store/v1/checkout' => $this->answer( 200, $this->store_api_success() ),
			'order-received/123'        => $this->answer( 200, '<li>Order number: <strong>123</strong></li>' ),
		);
		$ctx          = $this->ctx( true );
		$lines        = array_merge( ( new Order() )->run( $ctx ), ( new ThankYou() )->run( $ctx ) );
		$this->assertSame( array( 'order_created', 'thank_you' ), array_column( $lines, 'key' ) );
		$this->assertSame( array( 'pass', 'pass' ), array_column( $lines, 'status' ) );
		$this->assertSame( 123, $ctx->order_id );
		$this->assertSame( $this->received_url(), $ctx->order_received_url );

		$body = $this->posted();
		$this->assertSame( 'performant_test', $body['payment_method'] );
		$this->assertSame( 'checkout-test@example.com', $body['billing_address']['email'] );
		$this->assertArrayHasKey( 'shipping_address', $body );
		$post = array_values( array_filter( $this->sent, static fn( $r ) => 'POST' === $r['method'] ) )[0];
		$this->assertSame( 'n0nce', $post['args']['headers']['Nonce'] );
	}

	public function test_classic_success_passes_both_lines() {
		$this->routes = array(
			'POST wc-ajax=checkout' => $this->answer( 200, $this->classic_success() ),
			'order-received/123'    => $this->answer( 200, 'Order number: 123' ),
		);
		$ctx          = $this->ctx( false );
		$lines        = array_merge( ( new Order() )->run( $ctx ), ( new ThankYou() )->run( $ctx ) );
		$this->assertSame( array( 'pass', 'pass' ), array_column( $lines, 'status' ) );
		$this->assertSame( 123, $ctx->order_id );

		$body = $this->posted();
		$this->assertSame( 'performant_test', $body['payment_method'] );
		$this->assertSame( 'checkout-test@example.com', $body['billing_email'] );
		$this->assertSame( 'abc123', $body['woocommerce-process-checkout-nonce'] );
		$this->assertSame( '1', (string) $body['terms'] );
	}

	public function test_store_api_error_message_is_verbatim() {
		$this->routes = array(
			'POST wc/store/v1/checkout' => $this->answer( 400, '{"code":"woocommerce_rest_checkout_invalid","message":"You must be logged in to checkout."}' ),
		);
		$ctx          = $this->ctx( true );
		$lines        = ( new Order() )->run( $ctx );
		$this->assertSame( 'fail', $lines[0]['status'] );
		$this->assertSame( 'You must be logged in to checkout.', $lines[0]['cause'] );
		$this->assertSame( 0, $ctx->order_id );
	}

	public function test_classic_required_field_is_named() {
		$this->routes = array(
			'POST wc-ajax=checkout' => $this->answer( 200, $this->classic_failure( '<ul class="woocommerce-error" role="alert"><li data-id="billing_vat"><strong>Billing VAT number</strong> is a required field.</li></ul>' ) ),
		);
		$lines        = ( new Order() )->run( $this->ctx( false ) );
		$this->assertSame( 'fail', $lines[0]['status'] );
		$this->assertSame( 'Checkout needs a field we cannot fill: Billing VAT number', $lines[0]['cause'] );
	}

	public function test_classic_other_error_is_verbatim_text() {
		$this->routes = array(
			'POST wc-ajax=checkout' => $this->answer( 200, $this->classic_failure( '<ul class="woocommerce-error"><li>Please read and accept the terms.</li></ul>' ) ),
		);
		$lines        = ( new Order() )->run( $this->ctx( false ) );
		$this->assertSame( 'Please read and accept the terms.', $lines[0]['cause'] );
	}

	public function test_address_filter_changes_what_is_sent() {
		add_filter(
			'perfchk_address',
			static function ( array $address ): array {
				$address['postcode'] = 'ZZ1 1ZZ';
				return $address;
			}
		);
		$this->routes = array(
			'POST wc/store/v1/checkout' => $this->answer( 400, '{"message":"x"}' ),
		);
		( new Order() )->run( $this->ctx( true ) );
		$body = $this->posted();
		$this->assertSame( 'ZZ1 1ZZ', $body['billing_address']['postcode'] );
		$this->assertSame( 'ZZ1 1ZZ', $body['shipping_address']['postcode'] );
	}

	public function test_address_defaults() {
		$address = Order::address();
		$this->assertSame( 'Checkout', $address['first_name'] );
		$this->assertSame( 'Test', $address['last_name'] );
		$this->assertSame( 'checkout-test@example.com', $address['email'] );
		$this->assertSame( WC()->countries->get_base_country(), $address['country'] );
	}

	public function test_thank_you_404_fails() {
		$ctx                     = $this->ctx( true );
		$ctx->order_id           = 123;
		$ctx->order_received_url = $this->received_url();
		$lines                   = ( new ThankYou() )->run( $ctx );
		$this->assertSame( 'thank_you', $lines[0]['key'] );
		$this->assertSame( 'fail', $lines[0]['status'] );
		$this->assertSame( 'HTTP 404', $lines[0]['cause'] );
	}

	public function test_thank_you_without_order_number_fails() {
		$this->routes            = array( 'order-received/123' => $this->answer( 200, 'Hello' ) );
		$ctx                     = $this->ctx( true );
		$ctx->order_id           = 123;
		$ctx->order_received_url = $this->received_url();
		$lines                   = ( new ThankYou() )->run( $ctx );
		$this->assertSame( 'fail', $lines[0]['status'] );
	}

	/** A store with coupons on and one published coupon: the test order must still carry none. */
	private function store_with_a_coupon(): void {
		update_option( 'woocommerce_enable_coupons', 'yes' );
		$coupon = new \WC_Coupon();
		$coupon->set_code( 'SAVE10' );
		$coupon->set_discount_type( 'percent' );
		$coupon->set_amount( 10 );
		$coupon->save();
		$this->assertNotEmpty( wc_get_coupon_id_by_code( 'SAVE10' ) );
	}

	public function test_block_order_sends_no_coupon_when_the_store_has_one() {
		$this->store_with_a_coupon();
		$this->routes = array(
			'POST wc/store/v1/checkout' => $this->answer( 400, '{"message":"x"}' ),
		);
		( new Order() )->run( $this->ctx( true ) );

		$body = $this->posted();
		$this->assertArrayNotHasKey( 'coupons', $body );
		$this->assertArrayNotHasKey( 'coupon_code', $body );
	}

	public function test_classic_order_sends_no_coupon_when_the_store_has_one() {
		$this->store_with_a_coupon();
		$this->routes = array(
			'POST wc-ajax=checkout' => $this->answer( 200, $this->classic_failure( '<ul><li>x</li></ul>' ) ),
		);
		( new Order() )->run( $this->ctx( false ) );

		$body = $this->posted();
		$this->assertArrayNotHasKey( 'coupon_code', $body );
		$this->assertArrayNotHasKey( 'coupons', $body );
	}
}
