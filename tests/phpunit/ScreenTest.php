<?php
/**
 * Screen tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Admin\Screen;
use Performant\CheckoutTest\Paths;
use Performant\CheckoutTest\Runner;
use Performant\CheckoutTest\Store;
use WP_UnitTestCase;

/**
 * Covers the rendered screen (SPEC §10).
 */
class ScreenTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		// Without WooCommerce loaded the roles lack its capability.
		foreach ( array( 'administrator', 'shop_manager' ) as $role ) {
			get_role( $role )->add_cap( 'manage_woocommerce' );
		}
	}

	private function render(): string {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		ob_start();
		Screen::render();
		return (string) ob_get_clean();
	}

	public function test_empty_state_says_it_does_not_prove_the_gateway() {
		$html = $this->render();
		$this->assertStringContainsString( 'No test has run yet.', $html );
		$this->assertStringContainsString( 'This does not prove your live payment gateway works.', $html );
	}

	private function render_one_row( array $row ): string {
		$defaults = array(
			'started_at' => 1000,
			'trigger'    => 'manual',
			'ms'         => 1500,
			'steps'      => array(),
		);
		Store::add_result( $row + $defaults );
		return $this->render();
	}

	public function test_pass_header_is_green() {
		$html = $this->render_one_row( array( 'status' => 'pass' ) );
		$this->assertStringContainsString( 'notice-success inline', $html );
		$this->assertStringContainsString( 'Every step worked.', $html );
	}

	public function test_fail_header_is_red_with_cause_fix_and_link() {
		$html = $this->render_one_row(
			array(
				'status' => 'fail',
				'cause'  => 'No rates',
				'fix'    => 'Add a zone.',
				'steps'  => array(
					array(
						'key'    => 'shipping_rates',
						'status' => 'fail',
					),
				),
			)
		);
		$this->assertStringContainsString( 'notice-error inline', $html );
		$this->assertStringContainsString( 'The last test failed at Shipping rates: No rates', $html );
		$this->assertStringContainsString( 'Fix: Add a zone.', $html );
		$this->assertStringContainsString( 'href="https://performantweb.com/guides/checkout-test/#shipping_rates"', $html );
		$this->assertStringContainsString( 'Learn more', $html );
	}

	public function test_blocked_header_is_amber_and_a_missing_fix_gets_the_default() {
		$html = $this->render_one_row(
			array(
				'status' => 'blocked',
				'cause'  => 'Firewall',
				'steps'  => array(
					array(
						'key'    => 'checkout_page',
						'status' => 'blocked',
					),
				),
			)
		);
		$this->assertStringContainsString( 'notice-warning inline', $html );
		$this->assertStringContainsString( 'blocked at Checkout page: Firewall', $html );
		$this->assertStringContainsString( 'Fix: Check what changed on the site', $html );
	}

	public function test_no_results_means_no_header() {
		$html = $this->render();
		$this->assertStringNotContainsString( 'The last test', $html );
	}

	public function test_a_stored_alert_error_is_printed() {
		Store::set_alert_state( 'cart_page', 'Could not instantiate mail function' );
		$html = $this->render();
		$this->assertStringContainsString( 'The alert email could not be sent on', $html );
		$this->assertStringContainsString( 'Could not instantiate mail function', $html );
		$this->assertStringContainsString( 'Fix: check that the site can send email', $html );
	}

	public function test_table_headers_are_translated() {
		$filter = function ( $translated, $text, $domain ) {
			return ( 'Result' === $text && 'performant-checkout-test' === $domain ) ? 'Outcome' : $translated;
		};
		add_filter( 'gettext', $filter, 10, 3 );
		$html = $this->render_one_row( array( 'status' => 'fail' ) );
		remove_filter( 'gettext', $filter, 10 );
		$this->assertStringContainsString( '<th>Outcome</th>', $html );
		$this->assertStringNotContainsString( '<th>Result</th>', $html );
	}

	public function test_failed_step_renders_in_plain_words() {
		$html = $this->render_one_row(
			array(
				'status' => 'fail',
				'steps'  => array(
					array(
						'key'    => 'shipping_rates',
						'status' => 'fail',
					),
				),
			)
		);
		$this->assertStringContainsString( '<td>Failed</td>', $html );
		$this->assertStringContainsString( '<td>Shipping rates</td>', $html );
		$this->assertStringNotContainsString( '<td>shipping_rates</td>', $html );
	}

	public function test_unknown_step_key_renders_escaped_as_stored() {
		$html = $this->render_one_row(
			array(
				'status' => 'fail',
				'steps'  => array(
					array(
						'key'    => '<i>odd</i>',
						'status' => 'fail',
					),
				),
			)
		);
		$this->assertStringContainsString( '&lt;i&gt;odd&lt;/i&gt;', $html );
		$this->assertStringNotContainsString( '<i>odd</i>', $html );
	}

	public function test_30_results_render_in_15_queries_or_fewer() {
		for ( $t = 1000; $t < 1030; $t++ ) {
			Store::add_result(
				array(
					'started_at' => $t,
					'trigger'    => 'manual',
					'status'     => 'fail',
					'cause'      => '<b>x</b>',
					'ms'         => 1500,
					'steps'      => array(
						array(
							'key'    => 'cart_page',
							'status' => 'fail',
						),
					),
				)
			);
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		ob_start();
		Screen::render();
		$html = (string) ob_get_clean();
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
		$this->assertSame( 30, substr_count( $html, '<tr><td>' ) );
		$this->assertStringNotContainsString( '<b>x</b>', $html );
		$this->assertStringContainsString( 'This does not prove your live payment gateway works.', $html );
	}

	public function test_settings_form_defaults_to_alert_off_and_the_admin_email() {
		$html = $this->render();
		$this->assertMatchesRegularExpression( '/<input type="checkbox" name="alert_enabled"[^>]*>/', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="alert_enabled"[^>]*checked/', $html );
		$this->assertStringContainsString( 'value="' . get_option( 'admin_email' ) . '"', $html );
		$this->assertStringNotContainsString( 'Next test:', $html );
	}

	public function test_keep_data_checkbox_is_unticked_by_default() {
		$html = $this->render();
		$this->assertMatchesRegularExpression( '/<input type="checkbox" name="keep_data"[^>]*>/', $html );
		$this->assertDoesNotMatchRegularExpression( '/name="keep_data"[^>]*checked/', $html );
		$this->assertStringContainsString( 'Keep results and settings when the plugin is deleted', $html );
	}

	public function test_next_test_is_shown_when_daily_is_saved() {
		Store::save_settings( array( 'schedule' => 'daily' ) );
		$this->assertStringContainsString( 'Next test:', $this->render() );
	}

	public function test_screen_prints_escaped_diagnostics_textarea() {
		Store::add_result(
			array(
				'started_at' => 1000,
				'trigger'    => 'manual',
				'status'     => 'fail',
				'cause'      => '</textarea><script>x</script>',
				'ms'         => 1500,
				'steps'      => array(
					array(
						'key'    => 'cart_page',
						'status' => 'fail',
					),
				),
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( 'id="perfchk-diagnostics-text"', $html );
		$this->assertStringContainsString( '&lt;/textarea&gt;&lt;script&gt;', $html );
		$this->assertStringNotContainsString( '</textarea><script>', $html );
	}

	public function test_every_step_key_has_a_guide_anchor() {
		foreach ( Runner::KEYS as $key ) {
			$this->assertContains( $key, Screen::GUIDE_ANCHORS, "No guide anchor for step key $key" );
		}
	}

	public function test_a_failed_row_at_each_step_key_links_to_that_anchor() {
		// Each row is newer than the last, so the header (which reads the newest row) shows this key.
		foreach ( array_values( Runner::KEYS ) as $i => $key ) {
			$html = $this->render_one_row(
				array(
					'started_at' => 1000 + $i,
					'status'     => 'fail',
					'cause'      => 'x',
					'steps'      => array(
						array(
							'key'    => $key,
							'status' => 'fail',
						),
					),
				)
			);
			$this->assertStringContainsString( 'href="https://performantweb.com/guides/checkout-test/#' . $key . '"', $html );
		}
	}

	public function test_an_unknown_step_key_links_to_the_guide_top() {
		$html = $this->render_one_row(
			array(
				'status' => 'fail',
				'cause'  => 'x',
				'steps'  => array(
					array(
						'key'    => 'not_a_step',
						'status' => 'fail',
					),
				),
			)
		);
		$this->assertStringContainsString( 'href="https://performantweb.com/guides/checkout-test/"', $html );
		$this->assertStringNotContainsString( '#not_a_step', $html );
	}

	public function tear_down() {
		remove_all_filters( 'perfchk_addresses' );
		Paths::reset();
		parent::tear_down();
	}

	private function list_addresses( array $addresses ): void {
		add_filter( 'perfchk_addresses', static fn() => $addresses );
		Paths::reset();
	}

	public function test_without_addresses_there_is_no_picker_and_no_path_column() {
		Paths::reset();
		$html = $this->render_one_row( array( 'status' => 'pass' ) );
		$this->assertStringNotContainsString( 'id="perfchk-path"', $html );
		$this->assertStringNotContainsString( '<th>Path</th>', $html );
	}

	public function test_picker_lists_paths_in_order_and_one_note_names_the_dropped_entry() {
		$this->list_addresses(
			array(
				'Berlin'  => array( 'country' => 'DE' ),
				'Nowhere' => array( 'city' => 'x' ),
			)
		);
		$html = $this->render();
		$this->assertStringContainsString( '<label for="perfchk-path">Path</label>', $html );
		$default = strpos( $html, '>Default</option>' );
		$digital = strpos( $html, '>Digital (no shipping)</option>' );
		$berlin  = strpos( $html, '>Berlin</option>' );
		$this->assertNotFalse( $default );
		$this->assertLessThan( $digital, $default );
		$this->assertLessThan( $berlin, $digital );
		$this->assertSame( 1, substr_count( $html, 'notice notice-warning inline' ) );
		$this->assertStringContainsString( 'Test address &quot;Nowhere&quot; was left out', $html );
	}

	public function test_path_column_shows_only_with_a_non_default_row() {
		$row = array(
			'status'     => 'pass',
			'path'       => 'default',
			'started_at' => 1000,
			'trigger'    => 'manual',
			'ms'         => 1000,
			'steps'      => array(),
		);
		Store::add_result( $row );
		$this->assertStringNotContainsString( '<th>Path</th>', $this->render() );
		Store::add_result(
			array(
				'path'       => 'eu',
				'path_label' => 'EU',
				'started_at' => 2000,
			) + $row
		);
		$html = $this->render();
		$this->assertStringContainsString( '<th>Path</th>', $html );
		$this->assertSame( 1, substr_count( $html, '<td>EU</td>' ) );
		$this->assertSame( 1, substr_count( $html, '<td>Run now</td><td></td><td>Passed</td>' ) );
		$this->assertStringContainsString( 'Path: EU', $html );
	}

	public function test_30_results_and_5_paths_render_in_15_queries_or_fewer() {
		$this->list_addresses(
			array(
				'A' => array( 'country' => 'DE' ),
				'B' => array( 'country' => 'FR' ),
				'C' => array( 'country' => 'ES' ),
			)
		);
		for ( $t = 1000; $t < 1030; $t++ ) {
			Store::add_result(
				array(
					'started_at' => $t,
					'trigger'    => 'manual',
					'status'     => 'pass',
					'path'       => 0 === $t % 2 ? 'a' : 'default',
					'path_label' => 'A',
					'ms'         => 1500,
					'steps'      => array(),
				)
			);
		}
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		global $wpdb;
		$before = $wpdb->num_queries;
		ob_start();
		Screen::render();
		ob_get_clean();
		$this->assertLessThanOrEqual( 15, $wpdb->num_queries - $before );
	}

	public function test_schedule_paths_checkboxes_show_only_with_a_listed_address() {
		Paths::reset();
		$this->assertStringNotContainsString( 'schedule_paths[]', $this->render() );
		$this->list_addresses( array( 'EU' => array( 'country' => 'DE' ) ) );
		$html = $this->render();
		$this->assertSame( 3, substr_count( $html, 'name="schedule_paths[]"' ) );
		$this->assertMatchesRegularExpression( '/value="default"\s+checked/', str_replace( "'", '"', $html ) );
		$this->assertStringNotContainsString( 'value="digital" checked', $html );
	}

	public function test_a_form_post_with_no_path_ticked_shows_the_message_and_keeps_the_list() {
		$this->list_addresses( array( 'EU' => array( 'country' => 'DE' ) ) );
		$_GET['perfchk_notice'] = 'perfchk_invalid_schedule_paths';
		$html                   = $this->render();
		unset( $_GET['perfchk_notice'] );
		$this->assertStringContainsString( 'Choose at least one path to run on the schedule.', $html );
		$this->assertSame( array( 'default' ), Store::schedule_paths() );
		$saved = Store::save_settings(
			array(
				'schedule'       => 'daily',
				'schedule_paths' => array(),
			)
		);
		$this->assertTrue( is_wp_error( $saved ) );
		$this->assertSame( 'off', Store::schedule() );
	}

	public function test_header_is_red_for_a_failing_scheduled_path_only_while_the_schedule_is_on() {
		$this->list_addresses( array( 'EU' => array( 'country' => 'DE' ) ) );
		Store::save_settings(
			array(
				'schedule'       => 'daily',
				'schedule_paths' => array( 'default', 'digital' ),
			)
		);
		$row = array(
			'trigger' => 'schedule',
			'ms'      => 1,
			'steps'   => array(),
		);
		Store::add_result(
			array(
				'status'     => 'fail',
				'path'       => 'digital',
				'started_at' => 1000,
				'cause'      => 'Boom',
			) + $row
		);
		Store::add_result(
			array(
				'status'     => 'pass',
				'path'       => 'default',
				'started_at' => 2000,
			) + $row
		);
		$html = $this->render();
		$this->assertStringContainsString( 'notice-error inline', $html );
		$this->assertStringContainsString( 'Boom Path: Digital', $html );
		Store::save_settings( array( 'schedule' => 'off' ) );
		$html = $this->render();
		$this->assertStringContainsString( 'The last test passed', $html );
	}
}
