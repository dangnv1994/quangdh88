<?php
/**
 * Amazon Products Database Schema
 *
 * Creates, upgrades, and maintains the 7 Amazon module tables.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts;

use Frumbik\AffiliateHub\Core\Constants;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles all database operations for the Amazon Products module.
 */
class DB {

	/**
	 * All Amazon table constants in creation order.
	 *
	 * @var string[]
	 */
	private static array $table_constants = [
		'TABLE_AMAZON_PRODUCTS',
		'TABLE_AMAZON_PRICE_HISTORY',
		'TABLE_AMAZON_COMPARISONS',
		'TABLE_AMAZON_COMPARISON_ITEMS',
		'TABLE_AMAZON_POST_PRODUCTS',
		'TABLE_AMAZON_API_LOG',
		'TABLE_AMAZON_CLICKS',
	];

	/**
	 * Schema version — bump this when the CREATE TABLE DDL changes.
	 *
	 * @var string
	 */
	private const SCHEMA_VERSION = '1.2.0';

	/**
	 * Lightweight schema check — only runs dbDelta when schema version changes.
	 *
	 * Call this on admin_init to auto-heal without running heavy DDL on every request.
	 *
	 * @return void
	 */
	public static function ensure_schema(): void {
		$option_key      = 'frumbik_amazon_schema_version';
		$current_version = \get_option( $option_key, '' );

		if ( self::SCHEMA_VERSION === $current_version ) {
			return;
		}

		self::create_tables();
		\update_option( $option_key, self::SCHEMA_VERSION, false );
	}

	/**
	 * Create all 7 Amazon module tables via dbDelta.
	 *
	 * Safe to call multiple times — dbDelta only applies differences.
	 *
	 * @return void
	 */
	public static function create_tables(): void {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset_collate = $wpdb->get_charset_collate();

		/*
		 * 1. Amazon Products — core product cache
		 */
		$t_products = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		// Reserved for future use: data_json column stores raw API response.
		// Do not remove — dbDelta cannot drop columns.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
		$sql_products = "CREATE TABLE $t_products (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			asin varchar(10) NOT NULL,
			marketplace varchar(30) NOT NULL DEFAULT 'US',
			title text NOT NULL,
			description longtext,
			image_url text,
			image_urls longtext,
			current_price decimal(10,2) DEFAULT NULL,
			currency varchar(3) DEFAULT 'USD',
			original_price decimal(10,2) DEFAULT NULL,
			availability varchar(50) DEFAULT 'Unknown',
			rating decimal(2,1) DEFAULT NULL,
			rating_count int DEFAULT 0,
			is_prime tinyint(1) DEFAULT 0,
			category varchar(255) DEFAULT '',
			brand varchar(255) DEFAULT '',
			affiliate_url text,
			partner_tag varchar(100) DEFAULT '',
			api_source varchar(20) NOT NULL DEFAULT 'manual',
			last_api_fetch datetime DEFAULT NULL,
			is_manual tinyint(1) DEFAULT 0,
			data_json longtext,
			is_active tinyint(1) DEFAULT 1,
			display_count int NOT NULL DEFAULT 0,
			last_displayed datetime DEFAULT NULL,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY idx_asin_marketplace (asin, marketplace),
			KEY idx_active_updated (is_active, updated_at),
			KEY idx_api_fetch (last_api_fetch),
			KEY idx_category (category(100)),
			KEY idx_last_displayed (last_displayed)
		) $charset_collate;";

