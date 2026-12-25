<?php
/**
 * Smoke test: the plugin bootstraps inside WordPress.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Plugin;
use WP_UnitTestCase;

/**
 * Covers the bootstrap file.
 */
class PluginLoadsTest extends WP_UnitTestCase {

	public function test_constants_are_defined() {
		$this->assertTrue( defined( 'PERFCHK_VERSION' ) );
		$this->assertTrue( defined( 'PERFCHK_FILE' ) );
		$this->assertTrue( defined( 'PERFCHK_DIR' ) );
		$this->assertFileExists( PERFCHK_FILE );
	}

	public function test_version_constant_matches_the_header_and_the_readme() {
		$data = get_plugin_data( PERFCHK_FILE, false, false );
		$this->assertSame( $data['Version'], PERFCHK_VERSION );
		$this->assertStringContainsString( 'Stable tag: ' . PERFCHK_VERSION . "\n", (string) file_get_contents( PERFCHK_DIR . '/readme.txt' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A local file.
	}

	public function test_classes_autoload() {
		$this->assertTrue( class_exists( Plugin::class ) );
	}

	public function test_boot_runs_once() {
		Plugin::boot();
		$this->assertSame( 1, did_action( 'perfchk_loaded' ) );
	}

	public function test_register_components_calls_existing_classes_and_skips_missing_ones() {
		Fake_Component::$calls = 0;
		Plugin::register_components( array( Fake_Component::class, 'Performant\\CheckoutTest\\Missing' ) );
		$this->assertSame( 1, Fake_Component::$calls );
	}
}
