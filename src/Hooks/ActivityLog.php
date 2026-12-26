<?php
/**
 * Reports each finished run to Performant Activity Log, when it is active (SPEC §7, §9 #17).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Hooks;

use Performant\CheckoutTest\Admin\Screen;

/**
 * One event per run through perflog_record(). Without that function nothing happens: no query, no option.
 * The event carries no token, cookie, address or response body (SPEC §13).
 */
final class ActivityLog {

	/**
	 * Hook after Alert (10) and Cleanup (20).
	 */
	public static function register(): void {
		add_action( 'perfchk_run_finished', array( self::class, 'after_run' ), 30 );
	}

	/**
	 * Record the run. A failure inside the log never reaches the run.
	 *
	 * @param mixed $result The stored result row.
	 */
	public static function after_run( $result ): void {
		if ( ! function_exists( 'perflog_record' ) || ! is_array( $result ) ) {
			return;
		}
		$status = (string) ( $result['status'] ?? '' );
		$line   = self::first_unpassed( $result );
		$step   = (string) ( $line['key'] ?? '' );
		$cause  = (string) ( $result['cause'] ?? '' );

		try {
			perflog_record(
				array(
					'type'    => 'checkout_test',
					'action'  => $status,
					'summary' => self::summary( $status, $step, $cause ),
					'data'    => array(
						'trigger' => (string) ( $result['trigger'] ?? '' ),
						'step'    => $step,
						'cause'   => $cause,
						'ms'      => (int) ( $result['ms'] ?? 0 ),
					),
				)
			);
		} catch ( \Throwable $e ) {
			return;
		}
	}

	/**
	 * The one-line summary.
	 *
	 * @param string $status Overall status.
	 * @param string $step   Step key, or ''.
	 * @param string $cause  Overall cause.
	 */
	private static function summary( string $status, string $step, string $cause ): string {
		$label = '' !== $step ? Screen::step_label( $step ) : __( 'checkout', 'performant-checkout-test' );
		switch ( $status ) {
			case 'pass':
				return __( 'Checkout test passed', 'performant-checkout-test' );
			case 'skipped':
				/* translators: %s: why the run was skipped. */
				return sprintf( __( 'Checkout test skipped: %s', 'performant-checkout-test' ), $cause );
			case 'blocked':
				/* translators: 1: step name, 2: cause. */
				return sprintf( __( 'Checkout test blocked at %1$s: %2$s', 'performant-checkout-test' ), $label, $cause );
			default:
				/* translators: 1: step name, 2: cause. */
				return sprintf( __( 'Checkout test failed at %1$s: %2$s', 'performant-checkout-test' ), $label, $cause );
		}
	}

	/**
	 * The first line that is neither pass nor not_reached, or an empty array.
	 *
	 * @param array<string, mixed> $result Result row.
	 * @return array<string, mixed>
	 */
	private static function first_unpassed( array $result ): array {
		foreach ( (array) ( $result['steps'] ?? array() ) as $line ) {
			if ( is_array( $line ) && ! in_array( $line['status'] ?? '', array( 'pass', 'not_reached' ), true ) ) {
				return $line;
			}
		}
		return array();
	}
}
