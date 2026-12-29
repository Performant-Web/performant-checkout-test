<?php
/**
 * WP-CLI command tests (SPEC §8 F1, §12).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

require_once __DIR__ . '/WP_CLI_Stub.php';

use Performant\CheckoutTest\Cli;
use Performant\CheckoutTest\Paths;
use Performant\CheckoutTest\Store;
use WP_CLI;
use WP_UnitTestCase;

/**
 * Covers `wp checkout-test run` and `wp checkout-test results`.
 */
class CliTest extends WP_UnitTestCase {

	/**
	 * Arguments format_items() received, as [ format, items, fields ].
	 *
	 * @var array<int, array{0: string, 1: array<int, array<string, string>>, 2: string[]}>
	 */
	private array $formatted = array();

	/**
	 * Path ids the fake run was called with, one per call.
	 *
	 * @var string[]
	 */
	private array $ran = array();

	public function set_up() {
		parent::set_up();
		WP_CLI::$calls    = array();
		WP_CLI::$commands = array();
		$this->formatted  = array();
		$this->ran        = array();
		delete_option( Store::RESULTS );
	}

	/**
	 * A CLI whose run returns $row, and whose table formatter records its arguments.
	 *
	 * @param array<string, mixed>|null $row Row the fake run returns.
	 */
	private function cli( ?array $row = null ): Cli {
		return new Cli(
			function ( string $trigger, string $path ) use ( $row ): array {
				$this->ran[] = $path;
				return $row ?? array();
			},
			function ( string $format, array $items, array $fields ): void {
				$this->formatted[] = array( $format, $items, $fields );
			}
		);
	}

	/**
	 * One step line, as Runner builds it.
	 *
	 * @param string $key    Step key.
	 * @param string $status Status.
	 * @param int    $ms     Time in ms.
	 * @param string $cause  Cause.
	 * @param string $fix    Fix.
	 * @return array<string, mixed>
	 */
	private function step( string $key, string $status, int $ms, string $cause = '', string $fix = '' ): array {
		return array(
			'key'    => $key,
			'status' => $status,
			'ms'     => $ms,
			'cause'  => $cause,
			'fix'    => $fix,
		);
	}

	/**
	 * A row as Runner stores it.
	 *
	 * @param string                           $status Overall status.
	 * @param string                           $cause  Overall cause.
	 * @param string                           $fix    Fix.
	 * @param array<int, array<string, mixed>> $steps  Lines.
	 * @return array<string, mixed>
	 */
	private function row( string $status, string $cause, string $fix, array $steps ): array {
		return array(
			'started_at' => 1000,
			'trigger'    => 'manual',
			'status'     => $status,
			'cause'      => $cause,
			'fix'        => $fix,
			'ms'         => array_sum( array_column( $steps, 'ms' ) ),
			'steps'      => $steps,
		);
	}

	public function test_a_failed_step_is_an_error_with_its_step_cause_and_fix() {
		$row = $this->row(
			'fail',
			'No shipping rates',
			'Check the shipping zones.',
			array(
				$this->step( 'add_to_cart', 'pass', 100 ),
				$this->step( 'shipping_rates', 'fail', 1100, 'No shipping rates', 'Check the shipping zones.' ),
			)
		);

		$this->cli( $row )->run();

		$this->assertSame(
			array( array( 'error', 'Failed at Shipping rates: No shipping rates Fix: Check the shipping zones.' ) ),
			array_values( array_filter( WP_CLI::$calls, static fn( array $call ): bool => 'error' === $call[0] ) )
		);
	}

	public function test_each_step_is_printed_with_its_status_and_time() {
		$row = $this->row(
			'pass',
			'',
			'',
			array(
				$this->step( 'add_to_cart', 'pass', 200 ),
				$this->step( 'cart_page', 'pass', 800 ),
			)
		);

		$this->cli( $row )->run();

		$this->assertSame( 'line', WP_CLI::$calls[0][0] );
		$this->assertSame( 'Add to cart: pass (0.2 s)', WP_CLI::$calls[0][1] );
		$this->assertSame( 'Cart page: pass (0.8 s)', WP_CLI::$calls[1][1] );
	}

	public function test_a_passing_run_is_a_success() {
		$row = $this->row( 'pass', '', '', array( $this->step( 'add_to_cart', 'pass', 1200 ) ) );

		$this->cli( $row )->run();

		$this->assertSame( array( 'success', 'Checkout test passed in 1.2 s.' ), end( WP_CLI::$calls ) );
	}

	public function test_a_passing_run_on_a_path_names_the_path() {
		$row         = $this->row( 'pass', '', '', array( $this->step( 'add_to_cart', 'pass', 1200 ) ) );
		$row['path'] = 'digital';

		$this->cli( $row )->run();

		$this->assertSame( array( 'success', 'Checkout test passed on the "digital" path in 1.2 s.' ), end( WP_CLI::$calls ) );
	}

	public function test_a_passing_run_on_an_address_path_names_its_label() {
		$row               = $this->row( 'pass', '', '', array( $this->step( 'add_to_cart', 'pass', 4200 ) ) );
		$row['path']       = 'eu';
		$row['path_label'] = 'EU';

		$this->cli( $row )->run();

		$this->assertSame( array( 'success', 'Checkout test passed on the "EU" path in 4.2 s.' ), end( WP_CLI::$calls ) );
	}

