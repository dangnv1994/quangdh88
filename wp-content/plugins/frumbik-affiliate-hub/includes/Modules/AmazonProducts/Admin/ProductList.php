<?php
/**
 * Amazon Product List Admin Page
 *
 * Admin interface for browsing, filtering, and managing all products
 * in the amazon_products table. Registered via do_action hook from
 * Admin.php's display_amazon_products_page().
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Admin
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;

class ProductList {

	/**
	 * Number of products per page.
	 *
	 * @var int
	 */
	private const PER_PAGE = 25;

	/**
	 * Product editor instance for rendering the edit form.
	 *
	 * @var ProductEditor|null
	 */
	private ?ProductEditor $editor = null;

	/**
	 * Set the ProductEditor reference for dispatching edit requests.
	 *
	 * @param ProductEditor $editor Editor instance.
	 * @return void
	 */
	public function set_editor( ProductEditor $editor ): void {
		$this->editor = $editor;
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		\add_action( 'frumbik_render_amazon_products_page', array( $this, 'render_page' ) );
		\add_action( 'admin_init', array( $this, 'handle_delete' ) );
		\add_action( 'admin_init', array( $this, 'handle_bulk_action' ) );
		\add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Dispatch to list or editor view based on query parameter.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to view this page.', 'frumbik-affiliate-hub' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing, no data modification.
		$action = isset( $_GET['action'] ) ? \sanitize_text_field( \wp_unslash( $_GET['action'] ) ) : 'list';

		if ( 'edit' === $action && null !== $this->editor ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page load, nonce checked on POST.
			$product_id = isset( $_GET['product_id'] ) ? \absint( $_GET['product_id'] ) : 0;
			$this->editor->render( $product_id );
		} else {
			$this->render_list();
		}
	}

	/**
	 * Render the product list with filters, search, and table.
	 *
	 * @return void
	 */
	private function render_list(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter/search/pagination parameters.
		$filter  = isset( $_GET['filter'] ) ? \sanitize_text_field( \wp_unslash( $_GET['filter'] ) ) : 'all';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only search parameter.
		$search  = isset( $_GET['s'] ) ? \sanitize_text_field( \wp_unslash( $_GET['s'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter.
		$page    = isset( $_GET['paged'] ) ? \absint( $_GET['paged'] ) : 1;

		if ( $page < 1 ) {
			$page = 1;
		}

		// Validate filter value.
		if ( ! \in_array( $filter, array( 'all', 'with_data', 'stubs' ), true ) ) {
			$filter = 'all';
		}

		$per_page = self::PER_PAGE;
		$products = $this->get_products( $filter, $page, $per_page, $search );
		$total    = $this->count_products( $filter, $search );

		$base_url = \admin_url( 'admin.php?page=frumbik-amazon-products' );

		echo '<div class="wrap afh-product-list-wrap">';
		echo '<h1 class="wp-heading-inline">' . \esc_html__( 'Amazon Products', 'frumbik-affiliate-hub' ) . '</h1>';
		echo '<hr class="wp-header-end">';

		// Admin notices.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice display.
		if ( isset( $_GET['deleted'] ) ) {
			$deleted_count = \absint( $_GET['deleted'] );
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo \esc_html(
				sprintf(
					/* translators: %d: number of products deleted */
					\_n( '%d product deleted.', '%d products deleted.', $deleted_count, 'frumbik-affiliate-hub' ),
					$deleted_count
				)
			);
			echo '</p></div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice display.
		if ( isset( $_GET['bulk_deleted'] ) ) {
			$bulk_count = \absint( $_GET['bulk_deleted'] );
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo \esc_html(
				sprintf(
					/* translators: %d: number of products deleted */
					\_n( '%d product deleted.', '%d products deleted.', $bulk_count, 'frumbik-affiliate-hub' ),
					$bulk_count
				)
			);
			echo '</p></div>';
		}

		// Filter tabs — compute all counts in a single query.
		$filter_counts = $this->count_all_filters( $search );
		$this->render_filter_tabs( $filter, $search, $base_url, $filter_counts );

		// Search box + bulk actions form.
		echo '<form method="get" id="afh-product-list-form">';
		echo '<input type="hidden" name="page" value="frumbik-amazon-products" />';
		if ( '' !== $filter && 'all' !== $filter ) {
			echo '<input type="hidden" name="filter" value="' . \esc_attr( $filter ) . '" />';
		}

		// Search box.
		echo '<p class="search-box">';
		echo '<label class="screen-reader-text" for="product-search-input">' . \esc_html__( 'Search Products', 'frumbik-affiliate-hub' ) . '</label>';
		echo '<input type="search" id="product-search-input" name="s" value="' . \esc_attr( $search ) . '" placeholder="' . \esc_attr__( 'Search by title or ASIN...', 'frumbik-affiliate-hub' ) . '" />';
		echo '<input type="submit" class="button" value="' . \esc_attr__( 'Search', 'frumbik-affiliate-hub' ) . '" />';
		echo '</p>';

		if ( empty( $products ) ) {
			echo '<div class="notice notice-info"><p>';
			if ( '' !== $search ) {
				echo \esc_html__( 'No products match your search.', 'frumbik-affiliate-hub' );
			} else {
				printf(
					/* translators: 1: Amazon settings URL, 2: Bulk Import URL. */
					\wp_kses(
						\__( 'No products yet. Connect the Amazon API in <a href="%1$s">Settings &rarr; Amazon</a> so products fill automatically, import ASINs via <a href="%2$s">Bulk Import</a>, or add products manually. ASINs used in [afh_product] shortcodes appear here automatically after the post is first viewed.', 'frumbik-affiliate-hub' ),
						array( 'a' => array( 'href' => array() ) )
					),
					\esc_url( \admin_url( 'admin.php?page=frumbik-unified-settings&tab=amazon' ) ),
					\esc_url( \admin_url( 'admin.php?page=frumbik-amazon-bulk-import' ) )
				);
			}
			echo '</p></div>';
			echo '</form>';
			echo '</div>';
			return;
		}

		// Bulk actions.
		echo '<div class="tablenav top">';
		echo '<div class="alignleft actions bulkactions">';
		echo '<label for="bulk-action-selector-top" class="screen-reader-text">' . \esc_html__( 'Select bulk action', 'frumbik-affiliate-hub' ) . '</label>';
		echo '<select name="bulk_action" id="bulk-action-selector-top">';
		echo '<option value="-1">' . \esc_html__( 'Bulk Actions', 'frumbik-affiliate-hub' ) . '</option>';
		echo '<option value="delete">' . \esc_html__( 'Delete', 'frumbik-affiliate-hub' ) . '</option>';
		echo '</select>';
		\wp_nonce_field( 'frumbik_amazon_product_bulk', 'frumbik_product_bulk_nonce' );
		echo '<input type="submit" class="button action" value="' . \esc_attr__( 'Apply', 'frumbik-affiliate-hub' ) . '" />';
		echo '</div>';

		// Total count.
		echo '<div class="tablenav-pages">';
		echo '<span class="displaying-num">';
		echo \esc_html(
			sprintf(
				/* translators: %s: number of items */
				\_n( '%s item', '%s items', $total, 'frumbik-affiliate-hub' ),
				\number_format_i18n( $total )
			)
		);
		echo '</span>';

		// Pagination.
		$this->render_pagination( $total, $page, $per_page, $filter, $search );

		echo '</div>';
		echo '</div>'; // .tablenav.top

		// Product table.
		$this->render_table( $products );

		// Bottom pagination.
		echo '<div class="tablenav bottom">';
		echo '<div class="tablenav-pages">';
		$this->render_pagination( $total, $page, $per_page, $filter, $search );
		echo '</div>';
		echo '</div>';

		echo '</form>';
		echo '</div>'; // .wrap
	}

	/**
	 * Render the filter tabs (All | With Data | Stubs Only).
	 *
	 * @param string $current_filter Active filter.
	 * @param string $search         Current search query.
	 * @param string $base_url       Base admin URL for the page.
	 * @param array  $counts         Pre-computed counts keyed by filter name (all, with_data, stubs).
	 * @return void
	 */
	private function render_filter_tabs( string $current_filter, string $search, string $base_url, array $counts ): void {
		$filters = array(
			'all'       => array(
				'label' => \__( 'All', 'frumbik-affiliate-hub' ),
				'count' => $counts['all'] ?? 0,
			),
			'with_data' => array(
				'label' => \__( 'With Data', 'frumbik-affiliate-hub' ),
				'count' => $counts['with_data'] ?? 0,
			),
			'stubs'     => array(
				'label' => \__( 'Stubs Only', 'frumbik-affiliate-hub' ),
				'count' => $counts['stubs'] ?? 0,
			),
		);

		echo '<ul class="subsubsub">';
		$links = array();
		foreach ( $filters as $key => $filter_data ) {
			$url  = \add_query_arg( 'filter', $key, $base_url );
			if ( '' !== $search ) {
				$url = \add_query_arg( 's', $search, $url );
			}
			$class = ( $key === $current_filter ) ? ' class="current"' : '';
			$aria  = ( $key === $current_filter ) ? ' aria-current="page"' : '';
			$links[] = '<li><a href="' . \esc_url( $url ) . '"' . $class . $aria . '>'
				. \esc_html( $filter_data['label'] )
				. ' <span class="count">(' . \esc_html( \number_format_i18n( $filter_data['count'] ) ) . ')</span>'
				. '</a></li>';
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each link is individually escaped above.
		echo \implode( ' | ', $links );
		echo '</ul>';
		echo '<br class="clear" />';
	}

	/**
	 * Retrieve products from the database with filter, pagination, and search.
	 *
	 * @param string $filter   Filter: 'all', 'with_data', 'stubs'.
	 * @param int    $page     Current page (1-based).
	 * @param int    $per_page Items per page.
	 * @param string $search   Search string (title or ASIN).
	 * @return array Array of DB row objects.
	 */
	private function get_products( string $filter, int $page, int $per_page, string $search ): array {
		global $wpdb;

		$table  = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$offset = ( $page - 1 ) * $per_page;
		$where  = array( '1=1' );
		$params = array();

		// Only show active products.
		$where[] = 'is_active = 1';

		// Filter conditions.
		if ( 'with_data' === $filter ) {
			$where[] = 'last_api_fetch IS NOT NULL';
		} elseif ( 'stubs' === $filter ) {
			$where[] = 'last_api_fetch IS NULL';
		}

		// Search conditions.
		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(title LIKE %s OR asin LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$where_clause = \implode( ' AND ', $where );

		// Build the full query with table name via %i.
		$sql = "SELECT * FROM %i WHERE {$where_clause} ORDER BY updated_at DESC LIMIT %d OFFSET %d";

		// Merge all params: table name first, then search params, then limit/offset.
		$all_params = \array_merge( array( $table ), $params, array( $per_page, $offset ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dynamic filtered product list, not cacheable.
		$results = $wpdb->get_results(
			$wpdb->prepare( $sql, ...$all_params )
		);

		return \is_array( $results ) ? $results : array();
	}

	/**
	 * Count products matching the current filter and search.
	 *
	 * @param string $filter Filter: 'all', 'with_data', 'stubs'.
	 * @param string $search Search string.
	 * @return int Total count.
	 */
	private function count_products( string $filter, string $search ): int {
		global $wpdb;

		$table  = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$where  = array( '1=1' );
		$params = array();

		$where[] = 'is_active = 1';

		if ( 'with_data' === $filter ) {
			$where[] = 'last_api_fetch IS NOT NULL';
		} elseif ( 'stubs' === $filter ) {
			$where[] = 'last_api_fetch IS NULL';
		}

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(title LIKE %s OR asin LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$where_clause = \implode( ' AND ', $where );
		$sql          = "SELECT COUNT(*) FROM %i WHERE {$where_clause}";
		$all_params   = \array_merge( array( $table ), $params );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dynamic filtered count, not cacheable.
		$count = $wpdb->get_var(
			$wpdb->prepare( $sql, ...$all_params )
		);

		return $count ? \absint( $count ) : 0;
	}

	/**
	 * Count all filter categories in a single query using conditional aggregation.
	 *
	 * Returns counts for 'all', 'with_data', and 'stubs' in one DB round-trip,
	 * avoiding the 3 separate COUNT queries that render_filter_tabs() previously needed.
	 *
	 * @param string $search Search string.
	 * @return array{ all: int, with_data: int, stubs: int } Counts keyed by filter name.
	 */
	private function count_all_filters( string $search ): array {
		global $wpdb;

		$table  = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$where  = array( '1=1' );
		$params = array();

		$where[] = 'is_active = 1';

		if ( '' !== $search ) {
			$like     = '%' . $wpdb->esc_like( $search ) . '%';
			$where[]  = '(title LIKE %s OR asin LIKE %s)';
			$params[] = $like;
			$params[] = $like;
		}

		$where_clause = \implode( ' AND ', $where );

		$sql = "SELECT
			COUNT(*) AS cnt_all,
			SUM( CASE WHEN last_api_fetch IS NOT NULL THEN 1 ELSE 0 END ) AS cnt_with_data,
			SUM( CASE WHEN last_api_fetch IS NULL THEN 1 ELSE 0 END ) AS cnt_stubs
			FROM %i WHERE {$where_clause}";

		$all_params = \array_merge( array( $table ), $params );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Dynamic aggregated count, not cacheable.
		$row = $wpdb->get_row(
			$wpdb->prepare( $sql, ...$all_params )
		);

		return array(
			'all'       => $row ? \absint( $row->cnt_all ) : 0,
			'with_data' => $row ? \absint( $row->cnt_with_data ) : 0,
			'stubs'     => $row ? \absint( $row->cnt_stubs ) : 0,
		);
	}

	/**
	 * Render the product table.
	 *
	 * @param array $products Array of DB row objects.
	 * @return void
	 */
	private function render_table( array $products ): void {
		echo '<table class="wp-list-table widefat fixed striped afh-products-table">';
		echo '<thead><tr>';
		echo '<td id="cb" class="manage-column column-cb check-column"><label class="screen-reader-text" for="cb-select-all">'
			. \esc_html__( 'Select All', 'frumbik-affiliate-hub' ) . '</label><input id="cb-select-all" type="checkbox" /></td>';
		echo '<th scope="col" class="manage-column column-image">' . \esc_html__( 'Image', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column column-title column-primary">' . \esc_html__( 'Title / ASIN', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column column-marketplace">' . \esc_html__( 'Marketplace', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column column-price">' . \esc_html__( 'Price', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column column-rating">' . \esc_html__( 'Rating', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column column-source">' . \esc_html__( 'Source', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column column-updated">' . \esc_html__( 'Updated', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column column-actions">' . \esc_html__( 'Actions', 'frumbik-affiliate-hub' ) . '</th>';
		echo '</tr></thead>';
		echo '<tbody>';

		foreach ( $products as $product ) {
			$this->render_product_row( $product );
		}

		echo '</tbody>';
		echo '</table>';
	}

	/**
	 * Render a single product row.
	 *
	 * @param object $product DB row object.
	 * @return void
	 */
	private function render_product_row( object $product ): void {
		$id          = \absint( $product->id );
		$asin        = \esc_html( $product->asin ?? '' );
		$title       = $product->title ?? '';
		$marketplace = $product->marketplace ?? 'US';
		$image_url   = $product->image_url ?? '';
		$price       = isset( $product->current_price ) ? (float) $product->current_price : 0.0;
		$currency    = $product->currency ?? 'USD';
		$rating      = isset( $product->rating ) ? (float) $product->rating : 0.0;
		$rating_count = isset( $product->rating_count ) ? (int) $product->rating_count : 0;
		$api_source  = $product->api_source ?? 'manual';
		$updated_at  = $product->updated_at ?? '';
		$last_fetch  = $product->last_api_fetch ?? null;

		// Determine if this is a stub (title equals ASIN and no API fetch).
		$is_stub = ( $title === ( $product->asin ?? '' ) && null === $last_fetch );

		// Row CSS class for stubs.
		$row_class = $is_stub ? 'afh-stub-row' : '';

		echo '<tr' . ( '' !== $row_class ? ' class="' . \esc_attr( $row_class ) . '"' : '' ) . '>';

		// Checkbox.
		echo '<th scope="row" class="check-column">';
		echo '<input type="checkbox" name="product_ids[]" value="' . \esc_attr( (string) $id ) . '" />';
		echo '</th>';

		// Image.
		echo '<td class="column-image">';
		if ( '' !== $image_url ) {
			echo '<img src="' . \esc_url( $image_url ) . '" alt="' . \esc_attr( $title ) . '" width="50" height="50" style="object-fit: contain;" />';
		} else {
			echo '<span class="dashicons dashicons-format-image" style="font-size: 32px; width: 50px; height: 50px; line-height: 50px; text-align: center; color: #ccc;"></span>';
		}
		echo '</td>';

		// Title + ASIN.
		echo '<td class="column-title column-primary">';
		echo '<strong>' . \esc_html( $title ) . '</strong>';
		echo '<br /><code class="afh-asin-code">' . $asin . '</code>';
		echo '</td>';

		// Marketplace.
		$mp_label = Marketplace::get_label( $marketplace );
		echo '<td class="column-marketplace">' . \esc_html( '' !== $mp_label ? $mp_label : $marketplace ) . '</td>';

		// Price.
		echo '<td class="column-price">';
		if ( $price > 0.0 ) {
			echo \esc_html( $currency . ' ' . \number_format( $price, 2 ) );
		} else {
			echo '<span class="afh-no-data">&mdash;</span>';
		}
		echo '</td>';

		// Rating.
		echo '<td class="column-rating">';
		if ( $rating > 0.0 ) {
			echo \esc_html( \number_format( $rating, 1 ) ) . ' <span class="afh-star">&#9733;</span>';
			if ( $rating_count > 0 ) {
				echo ' <span class="afh-rating-count">(' . \esc_html( \number_format_i18n( $rating_count ) ) . ')</span>';
			}
		} else {
			echo '<span class="afh-no-data">&mdash;</span>';
		}
		echo '</td>';

		// Source badge.
		echo '<td class="column-source">';
		$this->render_source_badge( $api_source, $is_stub );
		echo '</td>';

		// Updated.
		echo '<td class="column-updated">';
		if ( '' !== $updated_at ) {
			echo \esc_html( \mysql2date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), $updated_at ) );
		} else {
			echo '<span class="afh-no-data">&mdash;</span>';
		}
		echo '</td>';

		// Actions.
		echo '<td class="column-actions">';
		$this->render_actions( $id );
		echo '</td>';

		echo '</tr>';
	}

	/**
	 * Render the source badge (API, Manual, or Stub).
	 *
	 * @param string $api_source The api_source value from DB.
	 * @param bool   $is_stub    Whether the product is a stub.
	 * @return void
	 */
	private function render_source_badge( string $api_source, bool $is_stub ): void {
		if ( $is_stub ) {
			echo '<span class="afh-badge afh-badge--stub">' . \esc_html__( 'Stub', 'frumbik-affiliate-hub' ) . '</span>';
			return;
		}

		if ( \in_array( $api_source, array( 'creators', 'paapi5' ), true ) ) {
			echo '<span class="afh-badge afh-badge--api">' . \esc_html__( 'API', 'frumbik-affiliate-hub' ) . '</span>';
		} else {
			echo '<span class="afh-badge afh-badge--manual">' . \esc_html__( 'Manual', 'frumbik-affiliate-hub' ) . '</span>';
		}
	}

	/**
	 * Render action buttons for a product row.
	 *
	 * @param int $product_id Product ID.
	 * @return void
	 */
	private function render_actions( int $product_id ): void {
		// Edit link — ProductEditor page (future, Phase 2+).
		$edit_url = \admin_url( 'admin.php?page=frumbik-amazon-products&action=edit&product_id=' . $product_id );
		echo '<a href="' . \esc_url( $edit_url ) . '" class="button button-small" title="' . \esc_attr__( 'Edit', 'frumbik-affiliate-hub' ) . '">';
		echo '<span class="dashicons dashicons-edit" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span>';
		echo '</a> ';

		// Delete link (soft delete: is_active=0).
		$del_url = \wp_nonce_url(
			\admin_url( 'admin.php?page=frumbik-amazon-products&action=delete&product_id=' . $product_id ),
			'frumbik_amazon_product_delete_' . $product_id
		);
		echo '<a href="' . \esc_url( $del_url ) . '" class="button button-small button-link-delete" title="' . \esc_attr__( 'Delete', 'frumbik-affiliate-hub' ) . '" onclick="return confirm(\'' . \esc_js( \__( 'Are you sure you want to delete this product?', 'frumbik-affiliate-hub' ) ) . '\')">';
		echo '<span class="dashicons dashicons-trash" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span>';
		echo '</a>';
	}

	/**
	 * Render pagination links.
	 *
	 * @param int    $total    Total number of products.
	 * @param int    $page     Current page.
	 * @param int    $per_page Items per page.
	 * @param string $filter   Current filter.
	 * @param string $search   Current search query.
	 * @return void
	 */
	private function render_pagination( int $total, int $page, int $per_page, string $filter, string $search ): void {
		$total_pages = (int) \ceil( $total / $per_page );

		if ( $total_pages <= 1 ) {
			return;
		}

		$base_url = \admin_url( 'admin.php?page=frumbik-amazon-products' );
		if ( '' !== $filter && 'all' !== $filter ) {
			$base_url = \add_query_arg( 'filter', $filter, $base_url );
		}
		if ( '' !== $search ) {
			$base_url = \add_query_arg( 's', $search, $base_url );
		}

		echo '<span class="pagination-links">';

		// First page.
		if ( $page > 1 ) {
			echo '<a class="first-page button" href="' . \esc_url( \add_query_arg( 'paged', 1, $base_url ) ) . '">';
			echo '<span class="screen-reader-text">' . \esc_html__( 'First page', 'frumbik-affiliate-hub' ) . '</span>';
			echo '<span aria-hidden="true">&laquo;</span></a> ';

			echo '<a class="prev-page button" href="' . \esc_url( \add_query_arg( 'paged', $page - 1, $base_url ) ) . '">';
			echo '<span class="screen-reader-text">' . \esc_html__( 'Previous page', 'frumbik-affiliate-hub' ) . '</span>';
			echo '<span aria-hidden="true">&lsaquo;</span></a> ';
		} else {
			echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&laquo;</span> ';
			echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">&lsaquo;</span> ';
		}

		// Current page indicator.
		echo '<span class="paging-input">';
		echo '<span class="tablenav-paging-text">';
		echo \esc_html( \number_format_i18n( $page ) );
		echo ' ' . \esc_html__( 'of', 'frumbik-affiliate-hub' ) . ' ';
		echo '<span class="total-pages">' . \esc_html( \number_format_i18n( $total_pages ) ) . '</span>';
		echo '</span>';
		echo '</span>';

		// Next / last.
		if ( $page < $total_pages ) {
			echo ' <a class="next-page button" href="' . \esc_url( \add_query_arg( 'paged', $page + 1, $base_url ) ) . '">';
			echo '<span class="screen-reader-text">' . \esc_html__( 'Next page', 'frumbik-affiliate-hub' ) . '</span>';
			echo '<span aria-hidden="true">&rsaquo;</span></a>';

			echo ' <a class="last-page button" href="' . \esc_url( \add_query_arg( 'paged', $total_pages, $base_url ) ) . '">';
			echo '<span class="screen-reader-text">' . \esc_html__( 'Last page', 'frumbik-affiliate-hub' ) . '</span>';
			echo '<span aria-hidden="true">&raquo;</span></a>';
		} else {
			echo ' <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&rsaquo;</span>';
			echo ' <span class="tablenav-pages-navspan button disabled" aria-hidden="true">&raquo;</span>';
		}

		echo '</span>';
	}

	/**
	 * Handle single product deletion (soft delete: set is_active=0).
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- We verify nonce immediately below.
		if ( ! isset( $_GET['page'] ) || 'frumbik-amazon-products' !== $_GET['page'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- We verify nonce immediately below.
		if ( ! isset( $_GET['action'] ) || 'delete' !== $_GET['action'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- We verify nonce immediately below.
		$product_id = isset( $_GET['product_id'] ) ? \absint( $_GET['product_id'] ) : 0;

		if ( 0 === $product_id ) {
			return;
		}

		if ( ! isset( $_GET['_wpnonce'] )
			|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'frumbik_amazon_product_delete_' . $product_id )
		) {
			\wp_die( \esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ) );
		}

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to delete products.', 'frumbik-affiliate-hub' ) );
		}

		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// Soft delete: set is_active = 0.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Soft-delete single product.
		$wpdb->update(
			$table,
			array( 'is_active' => 0 ),
			array( 'id' => $product_id ),
			array( '%d' ),
			array( '%d' )
		);

		\wp_safe_redirect( \admin_url( 'admin.php?page=frumbik-amazon-products&deleted=1' ) );
		exit;
	}

	/**
	 * Handle bulk delete action.
	 *
	 * @return void
	 */
	public function handle_bulk_action(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- We verify nonce immediately below.
		if ( ! isset( $_GET['page'] ) || 'frumbik-amazon-products' !== $_GET['page'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Bulk action comes via GET form.
		if ( ! isset( $_GET['bulk_action'] ) || 'delete' !== $_GET['bulk_action'] ) {
			return;
		}

		if ( ! isset( $_GET['frumbik_product_bulk_nonce'] )
			|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['frumbik_product_bulk_nonce'] ) ), 'frumbik_amazon_product_bulk' )
		) {
			\wp_die( \esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ) );
		}

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to delete products.', 'frumbik-affiliate-hub' ) );
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via absint() below.
		$product_ids = isset( $_GET['product_ids'] ) && \is_array( $_GET['product_ids'] ) ? $_GET['product_ids'] : array();

		if ( empty( $product_ids ) ) {
			\wp_safe_redirect( \admin_url( 'admin.php?page=frumbik-amazon-products' ) );
			exit;
		}

		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// Sanitize all IDs and filter out zeros.
		$safe_ids = array();
		foreach ( $product_ids as $raw_id ) {
			$pid = \absint( $raw_id );
			if ( 0 !== $pid ) {
				$safe_ids[] = $pid;
			}
		}

		$deleted = 0;

		if ( ! empty( $safe_ids ) ) {
			// Build a single UPDATE with IN clause instead of N individual queries.
			$placeholders = \implode( ',', \array_fill( 0, \count( $safe_ids ), '%d' ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Soft-delete bulk products in a single query.
			$result = $wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Placeholders are safe %d tokens.
					"UPDATE %i SET is_active = 0 WHERE id IN ({$placeholders})",
					\array_merge( array( $table ), $safe_ids )
				)
			);

			if ( false !== $result ) {
				$deleted = (int) $result;
			}
		}

		\wp_safe_redirect( \admin_url( 'admin.php?page=frumbik-amazon-products&bulk_deleted=' . $deleted ) );
		exit;
	}

	/**
	 * Enqueue admin CSS for the product list page.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		// The hook suffix for our page is "affiliate-hub_page_frumbik-amazon-products".
		if ( false === \strpos( $hook_suffix, 'frumbik-amazon-products' ) ) {
			return;
		}

		$css = '
			/* Product list page styles */
			.afh-product-list-wrap .column-image { width: 60px; }
			.afh-product-list-wrap .column-marketplace { width: 130px; }
			.afh-product-list-wrap .column-price { width: 100px; }
			.afh-product-list-wrap .column-rating { width: 120px; }
			.afh-product-list-wrap .column-source { width: 80px; }
			.afh-product-list-wrap .column-updated { width: 140px; }
			.afh-product-list-wrap .column-actions { width: 80px; }

			/* Stub row: orange left border */
			.afh-stub-row { border-left: 4px solid #f0b849 !important; }

			/* ASIN code style */
			.afh-asin-code { font-size: 12px; color: #666; }

			/* Source badges */
			.afh-badge {
				display: inline-block;
				padding: 2px 8px;
				border-radius: 3px;
				font-size: 11px;
				font-weight: 600;
				text-transform: uppercase;
				line-height: 1.4;
			}
			.afh-badge--api { background: #d4edda; color: #155724; }
			.afh-badge--manual { background: #cce5ff; color: #004085; }
			.afh-badge--stub { background: #fff3cd; color: #856404; }

			/* No data placeholder */
			.afh-no-data { color: #999; }

			/* Star rating */
			.afh-star { color: #f0b849; font-size: 14px; }
			.afh-rating-count { color: #888; font-size: 12px; }

			/* Filter tab current state */
			.subsubsub a.current { font-weight: 600; color: #000; }

			/* Action buttons spacing */
			.column-actions .button { margin-right: 2px; }
			.column-actions .dashicons { color: inherit; }
		';

		\wp_add_inline_style( 'common', $css );
	}
}
