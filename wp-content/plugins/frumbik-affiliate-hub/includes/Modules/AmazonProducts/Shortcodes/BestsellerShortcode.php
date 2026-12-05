<?php
/**
 * Amazon Bestseller List Shortcode
 *
 * Renders [afh_bestsellers] shortcodes for bestseller product grids/lists.
 * Supports keyword search and browse node lookup with transient caching.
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
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\CreatorsApiClient;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Geo\MarketplaceBridge;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Util\AsinExtractor;

class BestsellerShortcode {

	/**
	 * Static tracker for product IDs already marked as displayed in this request.
	 *
	 * @var array<int, true>
	 */
	private static array $displayed_this_request = array();

	/**
	 * Transient cache TTL for bestseller results (6 hours).
	 *
	 * @var int
	 */
	private const BESTSELLER_CACHE_TTL = 21600;

	/**
	 * Transient key prefix for bestseller ASIN lists.
	 *
	 * @var string
	 */
	private const TRANSIENT_PREFIX = 'frumbik_amz_best_';

	/**
	 * Maximum allowed limit for bestseller products.
	 *
	 * @var int
	 */
	private const MAX_LIMIT = 10;

	/**
	 * Allowed layout types.
	 *
	 * @var string[]
	 */
	private const ALLOWED_LAYOUTS = array( 'grid', 'list' );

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
		\add_shortcode( 'afh_bestsellers', array( $this, 'render' ) );
	}

	/**
	 * Render the [afh_bestsellers] shortcode.
	 *
	 * Usage:
	 *   [afh_bestsellers keyword="wireless headphones" limit="5" layout="grid" columns="3"]
	 *   [afh_bestsellers node="12345" limit="3" layout="list"]
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render( $atts ): string {
		$atts = \shortcode_atts(
			array(
				'keyword'     => '',
				'node'        => '',
				'marketplace' => '',
				'limit'       => '5',
				'layout'      => 'grid',
				'columns'     => '3',
				'show_rank'   => '1',
				'show_price'  => '1',
				'show_rating' => '1',
				'title'       => '',
			),
			$atts,
			'afh_bestsellers'
		);

		$keyword = \sanitize_text_field( $atts['keyword'] );
		$node    = \sanitize_text_field( $atts['node'] );

		// Require at least keyword or node.
		if ( '' === $keyword && '' === $node ) {
			return '<!-- afh_bestsellers: keyword or node required -->';
		}

		// C5 fix: Separate data marketplace (for cache lookup) from geo marketplace (for URLs).
		$data_marketplace = $this->resolve_data_marketplace( $atts['marketplace'] );
		$geo_marketplace  = $this->resolve_geo_marketplace();

		// Validate and clamp limit.
		$limit = \absint( $atts['limit'] );
		$limit = \max( 1, \min( $limit, self::MAX_LIMIT ) );

		// Validate layout.
		$layout = \sanitize_text_field( $atts['layout'] );
		if ( ! \in_array( $layout, self::ALLOWED_LAYOUTS, true ) ) {
			$layout = 'grid';
		}

		// Validate columns (2-4).
		$columns = \absint( $atts['columns'] );
		$columns = \max( 2, \min( $columns, 4 ) );

		$title = \sanitize_text_field( $atts['title'] );

		// Build cache key from search parameters (uses data marketplace, not geo).
		$cache_key_raw = $keyword . '|' . $node . '|' . $data_marketplace . '|' . $limit;
		$transient_key = self::TRANSIENT_PREFIX . \md5( $cache_key_raw );

		// Check transient cache for the ASIN list.
		$cached_asins = \get_transient( $transient_key );

		if ( false !== $cached_asins && \is_array( $cached_asins ) && ! empty( $cached_asins ) ) {
			$asins = $cached_asins;
		} else {
			// Cache miss — fetch from API.
			$asins = $this->fetch_bestseller_asins( $keyword, $node, $data_marketplace, $limit );

			if ( empty( $asins ) ) {
				return '<!-- afh_bestsellers: no products found -->';
			}

			// Cache the ASIN list in a transient (6h TTL).
			\set_transient( $transient_key, $asins, self::BESTSELLER_CACHE_TTL );
		}

		// Ensure limit is respected (cached list might be larger from a previous call with higher limit).
		$asins = \array_slice( $asins, 0, $limit );

		// Fetch product data via ProductCache using the DATA marketplace.
		$products = $this->cache->get_many( $asins, $data_marketplace );

		// Fetch cache misses via API.
		$missing_asins = \array_diff( $asins, \array_keys( $products ) );

		if ( ! empty( $missing_asins ) ) {
			$api_products = $this->fetch_products_from_api( $missing_asins, $data_marketplace );
			$products     = \array_merge( $products, $api_products );
		}

		// Order products to match the original ASIN order (preserves rank).
		$ordered_products = array();
		foreach ( $asins as $asin ) {
			if ( isset( $products[ $asin ] ) ) {
				$ordered_products[] = $products[ $asin ];
			}
		}

		if ( empty( $ordered_products ) ) {
			return '<!-- afh_bestsellers: no product data could be loaded -->';
		}

		// Track post-product relationships.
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

		// Build display options. Pass geo_marketplace so templates can rebuild affiliate URLs.
		$display_options = array(
			'layout'          => $layout,
			'columns'         => $columns,
			'show_rank'       => $this->to_bool( $atts['show_rank'] ),
			'show_price'      => $this->to_bool( $atts['show_price'] ),
			'show_rating'     => $this->to_bool( $atts['show_rating'] ),
			'title'           => $title,
			'marketplace'     => $data_marketplace,
			'geo_marketplace' => $geo_marketplace,
		);

		return $this->renderer->render_bestseller_list( $ordered_products, $display_options );
	}

	/**
	 * Fetch bestseller ASINs from the API.
	 *
	 * Uses keyword search or browse node lookup depending on parameters.
	 *
	 * @param string $keyword     Search keyword.
	 * @param string $node        Browse node ID.
	 * @param string $marketplace Marketplace code.
	 * @param int    $limit       Maximum products to return.
	 * @return string[] Array of valid ASINs.
	 */
	private function fetch_bestseller_asins( string $keyword, string $node, string $marketplace, int $limit ): array {
		$client = ApiClientFactory::create();

		if ( null === $client ) {
			return array();
		}

		$asins = array();

		try {
			// Prefer browse node lookup if available and the client supports it.
			if ( '' !== $node && $client instanceof CreatorsApiClient ) {
				$api_items = $client->get_browse_node_items( $node, $marketplace );
			} else {
				// Fall back to keyword search.
				$api_items = $client->search( $keyword, $marketplace );
			}

			$partner_tag = $this->get_partner_tag( $marketplace );

			foreach ( $api_items as $key => $item ) {
				// API clients may return Product objects or raw arrays.
				if ( $item instanceof Product ) {
					$asin = $item->asin;
					$product = $item;
				} else {
					// Extract ASIN from the data or use the key if it's already an ASIN.
					$asin = '';

					if ( \is_string( $key ) && AsinExtractor::is_valid_asin( $key ) ) {
						$asin = $key;
					} elseif ( isset( $item['ASIN'] ) ) {
						$asin = \strtoupper( $item['ASIN'] );
					} elseif ( isset( $item['asin'] ) ) {
						$asin = \strtoupper( $item['asin'] );
					}

					if ( '' === $asin || ! AsinExtractor::is_valid_asin( $asin ) ) {
						continue;
					}

					$product = Product::from_api(
						$item,
						$marketplace,
						$partner_tag,
						$client->get_type()
					);
				}

				if ( '' === $asin || ! AsinExtractor::is_valid_asin( $asin ) ) {
					continue;
				}

				$asins[] = $asin;

				// Cache the product data while we have it.
				$this->cache->set( $product );

				if ( \count( $asins ) >= $limit ) {
					break;
				}
			}
		} catch ( \Exception $e ) {
			if ( \get_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, '0' ) === '1' ) {
				\error_log( 'Affiliate Hub: Bestsellers API fetch error: ' . $e->getMessage() );
			}
		}

		return $asins;
	}

	/**
	 * Fetch product data from the API for cache misses.
	 *
	 * @param array  $asins       ASINs to fetch.
	 * @param string $marketplace Marketplace code.
	 * @return array<string, Product> Products keyed by ASIN.
	 */
	private function fetch_products_from_api( array $asins, string $marketplace ): array {
		$products = array();
		$client   = ApiClientFactory::create();

		if ( null === $client ) {
			return $products;
		}

		// Batch in chunks of 10 (API limit).
		$batches = \array_chunk( $asins, 10 );

		foreach ( $batches as $batch ) {
			try {
				$api_items   = $client->get_items( $batch, $marketplace );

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

					$this->cache->set( $product );
					$products[ $asin ] = $product;
				}
			} catch ( \Exception $e ) {
				if ( \get_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, '0' ) === '1' ) {
					\error_log( 'Affiliate Hub: Bestsellers product fetch error: ' . $e->getMessage() );
				}
			}
		}

		return $products;
	}

	/**
	 * Track post-product relationships for all products in the bestseller list.
	 *
	 * @param Product[] $products Array of Product objects.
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
					'bestseller'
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

	/**
	 * Convert a shortcode attribute to boolean.
	 *
	 * @param mixed $value Attribute value ('1', 'true', 'yes', '0', 'false', 'no').
	 * @return bool
	 */
	private function to_bool( $value ): bool {
		if ( \is_bool( $value ) ) {
			return $value;
		}

		$value = \strtolower( \trim( (string) $value ) );

		return \in_array( $value, array( '1', 'true', 'yes' ), true );
	}
}
