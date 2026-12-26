<?php
/**
 * The test paths: default, digital, and the extra addresses a developer lists (SPEC §8 F9, F10).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

use Performant\CheckoutTest\Steps\Order;

/**
 * Lists the paths a run can take and checks the entries of the perfchk_addresses filter. Computed
 * on demand and kept for the request; nothing is stored, so a changed filter needs reset().
 *
 * @phpstan-type PathRow array{id: string, label: string, kind: string, address: array<string, string>|null}
 */
final class Paths {

	public const DEFAULT_ID = 'default';
	public const DIGITAL_ID = 'digital';

	/**
	 * The address fields an entry may set. Other keys (name, email, phone) are ignored so the
	 * customer stays fake.
	 */
	private const FIELDS = array( 'address_1', 'address_2', 'city', 'state', 'postcode', 'country' );

	/**
	 * The built paths keyed by id, in order; null until first use.
	 *
	 * @var array<string, PathRow>|null
	 */
	private static ?array $known = null;

	/**
	 * Why each dropped filter entry was left out, one line each.
	 *
	 * @var string[]
	 */
	private static array $notes = array();

	/**
	 * Hook the digital-path filter, once WooCommerce is up.
	 */
	public static function register(): void {
		add_action( 'woocommerce_init', array( self::class, 'maybe_skip_shipping' ) );
	}

	/**
	 * While the run's valid token is on the digital path, the hidden product needs no shipping. A request
	 * without the token header reads nothing and adds nothing (SPEC §10 v0.2). The product is never saved.
	 */
	public static function maybe_skip_shipping(): void {
		if ( self::DIGITAL_ID !== Token::path() ) {
			return;
		}
		add_filter(
			'woocommerce_product_needs_shipping',
			static function ( $needs, $product = null ) {
				$id = is_object( $product ) && method_exists( $product, 'get_id' ) ? (int) $product->get_id() : 0;
				return ( $id > 0 && Store::product_id() === $id ) ? false : $needs;
			},
			10,
			2
		);
	}

	/**
	 * Every known path: default, digital, then each valid filter entry in the filter's order.
	 *
	 * @return array<string, array{id: string, label: string, kind: string, address: array<string, string>|null}>
	 */
	public static function all(): array {
		self::$known ??= self::build();
		return self::$known;
	}

	/**
	 * One path by id, null when there is none.
	 *
	 * @param string $id Path id.
	 * @return PathRow|null
	 */
	public static function get( string $id ): ?array {
		return self::all()[ $id ] ?? null;
	}

	/**
	 * The known path ids, in order.
	 *
	 * @return string[]
	 */
	public static function ids(): array {
		return array_keys( self::all() );
	}

	/**
	 * Whether at least one filter address is valid. The screen shows its picker only then.
	 */
	public static function has_extra(): bool {
		foreach ( self::all() as $path ) {
			if ( null !== $path['address'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Why filter entries were left out, one note each.
	 *
	 * @return string[]
	 */
	public static function notes(): array {
		self::all();
		return self::$notes;
	}

	/**
	 * Forget the built paths so the next call reads the filter again.
	 */
	public static function reset(): void {
		self::$known = null;
		self::$notes = array();
	}

	/**
	 * Build the list from the built-in paths and the filter's entries.
	 *
	 * @return array<string, PathRow>
	 */
	private static function build(): array {
		self::$notes = array();
		$paths       = array(
			self::DEFAULT_ID => self::path( self::DEFAULT_ID, 'Default', 'physical', null ),
			self::DIGITAL_ID => self::path( self::DIGITAL_ID, 'Digital', 'digital', null ),
		);

		$entries = apply_filters( 'perfchk_addresses', array() );
		foreach ( is_array( $entries ) ? $entries : array() as $label => $entry ) {
			$label  = (string) $label;
			$id     = sanitize_key( $label );
			$reason = self::problem( $entry, $id, $paths );
			if ( null !== $reason ) {
				self::$notes[] = sprintf( 'Test address "%s" was left out: %s.', $label, $reason );
				continue;
			}
			$paths[ $id ] = self::path( $id, $label, 'physical', self::address( $entry ) );
		}

		return $paths;
	}

	/**
	 * Why an entry cannot be used, or null when it can.
	 *
	 * @param mixed                  $entry The filter's value for the label.
	 * @param string                 $id    The id the label gives.
	 * @param array<string, PathRow> $paths The paths already accepted.
	 */
	private static function problem( $entry, string $id, array $paths ): ?string {
		if ( ! is_array( $entry ) ) {
			return 'it is not an address';
		}
		foreach ( self::FIELDS as $field ) {
			if ( isset( $entry[ $field ] ) && ! is_string( $entry[ $field ] ) ) {
				return sprintf( 'its %s is not text', $field );
			}
		}
		$country = (string) ( $entry['country'] ?? '' );
		if ( '' === $country ) {
			return 'it has no country';
		}
		if ( ! in_array( $country, self::countries(), true ) ) {
			return 'its country is not one WooCommerce knows';
		}
		if ( '' === $id ) {
			return 'its label gives no id';
		}
		if ( in_array( $id, array( self::DEFAULT_ID, self::DIGITAL_ID ), true ) ) {
			return sprintf( 'the id "%s" belongs to a built-in path', $id );
		}
		if ( isset( $paths[ $id ] ) ) {
			return sprintf( 'the id "%s" is already used by an earlier entry', $id );
		}
		return null;
	}

	/**
	 * The customer's address for an entry: the store's test address with the entry's fields laid over it.
	 *
	 * @param array<mixed> $entry Validated filter entry.
	 * @return array<string, string>
	 */
	private static function address( array $entry ): array {
		$address = Order::address();
		foreach ( self::FIELDS as $field ) {
			$address[ $field ] = isset( $entry[ $field ] ) ? (string) $entry[ $field ] : '';
		}
		return $address;
	}

	/**
	 * The country codes WooCommerce knows; none when WooCommerce is not loaded.
	 *
	 * @return string[]
	 */
	private static function countries(): array {
		if ( ! function_exists( 'WC' ) ) {
			return array();
		}
		return array_map( 'strval', array_keys( WC()->countries->get_countries() ) );
	}

	/**
	 * One path row.
	 *
	 * @param string                     $id      Path id.
	 * @param string                     $label   Label as the filter gave it.
	 * @param string                     $kind    physical or digital.
	 * @param array<string, string>|null $address Customer address, null for the built-in paths.
	 * @return PathRow
	 */
	private static function path( string $id, string $label, string $kind, ?array $address ): array {
		return array(
			'id'      => $id,
			'label'   => $label,
			'kind'    => $kind,
			'address' => $address,
		);
	}
}
