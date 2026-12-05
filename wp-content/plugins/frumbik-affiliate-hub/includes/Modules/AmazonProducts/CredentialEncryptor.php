<?php
/**
 * Credential Encryptor
 *
 * AES-256-CBC encryption for Amazon API credentials using WordPress auth salt.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CredentialEncryptor {

	/**
	 * Cipher method.
	 *
	 * @var string
	 */
	private const CIPHER = 'aes-256-cbc';

	/**
	 * HMAC hash algorithm.
	 *
	 * @var string
	 */
	private const HMAC_ALGO = 'sha256';

	/**
	 * Get the encryption key derived from WordPress auth salt.
	 *
	 * @return string 32-byte key suitable for AES-256.
	 */
	public static function get_key(): string {
		return \substr( \hash( 'sha256', \wp_salt( 'auth' ), true ), 0, 32 );
	}

	/**
	 * Get the HMAC key derived from WordPress secure_auth salt.
	 *
	 * Uses a separate salt so the HMAC key is independent of the encryption key.
	 *
	 * @return string 32-byte HMAC key.
	 */
	private static function get_hmac_key(): string {
		return \substr( \hash( 'sha256', \wp_salt( 'secure_auth' ), true ), 0, 32 );
	}

	/**
	 * Encrypt a plaintext string.
	 *
	 * Format: base64( IV || ciphertext || HMAC-SHA256(IV || ciphertext) )
	 *
	 * @param string $plaintext The value to encrypt.
	 * @return string Base64-encoded authenticated ciphertext.
	 */
	public function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		$key    = self::get_key();
		$iv_len = \openssl_cipher_iv_length( self::CIPHER );
		$iv     = \openssl_random_pseudo_bytes( $iv_len );

		$encrypted = \openssl_encrypt( $plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );

		if ( false === $encrypted ) {
			return '';
		}

		// Encrypt-then-MAC: HMAC covers both IV and ciphertext.
		$payload = $iv . $encrypted;
		$hmac    = \hash_hmac( self::HMAC_ALGO, $payload, self::get_hmac_key(), true );

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required for encrypted credential storage.
		return \base64_encode( $payload . $hmac );
	}

	/**
	 * Decrypt an encrypted string.
	 *
	 * Verifies HMAC before decrypting (prevents padding oracle attacks).
	 * C5: Legacy fallback without HMAC has been removed — credentials
	 * encrypted without HMAC must be re-entered.
	 *
	 * @param string $encrypted Base64-encoded authenticated ciphertext.
	 * @return string|false Decrypted plaintext or false on failure.
	 */
	public function decrypt( string $encrypted ) {
		if ( '' === $encrypted ) {
			return '';
		}

		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Required for encrypted credential storage.
		$raw = \base64_decode( $encrypted, true );

		if ( false === $raw ) {
			return false;
		}

		$key      = self::get_key();
		$iv_len   = \openssl_cipher_iv_length( self::CIPHER );
		$hmac_len = 32; // SHA-256 produces 32 bytes.

		// Minimum size: IV + at least 1 byte ciphertext + HMAC.
		if ( \strlen( $raw ) <= $iv_len + $hmac_len ) {
			return false;
		}

		$payload       = \substr( $raw, 0, -$hmac_len );
		$expected_hmac = \substr( $raw, -$hmac_len );
		$actual_hmac   = \hash_hmac( self::HMAC_ALGO, $payload, self::get_hmac_key(), true );

		if ( ! \hash_equals( $expected_hmac, $actual_hmac ) ) {
			// HMAC mismatch — data is either corrupted or legacy format without HMAC.
			// C5: Do NOT fall back to decrypting without HMAC verification.
			return false;
		}

		$iv         = \substr( $payload, 0, $iv_len );
		$ciphertext = \substr( $payload, $iv_len );

		return \openssl_decrypt( $ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv );
	}
}
