<?php
/**
 * Amazon Products Module
 *
 * Main module class for the Amazon Product Integration feature.
 * Handles initialization, AJAX handlers, shortcode registration, and asset enqueuing.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\ModuleInterface;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Cache\ProductCache;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Cache\BackgroundRefresher;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Shortcodes\ProductShortcode;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Shortcodes\ComparisonShortcode;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Shortcodes\BestsellerShortcode;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Shortcodes\InlineLinkShortcode;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Shortcodes\PriceHistoryShortcode;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Admin\ProductSearchModal;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Admin\ComparisonBuilder;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Admin\ComplianceAuditPage;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Blocks\BlockRegistrar;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance\PriceFreshnessGuard;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance\DisclaimerManager;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance\LinkTransparency;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance\TosComplianceEngine;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiClientFactory;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\RateLimiter;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Geo\MarketplaceBridge;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Analytics\ClickTracker;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Admin\AmazonAnalytics;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Admin\ProductList;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Admin\ProductEditor;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Admin\BulkImport;

class AmazonProducts implements ModuleInterface {

	/**
	 * Cron hook names.
	 */
	const CRON_BACKGROUND_REFRESH = 'frumbik_amazon_background_refresh';
	const CRON_COMPLIANCE_AUDIT   = 'frumbik_amazon_compliance_audit';
	const CRON_DATA_CLEANUP       = 'frumbik_amazon_data_cleanup';

	/**
	 * Product shortcode instance.
	 *
	 * @var ProductShortcode|null
	 */
	private ?ProductShortcode $product_shortcode = null;

	/**
	 * Comparison shortcode instance.
	 *
	 * @var ComparisonShortcode|null
	 */
	private ?ComparisonShortcode $comparison_shortcode = null;

	/**
	 * Bestseller shortcode instance.
	 *
	 * @var BestsellerShortcode|null
	 */
	private ?BestsellerShortcode $bestseller_shortcode = null;

	/**
	 * Inline link shortcode instance.
	 *
	 * @var InlineLinkShortcode|null
	 */
	private ?InlineLinkShortcode $inline_link_shortcode = null;

	/**
	 * Price history chart shortcode (2.5.0).
	 *
	 * @var PriceHistoryShortcode|null
	 */
	private ?PriceHistoryShortcode $price_history_shortcode = null;

	/**
	 * Comparison builder admin page instance.
	 *
	 * @var ComparisonBuilder|null
	 */
	private ?ComparisonBuilder $comparison_builder = null;

	/**
	 * Product search modal (AJAX) instance.
	 *
	 * @var ProductSearchModal|null
	 */
	private ?ProductSearchModal $search_modal = null;

	/**
	 * Compliance audit admin page instance.
	 *
	 * @var ComplianceAuditPage|null
	 */
	private ?ComplianceAuditPage $compliance_page = null;

	/**
	 * TOS Compliance Engine (orchestrates all compliance sub-components).
	 *
	 * @var TosComplianceEngine|null
	 */
	private ?TosComplianceEngine $compliance_engine = null;

	/**
	 * Block registrar for Gutenberg integration.
	 *
	 * @var BlockRegistrar|null
	 */
	private ?BlockRegistrar $block_registrar = null;

	/**
	 * Background product refresher.
	 *
	 * @var BackgroundRefresher|null
	 */
	private ?BackgroundRefresher $background_refresher = null;

	/**
	 * Marketplace bridge for geo-targeted marketplace resolution.
	 *
	 * @var MarketplaceBridge|null
	 */
	private ?MarketplaceBridge $marketplace_bridge = null;

	/**
	 * Amazon product click tracker.
	 *
	 * @var ClickTracker|null
	 */
	private ?ClickTracker $click_tracker = null;

	/**
	 * Amazon analytics dashboard widget.
	 *
	 * @var AmazonAnalytics|null
	 */
	private ?AmazonAnalytics $amazon_analytics = null;

	/**
	 * Product list admin page instance.
	 *
	 * @var ProductList|null
	 */
	private ?ProductList $product_list = null;

	/**
	 * Product editor admin page instance.
	 *
	 * @var ProductEditor|null
	 */
	private ?ProductEditor $product_editor = null;

	/**
	 * Bulk ASIN import admin page instance.
	 *
	 * @var BulkImport|null
	 */
	private ?BulkImport $bulk_import = null;

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Intentionally empty — hooks registered in init() after is_enabled() check.
	}

	/**
	 * Initialize the module.
	 *
	 * Called by ModuleManager after all modules are instantiated.
	 * Wires up all Phase 1-5 components: cache, rendering, shortcodes,
	 * compliance engine, background refresher, admin pages, geo-targeting
	 * (MarketplaceBridge), click tracking, and analytics dashboard.
	 */
	public function init() {
		// Register the custom 15-minute cron schedule unconditionally — even when
		// the module is disabled. An orphaned 'frumbik_amazon_background_refresh'
		// event (left over from a previous version, or a brief enable/disable
		// cycle) would otherwise make WP-Cron log "invalid_schedule: Event schedule
		// does not exist" when it tries to reschedule it, because the schedule was
		// only defined while the module was enabled. The callback is idempotent and
		// the same static callable WP de-duplicates against BackgroundRefresher::init().
		\add_filter( 'cron_schedules', array( BackgroundRefresher::class, 'register_schedule' ) );

		if ( ! $this->is_enabled() ) {
			// Clean up any orphaned cron events from when the module was active.
			\wp_clear_scheduled_hook( self::CRON_BACKGROUND_REFRESH );
			\wp_clear_scheduled_hook( self::CRON_COMPLIANCE_AUDIT );
			\wp_clear_scheduled_hook( self::CRON_DATA_CLEANUP );
			return;
		}

		// Ensure DB schema is up to date (version-stamped, runs DDL only on first call per version).
		DB::ensure_schema();

		// --- Phase 3: Price Freshness Guard (single source of truth for price display) ---
		$freshness_guard = new PriceFreshnessGuard();

		// --- Phase 1: Shared dependencies ---
		$cache    = new ProductCache();
		$renderer = new ProductRenderer();

		// Wire PriceFreshnessGuard into ProductRenderer so all price display
		// decisions go through the guard as the single source of truth.
		$renderer->set_freshness_guard( $freshness_guard );

		// --- Phase 5: Geo-targeting via MarketplaceBridge ---
		// MarketplaceBridge is always created; it gracefully degrades when the
		// GeoLocation module is not enabled (falls back to settings default).
		$this->marketplace_bridge = new MarketplaceBridge();

		// C8: Preload display options once from wp_options to avoid repeated get_option() calls per shortcode render.
		$display_options = array(
			'layout'      => \get_option( Constants::OPTION_AMAZON_DEFAULT_TEMPLATE, 'horizontal' ),
			'show_rating' => \get_option( Constants::OPTION_AMAZON_SHOW_RATING, '1' ),
			'show_prime'  => \get_option( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE, '1' ),
			'cta_text'    => \get_option( Constants::OPTION_AMAZON_CTA_TEXT, 'Check Price on Amazon' ),
			'cta_color'   => \get_option( Constants::OPTION_AMAZON_CTA_COLOR, '#FF9900' ),
		);

		// --- Phase 1: Shortcodes (with optional geo integration) ---
		$this->product_shortcode = new ProductShortcode( $cache, $renderer );
		$this->product_shortcode->set_marketplace_bridge( $this->marketplace_bridge );
		$this->product_shortcode->set_default_options( $display_options );
		$this->product_shortcode->register();

		// --- Phase 2: Additional shortcodes (with optional geo integration) ---
		$this->comparison_shortcode = new ComparisonShortcode( $cache, $renderer );
		$this->comparison_shortcode->set_marketplace_bridge( $this->marketplace_bridge );
		$this->comparison_shortcode->register();

		$this->bestseller_shortcode = new BestsellerShortcode( $cache, $renderer );
		$this->bestseller_shortcode->set_marketplace_bridge( $this->marketplace_bridge );
		$this->bestseller_shortcode->register();

		// --- Phase 2: Inline Link shortcode (with optional geo integration) ---
		$this->inline_link_shortcode = new InlineLinkShortcode( $cache, $renderer );
		$this->inline_link_shortcode->set_marketplace_bridge( $this->marketplace_bridge );
		$this->inline_link_shortcode->set_default_options( $display_options );
		$this->inline_link_shortcode->register();

		// --- 2.5.0: Price history chart shortcode ---
		$this->price_history_shortcode = new PriceHistoryShortcode( $cache, $renderer );
		$this->price_history_shortcode->set_marketplace_bridge( $this->marketplace_bridge );
		$this->price_history_shortcode->register();

		// --- 2.5.0: Admin price-drop alerts (listens on the refresh cron's
		// frumbik_amazon_price_changed action) ---
		PriceAlerts::init();

		// --- Phase 4: Gutenberg Blocks ---
		// Must be initialized AFTER shortcodes so render callbacks can delegate
		// to the existing shortcode render methods.
		$this->block_registrar = new BlockRegistrar(
			$this->product_shortcode,
			$this->comparison_shortcode,
			$this->bestseller_shortcode,
			$this->inline_link_shortcode,
			$cache,
			$renderer
		);
		$this->block_registrar->init();

		// --- Phase 5: Click Tracker ---
		// Tracks Amazon product link clicks via AJAX/sendBeacon.
		// Works independently of geo — tracking operates without geo data.
		$this->click_tracker = new ClickTracker();
		$this->click_tracker->init();

		// --- Phase 5: Amazon Analytics Dashboard Widget ---
		if ( \is_admin() ) {
			$this->amazon_analytics = new AmazonAnalytics();
			$this->amazon_analytics->init();
		}

		// --- Phase 3: TOS Compliance Engine ---
		// Orchestrates freshness, disclaimer, and link transparency sub-components.
		$disclaimer   = new DisclaimerManager();
		$transparency = new LinkTransparency();

		$this->compliance_engine = new TosComplianceEngine(
			$freshness_guard,
			$disclaimer,
			$transparency
		);
		$this->compliance_engine->init();

		// --- Phase 3: Background Refresher ---
		// WP-Cron based refresh of stale product prices (every 15 minutes).
		$api_factory   = new ApiClientFactory();
		$rate_limiter  = new RateLimiter( 1.0 );

		$this->background_refresher = new BackgroundRefresher(
			$api_factory,
			$cache,
			$rate_limiter
		);
		$this->background_refresher->init();
		$this->background_refresher->schedule();

		// --- Phase 2: Admin pages ---
		if ( \is_admin() ) {
			// ProductEditor: handles save and fetch-from-API POST actions.
			$this->product_editor = new ProductEditor();
			$this->product_editor->register();

			// ProductList: hooks into 'frumbik_render_amazon_products_page' action.
			// Dispatches to ProductEditor::render() for the edit view.
			$this->product_list = new ProductList();
			$this->product_list->set_editor( $this->product_editor );
			$this->product_list->register();

			$this->comparison_builder = new ComparisonBuilder();
			$this->comparison_builder->register();

			// --- Phase 3: Compliance Audit admin page ---
			$this->compliance_page = new ComplianceAuditPage();
			$this->compliance_page->register();

			// Bulk ASIN Import admin page.
			$this->bulk_import = new BulkImport();
			$this->bulk_import->register();
		}

		// Register AJAX handlers for editor product search/save.
		$this->search_modal = new ProductSearchModal();
		$this->search_modal->register();

		// PA-API 5.0 deprecation notice (deadline: 2026-04-30). Covers both the
		// explicit 'paapi5' mode and 'auto' when it effectively resolves to
		// PA-API (Creators credentials absent, PA-API credentials present).
		if ( \is_admin() ) {
			$api_mode      = \get_option( Constants::OPTION_AMAZON_API_MODE, 'zero' );
			$uses_paapi    = ( 'paapi5' === $api_mode );
			if ( ! $uses_paapi && 'auto' === $api_mode && class_exists( '\Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiClientFactory' ) ) {
				$uses_paapi = ( 'paapi5' === \Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiClientFactory::detect_mode() );
			}
			if ( $uses_paapi ) {
				\add_action( 'admin_notices', array( $this, 'render_paapi_deprecation_notice' ) );
				\add_action( 'wp_ajax_frumbik_dismiss_paapi_deprecation', array( $this, 'ajax_dismiss_paapi_deprecation' ) );
			}
		}

		// Setup guidance when no product has data yet and no automatic
		// fetch path can fill any (Zero-API mode / missing credentials).
		if ( \is_admin() ) {
			\add_action( 'admin_notices', array( $this, 'render_zero_products_notice' ) );
			\add_action( 'wp_ajax_frumbik_dismiss_zero_products_notice', array( $this, 'ajax_dismiss_zero_products_notice' ) );
		}

		// AJAX: test API connection (settings page).
		\add_action( 'wp_ajax_frumbik_amazon_test_connection', array( $this, 'ajax_test_connection' ) );

		// Enqueue front-end assets.
		\add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_frontend_assets' ) );

		// Enqueue admin assets on relevant pages.
		\add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
	}

	/**
	 * Get module information.
	 *
	 * @return array
	 */
	public function get_info(): array {
		return array(
			'name'        => \__( 'Amazon Products', 'frumbik-affiliate-hub' ),
			'slug'        => 'amazon-products',
			'description' => \__( 'Display Amazon product boxes, comparison tables, and bestseller lists with auto-refresh pricing.', 'frumbik-affiliate-hub' ),
			'version'     => '1.0.0',
			'author'      => 'Frumbik',
			'requires'    => array(),
		);
	}

	/**
	 * Check if this module is enabled.
	 *
	 * Disabled by default — user must opt-in via settings.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return '1' === \get_option( Constants::OPTION_AMAZON_PRODUCTS_ENABLED, '0' );
	}

	/**
	 * Get the MarketplaceBridge instance for geo-aware marketplace resolution.
	 *
	 * Returns null if the module has not been initialized yet (init() not called).
	 *
	 * @return MarketplaceBridge|null
	 */
	public function get_marketplace_bridge(): ?MarketplaceBridge {
		return $this->marketplace_bridge;
	}

	/**
	 * Render a dismissible admin notice warning about PA-API 5.0 deprecation.
	 *
	 * Shown only when api_mode is 'paapi5' and the current user has not dismissed it.
	 *
	 * @return void
	 */
	public function render_paapi_deprecation_notice(): void {
		$user_id = \get_current_user_id();

		if ( \get_user_meta( $user_id, 'afh_paapi_deprecation_dismissed', true ) ) {
			return;
		}

		$settings_url = \admin_url( 'admin.php?page=frumbik-unified-settings&tab=amazon' );
		$dismiss_url  = \wp_nonce_url(
			\add_query_arg( 'afh_dismiss_paapi_notice', '1' ),
			'afh_dismiss_paapi_deprecation',
			'_afh_nonce'
		);

		// Handle dismissal via GET (fallback for non-JS).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked below.
		if ( isset( $_GET['afh_dismiss_paapi_notice'] ) ) {
			if ( \check_admin_referer( 'afh_dismiss_paapi_deprecation', '_afh_nonce' ) ) {
				\update_user_meta( $user_id, 'afh_paapi_deprecation_dismissed', '1' );
				return;
			}
		}

		printf(
			'<div class="notice notice-warning is-dismissible" id="afh-paapi-deprecation-notice">'
			. '<p><strong>%s</strong> %s <a href="%s">%s</a></p>'
			. '</div>',
			\esc_html__( 'Affiliate Hub:', 'frumbik-affiliate-hub' ),
			\esc_html__( 'Amazon PA-API 5.0 will be deprecated on April 30, 2026. Please migrate to the Amazon Creators API.', 'frumbik-affiliate-hub' ),
			\esc_url( $settings_url ),
			\esc_html__( 'Configure in Settings &rarr;', 'frumbik-affiliate-hub' )
		);

		// AJAX-powered permanent dismiss when the native WP "X" button is clicked.
		?>
		<script>
		(function(){
			var notice = document.getElementById('afh-paapi-deprecation-notice');
			if ( ! notice ) return;
			notice.addEventListener('click', function(e){
				if ( ! e.target.classList.contains('notice-dismiss') ) return;
				var xhr = new XMLHttpRequest();
				xhr.open('POST', '<?php echo \esc_js( \admin_url( 'admin-ajax.php' ) ); ?>', true);
				xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
				xhr.send('action=frumbik_dismiss_paapi_deprecation&nonce=<?php echo \esc_js( \wp_create_nonce( 'afh_dismiss_paapi_deprecation' ) ); ?>');
			});
		})();
		</script>
		<?php
	}

	/**
	 * AJAX handler: permanently dismiss the PA-API deprecation notice for the current user.
	 *
	 * @return void
	 */
	public function ajax_dismiss_paapi_deprecation(): void {
		\check_ajax_referer( 'afh_dismiss_paapi_deprecation', 'nonce' );

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		\update_user_meta( \get_current_user_id(), 'afh_paapi_deprecation_dismissed', '1' );
		\wp_send_json_success();
	}

	/**
	 * Render a dismissible notice when Amazon Products is enabled but no
	 * product has data yet and no automatic fetch path can fill any
	 * (Zero-API mode, or an API mode without working credentials).
	 *
	 * Shown only on the plugin's own admin pages, so the COUNT query
	 * never runs elsewhere.
	 *
	 * @return void
	 */
	public function render_zero_products_notice(): void {
		// Plugin pages only.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing.
		$page = isset( $_GET['page'] ) ? \sanitize_text_field( \wp_unslash( $_GET['page'] ) ) : '';
		if ( 0 !== \strpos( $page, 'frumbik' ) ) {
			return;
		}

		if ( ! \current_user_can( 'manage_options' ) ) {
			return;
		}

		$user_id = \get_current_user_id();

		if ( \get_user_meta( $user_id, 'afh_zero_products_notice_dismissed', true ) ) {
			return;
		}

		// Handle dismissal via GET (fallback for non-JS).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce checked below.
		if ( isset( $_GET['afh_dismiss_zero_products_notice'] ) ) {
			if ( \check_admin_referer( 'afh_dismiss_zero_products_notice', '_afh_nonce' ) ) {
				\update_user_meta( $user_id, 'afh_zero_products_notice_dismissed', '1' );
				return;
			}
		}

		// Only when no automatic fetch path exists: mode is 'zero', or a
		// real mode is selected but its credentials are missing/invalid.
		if ( 'zero' !== \get_option( Constants::OPTION_AMAZON_API_MODE, 'zero' ) && 'zero' !== ApiClientFactory::detect_mode() ) {
			return;
		}

		// Only when not a single product has data — stubs don't count,
		// they render as the generic fallback box on the frontend.
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Single COUNT, plugin admin pages only.
		$non_stubs = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE is_active = 1 AND NOT ( title = asin AND last_api_fetch IS NULL )',
				$table
			)
		);

		if ( $non_stubs > 0 ) {
			return;
		}

		printf(
			'<div class="notice notice-info is-dismissible" id="afh-zero-products-notice">'
			. '<p><strong>%s</strong> %s</p>'
			. '<p><a href="%s">%s</a> &nbsp;|&nbsp; <a href="%s">%s</a></p>'
			. '</div>',
			\esc_html__( 'Affiliate Hub:', 'frumbik-affiliate-hub' ),
			\esc_html__( 'Amazon Products is enabled, but no product has data yet — product boxes on your site show a generic fallback. Connect the Amazon API so products fill automatically, or add product data manually.', 'frumbik-affiliate-hub' ),
			\esc_url( \admin_url( 'admin.php?page=frumbik-unified-settings&tab=amazon' ) ),
			\esc_html__( 'Connect Amazon API (Settings)', 'frumbik-affiliate-hub' ),
			\esc_url( \admin_url( 'admin.php?page=frumbik-amazon-bulk-import' ) ),
			\esc_html__( 'Add products via Bulk Import', 'frumbik-affiliate-hub' )
		);

		// AJAX-powered permanent dismiss when the native WP "X" button is clicked.
		?>
		<script>
		(function(){
			var notice = document.getElementById('afh-zero-products-notice');
			if ( ! notice ) return;
			notice.addEventListener('click', function(e){
				if ( ! e.target.classList.contains('notice-dismiss') ) return;
				var xhr = new XMLHttpRequest();
				xhr.open('POST', '<?php echo \esc_js( \admin_url( 'admin-ajax.php' ) ); ?>', true);
				xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
				xhr.send('action=frumbik_dismiss_zero_products_notice&nonce=<?php echo \esc_js( \wp_create_nonce( 'afh_dismiss_zero_products_notice' ) ); ?>');
			});
		})();
		</script>
		<?php
	}

	/**
	 * AJAX handler: permanently dismiss the zero-products setup notice for the current user.
	 *
	 * @return void
	 */
	public function ajax_dismiss_zero_products_notice(): void {
		\check_ajax_referer( 'afh_dismiss_zero_products_notice', 'nonce' );

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error( array( 'message' => 'Permission denied.' ), 403 );
		}

		\update_user_meta( \get_current_user_id(), 'afh_zero_products_notice_dismissed', '1' );
		\wp_send_json_success();
	}

	/**
	 * AJAX handler: test API connection.
	 */
	public function ajax_test_connection() {
		\check_ajax_referer( 'frumbik_amazon_nonce', 'nonce' );

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ),
				403
			);
		}

		$client = Api\ApiClientFactory::create();

		if ( null === $client ) {
			\wp_send_json_error(
				array(
					'message' => \__( 'No API credentials configured. Please enter your Amazon API credentials.', 'frumbik-affiliate-hub' ),
					'mode'    => Api\ApiClientFactory::detect_mode(),
				)
			);
		}

		$result = $client->test_connection();

		if ( $result['success'] ) {
			\wp_send_json_success( $result );
		} else {
			\wp_send_json_error( $result );
		}
	}

	/**
	 * Register and enqueue front-end CSS/JS assets.
	 *
	 * Registers stylesheets early so Gutenberg blocks can declare them as
	 * dependencies via the 'style' property in register_block_type().
	 * Actual enqueuing for shortcode-only pages is handled by
	 * ProductRenderer::maybe_enqueue_styles() at render time.
	 */
	public function enqueue_frontend_assets() {
		// Register (not enqueue) CSS so blocks can declare these as style dependencies.
		// ProductRenderer::maybe_enqueue_styles() will enqueue them at render time
		// for shortcode usage; blocks auto-enqueue via the 'style' block property.
		if ( ! \wp_style_is( 'afh-amazon-product-box', 'registered' ) ) {
			\wp_register_style(
				'afh-amazon-product-box',
				FRUMBIK_URL . 'assets/css/amazon-product-box.css',
				array(),
				FRUMBIK_VERSION
			);
		}

		if ( ! \wp_style_is( 'afh-amazon-comparison', 'registered' ) ) {
			\wp_register_style(
				'afh-amazon-comparison',
				FRUMBIK_URL . 'assets/css/amazon-comparison.css',
				array( 'afh-amazon-product-box' ),
				FRUMBIK_VERSION
			);
		}

		if ( ! \wp_style_is( 'afh-amazon-price-history', 'registered' ) ) {
			\wp_register_style(
				'afh-amazon-price-history',
				FRUMBIK_URL . 'assets/css/amazon-price-history.css',
				array(),
				FRUMBIK_VERSION
			);
		}
	}

	/**
	 * Enqueue admin assets on Amazon-related admin pages.
	 *
	 * @param string $hook_suffix The current admin page hook suffix.
	 */
	public function enqueue_admin_assets( $hook_suffix ) {
		// Only load on post editor pages and settings pages.
		$editor_pages  = array( 'post.php', 'post-new.php' );
		$settings_hook = 'affiliate-hub_page_frumbik-settings';

		if ( ! \in_array( $hook_suffix, $editor_pages, true ) && $hook_suffix !== $settings_hook ) {
			return;
		}

		// Inject AJAX data for product search modal as inline script.
		$afh_amazon_data = array(
			'ajaxUrl'            => \admin_url( 'admin-ajax.php' ),
			'nonce'              => \wp_create_nonce( 'frumbik_amazon_nonce' ),
			'defaultMarketplace' => \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' ),
			'i18n'               => array(
				'searchPlaceholder' => \__( 'Search Amazon products...', 'frumbik-affiliate-hub' ),
				'noResults'         => \__( 'No products found.', 'frumbik-affiliate-hub' ),
				'loading'           => \__( 'Searching...', 'frumbik-affiliate-hub' ),
				'insertShortcode'   => \__( 'Insert Shortcode', 'frumbik-affiliate-hub' ),
				'manualEntry'       => \__( 'Add Product Manually', 'frumbik-affiliate-hub' ),
			),
		);

		\wp_add_inline_script(
			'jquery-core',
			'var afhAmazon = ' . \wp_json_encode( $afh_amazon_data ) . ';',
			'before'
		);
	}
}
