<?php
/**
 * ASIN & URL Extraction Utility
 *
 * Pure utility class for extracting Amazon ASINs from raw strings or URLs,
 * and reverse-mapping Amazon hostnames to marketplace codes.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Util
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Util;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;

/**
 * Static helper for ASIN extraction and Amazon URL parsing.
 *
 * All methods are stateless and carry no WordPress side-effects.
 */
class AsinExtractor {

	/**
	 * Pattern for a bare ASIN — exactly 10 uppercase alphanumeric characters.
	 *
	 * @var string
	 */
	public const ASIN_PATTERN = '/^[A-Z0-9]{10}$/';

	/**
	 * Pattern to extract an ASIN from an Amazon product URL path.
	 *
	 * Matches paths like:
	 *   /dp/B08N5WRWNW
	 *   /gp/product/B08N5WRWNW
	 *   /gp/aw/d/B08N5WRWNW
	 *   /ASIN/B08N5WRWNW
	 *   /exec/obidos/ASIN/B08N5WRWNW
	 *
	 * @var string
	 */
	public const URL_ASIN_PATTERN = '/\/(?:dp|gp\/product|gp\/aw\/d|ASIN|exec\/obidos\/ASIN)\/([A-Z0-9]{10})/i';

	/**
	 * Reverse map: Amazon domain => marketplace code.
	 *
	 * Built from Marketplace::MARKETPLACE_DOMAINS (domain => code, inverted).
	 *
	 * @var array<string, string>|null Lazily initialized.
	 */
	private static ?array $domain_to_marketplace = null;

	/**
	 * Get the domain-to-marketplace reverse map, building it once.
	 *
	 * @return array<string, string>
	 */
	private static function get_domain_map(): array {
		if ( null === self::$domain_to_marketplace ) {
			self::$domain_to_marketplace = array();
			foreach ( Marketplace::MARKETPLACE_DOMAINS as $code => $domain ) {
				// Store without "www." prefix as well for flexible matching.
				self::$domain_to_marketplace[ $domain ] = $code;
				$bare = \preg_replace( '/^www\./', '', $domain );
				if ( $bare !== $domain ) {
					self::$domain_to_marketplace[ $bare ] = $code;
				}
			}
		}

		return self::$domain_to_marketplace;
	}

	/**
	 * Extract an ASIN from a raw input string.
	 *
	 * Accepts either a bare ASIN (e.g. "B08N5WRWNW") or a full Amazon product
	 * URL. Returns null when no valid ASIN can be found.
	 *
	 * @param string $input Raw user input (ASIN or URL).
	 * @return string|null 10-character uppercase ASIN, or null.
	 */
	public static function extract_asin( string $input ): ?string {
		$input = \trim( $input );

		if ( '' === $input ) {
			return null;
		}

		// 1. Try bare ASIN first.
		$upper = \strtoupper( $input );
		if ( \preg_match( self::ASIN_PATTERN, $upper ) ) {
			return $upper;
		}

		// 2. Try extracting from URL path.
		if ( \preg_match( self::URL_ASIN_PATTERN, $input, $matches ) ) {
			return \strtoupper( $matches[1] );
		}

		return null;
	}

	/**
	 * Extract the marketplace code from an Amazon URL's hostname.
	 *
	 * @param string $url Full Amazon product URL.
	 * @return string|null Marketplace code (e.g. 'US', 'DE'), or null.
	 */
	public static function extract_marketplace( string $url ): ?string {
		$url = \trim( $url );

		if ( '' === $url ) {
			return null;
		}

		$host = \wp_parse_url( $url, PHP_URL_HOST );

		if ( empty( $host ) ) {
			return null;
		}

		$host = \strtolower( $host );
		$map  = self::get_domain_map();

		// Direct match (with or without www.).
		if ( isset( $map[ $host ] ) ) {
			return $map[ $host ];
		}

		// Strip leading "www." and retry.
		$bare = \preg_replace( '/^www\./', '', $host );
		if ( isset( $map[ $bare ] ) ) {
			return $map[ $bare ];
		}

		return null;
	}

	/**
	 * Parse an input string and return both ASIN and marketplace (if detectable).
	 *
	 * @param string $input Raw user input (ASIN or URL).
	 * @return array{ asin: string|null, marketplace: string|null }
	 */
	public static function parse( string $input ): array {
		$result = array(
			'asin'        => null,
			'marketplace' => null,
		);

		$input = \trim( $input );

		if ( '' === $input ) {
			return $result;
		}

		$result['asin'] = self::extract_asin( $input );

		// Marketplace detection only makes sense for URLs.
		if ( self::is_amazon_url( $input ) ) {
			$result['marketplace'] = self::extract_marketplace( $input );
		}

		return $result;
	}

	/**
	 * Validate whether a string is a correctly formatted ASIN.
	 *
	 * @param string $asin Candidate ASIN string.
	 * @return bool True if exactly 10 uppercase alphanumeric characters.
	 */
	public static function is_valid_asin( string $asin ): bool {
		return (bool) \preg_match( self::ASIN_PATTERN, \strtoupper( $asin ) );
	}

	/**
	 * Check whether an input string looks like an Amazon product URL.
	 *
	 * @param string $input Raw input string.
	 * @return bool True if the string is a URL with a recognized Amazon hostname.
	 */
	public static function is_amazon_url( string $input ): bool {
		$input = \trim( $input );

		if ( '' === $input ) {
			return false;
		}

		$host = \wp_parse_url( $input, PHP_URL_HOST );

		if ( empty( $host ) ) {
			return false;
		}

		$host = \strtolower( $host );

		// Check against known Amazon domains.
		$map = self::get_domain_map();

		if ( isset( $map[ $host ] ) ) {
			return true;
		}

		// Strip "www." and retry.
		$bare = \preg_replace( '/^www\./', '', $host );

		return isset( $map[ $bare ] );
	}
}
