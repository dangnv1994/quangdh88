<?php
/**
 * Affiliate tracking module.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules\Tracking;

use AiAffiliateHub\Core\Database;
use AiAffiliateHub\Modules\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

class Module extends BaseModule {
	protected function get_id() {
		return 'tracking';
	}

	public function init() {
		parent::init();
		add_action( 'template_redirect', array( $this, 'handle_affiliate_redirect' ), 1 );
		add_action( 'wp', array( $this, 'record_singular_page_view' ) );
	}

	/**
	 * Record a non-unique page view for a singular page.
	 *
	 * No visitor identifier, IP address, or user agent is stored.
	 *
	 * @return void
	 */
	public function record_singular_page_view() {
		if ( is_admin() || is_preview() || is_feed() || ! is_singular() ) {
			return;
		}

		$post_id = get_queried_object_id();
		if ( $post_id && ! Database::record_page_view( $post_id ) ) {
			global $wpdb;
			error_log( 'AI Affiliate Hub: Could not record page view. ' . $wpdb->last_error );
		}
	}

	/**
	 * Record the click and redirect a published affiliate link.
	 *
	 * @return void
	 */
	public function handle_affiliate_redirect() {
		$slug = get_query_var( 'aah_affiliate_slug' );
		if ( ! is_string( $slug ) || '' === $slug ) {
			return;
		}

		$link = get_page_by_path( sanitize_title( $slug ), OBJECT, 'aah_affiliate_link' );
		if ( ! $link instanceof \WP_Post || 'publish' !== $link->post_status ) {
			$this->not_found();
		}

		$url   = esc_url_raw( get_post_meta( $link->ID, '_aah_destination_url', true ), array( 'http', 'https' ) );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			error_log( 'AI Affiliate Hub: Published affiliate link ' . absint( $link->ID ) . ' has an invalid destination URL.' );
			$this->not_found();
		}

		$click_id   = wp_generate_uuid4();
		$referer    = wp_get_referer();
		$source     = 'direct';
		$source_id  = 0;
		$referer_url = is_string( $referer ) ? esc_url_raw( $referer, array( 'http', 'https' ) ) : '';
		$referer_parts = wp_parse_url( $referer_url );

		if ( is_array( $referer_parts ) && ! empty( $referer_parts['host'] ) ) {
			$source = strtolower( sanitize_text_field( $referer_parts['host'] ) );
			$source = substr( $source, 0, 191 );
			$source_id = url_to_postid( $referer_url );
		}

		$recorded = Database::record_click(
			array(
				'click_id'       => $click_id,
				'link_id'        => $link->ID,
				'product_id'     => get_post_meta( $link->ID, '_aah_product_id', true ),
				'source_post_id' => $source_id,
				'traffic_source' => $source,
			)
		);

		if ( ! $recorded ) {
			global $wpdb;
			error_log( 'AI Affiliate Hub: Could not record affiliate click for link ' . absint( $link->ID ) . '. ' . $wpdb->last_error );
		}

		do_action( 'aah_affiliate_click', $click_id, $link, $recorded );

		$redirect_url = apply_filters( 'aah_affiliate_redirect_url', $url, $click_id, $link );
		$redirect_url = is_string( $redirect_url ) ? esc_url_raw( $redirect_url, array( 'http', 'https' ) ) : '';
		$redirect_parts = wp_parse_url( $redirect_url );
		if ( ! is_array( $redirect_parts ) || empty( $redirect_parts['host'] ) || empty( $redirect_parts['scheme'] ) || ! in_array( strtolower( $redirect_parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			error_log( 'AI Affiliate Hub: An affiliate redirect URL filter returned an invalid URL for link ' . absint( $link->ID ) . '; using the saved destination.' );
			$redirect_url = $url;
		}

		wp_redirect( $redirect_url, 302, 'AI Affiliate Hub' );
		exit;
	}

	/**
	 * Return a 404 for an unavailable redirect.
	 *
	 * @return void
	 */
	private function not_found() {
		global $wp_query;

		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
		include get_404_template();
		exit;
	}
}
