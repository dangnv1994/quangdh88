<?php
/**
 * Amazon Product Renderer
 *
 * Renders product display boxes with template dispatch, theme override support,
 * and graceful fallback when product data is unavailable.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Rendering
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering;

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Geo\MarketplaceBridge;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance\PriceFreshnessGuard;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ProductRenderer {

	/**
	 * Whether frontend styles have already been enqueued this request.
	 *
	 * @var bool
	 */
	private static bool $styles_enqueued = false;

	/**
	 * Whether comparison/card styles have already been enqueued this request.
	 *
	 * @var bool
	 */
	private static bool $comparison_styles_enqueued = false;

	/**
	 * Whether inline link styles have already been enqueued this request.
	 *
	 * @var bool
	 */
	private static bool $inline_link_styles_enqueued = false;

	/**
	 * Whether the price history stylesheet was enqueued this request (2.5.0).
	 *
	 * @var bool
	 */
	private static bool $price_history_styles_enqueued = false;

	/**
	 * Price freshness guard instance (single source of truth for price display).
	 *
	 * @var PriceFreshnessGuard|null
	 */
	private ?PriceFreshnessGuard $freshness_guard = null;

	/**
	 * Render a product box.
	 *
	 * If the product is null the fallback box is returned instead.
	 *
	 * @param Product|null $product Product model, or null for fallback.
	 * @param array        $options Render options (layout, cta_text, cta_color, etc.).
	 * @return string HTML markup.
	 */
	public function render( ?Product $product, array $options = array() ): string {
		if ( null === $product ) {
			return $this->render_fallback( $options );
		}

		$this->maybe_enqueue_styles();

		$options = $this->merge_options( $options );
		$price_display = $this->get_price_display( $product );

		$template = $this->locate_template( 'product-box' );

		ob_start();
		// Variables are extracted into the template scope.
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables.
		include $template;
		return ob_get_clean() ?: '';
	}

	/**
	 * Render a minimal fallback box when no product data is available.
	 *
	 * Shows a simple "Check Price on Amazon" call-to-action.
	 *
	 * @param array $options Render options (asin, marketplace, cta_text, cta_color, nofollow).
	 * @return string HTML markup.
	 */
	public function render_fallback( array $options = array() ): string {
		$this->maybe_enqueue_styles();

		$options   = $this->merge_options( $options );
		$asin      = $options['asin'] ?? '';
		$cta_text  = $options['cta_text'];
		$cta_color = $options['cta_color'];
		$nofollow  = $options['nofollow'];
		$rel_attr  = $nofollow ? 'nofollow sponsored noopener' : 'sponsored noopener';

		// C5 fix: Use geo_marketplace for fallback URL when available, otherwise use data marketplace.
		$url              = '';
		$data_marketplace = $options['marketplace'] ?? \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
		$geo_marketplace  = $options['geo_marketplace'] ?? null;
		$url_marketplace  = $geo_marketplace ?? $data_marketplace;

		if ( ! empty( $asin ) ) {
			$domain = \Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace::get_domain( $url_marketplace );
			if ( $domain ) {
				$url = 'https://' . $domain . '/dp/' . $asin;
			}
		}

		// If no ASIN, point to Amazon homepage.
		if ( empty( $url ) ) {
			$domain = \Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace::get_domain( $url_marketplace );
			$url    = $domain ? 'https://' . $domain : 'https://www.amazon.com';
		}

		// Append partner tag so affiliate revenue is attributed (C1 fix).
		$tag = MarketplaceBridge::get_partner_tag( $url_marketplace );
		if ( '' !== $tag ) {
			$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . 'tag=' . \rawurlencode( $tag );
		}

		$html  = '<div class="afh-product-box afh-product-box--fallback"';
		if ( ! empty( $asin ) ) {
			$html .= ' data-afh-asin="' . \esc_attr( $asin ) . '"';
		}
		$html .= '>';
		$html .= '<p class="afh-product-box__fallback-text">';
		$html .= \esc_html__( 'Product information is currently unavailable.', 'frumbik-affiliate-hub' );
		$html .= '</p>';
		$html .= '<a class="afh-product-box__cta"';
		$html .= ' href="' . \esc_url( $url ) . '"';
		$html .= ' rel="' . \esc_attr( $rel_attr ) . '"';
		$html .= ' target="_blank"';
		if ( ! empty( $asin ) ) {
			$html .= ' data-afh-amazon-track="' . \esc_attr( $asin ) . '"';
		}
		if ( $cta_color !== '#FF9900' ) {
			$html .= ' style="background-color: ' . \esc_attr( $cta_color ) . '"';
		}
		$html .= '>';
		$html .= \esc_html( $cta_text );
		$html .= '</a>';
		$html .= '</div>';

		return $html;
	}

	/**
	 * Render a comparison table for multiple products.
	 *
	 * @param Product[] $products       Array of Product models.
	 * @param string[]  $fields         Field keys to display as rows (e.g. 'price', 'rating', 'prime', 'brand').
	 * @param string    $highlight_asin ASIN to highlight as "Best Choice" (or empty).
	 * @param array     $options        Render options (title, cta_text, cta_color, nofollow, show_disclaimer).
	 * @return string HTML markup.
	 */
	public function render_comparison_table( array $products, array $fields, string $highlight_asin = '', array $options = array() ): string {
		if ( empty( $products ) ) {
			return '';
		}

		$this->maybe_enqueue_styles();
		$this->maybe_enqueue_comparison_styles();

		$options = $this->merge_options( $options );

		// Build price displays for all products.
		$price_displays = array();
		foreach ( $products as $product ) {
			$price_displays[ $product->asin ] = $this->get_price_display( $product );
		}

		// Human-readable field labels.
		$field_labels = array(
			'price'        => \__( 'Price', 'frumbik-affiliate-hub' ),
			'rating'       => \__( 'Rating', 'frumbik-affiliate-hub' ),
			'prime'        => \__( 'Prime', 'frumbik-affiliate-hub' ),
			'brand'        => \__( 'Brand', 'frumbik-affiliate-hub' ),
			'availability' => \__( 'Availability', 'frumbik-affiliate-hub' ),
			'description'  => \__( 'Description', 'frumbik-affiliate-hub' ),
			'features'     => \__( 'Features', 'frumbik-affiliate-hub' ),
			'category'     => \__( 'Category', 'frumbik-affiliate-hub' ),
		);

		// Dispatch: cards layout uses comparison-cards template; everything else uses comparison-table.
		$layout        = $options['layout'] ?? 'table';
		$template_name = 'cards' === $layout ? 'comparison-cards' : 'comparison-table';

		// Cards template needs $this_renderer to locate product-card template.
		if ( 'cards' === $layout ) {
			$this_renderer = $this;
		}

		$template = $this->locate_template( $template_name );

		ob_start();
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables.
		include $template;
		return ob_get_clean() ?: '';
	}

	/**
	 * Render a bestseller list/grid of products.
	 *
	 * @param Product[] $products Array of Product models (ordered by rank).
	 * @param array     $options  Render options (layout, columns, show_rank, title, cta_text, cta_color, nofollow, show_disclaimer).
	 * @return string HTML markup.
	 */
	public function render_bestseller_list( array $products, array $options = array() ): string {
		if ( empty( $products ) ) {
			return '';
		}

		$this->maybe_enqueue_styles();
		$this->maybe_enqueue_comparison_styles();

		$options = $this->merge_options( $options );

		// Build price displays for all products.
		$price_displays = array();
		foreach ( $products as $product ) {
			$price_displays[ $product->asin ] = $this->get_price_display( $product );
		}

		// Pass $this as $this_renderer so the bestseller template can call locate_template().
		$this_renderer = $this;

		$template = $this->locate_template( 'bestseller-list' );

		ob_start();
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables.
		include $template;
		return ob_get_clean() ?: '';
	}

	/**
	 * Render a single compact product card.
	 *
	 * @param Product $product Product model.
	 * @param array   $options Render options (cta_text, cta_color, nofollow, show_rating, show_prime).
	 * @return string HTML markup.
	 */
	public function render_product_card( Product $product, array $options = array() ): string {
		$this->maybe_enqueue_styles();
		$this->maybe_enqueue_comparison_styles();

		$options       = $this->merge_options( $options );
		$price_display = $this->get_price_display( $product );

		$template = $this->locate_template( 'product-card' );

		ob_start();
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables.
		include $template;
		return ob_get_clean() ?: '';
	}

	/**
	 * Render an inline text link with optional hover tooltip.
	 *
	 * If the product is null, returns a simple anchor link as fallback.
	 *
	 * @param Product|null $product Product model, or null for fallback.
	 * @param array        $options Render options (text, show_tooltip, nofollow, asin, marketplace).
	 * @return string HTML markup.
	 */
	public function render_inline_link( ?Product $product, array $options = array() ): string {
		$asin             = $options['asin'] ?? '';
		$data_marketplace = $options['marketplace'] ?? \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
		$geo_marketplace  = $options['geo_marketplace'] ?? null;
		$nofollow         = $options['nofollow'] ?? (bool) \get_option( Constants::OPTION_AMAZON_NOFOLLOW, '1' );
		$anchor_text      = $options['text'] ?? $asin;
		$rel_attr         = $nofollow ? 'nofollow sponsored noopener' : 'sponsored noopener';

		// C5 fix: Use geo marketplace for fallback URL when available.
		$url_marketplace = $geo_marketplace ?? $data_marketplace;

		// Fallback: no product data — return a simple affiliate link.
		if ( null === $product ) {
			$url = '';
			if ( ! empty( $asin ) ) {
				$domain = \Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace::get_domain( $url_marketplace );
				if ( $domain ) {
					$url = 'https://' . $domain . '/dp/' . $asin;
				}
			}

			if ( empty( $url ) ) {
				$domain = \Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace::get_domain( $url_marketplace );
				$url    = $domain ? 'https://' . $domain : 'https://www.amazon.com';
			}

			// Append partner tag so affiliate revenue is attributed (C1 fix).
			$tag = MarketplaceBridge::get_partner_tag( $url_marketplace );
			if ( '' !== $tag ) {
				$url .= ( str_contains( $url, '?' ) ? '&' : '?' ) . 'tag=' . \rawurlencode( $tag );
			}

			return '<a class="afh-inline-link__anchor"'
				. ' href="' . \esc_url( $url ) . '"'
				. ' rel="' . \esc_attr( $rel_attr ) . '"'
				. ' target="_blank"'
				. ( ! empty( $asin ) ? ' data-afh-amazon-track="' . \esc_attr( $asin ) . '"' : '' )
				. '>' . \wp_kses_post( $anchor_text ) . '</a>';
		}

		$this->maybe_enqueue_inline_link_styles();

		$price_display = $this->get_price_display( $product );

		$template = $this->locate_template( 'inline-link' );

		ob_start();
		// phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- Template variables.
		include $template;
		return ob_get_clean() ?: '';
	}

	/**
	 * Set the PriceFreshnessGuard instance.
	 *
	 * When set, get_price_display() delegates to the guard as the single
	 * source of truth for freshness tier calculations and price formatting.
	 *
	 * @param PriceFreshnessGuard $guard Freshness guard instance.
	 * @return void
	 */
	public function set_freshness_guard( PriceFreshnessGuard $guard ): void {
		$this->freshness_guard = $guard;
	}

	/**
	 * Determine the price display information for a product.
	 *
	 * Delegates to PriceFreshnessGuard (single source of truth) when available,
	 * otherwise falls back to local calculation for backward compatibility.
	 *
	 * Returns an array with:
	 *   - 'price'          => formatted price string or null
	 *   - 'original_price' => formatted original price or null (for discount display)
	 *   - 'notice'         => optional staleness notice or null
	 *   - 'tier'           => 'fresh'|'stale'|'expired'|'manual'
	 *
	 * @param Product $product Product model.
	 * @return array{price: string|null, original_price: string|null, notice: string|null, tier: string}
	 */
	public function get_price_display( Product $product ): array {
		// Delegate to PriceFreshnessGuard when available (Phase 3+).
		if ( null !== $this->freshness_guard ) {
			return $this->freshness_guard->get_price_display( $product );
		}

		// Fallback: local calculation (pre-Phase 3 backward compatibility).
		$result = array(
			'price'          => null,
			'original_price' => null,
			'notice'         => null,
			'tier'           => 'manual',
		);

		// Manual / Zero-API products: show price only if user entered one (C2 fix).
		if ( $product->is_manual || $product->api_source === 'zero' ) {
			if ( null === $product->current_price || $product->current_price <= 0.0 ) {
				return $result;
			}
			// Manual product WITH a user-entered price — treat as fresh.
			$result['tier']  = 'fresh';
			$result['price'] = $this->format_price( $product->current_price, $product->currency );
			if ( $product->has_discount() ) {
				$result['original_price'] = $this->format_price( $product->original_price, $product->currency );
			}
			return $result;
		}

		// No price data at all.
		if ( $product->current_price <= 0.0 ) {
			return $result;
		}

		// Determine freshness tier.
		$tier = $this->calculate_tier( $product );
		$result['tier'] = $tier;

		// Expired prices are hidden (Amazon TOS: stale prices are misleading).
		if ( 'expired' === $tier ) {
			$result['notice'] = \__( 'Price unavailable — please check Amazon for current pricing.', 'frumbik-affiliate-hub' );
			return $result;
		}

		// Format prices.
		$result['price'] = $this->format_price( $product->current_price, $product->currency );

		if ( $product->has_discount() ) {
			$result['original_price'] = $this->format_price( $product->original_price, $product->currency );
		}

		// Stale notice.
		if ( 'stale' === $tier ) {
			$result['notice'] = \__( 'Price may be outdated. Check Amazon for the latest price.', 'frumbik-affiliate-hub' );
		}

		return $result;
	}

	/**
	 * Locate a template file, allowing theme override.
	 *
	 * Lookup order:
	 *   1. {child-theme}/affiliate-hub/amazon/{name}.php
	 *   2. {parent-theme}/affiliate-hub/amazon/{name}.php
	 *   3. {plugin}/includes/Modules/AmazonProducts/Rendering/Templates/{name}.php
	 *
	 * @param string $name Template name without extension (e.g. 'product-box').
	 * @return string Absolute file path to the template.
	 */
	public function locate_template( string $name ): string {
		$name       = \sanitize_file_name( $name );
		$theme_path = 'affiliate-hub/amazon/' . $name . '.php';

		// Check child theme, then parent theme.
		$located = \locate_template( $theme_path );

		if ( ! $located ) {
			$located = FRUMBIK_PATH . 'includes/Modules/AmazonProducts/Rendering/Templates/' . $name . '.php';
		}

		return $located;
	}

	/**
	 * Render the price history chart (2.5.0).
	 *
	 * @param Product $product Product model (may be a stub).
	 * @param array   $history Rows from DB::get_price_history() (oldest first).
	 * @param array   $options Display options (title override etc.).
	 * @return string Rendered HTML.
	 */
	public function render_price_history( Product $product, array $history, array $options = array() ): string {
		$this->maybe_enqueue_price_history_styles();

		$price_display = $this->get_price_display( $product );
		$template      = $this->locate_template( 'price-history' );

		if ( ! \file_exists( $template ) ) {
			return '';
		}

		\ob_start();
		include $template;
		return \ob_get_clean() ?: '';
	}

	/**
	 * Enqueue the price history stylesheet (once per request).
	 *
	 * @return void
	 */
	public function maybe_enqueue_price_history_styles(): void {
		if ( self::$price_history_styles_enqueued ) {
			return;
		}

		if ( ! \wp_style_is( 'afh-amazon-price-history', 'registered' ) ) {
			\wp_register_style(
				'afh-amazon-price-history',
				FRUMBIK_URL . 'assets/css/amazon-price-history.css',
				array(),
				FRUMBIK_VERSION
			);
		}

		\wp_enqueue_style( 'afh-amazon-price-history' );

		self::$price_history_styles_enqueued = true;
	}

	/**
	 * Enqueue the product box stylesheet (once per request).
	 *
	 * Registers the style if not already registered (handles both block
	 * and shortcode rendering paths), then enqueues it.
	 *
	 * @return void
	 */
	public function maybe_enqueue_styles(): void {
		if ( self::$styles_enqueued ) {
			return;
		}

		// Register if not already registered (blocks register early via enqueue_frontend_assets).
		if ( ! \wp_style_is( 'afh-amazon-product-box', 'registered' ) ) {
			\wp_register_style(
				'afh-amazon-product-box',
				FRUMBIK_URL . 'assets/css/amazon-product-box.css',
				array(),
				FRUMBIK_VERSION
			);
		}

		\wp_enqueue_style( 'afh-amazon-product-box' );

		self::$styles_enqueued = true;
	}

	/**
	 * Enqueue comparison table, bestseller, and product card stylesheet (once per request).
	 *
	 * Registers the style if not already registered (handles both block
	 * and shortcode rendering paths), then enqueues it.
	 *
	 * @return void
	 */
	public function maybe_enqueue_comparison_styles(): void {
		if ( self::$comparison_styles_enqueued ) {
			return;
		}

		// Ensure base product-box styles are loaded first.
		$this->maybe_enqueue_styles();

		// Register if not already registered (blocks register early via enqueue_frontend_assets).
		if ( ! \wp_style_is( 'afh-amazon-comparison', 'registered' ) ) {
			\wp_register_style(
				'afh-amazon-comparison',
				FRUMBIK_URL . 'assets/css/amazon-comparison.css',
				array( 'afh-amazon-product-box' ),
				FRUMBIK_VERSION
			);
		}

		\wp_enqueue_style( 'afh-amazon-comparison' );

		self::$comparison_styles_enqueued = true;
	}

	/**
	 * Enqueue inline link stylesheet (once per request).
	 *
	 * Depends on the base product-box styles for shared tooltip variables.
	 *
	 * @return void
	 */
	public function maybe_enqueue_inline_link_styles(): void {
		if ( self::$inline_link_styles_enqueued ) {
			return;
		}

		// Ensure base product-box styles are loaded first (shared variables/resets).
		$this->maybe_enqueue_styles();

		self::$inline_link_styles_enqueued = true;
	}

	/**
	 * Resolve the affiliate URL for a product, applying geo-targeting when active.
	 *
	 * C5 fix: When geo_marketplace is set (visitor from a different country) and
	 * differs from the product's stored marketplace, rebuild the URL to point to
	 * the visitor's local Amazon domain with the appropriate partner tag.
	 *
	 * When geo_marketplace is null (geo-targeting disabled) or matches the
	 * product's marketplace, returns the product's stored/built URL unchanged.
	 *
	 * @param Product     $product         Product model.
	 * @param string|null $geo_marketplace Geo-detected marketplace code, or null if geo disabled.
	 * @return string Affiliate URL for the visitor.
	 */
	public static function resolve_affiliate_url( Product $product, ?string $geo_marketplace ): string {
		$base_url = $product->affiliate_url ?: $product->build_affiliate_url();

		// No geo-targeting active — use the product's stored URL.
		if ( null === $geo_marketplace ) {
			return $base_url;
		}

		// Geo marketplace matches the product's stored marketplace — no rebuild needed.
		if ( $geo_marketplace === $product->marketplace ) {
			return $base_url;
		}

		// Rebuild the URL for the visitor's geo-detected marketplace.
		$geo_url = MarketplaceBridge::build_product_url( $product->asin, $geo_marketplace );

		// If the rebuild fails (invalid marketplace/ASIN), fall back to stored URL.
		return '' !== $geo_url ? $geo_url : $base_url;
	}

	/**
	 * Merge user-supplied options with settings defaults.
	 *
	 * @param array $options User options.
	 * @return array Merged options.
	 */
	private function merge_options( array $options ): array {
		$defaults = array(
			'layout'          => \get_option( Constants::OPTION_AMAZON_DEFAULT_TEMPLATE, 'horizontal' ),
			'cta_text'        => \get_option( Constants::OPTION_AMAZON_CTA_TEXT, \__( 'Check Price on Amazon', 'frumbik-affiliate-hub' ) ),
			'cta_color'       => \get_option( Constants::OPTION_AMAZON_CTA_COLOR, '#FF9900' ),
			'show_rating'     => (bool) \get_option( Constants::OPTION_AMAZON_SHOW_RATING, '1' ),
			'show_prime'      => (bool) \get_option( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE, '1' ),
			'show_disclaimer' => (bool) \get_option( Constants::OPTION_AMAZON_AUTO_DISCLAIMER, '1' ),
			'nofollow'        => (bool) \get_option( Constants::OPTION_AMAZON_NOFOLLOW, '1' ),
		);

		// Validate layout.
		$valid_layouts = array( 'horizontal', 'vertical', 'compact', 'mini', 'cards' );
		$merged        = \wp_parse_args( $options, $defaults );

		if ( ! in_array( $merged['layout'], $valid_layouts, true ) ) {
			$merged['layout'] = 'horizontal';
		}

		return $merged;
	}

	/**
	 * Calculate the price freshness tier for a product.
	 *
	 * @param Product $product Product model.
	 * @return string 'fresh'|'stale'|'expired'|'manual'
	 */
	private function calculate_tier( Product $product ): string {
		if ( $product->is_manual || $product->api_source === 'zero' ) {
			return 'manual';
		}

		if ( empty( $product->last_api_fetch ) ) {
			return 'expired';
		}

		$fetched_ts = strtotime( $product->last_api_fetch );
		if ( false === $fetched_ts ) {
			return 'expired';
		}

		$age_seconds = time() - $fetched_ts;

		if ( $age_seconds <= DAY_IN_SECONDS ) {
			return 'fresh';
		}

		if ( $age_seconds <= 2 * DAY_IN_SECONDS ) {
			return 'stale';
		}

		return 'expired';
	}

	/**
	 * Format a price with currency symbol.
	 *
	 * @param float  $amount   Price amount.
	 * @param string $currency Currency code (e.g. 'USD', 'EUR').
	 * @return string Formatted price string.
	 */
	private function format_price( float $amount, string $currency ): string {
		$symbols = array(
			'USD' => '$',
			'GBP' => "\xC2\xA3",     // £
			'EUR' => "\xE2\x82\xAC", // €
			'CAD' => 'CA$',
			'JPY' => "\xC2\xA5",     // ¥
			'INR' => "\xE2\x82\xB9", // ₹
			'AUD' => 'A$',
			'BRL' => 'R$',
			'MXN' => 'MX$',
			'SGD' => 'S$',
			'SAR' => 'SAR',
			'AED' => 'AED',
			'SEK' => 'kr',
			'PLN' => "z\xC5\x82",    // zł
			'TRY' => "\xE2\x82\xBA", // ₺
			'EGP' => 'E£',
			'ZAR' => 'R',
		);

		$symbol   = $symbols[ $currency ] ?? $currency . ' ';
		$decimals = ( 'JPY' === $currency ) ? 0 : 2;

		// Currencies that use comma as decimal separator.
		$comma_decimal_currencies = array( 'EUR', 'BRL', 'PLN', 'SEK', 'TRY' );
		$dec_sep   = in_array( $currency, $comma_decimal_currencies, true ) ? ',' : '.';
		$thousands = in_array( $currency, $comma_decimal_currencies, true ) ? '.' : ',';

		// Currencies that place the symbol after the amount.
		$suffix_currencies = array( 'SEK', 'PLN' );

		if ( in_array( $currency, $suffix_currencies, true ) ) {
			return number_format( $amount, $decimals, $dec_sep, $thousands ) . ' ' . $symbol;
		}

		return $symbol . number_format( $amount, $decimals, $dec_sep, $thousands );
	}
}
