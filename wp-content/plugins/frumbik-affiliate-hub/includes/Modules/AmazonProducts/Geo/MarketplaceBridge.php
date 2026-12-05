<?php
/**
 * Marketplace Bridge — Geo-targeting for Amazon product links
 *
 * Maps visitor country to the nearest Amazon marketplace and resolves
 * the correct partner tag. Integrates with the existing GeoLocation module
 * when available; falls back gracefully to the configured default marketplace.
 *
 * @package    AffiliateHub
 * @subpackage Modules\AmazonProducts\Geo
 * @since      2.0.0
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Geo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;

/**
 * MarketplaceBridge resolves which Amazon marketplace (and partner tag)
 * to use for the current visitor based on geolocation.
 */
class MarketplaceBridge {

	/**
	 * ISO 3166-1 alpha-2 country code to Amazon marketplace code mapping.
	 *
	 * Direct mappings are listed first, followed by neighbouring-country
	 * fallbacks that redirect visitors to the closest marketplace.
	 *
	 * @var array<string, string>
	 */
	const COUNTRY_MARKETPLACE_MAP = array(
		// Direct marketplace mappings (country has its own Amazon store).
		'US' => 'US',
		'GB' => 'UK',
		'DE' => 'DE',
		'FR' => 'FR',
		'IT' => 'IT',
		'ES' => 'ES',
		'CA' => 'CA',
		'JP' => 'JP',
		'IN' => 'IN',
		'AU' => 'AU',
		'BR' => 'BR',
		'MX' => 'MX',
		'PL' => 'PL',
		'SE' => 'SE',
		'NL' => 'NL',
		'BE' => 'BE',
		'SG' => 'SG',
		'SA' => 'SA',
		'AE' => 'AE',
		'TR' => 'TR',
		'EG' => 'EG',
		'ZA' => 'ZA',

		// German-speaking neighbours → DE.
		'AT' => 'DE',
		'CH' => 'DE',
		'LI' => 'DE',
		'LU' => 'DE',

		// UK neighbours → UK.
		'IE' => 'UK',

		// Spanish-speaking neighbours → ES.
		'PT' => 'ES',
		'AD' => 'ES',
		'GI' => 'ES',

		// South American neighbours → BR.
		'AR' => 'BR',
		'CL' => 'BR',
		'CO' => 'BR',
		'PE' => 'BR',
		'VE' => 'BR',
		'EC' => 'BR',
		'UY' => 'BR',
		'PY' => 'BR',
		'BO' => 'BR',
		'GY' => 'BR',
		'SR' => 'BR',

		// Central American / Caribbean neighbours → MX.
		'GT' => 'MX',
		'HN' => 'MX',
		'SV' => 'MX',
		'NI' => 'MX',
		'CR' => 'MX',
		'PA' => 'MX',
		'CU' => 'MX',
		'DO' => 'MX',
		'PR' => 'US',

		// Southeast Asian neighbours → SG.
		'MY' => 'SG',
		'TH' => 'SG',
		'PH' => 'SG',
		'ID' => 'SG',
		'VN' => 'SG',
		'KH' => 'SG',
		'MM' => 'SG',
		'LA' => 'SG',
		'BN' => 'SG',

		// Oceania neighbours → AU.
		'NZ' => 'AU',
		'FJ' => 'AU',
		'PG' => 'AU',

		// Nordic neighbours → SE.
		'FI' => 'SE',
		'DK' => 'SE',
		'NO' => 'SE',
		'IS' => 'SE',

		// East Asian neighbours → JP.
		'KR' => 'JP',
		'TW' => 'JP',

		// South Asian neighbours → IN.
		'BD' => 'IN',
		'LK' => 'IN',
		'NP' => 'IN',
		'PK' => 'IN',

		// Middle East / North Africa neighbours → AE.
		'OM' => 'AE',
		'BH' => 'AE',
		'QA' => 'AE',
		'KW' => 'AE',
		'JO' => 'AE',
		'IQ' => 'AE',
		'LB' => 'AE',
		'YE' => 'AE',

		// African neighbours → ZA.
		'BW' => 'ZA',
		'NA' => 'ZA',
		'MZ' => 'ZA',
		'ZW' => 'ZA',
		'SZ' => 'ZA',
		'LS' => 'ZA',

		// North African neighbours → EG.
		'LY' => 'EG',
		'SD' => 'EG',

		// French-speaking neighbours → FR.
		'MC' => 'FR',
		'SN' => 'FR',
		'CI' => 'FR',
		'MA' => 'FR',
		'TN' => 'FR',
		'DZ' => 'FR',
		'CM' => 'FR',

		// Belgian neighbours → BE.
		// (BE already mapped above; LU goes to DE which is closer for shopping.)

		// Netherlands neighbours → NL.
		// (NL already mapped above.)

		// Italian neighbours → IT.
		'MT' => 'IT',
		'SM' => 'IT',
		'VA' => 'IT',
		'HR' => 'IT',
		'SI' => 'IT',
		'AL' => 'IT',

		// Eastern Europe → PL.
		'CZ' => 'PL',
		'SK' => 'PL',
		'HU' => 'PL',
		'UA' => 'PL',
		'LT' => 'PL',
		'LV' => 'PL',
		'EE' => 'PL',
		'BY' => 'PL',
		'RO' => 'PL',
		'BG' => 'PL',
		'RS' => 'PL',
		'BA' => 'PL',
		'ME' => 'PL',
		'MK' => 'PL',
		'MD' => 'PL',
		'GE' => 'PL',

		// Turkey neighbours → TR.
		'CY' => 'TR',
		'AZ' => 'TR',
		'AM' => 'TR',

		// Saudi Arabia neighbours → SA.
		'IL' => 'SA',
		'PS' => 'SA',
	);

