<?php
/**
 * REST API routes.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\REST;

defined( 'ABSPATH' ) || exit;

class Rest {
	/**
	 * Register REST API hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the plugin status endpoint.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			'ai-affiliate-hub/v1',
			'/status',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_options' );
				},
			)
		);
	}

	/**
	 * Return basic plugin status.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_status() {
		return rest_ensure_response(
			array(
				'version'       => AAH_VERSION,
				'woocommerce'   => class_exists( 'WooCommerce' ),
				'implementation' => 'starter',
			)
		);
	}
}
