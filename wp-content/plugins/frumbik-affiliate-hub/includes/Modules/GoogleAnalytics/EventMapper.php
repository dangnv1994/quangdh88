<?php
/**
 * GA4 Event Mapper
 *
 * Static utility class for mapping internal click data to GA4 event parameter arrays.
 * Used by front-end JS (parameter names) and potentially server-side Measurement Protocol.
 *
 * @package AffiliateHub
 * @subpackage Modules\GoogleAnalytics
 */

namespace Frumbik\AffiliateHub\Modules\GoogleAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Maps click data to GA4-compatible event parameter arrays.
 */
class EventMapper {

	/**
	 * Maximum length for a GA4 custom event name (Google limit: 40 characters).
	 */
	private const MAX_EVENT_NAME_LENGTH = 40;

	/**
	 * Build GA4 event parameters for an affiliate link click.
	 *
	 * @param array $link_data {
	 *     Affiliate link data.
	 *
	 *     @type int    $link_id      Post ID of the affiliate link.
	 *     @type string $slug         Link slug.
	 *     @type string $destination  Destination URL.
	 *     @type string $title        Link title.
	 *     @type string $category     Primary category name.
	 * }
	 * @return array<string, string|int> GA4 event parameters.
	 */
	public static function affiliate_event( array $link_data ): array {
		return array(
			'event_category' => 'affiliate',
			'link_id'        => isset( $link_data['link_id'] ) ? \absint( $link_data['link_id'] ) : 0,
			'link_slug'      => isset( $link_data['slug'] ) ? \sanitize_text_field( $link_data['slug'] ) : '',
			'link_url'       => isset( $link_data['destination'] ) ? \esc_url_raw( $link_data['destination'] ) : '',
			'link_title'     => isset( $link_data['title'] ) ? \sanitize_text_field( $link_data['title'] ) : '',
			'link_category'  => isset( $link_data['category'] ) ? \sanitize_text_field( $link_data['category'] ) : '',
		);
	}

	/**
	 * Build GA4 event parameters for an Amazon product click.
	 *
	 * @param array $product_data {
	 *     Amazon product data.
	 *
	 *     @type string $asin         Amazon Standard Identification Number.
	 *     @type string $title        Product title.
	 *     @type string $marketplace  Marketplace code (e.g. 'US', 'DE').
	 *     @type string $price        Current product price.
	 *     @type string $currency     Currency code (e.g. 'USD', 'EUR').
	 * }
	 * @return array<string, string|int> GA4 event parameters.
	 */
	public static function amazon_event( array $product_data ): array {
		return array(
			'event_category' => 'amazon',
			'asin'           => isset( $product_data['asin'] ) ? \sanitize_text_field( $product_data['asin'] ) : '',
			'product_title'  => isset( $product_data['title'] ) ? \sanitize_text_field( $product_data['title'] ) : '',
			'marketplace'    => isset( $product_data['marketplace'] ) ? \sanitize_text_field( $product_data['marketplace'] ) : '',
			'price'          => isset( $product_data['price'] ) ? \sanitize_text_field( $product_data['price'] ) : '',
			'currency'       => isset( $product_data['currency'] ) ? \sanitize_text_field( $product_data['currency'] ) : '',
		);
	}

	/**
	 * Sanitize and validate a GA4 custom event name.
	 *
	 * GA4 event names must:
	 * - Start with a letter.
	 * - Contain only letters, numbers, and underscores.
	 * - Be at most 40 characters long.
	 *
	 * @param string $name Raw event name.
	 * @return string Sanitized event name safe for GA4.
	 */
	public static function validate_event_name( string $name ): string {
		// Lowercase and strip non-alphanumeric/underscore characters.
		$name = \strtolower( $name );
		$name = \preg_replace( '/[^a-z0-9_]/', '', $name );

		// Ensure the name starts with a letter.
		$name = \ltrim( $name, '0123456789_' );

		// Truncate to GA4 maximum length.
		$name = \substr( $name, 0, self::MAX_EVENT_NAME_LENGTH );

		// Fallback if name is empty after sanitization.
		if ( '' === $name ) {
			$name = 'custom_event';
		}

		return $name;
	}
}
