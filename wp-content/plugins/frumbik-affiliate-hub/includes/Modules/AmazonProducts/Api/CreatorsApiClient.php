<?php
/**
 * Amazon Creators API Client
 *
 * OAuth 2.0 authenticated client for the Amazon Creators API.
 * Primary API provider (Creators > PA-API 5 > Zero-API).
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Api
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;

class CreatorsApiClient implements ApiClientInterface {

	/**
	 * Regional API base URLs.
	 *
	 * @var array<string, string>
	 */
	private const ENDPOINTS = array(
		'NA' => 'https://na.creators-api.amazon.com',
		'EU' => 'https://eu.creators-api.amazon.com',
		'FE' => 'https://fe.creators-api.amazon.com',
	);

	/**
	 * Marketplace code to API region mapping.
	 *
	 * @var array<string, string>
	 */
	private const MARKETPLACE_REGION_MAP = array(
		'US' => 'NA',
		'CA' => 'NA',
		'MX' => 'NA',
		'BR' => 'NA',
		'UK' => 'EU',
		'DE' => 'EU',
		'FR' => 'EU',
		'IT' => 'EU',
		'ES' => 'EU',
		'NL' => 'EU',
		'SE' => 'EU',
		'PL' => 'EU',
		'BE' => 'EU',
		'TR' => 'EU',
		'SA' => 'EU',
		'AE' => 'EU',
		'EG' => 'EU',
		'ZA' => 'EU',
		'IN' => 'EU',
		'JP' => 'FE',
		'AU' => 'FE',
		'SG' => 'FE',
	);

	/**
	 * Maximum ASINs per get_items request.
	 *
	 * @var int
	 */
	private const MAX_ASINS_PER_REQUEST = 10;

	/**
	 * OAuth token manager.
	 *
	 * @var OAuthTokenManager
	 */
	private OAuthTokenManager $token_manager;

	/**
	 * Rate limiter instance.
	 *
	 * @var RateLimiter
	 */
	private RateLimiter $rate_limiter;

	/**
	 * API region (NA, EU, FE).
	 *
	 * @var string
	 */
	private string $region;

	/**
	 * HTTP request timeout in seconds.
	 *
	 * @var int
	 */
	private int $timeout;

	/**
	 * Maximum retry attempts for retryable errors.
	 *
	 * @var int
	 */
	private int $max_retries;

	/**
	 * Constructor.
	 *
	 * @param OAuthTokenManager $token_manager OAuth token manager.
	 * @param RateLimiter       $rate_limiter  Rate limiter instance.
	 * @param string            $region        API region (NA, EU, FE).
	 * @param int               $timeout       HTTP timeout in seconds.
	 * @param int               $max_retries   Max retries for retryable errors.
	 */
	public function __construct(
		OAuthTokenManager $token_manager,
		RateLimiter $rate_limiter,
		string $region = 'NA',
		int $timeout = 10,
		int $max_retries = 2
	) {
		$this->token_manager = $token_manager;
		$this->rate_limiter  = $rate_limiter;
		$this->region        = \strtoupper( $region );
		$this->timeout       = $timeout;
		$this->max_retries   = $max_retries;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_type(): string {
		return 'creators';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return $this->token_manager->has_credentials();
	}

	/**
	 * {@inheritDoc}
	 */
	public function test_connection(): array {
		try {
			$marketplace = \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
			$results     = $this->search( 'test', $marketplace, 1 );

			return array(
				'success' => true,
				'message' => \sprintf(
					/* translators: %d: number of products returned */
					\__( 'Connection successful. Returned %d products.', 'frumbik-affiliate-hub' ),
					\count( $results )
				),
			);
		} catch ( ApiException $e ) {
			return array(
				'success' => false,
				'message' => $e->getMessage(),
			);
		}
	}

	/**
	 * {@inheritDoc}
	 */
	public function search( string $keyword, string $marketplace = 'US', int $page = 1 ): array {
		$params = array(
			'keywords'    => $keyword,
			'marketplace' => Marketplace::get_domain( $marketplace ),
			'page'        => $page,
		);

		$data = $this->request( '/v1/products/search', $params, $marketplace );

		$products = array();
		$items    = $data['items'] ?? $data['products'] ?? array();

		foreach ( $items as $item ) {
			$products[] = $this->parse_product( $item, $marketplace );
		}

		return $products;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_items( array $asins, string $marketplace = 'US' ): array {
		$products = array();
		$chunks   = \array_chunk( $asins, self::MAX_ASINS_PER_REQUEST );

		foreach ( $chunks as $chunk ) {
			$params = array(
				'asins'       => \implode( ',', $chunk ),
				'marketplace' => Marketplace::get_domain( $marketplace ),
			);

			$data  = $this->request( '/v1/products', $params, $marketplace );
			$items = $data['items'] ?? $data['products'] ?? array();

			foreach ( $items as $item ) {
				$product = $this->parse_product( $item, $marketplace );
				$products[ $product->asin ] = $product;
			}
		}

		return $products;
	}

	/**
	 * Get products by browse node ID.
	 *
	 * @param string $node_id     Amazon browse node ID.
	 * @param string $marketplace Marketplace code.
	 * @return array Array of Product objects.
	 * @throws ApiException On API error.
	 */
	public function get_browse_node_items( string $node_id, string $marketplace = 'US' ): array {
		$params = array(
			'browseNodeId' => $node_id,
			'marketplace'  => Marketplace::get_domain( $marketplace ),
		);

		$data = $this->request( '/v1/products/browse', $params, $marketplace );

		$products = array();
		$items    = $data['items'] ?? $data['products'] ?? array();

		foreach ( $items as $item ) {
			$products[] = $this->parse_product( $item, $marketplace );
		}

		return $products;
	}

	/**
	 * Make an authenticated GET request to the Creators API.
	 *
	 * Handles:
	 * - Rate limiting (wait before request)
	 * - Bearer token authentication
	 * - 401 retry with forced token refresh
	 * - Retryable error detection
	 * - Request logging
	 *
	 * @param string $path        API path (e.g. '/v1/products/search').
	 * @param array  $params      Query parameters.
	 * @param string $marketplace Marketplace code for logging.
	 * @return array Decoded JSON response.
	 * @throws ApiException On unrecoverable error.
	 */
	private function request( string $path, array $params, string $marketplace = 'US' ): array {
		// C3: Dynamically resolve region from marketplace instead of using fixed $this->region.
		$resolved_region = self::MARKETPLACE_REGION_MAP[ \strtoupper( $marketplace ) ] ?? $this->region;
		$base_url        = self::ENDPOINTS[ $resolved_region ] ?? self::ENDPOINTS['NA'];
		$url             = $base_url . $path;

		// Add query parameters to URL.
		if ( ! empty( $params ) ) {
			$url .= '?' . \http_build_query( $params, '', '&' );
		}

		$attempt        = 0;
		$has_retried_401 = false;

		while ( $attempt <= $this->max_retries ) {
			$start_time = \microtime( true );

			try {
				// Rate limit check before each attempt.
				$this->rate_limiter->wait_if_needed( $marketplace );

				$token = $this->token_manager->get_valid_token();

				$response = \wp_remote_get(
					$url,
					array(
						'timeout' => $this->timeout,
						'headers' => array(
							'Authorization' => 'Bearer ' . $token,
							'Accept'        => 'application/json',
							'User-Agent'    => 'AffiliateHub/' . ( \defined( 'FRUMBIK_VERSION' ) ? FRUMBIK_VERSION : '2.0.0' ) . ' (WordPress)',
						),
					)
				);

				$duration_ms = (int) ( ( \microtime( true ) - $start_time ) * 1000 );

				// Handle WP_Error (connection failure, timeout).
				if ( \is_wp_error( $response ) ) {
					$error_message = $response->get_error_message();
					$this->log_request( $path, $marketplace, 0, $duration_ms, $error_message );

					throw new ApiException(
						'HTTP request failed: ' . $error_message,
						0,
						'ConnectionError',
						''
					);
				}

				$status_code = (int) \wp_remote_retrieve_response_code( $response );
				$body        = \wp_remote_retrieve_body( $response );

				// Success.
				if ( $status_code >= 200 && $status_code < 300 ) {
					$decoded = \json_decode( $body, true );
					if ( ! \is_array( $decoded ) ) {
						$this->log_request( $path, $marketplace, $status_code, $duration_ms );
						throw new ApiException(
							'Invalid JSON response from Creators API.',
							$status_code,
							'InvalidResponse',
							$body
						);
					}

					$item_count = \count( $decoded['items'] ?? $decoded['products'] ?? array() );
					$this->log_request( $path, $marketplace, $status_code, $duration_ms, '', $item_count );

					return $decoded;
				}

				$this->log_request( $path, $marketplace, $status_code, $duration_ms );

				// 401 Unauthorized — refresh token and retry once.
				if ( 401 === $status_code && ! $has_retried_401 ) {
					$has_retried_401 = true;
					$this->token_manager->force_refresh();
					++$attempt;
					continue;
				}

				// Parse error details from response.
				$error_data = \json_decode( $body, true );
				$error_msg  = $error_data['message'] ?? $error_data['error_description'] ?? 'API error';
				$error_code = $error_data['code'] ?? $error_data['error'] ?? 'ApiError';

				$exception = new ApiException(
					\sprintf( 'Creators API error (%d): %s', $status_code, $error_msg ),
					$status_code,
					$error_code,
					$body
				);

				// If retryable and we have attempts left, retry with backoff.
				if ( $exception->is_retryable() && $attempt < $this->max_retries ) {
					++$attempt;
					// Exponential backoff: 1s, 2s, 4s...
					\usleep( (int) ( \pow( 2, $attempt - 1 ) * 1000000 ) );
					continue;
				}

				throw $exception;

			} catch ( ApiException $e ) {
				// If retryable and we have attempts left, retry.
				if ( $e->is_retryable() && $attempt < $this->max_retries ) {
					++$attempt;
					\usleep( (int) ( \pow( 2, $attempt - 1 ) * 1000000 ) );
					continue;
				}
				throw $e;
			}
		}

		// Should not reach here, but safety net.
		throw new ApiException(
			'Max retries exceeded for Creators API request.',
			0,
			'MaxRetriesExceeded'
		);
	}

	/**
	 * Parse raw API product data into a Product model.
	 *
	 * @param array  $data        Raw API product data.
	 * @param string $marketplace Marketplace code.
	 * @return Product
	 */
	private function parse_product( array $data, string $marketplace ): Product {
		$tag = $this->get_partner_tag( $marketplace );

		return Product::from_api( $data, $marketplace, $tag, 'creators' );
	}

	/**
	 * Get the partner tag for a marketplace.
	 *
	 * Checks per-marketplace tags first, then falls back to the PA-API tag.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return string Partner tag.
	 */
	private function get_partner_tag( string $marketplace ): string {
		$tags_json = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );

		if ( '' !== $tags_json ) {
			$tags = \json_decode( $tags_json, true );
			if ( \is_array( $tags ) && ! empty( $tags[ $marketplace ] ) ) {
				return $tags[ $marketplace ];
			}
		}

		// Fallback to the global PA-API partner tag.
		return \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
	}

	/**
	 * Log an API request to the api_log table.
	 *
	 * @param string $endpoint       API endpoint path.
	 * @param string $marketplace    Marketplace code.
	 * @param int    $status         HTTP response code.
	 * @param float  $duration_ms    Request duration in milliseconds.
	 * @param string $error          Error message (empty on success).
	 * @param int    $items_returned Number of items in response.
	 */
	private function log_request(
		string $endpoint,
		string $marketplace,
		int $status,
		float $duration_ms,
		string $error = '',
		int $items_returned = 0
	): void {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_API_LOG;

		$response_message = '' !== $error ? $error : 'OK';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- API log insert, not cacheable.
		$wpdb->insert(
			$table,
			array(
				'api_source'       => 'creators',
				'endpoint'         => \substr( $endpoint, 0, 100 ),
				'marketplace'      => $marketplace,
				'request_params'   => '',
				'response_code'    => $status,
				'response_message' => \substr( $response_message, 0, 255 ),
				'items_returned'   => $items_returned,
				'duration_ms'      => (int) $duration_ms,
				'created_at'       => \gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s' )
		);
	}
}
