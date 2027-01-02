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

	private function post_run( string $role, array $params ): \WP_REST_Response {
		wp_set_current_user( self::factory()->user->create( array( 'role' => $role ) ) );
		$request = new WP_REST_Request( 'POST', '/performant-checkout-test/v1/run' );
		$request->set_body_params( $params );
		return rest_do_request( $request );
	}

	public function test_run_with_a_known_path_stores_a_row_for_that_path() {
		$response = $this->post_run( 'shop_manager', array( 'path' => 'digital' ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( 'digital', $response->get_data()['path'] );
		$this->assertSame( 'digital', Store::results()[0]['path'] );
	}

	public function test_run_without_a_path_runs_the_default_path() {
		$response = $this->post_run( 'shop_manager', array() );
		$this->assertSame( 'default', $response->get_data()['path'] );
	}

	public function test_run_with_an_unknown_path_is_400_and_stores_nothing() {
		$before   = count( Store::results() );
		$response = $this->post_run( 'shop_manager', array( 'path' => 'nope' ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfchk_unknown_path', $response->get_data()['code'] );
		$this->assertStringContainsString( 'Known paths: default, digital', $response->get_data()['message'] );
		$this->assertCount( $before, Store::results() );
	}

	public function test_an_editor_cannot_run_a_path() {
		$this->assertSame( 403, $this->post_run( 'editor', array( 'path' => 'digital' ) )->get_status() );
	}

	public function test_results_from_before_paths_are_shown_on_the_default_path() {
		Store::add_result(
			array(
				'started_at' => 1000,
				'trigger'    => 'manual',
				'status'     => 'pass',
				'cause'      => '',
				'ms'         => 1,
				'steps'      => array(),
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'shop_manager' ) ) );
		$data = rest_do_request( new WP_REST_Request( 'GET', '/performant-checkout-test/v1/results' ) )->get_data();
		$this->assertSame( 'default', $data['results'][0]['path'] );
	}

	public function test_an_editor_cannot_save_settings() {
		$this->assertSame( 403, $this->post_settings( 'editor', array( 'schedule' => 'daily' ) )->get_status() );
		$this->assertSame( 'off', Store::schedule() );
	}

	public function test_schedule_paths_are_saved_and_returned() {
		$response = $this->post_settings( 'shop_manager', array( 'schedule_paths' => array( 'default', 'digital' ) ) );
		$this->assertSame( 200, $response->get_status() );
		$this->assertSame( array( 'default', 'digital' ), $response->get_data()['schedule_paths'] );
		$this->assertSame( array( 'default', 'digital' ), Store::schedule_paths() );
	}

	public function test_an_unknown_schedule_path_is_400_and_saves_nothing() {
		$response = $this->post_settings( 'shop_manager', array( 'schedule_paths' => array( 'nope' ) ) );
		$this->assertSame( 400, $response->get_status() );
		$this->assertSame( 'perfchk_invalid_schedule_paths', $response->get_data()['code'] );
		$this->assertSame( array( 'default' ), Store::schedule_paths() );
	}

	public function test_a_subscriber_cannot_save_schedule_paths() {
		$this->assertSame( 403, $this->post_settings( 'subscriber', array( 'schedule_paths' => array( 'digital' ) ) )->get_status() );
		$this->assertSame( array( 'default' ), Store::schedule_paths() );
	}
}
