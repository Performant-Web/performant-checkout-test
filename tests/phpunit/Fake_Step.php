<?php
/**
 * A scripted step for the Runner tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Steps\Context;
use Performant\CheckoutTest\Steps\Step;

/**
 * Produces add_to_cart and cart_page, with the statuses a test sets, and stops at the first non-pass.
 */
class Fake_Step implements Step {

	/**
	 * Status and cause by key; a key not set passes.
	 *
	 * @var array<string, array{0: string, 1: string, 2?: string}>
	 */
	public static array $script = array();

	/**
	 * How many times run() was called.
	 *
	 * @var int
	 */
	public static int $calls = 0;

	/**
	 * Called inside run(), before the lines are returned.
	 *
	 * @var callable|null
	 */
	public static $on_run = null;

	public function keys(): array {
		return array( 'add_to_cart', 'cart_page' );
	}

	public function run( Context $ctx ): array {
		++self::$calls;
		if ( is_callable( self::$on_run ) ) {
			call_user_func( self::$on_run );
		}
		$lines = array();
		foreach ( $this->keys() as $key ) {
			list( $status, $cause, $fix ) = ( self::$script[ $key ] ?? array( 'pass', '' ) ) + array( 2 => '' );
			$lines[]                      = array(
				'key'    => $key,
				'status' => $status,
				'ms'     => 5,
				'cause'  => $cause,
				'fix'    => $fix,
			);
			if ( 'pass' !== $status ) {
				break;
			}
		}
		return $lines;
	}
}
