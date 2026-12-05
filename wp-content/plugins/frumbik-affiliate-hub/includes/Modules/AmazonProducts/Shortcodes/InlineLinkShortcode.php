<?php
/**
 * Amazon Inline Link Shortcode
 *
 * Renders [afh_product_link] shortcodes as inline text links with optional
 * hover tooltips showing product details (image, title, rating, price).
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

class InlineLinkShortcode {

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
	 * Register the shortcode with WordPress.
	 *
	 * @return void
	 */
	public function register(): void {
		\add_shortcode( 'afh_product_link', array( $this, 'render' ) );
	}

	/**
	 * Render the [afh_product_link] shortcode.
	 *
	 * Usage:
	 *   [afh_product_link asin="B09V3KXJPB"]anchor text[/afh_product_link]
	 *   [afh_product_link asin="B09V3KXJPB" text="this headset"]
	 *   [afh_product_link url="https://amazon.com/dp/B09V3KXJPB"]click here[/afh_product_link]
	 *
	 * @param array|string $atts    Shortcode attributes.
	 * @param string       $content Content between opening and closing tags (anchor text).
	 * @return string HTML output.
	 */
	public function render( $atts, $content = '' ): string {
		$atts = \shortcode_atts(
			array(
				'asin'         => '',
				'url'          => '',
				'text'         => '',
				'marketplace'  => '',
				'show_tooltip' => '1',
			),
			$atts,
			'afh_product_link'
		);

		// --- Resolve ASIN ---
		$url_attr        = \esc_url_raw( $atts['url'] );
		$asin_attr       = \sanitize_text_field( $atts['asin'] );
		$url_marketplace = null;

		if ( '' !== $url_attr ) {
			$parsed          = AsinExtractor::parse( $url_attr );
			$asin            = $parsed['asin'];
			$url_marketplace = $parsed['marketplace'];
		} else {
			$asin = AsinExtractor::extract_asin( $asin_attr );

			if ( AsinExtractor::is_amazon_url( $asin_attr ) ) {
				$url_marketplace = AsinExtractor::extract_marketplace( $asin_attr );
			}
		}

		// Validate ASIN.
		if ( null === $asin ) {
			return '<!-- afh_product_link: no ASIN provided -->';
		}

		if ( ! AsinExtractor::is_valid_asin( $asin ) ) {
			return '<!-- afh_product_link: invalid ASIN format -->';
		}

		// --- C5 fix: Separate data marketplace from geo marketplace ---
		$explicit_marketplace = \sanitize_text_field( $atts['marketplace'] );

		if ( '' === $explicit_marketplace && null !== $url_marketplace ) {
			$data_marketplace = $url_marketplace;
		} else {
			$data_marketplace = $this->resolve_data_marketplace( $explicit_marketplace );
		}

		// Geo marketplace: only set when geo-targeting is active; null otherwise.
		$geo_marketplace = $this->resolve_geo_marketplace();

		// --- Fetch product using DATA marketplace ---
		$product = $this->cache->get( $asin, $data_marketplace );

		// On cache miss, attempt API fetch before falling through to fallback.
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

			// Still unknown: register a stub so the ASIN shows up in the
			// admin product list, ready for enrichment (2.5.0 — the product
			// box shortcode has done this since 2.2.4).
			if ( null === $product ) {
				$product = $this->maybe_create_stub( $asin, $data_marketplace );
			}
		}

		// --- Track post-product relationship ---
		if ( null !== $product ) {
			$this->track_post_product( $product );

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

		// --- Determine anchor text ---
		// Priority: $content (between tags) > text attr > product title > ASIN.
		$anchor_text = '';
		if ( ! empty( $content ) ) {
			$anchor_text = \wp_kses_post( \trim( $content ) );
		}
		if ( '' === $anchor_text ) {
			$anchor_text = \sanitize_text_field( $atts['text'] );
		}
		if ( '' === $anchor_text && null !== $product && '' !== $product->title ) {
			$anchor_text = $product->title;
		}
		if ( '' === $anchor_text ) {
			$anchor_text = $asin;
		}

		// --- Build display options ---
		$nofollow = (bool) \get_option( Constants::OPTION_AMAZON_NOFOLLOW, '1' );

		$display_options = array(
			'text'            => $anchor_text,
			'show_tooltip'    => $this->to_bool( $atts['show_tooltip'] ),
			'nofollow'        => $nofollow,
			'asin'            => $asin,
			'marketplace'     => $data_marketplace,
			'geo_marketplace' => $geo_marketplace,
		);

		// Delegate to the ProductRenderer inline link method.
		return $this->renderer->render_inline_link( $product, $display_options );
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
	 * @param Product $product The product being displayed.
	 * @return void
	 */
	private function track_post_product( Product $product ): void {
		$post_id = \get_the_ID();

		if ( ! $post_id || 0 === $product->id ) {
			return;
		}

		// Object cache guard: skip DB write if we already tracked this pair in this request.
		$cache_key = 'afh_pp_' . $post_id . '_' . $product->id;
		if ( false !== \wp_cache_get( $cache_key, 'frumbik_amazon' ) ) {
			return;
		}

		// Transient guard — only INSERT once per post+product per hour (survives request boundary).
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
				'inline-link'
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
