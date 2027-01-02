<?php
/**
 * Uninstall (SPEC §14): removes the options, transients, scheduled events, the hidden test product and every
 * test order, on each site of a network. "Keep data" (option perfchk_keep_data = '1') keeps the results and
 * settings, never the product or test orders.
 *
 * Uses no plugin class, so the names are written out here; keep them in step with Store, Lifecycle, Cleanup,
 * Product and Gateway.
 *
 * @package Performant\CheckoutTest
 */

// This file must parse on old PHP, as the bootstrap does: no PHP 8 syntax here.

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- One-off lookups by our own meta keys at uninstall.

/**
 * Post IDs of one post type carrying a meta value, lowest first. Reads the tables, so it also finds orders whose
 * status WooCommerce (not loaded at uninstall) would have registered.
 */
$perfchk_post_ids = static function ( $post_type, $meta_key ) {
	global $wpdb;
	$ids = $wpdb->get_col(
		$wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID
			WHERE p.post_type = %s AND m.meta_key = %s AND m.meta_value = '1' ORDER BY p.ID ASC",
			$post_type,
			$meta_key
		)
	);
	return array_map( 'intval', (array) $ids );
};

$perfchk_delete_test_orders = static function () use ( $perfchk_post_ids ) {
	if ( ! function_exists( 'wc_get_orders' ) ) {
		// Without WooCommerce only orders stored as posts can be deleted safely; HPOS orders stay (#56).
		foreach ( $perfchk_post_ids( 'shop_order', '_perfchk_test' ) as $id ) {
			wp_delete_post( $id, true );
		}
		return;
	}
	// Batches until one deletes nothing: an order that fails to delete stays and cannot loop forever.
	do {
		$deleted = 0;
		$orders  = wc_get_orders(
			array(
				'status'     => 'any',
				'type'       => 'shop_order',
				'meta_key'   => '_perfchk_test', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Uninstall only.
				'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- As above.
				'orderby'    => 'ID',
				'order'      => 'ASC',
				'limit'      => 50,
				'return'     => 'objects',
			)
		);
		foreach ( is_array( $orders ) ? $orders : array() as $order ) {
			// Never an order without the marker, whatever the query returned.
			if ( '1' !== (string) $order->get_meta( '_perfchk_test' ) ) {
				continue;
			}
			try {
				$deleted += $order->delete( true ) ? 1 : 0;
			} catch ( Exception $e ) {
				continue;
			}
		}
	} while ( $deleted > 0 );
};

$perfchk_delete_test_products = static function () use ( $perfchk_post_ids ) {
	$ids    = $perfchk_post_ids( 'product', '_perfchk_test_product' );
	$stored = (int) get_option( 'perfchk_product_id', 0 );
	if ( $stored > 0 && 'product' === get_post_type( $stored ) && '1' === (string) get_post_meta( $stored, '_perfchk_test_product', true ) ) {
		$ids[] = $stored;
	}
	foreach ( array_unique( $ids ) as $id ) {
		wp_delete_post( $id, true );
	}
};

$perfchk_uninstall_site = static function () use ( $perfchk_delete_test_orders, $perfchk_delete_test_products ) {
	$keep_data = '1' === (string) get_option( 'perfchk_keep_data', '' );

	$perfchk_delete_test_orders();
	$perfchk_delete_test_products();

	$options = array( 'perfchk_product_id' );
	if ( ! $keep_data ) {
		$options = array_merge( $options, array( 'perfchk_schedule', 'perfchk_alert', 'perfchk_results', 'perfchk_alert_state', 'perfchk_keep_data', 'perfchk_schedule_paths' ) );
	}
	foreach ( $options as $option ) {
		delete_option( $option );
	}
	delete_transient( 'perfchk_lock' );
	delete_transient( 'perfchk_token' );

	// Every instance, whatever its arguments.
	wp_unschedule_hook( 'perfchk_run' );
	wp_unschedule_hook( 'perfchk_sweep' );
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( 'perfchk_run' );
	}
};

if ( is_multisite() ) {
	$perfchk_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $perfchk_site_ids as $perfchk_site_id ) {
		switch_to_blog( (int) $perfchk_site_id );
		$perfchk_uninstall_site();
		restore_current_blog();
	}
} else {
	$perfchk_uninstall_site();
}
