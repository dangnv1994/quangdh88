<?php
/**
 * Pretty Links Migration Adapter
 *
 * Reads data from Pretty Links plugin custom tables and normalizes it
 * for import into Affiliate Hub.
 *
 * Source plugin data model (v3.6.20, db_version 25):
 * - Custom table: {prefix}prli_links (id, name, url, slug, nofollow, sponsored, redirect_type, etc.)
 * - Click table:  {prefix}prli_clicks (id, link_id, ip, browser, referer, created_at, etc.)
 * - Group table:  {prefix}prli_groups (id, name, description) — legacy categories
 * - Meta table:   {prefix}prli_link_metas (id, link_id, meta_key, meta_value)
 * - CPT:          pretty-link (mirrors prli_links for WP admin UI)
 * - Taxonomy:     pretty-link-category (Pro only, on CPT)
 *
 * Primary data source is prli_links (NOT the CPT). The CPT stores only
 * post_title/post_date; all link config lives in the custom table.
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
 * Class PrettyLinksAdapter
 *
 * Migration adapter for Pretty Links (free & pro).
 *
 * @since 2.1.1
 */
class PrettyLinksAdapter implements AdapterInterface {

	/**
	 * Pretty Links links table name (without prefix).
	 *
	 * @var string
	 */
	private const TABLE_LINKS = 'prli_links';

	/**
	 * Pretty Links clicks table name (without prefix).
	 *
	 * @var string
	 */
	private const TABLE_CLICKS = 'prli_clicks';

	/**
	 * Pretty Links groups table name (without prefix).
	 *
	 * @var string
	 */
	private const TABLE_GROUPS = 'prli_groups';

	/**
	 * Pretty Links CPT slug.
	 *
	 * @var string
	 */
	private const SOURCE_CPT = 'pretty-link';

	/**
	 * Pretty Links Pro taxonomy for categories.
	 *
	 * @var string
	 */
	private const SOURCE_TAXONOMY = 'pretty-link-category';

	/**
	 * Link statuses considered for migration.
	 *
	 * Pretty Links uses 'enabled'/'disabled' in prli_links.link_status.
	 *
	 * @var string[]
	 */
	private const MIGRATABLE_STATUSES = array( 'enabled', 'disabled' );

	/**
	 * Redirect types that map to standard HTTP redirects.
	 * Non-standard types (prettybar, cloak, pixel, etc.) fall back to 301.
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
	 * Cached result of links table existence check.
	 *
	 * @var bool|null
	 */
	private ?bool $links_table_exists = null;

	/**
	 * Cached result of clicks table existence check.
	 *
	 * @var bool|null
	 */
	private ?bool $clicks_table_exists = null;

