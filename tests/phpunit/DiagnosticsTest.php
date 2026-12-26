<?php
/**
 * Diagnostics tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Admin\Diagnostics;
use Performant\CheckoutTest\Store;
use WP_UnitTestCase;

/**
 * Covers the diagnostics text and the Site Health section.
 */
class DiagnosticsTest extends WP_UnitTestCase {

	public function test_text_has_each_label() {
		$text = Diagnostics::text();
		foreach ( array( 'WordPress:', 'PHP:', 'Database server:', 'Web server:', 'Multisite:', 'Plugin version:', 'WooCommerce:', 'HPOS:', 'Checkout type:', 'Schedule:', 'Next run (UTC):', 'Cleanup sweep next (UTC):', 'Action Scheduler:', 'Alerts:', 'Hidden product exists:', 'Theme:', 'Active plugins:', 'Last results:', 'Last cause:', 'Last fix:', 'Last alert send error:' ) as $label ) {
			$this->assertStringContainsString( $label, $text );
		}
	}

	public function test_no_address_and_urls_cut_to_host() {
		Store::save_settings(
			array(
				'schedule'      => 'off',
				'alert_enabled' => true,
				'alert_email'   => 'owner@example.org',
			)
		);
		Store::add_result(
			array(
				'started_at' => 1000,
				'trigger'    => 'manual',
				'status'     => 'fail',
				'ms'         => 10,
				'steps'      => array(
					array(
						'key'    => 'cart_page',
						'status' => 'fail',
					),
				),
				'cause'      => 'Got 500 from https://example.org/checkout/?x=1 today',
				'fix'        => 'Retry',
			)
		);
		$text = Diagnostics::text();
		$this->assertStringNotContainsString( 'owner@example.org', $text );
		$this->assertStringNotContainsString( '/checkout/', $text );
		$this->assertStringContainsString( 'https://example.org today', $text );
		$this->assertStringContainsString( 'cart_page', $text );
	}

	public function test_site_health_section() {
		$info = Diagnostics::debug_information( array() );
		$this->assertArrayHasKey( 'performant-checkout-test', $info );
		$values = wp_list_pluck( $info['performant-checkout-test']['fields'], 'value' );
		$this->assertContains( PERFCHK_VERSION, $values );
		$this->assertArrayHasKey( 'schedule', $info['performant-checkout-test']['fields'] );
	}
}