	public function test_run_without_a_path_runs_the_default_path() {
		$this->cli( $this->row( 'pass', '', '', array() ) )->run();

		$this->assertSame( array( 'default' ), $this->ran );
	}

	public function test_run_with_a_checkout_path_runs_that_path() {
		$this->cli( $this->row( 'pass', '', '', array() ) )->run( array(), array( 'checkout-path' => 'digital' ) );

		$this->assertSame( array( 'digital' ), $this->ran );
	}

	public function test_run_with_an_unknown_checkout_path_is_an_error_that_lists_the_known_paths_and_runs_nothing() {
		$this->cli( $this->row( 'pass', '', '', array() ) )->run( array(), array( 'checkout-path' => 'nope' ) );

		$this->assertSame( array(), $this->ran );
		$this->assertSame(
			array( array( 'error', 'Unknown path "nope". Known paths: default, digital' ) ),
			WP_CLI::$calls
		);
	}

	public function test_a_failed_run_on_an_address_path_is_an_error_so_the_command_exits_1() {
		add_filter(
			'perfchk_addresses',
			static fn(): array => array(
				'EU' => array(
					'address_1' => 'Unter den Linden 1',
					'city'      => 'Berlin',
					'postcode'  => '10117',
					'country'   => 'DE',
				),
			)
		);
		Paths::reset();
		$row               = $this->row( 'fail', 'No shipping rates', 'Check the shipping zones.', array( $this->step( 'shipping_rates', 'fail', 900, 'No shipping rates', 'Check the shipping zones.' ) ) );
		$row['path']       = 'eu';
		$row['path_label'] = 'EU';

		$this->cli( $row )->run( array(), array( 'checkout-path' => 'eu' ) );

		$this->assertSame( array( 'eu' ), $this->ran );
		$this->assertSame( 'error', end( WP_CLI::$calls )[0] );
		$this->assertStringStartsWith( 'Failed at Shipping rates', end( WP_CLI::$calls )[1] );

		remove_all_filters( 'perfchk_addresses' );
		Paths::reset();
	}

	public function test_a_skipped_run_is_a_warning_and_not_an_error() {
		$row = $this->row( 'skipped', 'WooCommerce is not active', '', array() );

		$this->cli( $row )->run();

		$this->assertSame( array( 'warning', 'Skipped: WooCommerce is not active' ), end( WP_CLI::$calls ) );
		$this->assertNotContains( 'error', array_column( WP_CLI::$calls, 0 ) );
	}

	public function test_a_blocked_run_is_an_error_worded_as_blocked() {
		$row = $this->row(
			'blocked',
			'Redirected to the login page',
			'Allow the site to call itself.',
			array( $this->step( 'checkout_page', 'blocked', 300, 'Redirected to the login page', 'Allow the site to call itself.' ) )
		);

		$this->cli( $row )->run();

		$this->assertSame(
			'Blocked at Checkout page: Redirected to the login page Fix: Allow the site to call itself.',
			end( WP_CLI::$calls )[1]
		);
	}

	public function test_results_with_no_rows_says_no_test_has_run() {
		$this->cli()->results();

		$this->assertSame( array( array( 'log', 'No test has run yet.' ) ), WP_CLI::$calls );
		$this->assertSame( array(), $this->formatted );
	}

	public function test_results_pass_the_rows_to_the_formatter_newest_first() {
		Store::add_result(
			array_merge(
				$this->row( 'pass', '', '', array() ),
				array(
					'started_at' => 100,
					'trigger'    => 'schedule',
				)
			)
		);
		Store::add_result(
			array_merge(
				$this->row( 'fail', 'Boom', 'Fix it', array( $this->step( 'thank_you', 'fail', 50, 'Boom', 'Fix it' ) ) ),
				array( 'started_at' => 200 )
			)
		);

		$this->cli()->results( array(), array( 'format' => 'json' ) );

		list( $format, $items, $fields ) = $this->formatted[0];
		$this->assertSame( 'json', $format );
		$this->assertSame( array( 'date', 'trigger', 'path', 'result', 'step', 'cause', 'fix', 'seconds' ), $fields );
		$this->assertSame( 'default', $items[0]['path'] );
		$this->assertCount( 2, $items );
		$this->assertSame( 'fail', $items[0]['result'] );
		$this->assertSame( 'Thank-you page', $items[0]['step'] );
		$this->assertSame( 'Fix it', $items[0]['fix'] );
		$this->assertSame( 'schedule', $items[1]['trigger'] );
	}

	public function test_results_name_the_path_of_each_row() {
		Store::add_result( array_merge( $this->row( 'pass', '', '', array() ), array( 'path' => 'digital' ) ) );
		Store::add_result(
			array_merge(
				$this->row( 'pass', '', '', array() ),
				array(
					'started_at' => 2000,
					'path'       => 'eu',
					'path_label' => 'EU',
				)
			)
		);

		$this->cli()->results();

		$items = $this->formatted[0][1];
		$this->assertSame( 'EU', $items[0]['path'] );
		$this->assertSame( 'digital', $items[1]['path'] );
	}

	public function test_results_default_to_table_format() {
		Store::add_result( $this->row( 'pass', '', '', array() ) );

		$this->cli()->results();

		$this->assertSame( 'table', $this->formatted[0][0] );
	}

	public function test_register_adds_nothing_without_wp_cli() {
		Cli::register();

		$this->assertSame( array(), WP_CLI::$commands );
	}
}
