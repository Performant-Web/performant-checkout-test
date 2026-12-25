<?php
/**
 * Deactivation.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

/**
 * Deactivation stops the schedule and the sweeper, clears the run's transients; stored data stays (SPEC §14).
 * Activation does nothing: nothing runs and nothing is created until the first run.
 */
final class Lifecycle {

	public const RUN_HOOK = 'perfchk_run';

	/**
	 * Register the deactivation hook.
	 *
	 * @param string $file Main plugin file.
	 */
	public static function register( string $file ): void {
		register_deactivation_hook( $file, array( self::class, 'deactivate' ) );
	}

	/**
	 * Stop the scheduled events and clear the run lock and token.
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::RUN_HOOK );
		wp_clear_scheduled_hook( Cleanup::SWEEP_HOOK );
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::RUN_HOOK );
		}
		delete_transient( 'perfchk_lock' );
		delete_transient( 'perfchk_token' );
	}
}
