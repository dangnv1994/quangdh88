<?php

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;

/**
 * Amazon API Client Interface
 *
 * Contract for all API providers (Creators, PA-API 5, Zero-API).
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Api
 */
interface ApiClientInterface {

	/**
	 * Get the provider type identifier.
	 *
	 * @return string One of 'creators', 'paapi5', 'zero'.
	 */
	public function get_type(): string;

	/**
	 * Check whether this provider is available and configured.
	 *
	 * @return bool
	 */
	public function is_available(): bool;

	/**
	 * Test the API connection / credentials.
	 *
	 * @return array{ success: bool, message: string }
	 */
	public function test_connection(): array;

	/**
	 * Search for products by keyword.
	 *
	 * @param string $keyword     Search query.
	 * @param string $marketplace Marketplace code (e.g. 'US').
	 * @param int    $page        Page number (1-based).
	 * @return array Array of raw product data arrays.
	 */
	public function search( string $keyword, string $marketplace = 'US', int $page = 1 ): array;

	/**
	 * Get product details by ASIN(s).
	 *
	 * @param array  $asins       List of ASINs (max 10).
	 * @param string $marketplace Marketplace code.
	 * @return array<string, Product> Product objects keyed by ASIN.
	 */
	public function get_items( array $asins, string $marketplace = 'US' ): array;
}
