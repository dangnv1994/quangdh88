<?php

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Models;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Amazon Product Model
 *
 * Readonly value object representing an Amazon product.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Models
 */
class Product {

	/** @var int Database row ID (0 for unsaved). */
	public readonly int $id;

	/** @var string Amazon Standard Identification Number. */
	public readonly string $asin;

	/** @var string Marketplace code (e.g. 'US', 'DE'). */
	public readonly string $marketplace;

	/** @var string Product title. */
	public readonly string $title;

	/** @var string Product description. */
	public readonly string $description;

	/** @var string Brand name. */
	public readonly string $brand;

	/** @var string Product category / browse node. */
	public readonly string $category;

	/** @var string Primary product image URL. */
	public readonly string $image_url;

	/** @var array<string> Additional image URLs. */
	public readonly array $image_urls;

	/** @var float Current price. */
	public readonly float $current_price;

	/** @var float Original / list price. */
	public readonly float $original_price;

	/** @var string Currency code (e.g. 'USD'). */
	public readonly string $currency;

	/** @var string Availability message. */
	public readonly string $availability;

	/** @var bool Prime eligible. */
	public readonly bool $is_prime;

	/** @var float Star rating (0-5). */
	public readonly float $rating;

	/** @var int Total rating count. */
	public readonly int $rating_count;

	/** @var string Pre-built affiliate URL. */
	public readonly string $affiliate_url;

	/** @var string Amazon Associates partner tag. */
	public readonly string $partner_tag;

	/** @var string API source that fetched this data ('creators', 'paapi5', 'zero', 'manual'). */
	public readonly string $api_source;

	/** @var string|null ISO 8601 datetime of last API fetch. */
	public readonly ?string $last_api_fetch;

	/** @var bool Whether this product was added manually (Zero-API). */
	public readonly bool $is_manual;

	/** @var string|null ISO 8601 datetime when record was created. */
	public readonly ?string $created_at;

	/** @var string|null ISO 8601 datetime when record was last updated. */
	public readonly ?string $updated_at;

	/**
	 * Constructor — use static factories instead of calling directly.
	 *
	 * @param array $data Associative array of product data.
	 */
	public function __construct( array $data ) {
		$this->id             = (int) ( $data['id'] ?? 0 );
		$this->asin           = (string) ( $data['asin'] ?? '' );
		$this->marketplace    = (string) ( $data['marketplace'] ?? 'US' );
		$this->title          = (string) ( $data['title'] ?? '' );
		$this->description    = (string) ( $data['description'] ?? '' );
		$this->brand          = (string) ( $data['brand'] ?? '' );
		$this->category       = (string) ( $data['category'] ?? '' );
		$this->image_url      = (string) ( $data['image_url'] ?? '' );
		$this->image_urls     = (array) ( $data['image_urls'] ?? array() );
		$this->current_price  = (float) ( $data['current_price'] ?? 0.0 );
		$this->original_price = (float) ( $data['original_price'] ?? 0.0 );
		$this->currency       = (string) ( $data['currency'] ?? 'USD' );
		$this->availability   = (string) ( $data['availability'] ?? '' );
		$this->is_prime       = (bool) ( $data['is_prime'] ?? false );
		$this->rating         = (float) ( $data['rating'] ?? 0.0 );
		$this->rating_count   = (int) ( $data['rating_count'] ?? 0 );
		$this->affiliate_url  = (string) ( $data['affiliate_url'] ?? '' );
		$this->partner_tag    = (string) ( $data['partner_tag'] ?? '' );
		$this->api_source     = (string) ( $data['api_source'] ?? 'manual' );
		$this->last_api_fetch = $data['last_api_fetch'] ?? null;
		$this->is_manual      = (bool) ( $data['is_manual'] ?? false );
		$this->created_at     = $data['created_at'] ?? null;
		$this->updated_at     = $data['updated_at'] ?? null;
	}

