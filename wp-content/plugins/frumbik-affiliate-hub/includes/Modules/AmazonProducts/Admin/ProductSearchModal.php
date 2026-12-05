<?php
/**
 * Product Search Modal — AJAX handlers
 *
 * Provides AJAX endpoints for searching, fetching, and manually saving
 * Amazon products from the WordPress editor.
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
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Util\AsinExtractor;

class ProductSearchModal {

	/**
	 * Register AJAX hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		\add_action( 'wp_ajax_frumbik_amazon_search_products', array( $this, 'ajax_search_products' ) );
		\add_action( 'wp_ajax_frumbik_amazon_get_product', array( $this, 'ajax_get_product' ) );
		\add_action( 'wp_ajax_frumbik_amazon_save_manual_product', array( $this, 'ajax_save_manual_product' ) );
	}

	/**
	 * AJAX handler: search products.
	 *
	 * Searches local DB first, then supplements with API results if too few local matches.
	 *
	 * @return void
	 */
	public function ajax_search_products(): void {
		\check_ajax_referer( 'frumbik_amazon_nonce', 'nonce' );

		if ( ! \current_user_can( 'edit_posts' ) ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ),
				403
			);
		}

		$keyword = isset( $_POST['keyword'] )
			? \sanitize_text_field( \wp_unslash( $_POST['keyword'] ) )
			: '';

		if ( '' === $keyword ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Search keyword is required.', 'frumbik-affiliate-hub' ) )
			);
		}

		$marketplace = isset( $_POST['marketplace'] )
			? \strtoupper( \sanitize_text_field( \wp_unslash( $_POST['marketplace'] ) ) )
			: \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );

		if ( ! Marketplace::is_valid( $marketplace ) ) {
			$marketplace = 'US';
		}

		// If the keyword is an Amazon URL, extract ASIN and do a direct lookup.
		$extracted_asin = AsinExtractor::extract_asin( $keyword );
		if ( null !== $extracted_asin && AsinExtractor::is_amazon_url( $keyword ) ) {
			// Prefer marketplace from URL when not explicitly provided by user.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce already verified above.
			$url_marketplace = AsinExtractor::extract_marketplace( $keyword );
			if ( null !== $url_marketplace && ! isset( $_POST['marketplace'] ) ) {
				$marketplace = $url_marketplace;
			}

			// Try local DB first, then API.
			$product = $this->get_local_product( $extracted_asin, $marketplace );
			if ( null === $product ) {
				$product = $this->get_api_product( $extracted_asin, $marketplace );
			}

			$items = array();
			if ( null !== $product ) {
				$items[] = $product->to_array();
			}

			\wp_send_json_success(
				array(
					'items'         => $items,
					'total_results' => \count( $items ),
					'source'        => 'direct',
				)
			);
		}

		// Standard keyword search: local DB first, then supplement with API.
		$local_results = $this->search_local_products( $keyword, $marketplace );

		// If we have fewer than 5 local results, supplement with API search.
		$api_results = array();
		if ( \count( $local_results ) < 5 ) {
			$api_results = $this->search_api_products( $keyword, $marketplace );
		}

		// Merge, deduplicating by ASIN — local results take priority.
		$merged = $this->merge_results( $local_results, $api_results );

		\wp_send_json_success(
			array(
				'items'         => $merged,
				'total_results' => \count( $merged ),
				'source'        => empty( $api_results ) ? 'local' : 'mixed',
			)
		);
	}

	/**
	 * AJAX handler: get a single product by ASIN.
	 *
	 * @return void
	 */
	public function ajax_get_product(): void {
		\check_ajax_referer( 'frumbik_amazon_nonce', 'nonce' );

		if ( ! \current_user_can( 'edit_posts' ) ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ),
				403
			);
		}

		$input = isset( $_POST['asin'] )
			? \sanitize_text_field( \wp_unslash( $_POST['asin'] ) )
			: '';

		// Accept both bare ASINs and full Amazon URLs.
		$parsed = AsinExtractor::parse( $input );
		$asin   = $parsed['asin'];

		if ( null === $asin ) {
			\wp_send_json_error(
				array(
					'message' => \__( 'Invalid ASIN or Amazon URL. Provide a 10-character ASIN or a valid Amazon product URL.', 'frumbik-affiliate-hub' ),
				)
			);
		}

		$marketplace = isset( $_POST['marketplace'] )
			? \strtoupper( \sanitize_text_field( \wp_unslash( $_POST['marketplace'] ) ) )
			: \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );

		// If user did not explicitly set marketplace but input was a URL, use URL marketplace.
		if ( ! isset( $_POST['marketplace'] ) && null !== $parsed['marketplace'] ) {
			$marketplace = $parsed['marketplace'];
		}

		if ( ! Marketplace::is_valid( $marketplace ) ) {
			$marketplace = 'US';
		}

		// Try local DB first.
		$product = $this->get_local_product( $asin, $marketplace );

		// Fall back to API.
		if ( null === $product ) {
			$product = $this->get_api_product( $asin, $marketplace );
		}

		if ( null === $product ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Product not found.', 'frumbik-affiliate-hub' ) )
			);
		}

		\wp_send_json_success( array( 'product' => $product->to_array() ) );
	}

	/**
	 * AJAX handler: save a manually entered product (Zero-API mode).
	 *
	 * Validates that the provided URL is an actual Amazon domain URL,
	 * extracts the ASIN, and saves the product to the local database.
	 *
	 * @return void
	 */
	public function ajax_save_manual_product(): void {
		\check_ajax_referer( 'frumbik_amazon_nonce', 'nonce' );

		if ( ! \current_user_can( 'edit_posts' ) ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ),
				403
			);
		}

		// Collect and sanitize fields.
		$url         = isset( $_POST['amazon_url'] ) ? \esc_url_raw( \wp_unslash( $_POST['amazon_url'] ) ) : '';
		$title       = isset( $_POST['title'] ) ? \sanitize_text_field( \wp_unslash( $_POST['title'] ) ) : '';
		$image_url   = isset( $_POST['image_url'] ) ? \esc_url_raw( \wp_unslash( $_POST['image_url'] ) ) : '';
		$price       = isset( $_POST['price'] ) ? (float) $_POST['price'] : 0.0;
		$marketplace = isset( $_POST['marketplace'] )
			? \strtoupper( \sanitize_text_field( \wp_unslash( $_POST['marketplace'] ) ) )
			: \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );

		// Validate Amazon URL.
		if ( '' === $url || ! AsinExtractor::is_amazon_url( $url ) ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Please provide a valid Amazon product URL.', 'frumbik-affiliate-hub' ) )
			);
		}

		// Extract ASIN from URL.
		$asin = AsinExtractor::extract_asin( $url );

		// Also accept explicitly provided ASIN.
		if ( null === $asin && isset( $_POST['asin'] ) ) {
			$raw_asin = \strtoupper( \sanitize_text_field( \wp_unslash( $_POST['asin'] ) ) );
			if ( AsinExtractor::is_valid_asin( $raw_asin ) ) {
				$asin = $raw_asin;
			}
		}

		if ( null === $asin ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Could not extract a valid ASIN from the URL. Please check the link.', 'frumbik-affiliate-hub' ) )
			);
		}

		// If user did not explicitly set marketplace, infer from URL.
		$url_marketplace = AsinExtractor::extract_marketplace( $url );
		if ( null !== $url_marketplace && ! isset( $_POST['marketplace'] ) ) {
			$marketplace = $url_marketplace;
		}

		if ( '' === $title ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Product title is required.', 'frumbik-affiliate-hub' ) )
			);
		}

		if ( ! Marketplace::is_valid( $marketplace ) ) {
			$marketplace = 'US';
		}

		// Build partner tag and affiliate URL.
		$partner_tag   = $this->get_partner_tag( $marketplace );
		$domain        = Marketplace::get_domain( $marketplace );
		$affiliate_url = 'https://' . $domain . '/dp/' . $asin;
		if ( '' !== $partner_tag ) {
			$affiliate_url .= '?tag=' . \rawurlencode( $partner_tag );
		}

		// Upsert into the products table.
		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Manual product upsert.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (asin, marketplace, title, image_url, current_price, currency, affiliate_url, partner_tag, api_source, is_manual, created_at, updated_at)
				VALUES (%s, %s, %s, %s, %f, %s, %s, %s, %s, %d, %s, %s)
				ON DUPLICATE KEY UPDATE
					title = VALUES(title),
					image_url = VALUES(image_url),
					current_price = VALUES(current_price),
					affiliate_url = VALUES(affiliate_url),
					partner_tag = VALUES(partner_tag),
					updated_at = VALUES(updated_at)",
				$table,
				$asin,
				$marketplace,
				$title,
				$image_url,
				$price,
				Marketplace::get_currency( $marketplace ),
				$affiliate_url,
				$partner_tag,
				'manual',
				1,
				\gmdate( 'Y-m-d H:i:s' ),
				\gmdate( 'Y-m-d H:i:s' )
			)
		);

		// Fetch the saved product back.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetch just-inserted product.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE asin = %s AND marketplace = %s",
				$table,
				$asin,
				$marketplace
			)
		);

		if ( null === $row ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Failed to save product.', 'frumbik-affiliate-hub' ) )
			);
		}

		$product = Product::from_db( $row );

		\wp_send_json_success(
			array(
				'product' => $product->to_array(),
				'message' => \__( 'Product saved successfully.', 'frumbik-affiliate-hub' ),
			)
		);
	}

	/**
	 * Search local products table by keyword.
	 *
	 * @param string $keyword     Search keyword.
	 * @param string $marketplace Marketplace code.
	 * @return Product[] Array of Product objects.
	 */
	private function search_local_products( string $keyword, string $marketplace ): array {
		global $wpdb;

		$table    = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$like_kw  = '%' . $wpdb->esc_like( $keyword ) . '%';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Product search query, not cacheable.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE marketplace = %s AND is_active = 1 AND (title LIKE %s OR asin = %s OR brand LIKE %s) ORDER BY updated_at DESC LIMIT 20",
				$table,
				$marketplace,
				$like_kw,
				\strtoupper( $keyword ),
				$like_kw
			)
		);

		if ( ! \is_array( $rows ) ) {
			return array();
		}

		return \array_map(
			function ( $row ) {
				return Product::from_db( $row );
			},
			$rows
		);
	}

	/**
	 * Search products via API client.
	 *
	 * @param string $keyword     Search keyword.
	 * @param string $marketplace Marketplace code.
	 * @return Product[] Array of Product objects.
	 */
	private function search_api_products( string $keyword, string $marketplace ): array {
		$client = ApiClientFactory::create();

		if ( null === $client ) {
			return array();
		}

		try {
			$results = $client->search( $keyword, $marketplace );

			// Save API results to local DB for caching.
			foreach ( $results as $product ) {
				if ( $product instanceof Product ) {
					$this->upsert_product( $product );
				}
			}

			return $results;
		} catch ( ApiException $e ) {
			// Log but don't fail — local results are already returned.
			if ( '1' === \get_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, '0' ) ) {
				$safe_message = \wp_strip_all_tags( \substr( $e->getMessage(), 0, 200 ) );
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging behind admin toggle.
				\error_log( 'Affiliate Hub Amazon API search error: ' . $safe_message );
			}
			return array();
		}
	}

	/**
	 * Get a single product from local DB.
	 *
	 * @param string $asin        ASIN.
	 * @param string $marketplace Marketplace code.
	 * @return Product|null
	 */
	private function get_local_product( string $asin, string $marketplace ): ?Product {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single product lookup by ASIN.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE asin = %s AND marketplace = %s AND is_active = 1",
				$table,
				$asin,
				$marketplace
			)
		);

		return null !== $row ? Product::from_db( $row ) : null;
	}

	/**
	 * Get a single product from the API and save to local DB.
	 *
	 * @param string $asin        ASIN.
	 * @param string $marketplace Marketplace code.
	 * @return Product|null
	 */
	private function get_api_product( string $asin, string $marketplace ): ?Product {
		$client = ApiClientFactory::create();

		if ( null === $client ) {
			return null;
		}

		try {
			$products = $client->get_items( array( $asin ), $marketplace );

			if ( ! empty( $products[ $asin ] ) ) {
				$product = $products[ $asin ];
				if ( $product instanceof Product ) {
					$this->upsert_product( $product );
				}
				return $product;
			}

			return null;
		} catch ( ApiException $e ) {
			if ( '1' === \get_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, '0' ) ) {
				$safe_message = \wp_strip_all_tags( \substr( $e->getMessage(), 0, 200 ) );
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Debug logging behind admin toggle.
				\error_log( 'Affiliate Hub Amazon API get_items error: ' . $safe_message );
			}
			return null;
		}
	}

	/**
	 * Upsert a Product into the local database (INSERT ON DUPLICATE KEY UPDATE).
	 *
	 * @param Product $product Product to save.
	 * @return void
	 */
	private function upsert_product( Product $product ): void {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$data  = $product->to_array();
		$now   = \gmdate( 'Y-m-d H:i:s' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Product upsert from API response.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i (asin, marketplace, title, description, brand, category, image_url, image_urls, current_price, original_price, currency, availability, is_prime, rating, rating_count, affiliate_url, partner_tag, api_source, last_api_fetch, is_manual, created_at, updated_at)
				VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %f, %f, %s, %s, %d, %f, %d, %s, %s, %s, %s, %d, %s, %s)
				ON DUPLICATE KEY UPDATE
					title = VALUES(title),
					description = VALUES(description),
					brand = VALUES(brand),
					category = VALUES(category),
					image_url = VALUES(image_url),
					image_urls = VALUES(image_urls),
					current_price = VALUES(current_price),
					original_price = VALUES(original_price),
					currency = VALUES(currency),
					availability = VALUES(availability),
					is_prime = VALUES(is_prime),
					rating = VALUES(rating),
					rating_count = VALUES(rating_count),
					affiliate_url = VALUES(affiliate_url),
					partner_tag = VALUES(partner_tag),
					api_source = VALUES(api_source),
					last_api_fetch = VALUES(last_api_fetch),
					updated_at = VALUES(updated_at)",
				$table,
				$data['asin'],
				$data['marketplace'],
				$data['title'],
				$data['description'],
				$data['brand'],
				$data['category'],
				$data['image_url'],
				$data['image_urls'],
				$data['current_price'],
				$data['original_price'],
				$data['currency'],
				$data['availability'],
				$data['is_prime'],
				$data['rating'],
				$data['rating_count'],
				$data['affiliate_url'],
				$data['partner_tag'],
				$data['api_source'],
				$data['last_api_fetch'] ?? $now,
				$data['is_manual'],
				$now,
				$now
			)
		);
	}

	/**
	 * Merge local and API results, deduplicating by ASIN.
	 *
	 * Local results take priority over API results.
	 *
	 * @param Product[] $local_results Local DB results.
	 * @param Product[] $api_results   API search results.
	 * @return array Array of product data arrays.
	 */
	private function merge_results( array $local_results, array $api_results ): array {
		$seen   = array();
		$merged = array();

		// Add local results first (higher priority).
		foreach ( $local_results as $product ) {
			if ( $product instanceof Product && ! isset( $seen[ $product->asin ] ) ) {
				$seen[ $product->asin ] = true;
				$merged[]               = $product->to_array();
			}
		}

		// Add API results that aren't already present.
		foreach ( $api_results as $product ) {
			if ( $product instanceof Product && ! isset( $seen[ $product->asin ] ) ) {
				$seen[ $product->asin ] = true;
				$merged[]               = $product->to_array();
			}
		}

		return $merged;
	}

	/**
	 * Get the partner tag for a marketplace.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return string Partner tag.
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
}
