<?php
/**
 * The recurring run (SPEC §8 F1, §9 #13).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

/**
 * Keeps exactly one perfchk_run event in step with the stored schedule (off, daily, weekly) and runs the
 * test when it fires. Uses Action Scheduler when WooCommerce has loaded it, else WP-Cron. Hooks only: no
 * query on normal page loads.
 */
final class Schedule {

	public const GROUP = 'performant-checkout-test';

	/**
	 * Test seam: returns whether Action Scheduler is available. Null means check the function.
	 *
	 * @var callable|null
	 */
	public static $action_scheduler = null;

	/**
	 * Hook the sync to the option and the run to the event.
	 */
	public static function register(): void {
		add_action( 'add_option_' . Store::SCHEDULE, array( self::class, 'sync' ) );
		add_action( 'update_option_' . Store::SCHEDULE, array( self::class, 'sync' ) );
		add_action( Lifecycle::RUN_HOOK, array( self::class, 'run' ) );
	}

	/**
	 * Replace any existing event with one for the stored schedule.
	 */
	public static function sync(): void {
		self::clear();
		$schedule = Store::schedule();
		if ( 'off' === $schedule ) {
			return;
		}
		$interval = 'weekly' === $schedule ? WEEK_IN_SECONDS : DAY_IN_SECONDS;
		$start    = time() + $interval;
		if ( self::uses_action_scheduler() ) {
			// @phpstan-ignore-next-line Action Scheduler is bundled with WooCommerce, not a dependency.
			as_schedule_recurring_action( $start, $interval, Lifecycle::RUN_HOOK, array(), self::GROUP );
			return;
		}
		wp_schedule_event( $start, 'weekly' === $schedule ? 'weekly' : 'daily', Lifecycle::RUN_HOOK );
	}

	/**
	 * Run each listed path in turn (F11). Each run takes and releases the lock itself, so paths never overlap.
	 * When a run holds the lock at the start, every listed path is recorded as skipped and none runs.
	 *
	 * @param Runner|null $runner Test seam; the event passes nothing.
	 */
	public static function run( $runner = null ): void {
		$runner = $runner instanceof Runner ? $runner : new Runner();
		$paths  = Store::schedule_paths();
		if ( $runner->is_running() ) {
			foreach ( $paths as $path ) {
				$runner->skip( 'schedule', $path, 'Already running' );
			}
			return;
		}
		foreach ( $paths as $path ) {
			$runner->run( 'schedule', $path );
		}
	}

	/**
	 * The next run time (UTC timestamp), or null when none is scheduled.
	 */
	public static function next(): ?int {
		$times = array( wp_next_scheduled( Lifecycle::RUN_HOOK ) );
		if ( function_exists( 'as_next_scheduled_action' ) ) {
			$times[] = as_next_scheduled_action( Lifecycle::RUN_HOOK, null, self::GROUP );
		}
		$times = array_filter( $times, static fn( $time ): bool => is_int( $time ) && $time > 0 );
		return $times ? min( $times ) : null;
	}

	/**
	 * Remove the event from both schedulers.
	 */
	private static function clear(): void {
		wp_clear_scheduled_hook( Lifecycle::RUN_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( Lifecycle::RUN_HOOK );
		}
	}

	/**
	 * Whether to use Action Scheduler for the new event.
	 */
	private static function uses_action_scheduler(): bool {
		if ( null !== self::$action_scheduler ) {
			return (bool) ( self::$action_scheduler )();
		}
		return function_exists( 'as_schedule_recurring_action' );
	}
}
