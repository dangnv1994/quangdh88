<?php
/**
 * Plugin Name: Frumbik Affiliate Hub – Affiliate Links, Amazon Product Displays, Click Tracking & Geo-Targeting
 * Plugin URI: https://frumbik.com/AffiliateHub
 * Description: A powerful, modular affiliate link management plugin for WordPress. Easily create, manage, track, and optimize your affiliate links with advanced features and multilingual support.
 * Version: 2.5.2
 * Requires PHP: 8.1
 * Requires at least: 6.2
 * Tested up to: 7.0
 * Author: Mariusz Kobak
 * Author URI: https://frumbik.com
 * Text Domain: frumbik-affiliate-hub
 * Domain Path: /languages/
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package AffiliateHub
 */

// Prevent direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Check for minimum requirements.
if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' .
			sprintf(
			// translators: %s: current PHP version
				esc_html__( 'Affiliate Hub requires PHP 8.1 or higher. Current version: %s', 'frumbik-affiliate-hub' ),
				esc_html( PHP_VERSION )
			) . '</p></div>';
		}
	);
	return;
}

// Check WordPress version.
if ( version_compare( $GLOBALS['wp_version'], '6.2', '<' ) ) {
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-error"><p>' .
			esc_html__( 'Affiliate Hub requires WordPress 6.2 or higher.', 'frumbik-affiliate-hub' ) .
			'</p></div>';
		}
	);
	return;
}

// Memory limit check (-1 means unlimited — never warn there).
$memory_limit       = ini_get( 'memory_limit' );
$memory_limit_bytes = wp_convert_hr_to_bytes( $memory_limit );
if ( $memory_limit_bytes > 0 && $memory_limit_bytes < 134217728 ) { // 128MB.
	add_action(
		'admin_notices',
		function () {
			echo '<div class="notice notice-warning"><p>' .
			sprintf(
			// translators: %s: current PHP memory_limit value (e.g. 128M)
				esc_html__( 'Affiliate Hub recommends at least 128MB of PHP memory. Current limit: %s', 'frumbik-affiliate-hub' ),
				esc_html( ini_get( 'memory_limit' ) )
			) . '</p></div>';
		}
	);
}

// Suppress WordPress.org connection warnings for our plugin.
add_action(
	'init',
	function () {
		// Remove WordPress.org connection error notices on our plugin pages.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check, no data modification.
		if ( isset( $_GET['page'] ) && strpos( sanitize_text_field( wp_unslash( $_GET['page'] ) ), 'frumbik' ) !== false ) {
			// Note: Plugin updater filtering removed for WordPress.org compliance
			// Show informational notice about WordPress.org connection instead

			// Custom notice about WordPress.org connection (informational only).
			add_action(
				'admin_notices',
				function () {
					if ( get_transient( 'frumbik_wp_org_notice_dismissed' ) ) {
						return;
					}

					echo '<div class="notice notice-info is-dismissible" data-dismiss-key="frumbik_wp_org_notice">';
					echo '<p><strong>Affiliate Hub:</strong> ';
					echo esc_html__( 'If you see WordPress.org connection warnings, they don\'t affect this plugin\'s functionality. All features work normally.', 'frumbik-affiliate-hub' );
					echo '</p></div>';

					// Auto-dismiss after showing once
					set_transient( 'frumbik_wp_org_notice_dismissed', true, WEEK_IN_SECONDS );
				}
			);
		}
	}
);

// Define plugin constants
define( 'FRUMBIK_VERSION', '2.5.2' );
define( 'FRUMBIK_FILE', __FILE__ );
define( 'FRUMBIK_PATH', plugin_dir_path( __FILE__ ) );
define( 'FRUMBIK_URL', plugin_dir_url( __FILE__ ) );
define( 'FRUMBIK_BASENAME', plugin_basename( __FILE__ ) );