	/**
	 * Cached marketplace code for the current request.
	 *
	 * @var string|null
	 */
	private static $cached_visitor_marketplace = null;

	/**
	 * Resolve the marketplace to use for a product link.
	 *
	 * Resolution chain: explicit argument > geo-detected > settings default > 'US'.
	 *
	 * @param string $explicit An explicit marketplace code to force (e.g. 'DE').
	 * @return string Marketplace code (e.g. 'US', 'DE', 'UK').
	 */
	public static function resolve_marketplace( string $explicit = '' ): string {
		// 1. Explicit override.
		if ( '' !== $explicit && Marketplace::is_valid( $explicit ) ) {
			return strtoupper( $explicit );
		}

		// 2. Geo-detected marketplace.
		if ( self::is_geo_enabled() ) {
			$geo_marketplace = self::get_visitor_marketplace();
			if ( '' !== $geo_marketplace ) {
				return $geo_marketplace;
			}
		}

		// 3. Settings default.
		$default = \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
		if ( Marketplace::is_valid( $default ) ) {
			return strtoupper( $default );
		}

		// 4. Ultimate fallback.
		return 'US';
	}

	/**
	 * Get the Amazon marketplace code for the current visitor based on GeoIP.
	 *
	 * Result is cached per request (static property) so repeated calls
	 * do not trigger multiple GeoIP lookups.
	 *
	 * @return string Marketplace code or empty string if unavailable.
	 */
	public static function get_visitor_marketplace(): string {
		if ( null !== self::$cached_visitor_marketplace ) {
			return self::$cached_visitor_marketplace;
		}

		$country = self::get_visitor_country();
		if ( '' === $country ) {
			self::$cached_visitor_marketplace = '';
			return '';
		}

		$marketplace = self::country_to_marketplace( $country );
		self::$cached_visitor_marketplace = $marketplace;

		return $marketplace;
	}

	/**
	 * Get the partner tag for a given marketplace.
	 *
	 * Reads from the JSON-encoded OPTION_AMAZON_PARTNER_TAGS option.
	 * Falls back to the default PA-API partner tag if no per-marketplace
	 * tag is configured.
	 *
	 * @param string $marketplace Marketplace code (e.g. 'US', 'DE').
	 * @return string Partner tag or empty string if none configured.
	 */
	public static function get_partner_tag( string $marketplace ): string {
		$marketplace = strtoupper( $marketplace );

		// Per-marketplace tags (JSON map: {"US":"mytag-20","DE":"mytag-21",...}).
		$tags_json = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );
		if ( ! empty( $tags_json ) ) {
			$tags = is_array( $tags_json ) ? $tags_json : json_decode( $tags_json, true );
			if ( is_array( $tags ) && ! empty( $tags[ $marketplace ] ) ) {
				return sanitize_text_field( $tags[ $marketplace ] );
			}
		}

		// Fall back to default PA-API partner tag.
		$default_tag = \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
		if ( ! empty( $default_tag ) ) {
			return sanitize_text_field( $default_tag );
		}

