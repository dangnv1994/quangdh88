<?php
/**
 * Amazon PA-API 5.0 Client
 *
 * AWS Signature Version 4 authenticated client for the Amazon Product
 * Advertising API 5.0. Fallback API provider (Creators > PA-API 5 > Zero-API).
 *
 * NOTE: PA-API 5.0 is deprecated as of April 30, 2026. Use Creators API
 * as the primary provider whenever possible.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Api
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\CredentialEncryptor;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;

class PaApi5Client implements ApiClientInterface {

	/**
	 * PA-API 5 host per marketplace code.
	 *
	 * @var array<string, string>
	 */
	private const API_HOSTS = array(
		'US' => 'webservices.amazon.com',
		'CA' => 'webservices.amazon.ca',
		'MX' => 'webservices.amazon.com.mx',
		'BR' => 'webservices.amazon.com.br',
		'UK' => 'webservices.amazon.co.uk',
		'DE' => 'webservices.amazon.de',
		'FR' => 'webservices.amazon.fr',
		'IT' => 'webservices.amazon.it',
		'ES' => 'webservices.amazon.es',
		'NL' => 'webservices.amazon.nl',
		'SE' => 'webservices.amazon.se',
		'PL' => 'webservices.amazon.pl',
		'BE' => 'webservices.amazon.com.be',
		'TR' => 'webservices.amazon.com.tr',
		'EG' => 'webservices.amazon.eg',
		'SA' => 'webservices.amazon.sa',
		'AE' => 'webservices.amazon.ae',
		'IN' => 'webservices.amazon.in',
		'SG' => 'webservices.amazon.sg',
		'AU' => 'webservices.amazon.com.au',
		'JP' => 'webservices.amazon.co.jp',
		'ZA' => 'webservices.amazon.co.za',
	);

	/**
	 * PA-API 5 AWS region per marketplace code.
	 *
	 * @var array<string, string>
	 */
	private const API_REGIONS = array(
		'US' => 'us-east-1',
		'CA' => 'us-east-1',
		'MX' => 'us-east-1',
		'BR' => 'us-east-1',
		'UK' => 'eu-west-1',
		'DE' => 'eu-west-1',
		'FR' => 'eu-west-1',
		'IT' => 'eu-west-1',
		'ES' => 'eu-west-1',
		'NL' => 'eu-west-1',
		'SE' => 'eu-west-1',
		'PL' => 'eu-west-1',
		'BE' => 'eu-west-1',
		'TR' => 'eu-west-1',
		'EG' => 'eu-west-1',
		'SA' => 'eu-west-1',
		'AE' => 'eu-west-1',
		'IN' => 'eu-west-1',
		'SG' => 'us-west-2',
		'AU' => 'us-west-2',
		'JP' => 'us-west-2',
		'ZA' => 'eu-west-1',
	);

	/**
	 * AWS service name for PA-API 5.
	 *
	 * @var string
	 */
	private const SERVICE = 'ProductAdvertisingAPI';

	/**
	 * Maximum ASINs per GetItems request.
	 *
	 * @var int
	 */
	private const MAX_ASINS_PER_REQUEST = 10;

	/**
	 * Resources to request from the API.
	 *
	 * @var string[]
	 */
	private const RESOURCES = array(
		'ItemInfo.Title',
		'ItemInfo.Features',
		'ItemInfo.ByLineInfo',
		'ItemInfo.Classifications',
		'Images.Primary.Large',
		'Images.Variants.Large',
		'Offers.Listings.Price',
		'Offers.Listings.SavingBasis',
		'Offers.Listings.DeliveryInfo.IsPrimeEligible',
		'Offers.Listings.Availability.Message',
		'CustomerReviews.StarRating',
		'CustomerReviews.Count',
	);

	/**
	 * Decrypted PA-API access key.
	 *
	 * @var string
	 */
	private string $access_key;

	/**
	 * Decrypted PA-API secret key.
	 *
	 * @var string
	 */
	private string $secret_key;

	/**
	 * Partner tag (Amazon Associates tracking ID).
	 *
	 * @var string
	 */
	private string $partner_tag;

	/**
	 * Rate limiter instance.
	 *
	 * @var RateLimiter
	 */
	private RateLimiter $rate_limiter;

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
	 * Reads encrypted credentials from wp_options and decrypts them.
	 *
	 * @param RateLimiter $rate_limiter Rate limiter instance.
	 * @param int         $timeout     HTTP timeout in seconds.
	 * @param int         $max_retries Max retries for retryable errors.
	 */
	public function __construct(
		RateLimiter $rate_limiter,
		int $timeout = 10,
		int $max_retries = 2
	) {
		$this->rate_limiter = $rate_limiter;
		$this->timeout      = $timeout;
		$this->max_retries  = $max_retries;

		$encryptor = new CredentialEncryptor();

		$encrypted_access = \get_option( Constants::OPTION_AMAZON_PAAPI_ACCESS_KEY, '' );
		$encrypted_secret = \get_option( Constants::OPTION_AMAZON_PAAPI_SECRET_KEY, '' );

		$decrypted_access  = '' !== $encrypted_access ? $encryptor->decrypt( $encrypted_access ) : '';
		$decrypted_secret  = '' !== $encrypted_secret ? $encryptor->decrypt( $encrypted_secret ) : '';
		$this->access_key  = ( false !== $decrypted_access ) ? (string) $decrypted_access : '';
		$this->secret_key  = ( false !== $decrypted_secret ) ? (string) $decrypted_secret : '';
		$this->partner_tag = \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_type(): string {
		return 'paapi5';
	}

	/**
	 * {@inheritDoc}
	 */
	public function is_available(): bool {
		return '' !== $this->access_key
			&& '' !== $this->secret_key
			&& '' !== $this->partner_tag;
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
					\__( 'PA-API 5 connection successful. Returned %d products.', 'frumbik-affiliate-hub' ),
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
		$host   = $this->get_host( $marketplace );
		$region = $this->get_region( $marketplace );
		$tag    = $this->get_partner_tag( $marketplace );

		$payload = array(
			'Keywords'    => $keyword,
			'SearchIndex' => 'All',
			'ItemCount'   => 10,
			'ItemPage'    => \max( 1, $page ),
			'PartnerTag'  => $tag,
			'PartnerType' => 'Associates',
			'Marketplace' => Marketplace::get_domain( $marketplace ),
			'Resources'   => self::RESOURCES,
		);

		$path     = '/paapi5/searchitems';
		$data     = $this->request( $host, $region, $path, $payload, $marketplace );
		$products = array();

		$items = $data['SearchResult']['Items'] ?? array();
		foreach ( $items as $item ) {
			$products[] = $this->parse_product( $item, $marketplace, $tag );
		}

		return $products;
	}

	/**
	 * {@inheritDoc}
	 */
	public function get_items( array $asins, string $marketplace = 'US' ): array {
		$products = array();
		$chunks   = \array_chunk( $asins, self::MAX_ASINS_PER_REQUEST );

		$host   = $this->get_host( $marketplace );
		$region = $this->get_region( $marketplace );
		$tag    = $this->get_partner_tag( $marketplace );

		foreach ( $chunks as $chunk ) {
			$payload = array(
				'ItemIds'     => \array_values( $chunk ),
				'ItemIdType'  => 'ASIN',
				'PartnerTag'  => $tag,
				'PartnerType' => 'Associates',
				'Marketplace' => Marketplace::get_domain( $marketplace ),
				'Resources'   => self::RESOURCES,
			);

			$path  = '/paapi5/getitems';
			$data  = $this->request( $host, $region, $path, $payload, $marketplace );
			$items = $data['ItemsResult']['Items'] ?? array();

			foreach ( $items as $item ) {
				$product = $this->parse_product( $item, $marketplace, $tag );
				$products[ $product->asin ] = $product;
			}
		}

		return $products;
	}

	/**
	 * Make a signed POST request to PA-API 5.
	 *
	 * Handles:
	 * - Rate limiting (wait before request)
	 * - AWS Signature v4 authentication
	 * - Retryable error detection with exponential backoff
	 * - Request logging
	 *
	 * @param string $host        PA-API host (e.g. 'webservices.amazon.com').
	 * @param string $region      AWS region (e.g. 'us-east-1').
	 * @param string $path        API path (e.g. '/paapi5/searchitems').
	 * @param array  $payload     Request body as associative array.
	 * @param string $marketplace Marketplace code for logging.
	 * @return array Decoded JSON response.
	 * @throws ApiException On unrecoverable error.
	 */
	private function request(
		string $host,
		string $region,
		string $path,
		array $payload,
		string $marketplace
	): array {
		$url          = 'https://' . $host . $path;
		$json_payload = \wp_json_encode( $payload );

		if ( false === $json_payload ) {
			throw new ApiException(
				'Failed to encode PA-API 5 request payload to JSON.',
				0,
				'JsonEncodeError',
				''
			);
		}

		$attempt = 0;

		while ( $attempt <= $this->max_retries ) {
			$start_time = \microtime( true );

			try {
				// Rate limit check before each attempt.
				$this->rate_limiter->wait_if_needed( $marketplace );

				// Sign the request with AWS Signature Version 4.
				$headers = $this->sign_request( 'POST', $path, $json_payload, $host, $region );

				$response = \wp_remote_post(
					$url,
					array(
						'timeout' => $this->timeout,
						'headers' => $headers,
						'body'    => $json_payload,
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

				// Count items returned for logging.
				$decoded    = \json_decode( $body, true );
				$item_count = 0;

				if ( \is_array( $decoded ) ) {
					$item_count = \count( $decoded['SearchResult']['Items'] ?? $decoded['ItemsResult']['Items'] ?? array() );
				}

				$this->log_request( $path, $marketplace, $status_code, $duration_ms, '', $item_count );

				// Success.
				if ( $status_code >= 200 && $status_code < 300 ) {
					if ( ! \is_array( $decoded ) ) {
						throw new ApiException(
							'Invalid JSON response from PA-API 5.',
							$status_code,
							'InvalidResponse',
							$body
						);
					}
					return $decoded;
				}

				// Parse error details from response.
				$error_data = \is_array( $decoded ) ? $decoded : array();
				$error_msg  = $error_data['Errors'][0]['Message']
					?? $error_data['message']
					?? 'PA-API error';
				$error_code = $error_data['Errors'][0]['Code']
					?? $error_data['__type']
					?? 'ApiError';

				$exception = new ApiException(
					\sprintf( 'PA-API 5 error (%d): %s', $status_code, $error_msg ),
					$status_code,
					$error_code,
					$body
				);

				// If retryable and we have attempts left, retry with backoff.
				if ( $exception->is_retryable() && $attempt < $this->max_retries ) {
					++$attempt;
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
			'Max retries exceeded for PA-API 5 request.',
			0,
			'MaxRetriesExceeded'
		);
	}

	/**
	 * Sign a request using AWS Signature Version 4.
	 *
	 * Produces the Authorization header plus required signed headers
	 * for a PA-API 5 POST request.
	 *
	 * @param string $method  HTTP method (always POST for PA-API).
	 * @param string $path    URI path (e.g. '/paapi5/searchitems').
	 * @param string $payload JSON request body.
	 * @param string $host    API hostname.
	 * @param string $region  AWS region.
	 * @return array Associative array of HTTP headers.
	 */
	private function sign_request(
		string $method,
		string $path,
		string $payload,
		string $host,
		string $region
	): array {
		$now       = \gmdate( 'Ymd\THis\Z' );
		$date_only = \substr( $now, 0, 8 );

		$content_type = 'application/json; charset=UTF-8';

		// Derive the target from the path: com.amazon.paapi5.v1.ProductAdvertisingAPIv1.SearchItems
		$operation    = $this->path_to_operation( $path );
		$amz_target   = 'com.amazon.paapi5.v1.ProductAdvertisingAPIv1.' . $operation;

		// Payload hash.
		$payload_hash = \hash( 'sha256', $payload );

		// Signed headers (must be sorted alphabetically).
		$signed_headers = 'content-encoding;content-type;host;x-amz-date;x-amz-target';

		// Canonical headers.
		$canonical_headers  = "content-encoding:amz-1.0\n";
		$canonical_headers .= "content-type:{$content_type}\n";
		$canonical_headers .= "host:{$host}\n";
		$canonical_headers .= "x-amz-date:{$now}\n";
		$canonical_headers .= "x-amz-target:{$amz_target}\n";

		// Canonical request.
		$canonical_request = \implode( "\n", array(
			$method,
			$path,
			'', // Query string (empty for POST).
			$canonical_headers,
			$signed_headers,
			$payload_hash,
		) );

		// Credential scope.
		$credential_scope = $date_only . '/' . $region . '/' . self::SERVICE . '/aws4_request';

		// String to sign.
		$string_to_sign = \implode( "\n", array(
			'AWS4-HMAC-SHA256',
			$now,
			$credential_scope,
			\hash( 'sha256', $canonical_request ),
		) );

		// Derive the signing key.
		$signing_key = $this->derive_signing_key( $date_only, $region );

		// Calculate the signature.
		$signature = \hash_hmac( 'sha256', $string_to_sign, $signing_key );

		// Build Authorization header.
		$authorization = \sprintf(
			'AWS4-HMAC-SHA256 Credential=%s/%s, SignedHeaders=%s, Signature=%s',
			$this->access_key,
			$credential_scope,
			$signed_headers,
			$signature
		);

		return array(
			'Content-Type'     => $content_type,
			'Content-Encoding' => 'amz-1.0',
			'Host'             => $host,
			'X-Amz-Date'       => $now,
			'X-Amz-Target'     => $amz_target,
			'Authorization'    => $authorization,
			'User-Agent'       => 'AffiliateHub/' . ( \defined( 'FRUMBIK_VERSION' ) ? FRUMBIK_VERSION : '2.0.0' ) . ' (WordPress)',
		);
	}

	/**
	 * Derive the AWS Signature v4 signing key.
	 *
	 * key = HMAC-SHA256(
	 *   HMAC-SHA256(
	 *     HMAC-SHA256(
	 *       HMAC-SHA256("AWS4" + secret_key, date),
	 *       region
	 *     ),
	 *     service
	 *   ),
	 *   "aws4_request"
	 * )
	 *
	 * @param string $date_only Date in YYYYMMDD format.
	 * @param string $region    AWS region.
	 * @return string Raw binary signing key.
	 */
	private function derive_signing_key( string $date_only, string $region ): string {
		$k_date    = \hash_hmac( 'sha256', $date_only, 'AWS4' . $this->secret_key, true );
		$k_region  = \hash_hmac( 'sha256', $region, $k_date, true );
		$k_service = \hash_hmac( 'sha256', self::SERVICE, $k_region, true );
		$k_signing = \hash_hmac( 'sha256', 'aws4_request', $k_service, true );

		return $k_signing;
	}

	/**
	 * Convert a PA-API 5 path to an operation name.
	 *
	 * @param string $path API path (e.g. '/paapi5/searchitems').
	 * @return string Operation name (e.g. 'SearchItems').
	 */
	private function path_to_operation( string $path ): string {
		$map = array(
			'/paapi5/searchitems'     => 'SearchItems',
			'/paapi5/getitems'        => 'GetItems',
			'/paapi5/getbrowsenodes'  => 'GetBrowseNodes',
			'/paapi5/getvariations'   => 'GetVariations',
		);

		return $map[ $path ] ?? 'SearchItems';
	}

	/**
	 * Get the PA-API host for a marketplace.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return string API hostname.
	 */
	private function get_host( string $marketplace ): string {
		return self::API_HOSTS[ \strtoupper( $marketplace ) ] ?? self::API_HOSTS['US'];
	}

	/**
	 * Get the AWS region for a marketplace.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return string AWS region code.
	 */
	private function get_region( string $marketplace ): string {
		return self::API_REGIONS[ \strtoupper( $marketplace ) ] ?? self::API_REGIONS['US'];
	}

	/**
	 * Get the partner tag for a marketplace.
	 *
	 * Checks per-marketplace tags first, then falls back to the global PA-API tag.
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

		return $this->partner_tag;
	}

	/**
	 * Parse raw PA-API 5 product data into a Product model.
	 *
	 * @param array  $data        Raw API item data.
	 * @param string $marketplace Marketplace code.
	 * @param string $tag         Partner tag.
	 * @return Product
	 */
	private function parse_product( array $data, string $marketplace, string $tag ): Product {
		return Product::from_api( $data, $marketplace, $tag, 'paapi5' );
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
				'api_source'       => 'paapi5',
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
