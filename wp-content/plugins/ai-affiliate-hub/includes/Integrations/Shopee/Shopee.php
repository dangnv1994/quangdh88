<?php
/**
 * Shopee Affiliate Open API client.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\Shopee;

defined( 'ABSPATH' ) || exit;

class Shopee {
	const API_URL   = 'https://open-api.affiliate.shopee.vn/graphql';
	const PAGE_SIZE = 20;

	/**
	 * List Shopee affiliate offers using the configured Open API credentials.
	 *
	 * @param int $page_offset Product offset.
	 * @return array|\WP_Error Product rows and pagination state.
	 */
	public function list_products( $page_offset = 0 ) {
		$settings = get_option( 'aah_shopee_settings', array() );
		$app_id   = isset( $settings['app_id'] ) ? trim( (string) $settings['app_id'] ) : '';
		$secret   = isset( $settings['secret'] ) ? trim( (string) $settings['secret'] ) : '';

		if ( '' === $app_id || '' === $secret ) {
			return new \WP_Error( 'aah_shopee_not_configured', __( 'Add your Shopee Affiliate Open API App ID and Secret in the Shopee Products settings before loading products.', 'ai-affiliate-hub' ) );
		}

		$page = (int) floor( absint( $page_offset ) / self::PAGE_SIZE ) + 1;
		$query = sprintf(
			'query { productOfferV2(keyword: "", listType: 0, sortType: 1, limit: %d, page: %d) { nodes { itemId shopId productName imageUrl priceMin priceMax commissionRate offerLink } pageInfo { page limit hasNextPage } } }',
			self::PAGE_SIZE,
			$page
		);
		$payload = wp_json_encode( array( 'query' => $query ) );
		if ( ! is_string( $payload ) ) {
			return new \WP_Error( 'aah_shopee_request_encoding_failed', __( 'Could not encode the Shopee API request.', 'ai-affiliate-hub' ) );
		}

		$timestamp = time();
		$signature = hash( 'sha256', $app_id . $timestamp . $payload . $secret );
		$response  = wp_remote_post(
			self::API_URL,
			array(
				'timeout'             => 20,
				'redirection'         => 0,
				'headers'             => array(
					'Content-Type'  => 'application/json',
					'Authorization' => sprintf(
						'SHA256 Credential=%s, Timestamp=%d, Signature=%s',
						$app_id,
						$timestamp,
						$signature
					),
				),
				'body'                => $payload,
				'reject_unsafe_urls'  => true,
			)
		);

		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'aah_shopee_request_failed', sprintf( __( 'Shopee API request failed: %s', 'ai-affiliate-hub' ), $response->get_error_message() ) );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$data   = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( 200 !== $status || ! is_array( $data ) ) {
			return new \WP_Error( 'aah_shopee_response_invalid', sprintf( __( 'Shopee API returned an invalid response (HTTP %d). Check the API settings and try again.', 'ai-affiliate-hub' ), absint( $status ) ) );
		}

		if ( ! empty( $data['errors'] ) ) {
			$message = isset( $data['errors'][0]['message'] ) && is_string( $data['errors'][0]['message'] )
				? sanitize_text_field( $data['errors'][0]['message'] )
				: __( 'Shopee rejected the product list request.', 'ai-affiliate-hub' );
			return new \WP_Error( 'aah_shopee_api_error', $message );
		}

		$nodes = isset( $data['data']['productOfferV2']['nodes'] ) && is_array( $data['data']['productOfferV2']['nodes'] )
			? $data['data']['productOfferV2']['nodes']
			: null;
		if ( ! is_array( $nodes ) ) {
			return new \WP_Error( 'aah_shopee_products_missing', __( 'Shopee returned no product list. Verify your Affiliate Open API access to productOfferV2.', 'ai-affiliate-hub' ) );
		}

		$products = array();
		foreach ( $nodes as $node ) {
			if ( ! is_array( $node ) || empty( $node['productName'] ) || ! is_string( $node['productName'] ) || empty( $node['itemId'] ) || ! is_scalar( $node['itemId'] ) || empty( $node['offerLink'] ) || ! is_string( $node['offerLink'] ) ) {
				continue;
			}

			$offer_url = esc_url_raw( $node['offerLink'], array( 'http', 'https' ) );
			if ( ! $this->is_shopee_url( $offer_url ) ) {
				continue;
			}

			$products[] = array(
				'item_id'         => sanitize_text_field( (string) $node['itemId'] ),
				'shop_id'         => isset( $node['shopId'] ) && is_scalar( $node['shopId'] ) ? sanitize_text_field( (string) $node['shopId'] ) : '',
				'name'            => sanitize_text_field( $node['productName'] ),
				'image_url'       => isset( $node['imageUrl'] ) && is_string( $node['imageUrl'] ) ? esc_url_raw( $node['imageUrl'], array( 'https' ) ) : '',
				'video_url'       => '',
				'video_thumb'     => '',
				'price_min'       => isset( $node['priceMin'] ) && is_scalar( $node['priceMin'] ) ? sanitize_text_field( (string) $node['priceMin'] ) : '',
				'price_max'       => isset( $node['priceMax'] ) && is_scalar( $node['priceMax'] ) ? sanitize_text_field( (string) $node['priceMax'] ) : '',
				'commission_rate' => isset( $node['commissionRate'] ) && is_scalar( $node['commissionRate'] ) ? sanitize_text_field( (string) $node['commissionRate'] ) : '',
				'offer_url'       => $offer_url,
			);
		}

		return array(
			'products'    => $products,
			'has_more'    => isset( $data['data']['productOfferV2']['pageInfo']['hasNextPage'] )
				? (bool) $data['data']['productOfferV2']['pageInfo']['hasNextPage']
				: count( $nodes ) >= self::PAGE_SIZE,
			'total_count' => 0,
		);
	}

	/**
	 * Check that a product link points to a Shopee-owned domain.
	 *
	 * @param string $url URL to validate.
	 * @return bool
	 */
	public function is_shopee_url( $url ) {
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) || ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) ) {
			return false;
		}

		$host = strtolower( $parts['host'] );
		foreach ( array( 'shopee.vn', 'shopee.com', 'shope.ee' ) as $domain ) {
			if ( $host === $domain || ( strlen( $host ) > strlen( $domain ) && substr( $host, -strlen( '.' . $domain ) ) === '.' . $domain ) ) {
				return true;
			}
		}

		return false;
	}
}
