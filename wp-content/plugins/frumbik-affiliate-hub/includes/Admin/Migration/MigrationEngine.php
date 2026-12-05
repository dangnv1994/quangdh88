<?php
/**
 * Migration Engine
 *
 * Core batch processing engine that imports affiliate links, categories, and
 * click data from any source plugin via an AdapterInterface implementation.
 *
 * Supports three conflict resolution modes (skip / rename / overwrite),
 * migration tracking via post meta, dry-run preview, and full rollback.
 *
 * @package    AffiliateHub
 * @subpackage Admin\Migration
 * @since      2.1.0
 */

namespace Frumbik\AffiliateHub\Admin\Migration;

use Frumbik\AffiliateHub\Admin\Migration\Adapters\AdapterInterface;
use Frumbik\AffiliateHub\Core\Constants;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class MigrationEngine
 *
 * Orchestrates the import of data from a third-party plugin into Affiliate Hub.
 * Works in batches to avoid memory and timeout issues on large datasets.
 *
 * @since 2.1.0
 */
class MigrationEngine {

	/**
	 * The source adapter providing normalized data.
	 *
	 * @since 2.1.0
	 * @var AdapterInterface
	 */
	private AdapterInterface $adapter;

	/**
	 * Maps source link IDs to newly created Affiliate Hub post IDs.
	 *
	 * Populated during import_links_batch() and consumed by import_clicks_batch().
	 *
	 * @since 2.1.0
	 * @var array<int, int> old_id => new_post_id
	 */
	private array $id_map = array();

	/**
	 * Accumulated import results.
	 *
	 * @since 2.1.0
	 * @var array{created: int, skipped: int, errors: int, error_details: array}
	 */
	private array $results = array(
		'created'       => 0,
		'skipped'       => 0,
		'errors'        => 0,
		'error_details' => array(),
	);

	/**
	 * Cached set of source IDs that are already migrated.
	 *
	 * Populated once per batch via load_migrated_source_ids() to avoid
	 * N+1 meta_query lookups in find_already_migrated().
	 *
	 * @since 2.1.0
	 * @var array<int, int>|null source_id => post_id, or null if not loaded.
	 */
	private ?array $migrated_source_ids_cache = null;

	/**
	 * Valid conflict resolution modes.
	 *
	 * @since 2.1.0
	 * @var array
	 */
	const CONFLICT_MODES = array( 'skip', 'rename', 'overwrite' );

	/**
	 * Constructor.
	 *
	 * @since 2.1.0
	 *
	 * @param AdapterInterface $adapter Source adapter instance.
	 */
	public function __construct( AdapterInterface $adapter ) {
		$this->adapter = $adapter;
	}

	/**
	 * Preview what the import would do without writing any data.
	 *
	 * Fetches a limited batch of links from the source and checks each against
	 * existing data, reporting which would be created, skipped, or renamed.
	 *
	 * @since 2.1.0
	 *
	 * @param int    $limit       Maximum number of links to preview. Default 20.
	 * @param string $slug_prefix Optional prefix to prepend to slugs for conflict detection. Default ''.
	 * @return array{
	 *     source_id: string,
	 *     source_name: string,
	 *     summary: array{links: int, categories: int, clicks: int},
	 *     preview_links: array,
	 *     conflicts: array
	 * }
	 */
	public function preview( int $limit = 20, string $slug_prefix = '' ): array {
		$summary = $this->adapter->get_summary();
		$links   = $this->adapter->fetch_links( 0, $limit );

		$preview_links = array();
		$conflicts     = array();

		foreach ( $links as $link ) {
			$check_slug = \sanitize_title( $slug_prefix . $link['slug'] );
			$existing   = $this->find_existing_post_by_slug( $check_slug );
			$status     = 'will_create';

			if ( $existing ) {
				$status      = 'conflict';
				$conflicts[] = array(
					'source_id'        => $link['source_id'],
					'title'            => $link['title'],
					'slug'             => $link['slug'],
					'existing_post_id' => $existing->ID,
					'existing_title'   => $existing->post_title,
				);
			}

			// Check if already migrated.
			$already_migrated = $this->find_already_migrated( $link['source_id'] );
			if ( $already_migrated ) {
				$status = 'already_migrated';
			}

			$preview_links[] = array(
				'source_id'       => $link['source_id'],
				'title'           => $link['title'],
				'slug'            => $link['slug'],
				'destination_url' => $link['destination_url'],
				'redirect_type'   => $link['redirect_type'],
				'status'          => $status,
				'categories'      => $link['categories'],
				'created_at'      => $link['created_at'],
			);
		}

		return array(
			'source_id'     => $this->adapter->get_source_id(),
			'source_name'   => $this->adapter->get_source_name(),
			'summary'       => $summary,
			'preview_links' => $preview_links,
			'conflicts'     => $conflicts,
		);
	}

