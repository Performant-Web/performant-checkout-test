<?php
/**
 * Settings validation tests (SPEC §12 F7).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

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
}
