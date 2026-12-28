<?php
/**
 * Accuracy tests: the screen, WP-CLI and the alert mail describe one stored row the same way.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

require_once __DIR__ . '/WP_CLI_Stub.php';

use Performant\CheckoutTest\Admin\Screen;
use Performant\CheckoutTest\Alert;
use Performant\CheckoutTest\Cli;
use Performant\CheckoutTest\Runner;
use Performant\CheckoutTest\Store;
use Performant\CheckoutTest\Token;
use WP_UnitTestCase;

/**
 * One real Runner run that stops at a known step; each surface must name that step, cause and fix.
 */
class AccuracyTest extends WP_UnitTestCase {

	/**
	 * Mails captured by pre_wp_mail.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $mails = array();

	public function set_up() {
		parent::set_up();
		// Without WooCommerce loaded the roles lack its capability.
		foreach ( array( 'administrator', 'shop_manager' ) as $role ) {
			get_role( $role )->add_cap( 'manage_woocommerce' );
		}
		Fake_Step::$script = array();
		Fake_Step::$calls  = 0;
		Fake_Step::$on_run = null;
		delete_option( Store::RESULTS );
		delete_transient( Runner::LOCK );
		$this->mails = array();
		add_filter( 'perfchk_steps', array( $this, 'fake_steps' ) );
		add_filter( 'pre_wp_mail', array( $this, 'capture' ), 10, 2 );
		Alert::register();
		Store::save_settings(
			array(
				'alert_enabled' => true,
				'alert_email'   => 'owner@example.com',
			)
		);
	}

	public function tear_down() {
		remove_filter( 'perfchk_steps', array( $this, 'fake_steps' ) );
		remove_filter( 'pre_wp_mail', array( $this, 'capture' ), 10 );
		remove_action( 'perfchk_run_finished', array( Alert::class, 'after_run' ), 10 );
		delete_transient( Runner::LOCK );
		Token::revoke();
		parent::tear_down();
	}

	public function fake_steps() {
		return array( Fake_Step::class, 'Performant\\CheckoutTest\\Steps\\Missing' );
	}

	/**
	 * Capture the mail instead of sending it.
	 *
	 * @param mixed $sent Value so far.
	 * @param array $atts Mail arguments.
	 * @return bool
	 */
	public function capture( $sent, $atts ) {
		$this->mails[] = $atts;
		return true;
	}

	/**
	 * Runs the real Runner with cart_page scripted to $status and returns the row it stored, newest first.
	 *
	 * @param string $status Status of cart_page.
	 * @param string $cause  Cause of cart_page.
	 * @param string $fix    Fix of cart_page.
	 * @return array<string, mixed>
	 */
	private function stored_run( string $status, string $cause, string $fix ): array {
		Fake_Step::$script['cart_page'] = array( $status, $cause, $fix );
		( new Runner( static fn() => true, null, static fn() => true ) )->run( 'manual' );
		return Store::results()[0];
	}

	/**
	 * The rendered screen, as an administrator sees it.
	 */
	private function screen(): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	/**
	 * The first row `wp checkout-test results` hands to its formatter.
	 *
	 * @return array<string, string>
	 */
	private function cli_item(): array {
		$items = array();
		( new Cli(
			static fn(): array => array(),
			static function ( string $format, array $rows ) use ( &$items ): void {
				$items = $rows;
			}
		) )->results();
		return $items[0] ?? array();
	}

	public function test_a_failing_run_reads_the_same_on_the_screen_in_wp_cli_and_in_the_mail() {
		$row   = $this->stored_run( 'fail', 'No stock', 'Restock the product.' );
		$label = Screen::step_label( 'cart_page' );
		$html  = $this->screen();
		$item  = $this->cli_item();

		$this->assertCount( 1, $this->mails, 'The failing run sends its one alert mail.' );
		$mail = $this->mails[0];

		$this->assertSame( 'fail', $row['status'] );
		$this->assertSame( $label, $item['step'], 'WP-CLI names the step.' );
		$this->assertSame( $row['cause'], $item['cause'], 'WP-CLI names the cause.' );
		$this->assertSame( $row['fix'], $item['fix'], 'WP-CLI names the fix.' );
		$this->assertSame( 'fail', $item['result'] );

		$this->assertStringContainsString( "The last test failed at {$label}: {$row['cause']}", $html, 'Screen names step and cause.' );
		$this->assertStringContainsString( "Fix: {$row['fix']}", $html, 'Screen names the fix.' );

		$this->assertStringContainsString( "Checkout test failed: {$label}", $mail['subject'], 'Mail names the step.' );
		$this->assertStringContainsString( "Step: {$label}", $mail['message'], 'Mail names the step in the body.' );
		$this->assertStringContainsString( "Cause: {$row['cause']}", $mail['message'], 'Mail names the cause.' );
		$this->assertStringContainsString( "Fix: {$row['fix']}", $mail['message'], 'Mail names the fix.' );
	}

	public function test_a_blocked_run_reads_the_same_with_the_blocked_wording() {
		$row   = $this->stored_run( 'blocked', 'A firewall answered 403', 'Allow requests from the site.' );
		$label = Screen::step_label( 'cart_page' );
		$html  = $this->screen();
		$item  = $this->cli_item();

		$this->assertCount( 1, $this->mails, 'The blocked run sends its one alert mail.' );
		$mail = $this->mails[0];

		$this->assertSame( 'blocked', $row['status'] );
		$this->assertSame( $label, $item['step'], 'WP-CLI names the step.' );
		$this->assertSame( $row['cause'], $item['cause'], 'WP-CLI names the cause.' );
		$this->assertSame( $row['fix'], $item['fix'], 'WP-CLI names the fix.' );
		$this->assertSame( 'blocked', $item['result'] );

		$this->assertStringContainsString( "The last test was blocked at {$label}: {$row['cause']}", $html, 'Screen uses blocked wording.' );
		$this->assertStringContainsString( "Fix: {$row['fix']}", $html, 'Screen names the fix.' );

		$this->assertStringContainsString( "Checkout test blocked: {$label}", $mail['subject'], 'Mail uses blocked wording in the subject.' );
		$this->assertStringContainsString( "Step: {$label}", $mail['message'], 'Mail names the step in the body.' );
		$this->assertStringContainsString( "The test was blocked, not failed: {$row['cause']}", $mail['message'], 'Mail uses blocked wording in the body.' );
		$this->assertStringContainsString( "Fix: {$row['fix']}", $mail['message'], 'Mail names the fix.' );
	}
}
