<?php
/**
 * OAuth Token Manager
 *
 * Manages Amazon Creators API OAuth 2.0 tokens: storage, retrieval,
 * auto-refresh, and revocation. All tokens are encrypted at rest
 * via CredentialEncryptor.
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

class OAuthTokenManager {

	/**
	 * OAuth 2.0 token endpoint (same for all regions).
	 *
	 * @var string
	 */
	private const TOKEN_ENDPOINT = 'https://api.amazon.com/auth/o2/token';

	/**
	 * Proactive refresh buffer in seconds.
	 * Refresh token if it expires within this window.
	 *
	 * @var int
	 */
	private const REFRESH_BUFFER_SECONDS = 300; // 5 minutes.

	/**
	 * Region code (NA, EU, FE).
	 *
	 * @var string
	 */
	private string $region;

	/**
	 * Credential encryptor instance.
	 *
	 * @var CredentialEncryptor
	 */
	private CredentialEncryptor $encryptor;

	/**
	 * Constructor.
	 *
	 * @param string $region API region code (NA, EU, FE).
	 */
	public function __construct( string $region = 'NA' ) {
		$this->region    = \strtoupper( $region );
		$this->encryptor = new CredentialEncryptor();
	}

	/**
	 * Check if OAuth client credentials are configured.
	 *
	 * @return bool True if both client_id and client_secret exist.
	 */
	public function has_credentials(): bool {
		$client_id     = $this->get_decrypted_option( Constants::OPTION_AMAZON_CREATORS_CLIENT_ID );
		$client_secret = $this->get_decrypted_option( Constants::OPTION_AMAZON_CREATORS_CLIENT_SECRET );

		return '' !== $client_id && '' !== $client_secret;
	}

	/**
	 * Get a valid access token, auto-refreshing if needed.
	 *
	 * @return string Access token.
	 * @throws ApiException If refresh fails or no credentials are configured.
	 */
	public function get_valid_token(): string {
		if ( ! $this->has_credentials() ) {
			throw new ApiException(
				'Amazon Creators API credentials not configured.',
				0,
				'MissingCredentials'
			);
		}

		$access_token = $this->get_decrypted_option( Constants::OPTION_AMAZON_CREATORS_ACCESS_TOKEN );
		$expires_at   = (int) \get_option( Constants::OPTION_AMAZON_CREATORS_TOKEN_EXPIRES, 0 );

		// If we have a token and it's not expiring within the buffer window, return it.
		if ( '' !== $access_token && $expires_at > ( \time() + self::REFRESH_BUFFER_SECONDS ) ) {
			return $access_token;
		}

		// Token missing or expiring soon — refresh it.
		return $this->force_refresh();
	}

	/**
	 * Force a token refresh using the stored refresh token.
	 *
	 * Called automatically on expiry, or manually on 401 response.
	 *
	 * @return string New access token.
	 * @throws ApiException If refresh fails.
	 */
	public function force_refresh(): string {
		$refresh_token = $this->get_decrypted_option( Constants::OPTION_AMAZON_CREATORS_REFRESH_TOKEN );

		if ( '' === $refresh_token ) {
			throw new ApiException(
				'No refresh token available. Re-authorize with Amazon.',
				0,
				'MissingRefreshToken'
			);
		}

		$client_id     = $this->get_decrypted_option( Constants::OPTION_AMAZON_CREATORS_CLIENT_ID );
		$client_secret = $this->get_decrypted_option( Constants::OPTION_AMAZON_CREATORS_CLIENT_SECRET );

		$response = \wp_remote_post(
			self::TOKEN_ENDPOINT,
			array(
				'timeout' => 15,
				'body'    => array(
					'grant_type'    => 'refresh_token',
					'refresh_token' => $refresh_token,
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
				),
				'headers' => array(
					'Content-Type' => 'application/x-www-form-urlencoded',
				),
			)
		);

		if ( \is_wp_error( $response ) ) {
			throw new ApiException(
				'Token refresh failed: ' . $response->get_error_message(),
				0,
				'ConnectionError',
				''
			);
		}

		$status_code = (int) \wp_remote_retrieve_response_code( $response );
		$body        = \wp_remote_retrieve_body( $response );
		$data        = \json_decode( $body, true );

		if ( 200 !== $status_code || ! \is_array( $data ) ) {
			$error_desc = $data['error_description'] ?? $data['error'] ?? 'Unknown error';
			$error_code = $data['error'] ?? 'TokenRefreshError';

			throw new ApiException(
				'Token refresh failed: ' . $error_desc,
				$status_code,
				$error_code,
				$body
			);
		}

		$access_token      = $data['access_token'] ?? '';
		$new_refresh_token = $data['refresh_token'] ?? $refresh_token;
		$expires_in        = (int) ( $data['expires_in'] ?? 3600 );

		if ( '' === $access_token ) {
			throw new ApiException(
				'Token refresh returned empty access token.',
				$status_code,
				'EmptyToken',
				$body
			);
		}

		$this->store_tokens( $access_token, $new_refresh_token, $expires_in );

		return $access_token;
	}

	/**
	 * Store tokens encrypted in WordPress options.
	 *
	 * @param string $access_token  OAuth access token.
	 * @param string $refresh_token OAuth refresh token.
	 * @param int    $expires_in    Token lifetime in seconds.
	 */
	private function store_tokens( string $access_token, string $refresh_token, int $expires_in ): void {
		$expires_at = \time() + $expires_in;

		\update_option(
			Constants::OPTION_AMAZON_CREATORS_ACCESS_TOKEN,
			$this->encryptor->encrypt( $access_token ),
			false // autoload = no.
		);

		\update_option(
			Constants::OPTION_AMAZON_CREATORS_REFRESH_TOKEN,
			$this->encryptor->encrypt( $refresh_token ),
			false
		);

		\update_option(
			Constants::OPTION_AMAZON_CREATORS_TOKEN_EXPIRES,
			$expires_at,
			false
		);
	}

	/**
	 * Revoke / delete stored tokens.
	 *
	 * Used when user disconnects from Amazon or credentials are invalid.
	 */
	public function revoke_token(): void {
		\delete_option( Constants::OPTION_AMAZON_CREATORS_ACCESS_TOKEN );
		\delete_option( Constants::OPTION_AMAZON_CREATORS_REFRESH_TOKEN );
		\delete_option( Constants::OPTION_AMAZON_CREATORS_TOKEN_EXPIRES );
	}

	/**
	 * Decrypt an option value.
	 *
	 * @param string $option_name WordPress option name.
	 * @return string Decrypted value, or empty string on failure.
	 */
	private function get_decrypted_option( string $option_name ): string {
		$encrypted = \get_option( $option_name, '' );

		if ( '' === $encrypted ) {
			return '';
		}

		$decrypted = $this->encryptor->decrypt( $encrypted );

		return \is_string( $decrypted ) ? $decrypted : '';
	}
}
