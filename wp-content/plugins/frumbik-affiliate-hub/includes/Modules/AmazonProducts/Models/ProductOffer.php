<?php

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Amazon Product Offer Model
 *
 * Represents a single offer (price/availability) for a product.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Models
 */
class ProductOffer {

	/**
	 * Item condition (e.g. 'New', 'Used').
	 *
	 * @var string
	 */
	public readonly string $condition;

	/**
	 * Offer price as a float.
	 *
	 * @var float
	 */
	public readonly float $price;

	/**
	 * Currency code (e.g. 'USD', 'EUR').
	 *
	 * @var string
	 */
	public readonly string $currency;

	/**
	 * Availability message (e.g. 'In Stock').
	 *
	 * @var string
	 */
	public readonly string $availability;

	/**
	 * Whether this offer is Prime eligible.
	 *
	 * @var bool
	 */
	public readonly bool $is_prime;

	/**
	 * Merchant name.
	 *
	 * @var string
	 */
	public readonly string $merchant;

	/**
	 * Whether the merchant is Amazon itself.
	 *
	 * @var bool
	 */
	public readonly bool $is_amazon;

	/**
	 * Constructor.
	 *
	 * @param array $data Offer data array.
	 */
	public function __construct( array $data ) {
		$this->condition    = (string) ( $data['condition'] ?? 'New' );
		$this->price        = (float) ( $data['price'] ?? 0.0 );
		$this->currency     = (string) ( $data['currency'] ?? 'USD' );
		$this->availability = (string) ( $data['availability'] ?? '' );
		$this->is_prime     = (bool) ( $data['is_prime'] ?? false );
		$this->merchant     = (string) ( $data['merchant'] ?? '' );
		$this->is_amazon    = (bool) ( $data['is_amazon'] ?? false );
	}

	/**
	 * Create a ProductOffer from API response data.
	 *
	 * @param array $data Raw API offer data.
	 * @return self
	 */
	public static function from_api( array $data ): self {
		$merchant_name = $data['MerchantInfo']['Name'] ?? $data['merchant'] ?? '';
		$is_amazon     = stripos( $merchant_name, 'amazon' ) !== false;

		return new self( array(
			'condition'    => $data['Condition']['Value'] ?? $data['condition'] ?? 'New',
			'price'        => (float) ( $data['Price']['Amount'] ?? $data['price'] ?? 0.0 ),
			'currency'     => $data['Price']['Currency'] ?? $data['currency'] ?? 'USD',
			'availability' => $data['Availability']['Message'] ?? $data['availability'] ?? '',
			'is_prime'     => (bool) ( $data['DeliveryInfo']['IsPrimeEligible'] ?? $data['is_prime'] ?? false ),
			'merchant'     => $merchant_name,
			'is_amazon'    => $is_amazon,
		) );
	}

	/**
	 * Convert to array.
	 *
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'condition'    => $this->condition,
			'price'        => $this->price,
			'currency'     => $this->currency,
			'availability' => $this->availability,
			'is_prime'     => $this->is_prime,
			'merchant'     => $this->merchant,
			'is_amazon'    => $this->is_amazon,
		);
	}
}