// Emergency memory handler - only for actual memory errors
register_shutdown_function(
	function () {
		$error = error_get_last();
		if ( $error &&
		E_ERROR === $error['type'] &&
		( false !== strpos( $error['message'], 'memory' ) ||
		false !== strpos( $error['message'], 'Allowed memory size' ) ) ) {
			// Enable safe mode only for real memory errors
			update_option( 'frumbik_safe_mode', true );
		}
	}
);

// Increase memory limit if possible
if ( ini_get( 'memory_limit' ) !== '-1' ) {
	$current_limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
	if ( $current_limit < 268435456 ) { // Less than 256MB.
		wp_raise_memory_limit( '256M' );
	}
}

// Load Composer autoloader for dependencies
if ( file_exists( FRUMBIK_PATH . 'vendor/autoload.php' ) ) {
	try {
		require_once FRUMBIK_PATH . 'vendor/autoload.php';
	} catch ( \Throwable $e ) {
		// Composer autoloader failed (e.g. corrupt build); custom autoloader below will handle Frumbik classes.
		error_log( 'Frumbik Affiliate Hub: Composer autoloader error - ' . $e->getMessage() );
	}
}

// Optimized Autoloader with caching and security improvements
spl_autoload_register(
	function ( $class_name ) {
		// Only handle our namespace
		if ( strpos( $class_name, 'Frumbik\\AffiliateHub\\' ) !== 0 ) {
			return;
		}

		// Prevent infinite loops and cache loaded files
		static $loading      = array();
		static $loaded_files = array(); // Performance cache

		if ( isset( $loading[ $class_name ] ) ) {
			return;
		}

		// Check if already loaded
		if ( isset( $loaded_files[ $class_name ] ) ) {
			return;
		}

		$loading[ $class_name ] = true;

		// Remove namespace prefix and convert to file path
		$class_file  = str_replace( 'Frumbik\\AffiliateHub\\', '', $class_name );
		$class_file  = str_replace( '\\', DIRECTORY_SEPARATOR, $class_file );
		$class_file .= '.php';

		$file_path = FRUMBIK_PATH . 'includes' . DIRECTORY_SEPARATOR . $class_file;

		// Security check: prevent directory traversal
		$real_includes_path = realpath( FRUMBIK_PATH . 'includes' );
		$real_file_path     = realpath( $file_path );

		if ( $real_file_path &&
		strpos( $real_file_path, $real_includes_path ) === 0 &&
		file_exists( $file_path ) ) {
			require_once $file_path;
			$loaded_files[ $class_name ] = true; // Cache success
		}

		unset( $loading[ $class_name ] );
	}
);

// Initialize the plugin with error handling
if ( ! function_exists( 'frumbik_init' ) ) {
function frumbik_init() {
	// Check emergency disable flag.
	if ( get_option( 'frumbik_emergency_disabled' ) ) {
		return;
	}

	// Force disable safe mode if memory is sufficient
	if ( get_option( 'frumbik_safe_mode', false ) ) {
		$memory_limit     = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		$memory_usage     = memory_get_usage( true );
		// memory_limit = -1 means unlimited — treat as "plenty available".
		$available_memory = ( $memory_limit > 0 ) ? $memory_limit - $memory_usage : PHP_INT_MAX;

		// If we have more than 64MB available, disable safe mode
		if ( $available_memory > 67108864 ) { // 64MB
			delete_option( 'frumbik_safe_mode' );
		}
	}

	try {
		if ( class_exists( 'Frumbik\\AffiliateHub\\Core\\Plugin' ) ) {
			Frumbik\AffiliateHub\Core\Plugin::get_instance();

			// Register error handler for critical errors
			register_shutdown_function(
				function () {
					$error = error_get_last();
					if ( $error && in_array( $error['type'], array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR ), true ) ) {
						if ( false !== strpos( $error['file'], 'affiliate-hub' ) ) {
							// Disable plugin temporarily
							update_option( 'frumbik_emergency_disabled', true );
						}
					}
				}
			);
		}
	} catch ( \Exception $e ) {
		update_option( 'frumbik_emergency_disabled', true );
	}
	}
} // End function_exists check.
add_action( 'plugins_loaded', 'frumbik_init' );

