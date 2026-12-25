<?php
/**
 * Schedule tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Lifecycle;
use Performant\CheckoutTest\Runner;
use Performant\CheckoutTest\Schedule;
use Performant\CheckoutTest\Store;
use WP_UnitTestCase;

/**
 * Covers the recurring event (SPEC §12 F1).
 */
class ScheduleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Schedule::register();
		delete_option( Store::SCHEDULE );
		Lifecycle::deactivate();
	}

	public function tear_down() {
		Schedule::$action_scheduler = null;
		delete_option( Store::SCHEDULE );
		Lifecycle::deactivate();
		parent::tear_down();
	}

	private function count_events(): int {
		$count = 0;
		foreach ( (array) _get_cron_array() as $hooks ) {
			$count += isset( $hooks[ Lifecycle::RUN_HOOK ] ) ? count( $hooks[ Lifecycle::RUN_HOOK ] ) : 0;
		}
		if ( function_exists( 'as_get_scheduled_actions' ) ) {
			$args   = array(
				'hook'   => Lifecycle::RUN_HOOK,
				'status' => 'pending',
			);
			$count += count( as_get_scheduled_actions( $args, 'ids' ) );
		}
		return $count;
	}

	public function test_daily_then_weekly_then_off_keeps_one_event_or_none() {
		update_option( Store::SCHEDULE, 'daily' );
		$this->assertSame( 1, $this->count_events() );
		$this->assertEqualsWithDelta( time() + DAY_IN_SECONDS, Schedule::next(), 5 );

		update_option( Store::SCHEDULE, 'weekly' );
		$this->assertSame( 1, $this->count_events() );
		$this->assertEqualsWithDelta( time() + WEEK_IN_SECONDS, Schedule::next(), 5 );

		update_option( Store::SCHEDULE, 'off' );
		$this->assertSame( 0, $this->count_events() );
		$this->assertNull( Schedule::next() );
	}

	public function test_adding_the_option_schedules() {
		add_option( Store::SCHEDULE, 'daily' );
		$this->assertSame( 1, $this->count_events() );
	}

	public function test_wp_cron_is_used_without_action_scheduler() {
		Schedule::$action_scheduler = static fn(): bool => false;
		update_option( Store::SCHEDULE, 'daily' );
		$this->assertNotFalse( wp_next_scheduled( Lifecycle::RUN_HOOK ) );
		$this->assertSame( 'daily', wp_get_scheduled_event( Lifecycle::RUN_HOOK )->schedule );
	}

	public function test_run_stores_one_schedule_row_and_skips_without_woocommerce() {
		delete_option( Store::RESULTS );
		Schedule::run( new Runner( static fn(): bool => false ) );
		$rows = Store::results();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'schedule', $rows[0]['trigger'] );
		$this->assertSame( 'skipped', $rows[0]['status'] );
		$this->assertSame( 'WooCommerce is not active', $rows[0]['cause'] );
	}

	public function test_manual_run_still_works_when_off() {
		( new Runner( static fn(): bool => false ) )->run( 'manual' );
		$this->assertSame( 'manual', Store::results()[0]['trigger'] );
		$this->assertSame( 0, $this->count_events() );
	}
}
