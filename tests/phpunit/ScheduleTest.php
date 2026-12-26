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
 * Covers the recurring event (SPEC §12 F1). Each scheduling test runs once per scheduler: WP-Cron, and
 * Action Scheduler (only when WooCommerce has loaded it, as the other WooCommerce tests do).
 */
class ScheduleTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		Schedule::$action_scheduler = null;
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

	/**
	 * Force the scheduler under test, so each variant runs whatever WooCommerce is doing.
	 *
	 * @param bool $action_scheduler True to use Action Scheduler, false for WP-Cron.
	 */
	private function use_scheduler( bool $action_scheduler ): void {
		Schedule::$action_scheduler = static fn(): bool => $action_scheduler;
	}

	private function require_action_scheduler(): void {
		if ( ! function_exists( 'as_schedule_recurring_action' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
	}

	private function count_wp_cron(): int {
		$count = 0;
		foreach ( (array) _get_cron_array() as $hooks ) {
			$count += isset( $hooks[ Lifecycle::RUN_HOOK ] ) ? count( $hooks[ Lifecycle::RUN_HOOK ] ) : 0;
		}
		return $count;
	}

	private function count_action_scheduler(): int {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return 0;
		}
		$args = array(
			'hook'   => Lifecycle::RUN_HOOK,
			'status' => 'pending',
			'group'  => Schedule::GROUP,
		);
		return count( as_get_scheduled_actions( $args, 'ids' ) );
	}

	/**
	 * The expected count is on the scheduler in use; the other one must hold none.
	 *
	 * @param int  $expected         Events expected on the scheduler in use.
	 * @param bool $action_scheduler True when Action Scheduler is the scheduler in use.
	 */
	private function assert_events( int $expected, bool $action_scheduler ): void {
		$this->assertSame( $action_scheduler ? 0 : $expected, $this->count_wp_cron(), 'WP-Cron events' );
		$this->assertSame( $action_scheduler ? $expected : 0, $this->count_action_scheduler(), 'Action Scheduler actions' );
	}

	private function run_daily_weekly_off( bool $action_scheduler ): void {
		$this->use_scheduler( $action_scheduler );

		update_option( Store::SCHEDULE, 'daily' );
		$this->assert_events( 1, $action_scheduler );
		$this->assertEqualsWithDelta( time() + DAY_IN_SECONDS, Schedule::next(), 5 );

		update_option( Store::SCHEDULE, 'weekly' );
		$this->assert_events( 1, $action_scheduler );
		$this->assertEqualsWithDelta( time() + WEEK_IN_SECONDS, Schedule::next(), 5 );

		update_option( Store::SCHEDULE, 'off' );
		$this->assert_events( 0, $action_scheduler );
		$this->assertNull( Schedule::next() );
	}

	private function run_add_option_schedules( bool $action_scheduler ): void {
		$this->use_scheduler( $action_scheduler );

		add_option( Store::SCHEDULE, 'daily' );
		$this->assert_events( 1, $action_scheduler );
	}

	public function test_daily_then_weekly_then_off_with_wp_cron() {
		$this->run_daily_weekly_off( false );
	}

	public function test_daily_then_weekly_then_off_with_action_scheduler() {
		$this->require_action_scheduler();
		$this->run_daily_weekly_off( true );
	}

	public function test_adding_the_option_schedules_with_wp_cron() {
		$this->run_add_option_schedules( false );
	}

	public function test_adding_the_option_schedules_with_action_scheduler() {
		$this->require_action_scheduler();
		$this->run_add_option_schedules( true );
	}

	public function test_wp_cron_event_uses_the_daily_recurrence() {
		$this->use_scheduler( false );
		update_option( Store::SCHEDULE, 'daily' );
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
		$this->assertSame( 0, $this->count_wp_cron() + $this->count_action_scheduler() );
	}
}
