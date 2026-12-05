<?php
/**
 * Registry for real, network-specific social adapters.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\Social;

defined( 'ABSPATH' ) || exit;

class AdapterRegistry {
	/**
	 * Get adapters registered by network-specific integrations.
	 *
	 * Adapters are supplied through the filter; no API integration is implied
	 * by the presence of a network name.
	 *
	 * @return AdapterInterface[]
	 */
	public function all() {
		$adapters = apply_filters( 'aah_social_network_adapters', array() );
		if ( ! is_array( $adapters ) ) {
			_doing_it_wrong(
				__METHOD__,
				esc_html__( 'Social network adapters must be provided as an array.', 'ai-affiliate-hub' ),
				AAH_VERSION
			);
			return array();
		}

		$registered = array();
		foreach ( $adapters as $adapter ) {
			if ( ! $adapter instanceof AdapterInterface ) {
				_doing_it_wrong(
					__METHOD__,
					esc_html__( 'Each social network adapter must implement AdapterInterface.', 'ai-affiliate-hub' ),
					AAH_VERSION
				);
				continue;
			}

			$id = sanitize_key( $adapter->get_id() );
			if ( '' === $id || isset( $registered[ $id ] ) ) {
				_doing_it_wrong(
					__METHOD__,
					esc_html__( 'Social network adapter IDs must be non-empty and unique.', 'ai-affiliate-hub' ),
					AAH_VERSION
				);
				continue;
			}

			$registered[ $id ] = $adapter;
		}

		return $registered;
	}

	/**
	 * Find an adapter by its network ID.
	 *
	 * @param string $network_id Network identifier.
	 * @return AdapterInterface|null
	 */
	public function get( $network_id ) {
		$network_id = sanitize_key( $network_id );
		$adapters   = $this->all();

		return isset( $adapters[ $network_id ] ) ? $adapters[ $network_id ] : null;
	}
}
