<?php
/**
 * Test-only: lists one test address in a country no lab shipping zone serves (#88, SPEC §8 F10).
 * tests/ never ships (.distignore). tests/e2e/paths.spec.ts copies it into mu-plugins and removes it.
 *
 * @package Performant\CheckoutTest
 */

add_filter(
	'perfchk_addresses',
	static function ( array $addresses ): array {
		$addresses['Nowhere zone'] = array(
			'address_1' => '1 Test Street',
			'city'      => 'Reykjavik',
			'postcode'  => '101',
			'country'   => 'IS',
		);
		return $addresses;
	}
);
