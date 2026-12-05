<?php

namespace Frumbik\AffiliateHub\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Shared client IP resolution with trusted-proxy awareness.
 *
 * Replaces the four divergent get_client_ip() copies (FastRedirect,
 * EnhancedClickTracker, AffiliateLink, ClickTracker) that used three
 * different proxy-header lists — the same visitor could be recorded with
 * different IPs depending on the code path, breaking the 24h fingerprint,
 * and any client could spoof its IP via X-Forwarded-For.
 *
 * Modes (option frumbik_trusted_proxy_mode):
 * - 'auto' (default): trust forwarded headers only when REMOTE_ADDR is a
 *   private/loopback address (local reverse proxy) or a published Cloudflare
 *   address. Direct clients cannot spoof headers.
 * - 'cloudflare':     trust headers only from Cloudflare addresses.
 * - 'custom':         trust headers only from CIDRs listed in the
 *                     frumbik_trusted_proxies option (one per line).
 * - 'none':           always use REMOTE_ADDR.
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.3.0
 */
class IpHelper {

	/**
	 * Option names (kept as literals to avoid a hard dependency on Constants
	 * from very early code paths).
	 */
	const OPTION_MODE    = 'frumbik_trusted_proxy_mode';
	const OPTION_PROXIES = 'frumbik_trusted_proxies';

	/**
	 * Resolve the visiting client's IP address.
	 *
	 * @return string Validated IP address (may be private for local traffic).
	 */
	public static function get_client_ip() {
		$remote = isset( $_SERVER['REMOTE_ADDR'] )
			? trim( \sanitize_text_field( \wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) )
			: '0.0.0.0';

		$mode = (string) \get_option( self::OPTION_MODE, 'auto' );

		if ( 'none' === $mode || ! self::is_trusted_proxy( $remote, $mode ) ) {
			/**
			 * Filter the resolved client IP address.
			 *
			 * @since 2.3.0
			 *
			 * @param string $ip     Resolved IP address.
			 * @param array  $server Copy of $_SERVER for context.
			 */
			return \apply_filters( 'frumbik_client_ip', $remote, $_SERVER );
		}

		// Behind a trusted proxy: single-IP headers first (set by the proxy
		// itself, not forwarded from the client).
		foreach ( array( 'HTTP_CF_CONNECTING_IP', 'HTTP_X_REAL_IP' ) as $header ) {
			if ( ! empty( $_SERVER[ $header ] ) ) {
				$candidate = trim( \sanitize_text_field( \wp_unslash( $_SERVER[ $header ] ) ) );
				if ( filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					return \apply_filters( 'frumbik_client_ip', $candidate, $_SERVER );
				}
			}
		}

		// X-Forwarded-For: proxies append on the RIGHT, the left-most entry is
		// client-supplied and spoofable. Walk from the right and take the first
		// public address that is not itself a trusted proxy.
		if ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$chain = array_map( 'trim', explode( ',', \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) ) );
			foreach ( array_reverse( $chain ) as $candidate ) {
				if ( ! filter_var( $candidate, FILTER_VALIDATE_IP ) ) {
					continue;
				}
				if ( self::is_trusted_proxy( $candidate, $mode ) ) {
					continue;
				}
				if ( filter_var( $candidate, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return \apply_filters( 'frumbik_client_ip', $candidate, $_SERVER );
				}
			}
		}

		return \apply_filters( 'frumbik_client_ip', $remote, $_SERVER );
	}

	/**
	 * Check whether the given address is a trusted proxy for the mode.
	 *
	 * @param string $ip   IP address to test.
	 * @param string $mode Trusted proxy mode.
	 * @return bool
	 */
	private static function is_trusted_proxy( $ip, $mode ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return false;
		}

		switch ( $mode ) {
			case 'cloudflare':
				return self::ip_in_ranges( $ip, self::cloudflare_ranges() );

			case 'custom':
				$raw    = (string) \get_option( self::OPTION_PROXIES, '' );
				$ranges = array_filter( array_map( 'trim', preg_split( '/[\r\n,]+/', $raw ) ) );
				return self::ip_in_ranges( $ip, $ranges );

			case 'auto':
			default:
				// Local reverse proxy (nginx/varnish on the same box) …
				if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
					return true;
				}
				// … or the site sits behind Cloudflare.
				return self::ip_in_ranges( $ip, self::cloudflare_ranges() );
		}
	}

	/**
	 * Published Cloudflare edge ranges (IPv4 + IPv6).
	 *
	 * Static copy of https://www.cloudflare.com/ips/ — extendable via filter.
	 *
	 * @return string[] CIDR strings.
	 */
	private static function cloudflare_ranges() {
		$ranges = array(
			'173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22',
			'141.101.64.0/18', '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20',
			'197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
			'104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
			'2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32',
			'2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
		);

		/**
		 * Filter the trusted Cloudflare CIDR ranges.
		 *
		 * @since 2.3.0
		 *
		 * @param string[] $ranges CIDR strings.
		 */
		return \apply_filters( 'frumbik_cloudflare_ip_ranges', $ranges );
	}

	/**
	 * Check whether an IP falls into any of the given CIDR ranges.
	 *
	 * @param string   $ip     IP address.
	 * @param string[] $ranges CIDR strings (or bare IPs).
	 * @return bool
	 */
	public static function ip_in_ranges( $ip, $ranges ) {
		foreach ( (array) $ranges as $range ) {
			if ( self::ip_in_cidr( $ip, $range ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Check whether an IP address is inside a CIDR range (IPv4 and IPv6).
	 *
	 * @param string $ip   IP address.
	 * @param string $cidr CIDR string, e.g. "66.249.64.0/19"; a bare IP is an exact match.
	 * @return bool
	 */
	public static function ip_in_cidr( $ip, $cidr ) {
		$cidr = trim( (string) $cidr );
		if ( '' === $cidr ) {
			return false;
		}

		if ( false === strpos( $cidr, '/' ) ) {
			return $ip === $cidr;
		}

		list( $subnet, $bits ) = explode( '/', $cidr, 2 );
		$bits = (int) $bits;

		$ip_bin     = @inet_pton( $ip );
		$subnet_bin = @inet_pton( $subnet );

		if ( false === $ip_bin || false === $subnet_bin || strlen( $ip_bin ) !== strlen( $subnet_bin ) ) {
			return false; // Different families (IPv4 vs IPv6) or invalid input.
		}

		$max_bits = strlen( $ip_bin ) * 8;
		if ( $bits < 0 || $bits > $max_bits ) {
			return false;
		}

		$full_bytes = intdiv( $bits, 8 );
		$rest_bits  = $bits % 8;

		if ( $full_bytes > 0 && 0 !== substr_compare( $ip_bin, substr( $subnet_bin, 0, $full_bytes ), 0, $full_bytes ) ) {
			return false;
		}

		if ( $rest_bits > 0 ) {
			$mask = 0xFF << ( 8 - $rest_bits ) & 0xFF;
			if ( ( ord( $ip_bin[ $full_bytes ] ) & $mask ) !== ( ord( $subnet_bin[ $full_bytes ] ) & $mask ) ) {
				return false;
			}
		}

		return true;
	}
}
