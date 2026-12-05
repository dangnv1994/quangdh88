<?php
/**
 * Amazon Product Cache
 *
 * 3-tier caching for Amazon product data:
 * 1. WP Object Cache (5 min) — in-memory, fastest
 * 2. WP Transients (1 hour) — autoloaded, survives page loads
 * 3. Database table (12-24 hours) — persistent, stale-safe
 *
 * Uses INSERT ... ON DUPLICATE KEY UPDATE for atomic upserts.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Cache
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;

class ProductCache {

	/**
	 * WP Object Cache group name.
	 *
	 * @var string
	 */
	private const CACHE_GROUP = 'frumbik_amazon';

	/**
	 * Object cache TTL in seconds (5 minutes).
	 *
	 * @var int
	 */
	private const OBJECT_CACHE_TTL = 300;

	/**
	 * Transient cache TTL in seconds (1 hour).
	 *
	 * @var int
	 */
	private const TRANSIENT_TTL = 3600;

	/**
	 * Transient key prefix.
	 *
	 * @var string
	 */
	private const TRANSIENT_PREFIX = 'frumbik_amz_prod_';

	/**
	 * Get a single product from cache.
	 *
	 * Checks the 3 tiers in order: object cache, transient, database.
	 * When a lower tier hits, upper tiers are back-filled.
	 *
	 * @param string $asin        Amazon Standard Identification Number.
	 * @param string $marketplace Marketplace code (e.g. 'US').
	 * @return Product|null Product or null if not cached.
	 */
	public function get( string $asin, string $marketplace ): ?Product {
		$key = $this->cache_key( $asin, $marketplace );

		// Tier 1: WP Object Cache.
		$cached = \wp_cache_get( $key, self::CACHE_GROUP );
		if ( $cached instanceof Product ) {
			return $cached;
		}

		// Tier 2: Transient.
		$transient_key = self::TRANSIENT_PREFIX . $key;
		$transient     = \get_transient( $transient_key );

		if ( false !== $transient && \is_array( $transient ) ) {
			// Decode image_urls if it was json_encoded by to_array().
			if ( isset( $transient['image_urls'] ) && \is_string( $transient['image_urls'] ) ) {
				$decoded_urls = \json_decode( $transient['image_urls'], true );
				$transient['image_urls'] = \is_array( $decoded_urls ) ? $decoded_urls : array();
			}
			$product = new Product( $transient );
			// Back-fill object cache.
			\wp_cache_set( $key, $product, self::CACHE_GROUP, self::OBJECT_CACHE_TTL );
			return $product;
		}

		// Tier 3: Database.
		$product = $this->get_from_db( $asin, $marketplace );

		if ( null !== $product ) {
			// Back-fill upper tiers.
			\wp_cache_set( $key, $product, self::CACHE_GROUP, self::OBJECT_CACHE_TTL );
			\set_transient( $transient_key, $product->to_array(), self::TRANSIENT_TTL );
		}

		return $product;
	}

	/**
	 * Store a product in all cache tiers.
	 *
	 * Uses INSERT ... ON DUPLICATE KEY UPDATE for atomic upsert to the
	 * database tier. The UNIQUE KEY on (asin, marketplace) prevents duplicates.
	 *
	 * @param Product $product Product to cache.
	 * @return int Database row ID (existing or newly inserted).
	 */
	public function set( Product $product ): int {
		$key           = $this->cache_key( $product->asin, $product->marketplace );
		$transient_key = self::TRANSIENT_PREFIX . $key;

		// C2: Upsert to DB FIRST to get the real row ID before caching.
		$real_id = $this->upsert_to_db( $product );

		// Note: Product::$id is readonly — we do NOT mutate it after construction.
		// Cached Products in tiers 1 & 2 may have id=0, but all downstream
		// lookups use ASIN+marketplace, and mark_displayed() calls already
		// guard with `0 !== $product->id`.

		$data = $product->to_array();

		// Tier 1: Object cache (now has correct ID).
		\wp_cache_set( $key, $product, self::CACHE_GROUP, self::OBJECT_CACHE_TTL );

		// Tier 2: Transient (now has correct ID).
		\set_transient( $transient_key, $data, self::TRANSIENT_TTL );

		return $real_id;
	}

	/**
	 * Ensure a stub row exists for an ASIN so it is visible in admin and
	 * enrichable later (cron refresh, bulk enrich, or manual editing).
	 *
	 * Unlike set(), this never stamps last_api_fetch — the row stays a
	 * "stub" (title = ASIN, last_api_fetch NULL), so the Stub badge, the
	 * stubs filter, and get_stale() enrichment treat it exactly like a
	 * Bulk Import stub. Soft-deleted rows (is_active = 0) are deliberately
	 * NOT reactivated: a frontend render must never resurrect a product an
	 * admin deleted.
	 *
	 * @param string $asin          Validated ASIN.
	 * @param string $marketplace   Marketplace code (e.g. 'US').
	 * @param string $affiliate_url Direct Amazon product URL.
	 * @param string $partner_tag   Partner tag used in the URL.
	 * @return int Row ID (existing or newly inserted), 0 on failure.
	 */
	public function ensure_stub( string $asin, string $marketplace, string $affiliate_url = '', string $partner_tag = '' ): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$now   = \gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Auto-creating placeholder product row for a rendered shortcode.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO %i
					(asin, marketplace, title, affiliate_url, partner_tag, api_source, is_manual, is_active, created_at, updated_at)
				VALUES (%s, %s, %s, %s, %s, %s, %d, %d, %s, %s)",
				$table,
				$asin,
				$marketplace,
				$asin, // Temporary title = ASIN; replaced on first API fetch or manual edit.
				$affiliate_url,
				$partner_tag,
				'manual',
				1,
				1,
				$now,
				$now
			)
		);

		if ( $wpdb->insert_id > 0 ) {
			return (int) $wpdb->insert_id;
		}

		// Duplicate existed (INSERT IGNORE silently skipped) — re-SELECT.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Re-SELECT after INSERT IGNORE for race-condition safety.
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE asin = %s AND marketplace = %s LIMIT 1',
				$table,
				$asin,
				$marketplace
			)
		);

		return $existing_id ? \absint( $existing_id ) : 0;
	}

	/**
	 * Get multiple products from cache in a single batch.
	 *
	 * Fetches from object cache first, then falls back to DB for misses.
	 * Back-fills all tiers for any DB hits.
	 *
	 * @param array  $asins       List of ASINs.
	 * @param string $marketplace Marketplace code.
	 * @return array<string, Product> Products keyed by ASIN.
	 */
	public function get_many( array $asins, string $marketplace ): array {
		$results = array();
		$misses  = array();

		// Try object cache first.
		foreach ( $asins as $asin ) {
			$key    = $this->cache_key( $asin, $marketplace );
			$cached = \wp_cache_get( $key, self::CACHE_GROUP );

			if ( $cached instanceof Product ) {
				$results[ $asin ] = $cached;
			} else {
				$misses[] = $asin;
			}
		}

		// Tier 2: Check transients for object-cache misses.
		if ( ! empty( $misses ) ) {
			$still_missing = array();
			foreach ( $misses as $asin ) {
				$key           = $this->cache_key( $asin, $marketplace );
				$transient_key = self::TRANSIENT_PREFIX . $key;
				$transient     = \get_transient( $transient_key );

				if ( false !== $transient && \is_array( $transient ) ) {
					// Decode image_urls if it was json_encoded by to_array().
					if ( isset( $transient['image_urls'] ) && \is_string( $transient['image_urls'] ) ) {
						$decoded_urls = \json_decode( $transient['image_urls'], true );
						$transient['image_urls'] = \is_array( $decoded_urls ) ? $decoded_urls : array();
					}
					$product = new Product( $transient );
					$results[ $asin ] = $product;
					// Back-fill object cache.
					\wp_cache_set( $key, $product, self::CACHE_GROUP, self::OBJECT_CACHE_TTL );
				} else {
					$still_missing[] = $asin;
				}
			}
			$misses = $still_missing;
		}

		// Tier 3: Fetch remaining from database.
		if ( ! empty( $misses ) ) {
			$db_products = $this->get_many_from_db( $misses, $marketplace );

			foreach ( $db_products as $asin => $product ) {
				$results[ $asin ] = $product;

				// Back-fill upper tiers.
				$key           = $this->cache_key( $asin, $marketplace );
				$transient_key = self::TRANSIENT_PREFIX . $key;

				\wp_cache_set( $key, $product, self::CACHE_GROUP, self::OBJECT_CACHE_TTL );
				\set_transient( $transient_key, $product->to_array(), self::TRANSIENT_TTL );
			}
		}

		return $results;
	}

	/**
	 * Get products that need refreshing (stale data).
	 *
	 * Returns products sorted by priority:
	 * 1. Stubs (never fetched) — enriched first
	 * 2. Recently displayed products (high traffic = high priority)
	 * 3. Products closest to expiry
	 *
	 * Includes both non-manual products AND manual stubs (is_manual=1 with
	 * no API fetch and title=asin, i.e. Zero-API stubs awaiting enrichment).
	 *
	 * @param int $limit Maximum number of products to return.
	 * @return Product[] Array of Product objects needing refresh.
	 */
	public function get_stale( int $limit = 50 ): array {
		global $wpdb;

		$table   = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$ttl     = (int) \get_option( Constants::OPTION_AMAZON_CACHE_TTL, 43200 );
		$results = array();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Stale product query with dynamic TTL, not cacheable.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				WHERE is_active = 1
					AND (
						is_manual = 0
						OR (is_manual = 1 AND last_api_fetch IS NULL AND title = asin)
					)
					AND (
						last_api_fetch IS NULL
						OR last_api_fetch < DATE_SUB(%s, INTERVAL %d SECOND)
					)
				ORDER BY
					last_api_fetch IS NULL DESC,
					last_displayed DESC,
					last_api_fetch ASC
				LIMIT %d",
				$table,
				\gmdate( 'Y-m-d H:i:s' ),
				$ttl,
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
	 * Mark a product as displayed (for refresh prioritization).
	 *
	 * Updates last_displayed timestamp and increments display_count.
	 * Called when a product box is rendered on the frontend.
	 *
	 * @param int $product_id Database product ID.
	 * @return void
	 */
	public function mark_displayed( int $product_id ): void {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Display tracking update, not cacheable.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET last_displayed = %s, display_count = display_count + 1 WHERE id = %d",
				$table,
				\gmdate( 'Y-m-d H:i:s' ),
				$product_id
			)
		);
	}

	/**
	 * Flush all cached product data from all tiers.
	 *
	 * Object cache group is flushed, transients matching our prefix are
	 * deleted, but database records are preserved (they serve as stale fallback).
	 *
	 * @return void
	 */
	public function flush_all(): void {
		// Tier 1: Flush object cache group (WP 6.1+).
		if ( \function_exists( 'wp_cache_flush_group' ) ) {
			\wp_cache_flush_group( self::CACHE_GROUP );
		}

		// Tier 2: Delete all transients with our prefix.
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bulk transient cleanup.
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s",
				$wpdb->options,
				'_transient_' . $wpdb->esc_like( self::TRANSIENT_PREFIX ) . '%',
				'_transient_timeout_' . $wpdb->esc_like( self::TRANSIENT_PREFIX ) . '%'
			)
		);

		// Tier 3: Database is intentionally NOT flushed.
		// Stale DB records serve as fallback when API is unavailable.
	}

	/**
	 * Delete a single product from all cache tiers including database.
	 *
	 * @param string $asin        ASIN to delete.
	 * @param string $marketplace Marketplace code.
	 * @return bool True if the database row was deleted.
	 */
	public function delete( string $asin, string $marketplace ): bool {
		$key           = $this->cache_key( $asin, $marketplace );
		$transient_key = self::TRANSIENT_PREFIX . $key;

		// Tier 1: Object cache.
		\wp_cache_delete( $key, self::CACHE_GROUP );

		// Tier 2: Transient.
		\delete_transient( $transient_key );

		// Tier 3: Database.
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single product deletion.
		$deleted = $wpdb->delete(
			$table,
			array(
				'asin'        => $asin,
				'marketplace' => $marketplace,
			),
			array( '%s', '%s' )
		);

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Get a single product from the database.
	 *
	 * @param string $asin        ASIN.
	 * @param string $marketplace Marketplace code.
	 * @return Product|null Product or null if not found.
	 */
	private function get_from_db( string $asin, string $marketplace ): ?Product {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cache tier lookup, intentionally uncached.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE asin = %s AND marketplace = %s AND is_active = 1 LIMIT 1",
				$table,
				$asin,
				$marketplace
			)
		);

		if ( null === $row ) {
			return null;
		}

		return Product::from_db( $row );
	}

	/**
	 * Get multiple products from the database in a single query.
	 *
	 * @param array  $asins       List of ASINs.
	 * @param string $marketplace Marketplace code.
	 * @return array<string, Product> Products keyed by ASIN.
	 */
	private function get_many_from_db( array $asins, string $marketplace ): array {
		global $wpdb;

		if ( empty( $asins ) ) {
			return array();
		}

		$table       = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$products    = array();
		$placeholder = \implode( ', ', \array_fill( 0, \count( $asins ), '%s' ) );

		// Build args: table name + marketplace + each ASIN.
		$args   = array( $table );
		$args[] = $marketplace;
		foreach ( $asins as $asin ) {
			$args[] = $asin;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch cache tier lookup.
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN clause, count matches array.
			$wpdb->prepare(
				"SELECT * FROM %i WHERE marketplace = %s AND is_active = 1 AND asin IN ($placeholder)",
				...$args
			)
		);

		if ( ! \is_array( $rows ) ) {
			return $products;
		}

		foreach ( $rows as $row ) {
			$product = Product::from_db( $row );
			$products[ $product->asin ] = $product;
		}

		return $products;
	}

	/**
	 * Upsert a product to the database.
	 *
	 * Uses INSERT ... ON DUPLICATE KEY UPDATE on the (asin, marketplace)
	 * unique index for atomic upsert. Returns the row ID.
	 *
	 * @param Product $product Product to upsert.
	 * @return int Row ID (0 on failure).
	 */
	private function upsert_to_db( Product $product ): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$now   = \gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic upsert to product cache table.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (
					asin, marketplace, title, description, brand, category,
					image_url, image_urls, current_price, original_price, currency,
					availability, is_prime, rating, rating_count,
					affiliate_url, partner_tag, api_source,
					last_api_fetch, is_manual, is_active, created_at, updated_at
				) VALUES (
					%s, %s, %s, %s, %s, %s,
					%s, %s, %f, %f, %s,
					%s, %d, %f, %d,
					%s, %s, %s,
					%s, %d, 1, %s, %s
				) ON DUPLICATE KEY UPDATE
					title          = VALUES(title),
					description    = VALUES(description),
					brand          = VALUES(brand),
					category       = VALUES(category),
					image_url      = VALUES(image_url),
					image_urls     = VALUES(image_urls),
					current_price  = VALUES(current_price),
					original_price = VALUES(original_price),
					currency       = VALUES(currency),
					availability   = VALUES(availability),
					is_prime       = VALUES(is_prime),
					rating         = VALUES(rating),
					rating_count   = VALUES(rating_count),
					affiliate_url  = VALUES(affiliate_url),
					partner_tag    = VALUES(partner_tag),
					api_source     = VALUES(api_source),
					last_api_fetch = VALUES(last_api_fetch),
					is_manual      = VALUES(is_manual),
					is_active      = VALUES(is_active),
					updated_at     = VALUES(updated_at)",
				$table,
				$product->asin,
				$product->marketplace,
				$product->title,
				$product->description,
				$product->brand,
				$product->category,
				$product->image_url,
				\wp_json_encode( $product->image_urls ),
				$product->current_price,
				$product->original_price,
				$product->currency,
				$product->availability,
				$product->is_prime ? 1 : 0,
				$product->rating,
				$product->rating_count,
				$product->affiliate_url,
				$product->partner_tag,
				$product->api_source,
				$product->last_api_fetch ?? $now,
				$product->is_manual ? 1 : 0,
				$product->created_at ?? $now,
				$now
			)
		);

		// Return the row ID: insert_id for new rows, query for existing.
		if ( $wpdb->insert_id > 0 ) {
			return (int) $wpdb->insert_id;
		}

		// Row was updated (existing record) — fetch its ID.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetch ID after upsert.
		$id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE asin = %s AND marketplace = %s LIMIT 1",
				$table,
				$product->asin,
				$product->marketplace
			)
		);

		return (int) ( $id ?? 0 );
	}

	/**
	 * Get all products with pagination, filtering, and search.
	 *
	 * @param array $args {
	 *     Optional. Query arguments.
	 *
	 *     @type int    $page        Page number (default 1).
	 *     @type int    $per_page    Products per page (default 20).
	 *     @type string $orderby     Column to sort by (default 'updated_at').
	 *     @type string $order       ASC or DESC (default 'DESC').
	 *     @type string $filter      'all', 'with-data', or 'stubs-only' (default 'all').
	 *     @type string $search      Search term for title/asin/brand.
	 *     @type string $marketplace Marketplace code filter.
	 * }
	 * @return Product[] Array of Product objects.
	 */
	public function get_all( array $args = array() ): array {
		global $wpdb;

		$table    = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$page     = \max( 1, (int) ( $args['page'] ?? 1 ) );
		$per_page = \min( 100, \max( 1, (int) ( $args['per_page'] ?? 20 ) ) );
		$order    = 'ASC' === \strtoupper( $args['order'] ?? 'DESC' ) ? 'ASC' : 'DESC';
		$filter   = $args['filter'] ?? 'all';
		$search   = $args['search'] ?? '';
		$market   = $args['marketplace'] ?? '';

		// Whitelist orderby columns to prevent SQL injection.
		$allowed_orderby = array(
			'id', 'asin', 'title', 'brand', 'current_price', 'rating',
			'rating_count', 'display_count', 'last_api_fetch', 'last_displayed',
			'created_at', 'updated_at', 'marketplace',
		);
		$orderby = \in_array( $args['orderby'] ?? 'updated_at', $allowed_orderby, true )
			? ( $args['orderby'] ?? 'updated_at' )
			: 'updated_at';

		// Build WHERE clauses.
		$where  = 'WHERE is_active = 1';
		$params = array( $table );

		// Filter logic.
		if ( 'with-data' === $filter ) {
			$where .= ' AND title != asin AND current_price > 0';
		} elseif ( 'stubs-only' === $filter ) {
			$where .= ' AND title = asin AND last_api_fetch IS NULL';
		}

		// Marketplace filter.
		if ( '' !== $market ) {
			$where   .= ' AND marketplace = %s';
			$params[] = $market;
		}

		// Search filter.
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where   .= ' AND (title LIKE %s OR asin LIKE %s OR brand LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		$offset   = ( $page - 1 ) * $per_page;
		$params[] = $per_page;
		$params[] = $offset;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Paginated product listing with dynamic filters.
		$rows = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic WHERE clauses.
			$wpdb->prepare(
				"SELECT * FROM %i {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
				...$params
			)
		);

		if ( ! \is_array( $rows ) ) {
			return array();
		}

		$results = array();
		foreach ( $rows as $row ) {
			$results[] = Product::from_db( $row );
		}

		return $results;
	}

	/**
	 * Count products matching the given filters.
	 *
	 * Uses the same WHERE logic as get_all() but returns COUNT(*).
	 *
	 * @param array $args Same args as get_all() (page/per_page ignored).
	 * @return int Total matching products.
	 */
	public function count_all( array $args = array() ): int {
		global $wpdb;

		$table  = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$filter = $args['filter'] ?? 'all';
		$search = $args['search'] ?? '';
		$market = $args['marketplace'] ?? '';

		// Build WHERE clauses.
		$where  = 'WHERE is_active = 1';
		$params = array( $table );

		// Filter logic.
		if ( 'with-data' === $filter ) {
			$where .= ' AND title != asin AND current_price > 0';
		} elseif ( 'stubs-only' === $filter ) {
			$where .= ' AND title = asin AND last_api_fetch IS NULL';
		}

		// Marketplace filter.
		if ( '' !== $market ) {
			$where   .= ' AND marketplace = %s';
			$params[] = $market;
		}

		// Search filter.
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where   .= ' AND (title LIKE %s OR asin LIKE %s OR brand LIKE %s)';
			$params[] = $like;
			$params[] = $like;
			$params[] = $like;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Count query with dynamic filters.
		$count = $wpdb->get_var(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic WHERE clauses.
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i {$where}",
				...$params
			)
		);

		return (int) ( $count ?? 0 );
	}

	/**
	 * Partially update specific fields on an existing product.
	 *
	 * Only whitelisted columns may be updated. After the update, tiers 1 and 2
	 * of the cache are invalidated for this product.
	 *
	 * @param int   $product_id Database product ID.
	 * @param array $fields     Associative array of column => value to update.
	 * @return bool True on successful update.
	 */
	public function update_fields( int $product_id, array $fields ): bool {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// Whitelist of columns that may be updated.
		$allowed = array(
			'title'          => '%s',
			'brand'          => '%s',
			'description'    => '%s',
			'current_price'  => '%f',
			'original_price' => '%f',
			'currency'       => '%s',
			'image_url'      => '%s',
			'rating'         => '%f',
			'rating_count'   => '%d',
			'is_prime'       => '%d',
			'affiliate_url'  => '%s',
			'partner_tag'    => '%s',
			'is_manual'      => '%d',
			'is_active'      => '%d',
		);

		$data   = array();
		$format = array();

		foreach ( $fields as $column => $value ) {
			if ( ! isset( $allowed[ $column ] ) ) {
				continue;
			}
			$data[ $column ]  = $value;
			$format[]         = $allowed[ $column ];
		}

		if ( empty( $data ) ) {
			return false;
		}

		// Always set updated_at on partial updates.
		$data['updated_at'] = \gmdate( 'Y-m-d H:i:s' );
		$format[]           = '%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Partial field update for a single product.
		$updated = $wpdb->update(
			$table,
			$data,
			array( 'id' => $product_id ),
			$format,
			array( '%d' )
		);

		if ( false === $updated ) {
			return false;
		}

		// Fetch asin + marketplace to build cache key for invalidation.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetch identifiers for cache invalidation.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT asin, marketplace FROM %i WHERE id = %d LIMIT 1",
				$table,
				$product_id
			)
		);

		if ( null !== $row ) {
			$this->invalidate( $row->asin, $row->marketplace );
		}

		return true;
	}

	/**
	 * Invalidate cache tiers 1 (object cache) and 2 (transient) for a product.
	 *
	 * Does NOT modify the database tier — the caller is responsible for
	 * ensuring DB data is already current before calling this.
	 *
	 * @param string $asin        ASIN.
	 * @param string $marketplace Marketplace code.
	 * @return void
	 */
	public function invalidate( string $asin, string $marketplace ): void {
		$key           = $this->cache_key( $asin, $marketplace );
		$transient_key = self::TRANSIENT_PREFIX . $key;

		// Tier 1: Object cache.
		\wp_cache_delete( $key, self::CACHE_GROUP );

		// Tier 2: Transient.
		\delete_transient( $transient_key );
	}

	/**
	 * Generate a cache key from ASIN and marketplace.
	 *
	 * @param string $asin        ASIN.
	 * @param string $marketplace Marketplace code.
	 * @return string Cache key.
	 */
	private function cache_key( string $asin, string $marketplace ): string {
		return \strtolower( $marketplace ) . '_' . $asin;
	}
}
