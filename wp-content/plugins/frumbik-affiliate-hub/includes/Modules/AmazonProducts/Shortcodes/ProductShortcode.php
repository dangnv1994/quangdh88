<?php
/**
 * Amazon Product Shortcode
 *
 * Renders [afh_product] shortcodes with cache-first strategy,
 * API fallback, and graceful degradation.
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

class ProductShortcode {

	use CreatesStubs;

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
	 * When set and geo is enabled, resolve_geo_marketplace() delegates
	 * to the bridge for visitor marketplace detection.
	 *
	 * @var MarketplaceBridge|null
	 */
	private ?MarketplaceBridge $marketplace_bridge = null;

	/**
	 * Cached default display options loaded once from wp_options.
	 *
	 * @var array|null
	 */
	private ?array $default_options = null;

	/**
	 * Static tracker for product IDs already marked as displayed in this request.
	 *
	 * @var array<int, true>
	 */
	private static array $displayed_this_request = array();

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
	 * Set pre-loaded default display options to avoid repeated get_option() calls.
	 *
	 * @param array $opts Default options from AmazonProducts::init().
	 * @return void
	 */
	public function set_default_options( array $opts ): void {
		$this->default_options = $opts;
	}

	/**
	 * Get default display options, loading from wp_options once if not pre-set.
	 *
	 * @return array Default display options.
	 */
	private function get_default_options(): array {
		if ( null === $this->default_options ) {
			$this->default_options = array(
				'layout'      => \get_option( Constants::OPTION_AMAZON_DEFAULT_TEMPLATE, 'horizontal' ),
				'show_rating' => \get_option( Constants::OPTION_AMAZON_SHOW_RATING, '1' ),
				'show_prime'  => \get_option( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE, '1' ),
				'cta_text'    => \get_option( Constants::OPTION_AMAZON_CTA_TEXT, 'Check Price on Amazon' ),
				'cta_color'   => \get_option( Constants::OPTION_AMAZON_CTA_COLOR, '#FF9900' ),
			);
		}

		return $this->default_options;
	}

	/**
	 * Register the shortcode with WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		\add_shortcode( 'afh_product', array( $this, 'render' ) );
	}

	/**
	 * Render the [afh_product] shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public function render( $atts ): string {
		$defaults = $this->get_default_options();

		$atts = \shortcode_atts(
			array(
				'asin'        => '',
				'url'         => '',
				'marketplace' => '',
				'layout'      => $defaults['layout'],
				'show_rating' => $defaults['show_rating'],
				'show_prime'  => $defaults['show_prime'],
				'cta_text'    => $defaults['cta_text'],
				'cta_color'   => $defaults['cta_color'],
			),
			$atts,
			'afh_product'
		);

		// Resolve ASIN and optional marketplace from url or asin attribute.
		$url_attr          = \esc_url_raw( $atts['url'] );
		$asin_attr         = \sanitize_text_field( $atts['asin'] );
		$url_marketplace   = null;

		if ( '' !== $url_attr ) {
			// URL attribute takes priority — parse ASIN + marketplace from it.
			$parsed          = AsinExtractor::parse( $url_attr );
			$asin            = $parsed['asin'];
			$url_marketplace = $parsed['marketplace'];
		} else {
			// The asin attribute may contain a raw ASIN or a pasted URL.
			$asin = AsinExtractor::extract_asin( $asin_attr );

			// If the asin attr was actually a URL, try to detect marketplace.
			if ( AsinExtractor::is_amazon_url( $asin_attr ) ) {
				$url_marketplace = AsinExtractor::extract_marketplace( $asin_attr );
			}
		}

		// Validate ASIN.
		if ( null === $asin ) {
			return '<!-- afh_product: no ASIN provided -->';
		}

		if ( ! AsinExtractor::is_valid_asin( $asin ) ) {
			return '<!-- afh_product: invalid ASIN format -->';
		}

		// C5 fix: Separate data marketplace (for cache lookup) from geo marketplace (for URLs).
		// Products are stored under the admin's configured marketplace. Geo-targeting only
		// affects which Amazon domain the visitor's affiliate link points to.
		$explicit_marketplace = \sanitize_text_field( $atts['marketplace'] );

		if ( '' === $explicit_marketplace && null !== $url_marketplace ) {
			$data_marketplace = $url_marketplace;
		} else {
			$data_marketplace = $this->resolve_data_marketplace( $explicit_marketplace );
		}

		// Geo marketplace: only set when geo-targeting is active; null otherwise.
		$geo_marketplace = $this->resolve_geo_marketplace();

		// Fetch product via cache using the DATA marketplace (the one products are stored under).
		$product = $this->cache->get( $asin, $data_marketplace );

		// C1: On cache miss, attempt API fetch before falling through to fallback.
		if ( null === $product ) {
			$client = ApiClientFactory::create();
			if ( null !== $client && $client->is_available() ) {
				try {
					$items = $client->get_items( array( $asin ), $data_marketplace );
					if ( ! empty( $items ) ) {
						$item = \is_array( $items ) ? \reset( $items ) : $items;
						if ( $item instanceof Product ) {
							$product = $item;
							$this->cache->set( $product );
						}
					}
				} catch ( \Exception $e ) {
					// Silently fall through to fallback.
				}
			}
		}

		// C1b (2.2.4): Persist a stub row on miss so the ASIN is visible in
		// admin (Stub badge) and enrichable once API credentials are added.
		if ( null === $product ) {
			$product = $this->maybe_create_stub( $asin, $data_marketplace );
		}

		// Track post-product relationship for analytics/compliance.
		if ( null !== $product ) {
			$this->track_post_product( $product, $asin, $data_marketplace );

			// Update display stats for compliance freshness tracking (throttled).
			if ( 0 !== $product->id && ! isset( self::$displayed_this_request[ $product->id ] ) ) {
				$display_throttle_key = 'afh_disp_' . $product->id;
				if ( ! \get_transient( $display_throttle_key ) ) {
					$this->cache->mark_displayed( $product->id );
					\set_transient( $display_throttle_key, 1, HOUR_IN_SECONDS );
				}
				self::$displayed_this_request[ $product->id ] = true;
			}
		}

		// Build display options from shortcode attributes.
		// Pass geo_marketplace so the renderer can rebuild affiliate URLs for the visitor's locale.
		$display_options = array(
			'layout'          => \sanitize_text_field( $atts['layout'] ),
			'show_rating'     => $this->to_bool( $atts['show_rating'] ),
			'show_prime'      => $this->to_bool( $atts['show_prime'] ),
			'cta_text'        => \sanitize_text_field( $atts['cta_text'] ),
			'cta_color'       => \sanitize_hex_color( $atts['cta_color'] ) ?: '#FF9900',
			'asin'            => $asin,
			'marketplace'     => $data_marketplace,
			'geo_marketplace' => $geo_marketplace,
		);

		// W2: Stubs with no useful data (title = ASIN, no image) look broken to visitors.
		// Route them to the fallback template ("Check Price on Amazon") instead.
		// Stubs that have been manually enriched (title changed, image added) render normally.
		if ( null !== $product && $product->is_stub() && empty( $product->image_url ) ) {
			return $this->renderer->render_fallback( $display_options );
		}

		// Render via the ProductRenderer — handles both product found and fallback.
		return $this->renderer->render( $product, $display_options );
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
	 * Track the post-product relationship in the junction table.
	 *
	 * Records which products are displayed on which posts for analytics
	 * and compliance auditing. Uses INSERT IGNORE to avoid duplicates.
	 *
	 * @param Product $product    The product being displayed.
	 * @param string  $asin        ASIN (used for lookup if product has no DB ID yet).
	 * @param string  $marketplace Marketplace code.
	 * @return void
	 */
	private function track_post_product( Product $product, string $asin, string $marketplace ): void {
		$post_id = \get_the_ID();

		if ( ! $post_id || 0 === $product->id ) {
			return;
		}

		// Object cache guard: skip DB write if we already tracked this pair in this request.
		$cache_key = 'afh_pp_' . $post_id . '_' . $product->id;
		if ( false !== \wp_cache_get( $cache_key, 'frumbik_amazon' ) ) {
			return;
		}

		// C7: Transient guard — only INSERT once per post+product per hour (survives request boundary).
		$tracked_key = 'afh_pp_' . $post_id . '_' . $product->id;
		if ( \get_transient( $tracked_key ) ) {
			\wp_cache_set( $cache_key, 1, 'frumbik_amazon', 300 );
			return;
		}

		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Post-product tracking insert, not cacheable.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO %i (post_id, product_id, display_type) VALUES (%d, %d, %s)",
				$table,
				$post_id,
				$product->id,
				'product-box'
			)
		);

		// Mark as tracked for the remainder of this request + 1 hour transient.
		\wp_cache_set( $cache_key, 1, 'frumbik_amazon', 300 );
		\set_transient( $tracked_key, 1, HOUR_IN_SECONDS );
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
