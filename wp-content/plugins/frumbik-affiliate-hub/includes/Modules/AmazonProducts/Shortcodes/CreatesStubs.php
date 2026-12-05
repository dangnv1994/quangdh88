<?php
/**
 * Shared stub-on-render behavior for Amazon shortcodes (2.5.0)
 *
 * Extracted verbatim from ProductShortcode::maybe_create_stub() so every
 * shortcode that resolves a single ASIN (product box, inline link, price
 * history) and the comparison table can register unknown ASINs as stub
 * products — making every ASIN used in content visible in the admin list,
 * ready for enrichment.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Shortcodes
 * @since 2.5.0
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Shortcodes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Modules\AmazonProducts\Geo\MarketplaceBridge;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;

/**
 * Requires the using class to expose a ProductCache in $this->cache.
 */
trait CreatesStubs {

	/**
	 * Create a stub product row for an ASIN rendered on the frontend.
	 *
	 * Runs only after ASIN validation, and effectively once per
	 * ASIN+marketplace: as soon as the stub row exists, cache->get()
	 * returns it and this path is never reached again. Soft-deleted
	 * products are not resurrected — a skip transient caps retry
	 * attempts to one per hour.
	 *
	 * @param string $asin        Validated ASIN.
	 * @param string $marketplace Data marketplace code.
	 * @return Product|null The stub product (with real DB id), or null.
	 */
	private function maybe_create_stub( string $asin, string $marketplace ): ?Product {
		$skip_key = 'afh_stub_skip_' . \strtolower( $marketplace ) . '_' . $asin;

		if ( \get_transient( $skip_key ) ) {
			return null;
		}

		$partner_tag   = MarketplaceBridge::get_partner_tag( $marketplace );
		$domain        = Marketplace::get_domain( $marketplace );
		$affiliate_url = '';

		if ( '' !== $domain ) {
			$affiliate_url = 'https://' . $domain . '/dp/' . $asin;
			if ( '' !== $partner_tag ) {
				$affiliate_url .= '?tag=' . $partner_tag;
			}
		}

		$id = $this->cache->ensure_stub( $asin, $marketplace, $affiliate_url, $partner_tag );

		if ( $id > 0 ) {
			// Re-fetch so the returned Product carries the real DB id
			// (Product::$id is readonly) — track_post_product() and
			// mark_displayed() rely on it. Returns null for soft-deleted rows.
			$product = $this->cache->get( $asin, $marketplace );

			if ( null !== $product ) {
				return $product;
			}
		}

		// Row is soft-deleted (or the insert failed) — don't retry every render.
		\set_transient( $skip_key, 1, HOUR_IN_SECONDS );

		return null;
	}
}
