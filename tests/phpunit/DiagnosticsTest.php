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

	/**
	 * Skip the test unless WooCommerce is loaded, as the other WooCommerce tests do.
	 */
	private function require_woocommerce(): void {
		if ( ! function_exists( 'WC' ) || ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
	}

	/**
	 * One value, read from both surfaces: the text line and the Site Health field.
	 *
	 * @param string $label Field label.
	 * @return array{0: string, 1: string} Text value, Site Health value.
	 */
	private function both( string $label ): array {
		$text = Diagnostics::text();
		$this->assertSame( 1, preg_match( '/^' . preg_quote( $label, '/' ) . ': (.*)$/m', $text, $m ), $label . ' line missing' );
		$info   = Diagnostics::debug_information( array() );
		$fields = $info[ Diagnostics::SECTION ]['fields'];
		$this->assertArrayHasKey( sanitize_key( $label ), $fields );
		return array( $m[1], (string) $fields[ sanitize_key( $label ) ]['value'] );
	}

	/**
	 * Assert both surfaces show the expected value.
	 *
	 * @param string $label    Field label.
	 * @param string $expected Value from the source of truth.
	 */
	private function assert_value( string $label, string $expected ): void {
		list( $text, $field ) = $this->both( $label );
		$this->assertSame( $expected, $text, $label . ' in text()' );
		$this->assertSame( $expected, $field, $label . ' in Site Health' );
	}

	public function test_wordpress_and_woocommerce_versions() {
		$this->require_woocommerce();
		$this->assert_value( 'WordPress', get_bloginfo( 'version' ) );
		$this->assert_value( 'WooCommerce', WC()->version );
		$this->assert_value( 'Plugin version', PERFCHK_VERSION );
	}

	public function test_hpos_on_and_off() {
		$this->require_woocommerce();
		foreach ( array( 'yes', 'no' ) as $state ) {
			update_option( 'woocommerce_custom_orders_table_enabled', $state );
			$source = \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled();
			$this->assertSame( 'yes' === $state, $source, 'WooCommerce itself agrees with the option' );
			$this->assert_value( 'HPOS', $source ? 'on' : 'off' );
		}
	}

	public function test_checkout_type_block_and_classic() {
		$this->require_woocommerce();
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_option( 'woocommerce_checkout_page_id', $page );
		$this->assertSame( $page, (int) wc_get_page_id( 'checkout' ) );
		// Without this, kses strips the block comments for a user who cannot post unfiltered HTML.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$contents = array(
			'block'   => '<!-- wp:woocommerce/checkout --><div></div><!-- /wp:woocommerce/checkout -->',
			'classic' => '<!-- wp:shortcode -->[woocommerce_checkout]<!-- /wp:shortcode -->',
		);
		foreach ( $contents as $expected => $content ) {
			wp_update_post(
				array(
					'ID'           => $page,
					'post_content' => $content,
				)
			);
			$this->assertSame( 'block' === $expected, has_block( 'woocommerce/checkout', $page ) );
			$this->assert_value( 'Checkout type', $expected );
		}
	}

	public function test_schedule_and_next_run() {
		$this->require_woocommerce();
		Store::save_settings( array( 'schedule' => 'daily' ) );
		$next = wp_next_scheduled( \Performant\CheckoutTest\Lifecycle::RUN_HOOK );
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			$as   = as_next_scheduled_action( \Performant\CheckoutTest\Lifecycle::RUN_HOOK, null, \Performant\CheckoutTest\Schedule::GROUP );
			$next = is_int( $next ) && is_int( $as ) ? min( $next, $as ) : ( is_int( $as ) ? $as : $next );
		}
		$this->assertIsInt( $next );
		$this->assert_value( 'Schedule', Store::schedule() );
		$this->assert_value( 'Schedule', 'daily' );
		$this->assert_value( 'Next run (UTC)', gmdate( 'Y-m-d H:i', $next ) );

		Store::save_settings( array( 'schedule' => 'off' ) );
		$this->assert_value( 'Schedule', 'off' );
		$this->assert_value( 'Next run (UTC)', 'none' );
	}

	public function test_cleanup_sweep_next() {
		wp_clear_scheduled_hook( \Performant\CheckoutTest\Cleanup::SWEEP_HOOK );
		$this->assert_value( 'Cleanup sweep next (UTC)', 'none' );
		$when = time() + 3600;
		wp_schedule_single_event( $when, \Performant\CheckoutTest\Cleanup::SWEEP_HOOK );
		$this->assert_value( 'Cleanup sweep next (UTC)', gmdate( 'Y-m-d H:i', (int) wp_next_scheduled( \Performant\CheckoutTest\Cleanup::SWEEP_HOOK ) ) );
	}

	public function test_action_scheduler_matches_function() {
		$this->assert_value( 'Action Scheduler', function_exists( 'as_schedule_single_action' ) ? 'yes' : 'no' );
	}

	public function test_alerts_on_and_off() {
		Store::save_settings(
			array(
				'schedule'      => 'off',
				'alert_enabled' => true,
				'alert_email'   => 'owner@example.org',
			)
		);
		$this->assertTrue( (bool) Store::alert()['enabled'] );
		$this->assert_value( 'Alerts', 'on' );
		Store::save_settings(
			array(
				'schedule'      => 'off',
				'alert_enabled' => false,
			)
		);
		$this->assertFalse( (bool) Store::alert()['enabled'] );
		$this->assert_value( 'Alerts', 'off' );
	}

	public function test_hidden_product_present_and_deleted() {
		$this->require_woocommerce();
		$product = new \WC_Product_Simple();
		$product->set_name( 'Hidden test product' );
		$id = $product->save();
		Store::set_product_id( $id );
		$this->assertInstanceOf( \WP_Post::class, get_post( get_option( 'perfchk_product_id' ) ) );
		$this->assert_value( 'Hidden product exists', 'yes' );

		wp_delete_post( $id, true );
		$this->assertNull( get_post( get_option( 'perfchk_product_id' ) ) );
		$this->assert_value( 'Hidden product exists', 'no' );
	}
}
