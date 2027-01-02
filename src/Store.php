<?php
/**
 * The plugin's stored data (SPEC §9).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

use WP_Error;

/**
 * Reads and writes the options. Every option is stored with autoload off, and a missing or corrupt
 * value reads as its default.
 */
final class Store {

	public const SCHEDULE    = 'perfchk_schedule';
	public const ALERT       = 'perfchk_alert';
	public const RESULTS     = 'perfchk_results';
	public const ALERT_STATE = 'perfchk_alert_state';
	public const PRODUCT_ID  = 'perfchk_product_id';
	public const KEEP_DATA   = 'perfchk_keep_data';

	public const SCHEDULE_PATHS = 'perfchk_schedule_paths';

	public const SCHEDULES   = array( 'off', 'daily', 'weekly' );
	public const MAX_RESULTS = 30;

	/**
	 * The schedule: off, daily or weekly.
	 */
	public static function schedule(): string {
		$value = get_option( self::SCHEDULE, 'off' );
		return is_string( $value ) && in_array( $value, self::SCHEDULES, true ) ? $value : 'off';
	}

	/**
	 * The path ids the schedule runs (F11), duplicates and non-strings dropped. Missing, corrupt or empty reads
	 * as the default path. An id no longer known is kept, so the schedule can record it as skipped.
	 *
	 * @return string[]
	 */
	public static function schedule_paths(): array {
		$value = get_option( self::SCHEDULE_PATHS, array() );
		$ids   = is_array( $value ) ? array_values( array_unique( array_filter( $value, 'is_string' ) ) ) : array();
		return array() === $ids ? array( Paths::DEFAULT_ID ) : $ids;
	}

	/**
	 * Check the schedule's path ids: each known, at least one. Returns them in path order without duplicates.
	 *
	 * @param mixed $input The ids sent.
	 * @return string[]|WP_Error
	 */
	private static function valid_schedule_paths( $input ) {
		$ids   = is_array( $input ) ? array_map( 'strval', $input ) : array();
		$known = Paths::ids();
		foreach ( $ids as $id ) {
			if ( ! in_array( $id, $known, true ) ) {
				return new WP_Error(
					'perfchk_invalid_schedule_paths',
					sprintf( 'Unknown path "%s". Known paths: %s', $id, implode( ', ', $known ) )
				);
			}
		}
		if ( array() === $ids ) {
			return new WP_Error( 'perfchk_invalid_schedule_paths', 'Choose at least one path to run on the schedule.' );
		}
		return array_values( array_intersect( $known, $ids ) );
	}

	/**
	 * Whether uninstall keeps the results and settings (SPEC §14). Off unless the owner ticks it.
	 */
	public static function keep_data(): bool {
		return '1' === get_option( self::KEEP_DATA, '0' );
	}

	/**
	 * The alert settings.
	 *
	 * @return array{enabled: bool, email: string}
	 */
	public static function alert(): array {
		$value = get_option( self::ALERT, array() );
		$value = is_array( $value ) ? $value : array();
		return array(
			'enabled' => ! empty( $value['enabled'] ),
			'email'   => isset( $value['email'] ) && is_string( $value['email'] ) ? $value['email'] : '',
		);
	}

	/**
	 * The address an alert goes to: the saved one, else the site admin email.
	 */
	public static function alert_address(): string {
		$email = self::alert()['email'];
		return '' !== $email ? $email : (string) get_option( 'admin_email', '' );
	}

	/**
	 * The step of the open failure episode (null when none) and the last alert's send error (null when it sent).
	 *
	 * @return array{step: string|null, error: array{at: int, message: string}|null}
	 */
	public static function alert_state(): array {
		$value = get_option( self::ALERT_STATE, array() );
		$value = is_array( $value ) ? $value : array();
		$step  = isset( $value['step'] ) && is_string( $value['step'] ) ? $value['step'] : null;
		$error = null;
		if ( isset( $value['error'] ) && is_array( $value['error'] ) && isset( $value['error']['message'] ) ) {
			$error = array(
				'at'      => (int) ( $value['error']['at'] ?? 0 ),
				'message' => (string) $value['error']['message'],
			);
		}
		return array(
			'step'  => $step,
			'error' => $error,
		);
	}