	/**
	 * Import categories from the source plugin.
	 *
	 * Creates terms in the affiliate_hub_category taxonomy. Handles parent/child
	 * relationships by processing parents first. Skips categories that already
	 * exist (matched by slug).
	 *
	 * @since 2.1.0
	 *
	 * @return array{
	 *     created: int,
	 *     skipped: int,
	 *     errors: int,
	 *     term_map: array<int, int>
	 * } Results including old_term_id => new_term_id map.
	 */
	public function import_categories(): array {
		$categories = $this->adapter->fetch_categories();
		$term_map   = array(); // source_term_id => new_term_id.
		$created    = 0;
		$skipped    = 0;
		$errors     = 0;

		// Sort so parents come first (parent_id = 0 before children).
		usort(
			$categories,
			function ( $a, $b ) {
				return $a['parent_id'] <=> $b['parent_id'];
			}
		);

		foreach ( $categories as $cat ) {
			$source_term_id = absint( $cat['source_term_id'] );
			$name           = sanitize_text_field( $cat['name'] );
			$slug           = sanitize_title( $cat['slug'] );
			$description    = sanitize_textarea_field( $cat['description'] ?? '' );

			// Determine parent in our taxonomy.
			$parent = 0;
			if ( ! empty( $cat['parent_id'] ) && isset( $term_map[ $cat['parent_id'] ] ) ) {
				$parent = $term_map[ $cat['parent_id'] ];
			}

			// Check if a term with this slug already exists.
			$existing = term_exists( $slug, Constants::TAXONOMY_AFFILIATE_CATEGORY );

			if ( $existing ) {
				$term_map[ $source_term_id ] = absint( is_array( $existing ) ? $existing['term_id'] : $existing );
				++$skipped;
				continue;
			}

			$result = wp_insert_term(
				$name,
				Constants::TAXONOMY_AFFILIATE_CATEGORY,
				array(
					'slug'        => $slug,
					'description' => $description,
					'parent'      => $parent,
				)
			);

			if ( is_wp_error( $result ) ) {
				// If the error is 'term_exists', map it anyway.
				if ( $result->get_error_code() === 'term_exists' ) {
					$existing_id                 = absint( $result->get_error_data() );
					$term_map[ $source_term_id ] = $existing_id;
					++$skipped;
				} else {
					++$errors;
				}
				continue;
			}

			$term_map[ $source_term_id ] = absint( $result['term_id'] );
			++$created;
		}

		return array(
			'created'  => $created,
			'skipped'  => $skipped,
			'errors'   => $errors,
			'term_map' => $term_map,
		);
	}

