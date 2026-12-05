<?php
namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Click Count Cache - Unified caching system for click statistics
 *
 * This class implements Option 3: Cached Aggregation System
 * - Provides fast access to click counts through wp_cache
 * - Automatically warms cache for frequently accessed links
 * - Falls back to database aggregation when cache misses
 * - Maintains backward compatibility with existing meta fields
 *
 * @package Frumbik\AffiliateHub\Core
 * @since 1.0.0
 */
class ClickCountCache {

	/**
	 * Cache group for click counts
	 */
	const CACHE_GROUP = 'frumbik_clicks';

	/**
	 * Cache TTL in seconds (5 minutes)
	 */
	const CACHE_TTL = 300;

	/**
	 * Prefix for cache keys
	 */
	const CACHE_PREFIX = 'click_count_';

	/**
	 * Prefix for unique click cache keys
	 */
	const UNIQUE_CACHE_PREFIX = 'unique_clicks_';

	/**
	 * Prefix for last clicked cache keys
	 */
	const LAST_CLICKED_PREFIX = 'last_clicked_';

	/**
	 * Cache key for top links
	 */
	const TOP_LINKS_CACHE_KEY = 'top_performing_links';

	/**
	 * Database instance
	 *
	 * @var \wpdb
	 */
	private $wpdb;

	/**
	 * Click counts table name
	 *
	 * @var string
	 */
	private $table_name;

	/**
	 * Cached result of table existence check (null = not checked yet)
	 *
	 * @var bool|null
	 */
	private $table_exists = null;

	/**
	 * Constructor
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb       = $wpdb;
		$this->table_name = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
	}

	/**
	 * Check if the clicks table exists (cached per request)
	 *
	 * @return bool
	 */
	private function check_table_exists() {
		if ( null === $this->table_exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Table existence check, cached in property; prepare() used correctly.
			$this->table_exists = ( $this->wpdb->get_var( $this->wpdb->prepare( "SHOW TABLES LIKE %s", $this->table_name ) ) === $this->table_name );
		}
		return $this->table_exists;
	}

	/**
	 * Get click count for a link
	 *
	 * @param int  $link_id Link ID.
	 * @param bool $force_refresh Force cache refresh.
	 * @return int Click count
	 */
	public function get_click_count( $link_id, $force_refresh = false ) {
		$cache_key = self::CACHE_PREFIX . $link_id;

		if ( ! $force_refresh ) {
			$cached = \wp_cache_get( $cache_key, self::CACHE_GROUP );
			if ( false !== $cached ) {
				return (int) $cached;
			}
		}

		// Get from database.
		$count = $this->get_click_count_from_db( $link_id );

		// Cache the result.
		\wp_cache_set( $cache_key, $count, self::CACHE_GROUP, self::CACHE_TTL );

		// Update meta field for backward compatibility.
		$this->update_meta_field( $link_id, Constants::META_CLICK_COUNT, $count );

		return $count;
	}

	/**
	 * Get unique click count for a link
	 *
	 * @param int  $link_id Link ID.
	 * @param bool $force_refresh Force cache refresh.
	 * @return int Unique click count
	 */
	public function get_unique_clicks( $link_id, $force_refresh = false ) {
		$cache_key = self::UNIQUE_CACHE_PREFIX . $link_id;

		if ( ! $force_refresh ) {
			$cached = \wp_cache_get( $cache_key, self::CACHE_GROUP );
			if ( false !== $cached ) {
				return (int) $cached;
			}
		}

		// Get from database
		$count = $this->get_unique_clicks_from_db( $link_id );

		// Cache the result
		\wp_cache_set( $cache_key, $count, self::CACHE_GROUP, self::CACHE_TTL );

		return $count;
	}

