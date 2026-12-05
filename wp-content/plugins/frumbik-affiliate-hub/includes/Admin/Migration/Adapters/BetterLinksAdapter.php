<?php
/**
 * BetterLinks Migration Adapter
 *
 * Reads data from BetterLinks plugin custom tables and normalizes it
 * for import into Affiliate Hub.
 *
 * Source plugin data model (v2.4.7, db_version 1.6.11):
 * - Custom table: {prefix}betterlinks (ID, link_title, link_slug, short_url, target_url, etc.)
 * - Click table:  {prefix}betterlinks_clicks (ID, link_id, ip, browser, referer, created_at, etc.)
 * - Terms table:  {prefix}betterlinks_terms (ID, term_name, term_slug, term_type)
 * - Term rels:    {prefix}betterlinks_terms_relationships (ID, term_id, link_id)
 * - Link meta:    {prefix}betterlinkmeta (meta_id, link_id, meta_key, meta_value)
 *
 * BetterLinks uses ONLY custom tables — no CPT, no WP taxonomies.
 * Boolean fields (nofollow, sponsored, etc.) are varchar(10) storing '1' or empty/null.
 *
 * @package    AffiliateHub
 * @subpackage Admin\Migration\Adapters
 * @since      2.1.1
 */

namespace Frumbik\AffiliateHub\Admin\Migration\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class BetterLinksAdapter
 *
 * Migration adapter for BetterLinks (free & pro).
 *
 * @since 2.1.1
 */
class BetterLinksAdapter implements AdapterInterface {

	/**
	 * BetterLinks links table name (without prefix).
	 *
	 * @var string
	 */
	private const TABLE_LINKS = 'betterlinks';

	/**
	 * BetterLinks clicks table name (without prefix).
	 *
	 * @var string
	 */
	private const TABLE_CLICKS = 'betterlinks_clicks';

	/**
	 * BetterLinks terms table name (without prefix).
	 *
	 * @var string
	 */
	private const TABLE_TERMS = 'betterlinks_terms';

	/**
	 * BetterLinks term relationships table name (without prefix).
	 *
	 * @var string
	 */
	private const TABLE_TERM_RELS = 'betterlinks_terms_relationships';

	/**
	 * Link statuses considered for migration.
	 *
	 * BetterLinks uses 'publish', 'draft', 'trash' in betterlinks.link_status.
	 *
	 * @var string[]
	 */
	private const MIGRATABLE_STATUSES = array( 'publish', 'draft' );

	/**
	 * Redirect types that map to standard HTTP redirects.
	 *
	 * @var string[]
	 */
	private const STANDARD_REDIRECT_TYPES = array( '301', '302', '307' );

	/**
	 * WordPress database abstraction instance.
	 *
	 * @var \wpdb
	 */
	private \wpdb $wpdb;

	/**
	 * Cached table existence checks.
	 *
	 * @var array<string, bool>
	 */
	private array $table_cache = array();

	/**
	 * Constructor.
	 *
	 * @since 2.1.1
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb = $wpdb;
	}

	/**
	 * Get the human-readable name of the source plugin.
	 *
	 * @since 2.1.1
	 * @return string
	 */
	public function get_source_name(): string {
		return 'BetterLinks';
	}

	/**
	 * Get the unique machine-readable identifier for this source.
	 *
	 * @since 2.1.1
	 * @return string
	 */
	public function get_source_id(): string {
		return 'betterlinks';
	}

