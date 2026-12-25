<?php
/**
 * Product tests.
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest\Tests;

use Performant\CheckoutTest\Product;
use Performant\CheckoutTest\Store;
use Performant\CheckoutTest\Token;
use WP_UnitTestCase;

/**
 * Covers the hidden test product (SPEC §9 #10).
 */
class ProductTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WC_Product_Simple' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		delete_option( Store::PRODUCT_ID );
	}

	public function tear_down() {
		unset( $_SERVER['HTTP_X_PERFCHK_TOKEN'] );
		Token::revoke();
		parent::tear_down();
	}

	public function test_ensure_creates_the_product_with_the_settings_and_reuses_it() {
		$id      = Product::ensure();
		$product = wc_get_product( $id );

		$this->assertTrue( $product->is_virtual() );
		$this->assertFalse( $product->get_manage_stock() );
		$this->assertSame( 'instock', $product->get_stock_status() );
		$this->assertSame( 'hidden', $product->get_catalog_visibility() );
		$this->assertSame( 'publish', $product->get_status() );
		$this->assertSame( '1.00', $product->get_regular_price() );
		$this->assertSame( '1', $product->get_meta( '_perfchk_test_product' ) );
		$this->assertSame( $id, Store::product_id() );
		$this->assertSame( $id, Product::ensure() );
	}

	public function test_a_trashed_product_is_replaced() {
		$old = Product::ensure();
		wp_trash_post( $old );

		$new = Product::ensure();
		$this->assertNotSame( $old, $new );
		$this->assertSame( $new, Store::product_id() );
	}

	public function test_it_is_absent_from_the_catalog_and_the_sitemap() {
		$id    = Product::ensure();
		$query = array(
			'visibility' => 'catalog',
			'return'     => 'ids',
			'limit'      => -1,
		);
		$this->assertNotContains( $id, wc_get_products( $query ) );

		$args = Product::exclude_from_sitemap( array(), 'product' );
		$this->assertContains( $id, $args['post__not_in'] );
		$this->assertArrayNotHasKey( 'post__not_in', Product::exclude_from_sitemap( array(), 'post' ) );
	}

	public function test_the_product_page_is_404_without_a_token_and_open_with_one() {
		Product::register();
		$id = Product::ensure();

		$this->go_to( get_permalink( $id ) );
		$this->assertTrue( is_singular( 'product' ) );
		do_action( 'template_redirect' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$this->assertTrue( is_404() );

		$_SERVER['HTTP_X_PERFCHK_TOKEN'] = Token::issue();
		$this->go_to( get_permalink( $id ) );
		do_action( 'template_redirect' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook.
		$this->assertFalse( is_404() );
	}

	public function test_it_changes_no_other_products_stock() {
		$other = new \WC_Product_Simple();
		$other->set_manage_stock( true );
		$other->set_stock_quantity( 5 );
		$other_id = $other->save();

		Product::ensure();

		$this->assertSame( 5, wc_get_product( $other_id )->get_stock_quantity() );
	}
}
