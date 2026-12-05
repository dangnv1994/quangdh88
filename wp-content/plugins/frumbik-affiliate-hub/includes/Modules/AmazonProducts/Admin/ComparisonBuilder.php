<?php
/**
 * Comparison Builder Admin Page
 *
 * Admin interface for listing, creating, editing, and deleting
 * Amazon product comparison tables. Registered as a submenu under
 * the Affiliate Hub top-level menu.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Admin
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\DB\ComparisonDB;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Util\AsinExtractor;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiClientFactory;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Cache\ProductCache;

class ComparisonBuilder {

	/**
	 * Database access layer.
	 *
	 * @var ComparisonDB
	 */
	private ComparisonDB $db;

	/**
	 * Admin page hook suffix (set after add_submenu_page).
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->db = new ComparisonDB();
	}

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		\add_action( 'admin_menu', array( $this, 'add_menu_page' ), 11 );
		\add_action( 'admin_init', array( $this, 'handle_save' ) );
		\add_action( 'admin_init', array( $this, 'handle_delete' ) );
		\add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the submenu page under Affiliate Hub.
	 *
	 * @return void
	 */
	public function add_menu_page(): void {
		$this->hook_suffix = \add_submenu_page(
			'frumbik-affiliate-hub',
			\__( 'Amazon Comparisons', 'frumbik-affiliate-hub' ),
			\__( 'Amazon Comparisons', 'frumbik-affiliate-hub' ),
			'publish_posts',
			'frumbik-amazon-comparisons',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Dispatch to list or edit view based on query parameter.
	 *
	 * @return void
	 */
	public function render_page(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing, no data modification.
		$action = isset( $_GET['action'] ) ? \sanitize_text_field( \wp_unslash( $_GET['action'] ) ) : 'list';

		if ( 'edit' === $action || 'new' === $action ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page load, nonce checked on POST.
			$id = isset( $_GET['comparison_id'] ) ? \absint( $_GET['comparison_id'] ) : 0;
			$this->render_edit( $id );
		} else {
			$this->render_list();
		}
	}

	/**
	 * Render the comparisons list table.
	 *
	 * @return void
	 */
	private function render_list(): void {
		$comparisons = $this->db->get_comparisons( array(
			'page'     => 1,
			'per_page' => 50,
			'orderby'  => 'created_at',
			'order'    => 'DESC',
		) );

		$new_url = \admin_url( 'admin.php?page=frumbik-amazon-comparisons&action=new' );

		echo '<div class="wrap">';
		echo '<h1 class="wp-heading-inline">' . \esc_html__( 'Comparison Tables', 'frumbik-affiliate-hub' ) . '</h1>';
		echo ' <a href="' . \esc_url( $new_url ) . '" class="page-title-action">' . \esc_html__( 'Add New', 'frumbik-affiliate-hub' ) . '</a>';
		echo '<hr class="wp-header-end">';

		if ( empty( $comparisons ) ) {
			echo '<div class="notice notice-info"><p>';
			echo \esc_html__( 'No comparison tables created yet. Click "Add New" to create one.', 'frumbik-affiliate-hub' );
			echo '</p></div>';
			echo '</div>';
			return;
		}

		echo '<table class="wp-list-table widefat fixed striped">';
		echo '<thead><tr>';
		echo '<th scope="col" class="manage-column column-title column-primary">' . \esc_html__( 'Name', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column">' . \esc_html__( 'Slug', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column">' . \esc_html__( 'Products', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column">' . \esc_html__( 'Layout', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column">' . \esc_html__( 'Created', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column">' . \esc_html__( 'Actions', 'frumbik-affiliate-hub' ) . '</th>';
		echo '</tr></thead>';
		echo '<tbody>';

		// Batch-fetch item counts to avoid N+1 queries.
		$comparison_ids = \array_map( function( $c ) { return \absint( $c->id ); }, $comparisons );
		$item_counts    = $this->db->get_item_counts( $comparison_ids );

		foreach ( $comparisons as $comparison ) {
			$id    = \absint( $comparison->id );
			$count = $item_counts[ $id ] ?? 0;
			$edit_url = \admin_url( 'admin.php?page=frumbik-amazon-comparisons&action=edit&comparison_id=' . $id );
			$del_url  = \wp_nonce_url(
				\admin_url( 'admin.php?page=frumbik-amazon-comparisons&action=delete&comparison_id=' . $id ),
				'frumbik_amazon_comparison_delete_' . $id
			);

			echo '<tr>';
			echo '<td class="column-title column-primary">';
			echo '<strong><a href="' . \esc_url( $edit_url ) . '">' . \esc_html( $comparison->title ) . '</a></strong>';
			echo '<div class="row-actions"><span class="edit"><a href="' . \esc_url( $edit_url ) . '">' . \esc_html__( 'Edit', 'frumbik-affiliate-hub' ) . '</a></span>';
			echo ' | <span class="delete"><a href="' . \esc_url( $del_url ) . '" class="submitdelete" onclick="return confirm(\'' . \esc_js( \__( 'Are you sure you want to delete this comparison?', 'frumbik-affiliate-hub' ) ) . '\')">' . \esc_html__( 'Delete', 'frumbik-affiliate-hub' ) . '</a></span></div>';
			echo '</td>';
			echo '<td><code>' . \esc_html( $comparison->slug ) . '</code></td>';
			echo '<td>' . \esc_html( (string) $count ) . '</td>';
			echo '<td>' . \esc_html( \ucfirst( $comparison->layout ) ) . '</td>';
			echo '<td>' . \esc_html( \mysql2date( \get_option( 'date_format' ), $comparison->created_at ) ) . '</td>';
			echo '<td>';
			echo '<a href="' . \esc_url( $edit_url ) . '" class="button button-small">' . \esc_html__( 'Edit', 'frumbik-affiliate-hub' ) . '</a> ';
			echo '<a href="' . \esc_url( $del_url ) . '" class="button button-small button-link-delete" onclick="return confirm(\'' . \esc_js( \__( 'Delete this comparison?', 'frumbik-affiliate-hub' ) ) . '\')">' . \esc_html__( 'Delete', 'frumbik-affiliate-hub' ) . '</a>';
			echo '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
		echo '</div>';
	}

	/**
	 * Render the edit/create form.
	 *
	 * @param int $id Comparison ID. 0 for new.
	 * @return void
	 */
	private function render_edit( int $id = 0 ): void {
		$comparison   = null;
		$items        = array();
		$is_new       = ( 0 === $id );
		$page_title   = $is_new
			? \__( 'Add New Comparison', 'frumbik-affiliate-hub' )
			: \__( 'Edit Comparison', 'frumbik-affiliate-hub' );

		if ( ! $is_new ) {
			$comparison = $this->db->get_comparison( $id );
			if ( null === $comparison ) {
				echo '<div class="wrap"><div class="notice notice-error"><p>';
				echo \esc_html__( 'Comparison not found.', 'frumbik-affiliate-hub' );
				echo '</p></div></div>';
				return;
			}
			$items = $this->db->get_items_with_products( $id );
		}

		$title       = $comparison->title ?? '';
		$slug        = $comparison->slug ?? '';
		$layout      = $comparison->layout ?? 'table';
		$description = $comparison->description ?? '';

		$back_url = \admin_url( 'admin.php?page=frumbik-amazon-comparisons' );
		$marketplaces = Marketplace::get_all();

		echo '<div class="wrap">';
		echo '<h1>' . \esc_html( $page_title ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checking for display of admin notice.
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo \esc_html__( 'Comparison saved successfully.', 'frumbik-affiliate-hub' );
			echo '</p></div>';
		}

		// Enrichment result notice.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only enrichment notice display.
		if ( isset( $_GET['enriched'] ) || isset( $_GET['enrich_failed'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display.
			$enriched_count = isset( $_GET['enriched'] ) ? \absint( $_GET['enriched'] ) : 0;
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display.
			$failed_count   = isset( $_GET['enrich_failed'] ) ? \absint( $_GET['enrich_failed'] ) : 0;

			if ( $enriched_count > 0 ) {
				echo '<div class="notice notice-info is-dismissible"><p>';
				echo \esc_html(
					sprintf(
						/* translators: %d: number of products enriched via API */
						\_n(
							'%d product was enriched with API data.',
							'%d products were enriched with API data.',
							$enriched_count,
							'frumbik-affiliate-hub'
						),
						$enriched_count
					)
				);
				if ( $failed_count > 0 ) {
					echo ' ';
					echo \esc_html(
						sprintf(
							/* translators: %d: number of products that failed enrichment */
							\_n(
								'%d product could not be enriched (will be retried on next sync).',
								'%d products could not be enriched (will be retried on next sync).',
								$failed_count,
								'frumbik-affiliate-hub'
							),
							$failed_count
						)
					);
				}
				echo '</p></div>';
			} elseif ( $failed_count > 0 ) {
				echo '<div class="notice notice-warning is-dismissible"><p>';
				echo \esc_html(
					sprintf(
						/* translators: %d: number of products that failed enrichment */
						\_n(
							'%d product could not be enriched via API. It will be retried on the next background sync.',
							'%d products could not be enriched via API. They will be retried on the next background sync.',
							$failed_count,
							'frumbik-affiliate-hub'
						),
						$failed_count
					)
				);
				echo '</p></div>';
			}
		}

		$form_action_url = \admin_url( 'admin.php?page=frumbik-amazon-comparisons' );
		echo '<form method="post" action="' . \esc_url( $form_action_url ) . '" id="afh-comparison-form">';
		echo '<input type="hidden" name="action" value="frumbik_save_comparison" />';
		echo '<input type="hidden" name="comparison_id" value="' . \esc_attr( (string) $id ) . '" />';
		\wp_nonce_field( 'frumbik_amazon_comparison_save', 'frumbik_comparison_nonce' );

		echo '<table class="form-table" role="presentation">';

		// Name.
		echo '<tr>';
		echo '<th scope="row"><label for="comparison_title">' . \esc_html__( 'Name', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><input type="text" name="comparison_title" id="comparison_title" class="regular-text" value="' . \esc_attr( $title ) . '" required /></td>';
		echo '</tr>';

		// Slug.
		echo '<tr>';
		echo '<th scope="row"><label for="comparison_slug">' . \esc_html__( 'Slug', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><input type="text" name="comparison_slug" id="comparison_slug" class="regular-text" value="' . \esc_attr( $slug ) . '" />';
		echo '<p class="description">' . \esc_html__( 'Auto-generated from name if left empty. Used in shortcode: [afh_comparison slug="..."]', 'frumbik-affiliate-hub' ) . '</p></td>';
		echo '</tr>';

		// Layout.
		echo '<tr>';
		echo '<th scope="row"><label for="comparison_layout">' . \esc_html__( 'Layout', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><select name="comparison_layout" id="comparison_layout">';
		echo '<option value="table"' . \selected( $layout, 'table', false ) . '>' . \esc_html__( 'Table', 'frumbik-affiliate-hub' ) . '</option>';
		echo '<option value="cards"' . \selected( $layout, 'cards', false ) . '>' . \esc_html__( 'Cards', 'frumbik-affiliate-hub' ) . '</option>';
		echo '</select></td>';
		echo '</tr>';

		// Description.
		echo '<tr>';
		echo '<th scope="row"><label for="comparison_description">' . \esc_html__( 'Description', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><textarea name="comparison_description" id="comparison_description" class="large-text" rows="3">' . \esc_textarea( $description ) . '</textarea></td>';
		echo '</tr>';

		echo '</table>';

		// Products section with conditional help text based on API mode.
		echo '<h2>' . \esc_html__( 'Products', 'frumbik-affiliate-hub' ) . '</h2>';
		$api_mode = ApiClientFactory::detect_mode();
		if ( 'zero' === $api_mode ) {
			echo '<p class="description">' . \esc_html__( 'Add products by ASIN or Amazon URL. No API is configured — products will be saved as stubs with basic data only. Configure API credentials in Settings > Amazon to enable automatic product data enrichment.', 'frumbik-affiliate-hub' ) . '</p>';
		} else {
			echo '<p class="description">' . \esc_html__( 'Add products by ASIN or Amazon URL. New products will be automatically enriched with titles, images, and pricing via the Amazon API on save.', 'frumbik-affiliate-hub' ) . '</p>';
		}

		echo '<div id="afh-comparison-products">';
		echo '<table class="widefat" id="afh-products-table">';
		echo '<thead><tr>';
		echo '<th class="afh-col-sort">' . \esc_html__( '#', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th>' . \esc_html__( 'ASIN / URL', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th>' . \esc_html__( 'Product Title', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th>' . \esc_html__( 'Marketplace', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th>' . \esc_html__( 'Badge', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th>' . \esc_html__( 'Highlight', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th class="afh-col-actions">' . \esc_html__( 'Actions', 'frumbik-affiliate-hub' ) . '</th>';
		echo '</tr></thead>';
		echo '<tbody id="afh-products-body">';

		if ( ! empty( $items ) ) {
			$row_index = 0;
			foreach ( $items as $item ) {
				$this->render_product_row( $row_index, $item );
				++$row_index;
			}
		}

		echo '</tbody>';
		echo '</table>';

		echo '<p style="margin-top: 10px;">';
		echo '<button type="button" class="button" id="afh-add-product">' . \esc_html__( 'Add Product', 'frumbik-affiliate-hub' ) . '</button>';
		echo '</p>';
		echo '</div>';

		// Submit buttons.
		echo '<p class="submit">';
		echo '<input type="submit" name="submit" class="button button-primary" value="' . \esc_attr__( 'Save Comparison', 'frumbik-affiliate-hub' ) . '" />';
		echo ' <a href="' . \esc_url( $back_url ) . '" class="button">' . \esc_html__( 'Cancel', 'frumbik-affiliate-hub' ) . '</a>';

		if ( ! $is_new ) {
			echo '<span style="margin-left: 15px;">';
			echo \esc_html__( 'Shortcode:', 'frumbik-affiliate-hub' ) . ' <code>[afh_comparison id="' . \esc_html( (string) $id ) . '"]</code>';
			if ( '' !== $slug ) {
				echo ' ' . \esc_html__( 'or', 'frumbik-affiliate-hub' ) . ' <code>[afh_comparison slug="' . \esc_html( $slug ) . '"]</code>';
			}
			echo '</span>';
		}

		echo '</p>';
		echo '</form>';
		echo '</div>';

		// Hidden template row for JavaScript cloning.
		echo '<script type="text/html" id="tmpl-afh-product-row">';
		$this->render_product_row( '{{INDEX}}', null );
		echo '</script>';
	}

	/**
	 * Render a single product row in the edit form.
	 *
	 * @param int|string  $index Row index or placeholder.
	 * @param object|null $item  Item+product row from DB, or null for empty row.
	 * @return void
	 */
	private function render_product_row( $index, ?object $item ): void {
		$asin          = $item->asin ?? '';
		$product_title = $item->title ?? '';
		$marketplace   = $item->marketplace ?? \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
		$badge         = $item->badge ?? '';
		$is_highlight  = ! empty( $item->is_highlighted ) ? 1 : 0;
		$product_id    = $item->product_id ?? 0;
		$marketplaces  = Marketplace::get_all();

		$prefix = 'products[' . $index . ']';

		echo '<tr class="afh-product-row">';
		echo '<td class="afh-col-sort"><span class="dashicons dashicons-menu" title="' . \esc_attr__( 'Drag to reorder', 'frumbik-affiliate-hub' ) . '"></span></td>';

		// ASIN input.
		echo '<td>';
		echo '<input type="text" name="' . \esc_attr( $prefix . '[asin]' ) . '" value="' . \esc_attr( $asin ) . '" class="regular-text afh-asin-input" placeholder="' . \esc_attr__( 'ASIN or Amazon URL', 'frumbik-affiliate-hub' ) . '" required />';
		echo '<input type="hidden" name="' . \esc_attr( $prefix . '[product_id]' ) . '" value="' . \esc_attr( (string) $product_id ) . '" />';
		echo '</td>';

		// Product title (read-only display).
		echo '<td><span class="afh-product-title">' . \esc_html( $product_title ) . '</span></td>';

		// Marketplace select.
		echo '<td><select name="' . \esc_attr( $prefix . '[marketplace]' ) . '" class="afh-marketplace-select">';
		foreach ( $marketplaces as $code => $label ) {
			echo '<option value="' . \esc_attr( $code ) . '"' . \selected( $marketplace, $code, false ) . '>' . \esc_html( $label ) . '</option>';
		}
		echo '</select></td>';

		// Badge select.
		echo '<td><select name="' . \esc_attr( $prefix . '[badge]' ) . '">';
		$badges = array(
			''              => \__( '-- None --', 'frumbik-affiliate-hub' ),
			'best-choice'   => \__( 'Best Choice', 'frumbik-affiliate-hub' ),
			'best-value'    => \__( 'Best Value', 'frumbik-affiliate-hub' ),
			'premium-pick'  => \__( 'Premium Pick', 'frumbik-affiliate-hub' ),
			'budget-pick'   => \__( 'Budget Pick', 'frumbik-affiliate-hub' ),
			'editor-choice' => \__( "Editor's Choice", 'frumbik-affiliate-hub' ),
		);
		foreach ( $badges as $badge_val => $badge_label ) {
			echo '<option value="' . \esc_attr( $badge_val ) . '"' . \selected( $badge, $badge_val, false ) . '>' . \esc_html( $badge_label ) . '</option>';
		}
		echo '</select></td>';

		// Highlight checkbox.
		echo '<td><input type="checkbox" name="' . \esc_attr( $prefix . '[highlighted]' ) . '" value="1"' . \checked( $is_highlight, 1, false ) . ' /></td>';

		// Action buttons: Edit + Remove.
		echo '<td class="afh-col-actions">';

		// Edit pencil — links to ProductEditor (requires manage_options, matching ProductEditor capability gate).
		if ( \is_int( $index ) && $product_id > 0 && \current_user_can( 'manage_options' ) ) {
			$edit_url = \admin_url( 'admin.php?page=frumbik-amazon-products&action=edit&product_id=' . \absint( $product_id ) );
			echo '<a href="' . \esc_url( $edit_url ) . '" class="button button-small" title="' . \esc_attr__( 'Edit Product', 'frumbik-affiliate-hub' ) . '" target="_blank">';
			echo '<span class="dashicons dashicons-edit" style="font-size: 14px; width: 14px; height: 14px; vertical-align: middle;"></span>';
			echo '</a> ';
		}

		echo '<button type="button" class="button button-small afh-remove-product" title="' . \esc_attr__( 'Remove', 'frumbik-affiliate-hub' ) . '">';
		echo '<span class="dashicons dashicons-trash"></span>';
		echo '</button>';
		echo '</td>';

		echo '</tr>';
	}

	/**
	 * Handle save form submission.
	 *
	 * Hooked to admin_init. Processes the comparison form data.
	 *
	 * @return void
	 */
	public function handle_save(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- We verify nonce immediately below.
		if ( ! isset( $_POST['action'] ) || 'frumbik_save_comparison' !== $_POST['action'] ) {
			return;
		}

		if ( ! isset( $_POST['frumbik_comparison_nonce'] )
			|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_comparison_nonce'] ) ), 'frumbik_amazon_comparison_save' )
		) {
			\wp_die( \esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ) );
		}

		if ( ! \current_user_can( 'publish_posts' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to manage comparisons.', 'frumbik-affiliate-hub' ) );
		}

		$comparison_id = isset( $_POST['comparison_id'] ) ? \absint( $_POST['comparison_id'] ) : 0;
		$title         = isset( $_POST['comparison_title'] ) ? \sanitize_text_field( \wp_unslash( $_POST['comparison_title'] ) ) : '';
		$slug          = isset( $_POST['comparison_slug'] ) ? \sanitize_title( \wp_unslash( $_POST['comparison_slug'] ) ) : '';
		$layout        = isset( $_POST['comparison_layout'] ) ? \sanitize_text_field( \wp_unslash( $_POST['comparison_layout'] ) ) : 'table';
		$description   = isset( $_POST['comparison_description'] ) ? \sanitize_textarea_field( \wp_unslash( $_POST['comparison_description'] ) ) : '';

		if ( '' === $title ) {
			\wp_die( \esc_html__( 'Comparison name is required.', 'frumbik-affiliate-hub' ) );
		}

		// Validate layout.
		if ( ! \in_array( $layout, array( 'table', 'cards' ), true ) ) {
			$layout = 'table';
		}

		$data = array(
			'title'       => $title,
			'slug'        => $slug,
			'description' => $description,
			'layout'      => $layout,
		);

		if ( 0 === $comparison_id ) {
			// Create new.
			$comparison_id = $this->db->create_comparison( $data );
			if ( 0 === $comparison_id ) {
				\wp_die( \esc_html__( 'Failed to create comparison.', 'frumbik-affiliate-hub' ) );
			}
		} else {
			// Update existing.
			$this->db->update_comparison( $comparison_id, $data );
		}

		// Process products and attempt API enrichment for stubs.
		$enrichment = $this->save_products( $comparison_id );

		// Redirect back to edit page with success message + enrichment info.
		$redirect_url = \admin_url( 'admin.php?page=frumbik-amazon-comparisons&action=edit&comparison_id=' . $comparison_id . '&saved=1' );

		if ( $enrichment['attempted'] > 0 ) {
			$redirect_url = \add_query_arg( 'enriched', $enrichment['enriched'], $redirect_url );
			$redirect_url = \add_query_arg( 'enrich_failed', $enrichment['failed'], $redirect_url );
		}

		\wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Save the product items for a comparison.
	 *
	 * Builds the full list of resolved items FIRST, then deletes existing
	 * rows and re-inserts. This prevents data loss when product resolution
	 * or stub creation fails mid-loop.
	 *
	 * After the transaction, attempts immediate API enrichment for any
	 * newly created stubs when a real API client is available.
	 *
	 * @param int $comparison_id Comparison ID.
	 * @return array{ attempted: int, enriched: int, failed: int } Enrichment results.
	 */
	private function save_products( int $comparison_id ): array {
		global $wpdb;

		$enrichment = array(
			'attempted' => 0,
			'enriched'  => 0,
			'failed'    => 0,
		);

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified in handle_save().
		$products = isset( $_POST['products'] ) && \is_array( $_POST['products'] ) ? $_POST['products'] : array();

		// Phase 1: Build the complete list of resolved items BEFORE deleting anything.
		// Also track which ASINs are newly created stubs for enrichment.
		$resolved_items = array();
		$stub_asins     = array(); // Keyed by marketplace => array of ASINs.

		foreach ( $products as $product_data ) {
			// W4: Guard against non-array entries in POST data.
			if ( ! \is_array( $product_data ) ) {
				continue;
			}

			$raw_input = isset( $product_data['asin'] )
				? \sanitize_text_field( \wp_unslash( $product_data['asin'] ) )
				: '';

			// Accept both bare ASINs and full Amazon URLs.
			$parsed = AsinExtractor::parse( $raw_input );
			$asin   = $parsed['asin'];

			if ( null === $asin ) {
				continue;
			}

			$marketplace = isset( $product_data['marketplace'] )
				? \strtoupper( \sanitize_text_field( \wp_unslash( $product_data['marketplace'] ) ) )
				: 'US';

			// If input was a URL and user did not explicitly change the marketplace
			// dropdown from default, infer marketplace from the URL domain.
			$default_marketplace = \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
			if ( null !== $parsed['marketplace'] && $marketplace === $default_marketplace ) {
				$marketplace = $parsed['marketplace'];
			}

			if ( ! Marketplace::is_valid( $marketplace ) ) {
				$marketplace = 'US';
			}

			// Check if this ASIN already exists before resolving (to detect new stubs).
			$existing_product = $this->get_existing_product( $asin, $marketplace );
			$was_stub_before  = false;

			if ( null === $existing_product ) {
				// Will be created as a new stub by resolve_product_id().
				$was_stub_before = true;
			} elseif ( $existing_product->title === $asin && null === $existing_product->last_api_fetch ) {
				// Already exists but still a stub (title === ASIN, never fetched).
				$was_stub_before = true;
			}

			// Resolve product_id from ASIN + marketplace (auto-creates stub if needed).
			$product_id = $this->resolve_product_id( $asin, $marketplace );
			if ( 0 === $product_id ) {
				continue;
			}

			// Track stub ASINs for enrichment.
			if ( $was_stub_before ) {
				if ( ! isset( $stub_asins[ $marketplace ] ) ) {
					$stub_asins[ $marketplace ] = array();
				}
				$stub_asins[ $marketplace ][] = $asin;
			}

			$badge          = isset( $product_data['badge'] )
				? \sanitize_text_field( \wp_unslash( $product_data['badge'] ) )
				: '';
			$is_highlighted = ! empty( $product_data['highlighted'] ) ? true : false;

			// C3: Validate badge against allowed values.
			$allowed_badges = array( '', 'best-choice', 'best-value', 'premium-pick', 'budget-pick', 'editor-choice' );
			if ( ! \in_array( $badge, $allowed_badges, true ) ) {
				$badge = '';
			}

			$resolved_items[] = array(
				'product_id'     => $product_id,
				'badge'          => $badge,
				'is_highlighted' => $is_highlighted,
			);
		}

		// Phase B: Immediate API enrichment for stubs BEFORE the transaction.
		// This ensures enriched data is already in the DB when items are inserted.
		if ( ! empty( $stub_asins ) ) {
			$enrichment = $this->enrich_stubs( $stub_asins );
		}

		// C2: Wrap delete + re-insert in a transaction to prevent partial data loss.
		$items_table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Transaction for atomic delete+reinsert.
		$wpdb->query( 'START TRANSACTION' );

		try {
			// Phase 2: Delete existing items only AFTER we have resolved all new items.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cascade re-insert on comparison save.
			$wpdb->delete(
				$items_table,
				array( 'comparison_id' => $comparison_id ),
				array( '%d' )
			);

			// Phase 3: Re-insert resolved items in order.
			$sort_order = 0;
			foreach ( $resolved_items as $item ) {
				$result = $this->db->add_item(
					$comparison_id,
					$item['product_id'],
					$sort_order,
					$item['badge'],
					'',
					$item['is_highlighted']
				);

				if ( 0 === $result ) {
					throw new \RuntimeException( 'Failed to insert comparison item.' );
				}

				++$sort_order;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Commit transaction.
			$wpdb->query( 'COMMIT' );
		} catch ( \RuntimeException $e ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rollback on failure.
			$wpdb->query( 'ROLLBACK' );
		}

		return $enrichment;
	}

	/**
	 * Attempt immediate API enrichment for newly created stub products.
	 *
	 * Groups ASINs by marketplace, calls the API get_items() for each group
	 * (max 10 per call), and upserts enriched data via ProductCache::set().
	 *
	 * @param array<string, string[]> $stub_asins Marketplace => array of ASINs.
	 * @return array{ attempted: int, enriched: int, failed: int }
	 */
	private function enrich_stubs( array $stub_asins ): array {
		$result = array(
			'attempted' => 0,
			'enriched'  => 0,
			'failed'    => 0,
		);

		// Check if a real API is available (not zero-API mode).
		try {
			$client = ApiClientFactory::create();
		} catch ( \Throwable $e ) {
			return $result;
		}

		if ( null === $client || 'zero' === $client->get_type() ) {
			return $result;
		}

		$cache = new ProductCache();

		foreach ( $stub_asins as $marketplace => $asins ) {
			// Deduplicate ASINs within the same marketplace.
			$asins = \array_unique( $asins );

			// API supports max 10 ASINs per call — batch if needed.
			$batches = \array_chunk( $asins, 10 );

			foreach ( $batches as $batch ) {
				$result['attempted'] += \count( $batch );

				try {
					$api_results = $client->get_items( $batch, $marketplace );
				} catch ( \Throwable $e ) {
					$result['failed'] += \count( $batch );
					continue;
				}

				if ( empty( $api_results ) || ! \is_array( $api_results ) ) {
					$result['failed'] += \count( $batch );
					continue;
				}

				foreach ( $batch as $asin ) {
					if ( isset( $api_results[ $asin ] ) && $api_results[ $asin ] instanceof Product ) {
						// API clients return Product objects keyed by ASIN.
						$cache->set( $api_results[ $asin ] );
						++$result['enriched'];
					} else {
						++$result['failed'];
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Get an existing product row from the database.
	 *
	 * @param string $asin        ASIN code.
	 * @param string $marketplace Marketplace code.
	 * @return object|null DB row or null if not found.
	 */
	private function get_existing_product( string $asin, string $marketplace ): ?object {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Product existence check for enrichment decision.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, title, last_api_fetch FROM %i WHERE asin = %s AND marketplace = %s LIMIT 1',
				$table,
				$asin,
				$marketplace
			)
		);

		return $row ?: null;
	}

	/**
	 * Resolve a product's database ID from its ASIN and marketplace.
	 *
	 * If no product row exists yet, a minimal placeholder is created
	 * (is_manual = 1, api_source = 'manual') so the comparison item
	 * can reference a valid product_id. The placeholder will be enriched
	 * later when the API fetches real data.
	 *
	 * Uses INSERT IGNORE to handle concurrent saves for the same ASIN
	 * without race conditions. If insert_id is 0 (duplicate existed),
	 * a re-SELECT fetches the existing row ID.
	 *
	 * @param string $asin        ASIN code.
	 * @param string $marketplace Marketplace code.
	 * @return int Product ID or 0 on failure.
	 */
	private function resolve_product_id( string $asin, string $marketplace ): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- ASIN lookup for comparison item save.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, is_active FROM %i WHERE asin = %s AND marketplace = %s LIMIT 1',
				$table,
				$asin,
				$marketplace
			)
		);

		if ( $row ) {
			$product_id = \absint( $row->id );

			// Re-activate soft-deleted products when referenced by a comparison.
			if ( 0 === (int) $row->is_active ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Re-activate soft-deleted product for comparison use.
				$wpdb->update(
					$table,
					array(
						'is_active'  => 1,
						'updated_at' => \gmdate( 'Y-m-d H:i:s' ),
					),
					array( 'id' => $product_id ),
					array( '%d', '%s' ),
					array( '%d' )
				);
			}

			return $product_id;
		}

		// Product does not exist yet — create a minimal placeholder row
		// so the comparison item has a valid product_id to reference.
		$now = \gmdate( 'Y-m-d H:i:s' );

		// W3: Build affiliate_url and partner_tag for the stub.
		$partner_tag   = $this->get_partner_tag( $marketplace );
		$domain        = Marketplace::get_domain( $marketplace );
		$affiliate_url = '';

		if ( '' !== $domain ) {
			$affiliate_url = 'https://' . $domain . '/dp/' . $asin;
			if ( '' !== $partner_tag ) {
				$affiliate_url .= '?tag=' . $partner_tag;
			}
		}

		// C1: Use INSERT IGNORE to avoid race condition on concurrent saves
		// for the same ASIN+marketplace. The UNIQUE KEY prevents duplicates.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Auto-creating placeholder product row for comparison item.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO %i
					(asin, marketplace, title, affiliate_url, partner_tag, api_source, is_manual, is_active, created_at, updated_at)
				VALUES (%s, %s, %s, %s, %s, %s, %d, %d, %s, %s)",
				$table,
				$asin,
				$marketplace,
				$asin, // Temporary title; replaced on first API fetch.
				$affiliate_url,
				$partner_tag,
				'manual',
				1,
				1,
				$now,
				$now
			)
		);

		// If insert_id > 0, the row was freshly inserted.
		if ( $wpdb->insert_id > 0 ) {
			return (int) $wpdb->insert_id;
		}

		// Duplicate existed (INSERT IGNORE silently skipped) — re-SELECT.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Re-SELECT after INSERT IGNORE for race-condition safety.
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE asin = %s AND marketplace = %s LIMIT 1',
				$table,
				$asin,
				$marketplace
			)
		);

		return $existing_id ? \absint( $existing_id ) : 0;
	}

	/**
	 * Get the partner tag for a marketplace.
	 *
	 * Reads from the JSON-encoded per-marketplace tags option,
	 * falling back to the default PA-API partner tag.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return string Partner tag or empty string.
	 */
	private function get_partner_tag( string $marketplace ): string {
		$tags_json = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );

		if ( '' !== $tags_json ) {
			$tags = \json_decode( $tags_json, true );
			if ( \is_array( $tags ) && ! empty( $tags[ $marketplace ] ) ) {
				return $tags[ $marketplace ];
			}
		}

		return \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
	}

	/**
	 * Handle comparison deletion.
	 *
	 * @return void
	 */
	public function handle_delete(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- We verify nonce immediately below.
		if ( ! isset( $_GET['page'] ) || 'frumbik-amazon-comparisons' !== $_GET['page'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- We verify nonce immediately below.
		if ( ! isset( $_GET['action'] ) || 'delete' !== $_GET['action'] ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- We verify nonce immediately below.
		$comparison_id = isset( $_GET['comparison_id'] ) ? \absint( $_GET['comparison_id'] ) : 0;

		if ( 0 === $comparison_id ) {
			return;
		}

		if ( ! isset( $_GET['_wpnonce'] )
			|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'frumbik_amazon_comparison_delete_' . $comparison_id )
		) {
			\wp_die( \esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ) );
		}

		if ( ! \current_user_can( 'publish_posts' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to delete comparisons.', 'frumbik-affiliate-hub' ) );
		}

		$this->db->delete_comparison( $comparison_id );

		\wp_safe_redirect( \admin_url( 'admin.php?page=frumbik-amazon-comparisons&deleted=1' ) );
		exit;
	}

	/**
	 * Enqueue admin assets on comparison builder pages only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		// jQuery UI Sortable for drag-and-drop product reordering.
		\wp_enqueue_script( 'jquery-ui-sortable' );

		// Inline CSS for the comparison builder admin.
		$css = '
			.afh-col-sort { width: 40px; text-align: center; cursor: move; }
			.afh-col-sort .dashicons { vertical-align: middle; color: #999; }
			.afh-col-actions { width: 60px; text-align: center; }
			.afh-asin-input { width: 100%; max-width: 450px; font-family: monospace; }
			.afh-marketplace-select { width: auto; min-width: 70px; }
			.afh-product-title { color: #666; font-style: italic; }
			.afh-remove-product .dashicons { font-size: 16px; width: 16px; height: 16px; vertical-align: middle; color: #b32d2e; }
			#afh-products-table th { padding: 8px 10px; }
			#afh-products-table td { padding: 6px 10px; vertical-align: middle; }
			.afh-product-row.ui-sortable-helper {
				background: #fff !important;
				box-shadow: 0 2px 8px rgba(0,0,0,0.15);
			}
			.afh-sortable-placeholder {
				height: 45px;
				background: #f0f6fc;
				border: 2px dashed #2271b1;
			}
			.afh-sortable-placeholder td {
				visibility: hidden;
			}
			.afh-col-sort .dashicons {
				cursor: grab;
				color: #999;
			}
			.afh-col-sort .dashicons:hover {
				color: #2271b1;
			}
		';

		\wp_add_inline_style( 'common', $css );

		// Inline JS for add/remove product rows.
		$js = '
			(function() {
				"use strict";

				var productIndex = ' . \absint( $this->get_current_product_count() ) . ';

				document.addEventListener("DOMContentLoaded", function() {
					var addBtn = document.getElementById("afh-add-product");
					if (addBtn) {
						addBtn.addEventListener("click", function() {
							var template = document.getElementById("tmpl-afh-product-row");
							if (!template) return;

							var html = template.innerHTML.replace(/\{\{INDEX\}\}/g, productIndex);
							productIndex++;

							var tbody = document.getElementById("afh-products-body");
							if (!tbody) return;

							var temp = document.createElement("tbody");
							temp.innerHTML = html;
							var newRow = temp.firstElementChild;
							if (newRow) {
								tbody.appendChild(newRow);
								attachRemoveHandler(newRow);
							}
						});
					}

					// Attach remove handlers to existing rows.
					var rows = document.querySelectorAll(".afh-remove-product");
					for (var i = 0; i < rows.length; i++) {
						(function(btn) {
							btn.addEventListener("click", function() {
								var row = btn.closest("tr");
								if (row) row.remove();
							});
						})(rows[i]);
					}

					// Drag-and-drop reorder via jQuery UI Sortable.
					if (typeof jQuery !== "undefined" && jQuery.fn.sortable) {
						var $tbody = jQuery("#afh-products-body");
						if ($tbody.length) {
							$tbody.sortable({
								handle: ".afh-col-sort",
								axis: "y",
								cursor: "move",
								opacity: 0.8,
								placeholder: "afh-sortable-placeholder",
								helper: function(e, tr) {
									// Preserve column widths during drag.
									var $originals = tr.children();
									var $helper = tr.clone();
									$helper.children().each(function(index) {
										jQuery(this).width($originals.eq(index).outerWidth());
									});
									return $helper;
								},
								start: function(e, ui) {
									// Set placeholder height to match row.
									ui.placeholder.height(ui.helper.outerHeight());
								},
								update: function(e, ui) {
									// Re-index product input names after reorder.
									$tbody.find("tr").each(function(index) {
										jQuery(this).find("input, select").each(function() {
											var name = jQuery(this).attr("name");
											if (name) {
												name = name.replace(/products\[\d+\]/, "products[" + index + "]");
												jQuery(this).attr("name", name);
											}
										});
									});
									// Update productIndex to reflect new count.
									productIndex = $tbody.find("tr").length;
								}
							});
						}
					}

					// Auto-generate slug from title.
					var titleField = document.getElementById("comparison_title");
					var slugField = document.getElementById("comparison_slug");
					if (titleField && slugField) {
						titleField.addEventListener("input", function() {
							if (slugField.value === "" || slugField.dataset.autoGenerated === "1") {
								slugField.value = titleField.value.toLowerCase()
									.replace(/[^a-z0-9]+/g, "-")
									.replace(/^-|-$/g, "");
								slugField.dataset.autoGenerated = "1";
							}
						});
						slugField.addEventListener("input", function() {
							slugField.dataset.autoGenerated = "0";
						});
					}

					// C4: Client-side ASIN extraction from Amazon URLs on paste/blur.
					attachAsinExtractors(document);
				});

				// Domain-to-marketplace reverse map for client-side detection.
				var domainMap = ' . \wp_json_encode( $this->get_domain_to_marketplace_map() ) . ';

				// ASIN URL pattern — mirrors AsinExtractor::URL_ASIN_PATTERN.
				var asinUrlPattern = /\/(?:dp|gp\/product|gp\/aw\/d|ASIN|exec\/obidos\/ASIN)\/([A-Z0-9]{10})/i;
				var bareAsinPattern = /^[A-Z0-9]{10}$/;

				function extractAsinFromInput(input) {
					var val = input.value.trim();
					if (!val) return;

					var upper = val.toUpperCase();

					// Already a bare ASIN — nothing to extract.
					if (bareAsinPattern.test(upper)) return;

					// Try URL extraction.
					var match = val.match(asinUrlPattern);
					if (match) {
						input.value = match[1].toUpperCase();

						// Auto-detect marketplace from URL hostname.
						try {
							var url = new URL(val);
							var host = url.hostname.toLowerCase();
							var code = domainMap[host] || domainMap[host.replace(/^www\./, "")] || null;
							if (code) {
								var row = input.closest("tr");
								if (row) {
									var select = row.querySelector(".afh-marketplace-select");
									if (select) {
										select.value = code;
									}
								}
							}
						} catch (e) {
							// Not a valid URL — ignore.
						}
					}
				}

				function attachAsinExtractors(container) {
					var inputs = container.querySelectorAll(".afh-asin-input");
					for (var i = 0; i < inputs.length; i++) {
						(function(input) {
							input.addEventListener("paste", function() {
								// Use setTimeout to read value after paste is applied.
								setTimeout(function() { extractAsinFromInput(input); }, 0);
							});
							input.addEventListener("blur", function() {
								extractAsinFromInput(input);
							});
						})(inputs[i]);
					}
				}

				function attachRemoveHandler(row) {
					var btn = row.querySelector(".afh-remove-product");
					if (btn) {
						btn.addEventListener("click", function() {
							row.remove();
						});
					}
					// Also attach ASIN extractors to new row inputs.
					attachAsinExtractors(row);
				}
			})();
		';

		\wp_add_inline_script( 'jquery-core', $js, 'after' );
	}

	/**
	 * Get the current count of product rows in the form.
	 *
	 * Used to set the initial JS product index for new row insertion.
	 *
	 * @return int Current product count.
	 */
	private function get_current_product_count(): int {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only count for JS initialization.
		$comparison_id = isset( $_GET['comparison_id'] ) ? \absint( $_GET['comparison_id'] ) : 0;

		if ( 0 === $comparison_id ) {
			return 0;
		}

		$items = $this->db->get_items( $comparison_id );

		return \count( $items );
	}

	/**
	 * Build a domain-to-marketplace-code map for client-side ASIN extraction.
	 *
	 * Returns a flat associative array where keys are Amazon hostnames
	 * (both with and without "www.") and values are marketplace codes.
	 *
	 * @return array<string, string>
	 */
	private function get_domain_to_marketplace_map(): array {
		$map = array();

		foreach ( Marketplace::MARKETPLACE_DOMAINS as $code => $domain ) {
			$map[ $domain ] = $code;
			$bare = \preg_replace( '/^www\./', '', $domain );
			if ( $bare !== $domain ) {
				$map[ $bare ] = $code;
			}
		}

		return $map;
	}
}
