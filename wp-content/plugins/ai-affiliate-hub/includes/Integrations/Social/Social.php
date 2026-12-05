<?php
/**
 * Backward-compatible access to social network adapters.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\Social;

defined( 'ABSPATH' ) || exit;

class Social {
	const PROVIDER = 'social';

	/**
	 * Get registered network-specific adapters.
	 *
	 * @return AdapterInterface[]
	 */
	public function get_adapters() {
		return ( new AdapterRegistry() )->all();
	}
}
