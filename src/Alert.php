<?php
/**
 * Emails the owner once per failure episode of each path (SPEC §6.9, §8 F5, F11, §9 #14).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

use Performant\CheckoutTest\Admin\Screen;

/**
 * After each run, per path: a fail or blocked row with no episode open for its path sends one email and opens
 * that path's episode; a pass row with its path's episode open sends one "works again" email and closes it. The
 * default path alerts on any trigger; an extra path only from the schedule (F10, F11). Skipped rows tested nothing and
 * change nothing. While alerts are off nothing is sent, ever. A send failure is kept for the screen (N10).
 */
final class Alert {

	/**
	 * Hook after the run's row is stored; before Cleanup (priority 20).
	 */
	public static function register(): void {
		add_action( 'perfchk_run_finished', array( self::class, 'after_run' ), 10 );
	}

	/**
	 * Decide whether this row opens or closes an episode, and mail if it does.
	 *
	 * @param mixed $result The stored result row.
	 */
	public static function after_run( $result ): void {
		if ( ! is_array( $result ) || ! Store::alert()['enabled'] ) {
			return;
		}
		$path = (string) ( $result['path'] ?? Paths::DEFAULT_ID );
		$path = '' !== $path ? $path : Paths::DEFAULT_ID;
		// An extra path alerts only from the schedule; on request it never touches any episode (SPEC §7, F10).
		if ( Paths::DEFAULT_ID !== $path && 'schedule' !== ( $result['trigger'] ?? '' ) ) {
			return;
		}
		$status = (string) ( $result['status'] ?? '' );
		$open   = null !== Store::alert_state( $path )['step'];
		$name   = self::path_name( $path, $result );

		if ( ! $open && in_array( $status, array( 'fail', 'blocked' ), true ) ) {
			$line = self::failed_line( $result );
			$key  = (string) ( $line['key'] ?? '' );
			$step = '' !== $key ? Screen::step_label( $key ) : __( 'Checkout', 'performant-checkout-test' );
			self::send( $path, $key, self::failure_subject( $status, $step, $name ), self::failure_body( $status, $step, $name, $result, $line ) );
			return;
		}
		if ( $open && 'pass' === $status ) {
			self::send( $path, null, self::recovered_subject( $name ), self::recovered_body( $result ) );
		}
	}

	/**
	 * The path's name in a mail: empty for default, Digital, else the row's label. Never an address field.
	 *
	 * @param string               $path   Path id.
	 * @param array<string, mixed> $result Result row.
	 */
	private static function path_name( string $path, array $result ): string {
		if ( Paths::DEFAULT_ID === $path ) {
			return '';
		}
		if ( Paths::DIGITAL_ID === $path ) {
			return __( 'Digital', 'performant-checkout-test' );
		}
		return (string) ( $result['path_label'] ?? Paths::get( $path )['label'] ?? $path );
	}

	/**
	 * A subject with " (path: <name>)" after it for an extra path; unchanged for default.
	 *
	 * @param string $subject Subject.
	 * @param string $name    Path name, empty for default.
	 */
	private static function with_path( string $subject, string $name ): string {
		/* translators: 1: mail subject, 2: path name. */
		return '' === $name ? $subject : sprintf( __( '%1$s (path: %2$s)', 'performant-checkout-test' ), $subject, $name );
	}

	/**
	 * Send the mail and record the episode, with the send error when wp_mail() fails. Either way the episode
	 * counts as alerted, so a broken mailer does not mean a mail on every run.
	 *
	 * @param string      $path    Path id whose episode this is.
	 * @param string|null $step    The episode's step key, or null to close it.
	 * @param string      $subject Subject.
	 * @param string      $body    Plain-text body.
	 */
	private static function send( string $path, ?string $step, string $subject, string $body ): void {
		$reason   = '';
		$listener = static function ( $error ) use ( &$reason ): void {
			if ( $error instanceof \WP_Error ) {
				$reason = $error->get_error_message();
			}
		};
		add_action( 'wp_mail_failed', $listener );
		$sent = wp_mail( Store::alert_address(), $subject, $body );
		remove_action( 'wp_mail_failed', $listener );

		$error = null;
		if ( ! $sent ) {
			$error = '' !== $reason ? $reason : __( 'The site could not send the email.', 'performant-checkout-test' );
		}
		Store::set_alert_state( $step, $error, $path );
	}