		return '';
	}

	/**
	 * Build a direct Amazon product URL.
	 *
	 * Amazon TOS requires direct links — NO cloaking/redirects through /go/ paths.
	 * URL format: https://{domain}/dp/{ASIN}?tag={partner_tag}
	 *
	 * @param string $asin       Amazon Standard Identification Number.
	 * @param string $marketplace Marketplace code (e.g. 'US', 'DE').
	 * @return string Full Amazon product URL or empty string if invalid.
	 */
	public static function build_product_url( string $asin, string $marketplace ): string {
		$marketplace = strtoupper( $marketplace );

		$domain = Marketplace::get_domain( $marketplace );
		if ( '' === $domain ) {
			return '';
		}

		// Sanitize ASIN — must be exactly 10 alphanumeric characters.
		$asin = strtoupper( trim( $asin ) );
		if ( ! preg_match( '/^[A-Z0-9]{10}$/', $asin ) ) {
			return '';
		}

		$url = 'https://' . $domain . '/dp/' . $asin;

		$tag = self::get_partner_tag( $marketplace );
		if ( '' !== $tag ) {
			$url .= '?tag=' . rawurlencode( $tag );
		}

		return $url;
	}

	/**
	 * Get the visitor's country code via the GeoLocation module.
	 *
	 * Delegates to the existing GeoLocation module. Returns the 2-letter
	 * ISO country code or empty string if unavailable.
	 *
	 * @return string ISO 3166-1 alpha-2 country code (e.g. 'US', 'DE') or ''.
	 */
	public static function get_visitor_country(): string {
		$geo_module = self::get_geolocation_module();
		if ( null === $geo_module ) {
			return '';
		}

		$ip = self::get_client_ip();
		if ( '' === $ip || '127.0.0.1' === $ip || '0.0.0.0' === $ip ) {
			return '';
		}

		$location = $geo_module->get_location_data( $ip, 'amazon_geo' );
		if ( ! is_array( $location ) || empty( $location['country_code'] ) ) {
			return '';
		}

		return strtoupper( sanitize_text_field( $location['country_code'] ) );
	}

	/**
	 * Check whether geo-targeting is enabled and the GeoLocation module is active.
	 *
	 * @return bool
	 */
	public static function is_geo_enabled(): bool {
		// Check the Amazon geo-targeting setting.
		if ( ! \get_option( Constants::OPTION_AMAZON_GEO_TARGETING, '0' ) ) {
			return false;
		}

		// Check the global GeoLocation module is enabled.
		if ( ! \get_option( Constants::OPTION_ENABLE_GEOLOCATION, '0' ) ) {
			return false;
		}

		// Verify the GeoLocation module is actually loaded.
		return null !== self::get_geolocation_module();
	}

	/**
	 * Map a country code to an Amazon marketplace code.
	 *
	 * @param string $country_code ISO 3166-1 alpha-2 country code.
	 * @return string Marketplace code or empty string if no mapping exists.
	 */
	public static function country_to_marketplace( string $country_code ): string {
		$country_code = strtoupper( trim( $country_code ) );
		return self::COUNTRY_MARKETPLACE_MAP[ $country_code ] ?? '';
	}

	/**
	 * Get all marketplaces that have partner tags configured.
	 *
	 * Useful for showing which marketplaces are actually active/usable.
	 *
	 * @return array<string, string> Marketplace code => partner tag.
	 */
	public static function get_active_marketplaces(): array {
		$tags_json = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );
		$active    = array();

		if ( ! empty( $tags_json ) ) {
			$tags = is_array( $tags_json ) ? $tags_json : json_decode( $tags_json, true );
			if ( is_array( $tags ) ) {
				foreach ( $tags as $marketplace => $tag ) {
					$marketplace = strtoupper( $marketplace );
					$tag         = trim( $tag );
					if ( '' !== $tag && Marketplace::is_valid( $marketplace ) ) {
						$active[ $marketplace ] = sanitize_text_field( $tag );
					}
				}
			}
		}

		// If no per-marketplace tags, check for default PA-API tag.
		if ( empty( $active ) ) {
			$default_tag = \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
			$default_mp  = \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
			if ( ! empty( $default_tag ) && Marketplace::is_valid( $default_mp ) ) {
				$active[ strtoupper( $default_mp ) ] = sanitize_text_field( $default_tag );
			}
		}

		return $active;
	}

	/**
	 * Reset the per-request cache.
	 *
	 * Primarily useful for testing or when the visitor context changes
	 * within the same request (e.g. previewing different marketplaces).
	 *
	 * @return void
	 */
	public static function reset_cache(): void {
		self::$cached_visitor_marketplace = null;
	}

	/**
	 * Get the GeoLocation module instance from the plugin's ModuleManager.
	 *
	 * @return \Frumbik\AffiliateHub\Modules\GeoLocation|null
	 */
	private static function get_geolocation_module() {
		if ( ! class_exists( '\\Frumbik\\AffiliateHub\\Core\\Plugin' ) ) {
			return null;
		}

		$plugin = \Frumbik\AffiliateHub\Core\Plugin::get_instance();
		if ( ! $plugin || ! isset( $plugin->modules ) ) {
			return null;
		}

		$module = $plugin->modules->get_module( 'GeoLocation' );

		if ( $module instanceof \Frumbik\AffiliateHub\Modules\GeoLocation ) {
			return $module;
		}

		return null;
	}

	/**
	 * Get the visitor's IP address.
	 *
	 * Mirrors the approach used by ClickTracker::get_real_ip() for consistency.
	 *
	 * @return string IP address.
	 */
	private static function get_client_ip(): string {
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

		return '';
	}
}