	/**
	 * Import one batch of links from the source plugin.
	 *
	 * For each link: creates a new affiliate_hub_link CPT post, sets all core
	 * meta fields, assigns categories, and stores migration tracking metadata.
	 *
	 * @since 2.1.0
	 *
	 * @param int    $offset        Number of links to skip in the source.
	 * @param int    $batch_size    Number of links to process. Default 50.
	 * @param string $conflict_mode How to handle slug conflicts: 'skip', 'rename', 'overwrite'. Default 'skip'.
	 * @param array  $term_map      Optional mapping of source_term_id => new_term_id from import_categories().
	 * @return array{
	 *     created: int,
	 *     skipped: int,
	 *     errors: int,
	 *     error_details: array,
	 *     id_map: array<int, int>,
	 *     has_more: bool
	 * }
	 */
	public function import_links_batch( int $offset, int $batch_size = 50, string $conflict_mode = 'skip', array $term_map = array(), string $slug_prefix = '' ): array {
		if ( ! in_array( $conflict_mode, self::CONFLICT_MODES, true ) ) {
			$conflict_mode = 'skip';
		}

		// Pre-load all migrated source IDs to avoid N+1 queries.
		$this->load_migrated_source_ids();

		$links       = $this->adapter->fetch_links( $offset, $batch_size );
		$batch_created = 0;
		$batch_skipped = 0;
		$batch_errors  = 0;
		$batch_error_details = array();
		$batch_id_map = array();

		foreach ( $links as $link ) {
			$result = $this->import_single_link( $link, $conflict_mode, $term_map, $slug_prefix );

			if ( $result['status'] === 'created' || $result['status'] === 'overwritten' ) {
				++$batch_created;
				$batch_id_map[ $link['source_id'] ] = $result['post_id'];
				$this->id_map[ $link['source_id'] ]  = $result['post_id'];
			} elseif ( $result['status'] === 'skipped' ) {
				++$batch_skipped;
			} elseif ( $result['status'] === 'error' ) {
				++$batch_errors;
				$batch_error_details[] = array(
					'source_id' => $link['source_id'],
					'title'     => $link['title'],
					'message'   => $result['message'],
				);
			}
		}

		// Accumulate totals.
		$this->results['created'] += $batch_created;
		$this->results['skipped'] += $batch_skipped;
		$this->results['errors']  += $batch_errors;
		$this->results['error_details'] = array_merge( $this->results['error_details'], $batch_error_details );

		// Flush rewrite rules so imported links get proper routing.
		if ( $batch_created > 0 ) {
			\set_transient( 'frumbik_flush_rewrite_rules', true, HOUR_IN_SECONDS );
		}

		// Determine if there are more links to process.
		$total_links = $this->adapter->count_links();
		$has_more    = ( $offset + $batch_size ) < $total_links;

		return array(
			'created'       => $batch_created,
			'skipped'       => $batch_skipped,
			'errors'        => $batch_errors,
			'error_details' => $batch_error_details,
			'id_map'        => $batch_id_map,
			'has_more'      => $has_more,
		);
	}