	/**
	 * Get last clicked time for a link
	 *
	 * @param int  $link_id Link ID.
	 * @param bool $force_refresh Force cache refresh.
	 * @return string|null Last clicked time or null
	 */
	public function get_last_clicked( $link_id, $force_refresh = false ) {
		$cache_key = self::LAST_CLICKED_PREFIX . $link_id;

		if ( ! $force_refresh ) {
			$cached = \wp_cache_get( $cache_key, self::CACHE_GROUP );
			if ( false !== $cached ) {
				return 'none' === $cached ? null : $cached;
			}
		}

		// Get from database
		$last_clicked = $this->get_last_clicked_from_db( $link_id );

		// Cache the result (use 'none' for null values)
		$cache_value = $last_clicked ?: 'none';
		\wp_cache_set( $cache_key, $cache_value, self::CACHE_GROUP, self::CACHE_TTL );

		// Update meta field for backward compatibility
		if ( $last_clicked ) {
			$this->update_meta_field( $link_id, Constants::META_LAST_CLICKED, $last_clicked );
		}

		return $last_clicked;
	}

	/**
	 * Get multiple link statistics at once (optimized for bulk operations)
	 *
	 * @param array $link_ids Array of link IDs.
	 * @return array Associative array with link statistics
	 */
	public function get_bulk_stats( $link_ids ) {
		if ( empty( $link_ids ) ) {
			return array();
		}

		$stats        = array();
		$uncached_ids = array();

		// Check cache for each link
		foreach ( $link_ids as $link_id ) {
			$click_cache_key  = self::CACHE_PREFIX . $link_id;
			$unique_cache_key = self::UNIQUE_CACHE_PREFIX . $link_id;
			$last_cache_key   = self::LAST_CLICKED_PREFIX . $link_id;

			$cached_clicks = \wp_cache_get( $click_cache_key, self::CACHE_GROUP );
			$cached_unique = \wp_cache_get( $unique_cache_key, self::CACHE_GROUP );
			$cached_last   = \wp_cache_get( $last_cache_key, self::CACHE_GROUP );

			if ( false !== $cached_clicks && false !== $cached_unique && false !== $cached_last ) {
				$stats[ $link_id ] = array(
					'total_clicks'  => (int) $cached_clicks,
					'unique_clicks' => (int) $cached_unique,
					'last_clicked'  => 'none' === $cached_last ? null : $cached_last,
				);
			} else {
				$uncached_ids[] = $link_id;
			}
		}

		// Get uncached data from database in bulk.
		if ( ! empty( $uncached_ids ) ) {
			$db_stats = $this->get_bulk_stats_from_db( $uncached_ids );

			foreach ( $db_stats as $link_id => $data ) {
				$stats[ $link_id ] = $data;

				// Cache the results
				\wp_cache_set( self::CACHE_PREFIX . $link_id, $data['total_clicks'], self::CACHE_GROUP, self::CACHE_TTL );
				\wp_cache_set( self::UNIQUE_CACHE_PREFIX . $link_id, $data['unique_clicks'], self::CACHE_GROUP, self::CACHE_TTL );
				\wp_cache_set( self::LAST_CLICKED_PREFIX . $link_id, $data['last_clicked'] ?: 'none', self::CACHE_GROUP, self::CACHE_TTL );

				// Update meta fields for backward compatibility
				$this->update_meta_field( $link_id, Constants::META_CLICK_COUNT, $data['total_clicks'] );
				if ( $data['last_clicked'] ) {
					$this->update_meta_field( $link_id, Constants::META_LAST_CLICKED, $data['last_clicked'] );
				}
			}
		}

		return $stats;
	}

	/**
	 * Invalidate cache for a specific link
	 *
	 * @param int $link_id Link ID
	 */
	public function invalidate_link_cache( $link_id ) {
		\wp_cache_delete( self::CACHE_PREFIX . $link_id, self::CACHE_GROUP );
		\wp_cache_delete( self::UNIQUE_CACHE_PREFIX . $link_id, self::CACHE_GROUP );
		\wp_cache_delete( self::LAST_CLICKED_PREFIX . $link_id, self::CACHE_GROUP );

		// Also invalidate top links cache
		\wp_cache_delete( self::TOP_LINKS_CACHE_KEY, self::CACHE_GROUP );
	}

