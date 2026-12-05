<?php
/**
 * Destination Resolver
 *
 * Central per-request resolution of an affiliate link's final destination.
 * Runs after the link lookup and before the Location header on BOTH redirect
 * paths (FastRedirect fast path and Models\AffiliateLink slow path), applying
 * the rule chain: expiration -> geo rules -> A/B rotation -> param forwarding.
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.4.0
 */

namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Resolves the destination URL for a link according to its rules.
 */
class DestinationResolver {

	/**
	 * Per-request memo of the visitor country (avoids repeated geo lookups
	 * when several links resolve in one request, e.g. autolinker previews).
	 *
	 * @var string|null Null = not looked up yet; '' = unknown.
	 */
	private static $visitor_country = null;

	/**
	 * Resolve the final destination for a link.
	 *
	 * All rule meta is read via get_post_meta — the postmeta cache is already
	 * primed by the destination read in the caller, so the whole chain costs
	 * zero extra queries unless geo rules trigger a country lookup.
	 *
	 * @param int    $link_id         Affiliate link post ID.
	 * @param string $destination_url Destination resolved so far (base URL).
	 * @param string $redirect_type   Redirect type resolved so far ('301'|'302'|'307').
	 * @return array {
	 *     @type string $action        'redirect' or 'blocked' (expired — serve 404).
	 *     @type string $destination   Final destination URL (pre param-forwarding).
	 *     @type string $redirect_type Possibly forced to '302' when the response varies per visitor.
	 *     @type string $ab_variant    'A'/'B'/... when an A/B variant was picked, '' otherwise.
	 * }
	 */
	public static function resolve( $link_id, $destination_url, $redirect_type ) {
		$result = array(
			'action'        => 'redirect',
			'destination'   => $destination_url,
			'redirect_type' => (string) $redirect_type,
			'ab_variant'    => '',
		);

		// ------------------------------------------------------------------
		// 1. Expiration.
		// ------------------------------------------------------------------
		$expire_raw = \get_post_meta( $link_id, Constants::META_LINK_EXPIRE, true );

		if ( '' !== $expire_raw && null !== $expire_raw ) {
			// strtotime() tolerates both our normalized 'Y-m-d H:i:s' and the
			// raw values imported by the BetterLinks migration.
			$expire_ts = strtotime( (string) $expire_raw );

			// phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Intentional pair: site-local naive datetime parsed by strtotime() (UTC default TZ) vs site-local pseudo-epoch; swapping in time() would shift the gate by the UTC offset. Keep in sync with the Expires column in Core/Admin.php.
			if ( $expire_ts && $expire_ts <= \current_time( 'timestamp' ) ) {
				$expire_action = \get_post_meta( $link_id, Constants::META_EXPIRE_ACTION, true );

				if ( 'redirect' === $expire_action ) {
					$expire_url = \get_post_meta( $link_id, Constants::META_EXPIRE_URL, true );

					if ( $expire_url && filter_var( $expire_url, FILTER_VALIDATE_URL ) ) {
						// Expired links redirect temporarily — the link may be
						// re-armed with a future date at any time.
						$result['destination']   = $expire_url;
						$result['redirect_type'] = Constants::REDIRECT_302;
						return $result;
					}
				}

				// '404', 'unpublish' (the cron drafts it shortly) or a
				// missing/invalid fallback URL: block the redirect.
				$result['action'] = 'blocked';
				return $result;
			}
		}

		// ------------------------------------------------------------------
		// 2. Geo rules — most specific destination wins.
		// ------------------------------------------------------------------
		$geo_matched = false;
		$geo_rules   = \get_post_meta( $link_id, Constants::META_GEO_RULES, true );

		if ( is_array( $geo_rules ) && ! empty( $geo_rules ) ) {
			// The response now varies per visitor: a cached 301 would pin the
			// first-seen destination in the browser. Preserve an explicit 307.
			if ( Constants::REDIRECT_301 === $result['redirect_type'] ) {
				$result['redirect_type'] = Constants::REDIRECT_302;
			}

			$country = self::get_visitor_country();

			if ( '' !== $country ) {
				foreach ( $geo_rules as $rule ) {
					if ( ! is_array( $rule ) || empty( $rule['country'] ) || empty( $rule['url'] ) ) {
						continue;
					}
					if ( strtoupper( (string) $rule['country'] ) === $country
						&& filter_var( $rule['url'], FILTER_VALIDATE_URL ) ) {
						$result['destination'] = $rule['url'];
						$geo_matched           = true;
						break;
					}
				}
			}
		}

		// ------------------------------------------------------------------
		// 3. A/B rotation — only when no country-specific rule matched
		//    (a geo match is more specific than a random split).
		// ------------------------------------------------------------------
		if ( ! $geo_matched ) {
			$variants = \get_post_meta( $link_id, Constants::META_AB_VARIANTS, true );

			if ( is_array( $variants ) && ! empty( $variants ) ) {
				$valid = array();

				foreach ( $variants as $variant ) {
					if ( is_array( $variant )
						&& ! empty( $variant['url'] )
						&& filter_var( $variant['url'], FILTER_VALIDATE_URL ) ) {
						$valid[] = array(
							'url'    => (string) $variant['url'],
							'weight' => isset( $variant['weight'] ) ? max( 1, (int) $variant['weight'] ) : 1,
						);
					}
				}

				// A single valid variant is not a test — keep the base destination.
				if ( count( $valid ) >= 2 ) {
					if ( Constants::REDIRECT_301 === $result['redirect_type'] ) {
						$result['redirect_type'] = Constants::REDIRECT_302;
					}

					$total = 0;
					foreach ( $valid as $v ) {
						$total += $v['weight'];
					}

					$roll = \wp_rand( 1, $total );
					foreach ( $valid as $index => $v ) {
						$roll -= $v['weight'];
						if ( $roll <= 0 ) {
							$result['destination'] = $v['url'];
							// 'A', 'B', 'C'... by row position — stable as long
							// as rows are not reordered, which the report notes.
							$result['ab_variant'] = chr( 65 + min( $index, 25 ) );
							break;
						}
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Whether a link has any rules that make its response vary per visitor.
	 *
	 * Used by admin UI (e.g. to hint that 301 will be overridden).
	 *
	 * @param int $link_id Affiliate link post ID.
	 * @return bool
	 */
	public static function has_variable_rules( $link_id ) {
		$geo = \get_post_meta( $link_id, Constants::META_GEO_RULES, true );
		if ( is_array( $geo ) && ! empty( $geo ) ) {
			return true;
		}
		$ab = \get_post_meta( $link_id, Constants::META_AB_VARIANTS, true );
		return is_array( $ab ) && count( $ab ) >= 2;
	}

	/**
	 * Resolve the visitor's country as ISO 3166-1 alpha-2 (uppercase).
	 *
	 * Hot-path safe by construction: the 'redirect' context never reaches
	 * GeoLocation's external-API branch (only 'background'/'admin_test' do),
	 * so this is caches + local MMDB only. Works even when the analytics
	 * module is disabled — the lazy getters re-arm the MMDB reader that
	 * GeoLocation::init() skips in that case.
	 *
	 * @return string Country code, or '' when unknown.
	 */
	public static function get_visitor_country() {
		if ( null !== self::$visitor_country ) {
			return self::$visitor_country;
		}

		self::$visitor_country = '';

		try {
			$ip = IpHelper::get_client_ip();

			if ( '' === $ip
				|| ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
				return self::$visitor_country;
			}

			$plugin = Plugin::get_instance();
			$geo    = ( $plugin && isset( $plugin->modules ) ) ? $plugin->modules->get_module( 'GeoLocation' ) : null;

			if ( ! $geo instanceof \Frumbik\AffiliateHub\Modules\GeoLocation ) {
				return self::$visitor_country;
			}

			// Arm the local-MMDB path (no-ops when init() already ran).
			$geo->get_maxmind_manager();
			$geo->get_auto_installer();

			$location = $geo->get_location_data( $ip, 'redirect' );

			// The fallback location masquerades as data (configured fallback
			// country, default 'Poland') — treat it as unknown, mirroring the
			// provider check used by the geo cache itself.
			if ( is_array( $location )
				&& ! in_array( $location['provider'] ?? '', array( 'fallback', 'static', 'local_fallback' ), true )
				&& ! empty( $location['country_code'] ) ) {
				self::$visitor_country = strtoupper( (string) $location['country_code'] );
			}
		} catch ( \Throwable $e ) {
			// Geo failure must never break a redirect.
			self::$visitor_country = '';
		}

		return self::$visitor_country;
	}

	/**
	 * Reset the per-request country memo (tests / long-running processes).
	 */
	public static function reset_cache() {
		self::$visitor_country = null;
	}

	/**
	 * Mark the current request as a 404 for an expired link.
	 *
	 * Callers return normally afterwards; the template loader then renders
	 * the theme's 404 template.
	 */
	public static function serve_expired_404() {
		global $wp_query;

		if ( $wp_query instanceof \WP_Query ) {
			$wp_query->set_404();
		}

		\status_header( 404 );
		\nocache_headers();
	}

	/**
	 * Forward whitelisted query parameters from the current request onto the
	 * destination URL.
	 *
	 * Shared by both redirect paths (the slow path historically never
	 * forwarded params). Checks per-link meta first (override), then the
	 * global option; strips sensitive WordPress parameters via a filterable
	 * denylist. Must run AFTER geo/A-B resolution — each variant may carry
	 * its own query string, and destination params take precedence.
	 *
	 * @param int    $link_id         The affiliate link post ID.
	 * @param string $destination_url The resolved destination URL.
	 * @return string The destination URL, possibly with forwarded query parameters.
	 */
	public static function forward_params( $link_id, $destination_url ) {
		// Check per-link meta first (overrides global setting).
		$per_link = \get_post_meta( $link_id, Constants::META_FORWARD_PARAMS, true );

		if ( '' !== $per_link ) {
			$forward = (bool) $per_link;
		} else {
			$forward = (bool) \get_option( Constants::OPTION_FORWARD_PARAMS, false );
		}

		if ( ! $forward ) {
			return $destination_url;
		}

		// Parse query string from current request.
		$request_uri  = isset( $_SERVER['REQUEST_URI'] )
			? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
			: '';
		$query_string = wp_parse_url( $request_uri, PHP_URL_QUERY );

		if ( empty( $query_string ) ) {
			return $destination_url;
		}

		$incoming_params = array();
		parse_str( $query_string, $incoming_params );

		if ( empty( $incoming_params ) ) {
			return $destination_url;
		}

		// Denylist: sensitive WordPress parameters that must never be forwarded.
		$denylist = array(
			'wp_nonce',
			'_wpnonce',
			'action',
			'redirect_to',
			'_wp_http_referer',
			'nonce',
		);

		/**
		 * Filter the parameter denylist for forwarding.
		 *
		 * @since 1.1.0
		 *
		 * @param string[] $denylist Array of parameter names to block.
		 */
		$denylist = \apply_filters( 'frumbik_forward_params_denylist', $denylist );

		// Build safe params array: remove denylisted keys and sanitize.
		$safe_params = array();
		foreach ( $incoming_params as $key => $value ) {
			if ( in_array( $key, $denylist, true ) ) {
				continue;
			}
			$safe_key   = \sanitize_key( $key );
			$safe_value = \sanitize_text_field( $value );
			if ( '' !== $safe_key ) {
				$safe_params[ $safe_key ] = $safe_value;
			}
		}

		if ( empty( $safe_params ) ) {
			return $destination_url;
		}

		// Parse existing destination URL parameters.
		$dest_parts = wp_parse_url( $destination_url );
		$dest_query = array();

		if ( ! empty( $dest_parts['query'] ) ) {
			parse_str( $dest_parts['query'], $dest_query );
		}

		// Merge: destination params take precedence over forwarded params.
		$merged_params = array_merge( $safe_params, $dest_query );

		// Rebuild URL.
		$scheme   = ! empty( $dest_parts['scheme'] ) ? $dest_parts['scheme'] . '://' : '';
		$host     = $dest_parts['host'] ?? '';
		$port     = ! empty( $dest_parts['port'] ) ? ':' . $dest_parts['port'] : '';
		$path     = $dest_parts['path'] ?? '';
		$fragment = ! empty( $dest_parts['fragment'] ) ? '#' . $dest_parts['fragment'] : '';
		$query    = http_build_query( $merged_params );

		return $scheme . $host . $port . $path . ( $query ? '?' . $query : '' ) . $fragment;
	}

	/**
	 * Cron handler: draft published links whose expiration passed with the
	 * 'unpublish' action.
	 *
	 * Only rows written by our own UI carry the 'unpublish' action, so the
	 * DATETIME comparison against the normalized 'Y-m-d H:i:s' format is safe.
	 */
	public static function cron_unpublish_expired() {
		// Batched loop: drafting removes rows from the result set, so
		// re-running the same query drains any backlog in one cron run
		// instead of 100 links per hour. The guard caps a pathological case.
		$guard = 0;

		do {
			$expired = \get_posts( array(
				'post_type'      => Constants::POST_TYPE_AFFILIATE_LINK,
				'post_status'    => 'publish',
				'posts_per_page' => 100,
				'fields'         => 'ids',
				'meta_query'     => array(
					array(
						'key'     => Constants::META_LINK_EXPIRE,
						'value'   => \current_time( 'mysql' ),
						'compare' => '<=',
						'type'    => 'DATETIME',
					),
					array(
						'key'   => Constants::META_EXPIRE_ACTION,
						'value' => 'unpublish',
					),
				),
			) );

			foreach ( $expired as $post_id ) {
				\wp_update_post( array(
					'ID'          => $post_id,
					'post_status' => 'draft',
				) );
				FastRedirect::flush_link_cache( $post_id );
			}

			$guard++;
		} while ( 100 === count( $expired ) && $guard < 50 );
	}
}
