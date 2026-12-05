<?php
/**
 * Shared display bookkeeping for Amazon shortcodes (2.5.0)
 *
 * Records that a product was rendered: the post↔product relation (used by
 * the admin "used in" report) and the display counters that decide which
 * products the background refresher prioritises.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Shortcodes
 * @since 2.5.0
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Shortcodes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;

/**
 * Requires the using class to expose a ProductCache in $this->cache.
 */
trait TracksDisplay {

	/**
	 * Products already marked as displayed in this request.
	 *
	 * @var array<int,bool>
	 */
	private static array $tracked_this_request = array();

	/**
	 * Record a render of $product on the current post.
	 *
	 * Without this a shortcode's products never get their last_displayed
	 * bumped, so ProductCache::get_stale() de-prioritises them and the
	 * background refresher stops refreshing exactly the products being
	 * shown — which, for the price history chart, means it would starve
	 * the data feeding its own chart.
	 *
	 * @param Product $product      Rendered product.
	 * @param string  $display_type Value stored in the post-products table.
	 */
	private function track_display( Product $product, string $display_type ): void {
		if ( 0 === $product->id ) {
			return;
		}

		// Display counters (throttled: once per product per hour).
		if ( ! isset( self::$tracked_this_request[ $product->id ] ) ) {
			$display_throttle_key = 'afh_disp_' . $product->id;
			if ( ! \get_transient( $display_throttle_key ) ) {
				$this->cache->mark_displayed( $product->id );
				\set_transient( $display_throttle_key, 1, HOUR_IN_SECONDS );
			}
			self::$tracked_this_request[ $product->id ] = true;
		}

		// Post ↔ product relation.
		$post_id = \get_the_ID();
		if ( ! $post_id ) {
			return;
		}

		$tracked_key = 'afh_pp_' . $post_id . '_' . $product->id;
		if ( false !== \wp_cache_get( $tracked_key, 'frumbik_amazon' ) || \get_transient( $tracked_key ) ) {
			\wp_cache_set( $tracked_key, 1, 'frumbik_amazon', 300 );
			return;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Post-product tracking insert, not cacheable.
		$wpdb->query(
			$wpdb->prepare(
				'INSERT IGNORE INTO %i (post_id, product_id, display_type) VALUES (%d, %d, %s)',
				$wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS,
				$post_id,
				$product->id,
				$display_type
			)
		);

		\wp_cache_set( $tracked_key, 1, 'frumbik_amazon', 300 );
		\set_transient( $tracked_key, 1, HOUR_IN_SECONDS );
	}
}
