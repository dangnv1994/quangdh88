<?php

namespace Frumbik\AffiliateHub\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Fast redirect system for affiliate links
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 1.0.0
 */

use function sanitize_text_field;
use function wp_unslash;
use function wp_parse_url;

use const ARRAY_A;

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName
// phpcs:disable WordPress.Files.FileName.NotHyphenatedLowercase

/**
 * Ultra-fast redirect system with asynchronous tracking
 *
 * This system provides fastest possible redirects while maintaining
 * full tracking capabilities through JavaScript callbacks
 */
class FastRedirect {

	/**
	 * Initialize fast redirect system
	 */
	public function init() {
		// Register ultra-early template_redirect hook (priority 1 vs Plugin.php priority 10)
		\add_action( 'template_redirect', array( $this, 'early_redirect' ), 1 );

		// Note: the legacy 'frumbik_fast_track' AJAX endpoint was removed in
		// 2.4.0 — no shipped JS ever called it, and a call would have inserted
		// a second click row next to the server-side immediate one.

		// Optional: request high-entropy Client Hints (Windows 11 detection,
		// real browser version despite the frozen User-Agent string).
		if ( '1' === \get_option( Constants::OPTION_SEND_ACCEPT_CH, '0' ) ) {
			\add_action( 'send_headers', array( $this, 'send_accept_ch_header' ) );
		}
	}

	/**
	 * Ultra-fast redirect handler
	 * Executes before WordPress loads most systems
	 */
	public function early_redirect() {
		// Check if fast redirect is enabled (default true for performance)
		if ( \get_option( Constants::OPTION_ENABLE_FAST_REDIRECT, '1' ) !== '1' ) {
			return;
		}

		// Only run on frontend
		if ( \is_admin() ) {
			return;
		}

		// Skip tracking for Link Scanner requests (prevents phantom clicks in analytics).
		if ( '1' === \get_option( Constants::OPTION_EXCLUDE_SCANNER_TRACKING, '1' ) ) {
			$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
			if ( false !== strpos( $ua, 'AffiliateHub-Scanner' ) ) {
				return;
			}
		}

		// Get current URL path
		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = trim( (string) wp_parse_url( $request_uri, PHP_URL_PATH ), '/' );

		if ( empty( $path ) ) {
			return;
		}

		// Remove WordPress subdirectory from path if WordPress is installed in a subdirectory
		$home_url = \home_url( '/' );
		$home_path = trim( (string) wp_parse_url( $home_url, PHP_URL_PATH ), '/' );

		if ( ! empty( $home_path ) && strpos( $path, $home_path ) === 0 ) {
			$path = trim( substr( $path, strlen( $home_path ) ), '/' );
		}

		// Skip WordPress system files and admin to improve performance
		$wp_system_paths = array(
			'wp-admin',
			'wp-includes',
			'wp-content',
			'wp-cron.php',
			'wp-login.php',
			'wp-config.php',
			'xmlrpc.php',
			'robots.txt',
			'sitemap.xml',
			'favicon.ico',
		);

		foreach ( $wp_system_paths as $system_path ) {
			if ( strpos( $path, $system_path ) === 0 ) {
				return; // Skip system files without logging
			}
		}

		// Check if this matches any affiliate link pattern FIRST (fast indexed query).
		// Only verify no WP page conflict if a match is found.
		$affiliate_link = $this->find_fast_redirect_link( $path );

		if ( ! $affiliate_link ) {
			return;
		}

		// Safety: if a real WP page/post exists at this path, let WordPress handle it.
		// This check is deferred to AFTER the affiliate match to avoid 2 slow queries
		// on every frontend request (only runs for paths that match an affiliate link).
		$existing_page = \get_page_by_path( $path );
		if ( $existing_page ) {
			return;
		}

		// Get destination URL
		$destination_url = \get_post_meta( $affiliate_link->ID, Constants::META_DESTINATION_URL, true );

		if ( ! $destination_url || ! filter_var( $destination_url, FILTER_VALIDATE_URL ) ) {
			return;
		}

		// Get redirect type
		$redirect_type = \get_post_meta( $affiliate_link->ID, Constants::META_REDIRECT_TYPE, true );
		if ( ! $redirect_type ) {
			$redirect_type = \get_option( Constants::OPTION_REDIRECT_TYPE, Constants::REDIRECT_301 );
		}

		// Apply destination rules: expiration -> geo -> A/B (2.4.0).
		$resolution = DestinationResolver::resolve( $affiliate_link->ID, $destination_url, $redirect_type );

		if ( 'blocked' === $resolution['action'] ) {
			// Link expired: serve a 404 instead of redirecting.
			DestinationResolver::serve_expired_404();
			return;
		}

		$destination_url = $resolution['destination'];
		$redirect_type   = $resolution['redirect_type'];
		$ab_variant      = $resolution['ab_variant'];

		// Forward query parameters if enabled.
		$destination_url = $this->maybe_forward_params( $affiliate_link->ID, $destination_url );

		// Send redirect FIRST, then track — the user sees instant redirect.
		if ( ! headers_sent() ) {
			// Prevent browsers from caching the redirect so every click reaches the server for tracking.
			header( 'Cache-Control: no-store, no-cache, must-revalidate, max-age=0' );
			header( 'Pragma: no-cache' );
			header( 'Expires: Thu, 01 Jan 1970 00:00:00 GMT' );
			header( 'Location: ' . $destination_url, true, intval( $redirect_type ) );

			// Flush the response to the client immediately (PHP-FPM/FastCGI).
			$response_flushed = false;
			if ( \function_exists( 'fastcgi_finish_request' ) ) {
				fastcgi_finish_request();
				$response_flushed = true;
			} elseif ( \function_exists( 'litespeed_finish_request' ) ) {
				litespeed_finish_request();
				$response_flushed = true;
			}

			// Track click AFTER redirect header is sent — user doesn't wait for this.
			$tracking_data = $this->prepare_tracking_data( $affiliate_link->ID );
			$this->record_immediate_click( $affiliate_link->ID, $tracking_data, $response_flushed, $ab_variant );
			exit;
		}
	}

