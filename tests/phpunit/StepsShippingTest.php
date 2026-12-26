<?php
/**
 * Shipping step tests (SPEC §12 F2).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Loopback;
use Performant\CheckoutTest\Steps\Context;
use Performant\CheckoutTest\Steps\Shipping;
use WP_UnitTestCase;

/**
 * Canned pre_http_request answers drive the step.
 */
class StepsShippingTest extends WP_UnitTestCase {

	/**
	 * Store API answers by route fragment.
	 *
	 * @var array<string, string>
	 */
	private array $bodies = array();

	/**
	 * Routes requested, in order.
	 *
	 * @var string[]
	 */
	private array $requested = array();

	public function set_up() {
		parent::set_up();
		$this->bodies    = array();
		$this->requested = array();
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) {
				unset( $pre, $args );
				foreach ( $this->bodies as $needle => $body ) {
					if ( false !== strpos( rawurldecode( $url ), $needle ) ) {
						$this->requested[] = $needle;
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
				}
				return array(
					'response' => array(
						'code'    => 404,
						'message' => '',
					),
					'headers'  => array(),
					'body'     => '',
					'cookies'  => array(),
				);
			},
			10,
			3
		);
	}

	public function tear_down() {
		delete_option( 'woocommerce_ship_to_countries' );
		parent::tear_down();
	}

	private function run_step(): array {
		return ( new Shipping() )->run( new Context( new Loopback( 'tok' ), 42 ) );
	}

	public function test_no_rates_fails() {
		$this->bodies = array( 'cart/update-customer' => '{"shipping_rates":[{"package_id":0,"shipping_rates":[]}]}' );
		$lines        = $this->run_step();
		$this->assertSame( 'fail', $lines[0]['status'] );
		$this->assertSame( 'No shipping rates returned', $lines[0]['cause'] );
	}

	public function test_flat_rate_passes_and_is_selected() {
		$this->bodies = array(
			'cart/update-customer'      => '{"shipping_rates":[{"package_id":0,"shipping_rates":[{"rate_id":"flat_rate:1"}]}]}',
			'cart/select-shipping-rate' => '{}',
		);
		$lines        = $this->run_step();
		$this->assertSame( 'pass', $lines[0]['status'] );
		$this->assertSame( array( 'cart/update-customer', 'cart/select-shipping-rate' ), $this->requested );
	}

	public function test_store_that_does_not_ship_is_skipped() {
		update_option( 'woocommerce_ship_to_countries', 'disabled' );
		$lines = $this->run_step();
		$this->assertSame( 'skipped', $lines[0]['status'] );
		$this->assertSame( 'The store does not ship', $lines[0]['cause'] );
		$this->assertSame( array(), $this->requested );
	}

	public function test_the_default_path_with_no_shipping_needed_behaves_as_before() {
		$this->bodies = array( 'cart/update-customer' => '{"needs_shipping":false,"shipping_rates":[{"package_id":0,"shipping_rates":[]}]}' );
		$lines        = $this->run_step();
		$this->assertSame( 'fail', $lines[0]['status'] );
		$this->assertSame( 'No shipping rates returned', $lines[0]['cause'] );
	}
}
