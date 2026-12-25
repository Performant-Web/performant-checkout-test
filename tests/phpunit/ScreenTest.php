<?php
/**
 * Screen tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Admin\Screen;
use Performant\CheckoutTest\Store;
use WP_UnitTestCase;

/**
 * Covers the rendered screen (SPEC §10).
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Without WooCommerce loaded the roles lack its capability.
		foreach ( array( 'administrator', 'shop_manager' ) as $role ) {
			get_role( $role )->add_cap( 'manage_woocommerce' );
		}
	}

	private function render(): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_empty_state_says_it_does_not_prove_the_gateway() {
		$html = $this->render();
		$this->assertStringContainsString( 'No test has run yet.', $html );
		$this->assertStringContainsString( 'This does not prove your live payment gateway works.', $html );
	}

	public function test_30_results_render_in_15_queries_or_fewer() {
		for ( $t = 1000; $t < 1030; $t++ ) {
			Store::add_result(
				array(
					'started_at' => $t,
					'trigger'    => 'manual',
					'status'     => 'fail',
					'cause'      => '<b>x</b>',
					'ms'         => 1500,
					'steps'      => array(
						array(
							'key'    => 'cart_page',
							'status' => 'fail',
						),
					),
				)
			);
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
		$this->assertSame( 30, substr_count( $html, '<tr><td>' ) );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( 'This does not prove your live payment gateway works.', $html );
	}
}
