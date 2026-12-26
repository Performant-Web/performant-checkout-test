<?php
/**
 * Deletes test orders and keeps them out of reports (SPEC §6.4, §8 F3, §9 #12).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

/**
 * Deletes the run's test order when the run ends, hides test orders from Analytics meanwhile, and a daily
 * sweeper deletes leftovers older than a day, 20 per batch. A test order is one with Gateway::ORDER_META = 1,
 * found only through WooCommerce CRUD so HPOS and posts storage both work.
 */
final class Cleanup {

	public const SWEEP_HOOK = 'perfchk_sweep';
	public const BATCH      = 20;

	/**
	 * Batches deleted after one run; a run makes one order, so the cap only bounds the work.
	 */
	private const RUN_BATCHES = 5;

	/**
	 * Only leftovers older than this are swept, so a run still going is never touched.
	 */
	private const SWEEP_AGE = DAY_IN_SECONDS;

	/**
	 * Delay before the next batch when a sweep found a full one.
	 */
	private const NEXT_BATCH_DELAY = 5 * MINUTE_IN_SECONDS;

	/**
	 * Hook the cleanup, the sweeper and the Analytics exclusion.
	 */
	public static function register(): void {
		// After Alert (default 10), which reads the run's result first.
		add_action( 'perfchk_run_finished', array( self::class, 'after_run' ), 20 );
		add_action( self::SWEEP_HOOK, array( self::class, 'sweep' ) );
		add_filter( 'woocommerce_analytics_excluded_statuses', array( self::class, 'exclude_from_analytics' ) );
	}

	/**
	 * Delete every test order, then make sure the daily sweeper is scheduled.
	 */
	public static function after_run(): void {
		self::schedule_sweep();
		for ( $batch = 0; $batch < self::RUN_BATCHES; $batch++ ) {
			$orders = self::find_orders();
			self::delete_orders( $orders );
			if ( count( $orders ) < self::BATCH ) {
				return;
			}
		}
	}

	/**
	 * Delete one batch of test orders older than a day; when the batch was full, sweep again shortly.
	 */
	public static function sweep(): void {
		$orders = self::find_orders( time() - self::SWEEP_AGE );
		self::delete_orders( $orders );
		if ( count( $orders ) >= self::BATCH ) {
			wp_schedule_single_event( time() + self::NEXT_BATCH_DELAY, self::SWEEP_HOOK );
		}
	}

	/**
	 * Add the test status to the statuses WooCommerce Analytics leaves out.
	 *
	 * @param mixed $statuses Statuses, without the wc- prefix.
	 * @return mixed
	 */
	public static function exclude_from_analytics( $statuses ) {
		if ( ! is_array( $statuses ) ) {
			return $statuses;
		}
		$status = substr( Gateway::STATUS, 3 );
		if ( ! in_array( $status, $statuses, true ) ) {
			$statuses[] = $status;
		}
		return $statuses;
	}

	/**
	 * Schedule the daily sweep, if it isn't already. Activation does nothing (SPEC §14), so the first run does it.
	 */
	private static function schedule_sweep(): void {
		if ( false === wp_next_scheduled( self::SWEEP_HOOK ) ) {
			wp_schedule_event( time() + DAY_IN_SECONDS, 'daily', self::SWEEP_HOOK );
		}
	}

	/**
	 * One batch of test orders, oldest first.
	 *
	 * @param int|null $created_before Only orders created before this Unix time; null for any.
	 * @return \WC_Order[]
	 */
	private static function find_orders( ?int $created_before = null ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$args = array(
			'status'     => self::statuses(),
			'meta_key'   => Gateway::ORDER_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Only on a run's end and the daily sweep.
			'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
			'type'       => 'shop_order',
			'limit'      => self::BATCH,
			'orderby'    => 'date',
			'order'      => 'ASC',
			'return'     => 'objects',
		);
		if ( null !== $created_before ) {
			$args['date_created'] = '<' . $created_before;
		}
		$orders = wc_get_orders( $args );
		return is_array( $orders ) ? array_filter( $orders, static fn( $order ): bool => $order instanceof \WC_Order ) : array();
	}

	/**
	 * Every status a test order can sit in. "any" would miss the test status (registered with
	 * exclude_from_search) and WooCommerce's checkout-draft, and an order cut off mid-checkout is a draft.
	 *
	 * @return string[]
	 */
	private static function statuses(): array {
		$known = array_map( 'strval', array_keys( wc_get_order_statuses() ) );
		return array_values( array_unique( array_merge( $known, array( Gateway::STATUS, 'trash', 'wc-checkout-draft' ) ) ) );
	}

	/**
	 * Delete orders outright (no trash). An order that fails to delete is skipped; the next sweep tries again.
	 *
	 * @param \WC_Order[] $orders Test orders.
	 */
	private static function delete_orders( array $orders ): void {
		foreach ( $orders as $order ) {
			// Never an order without the marker, whatever the query returned.
			if ( ! Gateway::is_test_order( false, $order ) ) {
				continue;
			}
			try {
				$order->delete( true );
			} catch ( \Throwable $e ) {
				continue;
			}
		}
	}
}
