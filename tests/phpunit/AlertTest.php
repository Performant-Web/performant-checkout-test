<?php
/**
 * Alert tests (SPEC §12 F5).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Alert;
use Performant\CheckoutTest\Paths;
use Performant\CheckoutTest\Store;
use WP_UnitTestCase;

/**
 * One mail per failure episode, one when it works again, none while alerts are off.
 */
class AlertTest extends WP_UnitTestCase {

	/**
	 * Mails captured by pre_wp_mail.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $mails = array();

	/**
	 * What pre_wp_mail returns: true sends (captured), false fails.
	 *
	 * @var bool
	 */
	private bool $send_ok = true;

	public function set_up(): void {
		parent::set_up();
		$this->mails   = array();
		$this->send_ok = true;
		add_filter( 'pre_wp_mail', array( $this, 'capture' ), 10, 2 );
		Alert::register();
	}

	public function tear_down(): void {
		remove_filter( 'pre_wp_mail', array( $this, 'capture' ), 10 );
		remove_action( 'perfchk_run_finished', array( Alert::class, 'after_run' ), 10 );
		remove_all_filters( 'perfchk_addresses' );
		Paths::reset();
		parent::tear_down();
	}

	/**
	 * Capture the mail instead of sending it.
	 *
	 * @param mixed $sent Value so far.
	 * @param array $atts Mail arguments.
	 * @return bool
	 */
	public function capture( $sent, $atts ) {
		if ( ! $this->send_ok ) {
			// What core's wp_mail() fires when PHPMailer throws.
			do_action( 'wp_mail_failed', new \WP_Error( 'wp_mail_failed', 'SMTP connect() failed.' ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.
			return false;
		}
		$this->mails[] = $atts;
		return true;
	}

	private function alerts_on(): void {
		Store::save_settings(
			array(
				'alert_enabled' => true,
				'alert_email'   => 'owner@example.com',
			)
		);
	}

	private function row( string $status, string $key = 'cart_page', string $cause = 'The cart page answered 500', string $fix = 'Check the PHP error log.' ): array {
		$steps = array(
			array(
				'key'    => 'add_to_cart',
				'status' => 'pass',
				'ms'     => 5,
				'cause'  => '',
			),
		);
		if ( 'pass' !== $status && 'skipped' !== $status ) {
			$steps[] = array(
				'key'    => $key,
				'status' => $status,
				'ms'     => 5,
				'cause'  => $cause,
			);
		}
		return array(
			'started_at' => time(),
			'trigger'    => 'schedule',
			'status'     => $status,
			'cause'      => 'pass' === $status ? '' : $cause,
			'fix'        => 'pass' === $status ? '' : $fix,
			'ms'         => 10,
			'steps'      => $steps,
		);
	}

	private function finish( array $row ): void {
		do_action( 'perfchk_run_finished', $row );
	}

	public function test_one_mail_per_episode_and_one_when_it_works_again() {
		$this->alerts_on();

		$this->finish( $this->row( 'fail' ) );
		$this->assertCount( 1, $this->mails );
		$mail = $this->mails[0];
		$this->assertSame( 'owner@example.com', $mail['to'] );
		$this->assertStringContainsString( 'Checkout test failed: Cart page', $mail['subject'] );
		$this->assertStringContainsString( 'Cart page', $mail['message'] );
		$this->assertStringContainsString( 'The cart page answered 500', $mail['message'] );
		$this->assertStringContainsString( 'Check the PHP error log.', $mail['message'] );
		$this->assertStringContainsString( 'This does not prove your live payment gateway works.', $mail['message'] );
		$this->assertStringContainsString( 'page=performant-checkout-test', $mail['message'] );
		$this->assertSame( 'cart_page', Store::alert_state()['step'] );

		$this->finish( $this->row( 'fail' ) );
		$this->finish( $this->row( 'fail', 'thank_you', 'No order number' ) );
		$this->assertCount( 1, $this->mails, 'No second mail in the same episode, whatever the step.' );

		$this->finish( $this->row( 'pass' ) );
		$this->assertCount( 2, $this->mails );
		$this->assertStringContainsString( 'Checkout test works again', $this->mails[1]['subject'] );
		$this->assertNull( Store::alert_state()['step'] );

		$this->finish( $this->row( 'pass' ) );
		$this->assertCount( 2, $this->mails );
	}

	public function test_alerts_off_by_default_send_nothing() {
		foreach ( array( 'fail', 'blocked', 'pass', 'skipped', 'fail' ) as $status ) {
			$this->finish( $this->row( $status ) );
		}
		$this->assertSame( array(), $this->mails );
		$this->assertNull( Store::alert_state()['step'] );
	}

	public function test_blocked_mail_says_blocked_and_why() {
		$this->alerts_on();
		$this->finish( $this->row( 'blocked', 'checkout_page', 'A firewall answered 403' ) );
		$this->assertCount( 1, $this->mails );
		$this->assertStringContainsString( 'Checkout test blocked: Checkout page', $this->mails[0]['subject'] );
		$this->assertStringContainsString( 'The test was blocked, not failed: A firewall answered 403', $this->mails[0]['message'] );
	}

	public function test_skipped_rows_neither_send_nor_change_the_episode() {
		$this->alerts_on();
		$this->finish( $this->row( 'skipped' ) );
		$this->assertSame( array(), $this->mails );
		$this->assertNull( Store::alert_state()['step'] );

		$this->finish( $this->row( 'fail' ) );
		$this->finish( $this->row( 'skipped' ) );
		$this->assertCount( 1, $this->mails );
		$this->assertSame( 'cart_page', Store::alert_state()['step'] );
	}

	public function test_a_send_failure_is_recorded_and_the_next_send_clears_it() {
		$this->alerts_on();
		$this->send_ok = false;
		$this->finish( $this->row( 'fail' ) );

		$state = Store::alert_state();
		$this->assertSame( 'cart_page', $state['step'], 'The episode still counts as alerted.' );
		$this->assertIsArray( $state['error'] );
		$this->assertSame( 'SMTP connect() failed.', $state['error']['message'] );
		$this->assertIsInt( $state['error']['at'] );

		$this->finish( $this->row( 'fail' ) );
		$this->assertNotNull( Store::alert_state()['error'], 'No retry within the episode.' );

		$this->send_ok = true;
		$this->finish( $this->row( 'pass' ) );
		$this->assertCount( 1, $this->mails );
		$this->assertNull( Store::alert_state()['error'] );
	}

	public function test_a_send_failure_without_a_reason_gets_a_plain_message() {
		$this->alerts_on();
		remove_filter( 'pre_wp_mail', array( $this, 'capture' ), 10 );
		add_filter( 'pre_wp_mail', '__return_false' );
		$this->finish( $this->row( 'fail' ) );
		remove_filter( 'pre_wp_mail', '__return_false' );
		$this->assertSame( 'The site could not send the email.', Store::alert_state()['error']['message'] );
	}

	public function test_a_scheduled_extra_path_opens_and_closes_its_own_episode_only() {
		$this->alerts_on();

		$this->finish( array( 'path' => 'digital' ) + $this->row( 'fail' ) );
		$this->assertCount( 1, $this->mails );
		$this->assertStringEndsWith( '(path: Digital)', $this->mails[0]['subject'] );
		$this->assertStringContainsString( 'Checkout test failed: Cart page', $this->mails[0]['subject'] );
		$this->assertStringContainsString( "Step: Cart page\nPath: Digital\n", $this->mails[0]['message'] );
		$this->assertSame( 'cart_page', Store::alert_state( 'digital' )['step'] );
		$this->assertNull( Store::alert_state()['step'], 'The default episode stays closed.' );

		$this->finish( array( 'path' => 'digital' ) + $this->row( 'fail' ) );
		$this->assertCount( 1, $this->mails, 'No second mail in the digital episode.' );

		$this->finish( array( 'path' => 'digital' ) + $this->row( 'pass' ) );
		$this->assertCount( 2, $this->mails );
		$this->assertSame( sprintf( '[%s] Checkout test works again (path: Digital)', get_option( 'blogname' ) ), $this->mails[1]['subject'] );
		$this->assertNull( Store::alert_state( 'digital' )['step'] );
	}

	public function test_an_address_path_alerts_beside_the_default_episode_without_the_address() {
		add_filter(
			'perfchk_addresses',
			static fn(): array => array(
				'EU' => array(
					'address_1' => 'Kurfürstendamm 21',
					'city'      => 'Berlin',
					'postcode'  => '10719',
					'country'   => 'DE',
				),
			)
		);
		Paths::reset();
		$this->alerts_on();
		$this->finish( $this->row( 'fail' ) );
		$this->assertSame( 'cart_page', Store::alert_state()['step'] );

		$eu = array(
			'path'       => 'eu',
			'path_label' => 'EU',
		);
		$this->finish( $eu + $this->row( 'blocked', 'checkout_page', 'A firewall answered 403' ) );
		$this->assertCount( 2, $this->mails );
		$this->assertStringEndsWith( '(path: EU)', $this->mails[1]['subject'] );
		$this->assertStringContainsString( 'Checkout test blocked: Checkout page', $this->mails[1]['subject'] );
		$this->assertStringContainsString( "Step: Checkout page\nPath: EU\n", $this->mails[1]['message'] );
		foreach ( array( 'Kurfürstendamm 21', '10719', 'Berlin', 'DE' ) as $field ) {
			$this->assertStringNotContainsString( $field, $this->mails[1]['message'] . $this->mails[1]['subject'] );
		}
		$this->assertSame( 'checkout_page', Store::alert_state( 'eu' )['step'] );

		$this->finish( $this->row( 'pass' ) );
		$this->assertCount( 3, $this->mails );
		$this->assertStringEndsWith( 'Checkout test works again', $this->mails[2]['subject'], 'Default-path subject unchanged.' );
		$this->assertStringNotContainsString( 'Path:', $this->mails[2]['message'] );
		$this->assertNull( Store::alert_state()['step'] );
		$this->assertSame( 'checkout_page', Store::alert_state( 'eu' )['step'], 'Another path\'s episode is never changed.' );
	}

	public function test_an_extra_path_on_request_never_alerts_or_changes_any_episode() {
		$this->alerts_on();
		$this->finish( $this->row( 'fail' ) );
		$before = get_option( Store::ALERT_STATE );

		$manual = array(
			'path'    => 'digital',
			'trigger' => 'manual',
		);
		foreach ( array( 'fail', 'pass', 'blocked' ) as $status ) {
			$this->finish( $manual + $this->row( $status ) );
		}
		$this->assertCount( 1, $this->mails );
		$this->assertSame( serialize( $before ), serialize( get_option( Store::ALERT_STATE ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Byte-for-byte comparison.
	}

	public function test_an_unknown_path_skip_opens_nothing() {
		$this->alerts_on();
		$this->finish( array( 'path' => 'x' ) + $this->row( 'skipped', 'cart_page', 'Unknown path: x' ) );
		$this->assertSame( array(), $this->mails );
		$this->assertNull( Store::alert_state( 'x' )['step'] );
		$this->assertFalse( get_option( Store::ALERT_STATE ) );
	}

	public function test_default_path_mails_have_no_path_line() {
		$this->alerts_on();
		$this->finish( array( 'path' => 'default' ) + $this->row( 'fail' ) );
		$this->assertSame( sprintf( '[%s] Checkout test failed: Cart page', get_option( 'blogname' ) ), $this->mails[0]['subject'] );
		$this->assertStringNotContainsString( 'Path:', $this->mails[0]['message'] );
		$this->assertStringStartsWith( "Step: Cart page\nCause: The cart page answered 500\nFix: Check the PHP error log.\nTime: ", $this->mails[0]['message'] );
	}
}