	/**
	 * Warm cache for top performing links
	 *
	 * @param int $limit Number of top links to warm
	 */
	public function warm_top_links_cache( $limit = 50 ) {
		// Get top performing links from database
		$top_links = $this->get_top_links_from_db( $limit );

		if ( ! empty( $top_links ) ) {
			$link_ids = array_column( $top_links, 'link_id' );
			$this->get_bulk_stats( $link_ids ); // This will cache them

			// Cache the top links list itself
			\wp_cache_set( self::TOP_LINKS_CACHE_KEY, $top_links, self::CACHE_GROUP, self::CACHE_TTL );
		}
	}

	/**
	 * Get top performing links (cached)
	 *
	 * @param int $limit Number of links to return
	 * @return array Top performing links
	 */
	public function get_top_links( $limit = 10 ) {
		$cached = \wp_cache_get( self::TOP_LINKS_CACHE_KEY, self::CACHE_GROUP );

		if ( $cached !== false ) {
			return array_slice( $cached, 0, $limit );
		}

		// Warm cache and return
		$this->warm_top_links_cache( 50 );
		$cached = \wp_cache_get( self::TOP_LINKS_CACHE_KEY, self::CACHE_GROUP );

		return $cached ? array_slice( $cached, 0, $limit ) : array();
	}

	/**
	 * Update click count after new click (called by EnhancedClickTracker)
	 *
	 * @param int    $link_id Link ID
	 * @param string $ip_address IP address for unique count
	 * @param string $click_time Click timestamp
	 */
	public function update_click_count( $link_id, $ip_address, $click_time ) {
		// Invalidate cache first
		$this->invalidate_link_cache( $link_id );

		// Refresh cache immediately with new data
		$this->get_click_count( $link_id, true );
		$this->get_unique_clicks( $link_id, true );
		$this->get_last_clicked( $link_id, true );
	}

	/**
	 * SQL fragment excluding bot clicks from all counters.
	 *
	 * The is_bot column exists from DB schema 2.6.0 — the guard keeps
	 * pre-migration requests from producing SQL errors (which would write a
	 * zero count into the link meta).
	 *
	 * @return string ' AND is_bot = 0' or ''.
	 */
	private function bot_where() {
		static $sql = null;
		if ( null === $sql ) {
			// Marker is written only after the is_bot column exists.
			$sql = \get_option( 'frumbik_migration_260_done' )
				? ' AND is_bot = 0'
				: '';
		}
		return $sql;
	}

	/**
	 * Get click count from database
	 *
	 * @param int $link_id Link ID
	 * @return int Click count
	 */
	private function get_click_count_from_db( $link_id ) {
		if ( ! $this->check_table_exists() ) {
			return 0;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$count = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE link_id = %d" . $this->bot_where(),
				$this->table_name,
				$link_id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return (int) $count;
	}

	/**
	 * Get unique click count from database
	 *
	 * @param int $link_id Link ID
	 * @return int Unique click count
	 */
	private function get_unique_clicks_from_db( $link_id ) {
		if ( ! $this->check_table_exists() ) {
			return 0;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$count = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COUNT(DISTINCT ip_address) FROM %i WHERE link_id = %d" . $this->bot_where(),
				$this->table_name,
				$link_id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return (int) $count;
	}

	/**
	 * Get last clicked time from database
	 *
	 * @param int $link_id Link ID
	 * @return string|null Last clicked time
	 */
	private function get_last_clicked_from_db( $link_id ) {
		if ( ! $this->check_table_exists() ) {
			return null;
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$last_clicked = $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT clicked_at FROM %i WHERE link_id = %d" . $this->bot_where() . " ORDER BY clicked_at DESC LIMIT 1",
				$this->table_name,
				$link_id
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return $last_clicked;
	}

	/**
	 * Get bulk statistics from database
	 *
	 * @param array $link_ids Array of link IDs
	 * @return array Statistics for each link
	 */
	private function get_bulk_stats_from_db( $link_ids ) {
		if ( empty( $link_ids ) ) {
			return array();
		}

		if ( ! $this->check_table_exists() ) {
			$stats = array();
			foreach ( $link_ids as $link_id ) {
				$stats[ $link_id ] = array(
					'total_clicks'  => 0,
					'unique_clicks' => 0,
					'last_clicked'  => null,
				);
			}
			return $stats;
		}

		$placeholders = implode( ',', array_fill( 0, count( $link_ids ), '%d' ) );

		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- Placeholders dynamically generated from array input; prepare() used correctly with %i and %d.

		// Get total clicks and last clicked
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$results = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT
                link_id,
                COUNT(*) as total_clicks,
                MAX(clicked_at) as last_clicked
             FROM %i
             WHERE link_id IN ($placeholders)" . $this->bot_where() . "
             GROUP BY link_id",
				$this->table_name,
				...$link_ids
			),
			'ARRAY_A'
		);

		// Get unique clicks
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$unique_results = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT
                link_id,
                COUNT(DISTINCT ip_address) as unique_clicks
             FROM %i
             WHERE link_id IN ($placeholders)" . $this->bot_where() . "
             GROUP BY link_id",
				$this->table_name,
				...$link_ids
			),
			'ARRAY_A'
		);

		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared

