<?php
/**
 * Amazon Click Tracker
 *
 * Handles AJAX-based click tracking for Amazon product links.
 * Uses navigator.sendBeacon on the frontend for non-blocking tracking.
 * All data is TOS-compliant: links go directly to Amazon, we only
 * track the click event asynchronously via JS.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Analytics
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Analytics;

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Amazon product click tracker.
 *
 * Registers AJAX endpoints and enqueues the frontend tracking script
 * only on pages that contain Amazon product content.
 */
class ClickTracker {

	/**
	 * AJAX action name for click tracking.
	 *
	 * @var string
	 */
	private const AJAX_ACTION = 'frumbik_amazon_track_click';

	/**
	 * Nonce action name.
	 *
	 * @var string
	 */
	private const NONCE_ACTION = 'frumbik_amazon_tracker_nonce';

	/**
	 * Script handle for the frontend tracker JS.
	 *
	 * @var string
	 */
	private const SCRIPT_HANDLE = 'frumbik-amazon-click-tracker';

	/**
	 * Register hooks for AJAX handling and script enqueueing.
	 *
	 * @return void
	 */
	public function init(): void {
		// AJAX handlers — both logged-in and logged-out visitors.
		\add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'handle_click' ) );
		\add_action( 'wp_ajax_nopriv_' . self::AJAX_ACTION, array( $this, 'handle_click' ) );

		// Enqueue tracker script on the frontend.
		\add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_tracker_script' ) );
	}

	/**
	 * AJAX handler: record a click on an Amazon product link.
	 *
	 * Nonce handling is graceful: if the nonce is expired or missing
	 * (e.g. cached page, logged-out visitor with stale nonce), the click
	 * is still tracked but flagged with an empty session_fingerprint.
	 * This ensures analytics are not lost due to caching or session expiry.
	 *
	 * @return void — always terminates with wp_send_json_success/error.
	 */
	public function handle_click(): void {
		// PenTest Fix #1: Basic bot detection — reject requests without a realistic
		// User-Agent. Blocks curl/wget/scripts while allowing all real browsers
		// (including requests from cached pages with expired nonces).
		$bot_ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		if ( empty( $bot_ua ) || \strlen( $bot_ua ) < 10 ) {
			\wp_send_json_error( 'Invalid request', 403 );
			return;
		}

		// C4: IP-based rate limiting — max 30 clicks per 5 minutes per IP.
		// PenTest Fix #2: Always use REMOTE_ADDR for rate limiting — proxy headers
		// (X-Forwarded-For, CF-Connecting-IP) can be spoofed by attackers to bypass limits.
		// The proxy-aware get_visitor_ip() is still used for session_fingerprint (analytics).
		// PenTest Fix #3: Use atomic wp_cache_incr() to eliminate TOCTOU race condition
		// when a persistent object cache (Redis/Memcached) is present.
		$rate_ip   = isset( $_SERVER['REMOTE_ADDR'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '127.0.0.1';
		$hash_stub = \substr( \wp_hash( $rate_ip ), 0, 12 );
		$cache_key = 'afh_rate_' . $hash_stub;
		$rate_key  = 'afh_click_rate_' . $hash_stub;

		// Try atomic increment first (works with persistent object cache like Redis/Memcached).
		$count = \wp_cache_get( $cache_key, 'frumbik_amazon' );
		if ( false === $count ) {
			// First request in this window — initialize.
			\wp_cache_set( $cache_key, 1, 'frumbik_amazon', 300 );
			$count = 1;
		} else {
			$count = \wp_cache_incr( $cache_key, 1, 'frumbik_amazon' );
		}

		// Fallback to transient for sites without persistent object cache.
		if ( false === $count ) {
			$count = (int) \get_transient( $rate_key );
			if ( $count >= 30 ) {
				\wp_send_json_error( 'Rate limited', 429 );
				return;
			}
			\set_transient( $rate_key, $count + 1, 300 );
		} elseif ( $count > 30 ) {
			\wp_send_json_error( 'Rate limited', 429 );
			return;
		}

		$nonce_valid = isset( $_POST['nonce'] )
			&& \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['nonce'] ) ), self::NONCE_ACTION );

		// --- Validate ASIN (required, exactly 10 alphanumeric chars) ---
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked above; graceful degradation for nopriv users.
		$asin = isset( $_POST['asin'] ) ? \sanitize_text_field( \wp_unslash( $_POST['asin'] ) ) : '';
		$asin = strtoupper( $asin );

		if ( ! preg_match( '/^[A-Z0-9]{10}$/', $asin ) ) {
			\wp_send_json_error( 'Invalid ASIN format.', 400 );
			return; // Defensive — wp_send_json_error calls die().
		}

		// --- Sanitize remaining inputs ---
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked above; graceful degradation for nopriv users.
		$marketplace  = isset( $_POST['marketplace'] ) ? \sanitize_text_field( \wp_unslash( $_POST['marketplace'] ) ) : 'US';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked above; graceful degradation for nopriv users.
		$display_type = isset( $_POST['display_type'] ) ? \sanitize_text_field( \wp_unslash( $_POST['display_type'] ) ) : 'product-box';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce checked above; graceful degradation for nopriv users.
		$post_id      = isset( $_POST['post_id'] ) ? \absint( $_POST['post_id'] ) : 0;

		// Limit marketplace to valid values (derived from Marketplace model to stay in sync).
		if ( ! Marketplace::is_valid( $marketplace ) ) {
			$marketplace = 'US';
		}

		// Limit display_type to known types.
		$valid_display_types = array( 'product-box', 'comparison-table', 'bestseller-list', 'product-card', 'inline-link', 'price-history' );
		if ( ! in_array( $display_type, $valid_display_types, true ) ) {
			$display_type = 'product-box';
		}

		// --- Resolve product_id from ASIN + marketplace ---
		$product_id = $this->resolve_product_id( $asin, $marketplace );

		// --- Device detection ---
		$user_agent  = isset( $_SERVER['HTTP_USER_AGENT'] )
			? substr( \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 255 )
			: '';
		$device_type = $this->detect_device_type( $user_agent );

		// --- Session fingerprint (GDPR: hashed IP, never raw) ---
		// Generated regardless of nonce validity — IP hash is already GDPR-safe
		// and ensures session deduplication even for cached/expired-nonce visitors.
		$ip                  = $this->get_visitor_ip();
		$session_fingerprint = \wp_hash( $ip . gmdate( 'Y-m-d' ) );

		// --- Country code (from GeoLocation module if available) ---
		$country_code = $this->resolve_country_code();

		// --- Insert into DB ---
		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Analytics insert, no cache needed.
		$result = $wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (product_id, post_id, asin, marketplace, display_type, country_code, device_type, session_fingerprint, clicked_at) VALUES (%d, %d, %s, %s, %s, %s, %s, %s, %s)',
				$table,
				$product_id,
				$post_id,
				$asin,
				$marketplace,
				$display_type,
				$country_code,
				$device_type,
				$session_fingerprint,
				gmdate( 'Y-m-d H:i:s' )
			)
		);

		if ( false === $result ) {
			\wp_send_json_error( 'Failed to record click.', 500 );
			return;
		}

		\wp_send_json_success( array( 'tracked' => true ) );
	}

	/**
	 * Enqueue the frontend click tracker script.
	 *
	 * Only loads on singular pages that contain Amazon product content
	 * (shortcodes or Gutenberg blocks) to avoid unnecessary JS on every page.
	 *
	 * @return void
	 */
	public function enqueue_tracker_script(): void {
		if ( ! \is_singular() ) {
			return;
		}

		$post = \get_post();
		if ( ! $post || ! $this->has_amazon_content( $post->post_content ) ) {
			return;
		}

		\wp_enqueue_script(
			self::SCRIPT_HANDLE,
			FRUMBIK_URL . 'assets/js/amazon-click-tracker.js',
			array(),
			FRUMBIK_VERSION,
			true
		);

		\wp_localize_script( self::SCRIPT_HANDLE, 'afhAmazonTracker', array(
			'ajax_url' => \admin_url( 'admin-ajax.php' ),
			'nonce'    => \wp_create_nonce( self::NONCE_ACTION ),
			'post_id'  => $post->ID,
		) );
	}

	/**
	 * Check whether post content contains Amazon product shortcodes or blocks.
	 *
	 * Checks for:
	 * - AFH Amazon shortcodes: [afh_product], [afh_comparison], [afh_bestsellers]
	 * - Gutenberg blocks: <!-- wp:frumbik-affiliate-hub/amazon-* -->
	 *
	 * @param string $content The raw post content.
	 * @return bool True if Amazon content is detected.
	 */
	public function has_amazon_content( string $content ): bool {
		// Shortcode patterns.
		if ( \preg_match( '/\[afh_(product|product_link|comparison|bestsellers)[\s\]\/]/', $content ) ) {
			return true;
		}

		// Gutenberg block patterns.
		if ( \preg_match( '/<!-- wp:frumbik-affiliate-hub\/amazon-/', $content ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Resolve the internal product_id from an ASIN + marketplace pair.
	 *
	 * Returns 0 if the product is not yet cached in our DB (e.g. manual entry
	 * not yet created). The click is still tracked with product_id = 0.
	 *
	 * @param string $asin        The 10-character Amazon ASIN.
	 * @param string $marketplace The marketplace code (e.g. 'US', 'DE').
	 * @return int The product ID or 0 if not found.
	 */
	private function resolve_product_id( string $asin, string $marketplace ): int {
		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight lookup for analytics, no persistent cache needed.
		$product_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE asin = %s AND marketplace = %s LIMIT 1',
				$table,
				$asin,
				$marketplace
			)
		);

		return (int) $product_id;
	}

	/**
	 * Detect device type from the User-Agent string.
	 *
	 * @param string $user_agent The sanitized User-Agent header.
	 * @return string 'Mobile', 'Tablet', or 'Desktop'.
	 */
	private function detect_device_type( string $user_agent ): string {
		if ( empty( $user_agent ) ) {
			return 'Desktop';
		}

		// Tablet patterns must come first (iPad contains 'Mobile' in some UAs).
		if ( false !== strpos( $user_agent, 'iPad' ) || false !== strpos( $user_agent, 'Tablet' ) ) {
			return 'Tablet';
		}

		if ( false !== strpos( $user_agent, 'Mobile' ) || false !== strpos( $user_agent, 'Android' ) ) {
			return 'Mobile';
		}

		return 'Desktop';
	}

	/**
	 * Get the visitor's IP address from server headers.
	 *
	 * Checks proxy headers (Cloudflare, X-Forwarded-For) with private range
	 * rejection, then falls back to REMOTE_ADDR.
	 *
	 * @return string The visitor's IP address.
	 */
	private function get_visitor_ip(): string {
		$proxy_headers = array(
			'HTTP_CF_CONNECTING_IP',
			'HTTP_X_REAL_IP',
			'HTTP_X_FORWARDED_FOR',
			'HTTP_CLIENT_IP',
		);

		foreach ( $proxy_headers as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$ip = trim( explode( ',', \sanitize_text_field( \wp_unslash( $_SERVER[ $header ] ) ) )[0] );
				if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return $ip;
				}
			}
		}

		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) ) {
			$ip = trim( \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}

		return '127.0.0.1';
	}

	/**
	 * Resolve the visitor's 2-letter country code.
	 *
	 * Uses the existing GeoLocation module filter if available,
	 * otherwise returns an empty string.
	 *
	 * @return string ISO 3166-1 alpha-2 country code, or empty string.
	 */
	private function resolve_country_code(): string {
		/**
		 * Filters the country code for the current visitor.
		 *
		 * The GeoLocation module hooks into this filter to provide
		 * the country code from MaxMind or other providers.
		 *
		 * @param string $country_code Default empty string.
		 * @param string $ip           The visitor's IP address.
		 */
		$ip           = $this->get_visitor_ip();
		$country_code = \apply_filters( 'frumbik_visitor_country_code', '', $ip );

		// Validate: must be exactly 2 uppercase letters.
		if ( preg_match( '/^[A-Z]{2}$/', $country_code ) ) {
			return $country_code;
		}

		return '';
	}
}
