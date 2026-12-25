<?php
/**
 * The one HTTP client for every step of a run (SPEC §6.6, §8 F2, §9 #7).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

use WP_Error;
use WP_Http_Cookie;

/**
 * Sends requests to the site's own address only, with a cookie jar, the run token and a classifier.
 * Bodies and headers stay in memory for the step; they are never stored (SPEC §13).
 */
final class Loopback {

	public const TIMEOUT   = 10;
	public const REDIRECTS = 3;

	/**
	 * Cookies from earlier answers in the run, by name.
	 *
	 * @var array<string, WP_Http_Cookie>
	 */
	private array $jar = array();

	/**
	 * Run token.
	 *
	 * @var string
	 */
	private string $token;

	/**
	 * Constructor.
	 *
	 * @param string $token The run token, sent on every request.
	 */
	public function __construct( string $token ) {
		$this->token = $token;
	}

	/**
	 * Send a request and classify the answer.
	 *
	 * @param string              $method HTTP method.
	 * @param string              $url    Absolute URL on the site's own address.
	 * @param array<string,mixed> $args   Extra wp_remote_request() arguments (body, headers).
	 * @return array{status: string, code: int, ms: int, cause: string, fix: string, body: string, headers: array<string,mixed>}
	 */
	public function request( string $method, string $url, array $args = array() ): array {
		$start    = hrtime( true );
		$response = null;
		for ( $hop = 0; $hop <= self::REDIRECTS; $hop++ ) {
			if ( ! $this->is_own_address( $url ) ) {
				return $this->result( 'fail', 0, $start, "Refused: not the site's own address" );
			}
			$response = $this->send( $method, $url, $args );
			if ( is_wp_error( $response ) ) {
				return $this->from_error( $response, $start );
			}
			$code     = (int) wp_remote_retrieve_response_code( $response );
			$location = $this->header( $response, 'location' );
			if ( $code < 300 || $code >= 400 || '' === $location ) {
				break;
			}
			$url = $this->absolute( $location, $url );
			if ( in_array( $code, array( 301, 302, 303 ), true ) ) {
				$method = 'GET';
				unset( $args['body'] );
			}
		}
		return $this->classify( $response, $start );
	}

	/**
	 * One request with the token, the jar and the cache-busters.
	 *
	 * @param string              $method Method.
	 * @param string              $url    URL.
	 * @param array<string,mixed> $args   Extra arguments.
	 * @return array<string,mixed>|WP_Error
	 */
	private function send( string $method, string $url, array $args ) {
		$jar                    = $this->jar;
		$jar['perfchk_nocache'] = new WP_Http_Cookie(
			array(
				'name'  => 'perfchk_nocache',
				'value' => '1',
			)
		);
		$args['headers']        = array_merge( (array) ( $args['headers'] ?? array() ), array( 'X-Perfchk-Token' => $this->token ) );
		$args['method']         = $method;
		$args['timeout']        = self::TIMEOUT;
		$args['redirection']    = 0;
		$args['cookies']        = array_values( $jar );
		$args['sslverify']      = apply_filters( 'https_local_ssl_verify', false ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core's hook.
		$response               = wp_remote_request( add_query_arg( 'perfchk_cb', bin2hex( random_bytes( 6 ) ), $url ), $args );
		if ( ! is_wp_error( $response ) ) {
			foreach ( wp_remote_retrieve_cookies( $response ) as $cookie ) {
				$this->jar[ $cookie->name ] = $cookie;
			}
		}
		return $response;
	}

	/**
	 * True when scheme-less host and port equal home_url()'s.
	 *
	 * @param string $url URL to check.
	 */
	private function is_own_address( string $url ): bool {
		$want = wp_parse_url( home_url() );
		$got  = wp_parse_url( $url );
		if ( ! is_array( $want ) || ! is_array( $got ) || empty( $got['host'] ) || empty( $want['host'] ) ) {
			return false;
		}
		return strtolower( $got['host'] ) === strtolower( $want['host'] )
			&& $this->port( $got ) === $this->port( $want );
	}

	/**
	 * The port of a parsed URL, defaulting by scheme.
	 *
	 * @param array<string,mixed> $parts wp_parse_url() result.
	 */
	private function port( array $parts ): int {
		if ( isset( $parts['port'] ) ) {
			return (int) $parts['port'];
		}
		return 'https' === ( $parts['scheme'] ?? 'http' ) ? 443 : 80;
	}

	/**
	 * Resolve a Location header against the URL it answered.
	 *
	 * @param string $location Location header.
	 * @param string $base     URL that was requested.
	 */
	private function absolute( string $location, string $base ): string {
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $location ) ) {
			return $location;
		}
		$parts  = wp_parse_url( $base );
		$origin = ( $parts['scheme'] ?? 'http' ) . '://' . ( $parts['host'] ?? '' ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
		if ( str_starts_with( $location, '//' ) ) {
			return ( $parts['scheme'] ?? 'http' ) . ':' . $location;
		}
		if ( str_starts_with( $location, '/' ) ) {
			return $origin . $location;
		}
		$dir = preg_replace( '#[^/]*$#', '', (string) ( $parts['path'] ?? '/' ) );
		return $origin . $dir . $location;
	}

