<?php
/**
 * ThirstyAffiliates Migration Adapter
 *
 * Reads data from ThirstyAffiliates plugin tables and normalizes it
 * for import into Affiliate Hub.
 *
 * Source plugin data model:
 * - CPT: thirstylink
 * - Taxonomy: thirstylink-category
 * - Click table: {prefix}ta_link_clicks (id, link_id, date_clicked)
 * - Click meta: {prefix}ta_link_clicks_meta (id, click_id, meta_key, meta_value) EAV
 * - Meta prefix: _ta_ with tri-state values: global/yes/no
 *
 * @package AffiliateHub
 * @subpackage Admin\Migration\Adapters
 * @since 2.1.0
 */

namespace Frumbik\AffiliateHub\Admin\Migration\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class ThirstyAffiliatesAdapter
 *
 * Migration adapter for ThirstyAffiliates (free & pro).
 *
 * @since 2.1.0
 */
class ThirstyAffiliatesAdapter implements AdapterInterface {

	/**
	 * ThirstyAffiliates CPT slug.
	 *
	 * @var string
	 */
	private const SOURCE_CPT = 'thirstylink';

	/**
	 * ThirstyAffiliates taxonomy slug.
	 *
	 * @var string
	 */
	private const SOURCE_TAXONOMY = 'thirstylink-category';

	/**
	 * ThirstyAffiliates click table name (without prefix).
	 *
	 * @var string
	 */
	private const TABLE_CLICKS = 'ta_link_clicks';

	/**
	 * ThirstyAffiliates click meta table name (without prefix).
	 *
	 * @var string
	 */
	private const TABLE_CLICKS_META = 'ta_link_clicks_meta';

	/**
	 * Post statuses to consider for migration.
	 *
	 * @var string[]
	 */
	private const MIGRATABLE_STATUSES = array( 'publish', 'draft' );

	/**
	 * WordPress database abstraction instance.
	 *
	 * @var \wpdb
	 */
	private \wpdb $wpdb;

	/**
	 * Cached result of click table existence check.
	 *
	 * @var bool|null
	 */
	private ?bool $click_table_exists = null;

	/**
	 * Constructor.
	 *
	 * @since 2.1.0
	 */
	public function __construct() {
		global $wpdb;
		$this->wpdb = $wpdb;
	}

	/**
	 * Get the human-readable name of the source plugin.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	public function get_source_name(): string {
		return 'ThirstyAffiliates';
	}

	/**
	 * Get the unique machine-readable identifier for this source.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	public function get_source_id(): string {
		return 'thirstyaffiliates';
	}

	/**
	 * Detect whether ThirstyAffiliates data exists in the database.
	 *
	 * Checks for the existence of thirstylink posts with migratable statuses.
	 *
	 * @since 2.1.0
	 * @return bool True if at least one thirstylink post exists.
	 */
	public function detect(): bool {
		$statuses     = $this->get_status_placeholders();
		$query_params = array_merge( array( self::SOURCE_CPT ), self::MIGRATABLE_STATUSES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$count = (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->wpdb->posts} WHERE post_type = %s AND post_status IN ({$statuses})",
				...$query_params
			)
		);

