<?php
/**
 * Amazon API Client Factory
 *
 * Creates the appropriate API client based on available credentials and configuration.
 * Priority: Creators API > PA-API 5 > null (Zero-API handled separately).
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
use Frumbik\AffiliateHub\Modules\AmazonProducts\ZeroApi\ZeroApiProvider;

class ApiClientFactory {

	/**
	 * Create the best available API client.
	 *
	 * Priority: Creators API > PA-API 5 > ZeroApiProvider (manual only).
	 * Returns null only when explicitly forced to a mode with missing credentials.
	 *
	 * @param string|null $force_mode Force a specific mode: 'creators', 'paapi5', 'zero', or null for auto.
	 * @return ApiClientInterface|null Null if forced mode has no credentials.
	 */
	public static function create( ?string $force_mode = null ): ?ApiClientInterface {
		$mode = $force_mode ?? \get_option( Constants::OPTION_AMAZON_API_MODE, 'zero' );

		if ( 'creators' === $mode || 'auto' === $mode ) {
			if ( self::has_creators_credentials() ) {
				return self::create_creators_client();
			}
		}

		if ( 'paapi5' === $mode || 'auto' === $mode ) {
			if ( self::has_paapi_credentials() ) {
				return self::create_paapi5_client();
			}
		}

		// Zero-API mode or no API credentials available.
		if ( 'zero' === $mode || 'auto' === $mode ) {
			return new ZeroApiProvider();
		}

		return null;
	}

	/**
	 * Create a Creators API client with all dependencies.
	 *
	 * @return CreatorsApiClient
	 */
	private static function create_creators_client(): CreatorsApiClient {
		$region      = \get_option( Constants::OPTION_AMAZON_CREATORS_REGION, 'NA' );
		$timeout     = (int) \get_option( Constants::OPTION_AMAZON_API_TIMEOUT, 10 );
		$max_retries = (int) \get_option( Constants::OPTION_AMAZON_API_RETRIES, 2 );

		$token_manager = new OAuthTokenManager( $region );
		$rate_limiter  = new RateLimiter( 1.0 );

		return new CreatorsApiClient(
			$token_manager,
			$rate_limiter,
			$region,
			$timeout,
			$max_retries
		);
	}

	/**
	 * Create a PA-API 5 client with all dependencies.
	 *
	 * @return PaApi5Client
	 */
	private static function create_paapi5_client(): PaApi5Client {
		$timeout     = (int) \get_option( Constants::OPTION_AMAZON_API_TIMEOUT, 10 );
		$max_retries = (int) \get_option( Constants::OPTION_AMAZON_API_RETRIES, 2 );

		$rate_limiter = new RateLimiter( 1.0 );

		return new PaApi5Client(
			$rate_limiter,
			$timeout,
			$max_retries
		);
	}

	/**
	 * Check if Creators API credentials are configured.
	 *
	 * @return bool
	 */
	public static function has_creators_credentials(): bool {
		$encrypted_id     = \get_option( Constants::OPTION_AMAZON_CREATORS_CLIENT_ID, '' );
		$encrypted_secret = \get_option( Constants::OPTION_AMAZON_CREATORS_CLIENT_SECRET, '' );

		if ( '' === $encrypted_id || '' === $encrypted_secret ) {
			return false;
		}

		$encryptor   = new CredentialEncryptor();
		$client_id   = $encryptor->decrypt( $encrypted_id );
		$client_secret = $encryptor->decrypt( $encrypted_secret );

		return false !== $client_id && '' !== $client_id
			&& false !== $client_secret && '' !== $client_secret;
	}

	/**
	 * Check if PA-API 5 credentials are configured.
	 *
	 * @return bool
	 */
	public static function has_paapi_credentials(): bool {
		$encrypted_access = \get_option( Constants::OPTION_AMAZON_PAAPI_ACCESS_KEY, '' );
		$encrypted_secret = \get_option( Constants::OPTION_AMAZON_PAAPI_SECRET_KEY, '' );
		$partner_tag      = \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );

		if ( '' === $encrypted_access || '' === $encrypted_secret || '' === $partner_tag ) {
			return false;
		}

		$encryptor  = new CredentialEncryptor();
		$access_key = $encryptor->decrypt( $encrypted_access );
		$secret_key = $encryptor->decrypt( $encrypted_secret );

		return false !== $access_key && '' !== $access_key
			&& false !== $secret_key && '' !== $secret_key;
	}

	/**
	 * Detect the currently active API mode based on available credentials.
	 *
	 * @return string One of 'creators', 'paapi5', 'zero'.
	 */
	public static function detect_mode(): string {
		if ( self::has_creators_credentials() ) {
			return 'creators';
		}

		if ( self::has_paapi_credentials() ) {
			return 'paapi5';
		}

		return 'zero';
	}
}
