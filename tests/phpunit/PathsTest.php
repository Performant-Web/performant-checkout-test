<?php
/**
 * Paths tests (SPEC §8 F9, F10; §12 unit PathsTest).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Paths;
use WP_UnitTestCase;

/**
 * Covers the known paths, the perfchk_addresses filter's validation and the lookup.
 */
class PathsTest extends WP_UnitTestCase {

	protected function setUp(): void {
		parent::setUp();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		Paths::reset();
	}

	protected function tearDown(): void {
		remove_all_filters( 'perfchk_addresses' );
		Paths::reset();
		parent::tearDown();
	}

	/**
	 * A filter that returns the given entries.
	 *
	 * @param array<string, mixed> $entries Label => address.
	 */
	private function filter_with( array $entries ): void {
		add_filter(
			'perfchk_addresses',
			static fn(): array => $entries
		);
		Paths::reset();
	}

	/**
	 * A complete German address, as a developer would list it.
	 *
	 * @return array<string, string>
	 */
	private function german_address(): array {
		return array(
			'address_1' => 'Unter den Linden 1',
			'address_2' => '',
			'city'      => 'Berlin',
			'state'     => '',
			'postcode'  => '10117',
			'country'   => 'DE',
		);
	}

	public function test_with_no_filter_the_paths_are_default_then_digital() {
		$this->assertSame( array( 'default', 'digital' ), Paths::ids() );
		$this->assertFalse( Paths::has_extra() );
		$this->assertSame( array(), Paths::notes() );
	}

	public function test_default_and_digital_have_no_address_of_their_own() {
		$this->assertNull( Paths::get( 'default' )['address'] );
		$this->assertSame( 'physical', Paths::get( 'default' )['kind'] );
		$this->assertSame( 'digital', Paths::get( 'digital' )['kind'] );
		$this->assertNull( Paths::get( 'digital' )['address'] );
	}

	public function test_a_valid_entry_follows_digital_and_keeps_the_fake_customer() {
		$this->filter_with( array( 'EU' => $this->german_address() ) );

		$this->assertSame( array( 'default', 'digital', 'eu' ), Paths::ids() );
		$this->assertTrue( Paths::has_extra() );

		$path = Paths::get( 'eu' );
		$this->assertSame( 'EU', $path['label'] );
		$this->assertSame( 'physical', $path['kind'] );
		$this->assertSame( 'DE', $path['address']['country'] );
		$this->assertSame( 'Berlin', $path['address']['city'] );
		$this->assertSame( 'Checkout', $path['address']['first_name'] );
		$this->assertSame( 'checkout-test@example.com', $path['address']['email'] );
		$this->assertSame( array(), Paths::notes() );
	}

	public function test_missing_address_fields_are_empty_and_outside_keys_are_ignored() {
		$this->filter_with(
			array(
				'UK' => array(
					'country' => 'GB',
					'email'   => 'someone@real-shop.example',
					'name'    => 'Real Person',
				),
			)
		);

		$address = Paths::get( 'uk' )['address'];
		$this->assertSame( '', $address['address_1'] );
		$this->assertSame( '', $address['city'] );
		$this->assertSame( 'GB', $address['country'] );
		$this->assertSame( 'checkout-test@example.com', $address['email'] );
		$this->assertSame( 'Checkout', $address['first_name'] );
	}

	public function test_bad_entries_are_dropped_with_one_note_each_and_a_valid_entry_still_works() {
		$this->filter_with(
			array(
				'No country'      => array( 'city' => 'Nowhere' ),
				'Unknown country' => array( 'country' => 'XX' ),
				'Bad field'       => array(
					'country' => 'DE',
					'city'    => array( 'Berlin' ),
				),
				'Not an array'    => 'Berlin',
				'digital'         => $this->german_address(),
				'!!!'             => $this->german_address(),
				'EU'              => $this->german_address(),
				'eu'              => $this->german_address(),
				'UK'              => array( 'country' => 'GB' ),
			)
		);

		$this->assertSame( array( 'default', 'digital', 'eu', 'uk' ), Paths::ids() );
		$this->assertCount( 7, Paths::notes() );
		$this->assertStringContainsString( '"No country"', Paths::notes()[0] );
		$this->assertStringContainsString( '"Unknown country"', Paths::notes()[1] );
		$this->assertStringContainsString( '"Bad field"', Paths::notes()[2] );
		$this->assertStringContainsString( '"Not an array"', Paths::notes()[3] );
		$this->assertStringContainsString( '"digital"', Paths::notes()[4] );
		$this->assertStringContainsString( '"!!!"', Paths::notes()[5] );
		$this->assertStringContainsString( '"eu"', Paths::notes()[6] );
		// The first "EU" wins; the later "eu" is the duplicate.
		$this->assertSame( 'EU', Paths::get( 'eu' )['label'] );
	}

	public function test_an_unknown_id_is_null_and_ids_keep_the_filters_order() {
		$this->filter_with(
			array(
				'Zed'   => array( 'country' => 'DE' ),
				'Alpha' => array( 'country' => 'FR' ),
			)
		);

		$this->assertNull( Paths::get( 'nope' ) );
		$this->assertSame( array( 'default', 'digital', 'zed', 'alpha' ), Paths::ids() );
	}
}
