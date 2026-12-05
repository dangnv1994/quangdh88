<?php
/**
 * Validate a link entered manually for a selected network.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\Social;

defined( 'ABSPATH' ) || exit;

class ManualLinkAdapter {
	/**
	 * Validate and normalize a manually supplied link.
	 *
	 * This only records the supplied destination. It does not publish to or
	 * communicate with the named social network.
	 *
	 * @param string $network_id Network identifier.
	 * @param string $url        Destination URL.
	 * @param string $title      Optional link title.
	 * @return array|\WP_Error
	 */
	public function normalize( $network_id, $url, $title = '' ) {
		$network_id = sanitize_key( $network_id );
		$url        = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
		$parts      = wp_parse_url( $url );

		if ( '' === $network_id ) {
			return new \WP_Error(
				'aah_invalid_network',
				__( 'A valid network identifier is required.', 'ai-affiliate-hub' )
			);
		}

		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return new \WP_Error(
				'aah_invalid_link',
				__( 'Enter a valid HTTP or HTTPS link.', 'ai-affiliate-hub' )
			);
		}

		return array(
			'network' => $network_id,
			'title'   => sanitize_text_field( $title ),
			'url'     => $url,
			'source'  => 'manual',
		);
	}
}