	/**
	 * Classify a transport error.
	 *
	 * @param WP_Error $error Error.
	 * @param int      $start hrtime( true ) at the start.
	 * @return array{status: string, code: int, ms: int, cause: string, fix: string, body: string, headers: array<string,mixed>}
	 */
	private function from_error( WP_Error $error, int $start ): array {
		$message = $error->get_error_message();
		if ( 'timeout' === $error->get_error_code() || false !== stripos( $message, 'timed out' ) || false !== stripos( $message, 'error 28' ) ) {
			return $this->result( 'fail', 0, $start, 'No answer within 10 s' );
		}
		return $this->result(
			'blocked',
			0,
			$start,
			/* translators: %s: error code */
			sprintf( 'The site cannot reach itself (loopback request failed: %s)', $error->get_error_code() ),
			'Ask your host to allow loopback requests; Tools → Site Health shows the same check.'
		);
	}

	/**
	 * Classify an HTTP answer.
	 *
	 * @param array<string,mixed> $response wp_remote_request() answer.
	 * @param int                 $start    hrtime( true ) at the start.
	 * @return array{status: string, code: int, ms: int, cause: string, fix: string, body: string, headers: array<string,mixed>}
	 */
	private function classify( array $response, int $start ): array {
		$code     = (int) wp_remote_retrieve_response_code( $response );
		$body     = (string) wp_remote_retrieve_body( $response );
		$headers  = wp_remote_retrieve_headers( $response );
		$firewall = 'Allow the site\'s own requests in your firewall or bot protection.';
		$status   = 'fail';
		$cause    = "HTTP $code";
		$fix      = '';

		if ( $code >= 200 && $code < 300 ) {
			$status = 'pass';
			$cause  = '';
		} elseif ( 401 === $code ) {
			$status = 'blocked';
			$cause  = 'The site asks for a password (HTTP basic auth)';
			$fix    = 'Allow requests from the site to itself, or turn off basic auth for the checkout.';
		} elseif ( 403 === $code || 429 === $code || ( 503 === $code && $this->is_challenge( $response, $body ) ) ) {
			$status = 'blocked';
			$cause  = "HTTP $code: the site's own request was turned away";
			$fix    = $firewall;
		}
		$result            = $this->result( $status, $code, $start, $cause, $fix );
		$result['body']    = $body;
		$result['headers'] = is_array( $headers ) ? $headers : $headers->getAll();
		return $result;
	}

	/**
	 * One header as a string (a repeated header gives its first value).
	 *
	 * @param array<string,mixed> $response Answer.
	 * @param string              $name     Header name.
	 */
	private function header( array $response, string $name ): string {
		$value = wp_remote_retrieve_header( $response, $name );
		return is_array( $value ) ? (string) reset( $value ) : (string) $value;
	}

	/**
	 * True when a 503 looks like a bot-protection challenge.
	 *
	 * @param array<string,mixed> $response Answer.
	 * @param string              $body     Body.
	 */
	private function is_challenge( array $response, string $body ): bool {
		if ( '' !== $this->header( $response, 'cf-mitigated' ) ) {
			return true;
		}
		foreach ( array( 'cf-chl', 'captcha', 'Just a moment' ) as $marker ) {
			if ( false !== stripos( $body, $marker ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Build a result array.
	 *
	 * @param string $status pass|fail|blocked.
	 * @param int    $code   HTTP status, 0 when none.
	 * @param int    $start  hrtime( true ) at the start.
	 * @param string $cause  What went wrong.
	 * @param string $fix    What to do about it.
	 * @return array{status: string, code: int, ms: int, cause: string, fix: string, body: string, headers: array<string,mixed>}
	 */
	private function result( string $status, int $code, int $start, string $cause, string $fix = '' ): array {
		return array(
			'status'  => $status,
			'code'    => $code,
			'ms'      => (int) round( ( hrtime( true ) - $start ) / 1e6 ),
			'cause'   => $cause,
			'fix'     => $fix,
			'body'    => '',
			'headers' => array(),
		);
	}
}
