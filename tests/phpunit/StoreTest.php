<?php
/**
 * Store tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Store;
use WP_UnitTestCase;

/**
 * Covers the stored data.
 */
class StoreTest extends WP_UnitTestCase {

	private function row( int $started_at ): array {
		return array(
			'started_at' => $started_at,
			'trigger'    => 'manual',
			'status'     => 'pass',
			'cause'      => '',
			'fix'        => '',
			'ms'         => 10,
			'steps'      => array(),
		);
	}

	public function test_31_results_keep_the_30_newest_first() {
		// Added out of order on purpose.
		foreach ( array_merge( range( 1000, 1015 ), range( 1030, 1016 ) ) as $t ) {
			Store::add_result( $this->row( $t ) );
		}
		$results = Store::results();
		$this->assertCount( 30, $results );
		$this->assertSame( 1030, $results[0]['started_at'] );
		$this->assertSame( 1001, $results[29]['started_at'] );
	}

	public function test_every_option_is_stored_with_autoload_off() {
		Store::add_result( $this->row( 1 ) );
		Store::set_alert_state( 'cart' );
		Store::set_product_id( 12 );
		Store::save_settings(
			array(
				'schedule'      => 'daily',
				'alert_enabled' => true,
				'alert_email'   => 'a@example.com',
			)
		);
		global $wpdb;
		foreach ( array( Store::SCHEDULE, Store::ALERT, Store::RESULTS, Store::ALERT_STATE, Store::PRODUCT_ID ) as $name ) {
			$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$this->assertContains( $autoload, array( 'off', 'no', 'auto-off' ), $name );
		}
	}

	public function test_corrupt_options_read_as_defaults() {
		foreach ( array( Store::SCHEDULE, Store::ALERT, Store::RESULTS, Store::ALERT_STATE, Store::PRODUCT_ID ) as $name ) {
			update_option( $name, 'garbage', false );
		}
		$this->assertSame( 'off', Store::schedule() );
		$this->assertSame(
			array(
				'enabled' => false,
				'email'   => '',
			),
			Store::alert()
		);
		$this->assertSame( array(), Store::results() );
		$this->assertSame(
			array(
				'step'  => null,
				'error' => null,
			),
			Store::alert_state()
		);
		$this->assertSame( 0, Store::product_id() );
	}

	public function test_alert_state_keeps_a_send_error_capped_at_255_characters() {
		Store::set_alert_state( 'cart_page', str_repeat( 'x', 300 ) );
		$state = Store::alert_state();
		$this->assertSame( 'cart_page', $state['step'] );
		$this->assertSame( 255, strlen( $state['error']['message'] ) );
		$this->assertEqualsWithDelta( time(), $state['error']['at'], 5 );

		Store::set_alert_state( null );
		$this->assertSame(
			array(
				'step'  => null,
				'error' => null,
			),
			Store::alert_state()
		);
	}

	public function test_schedule_paths_default_to_the_default_path() {
		$this->assertSame( array( 'default' ), Store::schedule_paths() );
	}

	public function test_corrupt_or_empty_schedule_paths_read_as_the_default_path() {
		update_option( Store::SCHEDULE_PATHS, 'digital', false );
		$this->assertSame( array( 'default' ), Store::schedule_paths() );
		update_option( Store::SCHEDULE_PATHS, array(), false );
		$this->assertSame( array( 'default' ), Store::schedule_paths() );
	}

	public function test_stored_schedule_paths_keep_an_unknown_id_and_drop_non_strings_and_duplicates() {
		update_option( Store::SCHEDULE_PATHS, array( 'default', 'gone', 7, 'gone' ), false );
		$this->assertSame( array( 'default', 'gone' ), Store::schedule_paths() );
	}

	public function test_schedule_paths_are_stored_with_autoload_off() {
		$this->assertTrue( Store::save_settings( array( 'schedule_paths' => array( 'digital' ) ) ) );
		global $wpdb;
		$autoload = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Store::SCHEDULE_PATHS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$this->assertContains( $autoload, array( 'off', 'no', 'auto-off' ) );
	}

	public function test_a_flat_v01_alert_state_reads_as_the_default_entry() {
		update_option(
			Store::ALERT_STATE,
			array(
				'step'  => 'cart_page',
				'error' => array(
					'at'      => 100,
					'message' => 'SMTP down',
				),
			),
			false
		);
		$this->assertSame(
			array(
				'step'  => 'cart_page',
				'error' => array(
					'at'      => 100,
					'message' => 'SMTP down',
				),
			),
			Store::alert_state()
		);
		$this->assertSame(
			array(
				'step'  => null,
				'error' => null,
			),
			Store::alert_state( 'digital' )
		);
	}

	public function test_writing_one_path_keeps_the_others() {
		Store::set_alert_state( 'cart_page' );
		Store::set_alert_state( 'thank_you', null, 'digital' );
		$this->assertSame( 'cart_page', Store::alert_state()['step'] );
		$this->assertSame( 'thank_you', Store::alert_state( 'digital' )['step'] );

		Store::set_alert_state( null );
		$this->assertNull( Store::alert_state()['step'] );
		$this->assertSame( 'thank_you', Store::alert_state( 'digital' )['step'] );
	}

	public function test_alert_error_is_the_newest_across_paths() {
		$this->assertNull( Store::alert_error() );
		update_option(
			Store::ALERT_STATE,
			array(
				'default' => array(
					'step'  => 'cart_page',
					'error' => array(
						'at'      => 200,
						'message' => 'Newer',
					),
				),
				'digital' => array(
					'step'  => 'cart_page',
					'error' => array(
						'at'      => 100,
						'message' => 'Older',
					),
				),
				'eu'      => array(
					'step'  => null,
					'error' => null,
				),
			),
			false
		);
		$this->assertSame(
			array(
				'at'      => 200,
				'message' => 'Newer',
			),
			Store::alert_error()
		);
	}
}
