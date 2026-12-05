<?php
/**
 * Amazon API Exception
 *
 * Custom exception for Amazon API errors with HTTP status, error code,
 * and retryability detection.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Api
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ApiException extends \RuntimeException {

	/**
	 * HTTP status code from the API response.
	 *
	 * @var int
	 */
	private int $http_status;

	/**
	 * API error code string.
	 *
	 * @var string
	 */
	private string $error_code;

	/**
	 * Raw API response body.
	 *
	 * @var string
	 */
	private string $raw_response;

	/**
	 * Constructor.
	 *
	 * @param string          $message       Human-readable error message.
	 * @param int             $http_status   HTTP status code (0 for timeout/connection error).
	 * @param string          $error_code    API error code (e.g. 'TooManyRequests').
	 * @param string          $raw_response  Raw response body for debugging.
	 * @param \Throwable|null $previous      Previous exception for chaining.
	 */
	public function __construct(
		string $message,
		int $http_status = 0,
		string $error_code = '',
		string $raw_response = '',
		?\Throwable $previous = null
	) {
		parent::__construct( $message, $http_status, $previous );

		$this->http_status  = $http_status;
		$this->error_code   = $error_code;
		$this->raw_response = $raw_response;
	}

	/**
	 * Get the HTTP status code.
	 *
	 * @return int
	 */
	public function get_http_status(): int {
		return $this->http_status;
	}

	/**
	 * Get the API error code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->error_code;
	}

	/**
	 * Get the raw response body.
	 *
	 * @return string
	 */
	public function get_raw_response(): string {
		return $this->raw_response;
	}

	/**
	 * Check whether this error is retryable.
	 *
	 * Retryable: 429 (rate limit), 503 (service unavailable),
	 * 504 (gateway timeout), 0 (connection timeout / WP_Error).
	 *
	 * @return bool
	 */
	public function is_retryable(): bool {
		return \in_array( $this->http_status, array( 0, 429, 503, 504 ), true );
	}
}
