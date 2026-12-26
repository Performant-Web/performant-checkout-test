<?php
/**
 * Plugin entry point.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

/**
 * Wires the components together on plugins_loaded. Components are added as they're built (SPEC §9, ROADMAP).
 */
final class Plugin {

	/**
	 * Every SPEC §9 class that hooks into WordPress. Each has a static register(); those not built yet are skipped.
	 */
	public const COMPONENTS = array(
		'Gateway',
		'Product',
		'MailGuard',
		'Cleanup',
		'Paths',
		'Schedule',
		'Alert',
		'Admin\\Screen',
		'Admin\\Rest',
		'Admin\\Diagnostics',
		'Hooks\\ActivityLog',
		'Cli',
	);

	/**
	 * Whether boot() has run.
	 *
	 * @var bool
	 */
	private static bool $booted = false;

	/**
	 * Hook everything up, once.
	 */
	public static function boot(): void {
		if ( self::$booted ) {
			return;
		}
		self::$booted = true;

		self::register_components( array_map( static fn( string $name ): string => __NAMESPACE__ . '\\' . $name, self::COMPONENTS ) );

		// The action fires only when WooCommerce is active, at its init, which comes after plugins_loaded.
		add_action( 'before_woocommerce_init', array( self::class, 'declare_woocommerce_compatibility' ) );

		/**
		 * Fires once the plugin has booted.
		 */
		do_action( 'perfchk_loaded' );
	}

	/**
	 * Call register() on each listed class that exists.
	 *
	 * @param string[] $classes Fully qualified class names.
	 */
	public static function register_components( array $classes ): void {
		foreach ( $classes as $class_name ) {
			if ( class_exists( $class_name ) ) {
				$class_name::register();
			}
		}
	}

	/**
	 * Tell WooCommerce the plugin works with its order tables (HPOS) and the cart and checkout blocks
	 * (STANDARDS §7.3).
	 */
	public static function declare_woocommerce_compatibility(): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', PERFCHK_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', PERFCHK_FILE, true );
		}
	}
}
