<?php
/**
 * Constants PHPStan can't see (defined by WordPress at runtime).
 *
 * @package Performant\CheckoutTest
 */

define( 'WP_UNINSTALL_PLUGIN', 'performant-checkout-test/performant-checkout-test.php' );

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	/**
	 * Stand-in so PHPStan can analyse the test gateway; WooCommerce has no stubs here. Never loaded at runtime.
	 */
	abstract class WC_Payment_Gateway { // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound,PEAR.NamingConventions.ValidClassName.Invalid,Squiz.Commenting.ClassComment.Missing
		/** @var string */
		public $id = '';
		/** @var string */
		public $method_title = '';
		/** @var string */
		public $method_description = '';
		/** @var string */
		public $title = '';
		/** @var bool */
		public $has_fields = false;
		/** @var string[] */
		public $supports = array();
		/** @var array<string, mixed> */
		public $form_fields = array();
		/** @var string */
		public $enabled = 'no';

		/**
		 * @param mixed $order Order.
		 */
		public function get_return_url( $order = null ): string {
			return '';
		}
	}
}
