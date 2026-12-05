<?php

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\ZeroApi;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiClientInterface;

/**
 * Zero-API Provider
 *
 * Stub API client for manual-entry-only mode. Implements the ApiClientInterface
 * so the module can function without any Amazon API credentials.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\ZeroApi
 */
class ZeroApiProvider implements ApiClientInterface {

	/**
	 * Get the provider type identifier.
	 *
	 * @return string
	 */
	public function get_type(): string {
		return 'zero';
	}

	/**
	 * Zero-API is always available — no credentials required.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return true;
	}

	/**
	 * Test connection — always succeeds for Zero-API mode.
	 *
	 * @return array{ success: bool, message: string }
	 */
	public function test_connection(): array {
		return array(
			'success' => true,
			'message' => \__( 'Zero-API mode: manual product entry only', 'frumbik-affiliate-hub' ),
		);
	}

	/**
	 * Search is not available in Zero-API mode.
	 *
	 * @param string $keyword     Search query (ignored).
	 * @param string $marketplace Marketplace code (ignored).
	 * @param int    $page        Page number (ignored).
	 * @return array Always empty.
	 */
	public function search( string $keyword, string $marketplace = 'US', int $page = 1 ): array {
		return array();
	}

	/**
	 * Get items is not available in Zero-API mode.
	 *
	 * @param array  $asins       List of ASINs (ignored).
	 * @param string $marketplace Marketplace code (ignored).
	 * @return array Always empty.
	 */
	public function get_items( array $asins, string $marketplace = 'US' ): array {
		return array();
	}
}