		/*
		 * 2. Amazon Price History — 90-day retention
		 */
		$t_price = $wpdb->prefix . Constants::TABLE_AMAZON_PRICE_HISTORY;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
		$sql_price = "CREATE TABLE $t_price (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			product_id bigint(20) NOT NULL,
			price decimal(10,2) NOT NULL,
			currency varchar(3) DEFAULT 'USD',
			availability varchar(50) DEFAULT 'Unknown',
			recorded_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_product_recorded (product_id, recorded_at),
			KEY idx_recorded_at (recorded_at)
		) $charset_collate;";

		/*
		 * 3. Amazon Comparisons — saved comparison tables
		 */
		$t_comparisons = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
		$sql_comparisons = "CREATE TABLE $t_comparisons (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			title varchar(255) NOT NULL,
			slug varchar(255) NOT NULL,
			description text,
			layout varchar(20) DEFAULT 'table',
			fields_json longtext,
			created_by bigint(20) NOT NULL DEFAULT 0,
			is_active tinyint(1) DEFAULT 1,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY idx_slug (slug(191)),
			KEY idx_active (is_active)
		) $charset_collate;";

		/*
		 * 4. Amazon Comparison Items — products in a comparison
		 */
		$t_items = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
		$sql_items = "CREATE TABLE $t_items (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			comparison_id bigint(20) NOT NULL,
			product_id bigint(20) NOT NULL,
			sort_order int NOT NULL DEFAULT 0,
			badge varchar(50) DEFAULT '',
			custom_note text,
			is_highlighted tinyint(1) DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_comparison_sort (comparison_id, sort_order),
			KEY idx_product (product_id)
		) $charset_collate;";

		/*
		 * 5. Amazon Post-Products — M:N link between posts and products
		 */
		$t_post_products = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
		$sql_post_products = "CREATE TABLE $t_post_products (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			post_id bigint(20) NOT NULL,
			product_id bigint(20) NOT NULL,
			display_type varchar(30) DEFAULT 'product-box',
			sort_order int NOT NULL DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			UNIQUE KEY idx_post_product (post_id, product_id),
			KEY idx_product (product_id)
		) $charset_collate;";

		/*
		 * 6. Amazon API Log — 30-day retention
		 */
		$t_api_log = $wpdb->prefix . Constants::TABLE_AMAZON_API_LOG;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
		$sql_api_log = "CREATE TABLE $t_api_log (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			api_source varchar(20) NOT NULL,
			endpoint varchar(100) NOT NULL,
			marketplace varchar(30) DEFAULT 'US',
			request_params text,
			response_code int DEFAULT 0,
			response_message varchar(255) DEFAULT '',
			items_returned int DEFAULT 0,
			duration_ms int DEFAULT 0,
			created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_source_date (api_source, created_at),
			KEY idx_response (response_code, created_at),
			KEY idx_created_at (created_at)
		) $charset_collate;";

		/*
		 * 7. Amazon Clicks — 90-day retention, TOS-compliant tracking
		 */
		$t_clicks = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
		$sql_clicks = "CREATE TABLE $t_clicks (
			id bigint(20) NOT NULL AUTO_INCREMENT,
			product_id bigint(20) NOT NULL,
			post_id bigint(20) DEFAULT 0,
			asin varchar(10) NOT NULL,
			marketplace varchar(30) DEFAULT 'US',
			display_type varchar(30) DEFAULT 'product-box',
			country_code char(2) DEFAULT '',
			device_type varchar(20) DEFAULT 'Desktop',
			session_fingerprint varchar(64) DEFAULT '',
			clicked_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY (id),
			KEY idx_product_date (product_id, clicked_at),
			KEY idx_asin_date (asin, clicked_at),
			KEY idx_post_date (post_id, clicked_at),
			KEY idx_clicked_at (clicked_at)
		) $charset_collate;";

		// Execute dbDelta for all 7 tables.
		\dbDelta( $sql_products );
		\dbDelta( $sql_price );
		\dbDelta( $sql_comparisons );
		\dbDelta( $sql_items );
		\dbDelta( $sql_post_products );
		\dbDelta( $sql_api_log );
		\dbDelta( $sql_clicks );
	}

	/**
	 * Drop all 7 Amazon module tables.
	 *
	 * Only called during full uninstall when "remove data" is enabled.
	 *
	 * @return void
	 */
	public static function drop_tables(): void {
		global $wpdb;

		// Drop in reverse order to respect any future FK constraints.
		$tables = array_reverse( self::$table_constants );

		foreach ( $tables as $const ) {
			$table_name = $wpdb->prefix . constant( Constants::class . '::' . $const );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Uninstall: dropping custom tables.
			$wpdb->query(
				$wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table_name )
			);
		}
	}

	/**
	 * Delete API log entries older than 30 days.
	 *
	 * @return int Number of rows deleted.
	 */
	public static function cleanup_api_log(): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_API_LOG;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup of expired log data.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)',
				$table,
				30
			)
		);

		return (int) $deleted;
	}

	/**
	 * Delete price history entries older than 90 days.
	 *
	 * @return int Number of rows deleted.
	 */
	public static function cleanup_price_history(): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRICE_HISTORY;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup of expired price history.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE recorded_at < DATE_SUB(NOW(), INTERVAL %d DAY)',
				$table,
				90
			)
		);

		return (int) $deleted;
	}

	/**
	 * Price history rows for a product, oldest first (2.5.0).
	 *
	 * Returns the most RECENT $limit changes (re-sorted ascending for
	 * charting). Selecting the oldest rows instead would freeze the chart of
	 * a frequently-repriced product on its first weeks forever.
	 *
	 * Retention (cleanup_price_history) caps the table at 90 days.
	 *
	 * @param int $product_id Database product ID.
	 * @param int $limit      Maximum rows (default 90).
	 * @return array[] Rows: ['price' => float, 'currency' => string, 'recorded_at' => string(UTC)].
	 */
	public static function get_price_history( int $product_id, int $limit = 90 ): array {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRICE_HISTORY;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded read of a custom table; callers cache (PriceHistoryShortcode uses wp_cache, the admin editor renders once per page load).
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT price, currency, recorded_at FROM %i WHERE product_id = %d ORDER BY recorded_at DESC LIMIT %d',
				$table,
				$product_id,
				$limit
			),
			ARRAY_A
		) ?: array();

		// Newest-first from SQL (so the LIMIT keeps the newest), oldest-first
		// for the caller (chronological chart).
		$rows = array_reverse( $rows );

		foreach ( $rows as &$row ) {
			$row['price'] = (float) $row['price'];
		}
		unset( $row );

		return $rows;
	}

	/**
	 * Delete click tracking entries older than 90 days.
	 *
	 * @return int Number of rows deleted.
	 */
	public static function cleanup_clicks(): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup of expired click data.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE clicked_at < DATE_SUB(NOW(), INTERVAL %d DAY)',
				$table,
				90
			)
		);

		return (int) $deleted;
	}
}