	/**
	 * Import a single link into Affiliate Hub.
	 *
	 * @since 2.1.0
	 *
	 * @param array  $link          Normalized link data from the adapter.
	 * @param string $conflict_mode Conflict resolution mode.
	 * @param array  $term_map      Source term ID => new term ID mapping.
	 * @param string $slug_prefix   Optional prefix to prepend to slug (with trailing dash).
	 * @return array{status: string, post_id: int, message: string}
	 */
	private function import_single_link( array $link, string $conflict_mode, array $term_map, string $slug_prefix = '' ): array {
		$source_id = absint( $link['source_id'] );

		// Check if already migrated from this source.
		$already_migrated = $this->find_already_migrated( $source_id );
		if ( $already_migrated ) {
			return array(
				'status'  => 'skipped',
				'post_id' => $already_migrated,
				'message' => 'Already migrated.',
			);
		}

		// Sanitize inputs. Apply slug prefix if provided (e.g., "imported-" + "wawka" → "imported-wawka").
		$title           = sanitize_text_field( $link['title'] );
		$slug            = sanitize_title( $slug_prefix . $link['slug'] );
		$destination_url = esc_url_raw( $link['destination_url'] );
		$status          = in_array( $link['status'], array( 'publish', 'draft', 'pending', 'private' ), true )
			? $link['status']
			: 'publish';

		if ( empty( $destination_url ) ) {
			return array(
				'status'  => 'error',
				'post_id' => 0,
				'message' => 'Empty destination URL.',
			);
		}

		// Handle slug conflicts.
		$existing = $this->find_existing_post_by_slug( $slug );

		if ( $existing ) {
			switch ( $conflict_mode ) {
				case 'skip':
					return array(
						'status'  => 'skipped',
						'post_id' => 0,
						'message' => sprintf( 'Slug "%s" already exists (post #%d).', $slug, $existing->ID ),
					);

				case 'rename':
					$slug = $this->generate_unique_slug( $slug );
					break;

				case 'overwrite':
					// Delete the existing post so we can take its slug.
					wp_delete_post( $existing->ID, true );
					break;
			}
		}

		// Validate redirect type.
		$redirect_type = $this->sanitize_redirect_type( $link['redirect_type'] ?? '301' );

		// Validate and sanitize datetime fields.
		$datetime_pattern = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';
		$now              = \current_time( 'mysql' );

		$post_date = $link['created_at'] ?? '';
		if ( empty( $post_date ) || ! \preg_match( $datetime_pattern, $post_date ) ) {
			$post_date = $now;
		}

		$post_modified = $link['updated_at'] ?? '';
		if ( empty( $post_modified ) || ! \preg_match( $datetime_pattern, $post_modified ) ) {
			$post_modified = $now;
		}

		// Create the post. Use edit_date => true to preserve original timestamps.
		$post_data = array(
			'post_type'         => Constants::POST_TYPE_AFFILIATE_LINK,
			'post_title'        => $title,
			'post_name'         => $slug,
			'post_status'       => $status,
			'post_date'         => $post_date,
			'post_modified'     => $post_modified,
			'post_modified_gmt' => \get_gmt_from_date( $post_modified ),
			'edit_date'         => true,
		);

		$post_id = wp_insert_post( $post_data, true );

		if ( is_wp_error( $post_id ) ) {
			return array(
				'status'  => 'error',
				'post_id' => 0,
				'message' => $post_id->get_error_message(),
			);
		}

		// ──────────────────────────────────────────────────────────────────
		// Core meta fields (always used by Affiliate Hub).
		// ──────────────────────────────────────────────────────────────────
		update_post_meta( $post_id, Constants::META_DESTINATION_URL, $destination_url );
		update_post_meta( $post_id, Constants::META_REDIRECT_TYPE, $redirect_type );
		update_post_meta( $post_id, Constants::META_NOFOLLOW, (bool) ( $link['nofollow'] ?? false ) );
		update_post_meta( $post_id, Constants::META_SPONSORED, (bool) ( $link['sponsored'] ?? false ) );
		update_post_meta( $post_id, Constants::META_NEW_WINDOW, (bool) ( $link['new_window'] ?? false ) );
		update_post_meta( $post_id, Constants::META_FORWARD_PARAMS, (bool) ( $link['forward_params'] ?? false ) );

		// Compute the full slug path (prefix/slug) for our routing system.
		// Use the actual post_name from WP (wp_insert_post may change slug via wp_unique_post_slug).
		$link_prefix = get_option( Constants::OPTION_LINK_PREFIX, 'go' );
		$actual_slug = get_post_field( 'post_name', $post_id );
		$full_slug   = $link_prefix . '/' . $actual_slug;
		update_post_meta( $post_id, Constants::META_FULL_SLUG, $full_slug );
		update_post_meta( $post_id, Constants::META_CUSTOM_PREFIX, $link_prefix );

		// Initialize click counters to zero.
		update_post_meta( $post_id, Constants::META_CLICK_COUNT, 0 );
		update_post_meta( $post_id, Constants::META_UNIQUE_CLICKS, 0 );

		// ──────────────────────────────────────────────────────────────────
		// Preserved meta (not currently used, saved for future features).
		// ──────────────────────────────────────────────────────────────────
		if ( ! empty( $link['css_classes'] ) ) {
			update_post_meta( $post_id, '_frumbik_css_classes', sanitize_text_field( $link['css_classes'] ) );
		}

		if ( ! empty( $link['rel_tags'] ) ) {
			update_post_meta( $post_id, '_frumbik_rel_tags', sanitize_text_field( $link['rel_tags'] ) );
		}

		if ( ! empty( $link['uncloak'] ) ) {
			update_post_meta( $post_id, '_frumbik_uncloak', (bool) $link['uncloak'] );
		}

		if ( ! empty( $link['expire'] ) ) {
			update_post_meta( $post_id, '_frumbik_link_expire', sanitize_text_field( $link['expire'] ) );
		}

		if ( ! empty( $link['image_ids'] ) && is_array( $link['image_ids'] ) ) {
			update_post_meta( $post_id, '_frumbik_image_ids', array_map( 'absint', $link['image_ids'] ) );
		}

		if ( ! empty( $link['inserted_to'] ) && is_array( $link['inserted_to'] ) ) {
			update_post_meta( $post_id, '_frumbik_inserted_to', array_map( 'absint', $link['inserted_to'] ) );
		}

		// ──────────────────────────────────────────────────────────────────
		// Category assignment.
		// ──────────────────────────────────────────────────────────────────
		if ( ! empty( $link['categories'] ) && is_array( $link['categories'] ) && ! empty( $term_map ) ) {
			$new_term_ids = array();
			foreach ( $link['categories'] as $source_term_id ) {
				if ( isset( $term_map[ $source_term_id ] ) ) {
					$new_term_ids[] = absint( $term_map[ $source_term_id ] );
				}
			}
			if ( ! empty( $new_term_ids ) ) {
				wp_set_object_terms( $post_id, $new_term_ids, Constants::TAXONOMY_AFFILIATE_CATEGORY );
			}
		}

		// ──────────────────────────────────────────────────────────────────
		// Migration tracking metadata.
		// ──────────────────────────────────────────────────────────────────
		update_post_meta( $post_id, Constants::META_MIGRATED_FROM, $this->adapter->get_source_id() );
		update_post_meta( $post_id, Constants::META_MIGRATED_ORIGINAL_ID, $source_id );
		update_post_meta( $post_id, Constants::META_MIGRATED_AT, current_time( 'mysql' ) );

		$result_status = ( $conflict_mode === 'overwrite' && $existing ) ? 'overwritten' : 'created';

		return array(
			'status'  => $result_status,
			'post_id' => $post_id,
			'message' => '',
		);
	}