	/**
	 * Create a Product from a database row object.
	 *
	 * @param object $row Database row from $wpdb->get_row().
	 * @return self
	 */
	public static function from_db( object $row ): self {
		$image_urls = array();
		if ( ! empty( $row->image_urls ) ) {
			$decoded = json_decode( $row->image_urls, true );
			if ( is_array( $decoded ) ) {
				$image_urls = $decoded;
			}
		}

		return new self( array(
			'id'             => $row->id ?? 0,
			'asin'           => $row->asin ?? '',
			'marketplace'    => $row->marketplace ?? 'US',
			'title'          => $row->title ?? '',
			'description'    => $row->description ?? '',
			'brand'          => $row->brand ?? '',
			'category'       => $row->category ?? '',
			'image_url'      => $row->image_url ?? '',
			'image_urls'     => $image_urls,
			'current_price'  => $row->current_price ?? 0.0,
			'original_price' => $row->original_price ?? 0.0,
			'currency'       => $row->currency ?? 'USD',
			'availability'   => $row->availability ?? '',
			'is_prime'       => $row->is_prime ?? false,
			'rating'         => $row->rating ?? 0.0,
			'rating_count'   => $row->rating_count ?? 0,
			'affiliate_url'  => $row->affiliate_url ?? '',
			'partner_tag'    => $row->partner_tag ?? '',
			'api_source'     => $row->api_source ?? 'manual',
			'last_api_fetch' => $row->last_api_fetch ?? null,
			'is_manual'      => $row->is_manual ?? false,
			'created_at'     => $row->created_at ?? null,
			'updated_at'     => $row->updated_at ?? null,
		) );
	}

	/**
	 * Create a Product from raw API response data.
	 *
	 * @param array  $data        Parsed API response for a single item.
	 * @param string $marketplace Marketplace code (e.g. 'US').
	 * @param string $tag         Amazon Associates partner tag.
	 * @param string $source      API source identifier ('creators', 'paapi5').
	 * @return self
	 */
	public static function from_api( array $data, string $marketplace, string $tag, string $source ): self {
		$asin = $data['ASIN'] ?? $data['asin'] ?? '';

		// Extract images — API may return single or array.
		$primary_image = $data['Images']['Primary']['Large']['URL']
			?? $data['image_url']
			?? '';

		$image_urls = array();
		if ( ! empty( $data['Images']['Variants'] ) && is_array( $data['Images']['Variants'] ) ) {
			foreach ( $data['Images']['Variants'] as $variant ) {
				$url = $variant['Large']['URL'] ?? $variant['Medium']['URL'] ?? '';
				if ( $url ) {
					$image_urls[] = $url;
				}
			}
		}

		// Extract pricing from offers.
		$current_price  = (float) ( $data['Offers']['Listings'][0]['Price']['Amount'] ?? $data['current_price'] ?? 0.0 );
		$original_price = (float) ( $data['Offers']['Listings'][0]['SavingBasis']['Amount'] ?? $data['original_price'] ?? 0.0 );
		$currency       = $data['Offers']['Listings'][0]['Price']['Currency'] ?? Marketplace::get_currency( $marketplace );
		$availability   = $data['Offers']['Listings'][0]['Availability']['Message'] ?? $data['availability'] ?? '';
		$is_prime       = (bool) ( $data['Offers']['Listings'][0]['DeliveryInfo']['IsPrimeEligible'] ?? $data['is_prime'] ?? false );

		$domain        = Marketplace::get_domain( $marketplace );
		$affiliate_url = self::make_affiliate_url( $asin, $domain, $tag );

		// Join all features into description (PA-API returns array of bullet points).
		$features = $data['ItemInfo']['Features']['DisplayValues'] ?? array();
		$description = '';
		if ( ! empty( $features ) && \is_array( $features ) ) {
			$description = \implode( ' ', $features );
		}
		if ( '' === $description ) {
			$description = $data['description'] ?? '';
		}

		// Parse CustomerReviews from PA-API 5 nested path.
		$rating       = (float) ( $data['CustomerReviews']['StarRating']['Value'] ?? $data['rating'] ?? 0.0 );
		$rating_count = (int) ( $data['CustomerReviews']['Count']['Value'] ?? $data['rating_count'] ?? 0 );

		return new self( array(
			'id'             => 0,
			'asin'           => $asin,
			'marketplace'    => $marketplace,
			'title'          => $data['ItemInfo']['Title']['DisplayValue'] ?? $data['title'] ?? '',
			'description'    => $description,
			'brand'          => $data['ItemInfo']['ByLineInfo']['Brand']['DisplayValue'] ?? $data['brand'] ?? '',
			'category'       => $data['ItemInfo']['Classifications']['Binding']['DisplayValue'] ?? $data['category'] ?? '',
			'image_url'      => $primary_image,
			'image_urls'     => $image_urls,
			'current_price'  => $current_price,
			'original_price' => $original_price,
			'currency'       => $currency,
			'availability'   => $availability,
			'is_prime'       => $is_prime,
			'rating'         => $rating,
			'rating_count'   => $rating_count,
			'affiliate_url'  => $affiliate_url,
			'partner_tag'    => $tag,
			'api_source'     => $source,
			'last_api_fetch' => \gmdate( 'Y-m-d H:i:s' ),
			'is_manual'      => false,
			'created_at'     => \gmdate( 'Y-m-d H:i:s' ),
			'updated_at'     => \gmdate( 'Y-m-d H:i:s' ),
		) );
	}