		return $count > 0;
	}

	/**
	 * Get a summary of available data for migration.
	 *
	 * @since 2.1.0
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
	 * Count total migratable ThirstyAffiliates links.
	 *
	 * @since 2.1.0
	 * @return int
	 */
	public function count_links(): int {
		$statuses     = $this->get_status_placeholders();
		$query_params = array_merge( array( self::SOURCE_CPT ), self::MIGRATABLE_STATUSES );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->wpdb->posts} WHERE post_type = %s AND post_status IN ({$statuses})",
				...$query_params
			)
		);
	}

	/**
	 * Count total categories in the thirstylink-category taxonomy.
	 *
	 * @since 2.1.0
	 * @return int
	 */
	private function count_categories(): int {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM {$this->wpdb->term_taxonomy} WHERE taxonomy = %s",
				self::SOURCE_TAXONOMY
			)
		);
	}

	/**
	 * Count total click records across all ThirstyAffiliates links.
	 *
	 * @since 2.1.0
	 * @return int
	 */
	public function count_clicks(): int {
		if ( ! $this->clicks_table_exists() ) {
			return 0;
		}

		$table     = $this->get_clicks_table_name();
		$statuses  = $this->get_status_placeholders();
		$params    = array_merge( array( $table ), array( self::SOURCE_CPT ), self::MIGRATABLE_STATUSES );

		// Only count clicks belonging to migratable links.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $this->wpdb->get_var(
			$this->wpdb->prepare(
				"SELECT COUNT(*) FROM %i c
				INNER JOIN {$this->wpdb->posts} p ON c.link_id = p.ID
				WHERE p.post_type = %s AND p.post_status IN ({$statuses})", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				...$params
			)
		);
	}

	/**
	 * Fetch a batch of ThirstyAffiliates links with all metadata.
	 *
	 * Returns normalized link data arrays suitable for import into Affiliate Hub.
	 * Each link includes mapped meta values, categories, and preserved fields
	 * for future feature compatibility.
	 *
	 * @since 2.1.0
	 *
	 * @param int $offset Zero-based offset for pagination.
	 * @param int $limit  Maximum number of links to return.
	 * @return array<int, array> Array of normalized link data.
	 */
	public function fetch_links( int $offset, int $limit ): array {
		$statuses     = $this->get_status_placeholders();
		$query_params = array_merge( array( self::SOURCE_CPT ), self::MIGRATABLE_STATUSES, array( $limit, $offset ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$posts = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT p.ID, p.post_title, p.post_name, p.post_date, p.post_modified, p.post_status
				FROM {$this->wpdb->posts} p
				WHERE p.post_type = %s AND p.post_status IN ({$statuses})
				ORDER BY p.ID ASC
				LIMIT %d OFFSET %d",
				...$query_params
			)
		);

		if ( empty( $posts ) ) {
			return array();
		}

		// Prime WP object caches to avoid N+1 on get_post_meta() / wp_get_object_terms().
		$post_ids = array_map(
			function ( $p ) {
				return (int) $p->ID;
			},
			$posts
		);
		\update_postmeta_cache( $post_ids );
		\update_object_term_cache( $post_ids, self::SOURCE_CPT );

		$links = array();

		foreach ( $posts as $post ) {
			$post_id = (int) $post->ID;

			$rel_tags_raw = (string) get_post_meta( $post_id, '_ta_rel_tags', true );

			$links[] = array(
				// Core fields (required by AdapterInterface).
				'source_id'       => $post_id,
				'title'           => $post->post_title,
				'slug'            => $post->post_name,
				'destination_url' => get_post_meta( $post_id, '_ta_destination_url', true ),
				'redirect_type'   => $this->map_redirect_type(
					(string) get_post_meta( $post_id, '_ta_redirect_type', true )
				),
				'nofollow'        => $this->map_tri_state(
					(string) get_post_meta( $post_id, '_ta_no_follow', true )
				),
				'new_window'      => $this->map_tri_state(
					(string) get_post_meta( $post_id, '_ta_new_window', true )
				),
				'sponsored'       => $this->has_sponsored_rel( $rel_tags_raw ),
				'forward_params'  => $this->map_tri_state(
					(string) get_post_meta( $post_id, '_ta_pass_query_str', true )
				),
				'css_classes'     => (string) get_post_meta( $post_id, '_ta_css_classes', true ),
				'rel_tags'        => $rel_tags_raw,
				'uncloak'        => $this->map_tri_state(
					(string) get_post_meta( $post_id, '_ta_uncloak_link', true )
				),
				'categories'      => ( function () use ( $post_id ) {
					$terms = \wp_get_object_terms( $post_id, self::SOURCE_TAXONOMY, array( 'fields' => 'ids' ) );
					return ( \is_wp_error( $terms ) || ! \is_array( $terms ) ) ? array() : $terms;
				} )(),
				'created_at'      => $post->post_date,
				'updated_at'      => $post->post_modified,
				'status'          => $post->post_status,

				// Optional preserved fields (for future feature parity).
				'image_ids'       => get_post_meta( $post_id, '_ta_image_ids', true ),
			);
		}

		return $links;
	}

	/**
	 * Fetch all ThirstyAffiliates categories in normalized format.
	 *
	 * @since 2.1.0
	 * @return array<int, array{source_term_id: int, name: string, slug: string, description: string, parent_id: int}>
	 */
	public function fetch_categories(): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$terms = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, tt.description, tt.parent
				FROM {$this->wpdb->terms} t
				INNER JOIN {$this->wpdb->term_taxonomy} tt ON t.term_id = tt.term_id
				WHERE tt.taxonomy = %s
				ORDER BY t.term_id ASC",
				self::SOURCE_TAXONOMY
			)
		);

		if ( empty( $terms ) ) {
			return array();
		}

		$categories = array();

		foreach ( $terms as $term ) {
			$categories[] = array(
				'source_term_id' => (int) $term->term_id,
				'name'           => $term->name,
				'slug'           => $term->slug,
				'description'    => $term->description,
				'parent_id'      => (int) $term->parent,
			);
		}

		return $categories;
	}

	/**
	 * Fetch a batch of click records for a given ThirstyAffiliates link.
	 *
	 * Reads from ta_link_clicks and joins meta values from ta_link_clicks_meta
	 * (EAV pattern). Returns normalized click data with IP, referrer, user agent,
	 * and other metadata.
	 *
	 * @since 2.1.0
	 *
	 * @param int $source_link_id ThirstyAffiliates link post ID.
	 * @param int $offset         Zero-based offset for pagination.
	 * @param int $limit          Maximum number of clicks to return.
	 * @return array<int, array> Array of normalized click data.
	 */
	public function fetch_clicks( int $source_link_id, int $offset, int $limit ): array {
		if ( ! $this->clicks_table_exists() ) {
			return array();
		}

		$clicks_table = $this->get_clicks_table_name();
		$meta_table   = $this->get_clicks_meta_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$clicks = $this->wpdb->get_results(
			$this->wpdb->prepare(
				"SELECT c.id, c.link_id, c.date_clicked
				FROM %i c
				WHERE c.link_id = %d
				ORDER BY c.id ASC
				LIMIT %d OFFSET %d",
				$clicks_table,
				$source_link_id,
				$limit,
				$offset
			)
		);

		if ( empty( $clicks ) ) {
			return array();
		}

		// Batch-fetch all click meta in one query to avoid N+1.
		$click_ids = array_map(
			function ( $c ) {
				return (int) $c->id;
			},
			$clicks
		);

		$all_meta = $this->get_batch_click_meta( $click_ids, $meta_table );

		$results = array();

		foreach ( $clicks as $click ) {
			$click_id = (int) $click->id;
			$meta     = $all_meta[ $click_id ] ?? array();

			$results[] = array(
				// Required fields (AdapterInterface contract).
				'source_click_id' => $click_id,
				'source_link_id'  => (int) $click->link_id,
				'clicked_at'      => $click->date_clicked,
				'ip_address'      => $meta['user_ip_address'] ?? '',
				'user_agent'      => $meta['browser_device'] ?? '',
				'referer'         => $meta['http_referer'] ?? '',
				// Extra TA-specific fields (preserved for completeness).
				'cloaked_url'     => $meta['cloaked_url'] ?? '',
				'redirect_url'    => $meta['redirect_url'] ?? '',
				'redirect_type'   => $meta['redirect_type'] ?? '',
				'keyword'         => $meta['keyword'] ?? '',
			);
		}

		return $results;
	}

	/**
	 * Map ThirstyAffiliates tri-state value to boolean.
	 *
	 * ThirstyAffiliates uses 'global', 'yes', or 'no' for link-level settings.
	 * - 'yes' maps to true
	 * - 'no' maps to false
	 * - 'global' or empty falls back to false (safe default)
	 *
	 * @since 2.1.0
	 *
	 * @param string $value The tri-state value from post meta.
	 * @return bool
	 */
	private function map_tri_state( string $value ): bool {
		if ( 'yes' === $value ) {
			return true;
		}

		if ( 'no' === $value ) {
			return false;
		}

		// 'global' or empty — use safe default.
		return false;
	}

	/**
	 * Map ThirstyAffiliates redirect type to a valid HTTP redirect code.
	 *
	 * Accepts '301', '302', '307'. Returns '302' for 'global' or unknown values.
	 *
	 * @since 2.1.0
	 *
	 * @param string $type The redirect type from post meta.
	 * @return string One of '301', '302', '307'.
	 */
	private function map_redirect_type( string $type ): string {
		if ( in_array( $type, array( '301', '302', '307' ), true ) ) {
			return $type;
		}

		// Default for 'global' or unknown values.
		return '302';
	}

	/**
	 * Check if 'sponsored' is present in the rel tags meta value.
	 *
	 * ThirstyAffiliates stores rel tags as a space-separated string.
	 *
	 * @since 2.1.0
	 *
	 * @param string $rel_tags The _ta_rel_tags post meta value.
	 * @return bool True if 'sponsored' is among the rel tags.
	 */
	private function has_sponsored_rel( string $rel_tags ): bool {
		if ( '' === $rel_tags ) {
			return false;
		}

		$tags = array_map( 'trim', explode( ' ', $rel_tags ) );

		return in_array( 'sponsored', $tags, true );
	}

	/**
	 * Batch-fetch meta for multiple click IDs in a single query.
	 *
	 * Returns a nested array keyed by click_id, each containing
	 * an associative array of meta_key => meta_value.
	 *
	 * @since 2.1.0
	 *
	 * @param int[]  $click_ids  Array of click record IDs.
	 * @param string $meta_table Fully qualified meta table name.
	 * @return array<int, array<string, string>> click_id => [meta_key => meta_value].
	 */
	private function get_batch_click_meta( array $click_ids, string $meta_table ): array {
		if ( empty( $click_ids ) ) {
			return array();
		}

		$placeholders = implode( ', ', array_fill( 0, count( $click_ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $this->wpdb->get_results(
			$this->wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
				"SELECT click_id, meta_key, meta_value FROM %i WHERE click_id IN ({$placeholders})",
				array_merge( array( $meta_table ), $click_ids )
			)
		);

		$grouped = array();

		if ( ! empty( $rows ) ) {
			foreach ( $rows as $row ) {
				$cid = (int) $row->click_id;
				if ( ! isset( $grouped[ $cid ] ) ) {
					$grouped[ $cid ] = array();
				}
				$grouped[ $cid ][ $row->meta_key ] = $row->meta_value;
			}
		}

		return $grouped;
	}

	/**
	 * Check if the ThirstyAffiliates click tracking table exists.
	 *
	 * Result is cached for the lifetime of this adapter instance.
	 *
	 * @since 2.1.0
	 * @return bool
	 */
	private function clicks_table_exists(): bool {
		if ( null !== $this->click_table_exists ) {
			return $this->click_table_exists;
		}

		$table = $this->get_clicks_table_name();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$result = $this->wpdb->get_var(
			$this->wpdb->prepare(
				'SHOW TABLES LIKE %s',
				$table
			)
		);

		$this->click_table_exists = ( $result === $table );

		return $this->click_table_exists;
	}

	/**
	 * Get the fully-qualified clicks table name.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	private function get_clicks_table_name(): string {
		return $this->wpdb->prefix . self::TABLE_CLICKS;
	}

	/**
	 * Get the fully-qualified click meta table name.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	private function get_clicks_meta_table_name(): string {
		return $this->wpdb->prefix . self::TABLE_CLICKS_META;
	}

	/**
	 * Build SQL IN-clause placeholders for migratable statuses.
	 *
	 * Returns a string like '%s, %s' for use in prepared queries.
	 *
	 * @since 2.1.0
	 * @return string
	 */
	private function get_status_placeholders(): string {
		return implode( ', ', array_fill( 0, count( self::MIGRATABLE_STATUSES ), '%s' ) );
	}
}