	/**
	 * Import a batch of click records from the source plugin.
	 *
	 * Click records are mapped from source link IDs to new Affiliate Hub post IDs
	 * using the id_map built during import_links_batch(). Click records for
	 * unmapped links are skipped.
	 *
	 * @since 2.1.0
	 *
	 * @param int $offset     Number of click records to skip.
	 * @param int $batch_size Number of records to process. Default 100.
	 * @return array{imported: int, skipped: int, errors: int, has_more: bool}
	 */
	public function import_clicks_batch( int $offset, int $batch_size = 100 ): array {
		global $wpdb;

		$table_name = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

		// Verify clicks table exists.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check.
		$table_exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_name ) ) === $table_name;

		if ( ! $table_exists ) {
			return array(
				'imported' => 0,
				'skipped'  => 0,
				'errors'   => 0,
				'has_more' => false,
			);
		}

		// Build the complete id_map from meta if not already populated.
		if ( empty( $this->id_map ) ) {
			$this->rebuild_id_map();
		}

		$imported       = 0;
		$skipped        = 0;
		$errors         = 0;
		$processed      = 0;

		// Iterate over all source link IDs in the map.
		$source_link_ids = array_keys( $this->id_map );

		if ( empty( $source_link_ids ) ) {
			return array(
				'imported' => 0,
				'skipped'  => 0,
				'errors'   => 0,
				'has_more' => false,
			);
		}

		// Fetch clicks across all mapped links using global offset.
		// We iterate per source link ID, pulling clicks in sub-batches.
		// For simplicity with the global offset, we use a single-pass approach:
		// fetch all link IDs in order and distribute the global offset.
		$remaining_offset = $offset;
		$remaining_limit  = $batch_size;

		foreach ( $source_link_ids as $source_link_id ) {
			if ( $remaining_limit <= 0 ) {
				break;
			}

			$new_post_id = $this->id_map[ $source_link_id ];

			// Determine how many clicks this source link has to decide skip/fetch.
			$clicks = $this->adapter->fetch_clicks( $source_link_id, $remaining_offset, $remaining_limit );

			// If offset is being consumed by this link's records, we may need to
			// skip. But since fetch_clicks handles its own offset internally
			// per-link, we pass 0 and use global tracking.
			// Simpler approach: let the caller iterate per-link externally,
			// or accept a flat batch. We'll use a flat approach.
			if ( empty( $clicks ) ) {
				continue;
			}

			foreach ( $clicks as $click ) {
				$result = $this->import_single_click( $click, $new_post_id, $table_name );

				if ( $result === true ) {
					++$imported;
				} elseif ( $result === false ) {
					++$errors;
				} else {
					++$skipped;
				}

				++$processed;
			}
		}

		// Update click count meta for each imported link so counters reflect reality.
		if ( $imported > 0 ) {
			foreach ( $this->id_map as $source_link_id => $new_post_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$count = (int) $wpdb->get_var(
					$wpdb->prepare(
						"SELECT COUNT(*) FROM %i WHERE link_id = %d",
						$table_name,
						$new_post_id
					)
				);
				\update_post_meta( $new_post_id, Constants::META_CLICK_COUNT, $count );
			}
		}

		$total_clicks = $this->adapter->count_clicks();
		$has_more     = ( $offset + $batch_size ) < $total_clicks;

		return array(
			'imported' => $imported,
			'skipped'  => $skipped,
			'errors'   => $errors,
			'has_more' => $has_more,
		);
	}

	/**
	 * Import a single click record into the affiliate_hub_link_clicks table.
	 *
	 * @since 2.1.0
	 *
	 * @param array  $click      Normalized click data from the adapter.
	 * @param int    $new_post_id The new Affiliate Hub post ID.
	 * @param string $table_name  Full table name with prefix.
	 * @return bool|null True on success, false on error, null if skipped.
	 */
	private function import_single_click( array $click, int $new_post_id, string $table_name ) {
		global $wpdb;

		$clicked_at = $click['clicked_at'] ?? '';

		// Validate datetime format.
		if ( empty( $clicked_at ) || '0000-00-00 00:00:00' === $clicked_at ) {
			return null; // Skip invalid dates.
		}

		if ( ! \preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $clicked_at ) ) {
			return null; // Skip malformed datetime.
		}

		$ip_address = '';
		if ( ! empty( $click['ip_address'] ) ) {
			$ip_address = \sanitize_text_field( $click['ip_address'] );
			if ( ! \filter_var( $ip_address, FILTER_VALIDATE_IP ) ) {
				$ip_address = '';
			}
		}

		$user_agent = ! empty( $click['user_agent'] )
			? \substr( \sanitize_text_field( $click['user_agent'] ), 0, 1000 )
			: '';

		$referer = ! empty( $click['referer'] )
			? \substr( \esc_url_raw( $click['referer'] ), 0, 500 )
			: '';

		// Deduplication check: skip if this click already exists (idempotent re-run).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE link_id = %d AND clicked_at = %s AND ip_address = %s",
				$table_name,
				$new_post_id,
				$clicked_at,
				$ip_address
			)
		);

		if ( (int) $existing > 0 ) {
			return null; // Already imported, skip.
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Bulk click import; no WP API available for custom tables.
		$result = $wpdb->insert(
			$table_name,
			array(
				'link_id'    => $new_post_id,
				'ip_address' => $ip_address,
				'user_agent' => $user_agent,
				'referer'    => $referer,
				'clicked_at' => $clicked_at,
			),
			array( '%d', '%s', '%s', '%s', '%s' )
		);

		return $result !== false;
	}

	/**
	 * Get the accumulated import results.
	 *
	 * @since 2.1.0
	 *
	 * @return array{created: int, skipped: int, errors: int, error_details: array}
	 */
	public function get_results(): array {
		return $this->results;
	}

	/**
	 * Get the current source-to-new ID mapping.
	 *
	 * @since 2.1.0
	 *
	 * @return array<int, int> source_id => new_post_id
	 */
	public function get_id_map(): array {
		return $this->id_map;
	}

	/**
	 * Set the ID map externally (e.g., when resuming a multi-request import).
	 *
	 * @since 2.1.0
	 *
	 * @param array<int, int> $id_map source_id => new_post_id mapping.
	 */
	public function set_id_map( array $id_map ): void {
		$this->id_map = $id_map;
	}

	/**
	 * Roll back all posts imported from this adapter's source.
	 *
	 * Finds all affiliate_hub_link posts tagged with this adapter's source ID
	 * via the _frumbik_migrated_from meta key and permanently deletes them.
	 *
	 * @since 2.1.0
	 *
	 * @return int Number of posts deleted.
	 */
	public function rollback(): int {
		global $wpdb;

		$source_id    = $this->adapter->get_source_id();
		$clicks_table = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
		$deleted      = 0;
		$page         = 1;

		do {
			$posts = get_posts(
				array(
					'post_type'      => Constants::POST_TYPE_AFFILIATE_LINK,
					'post_status'    => 'any',
					'posts_per_page' => 100,
					'paged'          => $page,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required for migration rollback; runs only on admin action.
						array(
							'key'   => Constants::META_MIGRATED_FROM,
							'value' => $source_id,
						),
					),
					'fields'         => 'ids',
				)
			);

			if ( empty( $posts ) ) {
				break;
			}

			foreach ( $posts as $post_id ) {
				// Delete associated click records before removing the post.
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->delete( $clicks_table, array( 'link_id' => $post_id ), array( '%d' ) );

				$result = wp_delete_post( $post_id, true );
				if ( $result ) {
					++$deleted;
				}
			}

			// Do not increment page: we are deleting posts, so the next query
			// with paged=1 will return the next batch automatically.
		} while ( ! empty( $posts ) );

		// Clean up the ID map.
		$this->id_map = array();
		$this->results = array(
			'created'       => 0,
			'skipped'       => 0,
			'errors'        => 0,
			'error_details' => array(),
		);

		return $deleted;
	}

	/**
	 * Find an existing affiliate_hub_link post by slug.
	 *
	 * @since 2.1.0
	 *
	 * @param string $slug The post_name to search for.
	 * @return \WP_Post|null The existing post or null.
	 */
	private function find_existing_post_by_slug( string $slug ): ?\WP_Post {
		$existing = get_posts(
			array(
				'post_type'      => Constants::POST_TYPE_AFFILIATE_LINK,
				'post_status'    => 'any',
				'name'           => $slug,
				'posts_per_page' => 1,
			)
		);

		return ! empty( $existing ) ? $existing[0] : null;
	}

	/**
	 * Find a post already migrated from this source with the given original ID.
	 *
	 * Uses the pre-loaded cache when available to avoid per-link meta_query.
	 *
	 * @since 2.1.0
	 *
	 * @param int $source_id The original ID in the source plugin.
	 * @return int|null The existing post ID, or null if not found.
	 */
	private function find_already_migrated( int $source_id ): ?int {
		// Use cached data if available (batch import path).
		if ( null !== $this->migrated_source_ids_cache ) {
			return $this->migrated_source_ids_cache[ $source_id ] ?? null;
		}

		// Fallback for preview() and other non-batch callers.
		$posts = get_posts(
			array(
				'post_type'      => Constants::POST_TYPE_AFFILIATE_LINK,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Single-row lookup by indexed meta key during migration.
					'relation' => 'AND',
					array(
						'key'   => Constants::META_MIGRATED_FROM,
						'value' => $this->adapter->get_source_id(),
					),
					array(
						'key'   => Constants::META_MIGRATED_ORIGINAL_ID,
						'value' => $source_id,
						'type'  => 'NUMERIC',
					),
				),
				'fields'         => 'ids',
			)
		);

		return ! empty( $posts ) ? \absint( $posts[0] ) : null;
	}

	/**
	 * Pre-load all migrated source IDs for this adapter into a lookup cache.
	 *
	 * Runs a single paginated query instead of one per link. Populates
	 * $this->migrated_source_ids_cache with source_id => post_id.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	private function load_migrated_source_ids(): void {
		if ( null !== $this->migrated_source_ids_cache ) {
			return; // Already loaded.
		}

		$this->migrated_source_ids_cache = array();
		$source_id = $this->adapter->get_source_id();
		$page      = 1;

		do {
			$posts = get_posts(
				array(
					'post_type'      => Constants::POST_TYPE_AFFILIATE_LINK,
					'post_status'    => 'any',
					'posts_per_page' => 200,
					'paged'          => $page,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One-time bulk load for batch migration.
						array(
							'key'   => Constants::META_MIGRATED_FROM,
							'value' => $source_id,
						),
					),
					'fields'         => 'ids',
				)
			);

			foreach ( $posts as $post_id ) {
				$original_id = \get_post_meta( $post_id, Constants::META_MIGRATED_ORIGINAL_ID, true );
				if ( $original_id ) {
					$this->migrated_source_ids_cache[ \absint( $original_id ) ] = \absint( $post_id );
				}
			}

			++$page;
		} while ( ! empty( $posts ) );
	}

	/**
	 * Generate a unique slug by appending a numeric suffix.
	 *
	 * Tries -2, -3, -4, etc. until a free slug is found.
	 *
	 * @since 2.1.0
	 *
	 * @param string $base_slug The original slug that has a conflict.
	 * @return string A unique slug.
	 */
	private function generate_unique_slug( string $base_slug ): string {
		$suffix = 2;
		$max_attempts = 100;

		do {
			$candidate = $base_slug . '-' . $suffix;
			$existing  = $this->find_existing_post_by_slug( $candidate );
			++$suffix;
		} while ( $existing && $suffix <= $max_attempts );

		return $candidate;
	}

	/**
	 * Sanitize and validate a redirect type string.
	 *
	 * @since 2.1.0
	 *
	 * @param string $type Raw redirect type from source.
	 * @return string Valid redirect type ('301', '302', or '307').
	 */
	private function sanitize_redirect_type( string $type ): string {
		$valid = array(
			Constants::REDIRECT_301,
			Constants::REDIRECT_302,
			Constants::REDIRECT_307,
		);

		// Handle 'global' values from ThirstyAffiliates (use site default).
		if ( $type === 'global' || empty( $type ) ) {
			return get_option( Constants::OPTION_REDIRECT_TYPE, Constants::REDIRECT_301 );
		}

		return in_array( $type, $valid, true ) ? $type : Constants::REDIRECT_301;
	}

	/**
	 * Rebuild the ID map from existing migration meta data.
	 *
	 * Useful when resuming an import across multiple HTTP requests where the
	 * in-memory id_map was lost.
	 *
	 * @since 2.1.0
	 */
	private function rebuild_id_map(): void {
		$source_id = $this->adapter->get_source_id();
		$page      = 1;

		do {
			$posts = get_posts(
				array(
					'post_type'      => Constants::POST_TYPE_AFFILIATE_LINK,
					'post_status'    => 'any',
					'posts_per_page' => 200,
					'paged'          => $page,
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Required to rebuild migration map; admin-only operation.
						array(
							'key'   => Constants::META_MIGRATED_FROM,
							'value' => $source_id,
						),
					),
					'fields'         => 'ids',
				)
			);

			foreach ( $posts as $post_id ) {
				$original_id = get_post_meta( $post_id, Constants::META_MIGRATED_ORIGINAL_ID, true );
				if ( $original_id ) {
					$this->id_map[ absint( $original_id ) ] = absint( $post_id );
				}
			}

			++$page;
		} while ( ! empty( $posts ) );
	}
}
