<?php
/**
 * The one-time run token (SPEC §8 F4, §9 #9, §13).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

/**
 * Issues, checks and revokes the token that lets a run use the test gateway. Only a hash is stored,
 * so the transient never holds the token itself. A request without the header never touches the
 * database.
 */
final class Token {

	public const TRANSIENT = 'perfchk_token';
	public const HEADER    = 'HTTP_X_PERFCHK_TOKEN';
	public const LIFETIME  = 300;

	/**
	 * The result of the last header check, so one request checks the token once.
	 *
	 * @var array{token: string, valid: bool, path: string|null}|null
	 */
	private static ?array $memo = null;

	/**
	 * Make a new token for a path and store its hash and the path, replacing any earlier one.
	 *
	 * @param string $path Path id the run takes.
	 */
	public static function issue( string $path = 'default' ): string {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient(
			self::TRANSIENT,
			array(
				'hash' => self::hash( $token ),
				'path' => $path,
			),
			self::LIFETIME
		);
		self::$memo = null;
		return $token;
	}

	/**
	 * True when the token matches the stored hash and has not expired.
	 *
	 * @param string $token Token to check.
	 */
	public static function is_valid( string $token ): bool {
		if ( '' === $token ) {
			return false;
		}
		return null !== self::stored_path( $token );
	}

	/**
	 * The path of the stored token when $token matches it; null otherwise. A bare-string hash from before
	 * paths existed counts as no token (it lives five minutes).
	 *
	 * @param string $token Token to check.
	 */
	private static function stored_path( string $token ): ?string {
		$stored = get_transient( self::TRANSIENT );
		if ( ! is_array( $stored ) || ! is_string( $stored['hash'] ?? null ) || ! is_string( $stored['path'] ?? null ) ) {
			return null;
		}
		return hash_equals( $stored['hash'], self::hash( $token ) ) ? $stored['path'] : null;
	}

	/**
	 * Delete the stored token, so it serves no later request.
	 */
	public static function revoke(): void {
		delete_transient( self::TRANSIENT );
		self::$memo = null;
	}

	/**
	 * The token the request carries, or null when the header is absent or not hex.
	 */
	public static function from_request(): ?string {
		$token = isset( $_SERVER[ self::HEADER ] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER[ self::HEADER ] ) ) : '';
		return 1 === preg_match( '/^[0-9a-f]{1,64}$/i', $token ) ? $token : null;
	}

	/**
	 * True when the request carries a valid token. Without the header it returns false before reading
	 * the transient, so real shoppers pay no query for this check.
	 */
	public static function request_is_test(): bool {
		return null !== self::path();
	}

	/**
	 * The path of a request whose token is valid; null otherwise. No header, no query.
	 */
	public static function path(): ?string {
		$token = self::from_request();
		if ( null === $token ) {
			return null;
		}
		if ( null !== self::$memo && hash_equals( self::$memo['token'], $token ) ) {
			return self::$memo['path'];
		}
		$path       = '' === $token ? null : self::stored_path( $token );
		self::$memo = array(
			'token' => $token,
			'valid' => null !== $path,
			'path'  => $path,
		);
		return $path;
	}

	/**
	 * SHA-256 of the token; what the transient holds.
	 *
	 * @param string $token Token.
	 */
	private static function hash( string $token ): string {
		return hash( 'sha256', $token );
	}
}