	/**
	 * Detect whether BetterLinks data exists in the database.
	 *
	 * @since 2.1.1
	 * @return bool True if BetterLinks data is present.
	 */
	public function detect(): bool {
		if ( ! $this->table_exists( self::TABLE_LINKS ) ) {
			return false;
		}

		$table    = $this->wpdb->prefix . self::TABLE_LINKS;
		$statuses = $this->get_status_placeholders();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders from constant array.
				"SELECT COUNT(*) FROM %i WHERE link_status IN ({$statuses})",
				$table,
				...self::MIGRATABLE_STATUSES
			)
		);

		return $count > 0;
	}

	/**
	 * Get a summary of available data for migration.
	 *
	 * @since 2.1.1
	 * @return array{links: int, categories: int, clicks: int}
	 */
	public function get_summary(): array {
		return array(
			'links'      => $this->count_links(),
			'categories' => $this->count_categories(),
			'clicks'     => $this->count_clicks(),
		);
	}

	/**
	 * Count total number of links available for migration.
	 *
	 * @since 2.1.1
	 * @return int
	 */
	public function count_links(): int {
		if ( ! $this->table_exists( self::TABLE_LINKS ) ) {
			return 0;
		}

		$table    = $this->wpdb->prefix . self::TABLE_LINKS;
		$statuses = $this->get_status_placeholders();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM %i WHERE link_status IN ({$statuses})",
				$table,
				...self::MIGRATABLE_STATUSES
			)
		);
	}

	/**
	 * Count total click records for migratable links.
	 *
	 * @since 2.1.1
	 * @return int
	 */
	public function count_clicks(): int {
		if ( ! $this->table_exists( self::TABLE_CLICKS ) || ! $this->table_exists( self::TABLE_LINKS ) ) {
			return 0;
		}

		$clicks_table = $this->wpdb->prefix . self::TABLE_CLICKS;
		$links_table  = $this->wpdb->prefix . self::TABLE_LINKS;
		$statuses     = $this->get_status_placeholders();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM %i c INNER JOIN %i l ON c.link_id = l.ID WHERE l.link_status IN ({$statuses})",
				$clicks_table,
				$links_table,
				...self::MIGRATABLE_STATUSES
			)
		);
	}

	/**
	 * Fetch a batch of links from BetterLinks in normalized format.
	 *
	 * @since 2.1.1
	 *
	 * @param int $offset Number of links to skip.
	 * @param int $limit  Maximum number of links to return.
	 * @return array<int, array> Array of normalized link data arrays.
	 */
	public function fetch_links( int $offset, int $limit ): array {
		if ( ! $this->table_exists( self::TABLE_LINKS ) ) {
			return array();
		}

		$table    = $this->wpdb->prefix . self::TABLE_LINKS;
		$statuses = $this->get_status_placeholders();
		$params   = array_merge( self::MIGRATABLE_STATUSES, array( $offset, $limit ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT ID, link_title, link_slug, link_note, link_status, nofollow, sponsored, param_forwarding, redirect_type, target_url, short_url, link_date, link_modified, expire, uncloaked FROM %i WHERE link_status IN ({$statuses}) ORDER BY ID ASC LIMIT %d, %d",
				$table,
				...$params
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return array();
		}

		// Batch-load category assignments.
		$link_ids      = \array_column( $rows, 'ID' );
		$categories_map = $this->batch_load_categories( $link_ids );

		$normalized = array();

		foreach ( $rows as $row ) {
			$link_id = (int) $row['ID'];
			$slug    = ! empty( $row['link_slug'] ) ? $row['link_slug'] : $this->extract_slug_from_short_url( $row['short_url'] ?? '' );

			$normalized[] = array(
				'source_id'       => $link_id,
				'title'           => \wp_strip_all_tags( $row['link_title'] ?? $slug ),
				'slug'            => $slug,
				'destination_url' => $row['target_url'] ?? '',
				'redirect_type'   => $this->normalize_redirect_type( $row['redirect_type'] ?? '307' ),
				'nofollow'        => $this->is_truthy( $row['nofollow'] ?? '' ),
				'sponsored'       => $this->is_truthy( $row['sponsored'] ?? '' ),
				'new_window'      => false, // BetterLinks does not store this per-link.
				'forward_params'  => $this->is_truthy( $row['param_forwarding'] ?? '' ),
				'css_classes'     => '',
				'rel_tags'        => '',
				'uncloak'         => $this->is_truthy( $row['uncloaked'] ?? '' ),
				'categories'      => $categories_map[ $link_id ] ?? array(),
				'created_at'      => $row['link_date'] ?? \current_time( 'mysql' ),
				'updated_at'      => $row['link_modified'] ?? $row['link_date'] ?? \current_time( 'mysql' ),
				'status'          => $row['link_status'] ?? 'publish',
				// Preserved fields.
				'description'     => $row['link_note'] ?? '',
				'expire'          => $row['expire'] ?? '',
			);
		}

		return $normalized;
	}

	/**
	 * Fetch all categories from the source in normalized format.
	 *
	 * BetterLinks stores categories in a custom terms table with term_type='category'.
	 * Categories are flat (no parent/child hierarchy).
	 *
	 * @since 2.1.1
	 * @return array<int, array> Array of normalized category arrays.
	 */
	public function fetch_categories(): array {
		if ( ! $this->table_exists( self::TABLE_TERMS ) ) {
			return array();
		}

		$table = $this->wpdb->prefix . self::TABLE_TERMS;

		// Use term_order for sorting if the column exists (added in BetterLinks v2.x).
		$order_clause = 'ORDER BY ID ASC';
		if ( $this->column_exists( self::TABLE_TERMS, 'term_order' ) ) {
			$order_clause = 'ORDER BY term_order ASC, ID ASC';
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $order_clause is hardcoded, not user input.
				"SELECT ID, term_name, term_slug FROM %i WHERE term_type = %s {$order_clause}",
				$table,
				'category'
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$categories = array();

		foreach ( $rows as $row ) {
			$categories[] = array(
				'source_term_id' => (int) $row['ID'],
				'name'           => $row['term_name'] ?? '',
				'slug'           => $row['term_slug'] ?? \sanitize_title( $row['term_name'] ?? '' ),
				'description'    => '',
				'parent_id'      => 0, // BetterLinks categories are flat.
			);
		}

		return $categories;
	}

	/**
	 * Fetch a batch of click records for a specific source link.
	 *
	 * @since 2.1.1
	 *
	 * @param int $source_link_id The BetterLinks link ID.
	 * @param int $offset         Number of click records to skip.
	 * @param int $limit          Maximum number of click records to return.
	 * @return array<int, array> Array of normalized click data arrays.
	 */
	public function fetch_clicks( int $source_link_id, int $offset, int $limit ): array {
		if ( ! $this->table_exists( self::TABLE_CLICKS ) ) {
			return array();
		}

		$table = $this->wpdb->prefix . self::TABLE_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT ID, link_id, ip, browser, referer, created_at FROM %i WHERE link_id = %d ORDER BY ID ASC LIMIT %d, %d",
				$table,
				$source_link_id,
				$offset,
				$limit
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$normalized = array();

		foreach ( $rows as $row ) {
			$normalized[] = array(
				'source_click_id' => (int) $row['ID'],
				'source_link_id'  => (int) $row['link_id'],
				'clicked_at'      => $row['created_at'] ?? '',
				'ip_address'      => $row['ip'] ?? '',
				'user_agent'      => $row['browser'] ?? '', // BetterLinks stores browser family, not full UA.
				'referer'         => $row['referer'] ?? '',
			);
		}

		return $normalized;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Check if a BetterLinks table exists.
	 *
	 * Results are cached per-request.
	 *
	 * @param string $table_name Table name without prefix.
	 * @return bool
	 */
	private function table_exists( string $table_name ): bool {
		if ( isset( $this->table_cache[ $table_name ] ) ) {
			return $this->table_cache[ $table_name ];
		}

		$full_table = $this->wpdb->prefix . $table_name;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $this->wpdb->get_var(
			$this->wpdb->prepare( 'SHOW TABLES LIKE %s', $full_table )
		) === $full_table;

		$this->table_cache[ $table_name ] = $result;

		return $result;
	}

	/**
	 * Check if a column exists in a BetterLinks table.
	 *
	 * Results are cached per-request via table_cache with a "col:" prefix.
	 *
	 * @param string $table_name  Table name without prefix.
	 * @param string $column_name Column name to check.
	 * @return bool
	 */
	private function column_exists( string $table_name, string $column_name ): bool {
		$cache_key = 'col:' . $table_name . ':' . $column_name;

		if ( isset( $this->table_cache[ $cache_key ] ) ) {
			return $this->table_cache[ $cache_key ];
		}

		$full_table = $this->wpdb->prefix . $table_name;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = ! empty( $this->wpdb->get_results(
			$this->wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $full_table, $column_name )
		) );

		$this->table_cache[ $cache_key ] = $result;

		return $result;
	}

	/**
	 * Generate SQL placeholders for MIGRATABLE_STATUSES.
	 *
	 * @return string Comma-separated %s placeholders.
	 */
	private function get_status_placeholders(): string {
		return \implode( ', ', \array_fill( 0, \count( self::MIGRATABLE_STATUSES ), '%s' ) );
	}

	/**
	 * Normalize BetterLinks redirect type to standard HTTP codes.
	 *
	 * 'cloak' (Pro) maps to 301 since there's no direct equivalent.
	 *
	 * @param string $type BetterLinks redirect_type value.
	 * @return string '301', '302', or '307'.
	 */
	private function normalize_redirect_type( string $type ): string {
		if ( \in_array( $type, self::STANDARD_REDIRECT_TYPES, true ) ) {
			return $type;
		}

		return '301';
	}

	/**
	 * Check whether a BetterLinks varchar flag is truthy.
	 *
	 * BetterLinks stores boolean flags as varchar(10): '1' = true, '' or null = false.
	 *
	 * @param mixed $value The raw field value.
	 * @return bool
	 */
	private function is_truthy( $value ): bool {
		return '1' === $value;
	}

	/**
	 * Extract the slug from BetterLinks short_url (strips prefix).
	 *
	 * BetterLinks short_url = "prefix/slug" (e.g., "go/my-link").
	 * We need just the slug portion.
	 *
	 * @param string $short_url The full short_url value.
	 * @return string The slug portion only.
	 */
	private function extract_slug_from_short_url( string $short_url ): string {
		if ( empty( $short_url ) ) {
			return '';
		}

		// Strip prefix: take everything after the first '/'.
		$pos = \strpos( $short_url, '/' );
		if ( false !== $pos ) {
			return \substr( $short_url, $pos + 1 );
		}

		return $short_url;
	}

	/**
	 * Batch-load category term IDs for a set of link IDs.
	 *
	 * Fetches all category assignments in a single query, then groups by link_id.
	 *
	 * @param int[] $link_ids Array of BetterLinks link IDs.
	 * @return array<int, int[]> Map of link_id => array of term IDs.
	 */
	private function batch_load_categories( array $link_ids ): array {
		if ( empty( $link_ids ) || ! $this->table_exists( self::TABLE_TERM_RELS ) || ! $this->table_exists( self::TABLE_TERMS ) ) {
			return array();
		}

		$rels_table  = $this->wpdb->prefix . self::TABLE_TERM_RELS;
		$terms_table = $this->wpdb->prefix . self::TABLE_TERMS;
		$placeholders = \implode( ', ', \array_fill( 0, \count( $link_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders from array_fill.
				"SELECT r.link_id, r.term_id FROM %i r INNER JOIN %i t ON r.term_id = t.ID WHERE t.term_type = %s AND r.link_id IN ({$placeholders})",
				$rels_table,
				$terms_table,
				'category',
				...$link_ids
			),
			ARRAY_A
		);

		$map = array();
		foreach ( $rows as $row ) {
			$map[ (int) $row['link_id'] ][] = (int) $row['term_id'];
		}

		return $map;
	}

	/**
	 * Count categories available for migration.
	 *
	 * @return int
	 */
	private function count_categories(): int {
		if ( ! $this->table_exists( self::TABLE_TERMS ) ) {
			return 0;
		}

		$table = $this->wpdb->prefix . self::TABLE_TERMS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE term_type = %s",
				$table,
				'category'
			)
		);
	}
}
