<?php
/**
 * The contract every run step implements (SPEC §9 #2).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Steps;

/**
 * One or more result lines of a run, produced in order.
 */
interface Step {

	/**
	 * The result keys this step produces, in order (e.g. add_to_cart, cart_page).
	 *
	 * @return string[]
	 */
	public function keys(): array;

	/**
	 * Run the step. Return one line per key it reached (fix is '' when there is none); stop at the first line that is not pass.
	 *
	 * @param Context $ctx The run state.
	 * @return array<int, array{key: string, status: string, ms: int, cause: string, fix?: string}>
	 */
	public function run( Context $ctx ): array;
}
