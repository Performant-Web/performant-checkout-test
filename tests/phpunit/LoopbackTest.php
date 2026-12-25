<?php
/**
 * Loopback tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Loopback;
use WP_Error;
use WP_Http_Cookie;
use WP_UnitTestCase;

/**
 * Covers own-address requests, the jar, the token and classification.
 */
class LoopbackTest extends WP_UnitTestCase {

	/**
	 * Requests seen by the fake transport.
	 *
	 * @var array<int, array{url: string, args: array}>
	 */
	private array $seen = array();

	public function set_up() {
		parent::set_up();
		$this->seen = array();
	}

	/**
	 * Answer every request from a queue of canned answers.
	 *
	 * @param array $answers Answers in order; the last repeats.
	 */
	private function fake( array $answers ): void {
		add_filter(
			'pre_http_request',
			function ( $pre, $args, $url ) use ( &$answers ) {
				unset( $pre );
				$this->seen[] = array(
					'url'  => $url,
					'args' => $args,
				);
				return count( $answers ) > 1 ? array_shift( $answers ) : $answers[0];
			},
			10,
			3
		);
	}

	private function answer( int $code, array $headers = array(), string $body = '', array $cookies = array() ): array {
		return array(
			'response' => array(
				'code'    => $code,
				'message' => '',
			),
			'headers'  => $headers,
			'body'     => $body,
			'cookies'  => $cookies,
		);
	}

	private function get( string $path = '/checkout/' ): array {
		return ( new Loopback( 'abc123' ) )->request( 'GET', home_url( $path ) );
	}

	public function test_200_passes() {
		$this->fake( array( $this->answer( 200, array(), 'ok' ) ) );
		$r = $this->get();
		$this->assertSame( 'pass', $r['status'] );
		$this->assertSame( 200, $r['code'] );
		$this->assertSame( 'ok', $r['body'] );
	}

	public function test_500_fails_with_the_code() {
		$this->fake( array( $this->answer( 500 ) ) );
		$r = $this->get();
		$this->assertSame( 'fail', $r['status'] );
		$this->assertSame( 'HTTP 500', $r['cause'] );
	}

	public function test_403_is_blocked() {
		$this->fake( array( $this->answer( 403 ) ) );
		$this->assertSame( 'blocked', $this->get()['status'] );
	}

	public function test_503_with_challenge_header_is_blocked_but_plain_503_fails() {
		$this->fake( array( $this->answer( 503, array( 'cf-mitigated' => 'challenge' ) ) ) );
		$this->assertSame( 'blocked', $this->get()['status'] );
		remove_all_filters( 'pre_http_request' );
		$this->fake( array( $this->answer( 503, array(), 'down' ) ) );
		$this->assertSame( 'fail', $this->get()['status'] );
	}

	public function test_401_is_blocked() {
		$this->fake( array( $this->answer( 401 ) ) );
		$r = $this->get();
		$this->assertSame( 'blocked', $r['status'] );
		$this->assertStringContainsString( 'basic auth', $r['cause'] );
	}

	public function test_timeout_fails() {
		$this->fake( array( new WP_Error( 'http_request_failed', 'cURL error 28: Operation timed out' ) ) );
		$r = $this->get();
		$this->assertSame( 'fail', $r['status'] );
		$this->assertSame( 'No answer within 10 s', $r['cause'] );
	}

	public function test_connection_error_is_blocked() {
		$this->fake( array( new WP_Error( 'http_request_failed', 'cURL error 7: refused' ) ) );
		$r = $this->get();
		$this->assertSame( 'blocked', $r['status'] );
		$this->assertStringContainsString( 'http_request_failed', $r['cause'] );
	}

	public function test_other_host_is_refused_without_a_request() {
		$this->fake( array( $this->answer( 200 ) ) );
		$r = ( new Loopback( 'abc123' ) )->request( 'GET', 'https://example.org/checkout/' );
		$this->assertSame( 'fail', $r['status'] );
		$this->assertStringContainsString( 'Refused', $r['cause'] );
		$this->assertCount( 0, $this->seen );
	}

	public function test_redirect_to_another_host_is_not_followed() {
		$this->fake( array( $this->answer( 302, array( 'location' => 'https://example.org/x' ) ) ) );
		$r = $this->get();
		$this->assertSame( 'fail', $r['status'] );
		$this->assertStringContainsString( 'Refused', $r['cause'] );
		$this->assertCount( 1, $this->seen );
	}

	public function test_redirect_on_the_same_site_is_followed() {
		$this->fake( array( $this->answer( 302, array( 'location' => '/cart/' ) ), $this->answer( 200, array(), 'cart' ) ) );
		$r = $this->get();
		$this->assertSame( 'pass', $r['status'] );
		$this->assertCount( 2, $this->seen );
		$this->assertStringContainsString( '/cart/', $this->seen[1]['url'] );
	}

	public function test_second_request_sends_cookie_token_and_cache_buster() {
		$cookie = new WP_Http_Cookie(
			array(
				'name'  => 'wp_session',
				'value' => 'xyz',
			)
		);
		$this->fake( array( $this->answer( 200, array(), '', array( $cookie ) ) ) );
		$loop = new Loopback( 'abc123' );
		$loop->request( 'GET', home_url( '/a/' ) );
		$loop->request( 'GET', home_url( '/b/' ) );

		$args  = $this->seen[1]['args'];
		$names = wp_list_pluck( $args['cookies'], 'value', 'name' );
		$this->assertSame( 'xyz', $names['wp_session'] );
		$this->assertSame( '1', $names['perfchk_nocache'] );
		$this->assertSame( 'abc123', $args['headers']['X-Perfchk-Token'] );
		$this->assertStringContainsString( 'perfchk_cb=', $this->seen[1]['url'] );
		$this->assertNotSame( $this->seen[0]['url'], str_replace( '/b/', '/a/', $this->seen[1]['url'] ) );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertSame( 10, $args['timeout'] );
	}
}
