<?php
/**
 * Amazon Product Background Refresher
 *
 * WP-Cron based background refresh of stale product cache data.
 * Runs every 15 minutes, processes up to 30 products per run (3 batches of 10).
 * Records price changes to the price_history table for tracking.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Cache
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Cache;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiClientFactory;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiException;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\RateLimiter;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;

class BackgroundRefresher {

	/**
	 * WP-Cron hook name for the background refresh job.
	 *
	 * @var string
	 */
	public const CRON_HOOK = 'frumbik_amazon_background_refresh';

	/**
	 * Maximum ASINs per API request (Amazon GetItems limit).
	 *
	 * @var int
	 */
	private const BATCH_SIZE = 10;

	/**
	 * Maximum number of API batches per cron run.
	 * Together with BATCH_SIZE: 3 * 10 = 30 products per 15-minute interval.
	 *
	 * @var int
	 */
	private const MAX_BATCHES_PER_RUN = 3;

	/**
	 * Transient key used as a process lock to prevent overlapping runs.
	 *
	 * @var string
	 */
	private const LOCK_KEY = 'frumbik_amazon_refresh_lock';

	/**
	 * Option name for the DB-level lock that survives object cache flushes.
	 *
	 * Stores a timestamp string; checked as a third lock layer so that
	 * a mid-run wp_cache_flush() cannot cause lock theft.
	 *
	 * @var string
	 */
	private const DB_LOCK_OPTION = 'frumbik_amazon_refresh_running';

	/**
	 * Lock timeout in seconds (10 minutes).
	 * Must be shorter than the cron interval (15 min) to allow recovery.
	 *
	 * @var int
	 */
	private const LOCK_TIMEOUT = 600;

	/**
	 * API client factory for creating marketplace-specific clients.
	 *
	 * @var ApiClientFactory
	 */
	private ApiClientFactory $api_factory;

	/**
	 * Product cache for reading stale products and writing refreshed data.
	 *
	 * @var ProductCache
	 */
	private ProductCache $cache;

	/**
	 * Rate limiter to respect Amazon API request intervals.
	 *
	 * @var RateLimiter
	 */
	private RateLimiter $rate_limiter;

	/**
	 * Constructor.
	 *
	 * @param ApiClientFactory $api_factory  API client factory.
	 * @param ProductCache     $cache        Product cache instance.
	 * @param RateLimiter      $rate_limiter Rate limiter instance.
	 */
	public function __construct(
		ApiClientFactory $api_factory,
		ProductCache $cache,
		RateLimiter $rate_limiter
	) {
		$this->api_factory  = $api_factory;
		$this->cache        = $cache;
		$this->rate_limiter = $rate_limiter;
	}

	/**
	 * Register cron schedule and hook the refresh callback.
	 *
	 * Call this during plugin init to wire up the background refresh system.
	 *
	 * @return void
	 */
	public function init(): void {
		\add_filter( 'cron_schedules', array( self::class, 'register_schedule' ) );
		\add_action( self::CRON_HOOK, array( $this, 'process_refresh_queue' ) );
	}

	/**
	 * Register the custom 15-minute cron schedule.
	 *
	 * Static so the schedule definition can be registered without building the
	 * refresher (and its API/cache/rate-limiter dependencies) — see
	 * AmazonProducts::init(), which registers it unconditionally so WP can always
	 * reschedule a pending refresh event without an "invalid_schedule" error.
	 *
	 * @param array $schedules Existing cron schedules.
	 * @return array Modified schedules with our 15-minute interval added.
	 */
	public static function register_schedule( array $schedules ): array {
		if ( ! isset( $schedules['frumbik_every_15_min'] ) ) {
			$schedules['frumbik_every_15_min'] = array(
				'interval' => 900,
				'display'  => \__( 'Every 15 Minutes', 'frumbik-affiliate-hub' ),
			);
		}

		return $schedules;
	}

	/**
	 * Schedule the background refresh cron event.
	 *
	 * Safe to call multiple times — only schedules if not already active.
	 *
	 * @return void
	 */
	public function schedule(): void {
		if ( ! \wp_next_scheduled( self::CRON_HOOK ) ) {
			\wp_schedule_event( time(), 'frumbik_every_15_min', self::CRON_HOOK );
		}
	}

	/**
	 * Remove the scheduled cron event.
	 *
	 * Called during plugin deactivation to clean up.
	 *
	 * @return void
	 */
	public function unschedule(): void {
		\wp_clear_scheduled_hook( self::CRON_HOOK );
	}

	/**
	 * Main cron callback — process stale products in batches.
	 *
	 * Workflow:
	 * 1. Check if background refresh is enabled in settings
	 * 2. Acquire transient-based process lock (prevents overlapping runs)
	 * 3. Fetch stale products from cache, grouped by marketplace
	 * 4. For each marketplace batch, call the API and update cache
	 * 5. Record price changes to price_history table
	 * 6. Update refresh stats
	 * 7. Release lock (always, via finally)
	 *
	 * @return void
	 */
	public function process_refresh_queue(): void {
		// Check if background refresh is enabled.
		$enabled = \get_option( Constants::OPTION_AMAZON_CACHE_REFRESH_CRON, '1' );
		if ( '1' !== $enabled ) {
			return;
		}

		// Acquire process lock to prevent overlapping runs.
		$lock_acquired = $this->acquire_lock();
		if ( ! $lock_acquired ) {
			$this->log( 'Background refresh skipped: another process is running.' );
			return;
		}

		// Skip refresh when running in Zero-API mode — there is no real API to call.
		// Running get_items() on ZeroApiProvider returns empty results and
		// mark_fetch_attempted() would poison stubs, preventing future enrichment
		// if the user later switches to a real API mode.
		$preflight_client = ApiClientFactory::create();
		if ( null === $preflight_client || 'zero' === $preflight_client->get_type() ) {
			$this->log( 'Background refresh skipped: Zero-API mode or no API client available.' );
			$this->release_lock();
			return;
		}

		try {
			$max_products = self::BATCH_SIZE * self::MAX_BATCHES_PER_RUN;
			$stale        = $this->cache->get_stale( $max_products );

			if ( empty( $stale ) ) {
				$this->log( 'Background refresh: no stale products found.' );
				return;
			}

			// Group stale products by marketplace.
			$by_marketplace = array();
			foreach ( $stale as $product ) {
				$by_marketplace[ $product->marketplace ][] = $product;
			}

			$total_refreshed = 0;
			$total_errors    = 0;
			$batches_used    = 0;

			foreach ( $by_marketplace as $marketplace => $products ) {
				if ( $batches_used >= self::MAX_BATCHES_PER_RUN ) {
					break;
				}

				// Create API client once per marketplace (not per batch).
				$client = ApiClientFactory::create();
				if ( null === $client ) {
					$this->log( 'Background refresh: no API client available.' );
					break; // No point continuing without API.
				}

				// Build a lookup of old products by ASIN for price comparison.
				$old_by_asin = array();
				$all_asins   = array();
				foreach ( $products as $product ) {
					$old_by_asin[ $product->asin ] = $product;
					$all_asins[] = $product->asin;
				}

				// Chunk ASINs into BATCH_SIZE groups.
				$chunks = \array_chunk( $all_asins, self::BATCH_SIZE );

				foreach ( $chunks as $chunk ) {
					if ( $batches_used >= self::MAX_BATCHES_PER_RUN ) {
						break;
					}

					++$batches_used;

					try {
						// Note: rate limiting is handled internally by the API client's request() method.

						$refreshed = $client->get_items( $chunk, $marketplace );

						foreach ( $refreshed as $asin => $new_product ) {
							// Compare price and record change if different.
							if ( isset( $old_by_asin[ $asin ] ) ) {
								$this->record_price_change( $old_by_asin[ $asin ], $new_product );
							}

							// Update all cache tiers.
							$this->cache->set( $new_product );
							++$total_refreshed;
						}

						// Mark stubs that API returned nothing for (discontinued/invalid ASINs).
						// This prevents infinite retry — they'll only be re-attempted after TTL expires.
						$returned_asins = \array_keys( $refreshed );
						$missing_asins  = \array_diff( $chunk, $returned_asins );

						foreach ( $missing_asins as $missing_asin ) {
							if ( isset( $old_by_asin[ $missing_asin ] ) && 0 !== $old_by_asin[ $missing_asin ]->id ) {
								$this->mark_fetch_attempted( $old_by_asin[ $missing_asin ]->id );
							}
						}
					} catch ( ApiException $e ) {
						++$total_errors;
						$safe_message = \wp_strip_all_tags( \substr( $e->getMessage(), 0, 200 ) );
						$this->log(
							\sprintf(
								'Background refresh API error for marketplace %s: [%d] %s',
								$marketplace,
								$e->get_http_status(),
								$safe_message
							)
						);

						// If rate-limited (429), stop processing to avoid further 429s.
						if ( 429 === $e->get_http_status() ) {
							$this->log( 'Rate limit hit — stopping background refresh early.' );
							break 2;
						}
					}
				}
			}

			// Update stats.
			\update_option( 'frumbik_amazon_last_refresh', \gmdate( 'Y-m-d H:i:s' ), false );
			$this->increment_refreshed_count( $total_refreshed );

			$this->log(
				\sprintf(
					'Background refresh complete: %d refreshed, %d errors, %d batches.',
					$total_refreshed,
					$total_errors,
					$batches_used
				)
			);
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Record a price change to the price_history table.
	 *
	 * Only inserts a row when the current_price has actually changed,
	 * preventing duplicate entries from identical refreshes.
	 *
	 * @param Product $old Old product data (from cache).
	 * @param Product $new New product data (from API).
	 * @return void
	 */
	private function record_price_change( Product $old, Product $new ): void {
		// Only record when price actually changed — float comparison with epsilon.
		if ( \abs( $old->current_price - $new->current_price ) < 0.005 ) {
			return;
		}

		// Need a valid product_id to record against.
		$product_id = $old->id;
		if ( 0 === $product_id ) {
			return;
		}

		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRICE_HISTORY;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Price history insert, not cacheable.
		$wpdb->insert(
			$table,
			array(
				'product_id'   => $product_id,
				'price'        => $new->current_price,
				'currency'     => $new->currency,
				'availability' => $new->availability,
				'recorded_at'  => \gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%d', '%f', '%s', '%s', '%s' )
		);

		/**
		 * Fires after a product price change was recorded (2.5.0).
		 *
		 * Runs inside the background refresh cron — listeners may do slow
		 * work (e-mail) but must never throw.
		 *
		 * @since 2.5.0
		 *
		 * @param int     $product_id Database product ID.
		 * @param Product $old        Product state before the refresh.
		 * @param Product $new        Product state after the refresh.
		 */
		\do_action( 'frumbik_amazon_price_changed', $product_id, $old, $new );
	}

	/**
	 * Mark a product's last_api_fetch timestamp without changing other fields.
	 *
	 * Used for stubs where the API returned no data (discontinued/invalid ASINs).
	 * Prevents infinite retry by setting the fetch timestamp; the product will
	 * only be re-attempted after the cache TTL expires.
	 *
	 * @param int $product_id Database product ID.
	 * @return void
	 */
	private function mark_fetch_attempted( int $product_id ): void {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$now   = \gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Mark fetch attempt for stub products.
		$wpdb->query(
			$wpdb->prepare(
				"UPDATE %i SET last_api_fetch = %s, updated_at = %s WHERE id = %d",
				$table,
				$now,
				$now,
				$product_id
			)
		);
	}

	/**
	 * Get background refresh statistics.
	 *
	 * Returns last refresh time, today's counts, queue size, and error count.
	 *
	 * @return array{
	 *     last_refresh: string|null,
	 *     refreshed_today: int,
	 *     queue_size: int,
	 *     errors_today: int
	 * }
	 */
	public function get_stats(): array {
		global $wpdb;

		$products_table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$api_log_table  = $wpdb->prefix . Constants::TABLE_AMAZON_API_LOG;
		$today_start    = \gmdate( 'Y-m-d' ) . ' 00:00:00';
		$ttl            = (int) \get_option( Constants::OPTION_AMAZON_CACHE_TTL, 43200 );

		// Products refreshed today.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Stats query, not cacheable.
		$refreshed_today = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE last_api_fetch >= %s",
				$products_table,
				$today_start
			)
		);

		// Queue size: active products that are stale or never fetched.
		// Includes non-manual products + manual stubs awaiting enrichment.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Stats query, not cacheable.
		$queue_size = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i
				WHERE is_active = 1
					AND (
						is_manual = 0
						OR (is_manual = 1 AND last_api_fetch IS NULL AND title = asin)
					)
					AND (
						last_api_fetch IS NULL
						OR last_api_fetch < DATE_SUB(%s, INTERVAL %d SECOND)
					)",
				$products_table,
				\gmdate( 'Y-m-d H:i:s' ),
				$ttl
			)
		);

		// API errors today.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Stats query, not cacheable.
		$errors_today = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE created_at >= %s AND response_code != 200",
				$api_log_table,
				$today_start
			)
		);

		return array(
			'last_refresh'   => \get_option( 'frumbik_amazon_last_refresh', null ),
			'refreshed_today' => $refreshed_today,
			'queue_size'      => $queue_size,
			'errors_today'    => $errors_today,
		);
	}

	/**
	 * Acquire a process lock using three layers:
	 *
	 * 1. DB option (survives object-cache flushes) — checked first.
	 * 2. wp_cache_add (atomic, in-memory).
	 * 3. Transient (persistent fallback when no external object cache).
	 *
	 * If the DB option indicates a process is still within the LOCK_TIMEOUT
	 * window, the lock is refused even when cache/transient layers were flushed.
	 *
	 * @return bool True if lock was acquired.
	 */
	private function acquire_lock(): bool {
		// Layer 1: DB option — survives cache flushes.
		$db_running = \get_option( self::DB_LOCK_OPTION, '' );
		if ( '' !== $db_running ) {
			$elapsed = time() - (int) \strtotime( $db_running );
			if ( $elapsed >= 0 && $elapsed < self::LOCK_TIMEOUT ) {
				// Another process is still within the lock window.
				return false;
			}
			// Lock has expired — safe to re-acquire below.
		}

		// Layer 2: Atomic cache lock.
		$lock_value = \gmdate( 'Y-m-d H:i:s' ) . '_' . \wp_rand();
		$added      = \wp_cache_add( self::LOCK_KEY, $lock_value, '', self::LOCK_TIMEOUT );

		if ( $added ) {
			// Layer 3: Persistent transient fallback.
			\set_transient( self::LOCK_KEY, $lock_value, self::LOCK_TIMEOUT );
			// Set DB lock option (autoload = false to avoid every page load).
			\update_option( self::DB_LOCK_OPTION, \gmdate( 'Y-m-d H:i:s' ), false );
			return true;
		}

		// Cache add failed — check persistent transient in case object cache was flushed.
		$existing = \get_transient( self::LOCK_KEY );
		if ( false !== $existing ) {
			return false;
		}

		// Transient is gone but object cache had a stale entry — re-acquire.
		\set_transient( self::LOCK_KEY, $lock_value, self::LOCK_TIMEOUT );
		\wp_cache_set( self::LOCK_KEY, $lock_value, '', self::LOCK_TIMEOUT );
		\update_option( self::DB_LOCK_OPTION, \gmdate( 'Y-m-d H:i:s' ), false );
		return true;
	}

	/**
	 * Release the process lock across all three layers.
	 *
	 * @return void
	 */
	private function release_lock(): void {
		\wp_cache_delete( self::LOCK_KEY );
		\delete_transient( self::LOCK_KEY );
		\delete_option( self::DB_LOCK_OPTION );
	}

	/**
	 * Increment today's refreshed product counter.
	 *
	 * Uses a daily-keyed option that auto-resets each day.
	 *
	 * @param int $count Number of products refreshed in this run.
	 * @return void
	 */
	private function increment_refreshed_count( int $count ): void {
		$date_key = 'frumbik_amazon_refreshed_' . \gmdate( 'Y-m-d' );
		$current  = (int) \get_option( $date_key, 0 );
		\update_option( $date_key, $current + $count, false );

		// Clean up yesterday's counter.
		$yesterday_key = 'frumbik_amazon_refreshed_' . \gmdate( 'Y-m-d', strtotime( '-1 day' ) );
		\delete_option( $yesterday_key );
	}

	/**
	 * Log a debug message if debug logging is enabled.
	 *
	 * @param string $message Log message.
	 * @return void
	 */
	private function log( string $message ): void {
		$debug = \get_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, '0' );
		if ( '1' !== $debug ) {
			return;
		}

		if ( \defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging behind option flag.
			\error_log( '[Affiliate Hub - Amazon Refresh] ' . $message );
		}
	}
}
