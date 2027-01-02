<?php
/**
 * Settings validation tests (SPEC §12 F7).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Paths;
use Performant\CheckoutTest\Store;
use WP_UnitTestCase;

/**
 * Covers Store::save_settings().
 */
class SettingsTest extends WP_UnitTestCase {

	public function test_invalid_email_is_refused_and_the_old_value_kept() {
		$this->assertTrue(
			Store::save_settings(
				array(
					'schedule'    => 'daily',
					'alert_email' => 'ok@example.com',
				)
			)
		);
		$result = Store::save_settings(
			array(
				'schedule'    => 'weekly',
				'alert_email' => 'nope',
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'perfchk_invalid_email', $result->get_error_code() );
		$this->assertSame( 'ok@example.com', Store::alert()['email'] );
		$this->assertSame( 'daily', Store::schedule() );
	}

	public function test_invalid_schedule_is_refused() {
		$result = Store::save_settings( array( 'schedule' => 'hourly' ) );
		$this->assertWPError( $result );
		$this->assertSame( 'perfchk_invalid_schedule', $result->get_error_code() );
		$this->assertSame( 'off', Store::schedule() );
	}

	public function test_alert_address_falls_back_to_the_admin_email() {
		update_option( 'admin_email', 'admin@example.com' );
		$this->assertSame( 'admin@example.com', Store::alert_address() );
		Store::save_settings( array( 'alert_email' => 'me@example.com' ) );
		$this->assertSame( 'me@example.com', Store::alert_address() );
	}

	public function test_keep_data_is_off_by_default() {
		$this->assertFalse( Store::keep_data() );
	}

	public function test_saving_keep_data_stores_a_flag_with_autoload_off() {
		$this->assertTrue( Store::save_settings( array( 'keep_data' => true ) ) );
		$this->assertTrue( Store::keep_data() );
		$this->assertSame( '1', get_option( Store::KEEP_DATA ) );
		$this->assertArrayNotHasKey( Store::KEEP_DATA, wp_load_alloptions() );
	}

	public function test_saving_without_keep_data_keeps_the_stored_value() {
		Store::save_settings( array( 'keep_data' => true ) );
		Store::save_settings( array( 'schedule' => 'daily' ) );
		$this->assertTrue( Store::keep_data() );
	}

	public function test_schedule_paths_are_saved_in_path_order_without_duplicates() {
		$this->assertTrue( Store::save_settings( array( 'schedule_paths' => array( 'digital', 'default', 'digital' ) ) ) );
		$this->assertSame( array( 'default', 'digital' ), Store::schedule_paths() );
	}

	/**
	 * Lists that are refused, with the message each gets.
	 *
	 * @return array<string, array{0: array<int, string>, 1: string}>
	 */
	public function refused_schedule_paths(): array {
		return array(
			'unknown id' => array( array( 'default', 'nope' ), 'Unknown path "nope". Known paths: %s' ),
			'empty list' => array( array(), 'Choose at least one path to run on the schedule.' ),
		);
	}

	/**
	 * An unknown id or an empty list is refused and every setting is kept (F7).
	 *
	 * @dataProvider refused_schedule_paths
	 *
	 * @param array<int, string> $paths   The paths sent.
	 * @param string             $message The expected message.
	 */
	public function test_refused_schedule_paths_save_nothing( array $paths, string $message ) {
		Store::save_settings(
			array(
				'schedule'       => 'daily',
				'alert_enabled'  => true,
				'alert_email'    => 'ok@example.com',
				'keep_data'      => true,
				'schedule_paths' => array( 'digital' ),
			)
		);
		$result = Store::save_settings(
			array(
				'schedule'       => 'weekly',
				'alert_enabled'  => false,
				'alert_email'    => 'new@example.com',
				'keep_data'      => false,
				'schedule_paths' => $paths,
			)
		);
		$this->assertWPError( $result );
		$this->assertSame( 'perfchk_invalid_schedule_paths', $result->get_error_code() );
		$this->assertSame( sprintf( $message, implode( ', ', Paths::ids() ) ), $result->get_error_message() );
		$this->assertSame( 'daily', Store::schedule() );
		$this->assertSame(
			array(
				'enabled' => true,
				'email'   => 'ok@example.com',
			),
			Store::alert()
		);
		$this->assertTrue( Store::keep_data() );
		$this->assertSame( array( 'digital' ), Store::schedule_paths() );
	}

	public function test_saving_without_schedule_paths_keeps_the_stored_list() {
		Store::save_settings( array( 'schedule_paths' => array( 'digital' ) ) );
		Store::save_settings( array( 'schedule' => 'daily' ) );
		$this->assertSame( array( 'digital' ), Store::schedule_paths() );
	}
}