	/**
	 * Check whether this product is a stub (placeholder without real data).
	 *
	 * A stub is created when a product is added by ASIN before API enrichment.
	 * Stubs have their title set to the ASIN (or empty) and no API fetch yet.
	 *
	 * @return bool True if the product is a stub.
	 */
	public function is_stub(): bool {
		return ( $this->title === $this->asin || '' === $this->title ) && null === $this->last_api_fetch;
	}

	/**
	 * Check whether the cached price data is fresh (< 24 hours old).
	 *
	 * @return bool True if last_api_fetch is within the last 24 hours.
	 */
	public function is_price_fresh(): bool {
		if ( empty( $this->last_api_fetch ) ) {
			return false;
		}

		$fetched_ts = \strtotime( $this->last_api_fetch . ' UTC' );
		if ( false === $fetched_ts ) {
			return false;
		}

		$age_seconds = \time() - $fetched_ts;

		return $age_seconds < DAY_IN_SECONDS;
	}

	/**
	 * Check whether the product has a discount (original > current).
	 *
	 * @return bool
	 */
	public function has_discount(): bool {
		return $this->original_price > 0.0
			&& $this->current_price > 0.0
			&& $this->original_price > $this->current_price;
	}

	/**
	 * Get the discount percentage (0-100).
	 *
	 * @return int Rounded discount percentage, 0 if no discount.
	 */
	public function get_discount_percent(): int {
		if ( ! $this->has_discount() ) {
			return 0;
		}

		return (int) round(
			( ( $this->original_price - $this->current_price ) / $this->original_price ) * 100
		);
	}

	/**
	 * Build a direct Amazon affiliate URL.
	 *
	 * IMPORTANT: Returns a DIRECT Amazon URL — never use /go/ cloaking (Amazon TOS violation).
	 * Format: https://{domain}/dp/{ASIN}?tag={partner_tag}
	 *
	 * @return string Full affiliate URL.
	 */
	public function build_affiliate_url(): string {
		$domain = Marketplace::get_domain( $this->marketplace );
		$tag    = $this->partner_tag;

		// Fall back to settings-based partner tag when stored tag is empty (C3 fix).
		if ( empty( $tag ) ) {
			$tag = \Frumbik\AffiliateHub\Modules\AmazonProducts\Geo\MarketplaceBridge::get_partner_tag( $this->marketplace );
		}

		return self::make_affiliate_url( $this->asin, $domain, $tag );
	}

	/**
	 * Convert the product to an associative array (for DB insert / JSON).
	 *
	 * @return array
	 */
	public function to_array(): array {
		return array(
			'id'             => $this->id,
			'asin'           => $this->asin,
			'marketplace'    => $this->marketplace,
			'title'          => $this->title,
			'description'    => $this->description,
			'brand'          => $this->brand,
			'category'       => $this->category,
			'image_url'      => $this->image_url,
			'image_urls'     => wp_json_encode( $this->image_urls ),
			'current_price'  => $this->current_price,
			'original_price' => $this->original_price,
			'currency'       => $this->currency,
			'availability'   => $this->availability,
			'is_prime'       => $this->is_prime ? 1 : 0,
			'rating'         => $this->rating,
			'rating_count'   => $this->rating_count,
			'affiliate_url'  => $this->affiliate_url,
			'partner_tag'    => $this->partner_tag,
			'api_source'     => $this->api_source,
			'last_api_fetch' => $this->last_api_fetch,
			'is_manual'      => $this->is_manual ? 1 : 0,
			'created_at'     => $this->created_at,
			'updated_at'     => $this->updated_at,
		);
	}

	/**
	 * Build a direct Amazon affiliate URL from components.
	 *
	 * @param string $asin   ASIN.
	 * @param string $domain Amazon domain.
	 * @param string $tag    Partner tag.
	 * @return string
	 */
	private static function make_affiliate_url( string $asin, string $domain, string $tag ): string {
		if ( empty( $asin ) || empty( $domain ) ) {
			return '';
		}

		$url = 'https://' . $domain . '/dp/' . $asin;

		if ( ! empty( $tag ) ) {
			$url .= '?tag=' . rawurlencode( $tag );
		}

		return $url;
	}
}