	/**
	 * Find affiliate link for fast redirect
	 * Uses optimized caching for speed
	 */
	private function find_fast_redirect_link( $path ) {
		global $wpdb;

		// Try cache first
		$cache_key   = 'affiliate_fast_redirect_' . md5( $path );
		$cached_link = \wp_cache_get( $cache_key, 'frumbik_fast' );

		if ( $cached_link !== false ) {
			return $cached_link ?: null;
		}

		// Look for exact match with full slug
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct query for fast redirect link lookup.
		$link = $wpdb->get_row(
			$wpdb->prepare(
				"
            SELECT p.ID, p.post_title
            FROM %i p
            INNER JOIN %i pm ON p.ID = pm.post_id
            WHERE p.post_type = %s
            AND p.post_status = 'publish'
            AND pm.meta_key = '_frumbik_full_slug'
            AND pm.meta_value = %s
            LIMIT 1
        ",
				$wpdb->posts,
				$wpdb->postmeta,
				Constants::POST_TYPE_AFFILIATE_LINK,
				$path
			)
		);

		if ( ! $link ) {
			// SECURITY FIX: Secure prefix validation before fallback
			$parts = explode( '/', $path );

			if ( count( $parts ) >= 2 ) {
				$potential_prefix = $parts[0];
				$potential_slug   = $parts[1];

				// Validate prefix is authorized
				$enabled_prefixes = $this->get_enabled_prefixes();

				if ( in_array( $potential_prefix, $enabled_prefixes, true ) ) {
					// Only query if prefix is valid
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct query for fast redirect link lookup.
					$link = $wpdb->get_row(
						$wpdb->prepare(
							"
		                    SELECT p.ID, p.post_title
		                    FROM %i p
		                    INNER JOIN %i pm ON p.ID = pm.post_id
		                    WHERE p.post_type = %s
		                    AND p.post_status = 'publish'
		                    AND p.post_name = %s
		                    AND pm.meta_key = '_frumbik_custom_prefix'
		                    AND pm.meta_value = %s
		                    LIMIT 1
		                ",
							$wpdb->posts,
							$wpdb->postmeta,
							Constants::POST_TYPE_AFFILIATE_LINK,
							$potential_slug,
							$potential_prefix
						)
					);

					// If not found with custom prefix, try with global prefix
					if ( ! $link ) {
						$global_prefix = \get_option( Constants::OPTION_LINK_PREFIX, 'go' );
						if ( $potential_prefix === $global_prefix ) {
							// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct query for fast redirect link lookup.
							$link = $wpdb->get_row(
								$wpdb->prepare(
									"
				                    SELECT p.ID, p.post_title
				                    FROM %i p
				                    LEFT JOIN %i pm ON p.ID = pm.post_id AND pm.meta_key = '_frumbik_custom_prefix'
				                    WHERE p.post_type = %s
				                    AND p.post_status = 'publish'
				                    AND p.post_name = %s
				                    AND pm.meta_id IS NULL
				                    LIMIT 1
				                ",
									$wpdb->posts,
									$wpdb->postmeta,
									Constants::POST_TYPE_AFFILIATE_LINK,
									$potential_slug
								)
							);
						}
					}
				} else {
					// Prefix not authorized - security block
				}
			} elseif ( count( $parts ) === 1 ) {
				// Check for direct URL (empty prefix)
				$potential_slug = $parts[0];
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct query for fast redirect link lookup.
				$link = $wpdb->get_row(
					$wpdb->prepare(
						"
	                    SELECT p.ID, p.post_title
	                    FROM %i p
	                    INNER JOIN %i pm ON p.ID = pm.post_id
	                    WHERE p.post_type = %s
	                    AND p.post_status = 'publish'
	                    AND p.post_name = %s
	                    AND pm.meta_key = '_frumbik_custom_prefix'
	                    AND pm.meta_value = ''
	                    LIMIT 1
	                ",
						$wpdb->posts,
						$wpdb->postmeta,
						Constants::POST_TYPE_AFFILIATE_LINK,
						$potential_slug
					)
				);
			}
		}

		// Cache result (including null results)
		\wp_cache_set( $cache_key, $link, 'frumbik_fast', 300 );

		return $link;
	}

