<?php
/**
 * Price history chart shortcode (2.5.0)
 *
 * [afh_price_history asin="B0..."] renders a pure-SVG step chart of the
 * product's recorded price changes (90-day retention window) plus the
 * display-safe current price via PriceFreshnessGuard. Market unique — no
 * competitor shows price history on the frontend.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Shortcodes
 * @since 2.5.0
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Shortcodes;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Cache\ProductCache;
use Frumbik\AffiliateHub\Modules\AmazonProducts\DB;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Geo\MarketplaceBridge;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Util\AsinExtractor;

/**
 * Registers and renders [afh_price_history].
 */
class PriceHistoryShortcode {

	use CreatesStubs;
	use TracksDisplay;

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
	 * Marketplace bridge for geo-targeted affiliate URLs (optional).
	 *
	 * @var MarketplaceBridge|null
	 */
	private ?MarketplaceBridge $marketplace_bridge = null;

	/**
	 * Constructor.
	 *
	 * @param ProductCache    $cache    Shared product cache.
	 * @param ProductRenderer $renderer Shared renderer.
	 */
	public function __construct( ProductCache $cache, ProductRenderer $renderer ) {
		$this->cache    = $cache;
		$this->renderer = $renderer;
	}

	/**
	 * Inject the marketplace bridge (geo-targeted URLs).
	 *
	 * @param MarketplaceBridge $bridge Bridge instance.
	 */
	public function set_marketplace_bridge( MarketplaceBridge $bridge ): void {
		$this->marketplace_bridge = $bridge;
	}

	/**
	 * Register the shortcode.
	 */
	public function register(): void {
		\add_shortcode( 'afh_price_history', array( $this, 'render' ) );
	}

	/**
	 * Render the shortcode.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public function render( $atts ): string {
		$atts = \shortcode_atts(
			array(
				'asin'        => '',
				'url'         => '',
				'marketplace' => '',
				'title'       => '',
			),
			(array) $atts,
			'afh_price_history'
		);

		// --- Resolve ASIN (url attribute wins, mirrors [afh_product]) ---
		$asin              = '';
		$url_marketplace   = '';
		if ( ! empty( $atts['url'] ) ) {
			$parsed = AsinExtractor::parse( \esc_url_raw( $atts['url'] ) );
			if ( ! empty( $parsed['asin'] ) ) {
				$asin            = $parsed['asin'];
				$url_marketplace = (string) ( $parsed['marketplace'] ?? '' );
			}
		} elseif ( ! empty( $atts['asin'] ) ) {
			$asin = AsinExtractor::extract_asin( \sanitize_text_field( $atts['asin'] ) ) ?? '';
		}

		if ( '' === $asin ) {
			return '<!-- afh_price_history: no ASIN provided -->';
		}

		// --- Data marketplace: attr -> URL-derived -> settings default -> US ---
		$marketplace = \strtoupper( \sanitize_text_field( $atts['marketplace'] ) );
		if ( '' === $marketplace || ! Marketplace::is_valid( $marketplace ) ) {
			$marketplace = ( '' !== $url_marketplace && Marketplace::is_valid( $url_marketplace ) )
				? $url_marketplace
				: \strtoupper( (string) \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' ) );
		}
		if ( ! Marketplace::is_valid( $marketplace ) ) {
			$marketplace = 'US';
		}

		// --- Product lookup (with stub-on-render) ---
		$product = $this->cache->get( $asin, $marketplace );
		if ( null === $product ) {
			$product = $this->maybe_create_stub( $asin, $marketplace );
		}
		if ( null === $product ) {
			return '<!-- afh_price_history: product unavailable -->';
		}

		// A freshly created stub has no title, no price and no history — a
		// chart block for it would be an empty box claiming "no price changes
		// recorded yet". Register the ASIN (done above) but render nothing
		// until the product is enriched.
		if ( $product->is_stub() && empty( $product->last_api_fetch ) ) {
			return '<!-- afh_price_history: product not enriched yet -->';
		}

		// Keeps the background refresher interested in this product — the
		// chart is fed by exactly those refreshes.
		$this->track_display( $product, 'price-history' );

		// Per-render caching: the shortcode can appear several times on a
		// page and history only changes when the refresh cron writes a row.
		$cache_key = 'afh_ph_' . $product->id;
		$history   = \wp_cache_get( $cache_key, 'frumbik_amazon' );
		if ( false === $history ) {
			$history = ( $product->id > 0 ) ? DB::get_price_history( $product->id, 90 ) : array();
			\wp_cache_set( $cache_key, $history, 'frumbik_amazon', 15 * MINUTE_IN_SECONDS );
		}

		return $this->renderer->render_price_history(
			$product,
			$history,
			array(
				'title'           => \sanitize_text_field( $atts['title'] ),
				'geo_marketplace' => $this->resolve_geo_marketplace(),
			)
		);
	}

	/**
	 * Resolve the marketplace used for BUILDING the outgoing URL.
	 *
	 * Mirrors ProductShortcode: null unless the bridge is wired and geo
	 * targeting is switched on, in which case the visitor's local store wins.
	 *
	 * @return string|null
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
}
