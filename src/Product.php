<?php
/**
 * The hidden test product (SPEC §9 #10).
 *
 * @package Performant\CheckoutTest
 */

namespace Performant\CheckoutTest;

use WP_Query;

/**
 * Creates, finds and hides the product the test buys, so a run never touches a real product's stock.
 */
final class Product {

	public const META  = '_perfchk_test_product';
	public const NAME  = 'Performant checkout test product';
	public const PRICE = '1.00';

	/**
	 * Hook the rules that keep the product out of sitemaps, feeds, site search and its own page.
	 */
	public static function register(): void {
		add_filter( 'wp_sitemaps_posts_query_args', array( self::class, 'exclude_from_sitemap' ), 10, 2 );
		add_action( 'pre_get_posts', array( self::class, 'exclude_from_queries' ) );
		add_action( 'template_redirect', array( self::class, 'hide_product_page' ) );
	}

	/**
	 * The test product's ID: the stored one when it is still published, else a new product. Called on a run only.
	 */
	public static function ensure(): int {
		$id = Store::product_id();
		if ( $id > 0 && 'publish' === get_post_status( $id ) && 'product' === get_post_type( $id ) ) {
			return $id;
		}

		$product = new \WC_Product_Simple();
		$product->set_name( self::NAME );
		$product->set_status( 'publish' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_virtual( false );
		$product->set_weight( '0' );
		$product->set_manage_stock( false );
		$product->set_stock_status( 'instock' );
		$product->set_regular_price( self::PRICE );
		$product->update_meta_data( self::META, '1' );
		$new_id = $product->save();

		Store::set_product_id( $new_id );
		return $new_id;
	}

	/**
	 * Keep the product out of the core sitemap.
	 *
	 * @param array<string, mixed> $args      Query args.
	 * @param string               $post_type Post type.
	 * @return array<string, mixed>
	 */
	public static function exclude_from_sitemap( $args, $post_type ) {
		$id = Store::product_id();
		if ( 'product' === $post_type && $id > 0 ) {
			$args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), array( $id ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- one ID, required by the spec.
		}
		return $args;
	}

	/**
	 * Keep the product out of feeds and the site's own front-end search. Admin searches still find it, so an owner
	 * can see what the plugin made. Other queries return before reading the stored ID, so they cost nothing.
	 *
	 * @param WP_Query $query The query.
	 */
	public static function exclude_from_queries( $query ): void {
		$in_feed   = $query->is_feed();
		$in_search = ! $in_feed && $query->is_main_query() && $query->is_search() && ! is_admin();
		if ( ! $in_feed && ! $in_search ) {
			return;
		}
		$id = Store::product_id();
		if ( $id > 0 ) {
			$query->set( 'post__not_in', array_merge( (array) $query->get( 'post__not_in' ), array( $id ) ) ); // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- feeds and search only, one ID.
		}
	}

	/**
	 * Serve a 404 for the product's own page unless the request carries a valid run token.
	 */
	public static function hide_product_page(): void {
		if ( ! is_singular( 'product' ) ) {
			return;
		}
		$id = (int) get_queried_object_id();
		if ( $id > 0 && '1' === (string) get_post_meta( $id, self::META, true ) && ! Token::request_is_test() ) {
			global $wp_query;
			$wp_query->set_404();
			status_header( 404 );
			nocache_headers();
		}
	}
}