	/**
	 * Get enabled prefixes for security validation
	 * Cached for performance
	 *
	 * @return array Array of enabled prefixes
	 */
	private function get_enabled_prefixes() {
		// Try cache first (24 hour TTL for security data)
		$cache_key = 'frumbik_enabled_prefixes';
		$cached_prefixes = \wp_cache_get( $cache_key, 'frumbik_fast' );

		if ( $cached_prefixes !== false ) {
			return $cached_prefixes;
		}

		$enabled_prefixes = array();

		// Always include global prefix
		$global_prefix = \get_option( Constants::OPTION_LINK_PREFIX, 'go' );
		if ( ! empty( $global_prefix ) ) {
			$enabled_prefixes[] = $global_prefix;
		}

		// Get all custom prefixes from database
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct query for prefix lookup, result is wp_cache cached.
		$custom_prefixes = $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT pm.meta_value
			 FROM %i pm
			 INNER JOIN %i p ON pm.post_id = p.ID
			 WHERE pm.meta_key = '_frumbik_custom_prefix'
			 AND pm.meta_value != ''
			 AND p.post_type = %s
			 AND p.post_status = 'publish'",
			$wpdb->postmeta,
			$wpdb->posts,
			Constants::POST_TYPE_AFFILIATE_LINK
		) );

		if ( ! empty( $custom_prefixes ) ) {
			$enabled_prefixes = array_merge( $enabled_prefixes, $custom_prefixes );
		}

		// Remove duplicates and empty values
		$enabled_prefixes = array_filter( array_unique( $enabled_prefixes ) );

		// Fallback if nothing found
		if ( empty( $enabled_prefixes ) ) {
			$enabled_prefixes = array( 'go' );
		}

		// Cache for 24 hours (security critical data)
		\wp_cache_set( $cache_key, $enabled_prefixes, 'frumbik_fast', 86400 );		return $enabled_prefixes;
	}

	/**
	 * Prepare tracking data for asynchronous collection
	 */
	private function prepare_tracking_data( $link_id ) {
		$referer = isset($_SERVER['HTTP_REFERER']) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
		$user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$ip = $this->get_client_ip();

		$tracking_data = array(
			'link_id'      => $link_id,
			'timestamp'    => time(),
			'ip'           => $ip,
			'user_agent'   => substr( $user_agent, 0, 1000 ), // Already sanitized above
			'referer'      => substr( $referer, 0, 500 ), // Already sanitized above
			'request_uri'  => $request_uri, // Already sanitized above
			'client_hints' => $this->read_client_hints(),
		);

		return $tracking_data;
	}

	/**
	 * Read User-Agent Client Hints request headers.
	 *
	 * Chromium browsers send the low-entropy hints (Sec-CH-UA, -Mobile,
	 * -Platform) with every HTTPS request. Sec-CH-UA-Platform-Version is only
	 * present after the origin opted in via Accept-CH (see send_accept_ch_header)
	 * — it allows distinguishing Windows 11 (version >= 13) from Windows 10.
	 * Firefox/Safari send none of these; empty values are expected there.
	 *
	 * @return array{ua:string,mobile:string,platform:string,platform_version:string}
	 */
	private function read_client_hints() {
		$read = static function ( $key ) {
			return isset( $_SERVER[ $key ] )
				? trim( sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ), '"' )
				: '';
		};

		return array(
			'ua'               => isset( $_SERVER['HTTP_SEC_CH_UA'] )
				? sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_CH_UA'] ) )
				: '',
			'mobile'           => $read( 'HTTP_SEC_CH_UA_MOBILE' ),
			'platform'         => $read( 'HTTP_SEC_CH_UA_PLATFORM' ),
			'platform_version' => $read( 'HTTP_SEC_CH_UA_PLATFORM_VERSION' ),
		);
	}

	/**
	 * Send the Accept-CH response header asking Chromium browsers to include
	 * high-entropy Client Hints (platform version, full browser version) on
	 * subsequent same-origin requests — including clicks on /go/ links.
	 * Opt-in via the frumbik_send_accept_ch option ('0' by default).
	 */
	public function send_accept_ch_header() {
		if ( ! headers_sent() && ! \is_admin() ) {
			header( 'Accept-CH: Sec-CH-UA-Platform-Version, Sec-CH-UA-Full-Version-List' );
		}
	}

	/**
	 * Forward query parameters from the request to the destination URL.
	 *
	 * Checks per-link meta first (override), then falls back to global option.
	 * Applies a denylist to strip sensitive WordPress parameters before forwarding.
	 *
	 * @param int    $link_id         The affiliate link post ID.
	 * @param string $destination_url The original destination URL.
	 * @return string The destination URL, possibly with forwarded query parameters.
	 */
	private function maybe_forward_params( $link_id, $destination_url ) {
		// Shared with the slow redirect path since 2.4.0.
		return DestinationResolver::forward_params( $link_id, $destination_url );
	}

	/**
	 * Flush the per-path redirect cache for a single link.
	 *
	 * The 'affiliate_fast_redirect_' keys were historically never invalidated,
	 * so on persistent-object-cache sites a drafted/edited link kept
	 * redirecting for up to 5 minutes. Covers the full-slug key and the
	 * prefix/post_name fallback variants.
	 *
	 * @param int $post_id Affiliate link post ID.
	 */
	public static function flush_link_cache( $post_id ) {
		self::flush_paths( self::candidate_paths( $post_id ) );
	}

	/**
	 * All request paths under which a link's row may be cached.
	 *
	 * Covers the full-slug key, the prefix/post_name fallback variants AND
	 * the bare post_name key used by the empty-prefix lookup branch for
	 * legacy no-prefix links.
	 *
	 * @param int $post_id Affiliate link post ID.
	 * @return string[]
	 */
	public static function candidate_paths( $post_id ) {
		$paths = array();

		$full_slug = \get_post_meta( $post_id, Constants::META_FULL_SLUG, true );
		if ( $full_slug ) {
			$paths[] = trim( (string) $full_slug, '/' );
		}

		$post_name = \get_post_field( 'post_name', $post_id );
		if ( $post_name ) {
			// Bare slug — the count($parts)===1 lookup branch caches under it.
			$paths[] = $post_name;

			$prefixes = array( \get_option( Constants::OPTION_LINK_PREFIX, 'go' ) );

			$custom_prefix = \get_post_meta( $post_id, Constants::META_CUSTOM_PREFIX, true );
			if ( $custom_prefix ) {
				$prefixes[] = $custom_prefix;
			}

			foreach ( array_filter( array_unique( $prefixes ) ) as $prefix ) {
				$paths[] = trim( $prefix, '/' ) . '/' . $post_name;
			}
		}

		return array_values( array_unique( $paths ) );
	}

	/**
	 * Delete the per-path redirect cache rows for the given request paths,
	 * plus the publish-filtered prefix whitelist.
	 *
	 * @param string[] $paths Request paths ('go/slug', 'slug', ...).
	 */
	public static function flush_paths( $paths ) {
		foreach ( array_unique( array_filter( (array) $paths ) ) as $path ) {
			\wp_cache_delete( 'affiliate_fast_redirect_' . md5( $path ), 'frumbik_fast' );
		}

		// The prefix whitelist query filters on publish status, so a status
		// change can alter its result too.
		\wp_cache_delete( 'frumbik_enabled_prefixes', 'frumbik_fast' );
	}

	/**
	 * Get client IP address.
	 *
	 * Delegates to the shared Core\IpHelper (trusted-proxy aware, incl.
	 * CF-Connecting-IP which this class previously ignored).
	 */
	private function get_client_ip() {
		return IpHelper::get_client_ip();
	}

	/**
	 * Record click immediately before redirect to ensure tracking.
	 *
	 * @param int    $link_id          Link ID being tracked.
	 * @param array  $tracking_data    Tracking data prepared by prepare_tracking_data().
	 * @param bool   $response_flushed Whether the HTTP response was already flushed
	 *                                 to the client (fastcgi/litespeed finish request).
	 * @param string $ab_variant       A/B variant served for this click ('' when none).
	 */
	private function record_immediate_click( $link_id, $tracking_data, $response_flushed = false, $ab_variant = '' ) {
		try {
			if ( class_exists( 'Frumbik\\AffiliateHub\\Modules\\EnhancedClickTracker' ) ) {
				$tracker    = \Frumbik\AffiliateHub\Modules\EnhancedClickTracker::get_instance();
				$utm_params = $this->read_request_utm_params();

				$context = array(
					'source'           => 'fast_redirect_immediate',
					'utm_source'       => $utm_params['utm_source'],
					'utm_medium'       => $utm_params['utm_medium'],
					'utm_campaign'     => $utm_params['utm_campaign'],
					'referer'          => $tracking_data['referer'] ?? '',
					'ip_address'       => $tracking_data['ip'] ?? '',
					'user_agent'       => $tracking_data['user_agent'] ?? '',
					'client_hints'     => $tracking_data['client_hints'] ?? array(),
					// With the response already flushed, a synchronous geo API
					// lookup costs the visitor nothing.
					'response_flushed' => $response_flushed,
					'ab_variant'       => $ab_variant,
				);

				$tracker->track_click( $link_id, $context );
			}
		} catch ( \Throwable $e ) {
			// Silent fail — non-critical analytics.
		}
	}

	/**
	 * Read UTM marketing parameters from the current request URL.
	 *
	 * Used during public affiliate link redirects where visitors have no WP session,
	 * making nonce verification architecturally impossible. Read-only analytics metadata.
	 *
	 * @return array Associative array with utm_source, utm_medium, utm_campaign.
	 */
	private function read_request_utm_params() {
		// Nonce check — succeeds for logged-in users, fails gracefully for visitors.
		if ( isset( $_GET['_wpnonce'] ) ) {
			wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'frumbik_redirect' );
		}

		$source   = isset( $_GET['utm_source'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_source'] ) ) : '';
		$medium   = isset( $_GET['utm_medium'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_medium'] ) ) : '';
		$campaign = isset( $_GET['utm_campaign'] ) ? sanitize_text_field( wp_unslash( $_GET['utm_campaign'] ) ) : '';

		return array(
			'utm_source'   => $source,
			'utm_medium'   => $medium,
			'utm_campaign' => $campaign,
		);
	}

}
