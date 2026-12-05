<?php
/**
 * Comparison Tables CRUD
 *
 * Database operations for comparisons, comparison items, and
 * post-product tracking. All queries use $wpdb->prepare().
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\DB
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\DB;

use Frumbik\AffiliateHub\Core\Constants;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * CRUD operations for amazon_comparisons, amazon_comparison_items,
 * and amazon_post_products tables.
 */
class ComparisonDB {

	// ──────────────────────────────────────────────
	//  COMPARISONS CRUD
	// ──────────────────────────────────────────────

	/**
	 * Create a comparison table.
	 *
	 * @param array $data {
	 *     @type string $title       Required. Comparison title.
	 *     @type string $slug        Optional. Auto-generated from title if empty.
	 *     @type string $description Optional.
	 *     @type string $layout      Optional. Default 'table'.
	 *     @type string $fields_json Optional. JSON-encoded field config.
	 *     @type int    $created_by  Optional. User ID. Default current user.
	 * }
	 * @return int Inserted row ID, or 0 on failure.
	 */
	public function create_comparison( array $data ): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;
		$now   = \gmdate( 'Y-m-d H:i:s' );

		$title       = isset( $data['title'] ) ? \sanitize_text_field( $data['title'] ) : '';
		$slug        = ! empty( $data['slug'] ) ? \sanitize_title( $data['slug'] ) : $this->generate_unique_slug( $title );
		$description = isset( $data['description'] ) ? \sanitize_textarea_field( $data['description'] ) : '';
		$layout      = isset( $data['layout'] ) ? \sanitize_text_field( $data['layout'] ) : 'table';
		$fields_json = isset( $data['fields_json'] ) ? $data['fields_json'] : '';
		$created_by  = isset( $data['created_by'] ) ? \absint( $data['created_by'] ) : \get_current_user_id();

		if ( '' === $title ) {
			return 0;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert.
		$result = $wpdb->insert(
			$table,
			array(
				'title'       => $title,
				'slug'        => $slug,
				'description' => $description,
				'layout'      => $layout,
				'fields_json' => $fields_json,
				'created_by'  => $created_by,
				'is_active'   => 1,
				'created_at'  => $now,
				'updated_at'  => $now,
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s', '%s' )
		);

		if ( false === $result ) {
			return 0;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Get a single comparison by ID.
	 *
	 * @param int $id Comparison ID.
	 * @return object|null Row object or null.
	 */
	public function get_comparison( int $id ): ?object {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single lookup on custom table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d LIMIT 1',
				$table,
				$id
			)
		);

		return $row ?: null;
	}

	/**
	 * Get a single comparison by slug.
	 *
	 * @param string $slug Comparison slug.
	 * @return object|null Row object or null.
	 */
	public function get_comparison_by_slug( string $slug ): ?object {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single lookup on custom table.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE slug = %s LIMIT 1',
				$table,
				\sanitize_title( $slug )
			)
		);

