<?php
/**
 * WP-CLI commands: run the checkout test and list stored results (SPEC §8 F1, §9 #18).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

use Performant\CheckoutTest\Admin\Screen;

/**
 * `wp checkout-test run` and `wp checkout-test results`, for a deploy script after an update.
 */
final class Cli {

	public const COMMAND = 'checkout-test';

	/**
	 * Runs one test on a path; returns its stored row.
	 *
	 * @var callable(string, string): array<string, mixed>
	 */
	private $run;

	/**
	 * Prints rows as a table, JSON or CSV (WP-CLI's format_items).
	 *
	 * @var callable(string, array<int, array<string, string>>, string[]): void
	 */
	private $format;

	/**
	 * Constructor. WP-CLI calls it with no arguments.
	 *
	 * @param callable|null $run    Runs one test by trigger and path; default runs the Runner.
	 * @param callable|null $format Formats rows; default is WP-CLI's format_items.
	 */
	public function __construct( ?callable $run = null, ?callable $format = null ) {
		$this->run    = $run ?? static fn( string $trigger, string $path ): array => ( new Runner() )->run( $trigger, $path );
		$this->format = $format ?? static function ( string $format, array $items, array $fields ): void {
			\WP_CLI\Utils\format_items( $format, $items, $fields );
		};
	}

	/**
	 * Register the command only under WP-CLI: the plugin does nothing extra on a normal request.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( self::COMMAND, self::class );
		}
	}

	/**
	 * Run the test now on a path (default: the default path) and print each step. Exits 1 when it fails or
	 * is blocked, so a deploy script can stop. An unknown path is an error and nothing runs.
	 *
	 * @param array<int, string>   $args       Positional arguments; none are used.
	 * @param array<string, mixed> $assoc_args Optional checkout-path: a path id from `Paths::ids()`. Not `path`:
	 *                                         WP-CLI reads its own global --path (the WordPress directory) first.
	 */
	public function run( array $args = array(), array $assoc_args = array() ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI passes $args first.
		$path = (string) ( $assoc_args['checkout-path'] ?? Paths::DEFAULT_ID );
		if ( null === Paths::get( $path ) ) {
			\WP_CLI::error( sprintf( 'Unknown path "%s". Known paths: %s', $path, implode( ', ', Paths::ids() ) ) );
			return;
		}
		$row = ( $this->run )( 'manual', $path );
		foreach ( (array) $row['steps'] as $line ) {
			\WP_CLI::line( self::step_text( $line ) );
		}
		self::report( $row );
	}

	/**
	 * List the stored results, newest first (at most 30).
	 *
	 * @param array<int, string>   $args       Positional arguments; WP-CLI passes them first, none are used.
	 * @param array<string, mixed> $assoc_args Optional format: table, json or csv.
	 */
	public function results( array $args = array(), array $assoc_args = array() ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- WP-CLI passes $args first.
		$rows = array_slice( Store::results(), 0, Store::MAX_RESULTS );
		if ( array() === $rows ) {
			\WP_CLI::log( 'No test has run yet.' );
			return;
		}
		$items = array_map( static fn( array $row ): array => self::item( $row ), $rows );
		( $this->format )( (string) ( $assoc_args['format'] ?? 'table' ), $items, array( 'date', 'trigger', 'path', 'result', 'step', 'cause', 'fix', 'seconds' ) );
	}

	/**
	 * The one success, warning or error line for a finished run.
	 *
	 * @param array<string, mixed> $row Result row.
	 */
	private static function report( array $row ): void {
		$status = (string) $row['status'];
		if ( 'pass' === $status ) {
			\WP_CLI::success( sprintf( 'Checkout test passed%s in %s s.', self::on_path( $row ), self::seconds( $row ) ) );
			return;
		}
		if ( 'skipped' === $status ) {
			\WP_CLI::warning( 'Skipped: ' . (string) $row['cause'] );
			return;
		}
		$word = 'blocked' === $status ? 'Blocked' : 'Failed';
		$step = self::failed_step( $row );
		$fix  = (string) $row['fix'];
		\WP_CLI::error(
			sprintf(
				'%s at %s: %s%s',
				$word,
				'' !== $step ? $step : 'the run',
				(string) $row['cause'],
				'' !== $fix ? ' Fix: ' . $fix : ''
			)
		);
	}

	/**
	 * The phrase that names a run's path, or '' on the default path (' on the "EU" path').
	 *
	 * @param array<string, mixed> $row Result row.
	 */
	private static function on_path( array $row ): string {
		return Paths::DEFAULT_ID === self::path_name( $row ) ? '' : sprintf( ' on the "%s" path', self::path_name( $row ) );
	}

	/**
	 * The name of a row's path: its address label, else its id (default for a row from before paths).
	 *
	 * @param array<string, mixed> $row Result row.
	 */
	private static function path_name( array $row ): string {
		return (string) ( $row['path_label'] ?? $row['path'] ?? Paths::DEFAULT_ID );
	}

	/**
	 * One printed line for a step: label, status and time.
	 *
	 * @param array<string, mixed> $line Step line.
	 */
	private static function step_text( array $line ): string {
		return sprintf(
			'%s: %s (%s s)',
			Screen::step_label( (string) $line['key'] ),
			(string) $line['status'],
			number_format( (int) $line['ms'] / 1000, 1 )
		);
	}

	/**
	 * One table row for a stored result.
	 *
	 * @param array<string, mixed> $row Result row.
	 * @return array<string, string>
	 */
	private static function item( array $row ): array {
		return array(
			'date'    => (string) wp_date( 'Y-m-d H:i', (int) $row['started_at'] ),
			'trigger' => (string) $row['trigger'],
			'path'    => self::path_name( $row ),
			'result'  => (string) $row['status'],
			'step'    => self::failed_step( $row ),
			'cause'   => (string) $row['cause'],
			'fix'     => (string) $row['fix'],
			'seconds' => self::seconds( $row ),
		);
	}

	/**
	 * The label of the first step that is not pass or not reached, or '' when there is none.
	 *
	 * @param array<string, mixed> $row Result row.
	 */
	private static function failed_step( array $row ): string {
		foreach ( (array) $row['steps'] as $line ) {
			if ( ! in_array( $line['status'], array( 'pass', 'not_reached' ), true ) ) {
				return Screen::step_label( (string) $line['key'] );
			}
		}
		return '';
	}

	/**
	 * The run's total time in seconds, one decimal.
	 *
	 * @param array<string, mixed> $row Result row.
	 */
	private static function seconds( array $row ): string {
		return number_format( (int) $row['ms'] / 1000, 1 );
	}
}
