<?php
/**
 * Environment checks shared by plugin components.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Helpers;

defined( 'ABSPATH' ) || exit;

class Environment {
	/**
	 * Check whether WooCommerce is loaded.
	 *
	 * @return bool
	 */
	public static function has_woocommerce() {
		return class_exists( 'WooCommerce' );
	}
}
