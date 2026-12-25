<?php
/**
 * Mail guard tests.
 *
 * @package Performant\CheckoutTest
 */

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- The tests fire WooCommerce's own hooks.

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\MailGuard;
use Performant\CheckoutTest\Token;
use WP_UnitTestCase;

/**
 * Covers the mail block for the test order and for a run's requests (SPEC §6.3, §9 #11).
 */
class MailGuardTest extends WP_UnitTestCase {

	/**
	 * The WooCommerce emails the tests trigger.
	 */
	private const EMAILS = array( 'WC_Email_New_Order', 'WC_Email_Customer_Processing_Order', 'WC_Email_Customer_On_Hold_Order' );

	public function set_up() {
		parent::set_up();
		// WC_Email loads only when WooCommerce starts its emails, so the main class is the test for WooCommerce.
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		MailGuard::register();
		// WooCommerce applies this filter once, when its mailer starts; the test replays that step.
		apply_filters( 'woocommerce_email_classes', WC()->mailer()->get_emails() );
		foreach ( self::EMAILS as $class ) {
			WC()->mailer()->get_emails()[ $class ]->enabled = 'yes';
		}
		reset_phpmailer_instance();
	}

	public function tear_down() {
		unset( $_SERVER[ Token::HEADER ] );
		Token::revoke();
		parent::tear_down();
	}

	private function order( bool $is_test ): \WC_Order {
		$order = wc_create_order();
		$order->set_billing_email( 'buyer@example.org' );
		if ( $is_test ) {
			$order->update_meta_data( '_perfchk_test', '1' );
		}
		$order->save();
		return $order;
	}

	private function sent(): bool {
		return false !== tests_retrieve_phpmailer_instance()->get_sent();
	}

	public function test_woocommerce_emails_for_the_test_order_are_not_sent() {
		$order = $this->order( true );
		foreach ( self::EMAILS as $class ) {
			reset_phpmailer_instance();
			WC()->mailer()->get_emails()[ $class ]->trigger( $order->get_id(), $order );
			$this->assertFalse( $this->sent(), $class );
		}
	}

	public function test_woocommerce_emails_for_an_ordinary_order_are_sent() {
		$order = $this->order( false );
		foreach ( self::EMAILS as $class ) {
			reset_phpmailer_instance();
			WC()->mailer()->get_emails()[ $class ]->trigger( $order->get_id(), $order );
			$this->assertTrue( $this->sent(), $class );
		}
	}

	public function test_wp_mail_sends_nothing_in_a_request_with_a_valid_token() {
		$_SERVER[ Token::HEADER ] = Token::issue();
		$this->assertFalse( wp_mail( 'owner@example.org', 'Test', 'Body' ) );
		$this->assertFalse( $this->sent() );
	}

	public function test_wp_mail_sends_without_the_header() {
		$this->assertTrue( wp_mail( 'owner@example.org', 'Alert', 'Body' ) );
		$this->assertTrue( $this->sent() );
	}

	public function test_the_guards_add_no_queries_without_the_header() {
		global $wpdb;
		// A checkout's order already has its meta loaded when these filters run; load it here to match.
		$order = wc_get_order( $this->order( false )->get_id() );
		$order->get_meta( '_perfchk_test' );
		$before = $wpdb->num_queries;
		apply_filters( 'pre_wp_mail', null, array() );
		apply_filters( 'woocommerce_email_enabled_new_order', true, $order, null );
		$this->assertSame( $before, $wpdb->num_queries );
	}
}
