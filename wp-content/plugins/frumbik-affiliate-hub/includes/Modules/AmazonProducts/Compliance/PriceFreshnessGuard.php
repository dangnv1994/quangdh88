<?php
/**
 * Price Freshness Guard
 *
 * Single source of truth for Amazon product price freshness.
 * Enforces Amazon TOS: prices older than 24 hours must not be displayed.
 *
 * Four tiers:
 *   FRESH   (<24h)  — show price normally
 *   STALE   (24-48h) — show price with "may be outdated" notice
 *   EXPIRED (>48h)  — hide price, show "Check Amazon" CTA
 *   MANUAL  (Zero-API) — no price shown
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Compliance
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;

class PriceFreshnessGuard {

	/**
	 * Freshness tier constants.
	 */
	const TIER_FRESH   = 'fresh';
	const TIER_STALE   = 'stale';
	const TIER_EXPIRED = 'expired';
	const TIER_MANUAL  = 'manual';

	/**
	 * Maximum age in seconds for a price to be considered fresh (24 hours).
	 * Amazon TOS requires prices to be no older than 24 hours.
	 *
	 * @var int
	 */
	const FRESH_MAX_SECONDS = 86400;

	/**
	 * Maximum age in seconds for the stale grace period (48 hours).
	 * Beyond this, prices are expired and must not be displayed.
	 *
	 * @var int
	 */
	const STALE_MAX_SECONDS = 172800;

	/**
	 * Proactive refresh threshold in seconds (20 hours).
	 * Products older than this are queued for background refresh
	 * before they hit the 24-hour TOS limit.
	 *
	 * @var int
	 */
	const PROACTIVE_REFRESH_THRESHOLD = 72000;

	/**
	 * Initialize the guard.
	 *
	 * Pure service — no hooks, no side effects.
	 *
	 * @return void
	 */
	public function init(): void {
		// No-op: PriceFreshnessGuard is a pure service with no WordPress hooks.
	}

	/**
	 * Calculate the freshness tier for a product.
	 *
	 * @param Product $product Product model.
	 * @return string One of TIER_FRESH, TIER_STALE, TIER_EXPIRED, TIER_MANUAL.
	 */
	public function get_tier( Product $product ): string {
		// Manual / Zero-API products: if user entered a price, treat as fresh (C2 fix).
		if ( $product->is_manual || 'zero' === $product->api_source ) {
			if ( $product->current_price > 0.0 ) {
				return self::TIER_FRESH;
			}
			return self::TIER_MANUAL;
		}

		// No API fetch recorded — treat as expired.
		if ( empty( $product->last_api_fetch ) ) {
			return self::TIER_EXPIRED;
		}

		$fetched_ts = \strtotime( $product->last_api_fetch . ' UTC' );
		if ( false === $fetched_ts ) {
			return self::TIER_EXPIRED;
		}

		$age_seconds = \time() - $fetched_ts;

		if ( $age_seconds <= self::FRESH_MAX_SECONDS ) {
			return self::TIER_FRESH;
		}

		if ( $age_seconds <= self::STALE_MAX_SECONDS ) {
			return self::TIER_STALE;
		}

		return self::TIER_EXPIRED;
	}

	/**
	 * Get the price display data for a product.
	 *
	 * This is THE single source of truth for price display decisions.
	 * ProductRenderer should delegate to this method.
	 *
	 * @param Product $product Product model.
	 * @return array{price: string|null, original_price: string|null, notice: string|null, tier: string}
	 */
	public function get_price_display( Product $product ): array {
		$result = array(
			'price'          => null,
			'original_price' => null,
			'notice'         => null,
			'tier'           => self::TIER_MANUAL,
		);

		$tier           = $this->get_tier( $product );
		$result['tier'] = $tier;

		// Manual products never show a price.
		if ( self::TIER_MANUAL === $tier ) {
			return $result;
		}

		// No price data at all — nothing to display regardless of tier.
		if ( $product->current_price <= 0.0 ) {
			return $result;
		}

		// Expired prices are hidden (Amazon TOS: stale prices are misleading).
		if ( self::TIER_EXPIRED === $tier ) {
			$result['notice'] = \__( 'Price unavailable — please check Amazon for current pricing.', 'frumbik-affiliate-hub' );
			return $result;
		}

		// Format the current price.
		$result['price'] = self::format_price( $product->current_price, $product->currency );

		// Include original price if there is a discount.
		if ( $product->has_discount() ) {
			$result['original_price'] = self::format_price( $product->original_price, $product->currency );
		}

		// Stale notice for the grace period.
		if ( self::TIER_STALE === $tier ) {
			$result['notice'] = \__( 'Price may be outdated. Check Amazon for the latest price.', 'frumbik-affiliate-hub' );
		}

		return $result;
	}

	/**
	 * Check whether a product's price is TOS-compliant (fresh).
	 *
	 * @param Product $product Product model.
	 * @return bool True if tier is FRESH.
	 */
	public function is_compliant( Product $product ): bool {
		return self::TIER_FRESH === $this->get_tier( $product );
	}

	/**
	 * Get products approaching staleness for proactive background refresh.
	 *
	 * Returns non-manual, active products whose last_api_fetch is older
	 * than 20 hours (PROACTIVE_REFRESH_THRESHOLD). This gives the background
	 * refresher a 4-hour window to update prices before the 24h TOS limit.
	 *
	 * @param int $limit Maximum number of products to return.
	 * @return Product[] Array of Product objects needing proactive refresh.
	 */
	public function get_stale_products_for_audit( int $limit = 100 ): array {
		global $wpdb;

		$table   = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$cutoff  = \gmdate( 'Y-m-d H:i:s', time() - self::PROACTIVE_REFRESH_THRESHOLD );
		$results = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compliance audit query, not cacheable.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE is_active = 1
					AND is_manual = 0
					AND (
						last_api_fetch IS NULL
						OR last_api_fetch < %s
					)
				ORDER BY
					last_displayed DESC,
					last_api_fetch ASC
				LIMIT %d",
				$table,
				$cutoff,
				$limit
			)
		);

		if ( ! \is_array( $rows ) ) {
			return $results;
		}

		foreach ( $rows as $row ) {
			$results[] = Product::from_db( $row );
		}

		return $results;
	}

	/**
	 * Format a price with its currency symbol.
	 *
	 * Handles all Amazon marketplace currencies with proper symbol placement.
	 *
	 * @param float  $price    Price amount.
	 * @param string $currency Currency code (e.g. 'USD', 'EUR').
	 * @return string Formatted price string (e.g. '$29.99', '29,99 zl').
	 */
	public static function format_price( float $price, string $currency ): string {
		$symbols = array(
			'USD' => '$',
			'GBP' => "\xC2\xA3",     // GBP sign.
			'EUR' => "\xE2\x82\xAC", // Euro sign.
			'CAD' => 'CA$',
			'JPY' => "\xC2\xA5",     // Yen sign.
			'INR' => "\xE2\x82\xB9", // Rupee sign.
			'AUD' => 'A$',
			'BRL' => 'R$',
			'MXN' => 'MX$',
			'SGD' => 'S$',
			'SAR' => 'SAR',
			'AED' => 'AED',
			'SEK' => 'kr',
			'PLN' => "z\xC5\x82",    // Polish zloty.
			'TRY' => "\xE2\x82\xBA", // Turkish lira.
			'EGP' => "E\xC2\xA3",    // Egyptian pound.
			'ZAR' => 'R',
		);

		$symbol   = $symbols[ $currency ] ?? $currency . ' ';
		$decimals = ( 'JPY' === $currency ) ? 0 : 2;

		// Currencies that use comma as decimal separator.
		$comma_decimal_currencies = array( 'EUR', 'BRL', 'PLN', 'SEK', 'TRY' );
		$dec_sep   = in_array( $currency, $comma_decimal_currencies, true ) ? ',' : '.';
		$thousands = in_array( $currency, $comma_decimal_currencies, true ) ? '.' : ',';

		// Currencies that place the symbol after the amount.
		$suffix_currencies = array( 'SEK', 'PLN' );

		if ( in_array( $currency, $suffix_currencies, true ) ) {
			return number_format( $price, $decimals, $dec_sep, $thousands ) . ' ' . $symbol;
		}

		return $symbol . number_format( $price, $decimals, $dec_sep, $thousands );
	}
}
