<?php
/**
 * Digital path tests (SPEC §12 F8).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Paths;
use Performant\CheckoutTest\Runner;
use Performant\CheckoutTest\Steps\Shipping;
use Performant\CheckoutTest\Store;
use Performant\CheckoutTest\Token;
use WP_UnitTestCase;

/**
 * The hidden product needs no shipping only under the digital run's token; the step records a skip.
 */
class DigitalPathTest extends WP_UnitTestCase {

	/**
	 * The needs_shipping value the mocked cart answers with.
	 *
	 * @var bool
	 */
	private bool $needs = false;

	/**
	 * Hidden product used by the tests.
	 *
	 * @var \WC_Product_Simple|null
	 */
	private $product = null;

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->needs   = false;
		$this->product = new \WC_Product_Simple();
		$this->product->set_name( 'Hidden test product' );
		$this->product->set_regular_price( '1' );
		$this->product->save();
		Store::set_product_id( $this->product->get_id() );
		delete_option( Store::RESULTS );
		delete_transient( Runner::LOCK );
		delete_option( 'woocommerce_ship_to_countries' );
		add_filter( 'perfchk_steps', array( $this, 'only_shipping' ) );
		add_filter( 'pre_http_request', array( $this, 'mock' ), 10, 3 );
	}

	public function tear_down() {
		remove_filter( 'perfchk_steps', array( $this, 'only_shipping' ) );
		remove_filter( 'pre_http_request', array( $this, 'mock' ), 10 );
		remove_all_filters( 'woocommerce_product_needs_shipping' );
		remove_all_filters( 'woocommerce_cart_needs_shipping' );
		unset( $_SERVER[ Token::HEADER ] );
		delete_transient( Runner::LOCK );
		Token::revoke();
		parent::tear_down();
	}

	public function only_shipping() {
		return array( Shipping::class );
	}

	/**
	 * Answer the cart route like the Store API: needs_shipping as set, no rates.
	 *
	 * @param mixed  $pre  Value so far.
	 * @param array  $args Request args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function mock( $pre, $args, $url ) {
		unset( $pre, $args );
		$body = '{}';
		if ( false !== strpos( rawurldecode( $url ), 'cart/update-customer' ) ) {
			$body = wp_json_encode(
				array(
					'needs_shipping' => $this->needs,
					'shipping_rates' => array(
						array(
							'package_id'     => 0,
							'shipping_rates' => array(),
						),
					),
				)
			);
		}
		return array(
			'response' => array(
				'code'    => 200,
				'message' => '',
			),
			'headers'  => array(),
			'body'     => $body,
			'cookies'  => array(),
		);
	}

	private function runner( ?callable $now = null ): Runner {
		return new Runner( static fn() => true, $now, static fn() => true );
	}

	/**
	 * Pretend a request carries a token issued for a path, then run the hook.
	 *
	 * @param string $path Path id.
	 */
	private function request_on( string $path ): void {
		$_SERVER[ Token::HEADER ] = Token::issue( $path );
		remove_all_filters( 'woocommerce_product_needs_shipping' );
		Paths::maybe_skip_shipping();
	}

	public function test_a_digital_run_skips_shipping_with_the_cart_cause() {
		$row   = $this->runner()->run( 'manual', 'digital' );
		$lines = array_column( $row['steps'], null, 'key' );

		$this->assertSame( 'pass', $row['status'] );
		$this->assertSame( 'digital', $row['path'] );
		$this->assertSame( 'skipped', $lines['shipping_rates']['status'] );
		$this->assertSame( 'The cart does not need shipping', $lines['shipping_rates']['cause'] );
	}

	public function test_the_run_leaves_the_product_stock_mail_and_order_untouched() {
		$before = get_post( $this->product->get_id() )->post_modified;
		$meta   = get_post_meta( $this->product->get_id() );
		$real   = new \WC_Product_Simple();
		$real->set_manage_stock( true );
		$real->set_stock_quantity( 7 );
		$real->save();

		$this->runner()->run( 'manual', 'digital' );

		clean_post_cache( $this->product->get_id() );
		$this->assertSame( $before, get_post( $this->product->get_id() )->post_modified );
		$this->assertSame( $meta, get_post_meta( $this->product->get_id() ) );
		$this->assertSame( 7, wc_get_product( $real->get_id() )->get_stock_quantity() );
		$orders = wc_get_orders( array( 'limit' => -1 ) );
		$this->assertCount( 0, $orders );
	}

	public function test_only_the_digital_token_makes_the_hidden_product_need_no_shipping() {
		$other = new \WC_Product_Simple();
		$other->save();

		$this->request_on( 'digital' );
		$this->assertFalse( $this->product->needs_shipping() );
		$this->assertTrue( $other->needs_shipping() );

		$this->request_on( 'default' );
		$this->assertTrue( $this->product->needs_shipping() );

		unset( $_SERVER[ Token::HEADER ] );
		remove_all_filters( 'woocommerce_product_needs_shipping' );
		Token::revoke();
		Paths::maybe_skip_shipping();
		$this->assertTrue( $this->product->needs_shipping() );
	}

	public function test_a_request_without_the_header_makes_no_query() {
		unset( $_SERVER[ Token::HEADER ] );
		global $wpdb;
		$before = $wpdb->num_queries;
		Paths::maybe_skip_shipping();
		$this->assertSame( $before, $wpdb->num_queries );
		$this->assertFalse( has_filter( 'woocommerce_product_needs_shipping' ) );
	}

	public function test_a_cart_that_still_needs_shipping_fails_without_rates() {
		$this->needs = true;
		$row         = $this->runner()->run( 'manual', 'digital' );

		$this->assertSame( 'fail', $row['status'] );
		$this->assertSame( 'digital', $row['path'] );
		$this->assertSame( 'No shipping rates returned for "Digital"', $row['cause'] );
	}

	public function test_a_digital_run_stops_at_the_time_limit() {
		add_filter(
			'perfchk_steps',
			static fn() => array( Fake_Step::class, Shipping::class ),
			20
		);
		$t                 = 0.0;
		Fake_Step::$script = array();
		Fake_Step::$on_run = static function () use ( &$t ) {
			$t += Runner::TIME_LIMIT + 1;
		};
		$clock             = static function () use ( &$t ) {
			return $t;
		};
		$row               = $this->runner( $clock )->run( 'manual', 'digital' );
		Fake_Step::$on_run = null;

		$this->assertSame( 'fail', $row['status'] );
		$this->assertSame( 'digital', $row['path'] );
		$this->assertStringContainsString( '60', $row['cause'] );
	}
}
