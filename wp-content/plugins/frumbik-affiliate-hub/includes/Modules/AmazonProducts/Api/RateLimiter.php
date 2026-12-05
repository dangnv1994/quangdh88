<?php
/**
 * Amazon API Rate Limiter
 *
 * Token-bucket rate limiter using WP transients to enforce minimum intervals
 * between API requests per marketplace.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Api
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Api;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class RateLimiter {

	/**
	 * Minimum seconds between requests to the same marketplace.
	 *
	 * @var float
	 */
	private float $min_interval;

	/**
	 * Transient key prefix.
	 *
	 * @var string
	 */
	private const TRANSIENT_PREFIX = 'frumbik_amz_rl_';

	/**
	 * Transient TTL in seconds — short-lived since we only need recent timestamps.
	 *
	 * @var int
	 */
	private const TRANSIENT_TTL = 10;

	/**
	 * Constructor.
	 *
	 * @param float $min_interval Minimum seconds between requests (default 1.0s for PA-API).
	 */
	public function __construct( float $min_interval = 1.0 ) {
		$this->min_interval = $min_interval;
	}

	/**
	 * Wait (sleep) if needed to respect the rate limit for a marketplace.
	 *
	 * Blocks the current request until the minimum interval has passed since
	 * the last request to this marketplace, then records the new request.
	 *
	 * @param string $marketplace Marketplace code (e.g. 'US').
	 * @return void
	 */
	public function wait_if_needed( string $marketplace ): void {
		$last = $this->get_last_request_time( $marketplace );

		if ( false !== $last ) {
			$elapsed  = \microtime( true ) - $last;
			$wait     = $this->min_interval - $elapsed;

			if ( $wait > 0 ) {
				// usleep takes microseconds.
				\usleep( (int) ( $wait * 1_000_000 ) );
			}
		}

		$this->record_request( $marketplace );
	}

	/**
	 * Check if a request can be made now without waiting.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return bool True if enough time has passed since the last request.
	 */
	public function can_request( string $marketplace ): bool {
		$last = $this->get_last_request_time( $marketplace );

		if ( false === $last ) {
			return true;
		}

		$elapsed = \microtime( true ) - $last;

		return $elapsed >= $this->min_interval;
	}

	/**
	 * Record that a request was made to a marketplace.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return void
	 */
	public function record_request( string $marketplace ): void {
		$key = self::TRANSIENT_PREFIX . \strtolower( $marketplace );
		\set_transient( $key, (string) \microtime( true ), self::TRANSIENT_TTL );
	}

	/**
	 * Get the last request timestamp for a marketplace.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return float|false Timestamp as float, or false if no recent request.
	 */
	private function get_last_request_time( string $marketplace ) {
		$key   = self::TRANSIENT_PREFIX . \strtolower( $marketplace );
		$value = \get_transient( $key );

		if ( false === $value || '' === $value ) {
			return false;
		}

		return (float) $value;
	}
}