	/**
	 * The first line that is neither pass nor not_reached, or an empty array.
	 *
	 * @param array<string, mixed> $result Result row.
	 * @return array<string, mixed>
	 */
	private static function failed_line( array $result ): array {
		foreach ( (array) ( $result['steps'] ?? array() ) as $line ) {
			if ( is_array( $line ) && ! in_array( $line['status'] ?? '', array( 'pass', 'not_reached' ), true ) ) {
				return $line;
			}
		}
		return array();
	}

	/**
	 * Subject of a failure or blocked mail.
	 *
	 * @param string $status fail|blocked.
	 * @param string $step   Step label.
	 * @param string $name   Path name, empty for default.
	 */
	private static function failure_subject( string $status, string $step, string $name ): string {
		/* translators: 1: site name, 2: step name. */
		$format = 'blocked' === $status ? __( '[%1$s] Checkout test blocked: %2$s', 'performant-checkout-test' ) : __( '[%1$s] Checkout test failed: %2$s', 'performant-checkout-test' );
		return self::with_path( sprintf( $format, self::site_name(), $step ), $name );
	}

	/**
	 * Body of a failure or blocked mail.
	 *
	 * @param string               $status fail|blocked.
	 * @param string               $step   Step label.
	 * @param string               $name   Path name, empty for default.
	 * @param array<string, mixed> $result Result row.
	 * @param array<string, mixed> $line   The failed line.
	 */
	private static function failure_body( string $status, string $step, string $name, array $result, array $line ): string {
		$cause = (string) ( $result['cause'] ?? '' );
		$cause = '' !== $cause ? $cause : (string) ( $line['cause'] ?? '' );
		$fix   = (string) ( $result['fix'] ?? '' );
		$fix   = '' !== $fix ? $fix : (string) ( $line['fix'] ?? '' );

		/* translators: %s: step name. */
		$lines = array( sprintf( __( 'Step: %s', 'performant-checkout-test' ), $step ) );
		if ( '' !== $name ) {
			/* translators: %s: path name. */
			$lines[] = sprintf( __( 'Path: %s', 'performant-checkout-test' ), $name );
		}
		if ( 'blocked' === $status ) {
			/* translators: %s: why the test was blocked. */
			$lines[] = sprintf( __( 'The test was blocked, not failed: %s', 'performant-checkout-test' ), $cause );
		} else {
			/* translators: %s: what went wrong. */
			$lines[] = sprintf( __( 'Cause: %s', 'performant-checkout-test' ), $cause );
		}
		if ( '' !== $fix ) {
			/* translators: %s: what to do about it. */
			$lines[] = sprintf( __( 'Fix: %s', 'performant-checkout-test' ), $fix );
		}
		return self::body( $lines, $result );
	}

	/**
	 * Subject of the "works again" mail.
	 *
	 * @param string $name Path name, empty for default.
	 */
	private static function recovered_subject( string $name ): string {
		/* translators: %s: site name. */
		return self::with_path( sprintf( __( '[%s] Checkout test works again', 'performant-checkout-test' ), self::site_name() ), $name );
	}

	/**
	 * Body of the "works again" mail.
	 *
	 * @param array<string, mixed> $result Result row.
	 */
	private static function recovered_body( array $result ): string {
		return self::body( array( __( 'The checkout test passed again: every step worked.', 'performant-checkout-test' ) ), $result );
	}

	/**
	 * The lines, then the time, the screen link and the lines every alert carries.
	 *
	 * @param string[]             $lines  Opening lines.
	 * @param array<string, mixed> $result Result row.
	 */
	private static function body( array $lines, array $result ): string {
		$format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		/* translators: %s: date and time of the run. */
		$lines[] = sprintf( __( 'Time: %s', 'performant-checkout-test' ), (string) wp_date( $format, (int) ( $result['started_at'] ?? time() ) ) );
		$lines[] = '';
		/* translators: %s: link to the Checkout Test screen. */
		$lines[] = sprintf( __( 'Details: %s', 'performant-checkout-test' ), admin_url( 'admin.php?page=' . Screen::SLUG ) );
		$lines[] = '';
		$lines[] = __( 'This does not prove your live payment gateway works.', 'performant-checkout-test' );
		$lines[] = __( "To stop these emails, untick 'Email me when a step fails' on the Checkout Test screen.", 'performant-checkout-test' );
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * The site's name as plain text.
	 */
	private static function site_name(): string {
		return wp_specialchars_decode( (string) get_option( 'blogname' ), ENT_QUOTES );
	}
}
