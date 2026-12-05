<?php
/**
 * Product Editor Admin Page
 *
 * Provides a product edit form for manual data entry and API enrichment.
 * Registered as a sub-view within the Amazon Products admin area.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Admin
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiClientFactory;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiException;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Cache\ProductCache;
use Frumbik\AffiliateHub\Modules\AmazonProducts\DB;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Geo\MarketplaceBridge;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;

class ProductEditor {

	/**
	 * Product cache layer.
	 *
	 * @var ProductCache
	 */
	private ProductCache $cache;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->cache = new ProductCache();
	}

	/**
	 * Register hooks for form save and API fetch actions.
	 *
	 * @return void
	 */
	public function register(): void {
		\add_action( 'admin_init', array( $this, 'handle_save' ) );
		\add_action( 'admin_init', array( $this, 'handle_fetch_from_api' ) );
	}

	/**
	 * Render the product edit form.
	 *
	 * @param int $product_id Database product ID.
	 * @return void
	 */
	public function render( int $product_id ): void {
		$product = $this->get_product_by_id( $product_id );

		if ( null === $product ) {
			echo '<div class="wrap"><div class="notice notice-error"><p>';
			echo \esc_html__( 'Product not found.', 'frumbik-affiliate-hub' );
			echo '</p></div></div>';
			return;
		}

		$back_url       = \admin_url( 'admin.php?page=frumbik-amazon-products' );
		$has_api        = ApiClientFactory::has_creators_credentials() || ApiClientFactory::has_paapi_credentials();
		$marketplace_label = Marketplace::get_label( $product->marketplace );
		$marketplace_currency = Marketplace::get_currency( $product->marketplace );

		// All available currencies from marketplaces (unique).
		$all_currencies = \array_unique( \array_values( Marketplace::MARKETPLACE_CURRENCIES ) );
		\sort( $all_currencies );

		echo '<div class="wrap">';
		echo '<h1>' . \esc_html__( 'Edit Product', 'frumbik-affiliate-hub' ) . '</h1>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checking for display of admin notice.
		if ( isset( $_GET['saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo \esc_html__( 'Product saved successfully.', 'frumbik-affiliate-hub' );
			echo '</p></div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checking for display of admin notice.
		if ( isset( $_GET['fetched'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo \esc_html__( 'Product data fetched from API successfully.', 'frumbik-affiliate-hub' );
			echo '</p></div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only checking for display of admin notice.
		if ( isset( $_GET['fetch_error'] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>';
			echo \esc_html__( 'API fetch failed. The product could not be found via API, or API credentials are invalid.', 'frumbik-affiliate-hub' );
			echo '</p></div>';
		}

		$form_action_url = \admin_url( 'admin.php?page=frumbik-amazon-products' );

		echo '<form method="post" action="' . \esc_url( $form_action_url ) . '">';
		echo '<input type="hidden" name="action" value="frumbik_save_product" />';
		echo '<input type="hidden" name="product_id" value="' . \esc_attr( (string) $product->id ) . '" />';
		\wp_nonce_field( 'frumbik_amazon_product_save_' . $product->id, 'frumbik_product_nonce' );

		echo '<table class="form-table" role="presentation">';

		// ASIN (read-only).
		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'ASIN', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td><code>' . \esc_html( $product->asin ) . '</code></td>';
		echo '</tr>';

		// Marketplace (read-only).
		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Marketplace', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>' . \esc_html( $marketplace_label ?: $product->marketplace ) . '</td>';
		echo '</tr>';

		// Title.
		echo '<tr>';
		echo '<th scope="row"><label for="product_title">' . \esc_html__( 'Title', 'frumbik-affiliate-hub' ) . ' <span class="required">*</span></label></th>';
		echo '<td><input type="text" name="product_title" id="product_title" class="large-text" value="' . \esc_attr( $product->title ) . '" required /></td>';
		echo '</tr>';

		// Brand.
		echo '<tr>';
		echo '<th scope="row"><label for="product_brand">' . \esc_html__( 'Brand', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><input type="text" name="product_brand" id="product_brand" class="regular-text" value="' . \esc_attr( $product->brand ) . '" /></td>';
		echo '</tr>';

		// Description.
		echo '<tr>';
		echo '<th scope="row"><label for="product_description">' . \esc_html__( 'Description', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><textarea name="product_description" id="product_description" class="large-text" rows="4">' . \esc_textarea( $product->description ) . '</textarea></td>';
		echo '</tr>';

		// Current Price.
		echo '<tr>';
		echo '<th scope="row"><label for="product_current_price">' . \esc_html__( 'Current Price', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><input type="number" name="product_current_price" id="product_current_price" class="small-text" step="0.01" min="0" value="' . \esc_attr( (string) $product->current_price ) . '" /></td>';
		echo '</tr>';

		// Original Price.
		echo '<tr>';
		echo '<th scope="row"><label for="product_original_price">' . \esc_html__( 'Original Price', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><input type="number" name="product_original_price" id="product_original_price" class="small-text" step="0.01" min="0" value="' . \esc_attr( (string) $product->original_price ) . '" /></td>';
		echo '</tr>';

		// Currency.
		echo '<tr>';
		echo '<th scope="row"><label for="product_currency">' . \esc_html__( 'Currency', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><select name="product_currency" id="product_currency">';
		foreach ( $all_currencies as $cur ) {
			echo '<option value="' . \esc_attr( $cur ) . '"' . \selected( $product->currency, $cur, false ) . '>' . \esc_html( $cur ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">';
		/* translators: %s: default currency code for the marketplace */
		printf( \esc_html__( 'Default for this marketplace: %s', 'frumbik-affiliate-hub' ), \esc_html( $marketplace_currency ) );
		echo '</p></td>';
		echo '</tr>';

		// Image URL.
		echo '<tr>';
		echo '<th scope="row"><label for="product_image_url">' . \esc_html__( 'Image URL', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td>';
		echo '<input type="url" name="product_image_url" id="product_image_url" class="large-text" value="' . \esc_attr( $product->image_url ) . '" />';
		echo '<div id="afh-image-preview" style="margin-top: 10px;">';
		if ( ! empty( $product->image_url ) ) {
			echo '<img src="' . \esc_url( $product->image_url ) . '" alt="' . \esc_attr__( 'Product preview', 'frumbik-affiliate-hub' ) . '" style="max-width: 150px; max-height: 150px; border: 1px solid #ddd; border-radius: 4px; padding: 4px;" />';
		}
		echo '</div>';
		echo '</td>';
		echo '</tr>';

		// Rating.
		echo '<tr>';
		echo '<th scope="row"><label for="product_rating">' . \esc_html__( 'Rating', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><input type="number" name="product_rating" id="product_rating" class="small-text" step="0.1" min="0" max="5" value="' . \esc_attr( (string) $product->rating ) . '" /></td>';
		echo '</tr>';

		// Number of Reviews.
		echo '<tr>';
		echo '<th scope="row"><label for="product_rating_count">' . \esc_html__( 'Number of Reviews', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td><input type="number" name="product_rating_count" id="product_rating_count" class="small-text" step="1" min="0" value="' . \esc_attr( (string) $product->rating_count ) . '" /></td>';
		echo '</tr>';

		// Prime Eligible.
		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Prime Eligible', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td><label for="product_is_prime"><input type="checkbox" name="product_is_prime" id="product_is_prime" value="1"' . \checked( $product->is_prime, true, false ) . ' /> ';
		echo \esc_html__( 'This product is Prime eligible', 'frumbik-affiliate-hub' ) . '</label></td>';
		echo '</tr>';

		// Affiliate URL.
		echo '<tr>';
		echo '<th scope="row"><label for="product_affiliate_url">' . \esc_html__( 'Affiliate URL', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td>';
		echo '<input type="url" name="product_affiliate_url" id="product_affiliate_url" class="large-text" value="' . \esc_attr( $product->affiliate_url ) . '" />';
		echo '<p class="description">' . \esc_html__( 'Auto-generated from ASIN and partner tag. Edit only if you need a custom URL.', 'frumbik-affiliate-hub' ) . '</p>';
		echo '</td>';
		echo '</tr>';

		// Partner Tag.
		$partner_tag_value = $product->partner_tag;
		if ( '' === $partner_tag_value ) {
			$partner_tag_value = MarketplaceBridge::get_partner_tag( $product->marketplace );
		}

		echo '<tr>';
		echo '<th scope="row"><label for="product_partner_tag">' . \esc_html__( 'Partner Tag', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td>';
		echo '<input type="text" name="product_partner_tag" id="product_partner_tag" class="regular-text" value="' . \esc_attr( $partner_tag_value ) . '" />';
		echo '<p class="description">' . \esc_html__( 'Your Amazon Associates partner tag. Used in the affiliate URL.', 'frumbik-affiliate-hub' ) . '</p>';
		if ( '' === $partner_tag_value ) {
			echo '<div class="notice notice-warning inline" style="margin: 8px 0 0;"><p>';
			echo \esc_html__( 'No partner tag set — affiliate links will not earn commission.', 'frumbik-affiliate-hub' );
			echo '</p></div>';
		}
		echo '</td>';
		echo '</tr>';

		echo '</table>';

		// Read-only info section.
		echo '<h2>' . \esc_html__( 'Product Info', 'frumbik-affiliate-hub' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';

		// Data Source.
		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Data Source', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>' . \esc_html( $this->format_api_source( $product->api_source ) ) . '</td>';
		echo '</tr>';

		// Last API Fetch.
		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Last API Fetch', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>';
		if ( ! empty( $product->last_api_fetch ) ) {
			echo \esc_html( \date_i18n( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), \strtotime( $product->last_api_fetch ) ) );
		} else {
			echo '<em>' . \esc_html__( 'Never', 'frumbik-affiliate-hub' ) . '</em>';
		}
		echo '</td>';
		echo '</tr>';

		// Display Count.
		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Display Count', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>' . \esc_html( (string) $this->get_display_count( $product->id ) ) . '</td>';
		echo '</tr>';

		// Created.
		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Created', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>';
		if ( ! empty( $product->created_at ) ) {
			echo \esc_html( \date_i18n( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), \strtotime( $product->created_at ) ) );
		} else {
			echo '&mdash;';
		}
		echo '</td>';
		echo '</tr>';

		// Updated.
		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Updated', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>';
		if ( ! empty( $product->updated_at ) ) {
			echo \esc_html( \date_i18n( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), \strtotime( $product->updated_at ) ) );
		} else {
			echo '&mdash;';
		}
		echo '</td>';
		echo '</tr>';

		echo '</table>';

		// Product usage section — shows which posts reference this product.
		$this->render_product_usage( $product->id, $product->asin );

		// Price history section — bar chart and tabular history.
		$this->render_price_history( $product->id, $product->currency );

		// Action buttons — each form is self-contained with its own submit wrapper.
		echo '<p class="submit">';
		echo '<input type="submit" name="submit" class="button button-primary" value="' . \esc_attr__( 'Save Changes', 'frumbik-affiliate-hub' ) . '" />';
		echo '</p>';
		echo '</form>';

		// Separate form for API fetch — always visible, disabled when no API credentials.
		echo '<form method="post" action="' . \esc_url( $form_action_url ) . '" style="display: inline-block;">';
		echo '<input type="hidden" name="action" value="frumbik_fetch_product_api" />';
		echo '<input type="hidden" name="product_id" value="' . \esc_attr( (string) $product->id ) . '" />';
		\wp_nonce_field( 'frumbik_amazon_product_fetch_' . $product->id, 'frumbik_fetch_nonce' );
		echo '<div class="submit" style="display: inline-block; margin: 0; padding: 0;">';
		if ( $has_api ) {
			echo '<input type="submit" name="fetch_api" class="button" value="' . \esc_attr__( 'Fetch from API', 'frumbik-affiliate-hub' ) . '" />';
		} else {
			echo '<input type="submit" name="fetch_api" class="button" value="' . \esc_attr__( 'Fetch from API', 'frumbik-affiliate-hub' ) . '" disabled="disabled" style="opacity: 0.5; cursor: not-allowed;" />';
			$settings_url = \admin_url( 'admin.php?page=frumbik-unified-settings&tab=amazon' );
			echo '<p class="description" style="margin-top: 6px;">';
			echo \wp_kses(
				sprintf(
					/* translators: %s: link to Amazon settings page */
					\__( 'Configure Amazon API credentials in <a href="%s">Settings &rarr; Amazon</a> to enable automatic product data fetching.', 'frumbik-affiliate-hub' ),
					\esc_url( $settings_url )
				),
				array( 'a' => array( 'href' => array() ) )
			);
			echo '</p>';
		}
		echo '</div>';
		echo '</form> ';

		echo '<a href="' . \esc_url( $back_url ) . '" class="button">' . \esc_html__( 'Back to Products', 'frumbik-affiliate-hub' ) . '</a>';

		// Live image preview JavaScript.
		$this->render_preview_script();

		echo '</div>';
	}

	/**
	 * Handle product save form submission.
	 *
	 * Validates, sanitizes, and updates product fields via ProductCache::update_fields().
	 *
	 * @return void
	 */
	public function handle_save(): void {
		if ( ! isset( $_POST['action'] ) || 'frumbik_save_product' !== $_POST['action'] ) {
			return;
		}

		$product_id = isset( $_POST['product_id'] ) ? \absint( $_POST['product_id'] ) : 0;

		if ( 0 === $product_id ) {
			return;
		}

		if ( ! isset( $_POST['frumbik_product_nonce'] )
			|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_product_nonce'] ) ), 'frumbik_amazon_product_save_' . $product_id )
		) {
			\wp_die( \esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ), 403 );
		}

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_die( \esc_html__( 'Permission denied.', 'frumbik-affiliate-hub' ), 403 );
		}

		$title = isset( $_POST['product_title'] )
			? \sanitize_text_field( \wp_unslash( $_POST['product_title'] ) )
			: '';

		if ( '' === $title ) {
			\wp_die( \esc_html__( 'Product title is required.', 'frumbik-affiliate-hub' ) );
		}

		$partner_tag   = \sanitize_text_field( \wp_unslash( $_POST['product_partner_tag'] ?? '' ) );
		$affiliate_url = isset( $_POST['product_affiliate_url'] ) ? \esc_url_raw( \wp_unslash( $_POST['product_affiliate_url'] ) ) : '';

		// When partner_tag is set, regenerate the affiliate URL so it stays in sync.
		// This ensures the tag in the URL always matches the stored partner_tag.
		if ( '' !== $partner_tag ) {
			$product = $this->get_product_by_id( $product_id );
			if ( null !== $product ) {
				$domain = Marketplace::get_domain( $product->marketplace );
				if ( '' !== $domain ) {
					$affiliate_url = 'https://' . $domain . '/dp/' . $product->asin . '?tag=' . \rawurlencode( $partner_tag );
				}
			}
		}

		$fields = array(
			'title'          => $title,
			'brand'          => isset( $_POST['product_brand'] ) ? \sanitize_text_field( \wp_unslash( $_POST['product_brand'] ) ) : '',
			'description'    => isset( $_POST['product_description'] ) ? \sanitize_textarea_field( \wp_unslash( $_POST['product_description'] ) ) : '',
			'current_price'  => isset( $_POST['product_current_price'] ) ? \abs( (float) $_POST['product_current_price'] ) : 0.0,
			'original_price' => isset( $_POST['product_original_price'] ) ? \abs( (float) $_POST['product_original_price'] ) : 0.0,
			'currency'       => isset( $_POST['product_currency'] ) ? \strtoupper( \sanitize_text_field( \wp_unslash( $_POST['product_currency'] ) ) ) : 'USD',
			'image_url'      => isset( $_POST['product_image_url'] ) ? \esc_url_raw( \wp_unslash( $_POST['product_image_url'] ) ) : '',
			'rating'         => isset( $_POST['product_rating'] ) ? \min( 5.0, \max( 0.0, (float) $_POST['product_rating'] ) ) : 0.0,
			'rating_count'   => isset( $_POST['product_rating_count'] ) ? \absint( $_POST['product_rating_count'] ) : 0,
			'is_prime'       => isset( $_POST['product_is_prime'] ) ? 1 : 0,
			'affiliate_url'  => $affiliate_url,
			'partner_tag'    => $partner_tag,
		);

		$this->cache->update_fields( $product_id, $fields );

		$redirect_url = \admin_url( 'admin.php?page=frumbik-amazon-products&action=edit&product_id=' . $product_id . '&saved=1' );
		\wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Handle "Fetch from API" form submission.
	 *
	 * Calls the API for a single product, builds a Product model from
	 * the raw API response, then upserts via ProductCache::set().
	 *
	 * @return void
	 */
	public function handle_fetch_from_api(): void {
		if ( ! isset( $_POST['action'] ) || 'frumbik_fetch_product_api' !== $_POST['action'] ) {
			return;
		}

		$product_id = isset( $_POST['product_id'] ) ? \absint( $_POST['product_id'] ) : 0;

		if ( 0 === $product_id ) {
			return;
		}

		if ( ! isset( $_POST['frumbik_fetch_nonce'] )
			|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_fetch_nonce'] ) ), 'frumbik_amazon_product_fetch_' . $product_id )
		) {
			\wp_die( \esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ), 403 );
		}

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_die( \esc_html__( 'Permission denied.', 'frumbik-affiliate-hub' ), 403 );
		}

		$existing = $this->get_product_by_id( $product_id );

		if ( null === $existing ) {
			\wp_die( \esc_html__( 'Product not found.', 'frumbik-affiliate-hub' ) );
		}

		$client = ApiClientFactory::create();

		if ( null === $client ) {
			$redirect_url = \admin_url( 'admin.php?page=frumbik-amazon-products&action=edit&product_id=' . $product_id . '&fetch_error=1' );
			\wp_safe_redirect( $redirect_url );
			exit;
		}

		try {
			// ApiClientInterface::get_items() returns Product objects keyed by ASIN.
			$results = $client->get_items( array( $existing->asin ), $existing->marketplace );

			if ( ! empty( $results[ $existing->asin ] ) && $results[ $existing->asin ] instanceof Product ) {
				$this->cache->set( $results[ $existing->asin ] );
				$redirect_url = \admin_url( 'admin.php?page=frumbik-amazon-products&action=edit&product_id=' . $product_id . '&fetched=1' );
				\wp_safe_redirect( $redirect_url );
				exit;
			}
		} catch ( ApiException $e ) {
			if ( '1' === \get_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, '0' ) ) {
				$safe_message = \wp_strip_all_tags( \substr( $e->getMessage(), 0, 200 ) );
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging behind admin toggle.
				\error_log( 'Affiliate Hub ProductEditor API fetch error: ' . $safe_message );
			}
		}

		$redirect_url = \admin_url( 'admin.php?page=frumbik-amazon-products&action=edit&product_id=' . $product_id . '&fetch_error=1' );
		\wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Get a product by its database ID.
	 *
	 * @param int $product_id Database product ID.
	 * @return Product|null Product or null if not found.
	 */
	private function get_product_by_id( int $product_id ): ?Product {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single product lookup by ID for admin edit form.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE id = %d LIMIT 1",
				$table,
				$product_id
			)
		);

		if ( null === $row ) {
			return null;
		}

		return Product::from_db( $row );
	}

	/**
	 * Get the display count for a product.
	 *
	 * @param int $product_id Database product ID.
	 * @return int Display count.
	 */
	private function get_display_count( int $product_id ): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single-value read for admin display.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT display_count FROM %i WHERE id = %d LIMIT 1",
				$table,
				$product_id
			)
		);

		return (int) ( $count ?? 0 );
	}

	/**
	 * Format the API source string for display.
	 *
	 * @param string $source API source identifier.
	 * @return string Formatted label.
	 */
	private function format_api_source( string $source ): string {
		$labels = array(
			'creators' => __( 'Amazon Creators API', 'frumbik-affiliate-hub' ),
			'paapi5'   => __( 'PA-API 5.0', 'frumbik-affiliate-hub' ),
			'zero'     => __( 'Zero-API (stub)', 'frumbik-affiliate-hub' ),
			'manual'   => __( 'Manual entry', 'frumbik-affiliate-hub' ),
		);

		return $labels[ $source ] ?? \ucfirst( $source );
	}

	/**
	 * Get price history records for a product.
	 *
	 * Delegates to the shared DB::get_price_history() (2.5.0) so the admin
	 * sparkline and the frontend [afh_price_history] chart always show the
	 * same rows — including the "most recent N, not oldest N" selection.
	 *
	 * @param int $product_id Database product ID.
	 * @param int $limit      Maximum number of records to return. Default 90.
	 * @return array<array{price: float, currency: string, recorded_at: string}> Rows, oldest first.
	 */
	private function get_price_history( int $product_id, int $limit = 90 ): array {
		return DB::get_price_history( $product_id, $limit );
	}

	/**
	 * Render the price history section in the product editor.
	 *
	 * Displays a trend summary, a CSS-only bar chart, and a tabular history
	 * of recorded prices. Shown after the product usage section and before
	 * the action buttons.
	 *
	 * @param int    $product_id Database product ID.
	 * @param string $currency   Currency code for display formatting.
	 * @return void
	 */
	private function render_price_history( int $product_id, string $currency ): void {
		$history = $this->get_price_history( $product_id );

		echo '<h2>' . \esc_html__( 'Price History', 'frumbik-affiliate-hub' ) . '</h2>';

		if ( empty( $history ) ) {
			echo '<div class="notice notice-info inline"><p>';
			echo \esc_html__( 'No price history recorded yet. Price history is collected when products are refreshed via API.', 'frumbik-affiliate-hub' );
			echo '</p></div>';
			return;
		}

		// Inline CSS for price history components.
		echo '<style>';
		echo '.afh-price-history__chart { display: flex; align-items: flex-end; gap: 2px; height: 80px; padding: 8px 0; border-bottom: 1px solid #e0e0e0; }';
		echo '.afh-price-history__bar { flex: 1; min-width: 4px; max-width: 12px; background: #ff9900; border-radius: 2px 2px 0 0; transition: background 0.15s ease; }';
		echo '.afh-price-history__bar:hover { background: #e68a00; }';
		echo '.afh-price-change--up { color: #00a32a; }';
		echo '.afh-price-change--down { color: #dc3232; }';
		echo '.afh-price-change--stable { color: #888; }';
		echo '</style>';

		// Calculate price statistics.
		$prices    = \array_map( 'floatval', \wp_list_pluck( $history, 'price' ) );
		$max_price = \max( $prices );
		$min_price = \min( $prices );

		$first_price = $prices[0];
		$last_price  = $prices[ \count( $prices ) - 1 ];

		// Trend summary.
		echo '<div class="afh-price-history__summary" style="margin-bottom: 12px;">';
		if ( $first_price > 0.0 && $last_price !== $first_price ) {
			$change_pct = \round( ( ( $last_price - $first_price ) / $first_price ) * 100, 1 );
			if ( $change_pct > 0 ) {
				echo '<span class="afh-price-change--up"><strong>';
				/* translators: %s: percentage of price increase */
				\printf( \esc_html__( '&#8593; Price increased %s%%', 'frumbik-affiliate-hub' ), \esc_html( (string) $change_pct ) );
				echo '</strong></span>';
			} else {
				echo '<span class="afh-price-change--down"><strong>';
				/* translators: %s: percentage of price decrease (shown as positive number) */
				\printf( \esc_html__( '&#8595; Price decreased %s%%', 'frumbik-affiliate-hub' ), \esc_html( (string) \abs( $change_pct ) ) );
				echo '</strong></span>';
			}
		} else {
			echo '<span class="afh-price-change--stable"><strong>';
			echo \esc_html__( '&#8594; Price stable', 'frumbik-affiliate-hub' );
			echo '</strong></span>';
		}

		echo ' &mdash; ';
		/* translators: 1: lowest price, 2: highest price, 3: currency code */
		\printf(
			\esc_html__( 'Range: %1$s &ndash; %2$s %3$s', 'frumbik-affiliate-hub' ),
			\esc_html( \number_format_i18n( $min_price, 2 ) ),
			\esc_html( \number_format_i18n( $max_price, 2 ) ),
			\esc_html( $currency )
		);
		echo '</div>';

		// CSS-only bar chart.
		$bar_count = \count( $history );
		/* translators: %d: number of price data points in the chart */
		$chart_label = \sprintf( \__( 'Price history chart with %d data points', 'frumbik-affiliate-hub' ), $bar_count );

		echo '<div class="afh-price-history__chart" role="img" aria-label="' . \esc_attr( $chart_label ) . '">';
		foreach ( $history as $record ) {
			$price       = (float) $record['price'];
			$height_pct  = ( $max_price > 0 ) ? \round( ( $price / $max_price ) * 100, 1 ) : 0;
			// recorded_at is stored in UTC — render it in site time.
			$recorded_at = \get_date_from_gmt( $record['recorded_at'], \get_option( 'date_format' ) );

			echo '<div class="afh-price-history__bar" style="height: ' . \esc_attr( $height_pct . '%' ) . ';" title="' . \esc_attr( $recorded_at . ': ' . \number_format_i18n( $price, 2 ) . ' ' . $record['currency'] ) . '"></div>';
		}
		echo '</div>';

		// Price table — last 30 entries (most recent first).
		$table_entries = \array_slice( $history, -30 );
		$table_entries = \array_reverse( $table_entries );

		echo '<table class="widefat fixed striped" style="margin-top: 12px; max-width: 600px;">';
		echo '<thead><tr>';
		echo '<th scope="col">' . \esc_html__( 'Date', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col">' . \esc_html__( 'Price', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col">' . \esc_html__( 'Change', 'frumbik-affiliate-hub' ) . '</th>';
		echo '</tr></thead>';
		echo '<tbody>';

		foreach ( $table_entries as $idx => $record ) {
			$price       = (float) $record['price'];
			$recorded_at = \get_date_from_gmt(
				$record['recorded_at'],
				\get_option( 'date_format' ) . ' ' . \get_option( 'time_format' )
			);

			// Change column: compare to the chronologically previous entry.
			// $table_entries is reversed (newest first), so the "previous" price
			// in chronological order is at index $idx + 1.
			$change_html = '';
			if ( $idx < \count( $table_entries ) - 1 ) {
				$prev_price = (float) $table_entries[ $idx + 1 ]['price'];
				if ( $price > $prev_price ) {
					$diff        = \number_format_i18n( $price - $prev_price, 2 );
					$change_html = '<span class="afh-price-change--up">&#8593; +' . \esc_html( $diff ) . '</span>';
				} elseif ( $price < $prev_price ) {
					$diff        = \number_format_i18n( $prev_price - $price, 2 );
					$change_html = '<span class="afh-price-change--down">&#8595; &minus;' . \esc_html( $diff ) . '</span>';
				} else {
					$change_html = '<span class="afh-price-change--stable">&#8594;</span>';
				}
			} else {
				// Oldest entry in the table — no previous to compare.
				$change_html = '<span class="afh-price-change--stable">&mdash;</span>';
			}

			echo '<tr>';
			echo '<td>' . \esc_html( $recorded_at ) . '</td>';
			echo '<td>' . \esc_html( \number_format_i18n( $price, 2 ) . ' ' . $record['currency'] ) . '</td>';
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $change_html built from esc_html() and static HTML entities above.
			echo '<td>' . $change_html . '</td>';
			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Render inline JavaScript for live image preview.
	 *
	 * @return void
	 */
	private function render_preview_script(): void {
		?>
		<script>
		(function() {
			var input = document.getElementById('product_image_url');
			var preview = document.getElementById('afh-image-preview');
			if (!input || !preview) return;

			input.addEventListener('input', function() {
				var url = input.value.trim();
				if (url && (url.indexOf('http://') === 0 || url.indexOf('https://') === 0)) {
					var img = new Image();
					img.onload = function() {
						preview.innerHTML = '';
						img.style.maxWidth = '150px';
						img.style.maxHeight = '150px';
						img.style.border = '1px solid #ddd';
						img.style.borderRadius = '4px';
						img.style.padding = '4px';
						img.alt = <?php echo \wp_json_encode( \__( 'Product preview', 'frumbik-affiliate-hub' ) ); ?>;
						preview.appendChild(img);
					};
					img.onerror = function() {
						preview.innerHTML = '<em style="color: #999;">' +
							<?php echo \wp_json_encode( \__( 'Could not load image', 'frumbik-affiliate-hub' ) ); ?> +
							'</em>';
					};
					img.src = url;
				} else {
					preview.innerHTML = '';
				}
			});
		})();
		</script>
		<?php
	}

	/**
	 * Render product usage section showing which posts reference this product.
	 *
	 * Queries the post_products M:N table joined with wp_posts to display
	 * a table of posts using this product, with edit links and display types.
	 *
	 * @param int    $product_id Database product ID.
	 * @param string $asin       Product ASIN for shortcode example.
	 * @return void
	 */
	private function render_product_usage( int $product_id, string $asin ): void {
		global $wpdb;

		$post_products_table = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin-only read for product usage display.
		$usages = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT pp.post_id, pp.display_type, pp.created_at,
						p.post_title, p.post_status
				FROM %i pp
				INNER JOIN %i p ON pp.post_id = p.ID
				WHERE pp.product_id = %d
				  AND p.post_status IN ('publish', 'draft', 'pending')
				ORDER BY pp.created_at DESC
				LIMIT 50",
				$post_products_table,
				$wpdb->posts,
				$product_id
			)
		);

		echo '<h2>' . \esc_html__( 'Product Usage', 'frumbik-affiliate-hub' ) . '</h2>';

		if ( empty( $usages ) ) {
			$shortcode = '[afh_product asin="' . $asin . '"]';

			echo '<div class="notice notice-info inline" style="margin: 0 0 20px;">';
			echo '<p>' . \esc_html__( 'This product is not used in any posts yet.', 'frumbik-affiliate-hub' ) . '</p>';
			echo '<p>';
			/* translators: %s: shortcode example */
			printf(
				\esc_html__( 'Add it to a post using the shortcode: %s', 'frumbik-affiliate-hub' ),
				'<code style="user-select: all; cursor: pointer;" title="' . \esc_attr__( 'Click to select', 'frumbik-affiliate-hub' ) . '">'
				. \esc_html( $shortcode )
				. '</code>'
			);
			echo '</p>';
			echo '</div>';
			return;
		}

		echo '<table class="widefat fixed striped" style="margin-bottom: 20px;">';
		echo '<thead>';
		echo '<tr>';
		echo '<th scope="col" style="width: 40%;">' . \esc_html__( 'Post Title', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" style="width: 20%;">' . \esc_html__( 'Display Type', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" style="width: 15%;">' . \esc_html__( 'Status', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" style="width: 25%;">' . \esc_html__( 'First Seen', 'frumbik-affiliate-hub' ) . '</th>';
		echo '</tr>';
		echo '</thead>';
		echo '<tbody>';

		foreach ( $usages as $usage ) {
			$edit_link  = \get_edit_post_link( (int) $usage->post_id );
			$post_title = ! empty( $usage->post_title ) ? $usage->post_title : \__( '(no title)', 'frumbik-affiliate-hub' );

			echo '<tr>';

			// Post Title — linked to edit screen when available.
			echo '<td>';
			if ( null !== $edit_link ) {
				echo '<a href="' . \esc_url( $edit_link ) . '" target="_blank">'
					. \esc_html( $post_title )
					. '</a>';
			} else {
				echo \esc_html( $post_title );
			}
			echo '</td>';

			// Display Type — human-readable label.
			echo '<td>' . \esc_html( $this->format_display_type( $usage->display_type ) ) . '</td>';

			// Status — colored badge.
			$status_labels = array(
				'publish' => \__( 'Published', 'frumbik-affiliate-hub' ),
				'draft'   => \__( 'Draft', 'frumbik-affiliate-hub' ),
				'pending' => \__( 'Pending', 'frumbik-affiliate-hub' ),
			);
			$status_colors = array(
				'publish' => '#00a32a',
				'draft'   => '#72777c',
				'pending' => '#dba617',
			);
			$status_label = $status_labels[ $usage->post_status ] ?? \ucfirst( $usage->post_status );
			$status_color = $status_colors[ $usage->post_status ] ?? '#72777c';

			echo '<td>';
			echo '<span style="display: inline-block; padding: 2px 8px; border-radius: 3px; font-size: 12px;'
				. ' color: #fff; background-color: ' . \esc_attr( $status_color ) . ';">';
			echo \esc_html( $status_label );
			echo '</span>';
			echo '</td>';

			// First Seen — human-readable relative time.
			echo '<td>';
			if ( ! empty( $usage->created_at ) ) {
				$timestamp = \strtotime( $usage->created_at );
				/* translators: %s: human-readable time difference, e.g. "2 days" */
				$time_diff = \sprintf( \__( '%s ago', 'frumbik-affiliate-hub' ), \human_time_diff( $timestamp ) );
				echo '<span title="' . \esc_attr( \date_i18n( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), $timestamp ) ) . '">';
				echo \esc_html( $time_diff );
				echo '</span>';
			} else {
				echo '&mdash;';
			}
			echo '</td>';

			echo '</tr>';
		}

		echo '</tbody>';
		echo '</table>';
	}

	/**
	 * Format a display_type slug into a human-readable label.
	 *
	 * @param string $type Display type slug from the database.
	 * @return string Human-readable label.
	 */
	private function format_display_type( string $type ): string {
		$labels = array(
			'product-box' => \__( 'Product Box', 'frumbik-affiliate-hub' ),
			'comparison'  => \__( 'Comparison Table', 'frumbik-affiliate-hub' ),
			'inline-link' => \__( 'Inline Link', 'frumbik-affiliate-hub' ),
			'bestseller'  => \__( 'Bestseller List', 'frumbik-affiliate-hub' ),
		);

		return $labels[ $type ] ?? \ucfirst( \str_replace( '-', ' ', $type ) );
	}
}
