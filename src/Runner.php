<?php
/**
 * One run (SPEC §8 F1, F2, §9 #1).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

use Performant\CheckoutTest\Steps\Context;
use Performant\CheckoutTest\Steps\Step;
use Throwable;

/**
 * Runs the steps in order under a lock, a token and a time limit, and stores one result row.
 */
final class Runner {

	public const LOCK       = 'perfchk_lock';
	public const LOCK_TTL   = 120;
	public const TIME_LIMIT = 60;
	public const KEYS       = array( 'add_to_cart', 'cart_page', 'checkout_page', 'shipping_rates', 'order_created', 'thank_you' );

	/**
	 * Step classes, tried in order; classes not built yet are skipped.
	 */
	private const STEPS = array(
		'Performant\\CheckoutTest\\Steps\\Cart',
		'Performant\\CheckoutTest\\Steps\\Checkout',
		'Performant\\CheckoutTest\\Steps\\Shipping',
		'Performant\\CheckoutTest\\Steps\\Order',
		'Performant\\CheckoutTest\\Steps\\ThankYou',
	);

	/**
	 * Tells whether WooCommerce is loaded.
	 *
	 * @var callable
	 */
	private $wc_active;

	/**
	 * Returns the time in seconds, as a float.
	 *
	 * @var callable
	 */
	private $now;

	/**
	 * Tells whether WooCommerce is still active, read from the database. Asked only after a failed run.
	 *
	 * @var callable
	 */
	private $wc_still_active;

	/**
	 * Constructor.
	 *
	 * @param callable|null $wc_active        Returns bool; default checks for WooCommerce.
	 * @param callable|null $now              Returns float seconds; default microtime( true ).
	 * @param callable|null $wc_still_active  Returns bool; default reads active_plugins from the database.
	 */
	public function __construct( ?callable $wc_active = null, ?callable $now = null, ?callable $wc_still_active = null ) {
		$this->wc_active       = $wc_active ?? static fn(): bool => class_exists( 'WooCommerce' );
		$this->now             = $now ?? static fn(): float => microtime( true );
		$this->wc_still_active = $wc_still_active ?? static fn(): bool => self::woo_still_active();
	}

