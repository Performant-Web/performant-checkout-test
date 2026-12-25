<?php
/**
 * REST routes for the screen (SPEC §9 #16, Hooks and REST).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Admin;

use Performant\CheckoutTest\Runner;
use Performant\CheckoutTest\Store;
use WP_REST_Response;
use WP_REST_Server;

/**
 * POST /run and GET /results, for users who can manage WooCommerce.
 */
final class Rest {

	public const NAMESPACE = 'performant-checkout-test/v1';

	/**
	 * Hook the routes.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the routes.
	 */
	public static function routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/run',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'run' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
		register_rest_route(
			self::NAMESPACE,
			'/results',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'results' ),
				'permission_callback' => array( self::class, 'can_manage' ),
			)
		);
	}

	/**
	 * Permission check.
	 */
	public static function can_manage(): bool {
		return current_user_can( Screen::CAP );
	}

	/**
	 * Run now: the stored row (a skipped row is still a 200).
	 */
	public static function run(): WP_REST_Response {
		return new WP_REST_Response( ( new Runner() )->run( 'manual' ), 200 );
	}

	/**
	 * The stored results and the running step, if any.
	 */
	public static function results(): WP_REST_Response {
		$lock = get_transient( Runner::LOCK );
		return new WP_REST_Response(
			array(
				'results' => array_slice( Store::results(), 0, Store::MAX_RESULTS ),
				'running' => false === $lock ? null : array( 'step' => (string) $lock ),
			),
			200
		);
	}
}
