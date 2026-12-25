<?php
/**
 * Gateway tests.
 *
 * @package Performant\CheckoutTest
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The tests fire WooCommerce's own hooks.

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Gateway;
use Performant\CheckoutTest\Token;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers the test gateway and the order marker (SPEC §12 F4).
 */
class GatewayTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		Gateway::register();
	}

	public function tear_down() {
		unset( $_SERVER['HTTP_X_PERFCHK_TOKEN'] );
		Token::revoke();
		WC()->payment_gateways()->init();
		parent::tear_down();
	}

	private function with_header( string $token ): void {
		$_SERVER['HTTP_X_PERFCHK_TOKEN'] = $token;
		WC()->payment_gateways()->init();
	}

	private function available(): array {
		return array_keys( WC()->payment_gateways()->get_available_payment_gateways() );
	}

	private function rest_ids(): array {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		( new \WP_User( $admin ) )->add_cap( 'manage_woocommerce' );
		wp_set_current_user( $admin );
		rest_get_server();
		$response = rest_do_request( new WP_REST_Request( 'GET', '/wc/v3/payment_gateways' ) );
		$this->assertSame( 200, $response->get_status(), wp_json_encode( $response->get_data() ) );
		return wp_list_pluck( $response->get_data(), 'id' );
	}

	public function test_absent_without_a_token_or_with_an_invalid_one() {
		Token::issue();
		WC()->payment_gateways()->init();
		$this->assertNotContains( 'performant_test', $this->available() );
		$this->assertNotContains( 'performant_test', $this->rest_ids() );

		$this->with_header( 'abcdef0123' );
		$this->assertNotContains( 'performant_test', $this->available() );
		$this->assertNotContains( 'performant_test', $this->rest_ids() );
	}

	public function test_present_with_a_valid_token() {
		$this->with_header( Token::issue() );
		$this->assertContains( 'performant_test', $this->available() );
		$this->assertContains( 'performant_test', $this->rest_ids() );
	}

	public function test_process_payment_sets_the_status_without_http_or_stock_change() {
		$calls = 0;
		add_filter(
			'pre_http_request',
			static function ( $pre ) use ( &$calls ) {
				++$calls;
				return $pre;
			}
		);
		$product = new \WC_Product_Simple();
		$product->set_regular_price( '5' );
		$product->set_manage_stock( true );
		$product->set_stock_quantity( 10 );
		$product->save();
		$order = wc_create_order();
		$order->add_product( $product, 2 );
		$order->calculate_totals();
		$order->save();

		$this->with_header( Token::issue() );
		$result = WC()->payment_gateways()->payment_gateways()['performant_test']->process_payment( $order->get_id() );

		$this->assertSame( 'success', $result['result'] );
		$this->assertSame( 'perfchk-test', wc_get_order( $order->get_id() )->get_status() );
		$this->assertSame( 0, $calls );
		$this->assertSame( 10, wc_get_product( $product->get_id() )->get_stock_quantity() );
	}

	public function test_orders_are_marked_only_in_a_token_request() {
		$plain = new \WC_Order();
		do_action( 'woocommerce_checkout_create_order', $plain, array() );
		$this->assertFalse( apply_filters( 'perfchk_is_test_order', false, $plain ) );

		$this->with_header( Token::issue() );
		$marked = new \WC_Order();
		do_action( 'woocommerce_checkout_create_order', $marked, array() );
		$this->assertSame( '1', $marked->get_meta( '_perfchk_test' ) );
		$this->assertTrue( apply_filters( 'perfchk_is_test_order', false, $marked ) );

		$block = new \WC_Order();
		do_action( 'woocommerce_store_api_checkout_update_order_from_request', $block, new WP_REST_Request() );
		$this->assertSame( '1', $block->get_meta( '_perfchk_test' ) );
	}

	public function test_filters_add_no_queries_without_the_header() {
		global $wpdb;
		$order  = new \WC_Order();
		$before = $wpdb->num_queries;
		apply_filters( 'woocommerce_payment_gateways', array() );
		do_action( 'woocommerce_checkout_create_order', $order, array() );
		do_action( 'woocommerce_store_api_checkout_update_order_from_request', $order, new WP_REST_Request() );
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
