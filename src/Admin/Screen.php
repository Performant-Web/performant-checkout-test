<?php
/**
 * The plugin's one admin screen (SPEC §9 #16, Admin UI).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Admin;

use Performant\CheckoutTest\Store;

/**
 * Server-rendered page under WooCommerce; assets/admin.js adds Run now and polling.
 */
final class Screen {

	public const SLUG = 'performant-checkout-test';
	public const CAP  = 'manage_woocommerce';

	/**
	 * The screen's hook suffix, once the menu is added.
	 *
	 * @var string|false
	 */
	private static $hook = false;

	/**
	 * Hook the menu and the script.
	 */
	public static function register(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Add the WooCommerce submenu.
	 */
	public static function add_menu(): void {
		self::$hook = add_submenu_page(
			'woocommerce',
			__( 'Checkout Test', 'performant-checkout-test' ),
			__( 'Checkout Test', 'performant-checkout-test' ),
			self::CAP,
			self::SLUG,
			array( self::class, 'render' )
		);
	}

	/**
	 * Load the script on our screen only.
	 *
	 * @param string $hook_suffix Current admin page.
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( false === self::$hook || $hook_suffix !== self::$hook ) {
			return;
		}
		wp_enqueue_script(
			'perfchk-admin',
			plugins_url( 'assets/admin.js', PERFCHK_FILE ),
			array( 'wp-api-fetch' ),
			PERFCHK_VERSION,
			true
		);
		wp_localize_script(
			'perfchk-admin',
			'perfchkAdmin',
			array(
				'running' => __( 'Running…', 'performant-checkout-test' ),
				'runNow'  => __( 'Run now', 'performant-checkout-test' ),
				'failed'  => __( 'The test could not be run:', 'performant-checkout-test' ),
				'steps'   => self::step_labels(),
			)
		);
	}

	/**
	 * Print the page.
	 */
	public static function render(): void {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$results = array_slice( Store::results(), 0, Store::MAX_RESULTS );
		echo '<div class="wrap"><h1>' . esc_html__( 'Checkout Test', 'performant-checkout-test' ) . '</h1>';
		echo '<p>' . esc_html__( 'This does not prove your live payment gateway works.', 'performant-checkout-test' ) . '</p>';
		echo '<div id="perfchk-error"></div>';
		echo '<p><button type="button" class="button button-primary" id="perfchk-run">' . esc_html__( 'Run now', 'performant-checkout-test' ) . '</button> ';
		echo '<span id="perfchk-progress" aria-live="polite"></span></p>';
		echo '<p id="perfchk-empty"' . ( $results ? ' hidden' : '' ) . '>' . esc_html__( 'No test has run yet.', 'performant-checkout-test' ) . '</p>';
		self::table( $results );
		echo '</div>';
	}

	/**
	 * The results table (hidden while empty; the JS fills it).
	 *
	 * @param array<int, array<string, mixed>> $results Rows, newest first.
	 */
	private static function table( array $results ): void {
		echo '<table class="widefat striped" id="perfchk-results"' . ( $results ? '' : ' hidden' ) . '><thead><tr>';
		foreach ( self::headers() as $head ) {
			echo '<th>' . esc_html( $head ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $results as $row ) {
			echo '<tr>';
			foreach ( self::cells( $row ) as $cell ) {
				echo '<td>' . esc_html( $cell ) . '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * The table headers, translated (escaped when printed).
	 *
	 * @return string[]
	 */
	private static function headers(): array {
		return array(
			__( 'Date', 'performant-checkout-test' ),
			__( 'Trigger', 'performant-checkout-test' ),
			__( 'Result', 'performant-checkout-test' ),
			__( 'Step', 'performant-checkout-test' ),
			__( 'Cause', 'performant-checkout-test' ),
			__( 'Fix', 'performant-checkout-test' ),
			__( 'Time', 'performant-checkout-test' ),
		);
	}

	/**
	 * A status in plain words; an unknown status is shown as stored.
	 *
	 * @param string $status pass, fail, blocked, skipped or not_reached.
	 */
	public static function status_label( string $status ): string {
		$labels = array(
			'pass'        => __( 'Passed', 'performant-checkout-test' ),
			'fail'        => __( 'Failed', 'performant-checkout-test' ),
			'blocked'     => __( 'Blocked', 'performant-checkout-test' ),
			'skipped'     => __( 'Skipped', 'performant-checkout-test' ),
			'not_reached' => __( 'Not reached', 'performant-checkout-test' ),
		);
		return $labels[ $status ] ?? $status;
	}

	/**
	 * A step key in plain words; a key added through perfchk_steps is shown as stored.
	 *
	 * @param string $key Step key.
	 */
	public static function step_label( string $key ): string {
		return self::step_labels()[ $key ] ?? $key;
	}

	/**
	 * Every built-in step key with its plain-words label (also passed to assets/admin.js).
	 *
	 * @return array<string, string>
	 */
	public static function step_labels(): array {
		return array(
			'add_to_cart'    => __( 'Add to cart', 'performant-checkout-test' ),
			'cart_page'      => __( 'Cart page', 'performant-checkout-test' ),
			'checkout_page'  => __( 'Checkout page', 'performant-checkout-test' ),
			'shipping_rates' => __( 'Shipping rates', 'performant-checkout-test' ),
			'order_created'  => __( 'Order created', 'performant-checkout-test' ),
			'thank_you'      => __( 'Thank-you page', 'performant-checkout-test' ),
		);
	}

	/**
	 * The cell texts of one row.
	 *
	 * @param array<string, mixed> $row Result row.
	 * @return string[]
	 */
	private static function cells( array $row ): array {
		$step = '';
		foreach ( (array) ( $row['steps'] ?? array() ) as $line ) {
			if ( is_array( $line ) && 'pass' !== ( $line['status'] ?? '' ) && 'not_reached' !== ( $line['status'] ?? '' ) ) {
				$step = self::step_label( (string) ( $line['key'] ?? '' ) );
				break;
			}
		}
		$trigger = 'schedule' === ( $row['trigger'] ?? '' ) ? __( 'Schedule', 'performant-checkout-test' ) : __( 'Run now', 'performant-checkout-test' );
		return array(
			(string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) ( $row['started_at'] ?? 0 ) ),
			$trigger,
			self::status_label( (string) ( $row['status'] ?? '' ) ),
			$step,
			(string) ( $row['cause'] ?? '' ),
			(string) ( $row['fix'] ?? '' ),
			(string) round( (int) ( $row['ms'] ?? 0 ) / 1000, 1 ) . ' s',
		);
	}
}
