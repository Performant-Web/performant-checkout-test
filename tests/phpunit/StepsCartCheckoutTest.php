<?php
/**
 * Cart and Checkout step tests (SPEC §12 F2).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Loopback;
use Performant\CheckoutTest\Steps\Cart;
use Performant\CheckoutTest\Steps\Checkout;
use Performant\CheckoutTest\Steps\Context;
use WP_UnitTestCase;

/**
 * Canned pre_http_request answers drive both steps.
 */
class StepsCartCheckoutTest extends WP_UnitTestCase {

	/**
	 * Answers by URL fragment.
	 *
	 * @var array<string, array>
	 */
	private array $routes = array();

	public function set_up() {
		parent::set_up();
		$this->routes = array();
		foreach ( array( 'cart', 'checkout' ) as $page ) {
			update_option( "woocommerce_{$page}_page_id", self::factory()->post->create( array( 'post_type' => 'page' ) ) );
		}
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				unset( $pre );
				foreach ( $this->routes as $needle => $answer ) {
					$is_post = false !== strpos( $needle, 'POST ' );
					if ( ( 'POST' === $args['method'] ) !== $is_post ) {
						continue;
					}
					if ( false !== strpos( rawurldecode( $url ), trim( str_replace( 'POST ', '', $needle ) ) ) ) {
						return $answer;
					}
				}
				return $this->answer( 404 );
			},
			10,
			3
		);
	}

	private function answer( int $code, string $body = '', array $headers = array() ): array {
		return array(
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'headers'  => $headers,
			'body'     => $body,
			'cookies'  => array(),
		);
	}

	private function ctx(): Context {
		return new Context( new Loopback( 'tok' ), 42 );
	}

	private function happy_cart(): void {
		$cart_url     = wc_get_page_permalink( 'cart' );
		$this->routes = array(
			'POST wc/store/v1/cart/add-item' => $this->answer( 200, '{"items":[{"id":42}]}' ),
			'wc/store/v1/cart'               => $this->answer( 200, '{}', array( 'nonce' => 'n0nce' ) ),
			$cart_url                        => $this->answer( 200, 'cart' ),
		);
	}

	public function test_cart_happy_path_sets_nonce() {
		$this->happy_cart();
		$ctx   = $this->ctx();
		$lines = ( new Cart() )->run( $ctx );
		$this->assertSame( array( 'add_to_cart', 'cart_page' ), array_column( $lines, 'key' ) );
		$this->assertSame( array( 'pass', 'pass' ), array_column( $lines, 'status' ) );
		$this->assertSame( 'n0nce', $ctx->store_api_nonce );
	}

	public function test_add_item_error_message_is_verbatim() {
		$this->happy_cart();
		$this->routes['POST wc/store/v1/cart/add-item'] = $this->answer( 400, '{"code":"x","message":"Sorry, out of stock."}' );
		$lines = ( new Cart() )->run( $this->ctx() );
		$this->assertCount( 1, $lines );
		$this->assertSame( 'fail', $lines[0]['status'] );
		$this->assertSame( 'Sorry, out of stock.', $lines[0]['cause'] );
	}

	public function test_cart_without_product_fails() {
		$this->happy_cart();
		$this->routes['POST wc/store/v1/cart/add-item'] = $this->answer( 200, '{"items":[]}' );
		$lines = ( new Cart() )->run( $this->ctx() );
		$this->assertSame( 'fail', $lines[0]['status'] );
	}

	public function test_no_cart_page_fails() {
		$this->happy_cart();
		update_option( 'woocommerce_cart_page_id', 0 );
		$lines = ( new Cart() )->run( $this->ctx() );
		$this->assertSame( 'fail', $lines[1]['status'] );
		$this->assertStringContainsString( 'No cart page is set', $lines[1]['cause'] );
	}

	public function test_classic_checkout() {
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 200, '<input id="woocommerce-process-checkout-nonce">' );
		$ctx   = $this->ctx();
		$lines = ( new Checkout() )->run( $ctx );
		$this->assertSame( 'pass', $lines[0]['status'] );
		$this->assertFalse( $ctx->is_block_checkout );
		$this->assertNotSame( '', $ctx->checkout_html );
	}

	public function test_block_checkout() {
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 200, '<div class="wp-block-woocommerce-checkout">' );
		$ctx   = $this->ctx();
		$lines = ( new Checkout() )->run( $ctx );
		$this->assertSame( 'pass', $lines[0]['status'] );
		$this->assertTrue( $ctx->is_block_checkout );
	}

	public function test_checkout_500_fails() {
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 500 );
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 'fail', $lines[0]['status'] );
		$this->assertSame( 'HTTP 500', $lines[0]['cause'] );
	}

	public function test_checkout_403_is_blocked() {
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 403, 'challenge' );
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 'blocked', $lines[0]['status'] );
	}

	public function test_blocked_answer_carries_its_fix() {
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 403, 'challenge' );
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 'blocked', $lines[0]['status'] );
		$this->assertNotSame( '', $lines[0]['fix'] );
	}

	public function test_cart_blocked_answer_carries_its_fix() {
		$this->happy_cart();
		$this->routes['wc/store/v1/cart'] = $this->answer( 403, 'challenge' );
		$lines                            = ( new Cart() )->run( $this->ctx() );
		$this->assertSame( 'blocked', $lines[0]['status'] );
		$this->assertNotSame( '', $lines[0]['fix'] );
	}

	public function test_checkout_sent_back_to_cart() {
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 200, '<div class="wp-block-woocommerce-cart">' );
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 'The checkout sent us back to the cart', $lines[0]['cause'] );
	}

	public function test_checkout_without_checkout_fails() {
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 200, 'hello' );
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 'The checkout page does not show a checkout', $lines[0]['cause'] );
	}

	public function test_checkout_in_coming_soon_mode_says_so() {
		// Trimmed from the page the dev stack's loopback received on a fresh WooCommerce site.
		$body = '<body class="page woocommerce-checkout"><div class="wp-block-woocommerce-coming-soon woocommerce-coming-soon-store-only"><h1>Great things are on the horizon</h1><p>Something big is brewing! Our store is in the works and will be launching soon!</p></div>';
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 200, $body );
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 'fail', $lines[0]['status'] );
		$this->assertStringContainsString( 'coming-soon', $lines[0]['cause'] );
		$this->assertStringContainsString( 'Site visibility', $lines[0]['fix'] );
	}

	public function test_guest_checkout_off_is_blocked_without_a_request() {
		update_option( 'woocommerce_enable_guest_checkout', 'no' );
		$requests = 0;
		add_filter(
			'pre_http_request',
			function ( $pre ) use ( &$requests ) {
				++$requests;
				return $pre;
			},
			1
		);
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 0, $requests );
		$this->assertSame( 'blocked', $lines[0]['status'] );
		$this->assertSame( 'The checkout needs a logged-in customer (guest checkout is off)', $lines[0]['cause'] );
		$this->assertSame( 'Allow guest checkout (WooCommerce → Settings → Accounts & Privacy) so the test can place an order, or leave the schedule off.', $lines[0]['fix'] );
	}

	public function test_checkout_showing_a_login_form_is_blocked() {
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 200, '<form class="woocommerce-form woocommerce-form-login login" method="post">' );
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 'blocked', $lines[0]['status'] );
		$this->assertSame( 'The checkout page asks the customer to log in', $lines[0]['cause'] );
		$this->assertStringContainsString( 'Allow guest checkout', $lines[0]['fix'] );
	}

	public function test_classic_checkout_with_login_toggle_still_passes() {
		update_option( 'woocommerce_enable_guest_checkout', 'yes' );
		$this->routes[ wc_get_page_permalink( 'checkout' ) ] = $this->answer( 200, '<div class="woocommerce-form-login-toggle"></div><input id="woocommerce-process-checkout-nonce">' );
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 'pass', $lines[0]['status'] );
	}

	public function test_no_checkout_page_names_the_setting() {
		update_option( 'woocommerce_checkout_page_id', 0 );
		$lines = ( new Checkout() )->run( $this->ctx() );
		$this->assertSame( 'fail', $lines[0]['status'] );
		$this->assertStringContainsString( 'WooCommerce → Settings → Advanced', $lines[0]['cause'] );
	}
}
