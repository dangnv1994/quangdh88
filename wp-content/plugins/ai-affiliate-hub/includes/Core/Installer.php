<?php
/**
 * Plugin activation and deactivation.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Core;

defined( 'ABSPATH' ) || exit;

class Installer {
	/**
	 * Run activation tasks.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( ! Database::install() ) {
			wp_die( esc_html__( 'AI Affiliate Hub could not create its database tables. Check the WordPress database permissions and error log.', 'ai-affiliate-hub' ) );
		}

		add_rewrite_rule( '^go/([^/]+)/?$', 'index.php?aah_affiliate_slug=$matches[1]', 'top' );
		update_option( 'aah_version', AAH_VERSION );
		flush_rewrite_rules();
	}

	/**
	 * Upgrade the schema and rewrite rules for an existing installation.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( Database::SCHEMA_VERSION !== get_option( 'aah_schema_version' ) ) {
			if ( ! Database::install() ) {
				return;
			}
			add_rewrite_rule( '^go/([^/]+)/?$', 'index.php?aah_affiliate_slug=$matches[1]', 'top' );
			flush_rewrite_rules();
		}

		if ( AAH_VERSION !== get_option( 'aah_version' ) ) {
			update_option( 'aah_version', AAH_VERSION );
		}
	}

	/**
	 * Run deactivation tasks.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'aah_shopee_daily_sync' );
		wp_clear_scheduled_hook( 'aah_shopee_daily_sync_batch' );
		flush_rewrite_rules();
	}
}
