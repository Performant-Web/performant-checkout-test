<?php
/**
 * REST tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Store;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers POST /run and GET /results (SPEC §12 F6).
 */
class RestTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Without WooCommerce loaded the roles lack its capability.
		foreach ( array( 'administrator', 'shop_manager' ) as $role ) {
			get_role( $role )->add_cap( 'manage_woocommerce' );
		}
	}

	private function call( string $method, string $route, string $role ): int {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		return rest_do_request( new WP_REST_Request( $method, '/performant-checkout-test/v1' . $route ) )->get_status();
	}

	public function test_an_editor_gets_403() {
		$this->assertSame( 403, $this->call( 'GET', '/results', 'editor' ) );
		$this->assertSame( 403, $this->call( 'POST', '/run', 'editor' ) );
	}

	public function test_a_shop_manager_gets_200() {
		$this->assertSame( 200, $this->call( 'GET', '/results', 'shop_manager' ) );
		$this->assertSame( 200, $this->call( 'POST', '/run', 'shop_manager' ) );
	}

	public function test_results_are_at_most_30_newest_first() {
		for ( $t = 1000; $t < 1035; $t++ ) {
			Store::add_result(
				array(
					'started_at' => $t,
					'trigger'    => 'manual',
					'status'     => 'pass',
					'cause'      => '',
					'ms'         => 1,
					'steps'      => array(),
				)
			);
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$data = rest_do_request( new WP_REST_Request( 'GET', '/performant-checkout-test/v1/results' ) )->get_data();
		$this->assertCount( 30, $data['results'] );
		$this->assertSame( 1034, $data['results'][0]['started_at'] );
		$this->assertNull( $data['running'] );
	}

	private function post_settings( string $role, array $params ): \WP_REST_Response {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$request = new WP_REST_Request( 'POST', '/performant-checkout-test/v1/settings' );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	public function test_settings_with_a_bad_email_is_400_and_saves_nothing() {
		$params   = array(
			'schedule'    => 'weekly',
			'alert_email' => 'not-an-email',
		);
		$response = $this->post_settings( 'shop_manager', $params );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfchk_invalid_email', $response->get_data()['code'] );
		$this->assertSame( 'off', Store::schedule() );
		$this->assertSame( '', Store::alert()['email'] );
	}

	public function test_valid_settings_are_saved() {
		$params   = array(
			'schedule'      => 'daily',
			'alert_enabled' => true,
			'alert_email'   => 'a@example.com',
		);
		$response = $this->post_settings( 'shop_manager', $params );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'daily', $response->get_data()['schedule'] );
		$this->assertSame( 'a@example.com', $response->get_data()['address'] );
		$this->assertSame( 'daily', Store::schedule() );
		$this->assertTrue( Store::alert()['enabled'] );
	}

	public function test_next_text_is_returned_for_a_schedule_and_null_when_off() {
		$on = $this->post_settings( 'shop_manager', array( 'schedule' => 'daily' ) )->get_data();
		$this->assertNotEmpty( $on['next_text'] );
		$this->assertStringStartsWith( 'Next test:', $on['next_text'] );
		$off = $this->post_settings( 'shop_manager', array( 'schedule' => 'off' ) )->get_data();
		$this->assertNull( $off['next_text'] );
	}

	public function test_keep_data_is_saved_and_returned() {
		$response = $this->post_settings( 'shop_manager', array( 'keep_data' => true ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['keep_data'] );
		$this->assertTrue( Store::keep_data() );
	}

	public function test_an_editor_cannot_save_keep_data() {
		$this->assertSame( 403, $this->post_settings( 'editor', array( 'keep_data' => true ) )->get_status() );
		$this->assertFalse( Store::keep_data() );
	}

	public function test_an_editor_cannot_save_settings() {
		$this->assertSame( 403, $this->post_settings( 'editor', array( 'schedule' => 'daily' ) )->get_status() );
		$this->assertSame( 'off', Store::schedule() );
	}
}
