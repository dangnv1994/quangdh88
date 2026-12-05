<?php
/**
 * Plugin Name: AI Affiliate Hub
 * Description: A modular foundation for managing affiliate products and AI-assisted content.
 * Version: 0.1.0
 * Requires at least: 6.2
 * Requires PHP: 7.4
 * Text Domain: ai-affiliate-hub
 *
 * @package AiAffiliateHub
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AAH_VERSION', '0.1.0' );
define( 'AAH_FILE', __FILE__ );
define( 'AAH_PATH', plugin_dir_path( __FILE__ ) );
define( 'AAH_URL', plugin_dir_url( __FILE__ ) );

spl_autoload_register(
	static function ( $class ) {
		$prefix = 'AiAffiliateHub\\';
		if ( 0 !== strpos( $class, $prefix ) ) {
			return;
		}

		$relative_class = substr( $class, strlen( $prefix ) );
		$file           = AAH_PATH . 'includes/' . str_replace( '\\', DIRECTORY_SEPARATOR, $relative_class ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( AAH_FILE, array( 'AiAffiliateHub\\Core\\Installer', 'activate' ) );
register_deactivation_hook( AAH_FILE, array( 'AiAffiliateHub\\Core\\Installer', 'deactivate' ) );

add_action(
	'plugins_loaded',
	static function () {
		load_plugin_textdomain( 'ai-affiliate-hub', false, dirname( plugin_basename( AAH_FILE ) ) . '/languages' );
		( new AiAffiliateHub\Core\Plugin() )->init();
	}
);
