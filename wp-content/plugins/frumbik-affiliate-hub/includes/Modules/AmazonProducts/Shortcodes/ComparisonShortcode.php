<?php
/**
 * Amazon Comparison Table Shortcode
 *
 * Renders [afh_comparison] shortcodes for product comparison tables.
 * Supports inline ASINs, saved comparisons (by ID/slug), configurable
 * fields, highlight badges, and table/card layouts.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Shortcodes
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Shortcodes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Cache\ProductCache;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiClientFactory;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Geo\MarketplaceBridge;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Util\AsinExtractor;

class ComparisonShortcode {

	use CreatesStubs;

	/**
	 * Static tracker for product IDs already marked as displayed in this request.
	 *
	 * @var array<int, true>
	 */
	private static array $displayed_this_request = array();

	/**
	 * Maximum number of products in a comparison.
	 *
	 * @var int
	 */
	private const MAX_PRODUCTS = 10;

	/**
	 * Allowed comparison fields.
	 *
	 * @var string[]
	 */
	private const ALLOWED_FIELDS = array( 'price', 'rating', 'prime', 'features', 'availability', 'brand', 'category' );

	/**
	 * Allowed layout types.
	 *
	 * @var string[]
	 */
	private const ALLOWED_LAYOUTS = array( 'table', 'cards' );

	/**
	 * Product cache instance.
	 *
	 * @var ProductCache
	 */
	private ProductCache $cache;

	/**
	 * Product renderer instance.
	 *
	 * @var ProductRenderer
	 */
	private ProductRenderer $renderer;

	/**
	 * Optional MarketplaceBridge for geo-targeted marketplace resolution.
	 *
	 * @var MarketplaceBridge|null
	 */
	private ?MarketplaceBridge $marketplace_bridge = null;

	/**
	 * Constructor.
	 *
	 * @param ProductCache    $cache    Product cache.
	 * @param ProductRenderer $renderer Product renderer.
	 */
	public function __construct( ProductCache $cache, ProductRenderer $renderer ) {
		$this->cache    = $cache;
		$this->renderer = $renderer;
	}

	/**
	 * Set the MarketplaceBridge for geo-aware marketplace resolution.
	 *
	 * @param MarketplaceBridge $bridge Marketplace bridge instance.
	 * @return void
	 */
	public function set_marketplace_bridge( MarketplaceBridge $bridge ): void {
		$this->marketplace_bridge = $bridge;
	}

	/**
	 * Register the shortcode with WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		\add_shortcode( 'afh_comparison', array( $this, 'render' ) );
	}

	/**
	 * Render the [afh_comparison] shortcode.
	 *
	 * Usage:
	 *   [afh_comparison asins="B001,B002,B003" fields="price,rating,prime" highlight="B001"]
	 *   [afh_comparison id="42"]
	 *   [afh_comparison slug="best-headphones"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render( $atts ): string {
		$atts = \shortcode_atts(
			array(
				'asins'       => '',
				'id'          => '',
				'slug'        => '',
				'fields'      => 'price,rating,prime',
				'highlight'   => '',
				'layout'      => 'table',
				'title'       => '',
				'marketplace' => '',
				'max'         => '5',
			),
			$atts,
			'afh_comparison'
		);

		// C5 fix: Separate data marketplace (for cache lookup) from geo marketplace (for URLs).
		$data_marketplace = $this->resolve_data_marketplace( $atts['marketplace'] );
		$geo_marketplace  = $this->resolve_geo_marketplace();

		// Determine product ASINs from source (id/slug/inline).
		$comparison_data = $this->resolve_asins( $atts );
		$asins           = $comparison_data['asins'];
		$highlight_raw   = \sanitize_text_field( $atts['highlight'] );
		$highlight_asin  = AsinExtractor::extract_asin( $highlight_raw ) ?? '';
		$title           = \sanitize_text_field( $atts['title'] );

		// Use title from saved comparison if none given inline.
		if ( '' === $title && ! empty( $comparison_data['title'] ) ) {
			$title = $comparison_data['title'];
		}

		// Use highlight from saved comparison if none given inline.
		if ( '' === $highlight_asin && ! empty( $comparison_data['highlight'] ) ) {
			$highlight_asin = $comparison_data['highlight'];
		}

		if ( empty( $asins ) ) {
			return '<!-- afh_comparison: no valid ASINs provided -->';
		}

		// Limit to max products.
		$max   = \min( \absint( $atts['max'] ), self::MAX_PRODUCTS );
		$max   = \max( $max, 1 );
		$asins = \array_slice( $asins, 0, $max );

		// Parse and validate fields.
		$fields = $this->parse_fields( $atts['fields'] );

		if ( empty( $fields ) ) {
			$fields = array( 'price', 'rating', 'prime' );
		}

		// Validate layout. Use saved comparison layout if none specified in shortcode.
		$layout = \sanitize_text_field( $atts['layout'] );
		if ( 'table' === $layout && ! empty( $comparison_data['layout'] ) ) {
			$layout = $comparison_data['layout'];
		}
		if ( ! \in_array( $layout, self::ALLOWED_LAYOUTS, true ) ) {
			$layout = 'table';
		}

		// Fetch products via cache using the DATA marketplace (the one products are stored under).
		$products = $this->cache->get_many( $asins, $data_marketplace );

		// Drop unenriched stubs: they have no title, price or image, so a
		// column for one would look like a broken table. They are dropped
		// BEFORE the missing-ASIN diff so the API is still asked to fill
		// them in on later renders. (Stubs created below come back through
		// get_many() on every subsequent render — filtering only at creation
		// time would let them into the table from the second render onward.)
		$products = \array_filter(
			$products,
			static function ( $candidate ) {
				return ! ( $candidate->is_stub() && empty( $candidate->image_url ) );
			}
		);

		// Fetch cache misses via API.
		$missing_asins = \array_diff( $asins, \array_keys( $products ) );

		if ( ! empty( $missing_asins ) ) {
			$api_products = $this->fetch_from_api( $missing_asins, $data_marketplace );
			$products     = \array_merge( $products, $api_products );

			// Register still-unknown ASINs as stubs (2.5.0) so they appear in
			// the admin product list, ready for enrichment.
			foreach ( \array_diff( $missing_asins, \array_keys( $products ) ) as $unknown_asin ) {
				$this->maybe_create_stub( $unknown_asin, $data_marketplace );
			}
		}

		// Filter to only products that were successfully fetched, preserving ASIN order.
		$ordered_products = array();
		foreach ( $asins as $asin ) {
			if ( isset( $products[ $asin ] ) ) {
				$ordered_products[ $asin ] = $products[ $asin ];
			}
		}

		if ( empty( $ordered_products ) ) {
			return '<!-- afh_comparison: no products could be loaded -->';
		}

		// Track post-product relationships for analytics/compliance.
		$this->track_post_products( $ordered_products );

		// Update display stats for compliance freshness tracking (throttled: once per product per hour).
		foreach ( $ordered_products as $product ) {
			if ( 0 !== $product->id && ! isset( self::$displayed_this_request[ $product->id ] ) ) {
				$display_throttle_key = 'afh_disp_' . $product->id;
				if ( ! \get_transient( $display_throttle_key ) ) {
					$this->cache->mark_displayed( $product->id );
					\set_transient( $display_throttle_key, 1, HOUR_IN_SECONDS );
				}
				self::$displayed_this_request[ $product->id ] = true;
			}
		}

		// Build field labels for the renderer.
		$field_labels = $this->get_field_labels( $fields );

		// Build display options. Pass geo_marketplace so templates can rebuild affiliate URLs.
		$display_options = array(
			'layout'          => $layout,
			'fields'          => $fields,
			'field_labels'    => $field_labels,
			'highlight'       => $highlight_asin,
			'title'           => $title,
			'marketplace'     => $data_marketplace,
			'geo_marketplace' => $geo_marketplace,
		);

		return $this->renderer->render_comparison_table( $ordered_products, $fields, $highlight_asin, $display_options );
	}

	/**
	 * Resolve ASINs from shortcode attributes.
	 *
	 * Priority: id > slug > inline asins.
	 *
	 * @param array $atts Shortcode attributes.
	 * @return array{ asins: string[], title: string, highlight: string }
	 */
	private function resolve_asins( array $atts ): array {
		$result = array(
			'asins'     => array(),
			'title'     => '',
			'highlight' => '',
		);

		// Try loading from saved comparison by ID.
		$comparison_id = \absint( $atts['id'] );
		if ( $comparison_id > 0 ) {
			return $this->load_comparison_from_db( $comparison_id );
		}

		// Try loading from saved comparison by slug.
		$slug = \sanitize_title( $atts['slug'] );
		if ( '' !== $slug ) {
			return $this->load_comparison_by_slug( $slug );
		}

		// Parse inline ASINs (each item may be a bare ASIN or an Amazon URL).
		$raw_asins = \sanitize_text_field( $atts['asins'] );
		if ( '' === $raw_asins ) {
			return $result;
		}

		$asin_list = \array_map( 'trim', \explode( ',', $raw_asins ) );

		foreach ( $asin_list as $item ) {
			$asin = AsinExtractor::extract_asin( $item );
			if ( null !== $asin && AsinExtractor::is_valid_asin( $asin ) ) {
				$result['asins'][] = $asin;
			}
		}

		// Deduplicate while preserving order.
		$result['asins'] = \array_values( \array_unique( $result['asins'] ) );

		return $result;
	}

	/**
	 * Load a saved comparison from the database by ID.
	 *
	 * @param int $comparison_id Comparison row ID.
	 * @return array{ asins: string[], title: string, highlight: string }
	 */
	private function load_comparison_from_db( int $comparison_id ): array {
		global $wpdb;

		$result = array(
			'asins'     => array(),
			'title'     => '',
			'highlight' => '',
			'layout'    => '',
		);

		$comparisons_table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;
		$items_table       = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;
		$products_table    = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// Fetch the comparison header (including layout for cards/table rendering).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Comparison table lookup.
		$comparison = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id, title, layout FROM %i WHERE id = %d AND is_active = 1 LIMIT 1",
				$comparisons_table,
				$comparison_id
			)
		);

		if ( null === $comparison ) {
			return $result;
		}

		$result['title']  = $comparison->title;
		$result['layout'] = $comparison->layout ?? 'table';

		// Fetch comparison items with product ASINs.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Comparison items join lookup.
		$items = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.asin, ci.is_highlighted
				FROM %i ci
				INNER JOIN %i p ON ci.product_id = p.id
				WHERE ci.comparison_id = %d
				ORDER BY ci.sort_order ASC",
				$items_table,
				$products_table,
				$comparison_id
			)
		);

		if ( ! \is_array( $items ) ) {
			return $result;
		}

		foreach ( $items as $item ) {
			$asin = \strtoupper( $item->asin );
			if ( AsinExtractor::is_valid_asin( $asin ) ) {
				$result['asins'][] = $asin;
				if ( $item->is_highlighted ) {
					$result['highlight'] = $asin;
				}
			}
		}

		return $result;
	}

	/**
	 * Load a saved comparison from the database by slug.
	 *
	 * @param string $slug Comparison slug.
	 * @return array{ asins: string[], title: string, highlight: string }
	 */
	private function load_comparison_by_slug( string $slug ): array {
		global $wpdb;

		$result = array(
			'asins'     => array(),
			'title'     => '',
			'highlight' => '',
		);

		$comparisons_table = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISONS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Comparison slug lookup.
		$comparison = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT id FROM %i WHERE slug = %s AND is_active = 1 LIMIT 1",
				$comparisons_table,
				$slug
			)
		);

		if ( null === $comparison ) {
			return $result;
		}

		return $this->load_comparison_from_db( (int) $comparison->id );
	}

	/**
	 * Fetch products from the API for cache misses.
	 *
	 * Batches up to 10 ASINs per API request.
	 *
	 * @param array  $asins       ASINs to fetch.
	 * @param string $marketplace Marketplace code.
	 * @return array<string, Product> Products keyed by ASIN.
	 */
	private function fetch_from_api( array $asins, string $marketplace ): array {
		$products = array();
		$client   = ApiClientFactory::create();

		if ( null === $client ) {
			return $products;
		}

		// Batch in chunks of 10 (API limit).
		$batches = \array_chunk( $asins, 10 );

		foreach ( $batches as $batch ) {
			try {
				$api_items = $client->get_items( $batch, $marketplace );

				foreach ( $api_items as $asin => $item ) {
					// API clients already return Product objects; guard against raw arrays.
					if ( $item instanceof Product ) {
						$product = $item;
					} else {
						$partner_tag = $this->get_partner_tag( $marketplace );
						$product     = Product::from_api(
							$item,
							$marketplace,
							$partner_tag,
							$client->get_type()
						);
					}

					// Store in cache for future requests.
					$this->cache->set( $product );
					$products[ $asin ] = $product;
				}
			} catch ( \Exception $e ) {
				// Log error but continue — partial results are acceptable.
				if ( \get_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, '0' ) === '1' ) {
					\error_log( 'Affiliate Hub: Comparison API fetch error: ' . $e->getMessage() );
				}
			}
		}

		return $products;
	}

	/**
	 * Parse and validate the fields attribute.
	 *
	 * @param string $fields_str Comma-separated field names.
	 * @return string[] Valid field names.
	 */
	private function parse_fields( string $fields_str ): array {
		$raw    = \array_map( 'trim', \explode( ',', \sanitize_text_field( $fields_str ) ) );
		$fields = array();

		foreach ( $raw as $field ) {
			$field = \strtolower( $field );
			if ( \in_array( $field, self::ALLOWED_FIELDS, true ) ) {
				$fields[] = $field;
			}
		}

		return \array_values( \array_unique( $fields ) );
	}

	/**
	 * Get human-readable labels for comparison fields.
	 *
	 * @param string[] $fields Field keys.
	 * @return array<string, string> Field key => label.
	 */
	private function get_field_labels( array $fields ): array {
		$all_labels = array(
			'price'        => \__( 'Price', 'frumbik-affiliate-hub' ),
			'rating'       => \__( 'Rating', 'frumbik-affiliate-hub' ),
			'prime'        => \__( 'Prime', 'frumbik-affiliate-hub' ),
			'features'     => \__( 'Features', 'frumbik-affiliate-hub' ),
			'availability' => \__( 'Availability', 'frumbik-affiliate-hub' ),
			'brand'        => \__( 'Brand', 'frumbik-affiliate-hub' ),
			'category'     => \__( 'Category', 'frumbik-affiliate-hub' ),
		);

		$labels = array();
		foreach ( $fields as $field ) {
			if ( isset( $all_labels[ $field ] ) ) {
				$labels[ $field ] = $all_labels[ $field ];
			}
		}

		return $labels;
	}

	/**
	 * Track post-product relationships for all products in the comparison.
	 *
	 * @param array<string, Product> $products Products keyed by ASIN.
	 * @return void
	 */
	private function track_post_products( array $products ): void {
		$post_id = \get_the_ID();

		if ( ! $post_id ) {
			return;
		}

		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;

		foreach ( $products as $product ) {
			if ( 0 === $product->id ) {
				continue;
			}

			// Object cache guard: skip if already tracked this request.
			$cache_key = 'afh_pp_' . $post_id . '_' . $product->id;
			if ( false !== \wp_cache_get( $cache_key, 'frumbik_amazon' ) ) {
				continue;
			}

			// C7: Transient guard — only INSERT once per post+product per hour.
			$tracked_key = 'afh_pp_' . $post_id . '_' . $product->id;
			if ( \get_transient( $tracked_key ) ) {
				\wp_cache_set( $cache_key, 1, 'frumbik_amazon', 300 );
				continue;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Post-product tracking insert, not cacheable.
			$wpdb->query(
				$wpdb->prepare(
					"INSERT IGNORE INTO %i (post_id, product_id, display_type) VALUES (%d, %d, %s)",
					$table,
					$post_id,
					$product->id,
					'comparison'
				)
			);

			\wp_cache_set( $cache_key, 1, 'frumbik_amazon', 300 );
			\set_transient( $tracked_key, 1, HOUR_IN_SECONDS );
		}
	}

	/**
	 * Resolve the marketplace for DATA lookup (product cache).
	 *
	 * This returns the marketplace used to find products in the DB.
	 * It does NOT apply geo-targeting — products are stored under the
	 * marketplace they were created with (typically the admin's default).
	 *
	 * Resolution chain:
	 * 1. Explicit shortcode attribute (if valid)
	 * 2. Settings default marketplace
	 * 3. 'US' as ultimate fallback
	 *
	 * @param string $attr_marketplace Marketplace from shortcode attribute.
	 * @return string Valid marketplace code.
	 */
	private function resolve_data_marketplace( string $attr_marketplace ): string {
		$marketplace = \strtoupper( \sanitize_text_field( $attr_marketplace ) );

		// 1. Explicit shortcode attribute takes priority.
		if ( '' !== $marketplace && Marketplace::is_valid( $marketplace ) ) {
			return $marketplace;
		}

		// 2. Settings default (the marketplace products are stored under).
		$default = \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );

		return Marketplace::is_valid( $default ) ? $default : 'US';
	}

	/**
	 * Resolve the geo-targeted marketplace for affiliate URL building.
	 *
	 * When geo-targeting is enabled and the MarketplaceBridge is available,
	 * this returns the visitor's geo-detected marketplace. Otherwise returns
	 * null (meaning: use the product's stored marketplace for URLs).
	 *
	 * @return string|null Geo-detected marketplace code, or null if geo is disabled.
	 */
	private function resolve_geo_marketplace(): ?string {
		if ( null === $this->marketplace_bridge ) {
			return null;
		}

		if ( ! MarketplaceBridge::is_geo_enabled() ) {
			return null;
		}

		$geo = MarketplaceBridge::get_visitor_marketplace();

		return '' !== $geo ? $geo : null;
	}

	/**
	 * Get the partner tag for a marketplace.
	 *
	 * Delegates to MarketplaceBridge when available for per-marketplace tag
	 * resolution. Falls back to manual settings lookup.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return string Partner tag or empty string.
	 */
	private function get_partner_tag( string $marketplace ): string {
		// Use MarketplaceBridge when available — single source of truth for tags.
		if ( null !== $this->marketplace_bridge ) {
			return MarketplaceBridge::get_partner_tag( $marketplace );
		}

		$tags_json = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );

		if ( ! empty( $tags_json ) ) {
			$tags = \json_decode( $tags_json, true );
			if ( \is_array( $tags ) && ! empty( $tags[ $marketplace ] ) ) {
				return \sanitize_text_field( $tags[ $marketplace ] );
			}
		}

		return \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
	}
}