	/**
	 * Whether WooCommerce is active now. The options are re-read because the cache may hold the value from the start of the run.
	 */
	private static function woo_still_active(): bool {
		if ( ! defined( 'WC_PLUGIN_FILE' ) ) {
			return false;
		}
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'active_plugins', 'options' );
		$basename = plugin_basename( WC_PLUGIN_FILE );
		if ( in_array( $basename, (array) get_option( 'active_plugins', array() ), true ) ) {
			return true;
		}
		if ( ! is_multisite() ) {
			return false;
		}
		wp_cache_delete( 'active_sitewide_plugins', 'site-options' );
		return isset( ( (array) get_site_option( 'active_sitewide_plugins', array() ) )[ $basename ] );
	}

	/**
	 * Do one run and return the stored result row.
	 *
	 * @param string $trigger manual|schedule.
	 * @param string $path    Path id; the schedule runs each listed path (F11).
	 * @return array<string, mixed>
	 */
	public function run( string $trigger, string $path = 'default' ): array {
		$started = (int) time();
		$known   = Paths::get( $path );
		if ( null === $known ) {
			return $this->finish( $this->row( $trigger, $started, 'skipped', 'Unknown path: ' . $path, array(), $path ) );
		}
		if ( ! ( $this->wc_active )() ) {
			return $this->finish( $this->row( $trigger, $started, 'skipped', 'WooCommerce is not active', array(), $path ) );
		}
		if ( $this->is_running() ) {
			return $this->skip( $trigger, $path, 'Already running' );
		}
		set_transient( self::LOCK, 'starting', self::LOCK_TTL );

		$lines  = array();
		$status = 'fail';
		$cause  = '';
		try {
			$ctx                            = new Context( new Loopback( Token::issue( $path ) ), Product::ensure(), $path, $known['address'] ?? array() );
			list( $status, $cause, $lines ) = $this->run_steps( $ctx );
		} catch ( Throwable $e ) {
			$cause = $e->getMessage();
		} finally {
			Token::revoke();
			delete_transient( self::LOCK );
		}
		// A run that lost WooCommerce part-way is not a site failure: skip it so no alert goes out.
		if ( in_array( $status, array( 'fail', 'blocked' ), true ) && ! ( $this->wc_still_active )() ) {
			$status = 'skipped';
			$cause  = 'WooCommerce was deactivated during the run';
		}
		return $this->finish( $this->row( $trigger, $started, $status, $cause, $this->complete( $lines ), $path ) );
	}

	/**
	 * Whether a run holds the lock now.
	 */
	public function is_running(): bool {
		return false !== get_transient( self::LOCK );
	}

	/**
	 * Store and announce a skipped row for a path that did not run.
	 *
	 * @param string $trigger manual|schedule.
	 * @param string $path    Path id.
	 * @param string $cause   Why it did not run.
	 * @return array<string, mixed>
	 */
	public function skip( string $trigger, string $path, string $cause ): array {
		return $this->finish( $this->row( $trigger, (int) time(), 'skipped', $cause, array(), $path ) );
	}

	/**
	 * Run the steps until the first line that is not pass, or the time limit.
	 *
	 * @param Context $ctx Run state.
	 * @return array{0: string, 1: string, 2: array<int, array<string, mixed>>}
	 */
	private function run_steps( Context $ctx ): array {
		$begin = $this->time();
		$lines = array();
		foreach ( $this->steps() as $step ) {
			set_transient( self::LOCK, $step->keys()[0] ?? 'running', self::LOCK_TTL );
			try {
				$got = $step->run( $ctx );
			} catch ( Throwable $e ) {
				$got = array( $this->line( $step->keys()[0] ?? 'unknown', 'fail', 0, $e->getMessage() ) );
			}
			foreach ( $got as $line ) {
				$lines[] = $line;
				if ( ! in_array( $line['status'], array( 'pass', 'skipped' ), true ) ) {
					return array( $line['status'], $line['cause'], $lines );
				}
			}
			if ( $this->elapsed( $begin ) > self::TIME_LIMIT ) {
				return array( 'fail', $this->limit_cause(), $lines );
			}
		}
		return array( 'pass', '', $lines );
	}

	/**
	 * Now, in seconds.
	 *
	 * @phpstan-impure
	 */
	private function time(): float {
		return (float) call_user_func( $this->now );
	}

	/**
	 * Seconds since $begin.
	 *
	 * @param float $begin Start time.
	 */
	private function elapsed( float $begin ): float {
		return $this->time() - $begin;
	}

	/**
	 * The cause when the run goes over its budget.
	 */
	private function limit_cause(): string {
		return 'The run took longer than ' . self::TIME_LIMIT . ' s';
	}

	/**
	 * Step objects from the perfchk_steps filter, keeping only classes that exist.
	 *
	 * @return Step[]
	 */
	private function steps(): array {
		/**
		 * Filters the step classes of a run, in order.
		 *
		 * @param string[] $classes Fully qualified class names.
		 */
		$classes = apply_filters( 'perfchk_steps', self::STEPS );
		$steps   = array();
		foreach ( (array) $classes as $class_name ) {
			if ( class_exists( (string) $class_name ) ) {
				$step = new $class_name();
				if ( $step instanceof Step ) {
					$steps[] = $step;
				}
			}
		}
		return $steps;
	}

	/**
	 * Add not_reached lines for every key without one, in SPEC order.
	 *
	 * @param array<int, array<string, mixed>> $lines Lines so far.
	 * @return array<int, array<string, mixed>>
	 */
	private function complete( array $lines ): array {
		$by_key = array();
		foreach ( $lines as $line ) {
			$by_key[ $line['key'] ] = $line + array( 'fix' => '' );
		}
		$out = array();
		foreach ( self::KEYS as $key ) {
			$out[] = $by_key[ $key ] ?? $this->line( $key, 'not_reached', 0, '' );
			unset( $by_key[ $key ] );
		}
		return array_merge( $out, array_values( $by_key ) );
	}

	/**
	 * One result line.
	 *
	 * @param string $key    Step key.
	 * @param string $status Status.
	 * @param int    $ms     Time in ms.
	 * @param string $cause  Cause.
	 * @return array{key: string, status: string, ms: int, cause: string, fix: string}
	 */
	private function line( string $key, string $status, int $ms, string $cause ): array {
		return array(
			'key'    => $key,
			'status' => $status,
			'ms'     => $ms,
			'cause'  => $cause,
			'fix'    => '',
		);
	}

	/**
	 * The fix of the first line that is not pass or not_reached ('' when none).
	 *
	 * @param array<int, array<string, mixed>> $steps Lines.
	 */
	private function first_fix( array $steps ): string {
		foreach ( $steps as $line ) {
			if ( ! in_array( $line['status'], array( 'pass', 'skipped', 'not_reached' ), true ) ) {
				return (string) ( $line['fix'] ?? '' );
			}
		}
		return '';
	}

	/**
	 * The result row. Only step names and short causes: never tokens, cookies or bodies.
	 *
	 * @param string                           $trigger manual|schedule.
	 * @param int                              $started Start time (Unix).
	 * @param string                           $status  Overall status.
	 * @param string                           $cause   Overall cause.
	 * @param array<int, array<string, mixed>> $steps   Lines.
	 * @param string                           $path    Path id.
	 * @return array<string, mixed>
	 */
	private function row( string $trigger, int $started, string $status, string $cause, array $steps, string $path = 'default' ): array {
		$row = array(
			'started_at' => $started,
			'trigger'    => $trigger,
			'status'     => $status,
			'cause'      => $cause,
			'fix'        => 'skipped' === $status ? '' : $this->first_fix( $steps ),
			'ms'         => array_sum( array_column( $steps, 'ms' ) ),
			'steps'      => $steps,
			'path'       => $path,
		);
		if ( null !== ( Paths::get( $path )['address'] ?? null ) ) {
			$row['path_label'] = Paths::get( $path )['label'];
		}
		return $row;
	}

	/**
	 * Store the row and announce it.
	 *
	 * @param array<string, mixed> $result Result row.
	 * @return array<string, mixed>
	 */
	private function finish( array $result ): array {
		Store::add_result( $result );
		/**
		 * Fires once when a run has finished and its row is stored.
		 *
		 * @param array<string, mixed> $result The row.
		 */
		do_action( 'perfchk_run_finished', $result );
		return $result;
	}
}