	/**
	 * Cached result of groups table existence check.
	 *
	 * @var bool|null
	 */
	private ?bool $groups_table_exists = null;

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
		return 'Pretty Links';
	}

	/**
	 * Get the unique machine-readable identifier for this source.
	 *
	 * @since 2.1.1
	 * @return string
	 */
	public function get_source_id(): string {
		return 'pretty-links';
	}

	/**
	 * Detect whether Pretty Links data exists in the database.
	 *
	 * Checks for the prli_links custom table with at least one row.
	 *
	 * @since 2.1.1
	 * @return bool True if Pretty Links data is present.
	 */
	public function detect(): bool {
		if ( ! $this->table_exists( self::TABLE_LINKS ) ) {
			return false;
		}

		$table = $this->wpdb->prefix . self::TABLE_LINKS;
		$statuses = $this->get_status_placeholders();
		$params   = self::MIGRATABLE_STATUSES;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from constant, statuses from constant array.
				"SELECT COUNT(*) FROM %i WHERE link_status IN ({$statuses})",
				$table,
				...$params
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
		$params   = self::MIGRATABLE_STATUSES;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM %i WHERE link_status IN ({$statuses})",
				$table,
				...$params
			)
		);
	}

	/**
	 * Count total number of click records available for migration.
	 *
	 * Only counts clicks belonging to migratable links.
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
		$params       = self::MIGRATABLE_STATUSES;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				"SELECT COUNT(*) FROM %i c INNER JOIN %i l ON c.link_id = l.id WHERE l.link_status IN ({$statuses})",
				$clicks_table,
				$links_table,
				...$params
			)
		);
	}

	/**
	 * Fetch a batch of links from Pretty Links in normalized format.
	 *
	 * Reads directly from the prli_links custom table. Categories are resolved
	 * from the pretty-link-category taxonomy (Pro) with fallback to legacy
	 * prli_groups table.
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
				"SELECT id, name, description, url, slug, nofollow, sponsored, param_forwarding, redirect_type, link_status, group_id, link_cpt_id, created_at, updated_at FROM %i WHERE link_status IN ({$statuses}) ORDER BY id ASC LIMIT %d, %d",
				$table,
				...$params
			),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return array();
		}

		// Collect link_cpt_ids for batch taxonomy lookup.
		$cpt_ids = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row['link_cpt_id'] ) ) {
				$cpt_ids[] = (int) $row['link_cpt_id'];
			}
		}

		// Prime taxonomy cache for CPT posts (if taxonomy exists).
		if ( ! empty( $cpt_ids ) && \taxonomy_exists( self::SOURCE_TAXONOMY ) ) {
			\update_object_term_cache( $cpt_ids, self::SOURCE_CPT );
		}

		$normalized = array();

		foreach ( $rows as $row ) {
			$categories = $this->resolve_categories( $row );

			$normalized[] = array(
				'source_id'       => (int) $row['id'],
				'title'           => $row['name'] ?? $row['slug'] ?? '',
				'slug'            => $row['slug'] ?? '',
				'destination_url' => $row['url'] ?? '',
				'redirect_type'   => $this->normalize_redirect_type( $row['redirect_type'] ?? '307' ),
				'nofollow'        => (bool) ( $row['nofollow'] ?? false ),
				'sponsored'       => (bool) ( $row['sponsored'] ?? false ),
				'new_window'      => false, // Pretty Links does not store this at link level.
				'forward_params'  => $this->normalize_param_forwarding( $row['param_forwarding'] ?? null ),
				'css_classes'     => '',
				'rel_tags'        => '',
				'uncloak'         => false,
				'categories'      => $categories,
				'created_at'      => $row['created_at'] ?? \current_time( 'mysql' ),
				'updated_at'      => $row['updated_at'] ?? $row['created_at'] ?? \current_time( 'mysql' ),
				'status'          => $this->map_link_status( $row['link_status'] ?? 'enabled' ),
				// Preserved fields.
				'description'     => $row['description'] ?? '',
			);
		}

		return $normalized;
	}

	/**
	 * Fetch all categories from the source in normalized format.
	 *
	 * Tries the pretty-link-category taxonomy first (Pro). Falls back to
	 * the legacy prli_groups table for older installations.
	 *
	 * @since 2.1.1
	 * @return array<int, array> Array of normalized category arrays.
	 */
	public function fetch_categories(): array {
		// Try Pro taxonomy first.
		if ( \taxonomy_exists( self::SOURCE_TAXONOMY ) ) {
			return $this->fetch_taxonomy_categories();
		}

		// Fall back to legacy groups table.
		return $this->fetch_legacy_groups();
	}

	/**
	 * Fetch a batch of click records for a specific source link.
	 *
	 * @since 2.1.1
	 *
	 * @param int $source_link_id The Pretty Links link ID (prli_links.id).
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
				"SELECT id, link_id, ip, browser, referer, created_at FROM %i WHERE link_id = %d ORDER BY id ASC LIMIT %d, %d",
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
				'source_click_id' => (int) $row['id'],
				'source_link_id'  => (int) $row['link_id'],
				'clicked_at'      => $row['created_at'] ?? '',
				'ip_address'      => $row['ip'] ?? '',
				'user_agent'      => $row['browser'] ?? '',
				'referer'         => $row['referer'] ?? '',
			);
		}

		return $normalized;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Check if a Pretty Links table exists.
	 *
	 * Results are cached per table per request.
	 *
	 * @param string $table_name Table name without prefix.
	 * @return bool
	 */
	private function table_exists( string $table_name ): bool {
		$cache_prop = match ( $table_name ) {
			self::TABLE_LINKS      => 'links_table_exists',
			self::TABLE_CLICKS     => 'clicks_table_exists',
			self::TABLE_GROUPS     => 'groups_table_exists',
			default                => null,
		};

		if ( null !== $cache_prop && null !== $this->{$cache_prop} ) {
			return $this->{$cache_prop};
		}

		$full_table = $this->wpdb->prefix . $table_name;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $this->wpdb->get_var(
			$this->wpdb->prepare( 'SHOW TABLES LIKE %s', $full_table )
		) === $full_table;

		if ( null !== $cache_prop ) {
			$this->{$cache_prop} = $result;
		}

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
	 * Map Pretty Links link_status to WordPress post_status.
	 *
	 * @param string $status Pretty Links link_status value.
	 * @return string WordPress post_status.
	 */
	private function map_link_status( string $status ): string {
		return 'enabled' === $status ? 'publish' : 'draft';
	}

	/**
	 * Normalize Pretty Links redirect type to standard HTTP codes.
	 *
	 * Non-standard types (prettybar, cloak, pixel, metarefresh, javascript)
	 * are mapped to 301 since they don't have a direct equivalent.
	 *
	 * @param string $type Pretty Links redirect_type value.
	 * @return string '301', '302', or '307'.
	 */
	private function normalize_redirect_type( string $type ): string {
		if ( \in_array( $type, self::STANDARD_REDIRECT_TYPES, true ) ) {
			return $type;
		}

		// Pretty Links default is 307, but non-standard types map to 301
		// since they are typically used for permanent-style redirects.
		return '301';
	}

	/**
	 * Normalize the param_forwarding field to boolean.
	 *
	 * Pretty Links stores param_forwarding as varchar but uses it as boolean.
	 * Values: '1', '0', NULL, 'off'.
	 *
	 * @param mixed $value The raw param_forwarding value.
	 * @return bool
	 */
	private function normalize_param_forwarding( $value ): bool {
		if ( null === $value || '' === $value || 'off' === $value || '0' === $value ) {
			return false;
		}

		return (bool) $value;
	}

	/**
	 * Resolve categories for a link row.
	 *
	 * Tries pretty-link-category taxonomy on the CPT first (Pro),
	 * then falls back to group_id → prli_groups (legacy).
	 *
	 * @param array $row A prli_links row.
	 * @return int[] Array of source term/group IDs.
	 */
	private function resolve_categories( array $row ): array {
		// Try Pro taxonomy via the CPT post.
		if ( ! empty( $row['link_cpt_id'] ) && \taxonomy_exists( self::SOURCE_TAXONOMY ) ) {
			$terms = \wp_get_object_terms( (int) $row['link_cpt_id'], self::SOURCE_TAXONOMY, array( 'fields' => 'ids' ) );
			if ( ! \is_wp_error( $terms ) && ! empty( $terms ) ) {
				return \array_map( 'intval', $terms );
			}
		}

		// Fall back to legacy group_id.
		if ( ! empty( $row['group_id'] ) ) {
			return array( (int) $row['group_id'] );
		}

		return array();
	}

	/**
	 * Fetch categories from the pretty-link-category taxonomy (Pro).
	 *
	 * @return array<int, array> Normalized category arrays.
	 */
	private function fetch_taxonomy_categories(): array {
		$terms = \get_terms(
			array(
				'taxonomy'   => self::SOURCE_TAXONOMY,
				'hide_empty' => false,
			)
		);

		if ( \is_wp_error( $terms ) || empty( $terms ) ) {
			return array();
		}

		$categories = array();

		foreach ( $terms as $term ) {
			$categories[] = array(
				'source_term_id' => (int) $term->term_id,
				'name'           => $term->name,
				'slug'           => $term->slug,
				'description'    => $term->description ?? '',
				'parent_id'      => (int) $term->parent,
			);
		}

		return $categories;
	}

	/**
	 * Fetch categories from the legacy prli_groups table.
	 *
	 * Pretty Links legacy groups have no parent/child hierarchy.
	 *
	 * @return array<int, array> Normalized category arrays.
	 */
	private function fetch_legacy_groups(): array {
		if ( ! $this->table_exists( self::TABLE_GROUPS ) ) {
			return array();
		}

		$table = $this->wpdb->prefix . self::TABLE_GROUPS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare( "SELECT id, name, description FROM %i ORDER BY id ASC", $table ),
			ARRAY_A
		);

		if ( empty( $rows ) ) {
			return array();
		}

		$categories = array();

		foreach ( $rows as $row ) {
			$categories[] = array(
				'source_term_id' => (int) $row['id'],
				'name'           => $row['name'] ?? '',
				'slug'           => \sanitize_title( $row['name'] ?? '' ),
				'description'    => $row['description'] ?? '',
				'parent_id'      => 0, // Legacy groups are flat.
			);
		}

		return $categories;
	}

	/**
	 * Count categories available for migration.
	 *
	 * Checks Pro taxonomy first, falls back to legacy groups.
	 *
	 * @return int
	 */
	private function count_categories(): int {
		// Try Pro taxonomy.
		if ( \taxonomy_exists( self::SOURCE_TAXONOMY ) ) {
			$count = \wp_count_terms( array( 'taxonomy' => self::SOURCE_TAXONOMY ) );
			if ( ! \is_wp_error( $count ) ) {
				return (int) $count;
			}
		}

		// Fall back to legacy groups.
		if ( ! $this->table_exists( self::TABLE_GROUPS ) ) {
			return 0;
		}

		$table = $this->wpdb->prefix . self::TABLE_GROUPS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare( "SELECT COUNT(*) FROM %i", $table )
		);
	}
}