	/**
	 * Remember the episode's step (null closes it) and the send error (null when the mail went out).
	 *
	 * @param string|null $step  Step key.
	 * @param string|null $error Why the mail could not be sent; cut to 255 characters.
	 */
	public static function set_alert_state( ?string $step, ?string $error = null ): void {
		self::write(
			self::ALERT_STATE,
			array(
				'step'  => $step,
				'error' => null === $error ? null : array(
					'at'      => time(),
					'message' => mb_substr( $error, 0, 255 ),
				),
			)
		);
	}

	/**
	 * The hidden test product's ID, 0 when none.
	 */
	public static function product_id(): int {
		return max( 0, (int) get_option( self::PRODUCT_ID, 0 ) );
	}

	/**
	 * Remember the hidden test product.
	 *
	 * @param int $id Product ID.
	 */
	public static function set_product_id( int $id ): void {
		self::write( self::PRODUCT_ID, $id );
	}

	/**
	 * Stored results, newest first by started_at.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public static function results(): array {
		$value = get_option( self::RESULTS, array() );
		if ( ! is_array( $value ) ) {
			return array();
		}
		$rows = array_values( array_filter( $value, 'is_array' ) );
		usort(
			$rows,
			static fn( array $a, array $b ): int => (int) ( $b['started_at'] ?? 0 ) <=> (int) ( $a['started_at'] ?? 0 )
		);
		return $rows;
	}

	/**
	 * Add a result row (SPEC §9 shape; never tokens, cookies or response bodies) and keep the newest 30.
	 *
	 * @param array<string, mixed> $result Result row.
	 */
	public static function add_result( array $result ): void {
		$rows = self::results();
		array_unshift( $rows, $result );
		usort(
			$rows,
			static fn( array $a, array $b ): int => (int) ( $b['started_at'] ?? 0 ) <=> (int) ( $a['started_at'] ?? 0 )
		);
		self::write( self::RESULTS, array_slice( $rows, 0, self::MAX_RESULTS ) );
	}

	/**
	 * Validate and save the settings (F7). On any error nothing is saved.
	 *
	 * @param array<string, mixed> $input Keys: schedule, alert_enabled, alert_email, keep_data, schedule_paths. A missing
	 *                                    key keeps the stored value.
	 * @return true|WP_Error
	 */
	public static function save_settings( array $input ) {
		$schedule = isset( $input['schedule'] ) ? sanitize_key( (string) $input['schedule'] ) : self::schedule();
		if ( ! in_array( $schedule, self::SCHEDULES, true ) ) {
			return new WP_Error( 'perfchk_invalid_schedule', 'Choose off, daily or weekly.' );
		}

		$raw_email = isset( $input['alert_email'] ) ? trim( (string) $input['alert_email'] ) : self::alert()['email'];
		if ( '' !== $raw_email && ! is_email( $raw_email ) ) {
			return new WP_Error( 'perfchk_invalid_email', __( 'Enter a valid email address.', 'performant-checkout-test' ) );
		}

		$enabled = array_key_exists( 'alert_enabled', $input ) ? (bool) $input['alert_enabled'] : self::alert()['enabled'];

		$keep = array_key_exists( 'keep_data', $input ) ? (bool) $input['keep_data'] : self::keep_data();

		$paths = array_key_exists( 'schedule_paths', $input ) ? self::valid_schedule_paths( $input['schedule_paths'] ) : self::schedule_paths();
		if ( is_wp_error( $paths ) ) {
			return $paths;
		}

		self::write( self::SCHEDULE, $schedule );
		self::write(
			self::ALERT,
			array(
				'enabled' => $enabled,
				'email'   => sanitize_email( $raw_email ),
			)
		);
		self::write( self::KEEP_DATA, $keep ? '1' : '0' );
		self::write( self::SCHEDULE_PATHS, $paths );
		return true;
	}

	/**
	 * Write an option with autoload off.
	 *
	 * @param string $name  Option name.
	 * @param mixed  $value Value.
	 */
	private static function write( string $name, $value ): void {
		if ( false === get_option( $name ) ) {
			add_option( $name, $value, '', false );
			return;
		}
		update_option( $name, $value, false );
	}
}
