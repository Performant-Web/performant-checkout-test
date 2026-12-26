<?php
/**
 * Address path tests (SPEC §12 F9).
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
 * A run on a labelled address sends that address and records the path.
 */
class AddressPathTest extends WP_UnitTestCase {

	/**
	 * Requests seen by the http mock: url and body.
	 *
	 * @var array<int, array{url: string, body: string}>
	 */
	private array $requests = array();

	/**
	 * Whether the mocked store has a rate for the address.
	 *
	 * @var bool
	 */
	private bool $has_rates = true;

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$this->requests  = array();
		$this->has_rates = true;
		delete_option( Store::RESULTS );
		delete_transient( Runner::LOCK );
		delete_option( 'woocommerce_ship_to_countries' );
		add_filter(
			'perfchk_addresses',
			static fn(): array => array(
				'EU' => array(
					'address_1' => 'Unter den Linden 1',
					'city'      => 'Berlin',
					'postcode'  => '10117',
					'country'   => 'DE',
				),
			)
		);
		Paths::reset();
		add_filter( 'perfchk_steps', array( $this, 'only_shipping' ) );
		add_filter( 'pre_http_request', array( $this, 'mock' ), 10, 3 );
	}

	public function tear_down() {
		remove_all_filters( 'perfchk_addresses' );
		remove_filter( 'perfchk_steps', array( $this, 'only_shipping' ) );
		remove_filter( 'pre_http_request', array( $this, 'mock' ), 10 );
		Paths::reset();
		delete_transient( Runner::LOCK );
		Token::revoke();
		parent::tear_down();
	}

	public function only_shipping() {
		return array( Shipping::class );
	}

	/**
	 * Answer the Store API calls and record every request.
	 *
	 * @param mixed  $pre  Value so far.
	 * @param array  $args Request args.
	 * @param string $url  URL.
	 * @return array
	 */
	public function mock( $pre, $args, $url ) {
		unset( $pre );
		$this->requests[] = array(
			'url'  => $url,
			'body' => is_string( $args['body'] ?? null ) ? $args['body'] : '',
		);
		$body             = '{}';
		if ( false !== strpos( rawurldecode( $url ), 'cart/update-customer' ) ) {
			$rate = $this->has_rates ? '[{"rate_id":"flat_rate:1"}]' : '[]';
			$body = '{"shipping_rates":[{"package_id":0,"shipping_rates":' . $rate . '}]}';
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

	private function runner(): Runner {
		return new Runner( static fn() => true, null, static fn() => true );
	}

	public function test_the_path_runs_with_its_address_and_the_row_names_it() {
		$row = $this->runner()->run( 'manual', 'eu' );

		$this->assertSame( 'pass', $row['status'] );
		$this->assertSame( 'eu', $row['path'] );
		$this->assertSame( 'EU', $row['path_label'] );
		$this->assertStringContainsString( '"country":"DE"', $this->requests[0]['body'] );
		$this->assertStringContainsString( 'Berlin', $this->requests[0]['body'] );
		$this->assertSame( 'eu', Store::results()[0]['path'] );
	}

	public function test_no_rates_names_the_label_and_later_steps_are_not_reached() {
		$this->has_rates = false;
		$row             = $this->runner()->run( 'manual', 'eu' );

		$this->assertSame( 'fail', $row['status'] );
		$this->assertSame( 'No shipping rates returned for "EU"', $row['cause'] );
		$statuses = array_column( $row['steps'], 'status', 'key' );
		$this->assertSame( 'fail', $statuses['shipping_rates'] );
		$this->assertSame( 'not_reached', $statuses['order_created'] );
		$this->assertSame( 'not_reached', $statuses['thank_you'] );
	}

	public function test_the_default_path_keeps_the_plain_cause() {
		$this->has_rates = false;
		$row             = $this->runner()->run( 'manual' );

		$this->assertSame( 'default', $row['path'] );
		$this->assertArrayNotHasKey( 'path_label', $row );
		$this->assertSame( 'No shipping rates returned', $row['cause'] );
	}

	public function test_an_unknown_path_is_skipped_and_runs_nothing() {
		$row = $this->runner()->run( 'manual', 'nowhere' );

		$this->assertSame( 'skipped', $row['status'] );
		$this->assertSame( 'Unknown path: nowhere', $row['cause'] );
		$this->assertSame( array(), $this->requests );
	}

	public function test_every_outbound_request_goes_to_the_site_host() {
		$this->runner()->run( 'manual', 'eu' );

		$this->assertNotEmpty( $this->requests );
		$site = wp_parse_url( home_url(), PHP_URL_HOST );
		foreach ( $this->requests as $request ) {
			$this->assertSame( $site, wp_parse_url( $request['url'], PHP_URL_HOST ) );
		}
	}
}
