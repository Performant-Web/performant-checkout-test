<?php
/**
 * Uninstall tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Gateway;
use WP_UnitTestCase;

/**
 * Covers uninstall.php: everything ours goes, "keep data" keeps the results and settings (SPEC §14).
 */
class UninstallTest extends WP_UnitTestCase {

	private const KEPT = array( 'perfchk_schedule', 'perfchk_alert', 'perfchk_results', 'perfchk_alert_state', 'perfchk_keep_data', 'perfchk_schedule_paths' );

	public function set_up() {
		parent::set_up();
		if ( ! function_exists( 'wc_create_order' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		Gateway::register_status();
		if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- WordPress's own constant.
			define( 'WP_UNINSTALL_PLUGIN', 'performant-checkout-test/performant-checkout-test.php' );
		}
	}

	private function uninstall(): void {
		include dirname( __DIR__, 2 ) . '/uninstall.php';
	}

	private function order( bool $test ): int {
		$order = wc_create_order();
		if ( $test ) {
			$order->update_meta_data( Gateway::ORDER_META, '1' );
		}
		$order->save();
		return $order->get_id();
	}

	private function order_exists( int $id ): bool {
		return wc_get_order( $id ) instanceof \WC_Order;
	}

	/**
	 * Everything the plugin stores on the current site. Returns the product ID.
	 */
	private function store_everything(): int {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_post_meta( $product, '_perfchk_test_product', '1' );
		update_option( 'perfchk_product_id', $product, false );
		update_option( 'perfchk_schedule', 'daily', false );
		update_option( 'perfchk_schedule_paths', array( 'digital' ), false );
		update_option( 'perfchk_alert', array( 'on' => true ), false );
		update_option( 'perfchk_results', array( array( 'status' => 'pass' ) ), false );
		update_option( 'perfchk_alert_state', array( 'step' => '' ), false );
		set_transient( 'perfchk_lock', 1, 60 );
		set_transient( 'perfchk_token', 'x', 60 );
		wp_schedule_event( time() + 60, 'daily', 'perfchk_run' );
		wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', 'perfchk_sweep' );
		wp_schedule_single_event( time() + 300, 'perfchk_sweep' );
		return $product;
	}

	/**
	 * Our option names still in the options table.
	 *
	 * @return string[]
	 */
	private function our_options(): array {
		global $wpdb;
		wp_cache_flush();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- The test reads the table, not the cache.
		$names = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s", '%perfchk%' ) );
		sort( $names );
		return $names;
	}

	private function assert_nothing_else_left( int $product ): void {
		$this->assertNull( get_post( $product ), 'the test product' );
		$this->assertFalse( get_transient( 'perfchk_lock' ) );
		$this->assertFalse( get_transient( 'perfchk_token' ) );
		$this->assertFalse( wp_next_scheduled( 'perfchk_run' ) );
		$this->assertFalse( wp_next_scheduled( 'perfchk_sweep' ) );
	}

	public function test_uninstall_removes_everything_ours_and_keeps_an_ordinary_order() {
		$product = $this->store_everything();
		$tests   = array( $this->order( true ), $this->order( true ) );
		$normal  = $this->order( false );
		$pending = wc_get_order( $tests[1] );
		$pending->set_status( 'pending' );
		$pending->save();

		$this->uninstall();

		$this->assertSame( array(), $this->our_options() );
		$this->assert_nothing_else_left( $product );
		$this->assertFalse( $this->order_exists( $tests[0] ) );
		$this->assertFalse( $this->order_exists( $tests[1] ) );
		$this->assertTrue( $this->order_exists( $normal ) );
	}

	public function test_keep_data_keeps_exactly_the_results_and_settings() {
		$product = $this->store_everything();
		update_option( 'perfchk_keep_data', '1', false );
		$test = $this->order( true );

		$this->uninstall();

		$kept = self::KEPT;
		sort( $kept );
		$this->assertSame( $kept, $this->our_options() );
		$this->assert_nothing_else_left( $product );
		$this->assertFalse( $this->order_exists( $test ) );
	}

	public function test_a_product_without_our_marker_is_never_deleted() {
		$product = self::factory()->post->create( array( 'post_type' => 'product' ) );
		update_option( 'perfchk_product_id', $product, false );

		$this->uninstall();

		$this->assertNotNull( get_post( $product ) );
	}

	public function test_uninstall_cleans_every_site_of_a_network() {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
		$first  = $this->store_everything();
		$second = self::factory()->blog->create();
		switch_to_blog( $second );
		$other = $this->store_everything();
		restore_current_blog();

		$this->uninstall();

		$this->assertSame( array(), $this->our_options() );
		$this->assert_nothing_else_left( $first );
		switch_to_blog( $second );
		$this->assertSame( array(), $this->our_options() );
		$this->assert_nothing_else_left( $other );
		restore_current_blog();
	}
}
