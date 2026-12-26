<?php
/**
 * Test-only German translation (#63). tests/ never ships (.distignore).
 *
 * tests/e2e/org/textdomain.spec.ts copies this file to wp-content/languages/plugins/ so WordPress finds a file
 * for the domain in de_DE without a language pack download, and removes it afterwards. It translates the
 * screen heading only.
 *
 * @package Performant\CheckoutTest
 */

return array(
	'domain'       => 'performant-checkout-test',
	'plural-forms' => 'nplurals=2; plural=(n != 1);',
	'messages'     => array(
		'Checkout Test' => 'Kassentest',
	),
);
