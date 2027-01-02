<?php
/**
 * Schedule tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Alert;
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

	private function steps_filter(): void {
		Fake_Step::$script = array();
		Fake_Step::$calls  = 0;
		Fake_Step::$on_run = null;
		delete_option( Store::RESULTS );
		delete_option( Store::SCHEDULE_PATHS );
		delete_transient( Runner::LOCK );
		add_filter( 'perfchk_steps', static fn() => array( Fake_Step::class ) );
	}

	private function active_runner(): Runner {
		return new Runner( static fn(): bool => true, null, static fn(): bool => true );
	}

	/**
	 * Stored rows as path => status/cause, in the order they were stored.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function rows(): array {
		return array_reverse( Store::results() );
	}

	public function test_tick_without_option_runs_default_once() {
		$this->steps_filter();
		Schedule::run( $this->active_runner() );
		$rows = $this->rows();
		$this->assertCount( 1, $rows );
		$this->assertSame( 'schedule', $rows[0]['trigger'] );
		$this->assertSame( 'default', $rows[0]['path'] );
	}

	public function test_tick_runs_each_listed_path_and_frees_the_lock() {
		$this->steps_filter();
		update_option( Store::SCHEDULE_PATHS, array( 'default', 'digital' ) );
		Schedule::run( $this->active_runner() );
		$rows = $this->rows();
		$this->assertSame( array( 'default', 'digital' ), array_column( $rows, 'path' ) );
		$this->assertSame( array( 'schedule', 'schedule' ), array_column( $rows, 'trigger' ) );
		$this->assertFalse( get_transient( Runner::LOCK ) );
	}

	public function test_slow_first_path_does_not_stop_the_second() {
		$this->steps_filter();
		update_option( Store::SCHEDULE_PATHS, array( 'default', 'digital' ) );
		Fake_Step::$on_run = static function () {
			if ( 1 === Fake_Step::$calls ) {
				Fake_Step::$script['add_to_cart'] = array( 'fail', 'No answer within 10 s' );
			} else {
				Fake_Step::$script = array();
			}
		};
		Schedule::run( $this->active_runner() );
		$rows = $this->rows();
		$this->assertSame( 'fail', $rows[0]['status'] );
		$this->assertSame( 'No answer within 10 s', $rows[0]['cause'] );
		$this->assertSame( 'digital', $rows[1]['path'] );
		$this->assertSame( 'pass', $rows[1]['status'] );
		$this->assertSame( 2, Fake_Step::$calls );
	}

	public function test_unknown_path_is_skipped_and_sends_no_mail() {
		$this->steps_filter();
		update_option( Store::SCHEDULE_PATHS, array( 'default', 'gone' ) );
		update_option( Store::ALERT, array( 'enabled' => true ) );
		Alert::register();
		$mails = 0;
		add_filter(
			'pre_wp_mail',
			static function () use ( &$mails ) {
				++$mails;
				return true;
			}
		);
		Schedule::run( $this->active_runner() );
		$rows = $this->rows();
		$this->assertSame( 'default', $rows[0]['path'] );
		$this->assertSame( 'skipped', $rows[1]['status'] );
		$this->assertSame( 'Unknown path: gone', $rows[1]['cause'] );
		$this->assertSame( 0, $mails );
	}

	public function test_held_lock_skips_every_listed_path() {
		$this->steps_filter();
		update_option( Store::SCHEDULE_PATHS, array( 'default', 'digital' ) );
		set_transient( Runner::LOCK, 'cart_page', Runner::LOCK_TTL );
		Schedule::run( $this->active_runner() );
		$rows = $this->rows();
		$this->assertSame( array( 'default', 'digital' ), array_column( $rows, 'path' ) );
		$this->assertSame( array( 'skipped', 'skipped' ), array_column( $rows, 'status' ) );
		$this->assertSame( array( 'Already running', 'Already running' ), array_column( $rows, 'cause' ) );
		$this->assertSame( 0, Fake_Step::$calls );
		delete_transient( Runner::LOCK );
	}
}
