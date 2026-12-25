<?php
/**
 * Stops mail for the test order, and any mail sent while serving a run's request (SPEC §6.3, §9 #11).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

/**
 * Two guards. WooCommerce asks is_enabled() for each email before it sends, so a guard on every email's
 * enabled check also catches emails WooCommerce defers to a later request. wp_mail() is short-circuited
 * while the request carries a valid run token. Without the token both guards return at once and add no query.
 */
final class MailGuard {

	/**
	 * Late priority, so no other plugin's filter can turn a blocked email back on.
	 */
	private const LAST = 999;

	/**
	 * Hook the guards.
	 */
	public static function register(): void {
		add_filter( 'woocommerce_email_classes', array( self::class, 'guard_emails' ) );
		add_filter( 'pre_wp_mail', array( self::class, 'block_run_mail' ), self::LAST );
	}

	/**
	 * Attach the order guard to each WooCommerce email, by its ID. Runs when WooCommerce builds its email list.
	 *
	 * @param mixed $emails The email objects, keyed by class name.
	 * @return mixed
	 */
	public static function guard_emails( $emails ) {
		if ( ! is_array( $emails ) ) {
			return $emails;
		}
		foreach ( $emails as $email ) {
			if ( ! is_object( $email ) || ! isset( $email->id ) ) {
				continue;
			}
			$hook = 'woocommerce_email_enabled_' . $email->id;
			if ( false === has_filter( $hook, array( self::class, 'block_test_order_email' ) ) ) {
				add_filter( $hook, array( self::class, 'block_test_order_email' ), self::LAST, 2 );
			}
		}
		return $emails;
	}

	/**
	 * False for an email about the test order, so WooCommerce does not send it. Gateway::is_test_order()
	 * checks the object is an order with the test marker, and reads only meta the order already has loaded.
	 *
	 * @param mixed $enabled      Whether the email would be sent.
	 * @param mixed $email_object The email's object: the order, for order emails.
	 * @return bool
	 */
	public static function block_test_order_email( $enabled, $email_object = null ): bool {
		if ( Gateway::is_test_order( false, $email_object ) ) {
			return false;
		}
		return (bool) $enabled;
	}

	/**
	 * Short-circuit wp_mail() to false while the request carries a valid run token. Any other request passes through.
	 *
	 * @param mixed $sent_so_far The value so far; null means WordPress will send the mail.
	 * @return mixed
	 */
	public static function block_run_mail( $sent_so_far ) {
		return Token::request_is_test() ? false : $sent_so_far;
	}
}
