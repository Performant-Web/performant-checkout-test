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
	 * @var array{token: string, valid: bool}|null
	 */
	private static ?array $memo = null;

	/**
	 * Make a new token and store its hash, replacing any earlier one.
	 */
	public static function issue(): string {
		$token = bin2hex( random_bytes( 16 ) );
		set_transient( self::TRANSIENT, self::hash( $token ), self::LIFETIME );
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
		$stored = get_transient( self::TRANSIENT );
		return is_string( $stored ) && '' !== $stored && hash_equals( $stored, self::hash( $token ) );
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
		$token = self::from_request();
		if ( null === $token ) {
			return false;
		}
		if ( null !== self::$memo && hash_equals( self::$memo['token'], $token ) ) {
			return self::$memo['valid'];
		}
		$valid      = self::is_valid( $token );
		self::$memo = array(
			'token' => $token,
			'valid' => $valid,
		);
		return $valid;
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
