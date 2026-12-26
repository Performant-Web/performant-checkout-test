<?php
/**
 * Multisite tests (SPEC §11): each site has its own schedule and results, and activation creates nothing.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Lifecycle;
use Performant\CheckoutTest\Runner;
use Performant\CheckoutTest\Schedule;
use Performant\CheckoutTest\Store;
use WP_UnitTestCase;

/**
 * Runs in the multisite PHPUnit run (WP_MULTISITE=1) and skips in the single-site run.
 *
 * @group multisite
 */
class MultisiteTest extends WP_UnitTestCase {

	/**
	 * The main site's ID.
	 *
	 * @var int
	 */
	private $main;

	public function set_up() {
		parent::set_up();
		$this->main = get_current_blog_id();
	}

	public function tear_down() {
		Schedule::$action_scheduler = null;
		if ( is_multisite() && is_plugin_active_for_network( plugin_basename( PERFCHK_FILE ) ) ) {
			deactivate_plugins( plugin_basename( PERFCHK_FILE ), false, true );
		}
		parent::tear_down();
	}

	private function require_multisite(): void {
		if ( ! is_multisite() ) {
			$this->markTestSkipped( 'Multisite only.' );
		}
	}

	/**
	 * Run a callback in another site's context and return what it returns.
	 *
	 * @param int      $site_id Site ID.
	 * @param callable $callback      Callback.
	 * @return mixed
	 */
	private function on_site( int $site_id, callable $callback ) {
		switch_to_blog( $site_id );
		try {
			return $callback();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * The number of perfchk_run events in the current site's cron.
	 */
	private function cron_events(): int {
		$count = 0;
		foreach ( (array) _get_cron_array() as $hooks ) {
			$count += isset( $hooks[ Lifecycle::RUN_HOOK ] ) ? count( $hooks[ Lifecycle::RUN_HOOK ] ) : 0;
		}
		return $count;
	}

	/**
	 * The number of perfchk_ options in the current site's options table.
	 */
	private function perfchk_options(): int {
		global $wpdb;
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'perfchk_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * A result row in the shape Store expects.
	 *
	 * @param int $started_at Start time.
	 * @return array<string, mixed>
	 */
	private function row( int $started_at ): array {
		return array(
			'started_at' => $started_at,
			'trigger'    => 'manual',
			'status'     => 'pass',
			'cause'      => '',
			'fix'        => '',
			'ms'         => 10,
			'steps'      => array(),
		);
	}

	public function test_a_daily_schedule_on_one_site_schedules_only_that_site() {
		$this->require_multisite();
		Schedule::$action_scheduler = static fn(): bool => false; // WP-Cron, so the events are countable.
		$site                       = self::factory()->blog->create();

		$this->on_site( $site, fn() => update_option( Store::SCHEDULE, 'daily' ) );

		$this->assertSame( 1, $this->on_site( $site, fn() => $this->cron_events() ), 'the scheduled site' );
		$this->assertSame( 0, $this->on_site( $this->main, fn() => $this->cron_events() ), 'the main site' );
	}

	public function test_a_run_on_one_site_stores_its_row_there_only() {
		$this->require_multisite();
		$site = self::factory()->blog->create();
		$this->on_site( $this->main, fn() => Store::add_result( $this->row( 500 ) ) );

		$this->on_site( $site, fn() => Schedule::run( new Runner( static fn(): bool => false ) ) );

		$this->assertCount( 1, $this->on_site( $site, fn() => Store::results() ), 'the run site' );
		$main_rows = $this->on_site( $this->main, fn() => Store::results() );
		$this->assertSame( array( 500 ), array_column( $main_rows, 'started_at' ), 'the main site keeps only its own row' );
	}

	public function test_network_activation_creates_no_perfchk_option_or_event_on_any_site() {
		$this->require_multisite();
		self::factory()->blog->create();

		activate_plugin( plugin_basename( PERFCHK_FILE ), '', true );

		foreach ( get_sites( array( 'fields' => 'ids' ) ) as $site_id ) {
			$this->assertSame( 0, $this->on_site( (int) $site_id, fn() => $this->perfchk_options() ), "options on site {$site_id}" );
			$this->assertSame( 0, $this->on_site( (int) $site_id, fn() => $this->cron_events() ), "events on site {$site_id}" );
		}
	}

	public function test_a_site_without_woocommerce_records_a_skip_on_that_site_only() {
		$this->require_multisite();
		$site = self::factory()->blog->create();

		$this->on_site( $site, fn() => Schedule::run( new Runner( static fn(): bool => false ) ) );

		$rows = $this->on_site( $site, fn() => Store::results() );
		$this->assertCount( 1, $rows );
		$this->assertSame( 'skipped', $rows[0]['status'] );
		$this->assertSame( 'WooCommerce is not active', $rows[0]['cause'] );
		$this->assertSame( array(), $this->on_site( $this->main, fn() => Store::results() ), 'the main site has no row' );
	}
}
