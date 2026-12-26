<?php
/**
 * Step shipping_rates (SPEC §9 #4).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Steps;

use Performant\CheckoutTest\Paths;

/**
 * Sends the test address to the Store API cart, expects shipping rates back and selects the first one.
 */
final class Shipping implements Step {

	/**
	 * The result keys this step produces.
	 *
	 * @return string[]
	 */
	public function keys(): array {
		return array( 'shipping_rates' );
	}

	/**
	 * Run the step.
	 *
	 * @param Context $ctx Run state.
	 * @return array<int, array{key: string, status: string, ms: int, cause: string, fix: string}>
	 */
	public function run( Context $ctx ): array {
		if ( 'disabled' === get_option( 'woocommerce_ship_to_countries' ) ) {
			return array( $this->line( 'skipped', 0, 'The store does not ship' ) );
		}
		$address  = $ctx->address;
		$shipping = $address;
		unset( $shipping['email'] );
		$update = $this->post(
			$ctx,
			'cart/update-customer',
			array(
				'billing_address'  => $address,
				'shipping_address' => $shipping,
			)
		);
		$ms     = $update['ms'];
		$data   = json_decode( $update['body'], true );
		if ( 'pass' !== $update['status'] ) {
			$cause = is_array( $data ) && ! empty( $data['message'] ) ? (string) $data['message'] : $update['cause'];
			return array( $this->line( $update['status'], $ms, $cause, $update['fix'] ) );
		}

		if ( Paths::DIGITAL_ID === $ctx->path && is_array( $data ) && false === ( $data['needs_shipping'] ?? null ) ) {
			return array( $this->line( 'skipped', $ms, 'The cart does not need shipping' ) );
		}

		$package = $this->first_package( $data );
		if ( '' === $package['rate'] ) {
			$cause = 'No shipping rates returned';
			$label = Paths::get( $ctx->path )['label'] ?? '';
			if ( 'default' !== $ctx->path && '' !== $label ) {
				$cause .= ' for "' . $label . '"';
			}
			return array( $this->line( 'fail', $ms, $cause ) );
		}
		$select = $this->post(
			$ctx,
			'cart/select-shipping-rate',
			array(
				'package_id' => $package['id'],
				'rate_id'    => $package['rate'],
			)
		);
		$ms    += $select['ms'];
		if ( 'pass' !== $select['status'] ) {
			return array( $this->line( $select['status'], $ms, $select['cause'], $select['fix'] ) );
		}
		return array( $this->line( 'pass', $ms, '' ) );
	}

	/**
	 * The first package that has a rate, with that rate's ID.
	 *
	 * @param mixed $data Decoded cart answer.
	 * @return array{id: int|string, rate: string}
	 */
	private function first_package( $data ): array {
		$packages = is_array( $data ) && is_array( $data['shipping_rates'] ?? null ) ? $data['shipping_rates'] : array();
		foreach ( $packages as $index => $package ) {
			$rates = is_array( $package ) && is_array( $package['shipping_rates'] ?? null ) ? $package['shipping_rates'] : array();
			$first = reset( $rates );
			if ( is_array( $first ) && ! empty( $first['rate_id'] ) ) {
				return array(
					'id'   => $package['package_id'] ?? $index,
					'rate' => (string) $first['rate_id'],
				);
			}
		}
		return array(
			'id'   => 0,
			'rate' => '',
		);
	}

	/**
	 * POST JSON to a Store API cart route.
	 *
	 * @param Context              $ctx   Run state.
	 * @param string               $route Route under wc/store/v1/.
	 * @param array<string, mixed> $body  Body.
	 * @return array{status: string, code: int, ms: int, cause: string, fix: string, body: string, headers: array<string,mixed>}
	 */
	private function post( Context $ctx, string $route, array $body ): array {
		return $ctx->loopback->request(
			'POST',
			rest_url( 'wc/store/v1/' . $route ),
			array(
				'headers' => array(
					'Content-Type' => 'application/json',
					'Nonce'        => $ctx->store_api_nonce,
				),
				'body'    => (string) wp_json_encode( $body ),
			)
		);
	}

	/**
	 * Build a result line.
	 *
	 * @param string $status Status.
	 * @param int    $ms     Milliseconds.
	 * @param string $cause  Cause.
	 * @param string $fix    What to do about it.
	 * @return array{key: string, status: string, ms: int, cause: string, fix: string}
	 */
	private function line( string $status, int $ms, string $cause, string $fix = '' ): array {
		return array(
			'key'    => 'shipping_rates',
			'status' => $status,
			'ms'     => $ms,
			'cause'  => $cause,
			'fix'    => $fix,
		);
	}
}
