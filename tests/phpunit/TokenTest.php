<?php
/**
 * Token tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Token;
use WP_UnitTestCase;

/**
 * Covers the one-time run token (SPEC §8 F4, §9 #9, §13).
 */
class TokenTest extends WP_UnitTestCase {

	private const HEADER = 'HTTP_X_PERFCHK_TOKEN';

	public function set_up() {
		parent::set_up();
		Token::revoke();
	}

	public function tear_down() {
		unset( $_SERVER[ self::HEADER ] );
		Token::revoke();
		parent::tear_down();
	}

	public function test_an_issued_token_is_valid() {
		$token = Token::issue();
		$this->assertTrue( Token::is_valid( $token ) );
	}

	public function test_issued_tokens_are_32_hex_characters() {
		$this->assertMatchesRegularExpression( '/^[0-9a-f]{32}$/', Token::issue() );
	}

	public function test_a_different_token_empty_string_and_revoked_token_are_not_valid() {
		$token = Token::issue();
		$this->assertFalse( Token::is_valid( '' ) );
		$this->assertFalse( Token::is_valid( str_repeat( '0', 32 ) ) );

		Token::revoke();
		$this->assertFalse( Token::is_valid( $token ) );
	}

	public function test_a_token_whose_transient_has_expired_is_not_valid() {
		$token = Token::issue();
		// Expire it the way WordPress does: the timeout option lies in the past.
		update_option( '_transient_timeout_perfchk_token', time() - 10, false );

		$this->assertFalse( Token::is_valid( $token ) );
	}

	public function test_a_missing_transient_is_not_valid_and_raises_no_notice() {
		delete_transient( 'perfchk_token' );
		$this->assertFalse( Token::is_valid( str_repeat( 'a', 32 ) ) );
	}

	public function test_the_stored_value_is_not_the_token() {
		$token = Token::issue();
		$this->assertNotSame( $token, get_transient( 'perfchk_token' ) );
	}

	public function test_request_without_the_header_makes_no_queries_and_is_not_test() {
		Token::issue();
		unset( $_SERVER[ self::HEADER ] );

		global $wpdb;
		$before  = $wpdb->num_queries;
		$is_test = Token::request_is_test();

		$this->assertFalse( $is_test );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_request_with_a_valid_header_is_test() {
		$token = Token::issue();

		$_SERVER[ self::HEADER ] = $token;

		$this->assertTrue( Token::request_is_test() );
	}

	public function test_request_with_a_wrong_header_is_not_test() {
		Token::issue();
		$_SERVER[ self::HEADER ] = str_repeat( 'f', 32 );

		$this->assertFalse( Token::request_is_test() );
	}

	public function test_a_non_hex_header_is_ignored() {
		$_SERVER[ self::HEADER ] = '<script>alert(1)</script>';

		$this->assertNull( Token::from_request() );
		$this->assertFalse( Token::request_is_test() );
	}

	public function test_revoking_ends_a_test_request_in_the_same_request() {
		$token = Token::issue();

		$_SERVER[ self::HEADER ] = $token;
		$this->assertTrue( Token::request_is_test() );

		Token::revoke();
		$this->assertFalse( Token::request_is_test() );
	}

	public function test_path_returns_the_issued_path_for_a_request_with_the_token() {
		$token                   = Token::issue( 'eu' );
		$_SERVER[ self::HEADER ] = $token;

		$this->assertSame( 'eu', Token::path() );
		$this->assertTrue( Token::request_is_test() );
	}

	public function test_path_defaults_to_default() {
		$_SERVER[ self::HEADER ] = Token::issue();
		$this->assertSame( 'default', Token::path() );
	}

	public function test_path_is_null_without_the_header_and_costs_no_query() {
		Token::issue( 'eu' );
		global $wpdb;
		$before = $wpdb->num_queries;
		$this->assertNull( Token::path() );
		$this->assertSame( $before, $wpdb->num_queries );
	}

	public function test_path_is_null_after_revoke() {
		$_SERVER[ self::HEADER ] = Token::issue( 'eu' );
		Token::revoke();
		$this->assertNull( Token::path() );
	}

	public function test_a_bare_hash_from_before_paths_is_invalid() {
		$token = str_repeat( 'a', 32 );
		set_transient( 'perfchk_token', hash( 'sha256', $token ), 300 );
		$this->assertFalse( Token::is_valid( $token ) );
	}
}