		return $row ?: null;
	}

	/**
	 * Get a paginated list of comparisons.
	 *
	 * @param array $args {
	 *     @type int    $page     Page number (1-based). Default 1.
	 *     @type int    $per_page Items per page. Default 20.
	 *     @type string $orderby  Column to sort by. Default 'created_at'.
	 *     @type string $order    ASC or DESC. Default 'DESC'.
	 *     @type int    $is_active Filter by active status. Default -1 (all).
	 * }
	 * @return array Array of row objects.
	 */
	public function get_comparisons( array $args = array() ): array {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;

		$page      = isset( $args['page'] ) ? max( 1, \absint( $args['page'] ) ) : 1;
		$per_page  = isset( $args['per_page'] ) ? max( 1, min( 100, \absint( $args['per_page'] ) ) ) : 20;
		$order     = isset( $args['order'] ) && 'ASC' === strtoupper( $args['order'] ) ? 'ASC' : 'DESC';
		$is_active = isset( $args['is_active'] ) ? (int) $args['is_active'] : -1;
		$offset    = ( $page - 1 ) * $per_page;

		// Whitelist orderby column.
		$allowed_orderby = array( 'id', 'title', 'slug', 'created_at', 'updated_at' );
		$orderby         = isset( $args['orderby'] ) && in_array( $args['orderby'], $allowed_orderby, true )
			? $args['orderby']
			: 'created_at';

		$where = '';
		if ( -1 !== $is_active ) {
			$where = $wpdb->prepare( ' WHERE is_active = %d', $is_active );
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Paginated listing of custom table.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $where built via prepare(); $orderby/$order whitelisted.
				"SELECT * FROM %i{$where} ORDER BY %i {$order} LIMIT %d OFFSET %d",
				$table,
				$orderby,
				$per_page,
				$offset
			)
		);

		return \is_array( $rows ) ? $rows : array();
	}

	/**
	 * Update a comparison.
	 *
	 * @param int   $id   Comparison ID.
	 * @param array $data Columns to update (title, slug, description, layout, fields_json, is_active).
	 * @return bool True on success.
	 */
	public function update_comparison( int $id, array $data ): bool {
		global $wpdb;

		$table   = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;
		$updates = array();
		$formats = array();

		$allowed = array(
			'title'       => '%s',
			'slug'        => '%s',
			'description' => '%s',
			'layout'      => '%s',
			'fields_json' => '%s',
			'is_active'   => '%d',
		);

		foreach ( $allowed as $col => $fmt ) {
			if ( ! array_key_exists( $col, $data ) ) {
				continue;
			}

			if ( 'title' === $col ) {
				$updates[ $col ] = \sanitize_text_field( $data[ $col ] );
			} elseif ( 'slug' === $col ) {
				$updates[ $col ] = \sanitize_title( $data[ $col ] );
			} elseif ( 'description' === $col ) {
				$updates[ $col ] = \sanitize_textarea_field( $data[ $col ] );
			} elseif ( 'layout' === $col ) {
				$updates[ $col ] = \sanitize_text_field( $data[ $col ] );
			} elseif ( 'is_active' === $col ) {
				$updates[ $col ] = \absint( $data[ $col ] );
			} else {
				$updates[ $col ] = $data[ $col ];
			}

			$formats[] = $fmt;
		}

		if ( empty( $updates ) ) {
			return false;
		}

		$updates['updated_at'] = \gmdate( 'Y-m-d H:i:s' );
		$formats[]             = '%s';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table update.
		$result = $wpdb->update(
			$table,
			$updates,
			array( 'id' => $id ),
			$formats,
			array( '%d' )
		);

		return false !== $result;
	}

	/**
	 * Delete a comparison and all its items (cascade).
	 *
	 * @param int $id Comparison ID.
	 * @return bool True on success.
	 */
	public function delete_comparison( int $id ): bool {
		global $wpdb;

		$t_comparisons = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;
		$t_items       = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;

		// Delete child items first.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cascade delete on custom table.
		$wpdb->delete(
			$t_items,
			array( 'comparison_id' => $id ),
			array( '%d' )
		);

		// Delete the comparison itself.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table delete.
		$deleted = $wpdb->delete(
			$t_comparisons,
			array( 'id' => $id ),
			array( '%d' )
		);

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Count total comparisons.
	 *
	 * @param int $is_active Filter by active status. Default -1 (all).
	 * @return int Total count.
	 */
	public function count_comparisons( int $is_active = -1 ): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;

		if ( -1 !== $is_active ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Count query on custom table.
			$count = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE is_active = %d',
					$table,
					$is_active
				)
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Count query on custom table.
			$count = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i',
					$table
				)
			);
		}

		return (int) $count;
	}

	// ──────────────────────────────────────────────
	//  COMPARISON ITEMS
	// ──────────────────────────────────────────────

	/**
	 * Add a product to a comparison.
	 *
	 * @param int    $comparison_id Comparison ID.
	 * @param int    $product_id    Product ID.
	 * @param int    $sort_order    Sort position. Default 0.
	 * @param string $badge         Badge label (e.g. "Best Value"). Default ''.
	 * @param string $custom_note   Custom note / pros-cons text. Default ''.
	 * @param bool   $is_highlighted Whether to highlight this item. Default false.
	 * @return int Inserted item ID, or 0 on failure.
	 */
	public function add_item(
		int $comparison_id,
		int $product_id,
		int $sort_order = 0,
		string $badge = '',
		string $custom_note = '',
		bool $is_highlighted = false
	): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;
		$now   = \gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table insert.
		$result = $wpdb->insert(
			$table,
			array(
				'comparison_id' => $comparison_id,
				'product_id'    => $product_id,
				'sort_order'    => $sort_order,
				'badge'         => \sanitize_text_field( $badge ),
				'custom_note'   => \sanitize_textarea_field( $custom_note ),
				'is_highlighted' => $is_highlighted ? 1 : 0,
				'created_at'    => $now,
			),
			array( '%d', '%d', '%d', '%s', '%s', '%d', '%s' )
		);

		if ( false === $result ) {
			return 0;
		}

		return (int) $wpdb->insert_id;
	}

	/**
	 * Remove a single item from a comparison.
	 *
	 * @param int $item_id Item ID.
	 * @return bool True on success.
	 */
	public function remove_item( int $item_id ): bool {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table delete.
		$deleted = $wpdb->delete(
			$table,
			array( 'id' => $item_id ),
			array( '%d' )
		);

		return false !== $deleted && $deleted > 0;
	}

	/**
	 * Reorder items within a comparison.
	 *
	 * Sets sort_order = 0, 1, 2, ... based on the position of each ID in the array.
	 *
	 * @param int   $comparison_id Comparison ID (for safety check).
	 * @param int[] $item_ids      Item IDs in desired order.
	 * @return bool True if at least one row was updated.
	 */
	public function reorder_items( int $comparison_id, array $item_ids ): bool {
		global $wpdb;

		$table   = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;
		$updated = 0;

		foreach ( $item_ids as $position => $item_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch sort_order update.
			$result = $wpdb->update(
				$table,
				array( 'sort_order' => (int) $position ),
				array(
					'id'            => \absint( $item_id ),
					'comparison_id' => $comparison_id,
				),
				array( '%d' ),
				array( '%d', '%d' )
			);

			if ( false !== $result && $result > 0 ) {
				++$updated;
			}
		}

		return $updated > 0;
	}

	/**
	 * Get all items for a comparison, ordered by sort_order.
	 *
	 * @param int $comparison_id Comparison ID.
	 * @return array Array of item row objects.
	 */
	public function get_items( int $comparison_id ): array {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table listing.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE comparison_id = %d ORDER BY sort_order ASC',
				$table,
				$comparison_id
			)
		);

		return \is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get items with full product data via JOIN.
	 *
	 * Joins comparison_items with the products table to return
	 * all product columns alongside item-specific fields.
	 *
	 * @param int $comparison_id Comparison ID.
	 * @return array Array of row objects with merged item + product columns.
	 */
	public function get_items_with_products( int $comparison_id ): array {
		global $wpdb;

		$t_items    = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;
		$t_products = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- JOIN query for comparison rendering.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT ci.id AS item_id, ci.comparison_id, ci.product_id, ci.sort_order,
						ci.badge, ci.custom_note, ci.is_highlighted, ci.created_at AS item_created_at,
						p.asin, p.marketplace, p.title, p.image_url, p.current_price,
						p.original_price, p.currency, p.rating, p.rating_count, p.is_prime,
						p.availability, p.affiliate_url, p.brand, p.last_api_fetch,
						p.partner_tag, p.is_manual, p.description
				FROM %i ci
				INNER JOIN %i p ON ci.product_id = p.id
				WHERE ci.comparison_id = %d
				ORDER BY ci.sort_order ASC",
				$t_items,
				$t_products,
				$comparison_id
			)
		);

		return \is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get item counts for multiple comparison IDs in a single query.
	 *
	 * @param int[] $comparison_ids Array of comparison IDs.
	 * @return array<int, int> Map of comparison_id => item count.
	 */
	public function get_item_counts( array $comparison_ids ): array {
		global $wpdb;

		if ( empty( $comparison_ids ) ) {
			return array();
		}

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;

		// Build safe placeholders for IN clause.
		$ids          = \array_map( 'absint', $comparison_ids );
		$placeholders = \implode( ',', \array_fill( 0, \count( $ids ), '%d' ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch count query for admin listing.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders built from array_fill with %d.
				"SELECT comparison_id, COUNT(*) AS item_count FROM %i WHERE comparison_id IN ({$placeholders}) GROUP BY comparison_id",
				\array_merge( array( $table ), $ids )
			)
		);

		$counts = array();
		if ( \is_array( $rows ) ) {
			foreach ( $rows as $row ) {
				$counts[ (int) $row->comparison_id ] = (int) $row->item_count;
			}
		}

		return $counts;
	}

	// ──────────────────────────────────────────────
	//  POST-PRODUCT TRACKING
	// ──────────────────────────────────────────────

	/**
	 * Record which products are displayed in a post.
	 *
	 * Uses INSERT IGNORE to silently skip duplicates (UNIQUE KEY on post_id + product_id).
	 *
	 * @param int    $post_id      Post ID.
	 * @param int[]  $product_ids  Array of product IDs.
	 * @param string $display_type Display context type. Default 'comparison'.
	 * @return void
	 */
	public function record_post_products( int $post_id, array $product_ids, string $display_type = 'comparison' ): void {
		global $wpdb;

		if ( empty( $product_ids ) ) {
			return;
		}

		$table        = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;
		$now          = \gmdate( 'Y-m-d H:i:s' );
		$display_type = \sanitize_text_field( $display_type );

		foreach ( $product_ids as $product_id ) {
			$product_id = \absint( $product_id );
			if ( 0 === $product_id ) {
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- INSERT IGNORE for idempotent tracking.
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO %i (post_id, product_id, display_type, created_at) VALUES (%d, %d, %s, %s)",
					$table,
					$post_id,
					$product_id,
					$display_type,
					$now
				)
			);
		}
	}

	/**
	 * Get all product IDs associated with a post.
	 *
	 * @param int $post_id Post ID.
	 * @return int[] Array of product IDs.
	 */
	public function get_products_for_post( int $post_id ): array {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table lookup.
		$rows = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT product_id FROM %i WHERE post_id = %d ORDER BY id ASC',
				$table,
				$post_id
			)
		);

		return \is_array( $rows ) ? \array_map( 'absint', $rows ) : array();
	}

	// ──────────────────────────────────────────────
	//  PRIVATE HELPERS
	// ──────────────────────────────────────────────

	/**
	 * Generate a unique slug from a title.
	 *
	 * Uses sanitize_title() and appends -2, -3, etc. if the slug
	 * already exists in the comparisons table.
	 *
	 * @param string $title Comparison title.
	 * @return string Unique slug.
	 */
	private function generate_unique_slug( string $title ): string {
		global $wpdb;

		$table     = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;
		$base_slug = \sanitize_title( $title );

		if ( '' === $base_slug ) {
			$base_slug = 'comparison';
		}

		$slug         = $base_slug;
		$suffix       = 2;
		$max_attempts = 100;

		while ( $suffix <= $max_attempts ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Slug uniqueness check.
			$exists = $wpdb->get_var(
				$wpdb->prepare(
					'SELECT COUNT(*) FROM %i WHERE slug = %s',
					$table,
					$slug
				)
			);

			if ( 0 === (int) $exists ) {
				return $slug;
			}

			$slug = $base_slug . '-' . $suffix;
			++$suffix;
		}

		// Fallback: random suffix if all sequential attempts exhausted.
		return $base_slug . '-' . \wp_rand( 1000, 9999 );
	}
}
