<?php
/**
 * REST routes for the screen (SPEC §9 #16, Hooks and REST).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Admin;

use Performant\CheckoutTest\Paths;
use Performant\CheckoutTest\Runner;
use Performant\CheckoutTest\Schedule;
use Performant\CheckoutTest\Store;
use WP_Error;
use WP_REST_Request;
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
				'args'                => array(
					'path' => array(
						'type'    => 'string',
						'default' => Paths::DEFAULT_ID,
					),
				),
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
		self::settings_route();
	}

	/**
	 * Register POST /settings.
	 */
	private static function settings_route(): void {
		register_rest_route(
			self::NAMESPACE,
			'/settings',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( self::class, 'settings' ),
				'permission_callback' => array( self::class, 'can_manage' ),
				'args'                => array(
					'schedule'       => array(
						'type' => 'string',
						'enum' => Store::SCHEDULES,
					),
					'alert_enabled'  => array( 'type' => 'boolean' ),
					'alert_email'    => array( 'type' => 'string' ),
					'keep_data'      => array( 'type' => 'boolean' ),
					'schedule_paths' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'string' ),
					),
				),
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
	 * Run now on the chosen path: the stored row (a skipped row is still a 200). An unknown path is a 400
	 * and nothing runs.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function run( WP_REST_Request $request ) {
		$path = (string) $request->get_param( 'path' );
		if ( null === Paths::get( $path ) ) {
			return new WP_Error(
				'perfchk_unknown_path',
				sprintf( 'Unknown path "%s". Known paths: %s', $path, implode( ', ', Paths::ids() ) ),
				array( 'status' => 400 )
			);
		}
		return new WP_REST_Response( ( new Runner() )->run( 'manual', $path ), 200 );
	}

	/**
	 * The stored results and the running step, if any. A row from before paths existed is on the default path.
	 */
	public static function results(): WP_REST_Response {
		$lock = get_transient( Runner::LOCK );
		$rows = array_map(
			static fn( array $row ): array => $row + array( 'path' => Paths::DEFAULT_ID ),
			array_slice( Store::results(), 0, Store::MAX_RESULTS )
		);
		return new WP_REST_Response(
			array(
				'results' => $rows,
				'running' => false === $lock ? null : array( 'step' => (string) $lock ),
			),
			200
		);
	}

	/**
	 * Save the settings: the new state, or 400 with the error and nothing saved.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function settings( WP_REST_Request $request ) {
		$input = array_intersect_key( $request->get_params(), array_flip( array( 'schedule', 'alert_enabled', 'alert_email', 'keep_data', 'schedule_paths' ) ) );
		$saved = Store::save_settings( $input );
		if ( is_wp_error( $saved ) ) {
			return new WP_Error( $saved->get_error_code(), $saved->get_error_message(), array( 'status' => 400 ) );
		}
		return new WP_REST_Response( self::state(), 200 );
	}

	/**
	 * The settings as the screen shows them.
	 *
	 * @return array<string, mixed>
	 */
	public static function state(): array {
		return array(
			'schedule'       => Store::schedule(),
			'alert'          => Store::alert(),
			'address'        => Store::alert_address(),
			'keep_data'      => Store::keep_data(),
			'schedule_paths' => Store::schedule_paths(),
			'next'           => Schedule::next(),
			'next_text'      => Screen::next_text(),
		);
	}
}
