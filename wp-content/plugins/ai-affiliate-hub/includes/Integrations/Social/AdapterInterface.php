<?php
/**
 * Contract for an adapter implemented for one specific social network.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\Social;

defined( 'ABSPATH' ) || exit;

interface AdapterInterface {
	/**
	 * Get the stable network identifier.
	 *
	 * @return string
	 */
	public function get_id();

	/**
	 * Get the human-readable network name.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * List supported operations, such as "publish" or "schedule".
	 *
	 * @return string[]
	 */
	public function get_capabilities();
}