		// Combine results
		$stats = array();

		// Initialize all links with zero stats
		foreach ( $link_ids as $link_id ) {
			$stats[ $link_id ] = array(
				'total_clicks'  => 0,
				'unique_clicks' => 0,
				'last_clicked'  => null,
			);
		}

		// Update with actual data
		foreach ( $results as $row ) {
			$stats[ $row['link_id'] ]['total_clicks'] = (int) $row['total_clicks'];
			$stats[ $row['link_id'] ]['last_clicked'] = $row['last_clicked'];
		}

		foreach ( $unique_results as $row ) {
			$stats[ $row['link_id'] ]['unique_clicks'] = (int) $row['unique_clicks'];
		}

		return $stats;
	}

	/**
	 * Get top performing links from database
	 *
	 * @param int $limit Number of links to return
	 * @return array Top performing links
	 */
	private function get_top_links_from_db( $limit = 50 ) {
		if ( ! $this->check_table_exists() ) {
			return array();
		}

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
		$results = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT
                link_id,
                COUNT(*) as total_clicks,
                COUNT(DISTINCT ip_address) as unique_clicks,
                MAX(clicked_at) as last_clicked
             FROM %i
             WHERE 1=1" . $this->bot_where() . "
             GROUP BY link_id
             ORDER BY total_clicks DESC
             LIMIT %d",
				$this->table_name,
				$limit
			),
			'ARRAY_A'
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

		return $results ?: array();
	}

	/**
	 * Update meta field for backward compatibility
	 *
	 * @param int    $link_id Link ID
	 * @param string $meta_key Meta key
	 * @param mixed  $meta_value Meta value
	 */
	private function update_meta_field( $link_id, $meta_key, $meta_value ) {
		\update_post_meta( $link_id, $meta_key, $meta_value );
	}

	/**
	 * Flush all click count caches
	 */
	public function flush_all_cache() {
		// WordPress doesn't have wp_cache_flush_group, so we'll use a different approach
		// We'll track cache keys and delete them individually
		\wp_cache_delete( self::TOP_LINKS_CACHE_KEY, self::CACHE_GROUP );

		// For individual link caches, we'll rely on TTL expiration
		// or manual invalidation when links are updated
	}

	/**
	 * Get cache statistics
	 *
	 * @return array Cache statistics
	 */
	public function get_cache_stats() {
		$stats = array(
			'cache_group'      => self::CACHE_GROUP,
			'cache_ttl'        => self::CACHE_TTL,
			'top_links_cached' => \wp_cache_get( self::TOP_LINKS_CACHE_KEY, self::CACHE_GROUP ) !== false,
		);

		return $stats;
	}
}