// Register privacy policy content for WordPress Privacy Tools (Tools > Privacy Policy).
add_action(
	'admin_init',
	function () {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content = sprintf(
			'<h2>%s</h2><p>%s</p><ul>%s</ul><p>%s</p><ul>%s</ul><p>%s</p>',
			esc_html__( 'Frumbik Affiliate Hub', 'frumbik-affiliate-hub' ),
			esc_html__( 'When the Analytics module is enabled, this plugin records the following data in the local WordPress database for each affiliate link click:', 'frumbik-affiliate-hub' ),
			'<li>' . esc_html__( 'IP address of the visitor', 'frumbik-affiliate-hub' ) . '</li>'
			. '<li>' . esc_html__( 'User-agent string (browser, OS, device type)', 'frumbik-affiliate-hub' ) . '</li>'
			. '<li>' . esc_html__( 'HTTP Referer', 'frumbik-affiliate-hub' ) . '</li>'
			. '<li>' . esc_html__( 'UTM parameters (utm_source, utm_medium, utm_campaign)', 'frumbik-affiliate-hub' ) . '</li>'
			. '<li>' . esc_html__( 'Timestamp of the click', 'frumbik-affiliate-hub' ) . '</li>',
			esc_html__( 'When the Geolocation module is additionally enabled, the visitor IP address is sent to one of the following third-party services to resolve country and city:', 'frumbik-affiliate-hub' ),
			'<li><a href="https://ipapi.co/privacy/" target="_blank" rel="noopener noreferrer">ipapi.co</a> — ' . esc_html__( 'Privacy Policy: https://ipapi.co/privacy/', 'frumbik-affiliate-hub' ) . '</li>'
			. '<li><a href="https://ip-api.com/docs/legal" target="_blank" rel="noopener noreferrer">ip-api.com</a> — ' . esc_html__( 'Terms: https://ip-api.com/docs/legal', 'frumbik-affiliate-hub' ) . '</li>'
			. '<li><a href="https://ipinfo.io/privacy-policy" target="_blank" rel="noopener noreferrer">ipinfo.io</a> — ' . esc_html__( 'Privacy Policy: https://ipinfo.io/privacy-policy', 'frumbik-affiliate-hub' ) . '</li>',
			esc_html__( 'When the Google Analytics 4 module is enabled, affiliate click events (link identifier, page URL, traffic source) are sent to Google Analytics — from the visitor browser via gtag.js, and, if a Measurement Protocol API secret is configured, from the server together with the Google Analytics client identifier read from the visitor cookies. Privacy Policy: https://policies.google.com/privacy', 'frumbik-affiliate-hub' )
		);
		wp_add_privacy_policy_content( 'Frumbik Affiliate Hub', $content );
	}
);

// Ensure DB tables exist on admin init to avoid missing table errors on upgrades
add_action(
	'admin_init',
	function () {
		// Only run on admin pages, not AJAX
		if ( defined( 'DOING_AJAX' ) && DOING_AJAX ) {
			return;
		}

		// Only run for admin users
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Throttle checks - run only once per hour per user session
		$last_check = get_transient( 'frumbik_last_db_check_' . get_current_user_id() );
		if ( $last_check ) {
			return;
		}

		// Run Activator table checks
		if ( class_exists( 'Frumbik\\AffiliateHub\\Core\\Activator' ) ) {
			try {
				\Frumbik\AffiliateHub\Core\Activator::ensure_tables();
			} catch ( \Exception $e ) {
				// Activator table check failed
			}
		}

		// Run DatabaseMigration checks
		if ( class_exists( 'Frumbik\\AffiliateHub\\Core\\DatabaseMigration' ) ) {
			try {
				$migration = new \Frumbik\AffiliateHub\Core\DatabaseMigration();
				$migration->ensure_database();
			} catch ( \Exception $e ) {
				// DatabaseMigration check failed
			}
		}

		// Set throttle transient for 1 hour
		set_transient( 'frumbik_last_db_check_' . get_current_user_id(), time(), HOUR_IN_SECONDS );
	}
);

