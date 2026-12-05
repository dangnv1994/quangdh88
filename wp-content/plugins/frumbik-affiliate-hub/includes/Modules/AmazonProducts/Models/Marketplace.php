<?php

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Amazon Marketplace Configuration
 *
 * Maps marketplace codes to domains, currencies, and labels.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Models
 */
class Marketplace {

	/**
	 * Marketplace code to domain mapping.
	 *
	 * @var array<string, string>
	 */
	const MARKETPLACE_DOMAINS = array(
		'US' => 'www.amazon.com',
		'UK' => 'www.amazon.co.uk',
		'DE' => 'www.amazon.de',
		'FR' => 'www.amazon.fr',
		'IT' => 'www.amazon.it',
		'ES' => 'www.amazon.es',
		'CA' => 'www.amazon.ca',
		'JP' => 'www.amazon.co.jp',
		'IN' => 'www.amazon.in',
		'AU' => 'www.amazon.com.au',
		'BR' => 'www.amazon.com.br',
		'MX' => 'www.amazon.com.mx',
		'SG' => 'www.amazon.sg',
		'NL' => 'www.amazon.nl',
		'SA' => 'www.amazon.sa',
		'AE' => 'www.amazon.ae',
		'SE' => 'www.amazon.se',
		'PL' => 'www.amazon.pl',
		'BE' => 'www.amazon.com.be',
		'TR' => 'www.amazon.com.tr',
		'EG' => 'www.amazon.eg',
		'ZA' => 'www.amazon.co.za',
	);

	/**
	 * Marketplace code to currency mapping.
	 *
	 * @var array<string, string>
	 */
	const MARKETPLACE_CURRENCIES = array(
		'US' => 'USD',
		'UK' => 'GBP',
		'DE' => 'EUR',
		'FR' => 'EUR',
		'IT' => 'EUR',
		'ES' => 'EUR',
		'CA' => 'CAD',
		'JP' => 'JPY',
		'IN' => 'INR',
		'AU' => 'AUD',
		'BR' => 'BRL',
		'MX' => 'MXN',
		'SG' => 'SGD',
		'NL' => 'EUR',
		'SA' => 'SAR',
		'AE' => 'AED',
		'SE' => 'SEK',
		'PL' => 'PLN',
		'BE' => 'EUR',
		'TR' => 'TRY',
		'EG' => 'EGP',
		'ZA' => 'ZAR',
	);

	/**
	 * Marketplace code to human-readable label mapping.
	 *
	 * @var array<string, string>
	 */
	const MARKETPLACE_LABELS = array(
		'US' => 'Amazon.com (US)',
		'UK' => 'Amazon.co.uk (UK)',
		'DE' => 'Amazon.de (Germany)',
		'FR' => 'Amazon.fr (France)',
		'IT' => 'Amazon.it (Italy)',
		'ES' => 'Amazon.es (Spain)',
		'CA' => 'Amazon.ca (Canada)',
		'JP' => 'Amazon.co.jp (Japan)',
		'IN' => 'Amazon.in (India)',
		'AU' => 'Amazon.com.au (Australia)',
		'BR' => 'Amazon.com.br (Brazil)',
		'MX' => 'Amazon.com.mx (Mexico)',
		'SG' => 'Amazon.sg (Singapore)',
		'NL' => 'Amazon.nl (Netherlands)',
		'SA' => 'Amazon.sa (Saudi Arabia)',
		'AE' => 'Amazon.ae (UAE)',
		'SE' => 'Amazon.se (Sweden)',
		'PL' => 'Amazon.pl (Poland)',
		'BE' => 'Amazon.com.be (Belgium)',
		'TR' => 'Amazon.com.tr (Turkey)',
		'EG' => 'Amazon.eg (Egypt)',
		'ZA' => 'Amazon.co.za (South Africa)',
	);

	/**
	 * Get the domain for a marketplace code.
	 *
	 * @param string $code Marketplace code (e.g. 'US', 'DE').
	 * @return string Domain or empty string if invalid.
	 */
	public static function get_domain( string $code ): string {
		return self::MARKETPLACE_DOMAINS[ strtoupper( $code ) ] ?? '';
	}

	/**
	 * Get the currency for a marketplace code.
	 *
	 * @param string $code Marketplace code.
	 * @return string Currency code or empty string if invalid.
	 */
	public static function get_currency( string $code ): string {
		return self::MARKETPLACE_CURRENCIES[ strtoupper( $code ) ] ?? '';
	}

	/**
	 * Get the human-readable label for a marketplace code.
	 *
	 * @param string $code Marketplace code.
	 * @return string Label or empty string if invalid.
	 */
	public static function get_label( string $code ): string {
		return self::MARKETPLACE_LABELS[ strtoupper( $code ) ] ?? '';
	}

	/**
	 * Get all marketplaces as an array of code => label.
	 *
	 * @return array<string, string>
	 */
	public static function get_all(): array {
		return self::MARKETPLACE_LABELS;
	}

	/**
	 * Check if a marketplace code is valid.
	 *
	 * @param string $code Marketplace code.
	 * @return bool
	 */
	public static function is_valid( string $code ): bool {
		return isset( self::MARKETPLACE_DOMAINS[ strtoupper( $code ) ] );
	}
}
