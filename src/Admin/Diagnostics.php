<?php
/**
 * Copy diagnostics block and Site Health → Info section (SPEC §9 #19, CORE C8).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Admin;

use Performant\CheckoutTest\Cleanup;
use Performant\CheckoutTest\Schedule;
use Performant\CheckoutTest\Store;

/**
 * Plain facts for a support request. Nothing personal: no addresses, no paths, no tokens; nothing is sent anywhere.
 */
final class Diagnostics {

	public const SECTION = 'performant-checkout-test';

	/**
	 * Hook Site Health (the filter runs only on that screen).
	 */
	public static function register(): void {
		add_filter( 'debug_information', array( self::class, 'debug_information' ) );
	}

	/**
	 * Add our section to Site Health → Info.
	 *
	 * @param mixed $info Sections.
	 * @return mixed
	 */
	public static function debug_information( $info ) {
		if ( ! is_array( $info ) ) {
			return $info;
		}
		$fields = array();
		foreach ( self::fields() as $label => $value ) {
			$fields[ sanitize_key( $label ) ] = array(
				'label' => $label,
				'value' => $value,
			);
		}
		$info[ self::SECTION ] = array(
			'label'  => __( 'Performant Checkout Test', 'performant-checkout-test' ),
			'fields' => $fields,
		);
		return $info;
	}

	/**
	 * The whole block as plain text, one "Label: value" per line.
	 */
	public static function text(): string {
		$lines = array();
		foreach ( self::fields() as $label => $value ) {
			$lines[] = $label . ': ' . $value;
		}
		$results = array_slice( Store::results(), 0, 10 );
		$lines[] = 'Last results: ' . ( $results ? '' : 'none' );
		foreach ( $results as $row ) {
			$lines[] = implode( ' | ', array( gmdate( 'Y-m-d H:i', (int) ( $row['started_at'] ?? 0 ) ), (string) ( $row['trigger'] ?? '' ), (string) ( $row['status'] ?? '' ), self::failed_key( $row ), self::clean( (string) ( $row['cause'] ?? '' ) ) ) );
		}
		$last    = $results[0] ?? array();
		$error   = Store::alert_state()['error'];
		$lines[] = 'Last cause: ' . self::clean( (string) ( $last['cause'] ?? '' ) );
		$lines[] = 'Last fix: ' . self::clean( (string) ( $last['fix'] ?? '' ) );
		$lines[] = 'Last alert send error: ' . ( null === $error ? '' : self::clean( (string) $error['message'] ) );
		return implode( "\n", $lines );
	}

	/**
	 * Label => value facts (no results).
	 *
	 * @return array<string, string>
	 */
	public static function fields(): array {
		global $wpdb;
		$home   = (string) wp_parse_url( home_url(), PHP_URL_SCHEME ) . '://' . (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$sweep  = wp_next_scheduled( Cleanup::SWEEP_HOOK );
		$fields = array(
			'WordPress'                => get_bloginfo( 'version' ),
			'PHP'                      => PHP_VERSION,
			'Database server'          => is_object( $wpdb ) && method_exists( $wpdb, 'db_server_info' ) ? (string) $wpdb->db_server_info() : '',
			'Web server'               => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
			'Home URL'                 => $home,
			'Multisite'                => self::yes( is_multisite() ),
			'Plugin version'           => PERFCHK_VERSION,
			'WooCommerce'              => defined( 'WC_VERSION' ) ? WC_VERSION : 'not active',
			'HPOS'                     => self::on( 'yes' === get_option( 'woocommerce_custom_orders_table_enabled' ) ),
			'Checkout type'            => self::checkout_type(),
			'Schedule'                 => Store::schedule(),
			'Next run (UTC)'           => self::utc( Schedule::next() ),
			'Cleanup sweep next (UTC)' => self::utc( is_int( $sweep ) ? $sweep : null ),
			'Action Scheduler'         => self::yes( function_exists( 'as_schedule_recurring_action' ) ),
			'Alerts'                   => self::on( Store::alert()['enabled'] ),
			'Hidden product exists'    => self::yes( Store::product_id() > 0 && 'product' === get_post_type( Store::product_id() ) ),
			'Theme'                    => self::theme(),
			'Active plugins'           => self::plugins(),
		);
		return $fields;
	}

	/**
	 * Cut every URL in a text to scheme and host.
	 *
	 * @param string $text Text.
	 */
	public static function clean( string $text ): string {
		return (string) preg_replace_callback(
			'#https?://[^\s/"\'<>]+[^\s"\'<>]*#i',
			static fn( array $m ): string => wp_parse_url( $m[0], PHP_URL_SCHEME ) . '://' . wp_parse_url( $m[0], PHP_URL_HOST ),
			$text
		);
	}

	/**
	 * The first step that did not pass, or empty.
	 *
	 * @param array<string, mixed> $row Result row.
	 */
	private static function failed_key( array $row ): string {
		foreach ( (array) ( $row['steps'] ?? array() ) as $line ) {
			if ( is_array( $line ) && ! in_array( $line['status'] ?? '', array( 'pass', 'not_reached' ), true ) ) {
				return (string) ( $line['key'] ?? '' );
			}
		}
		return '';
	}

	/**
	 * Block or classic, from the checkout page's content.
	 */
	private static function checkout_type(): string {
		$id = (int) get_option( 'woocommerce_checkout_page_id', 0 );
		if ( $id <= 0 || ! get_post( $id ) ) {
			return 'unknown';
		}
		return has_block( 'woocommerce/checkout', $id ) ? 'block' : 'classic';
	}

	/**
	 * Active theme name and version.
	 */
	private static function theme(): string {
		$theme = wp_get_theme();
		return $theme->get( 'Name' ) . ' ' . $theme->get( 'Version' );
	}

	/**
	 * Active plugin names and versions, comma separated.
	 */
	private static function plugins(): string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all    = get_plugins();
		$active = (array) get_option( 'active_plugins', array() );
		$names  = array();
		foreach ( $active as $file ) {
			if ( isset( $all[ $file ] ) ) {
				$names[] = $all[ $file ]['Name'] . ' ' . $all[ $file ]['Version'];
			}
		}
		return implode( ', ', $names );
	}

	/**
	 * A UTC timestamp as text, or "none".
	 *
	 * @param int|null $time Timestamp.
	 */
	private static function utc( ?int $time ): string {
		return null === $time ? 'none' : gmdate( 'Y-m-d H:i', $time );
	}

	/**
	 * Yes or no.
	 *
	 * @param bool $value Value.
	 */
	private static function yes( bool $value ): string {
		return $value ? 'yes' : 'no';
	}

	/**
	 * On or off.
	 *
	 * @param bool $value Value.
	 */
	private static function on( bool $value ): string {
		return $value ? 'on' : 'off';
	}
}