// Temporary hook to force database check (remove throttle for testing)
add_action(
	'wp_loaded',
	function () {
		// Only for admin users and when explicitly requested
		if ( current_user_can( 'manage_options' ) && isset( $_GET['force_db_check'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'frumbik_force_db_check' ) ) {
			// Clear throttle
			delete_transient( 'frumbik_last_db_check_' . get_current_user_id() );

			// Run checks immediately
			if ( class_exists( 'Frumbik\\AffiliateHub\\Core\\Activator' ) ) {
				try {
					\Frumbik\AffiliateHub\Core\Activator::ensure_tables();
				} catch ( \Exception $e ) {
					// Force Activator check failed
				}
			}

			if ( class_exists( 'Frumbik\\AffiliateHub\\Core\\DatabaseMigration' ) ) {
				try {
					$migration = new \Frumbik\AffiliateHub\Core\DatabaseMigration();
					$migration->ensure_database();
				} catch ( \Exception $e ) {
					// Force DatabaseMigration check failed
				}
			}

			// Show admin notice
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-success"><p>';
					echo esc_html__( 'Affiliate Hub: Database check completed! Check debug logs for details.', 'frumbik-affiliate-hub' );
					echo '</p></div>';
				}
			);
		}
	}
);

// Check emergency disable flag and show admin notice
add_action(
	'admin_init',
	function () {
		if ( get_option( 'frumbik_emergency_disabled' ) ) {
			add_action(
				'admin_notices',
				function () {
					echo '<div class="notice notice-error is-dismissible"><p>' .
					esc_html__( 'Affiliate Hub was automatically disabled due to a critical error. Please check your error logs.', 'frumbik-affiliate-hub' ) .
					'</p><p><a href="' . esc_url( wp_nonce_url( add_query_arg( 'frumbik_reset', 'true' ), 'frumbik_reset' ) ) . '" class="button">' .
					esc_html__( 'Try to re-enable', 'frumbik-affiliate-hub' ) . '</a></p></div>';
				}
			);

			if ( isset( $_GET['frumbik_reset'] ) && current_user_can( 'manage_options' ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) ), 'frumbik_reset' ) ) {
				delete_option( 'frumbik_emergency_disabled' );
				wp_safe_redirect( admin_url( 'plugins.php' ) );
				exit;
			}
		}
	}
);

// Activation hook
if ( ! function_exists( 'frumbik_activate' ) ) {
	function frumbik_activate() {
		if ( class_exists( 'Frumbik\\AffiliateHub\\Core\\Activator' ) ) {
			Frumbik\AffiliateHub\Core\Activator::activate();
		}
	}
}
register_activation_hook( __FILE__, 'frumbik_activate' );

// Deactivation hook
if ( ! function_exists( 'frumbik_deactivate' ) ) {
	function frumbik_deactivate() {
		if ( class_exists( 'Frumbik\\AffiliateHub\\Core\\Deactivator' ) ) {
			Frumbik\AffiliateHub\Core\Deactivator::deactivate();
		}
	}
}
register_deactivation_hook( __FILE__, 'frumbik_deactivate' );

// Uninstall hook
if ( ! function_exists( 'frumbik_uninstall' ) ) {
	function frumbik_uninstall() {
		if ( class_exists( 'Frumbik\\AffiliateHub\\Core\\Uninstaller' ) ) {
			Frumbik\AffiliateHub\Core\Uninstaller::uninstall();
		}
	}
}
register_uninstall_hook( __FILE__, 'frumbik_uninstall' );
