<?php
/**
 * A stand-in for Performant Activity Log's perflog_record(), loaded only by the tests that need it.
 *
 * @package Performant\CheckoutTest
 */

use Performant\CheckoutTest\Tests\ActivityLogTest;

if ( ! function_exists( 'perflog_record' ) ) {
	/**
	 * Record the event for the test, or throw when the test asks.
	 *
	 * @param array<string, mixed> $event The event.
	 * @throws RuntimeException When the test wants the log to fail.
	 */
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Mirrors the other plugin's API.
	function perflog_record( $event ) {
		if ( ActivityLogTest::$throw ) {
			throw new RuntimeException( 'log down' );
		}
		ActivityLogTest::$events[] = $event;
	}
}
