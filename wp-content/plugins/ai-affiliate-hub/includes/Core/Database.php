<?php
/**
 * Database helpers for plugin-owned tables.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Core;

defined( 'ABSPATH' ) || exit;

class Database {
	const SCHEMA_VERSION = '1';

	/**
	 * Create or update plugin-owned tables.
	 *
	 * @return bool
	 */
	public static function install() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$clicks_table    = self::table_name( 'clicks' );
		$views_table     = self::table_name( 'views' );
		$conversions     = self::table_name( 'conversions' );

		$queries = array(
			"CREATE TABLE {$clicks_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				click_id char(36) NOT NULL,
				link_id bigint(20) unsigned NOT NULL,
				product_id bigint(20) unsigned NOT NULL DEFAULT 0,
				source_post_id bigint(20) unsigned NOT NULL DEFAULT 0,
				traffic_source varchar(191) NOT NULL DEFAULT '',
				clicked_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY click_id (click_id),
				KEY link_id_clicked_at (link_id,clicked_at),
				KEY product_id_clicked_at (product_id,clicked_at),
				KEY source_post_id_clicked_at (source_post_id,clicked_at),
				KEY traffic_source_clicked_at (traffic_source,clicked_at)
			) {$charset_collate};",
			"CREATE TABLE {$views_table} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				post_id bigint(20) unsigned NOT NULL,
				view_date date NOT NULL,
				views bigint(20) unsigned NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				UNIQUE KEY post_date (post_id,view_date)
			) {$charset_collate};",
			"CREATE TABLE {$conversions} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				network varchar(64) NOT NULL,
				order_id varchar(128) NOT NULL,
				click_id char(36) NOT NULL DEFAULT '',
				amount decimal(20,6) NOT NULL DEFAULT 0,
				commission decimal(20,6) NOT NULL DEFAULT 0,
				currency char(3) NOT NULL,
				country char(2) NOT NULL DEFAULT '',
				converted_at datetime NOT NULL,
				imported_at datetime NOT NULL,
				PRIMARY KEY  (id),
				UNIQUE KEY network_order (network,order_id),
				KEY click_id (click_id),
				KEY network_converted_at (network,converted_at),
				KEY country_converted_at (country,converted_at)
			) {$charset_collate};",
		);

		foreach ( $queries as $query ) {
			dbDelta( $query );
		}

		$tables = array( $clicks_table, $views_table, $conversions );
		foreach ( $tables as $table ) {
			if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) ) {
				error_log( 'AI Affiliate Hub: Could not create database table ' . $table . '. ' . $wpdb->last_error );
				return false;
			}
		}

		update_option( 'aah_schema_version', self::SCHEMA_VERSION );
		do_action( 'aah_install_database' );

		return true;
	}

	/**
	 * Get a prefixed table name for future plugin tables.
	 *
	 * @param string $name Table name without the plugin prefix.
	 * @return string
	 */
	public static function table_name( $name ) {
		global $wpdb;

		return $wpdb->prefix . 'aah_' . sanitize_key( $name );
	}

	/**
	 * Record an affiliate-link click.
	 *
	 * @param array $click Click data.
	 * @return bool
	 */
	public static function record_click( $click ) {
		global $wpdb;

		$inserted = $wpdb->insert(
			self::table_name( 'clicks' ),
			array(
				'click_id'       => $click['click_id'],
				'link_id'        => absint( $click['link_id'] ),
				'product_id'     => absint( $click['product_id'] ),
				'source_post_id' => absint( $click['source_post_id'] ),
				'traffic_source' => sanitize_text_field( $click['traffic_source'] ),
				'clicked_at'     => current_time( 'mysql' ),
			),
			array( '%s', '%d', '%d', '%d', '%s', '%s' )
		);

		return 1 === $inserted;
	}

	/**
	 * Increment a daily, privacy-preserving singular-page view count.
	 *
	 * @param int $post_id Viewed post ID.
	 * @return bool
	 */
	public static function record_page_view( $post_id ) {
		global $wpdb;

		$table = self::table_name( 'views' );
		$query = $wpdb->prepare(
			"INSERT INTO {$table} (post_id, view_date, views)
			VALUES (%d, %s, 1)
			ON DUPLICATE KEY UPDATE views = views + 1",
			absint( $post_id ),
			current_time( 'Y-m-d' )
		);

		return false !== $wpdb->query( $query );
	}
}
