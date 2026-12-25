<?php
/**
 * A component stand-in for the boot test.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

/**
 * Counts register() calls.
 */
class Fake_Component {

	/**
	 * Calls so far.
	 *
	 * @var int
	 */
	public static int $calls = 0;

	public static function register(): void {
		++self::$calls;
	}
}
