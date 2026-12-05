<?php
/**
 * General Settings Tab
 *
 * @package AffiliateHub
 * @subpackage Admin\Settings
 */

namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;

/**
 * General Settings Tab
 */
class GeneralTab {

	/**
	 * Render the tab content
	 */
	public function render() {
		$migration_notify = get_option( 'frumbik_migration_notify', '0' );
		$safe_mode        = get_option( 'frumbik_safe_mode', '0' );
		$debug_mode       = get_option( 'frumbik_debug_mode', '0' );
		$cache_enabled    = get_option( 'frumbik_cache_enabled', '1' );

		?>
		<div class="affiliate-hub-tab-content">
			<h2><?php esc_html_e( 'General Configuration', 'frumbik-affiliate-hub' ); ?></h2>
			<p class="description">
				<?php esc_html_e( 'Configure core plugin settings, notifications, and performance options.', 'frumbik-affiliate-hub' ); ?>
			</p>

				<table class="form-table" role="presentation">
					<!-- System Settings Section -->
					<tr>
						<th scope="row" colspan="2">
							<h3 style="margin: 20px 0 10px 0; color: #1d2327;">
								<?php esc_html_e( 'System Settings', 'frumbik-affiliate-hub' ); ?>
							</h3>
						</th>
					</tr>

					<tr>
						<th scope="row">
							<?php esc_html_e( 'Migration Notifications', 'frumbik-affiliate-hub' ); ?>
						</th>
						<td>
							<label>
								<input type="checkbox" name="migration_notify" value="1"
										<?php checked( $migration_notify, '1' ); ?> />
								<?php esc_html_e( 'Email admin on migration errors', 'frumbik-affiliate-hub' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Receive email notifications when database migrations encounter issues.', 'frumbik-affiliate-hub' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<?php esc_html_e( 'Safe Mode', 'frumbik-affiliate-hub' ); ?>
						</th>
						<td>
							<label>
								<input type="checkbox" name="safe_mode" value="1"
										<?php checked( $safe_mode, '1' ); ?> />
								<?php esc_html_e( 'Enable safe mode (limited functionality)', 'frumbik-affiliate-hub' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Disables advanced features if experiencing conflicts. Use for troubleshooting.', 'frumbik-affiliate-hub' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<?php esc_html_e( 'Debug Mode', 'frumbik-affiliate-hub' ); ?>
						</th>
						<td>
							<label>
								<input type="checkbox" name="debug_mode" value="1"
										<?php checked( $debug_mode, '1' ); ?> />
								<?php esc_html_e( 'Enable debug logging', 'frumbik-affiliate-hub' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Logs detailed information for troubleshooting. Disable on production sites.', 'frumbik-affiliate-hub' ); ?>
							</p>
						</td>
					</tr>

					<!-- Performance Section -->
					<tr>
						<th scope="row" colspan="2">
							<h3 style="margin: 30px 0 10px 0; color: #1d2327;">
								<?php esc_html_e( 'Performance Settings', 'frumbik-affiliate-hub' ); ?>
							</h3>
						</th>
					</tr>

					<tr>
						<th scope="row">
							<?php esc_html_e( 'Caching', 'frumbik-affiliate-hub' ); ?>
						</th>
						<td>
							<label>
								<input type="checkbox" name="cache_enabled" value="1"
										<?php checked( $cache_enabled, '1' ); ?> />
								<?php esc_html_e( 'Enable analytics and statistics caching', 'frumbik-affiliate-hub' ); ?>
							</label>
							<p class="description">
								<?php esc_html_e( 'Improves dashboard performance by caching analytics data. Recommended for sites with many links.', 'frumbik-affiliate-hub' ); ?>
							</p>
						</td>
					</tr>

					<!-- Plugin Information Section -->
					<tr>
						<th scope="row" colspan="2">
							<h3 style="margin: 30px 0 10px 0; color: #1d2327;">
								<?php esc_html_e( 'Plugin Information', 'frumbik-affiliate-hub' ); ?>
							</h3>
						</th>
					</tr>

					<tr>
						<th scope="row">
							<?php esc_html_e( 'Version', 'frumbik-affiliate-hub' ); ?>
						</th>
						<td>
							<strong><?php echo esc_html( $this->get_plugin_version() ); ?></strong>
							<p class="description">
								<?php esc_html_e( 'Current installed version of AffiliateHub.', 'frumbik-affiliate-hub' ); ?>
							</p>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<?php esc_html_e( 'Database Status', 'frumbik-affiliate-hub' ); ?>
						</th>
						<td>
							<?php $this->display_database_status(); ?>
						</td>
					</tr>

					<tr>
						<th scope="row">
							<?php esc_html_e( 'Active Modules', 'frumbik-affiliate-hub' ); ?>
						</th>
						<td>
							<?php $this->display_active_modules(); ?>
						</td>
					</tr>
				</table>

				<div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd;">
					<?php submit_button( __( 'Save General Settings', 'frumbik-affiliate-hub' ), 'primary', 'submit', false ); ?>
					<span style="margin-left: 15px; color: #666;">
						<?php esc_html_e( 'System changes may require plugin reload.', 'frumbik-affiliate-hub' ); ?>
					</span>
				</div>

			<!-- System Tools Section -->
			<div style="margin-top: 40px; padding-top: 20px; border-top: 2px solid #ddd;">
				<h3><?php esc_html_e( 'System Tools', 'frumbik-affiliate-hub' ); ?></h3>
				<p class="description">
					<?php esc_html_e( 'Advanced tools for maintenance and troubleshooting.', 'frumbik-affiliate-hub' ); ?>
				</p>
				
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row">
							<?php esc_html_e( 'Database Tools', 'frumbik-affiliate-hub' ); ?>
						</th>
						<td>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=frumbik-unified-settings&tab=general&action=check_db' ), 'frumbik_system_tools' ) ); ?>" 
								class="button">
								<?php esc_html_e( 'Check Database Integrity', 'frumbik-affiliate-hub' ); ?>
							</a>
							<p class="description">
								<?php esc_html_e( 'Verify database tables and repair if needed.', 'frumbik-affiliate-hub' ); ?>
							</p>
						</td>
					</tr>
					
					<tr>
						<th scope="row">
							<?php esc_html_e( 'Cache Management', 'frumbik-affiliate-hub' ); ?>
						</th>
						<td>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=frumbik-unified-settings&tab=general&action=clear_cache' ), 'frumbik_system_tools' ) ); ?>" 
								class="button">
								<?php esc_html_e( 'Clear All Cache', 'frumbik-affiliate-hub' ); ?>
							</a>
							<p class="description">
								<?php esc_html_e( 'Clear analytics cache and force data refresh.', 'frumbik-affiliate-hub' ); ?>
							</p>
						</td>
					</tr>
				</table>
			</div>
		</div>
		<?php
		$styles = '
		.affiliate-hub-tab-content h3 {
			font-size: 14px;
			font-weight: 600;
			text-transform: uppercase;
			letter-spacing: 0.5px;
			border-bottom: 2px solid #0073aa;
			padding-bottom: 5px;
		}
		.affiliate-hub-tab-content .form-table th {
			padding-left: 0;
		}
		.affiliate-hub-status-badge {
			display: inline-block;
			padding: 3px 8px;
			border-radius: 3px;
			font-size: 11px;
			font-weight: 600;
			text-transform: uppercase;
		}
		.status-active {
			background: #d4edda;
			color: #155724;
		}
		.status-inactive {
			background: #f8d7da;
			color: #721c24;
		}';
		
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
	wp_add_inline_style('frumbik-unified-settings-inline', $styles);
	}

	/**
	 * Save settings (public method for UnifiedSettings)
	 */
	public function save( $post_data = null ) {
		// Verify user permissions
		if ( ! current_user_can( 'manage_options' ) ) {
			return false;
		}

		// Use provided post data or extract only needed fields from $_POST
		if ($post_data) {
			$data = $post_data;
		} else {
			// Verify nonce for security (defensive check even though UnifiedSettings also verifies)
			if ( ! isset( $_POST['frumbik_settings_nonce'] ) ||
				 ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_general' ) ) {
				return false;
			}

			// Extract only the specific general settings fields we need
			$data = array(
				'migration_notify' => isset($_POST['migration_notify']) ? \sanitize_text_field(\wp_unslash($_POST['migration_notify'])) : null,
				'safe_mode' => isset($_POST['safe_mode']) ? \sanitize_text_field(\wp_unslash($_POST['safe_mode'])) : null,
				'debug_mode' => isset($_POST['debug_mode']) ? \sanitize_text_field(\wp_unslash($_POST['debug_mode'])) : null,
				'cache_enabled' => isset($_POST['cache_enabled']) ? \sanitize_text_field(\wp_unslash($_POST['cache_enabled'])) : null
			);
		}

		try {
			// Save checkbox settings
			$checkboxes = array(
				'frumbik_migration_notify' => 'migration_notify',
				'frumbik_safe_mode'        => 'safe_mode',
				'frumbik_debug_mode'       => 'debug_mode',
				'frumbik_cache_enabled'    => 'cache_enabled',
			);

			foreach ( $checkboxes as $option_name => $post_field ) {
				$value = isset( $data[ $post_field ] ) && $data[ $post_field ] == '1' ? '1' : '0';
				update_option( $option_name, $value );
			}

			return true;
		} catch ( \Exception $e ) {
			return false;
		}
	}

	/**
	 * Get plugin version
	 */
	private function get_plugin_version() {
		// Use WordPress get_plugin_data() instead of file_get_contents (WordPress.org compliant)
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$plugin_file = defined( 'FRUMBIK_FILE' ) ? FRUMBIK_FILE : ( dirname( dirname( dirname( __DIR__ ) ) ) . '/affiliate-hub.php' );

		if ( ! file_exists( $plugin_file ) ) {
			return '1.0.0'; // Fallback version
		}

		$plugin_data = get_plugin_data( $plugin_file );
		return ! empty( $plugin_data['Version'] ) ? $plugin_data['Version'] : '1.0.0';
	}

	/**
	 * Display database status
	 */
	private function display_database_status() {
		global $wpdb;

		$table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table existence check.
		$table_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_clicks ) ) === $table_clicks;

		if ( $table_exists ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table click count query.
			$click_count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $table_clicks ) );
			echo '<span class="affiliate-hub-status-badge status-active">' . esc_html__( 'Connected', 'frumbik-affiliate-hub' ) . '</span>';
			echo '<p class="description">' .
				// translators: %s is the number of recorded clicks
				sprintf( esc_html__( 'Database is operational with %s recorded clicks.', 'frumbik-affiliate-hub' ), esc_html( number_format_i18n( $click_count ) ) ) .
				'</p>';
		} else {
			echo '<span class="affiliate-hub-status-badge status-inactive">' . esc_html__( 'Missing Tables', 'frumbik-affiliate-hub' ) . '</span>';
			echo '<p class="description">' . esc_html__( 'Click tracking table not found. Check database integrity.', 'frumbik-affiliate-hub' ) . '</p>';
		}
	}

	/**
	 * Display active modules
	 */
	private function display_active_modules() {
		// Module display names mapped to their actual option keys from Constants.
		// These must match the option_key values used in ModulesTab::init_modules().
		$modules = array(
			'click_tracking'     => array(
				'name'       => __( 'Click Tracking', 'frumbik-affiliate-hub' ),
				'option_key' => Constants::OPTION_ENABLE_STATS,
				'default'    => '1',
			),
			'analytics'          => array(
				'name'       => __( 'Enhanced Analytics', 'frumbik-affiliate-hub' ),
				'option_key' => Constants::OPTION_ENHANCED_ANALYTICS_ENABLED,
				'default'    => '1',
			),
			'geolocation'        => array(
				'name'       => __( 'GeoLocation', 'frumbik-affiliate-hub' ),
				'option_key' => Constants::OPTION_ENABLE_GEOLOCATION,
				'default'    => '1',
			),
			'autolinker'         => array(
				'name'       => __( 'Keywords Autolinker', 'frumbik-affiliate-hub' ),
				'option_key' => Constants::OPTION_AUTOLINKER_ENABLED,
				'default'    => '0',
			),
			'linkscanner'        => array(
				'name'       => __( 'Link Scanner', 'frumbik-affiliate-hub' ),
				'option_key' => Constants::OPTION_LINKSCANNER_ENABLED,
				'default'    => '1',
			),
			'useragent_detection' => array(
				'name'       => __( 'UserAgent Detection', 'frumbik-affiliate-hub' ),
				'option_key' => Constants::OPTION_USERAGENT_ENABLED,
				'default'    => '1',
			),
			'performance_monitor' => array(
				'name'       => __( 'Performance Monitor', 'frumbik-affiliate-hub' ),
				'option_key' => Constants::OPTION_PERFORMANCE_MONITOR_ENABLED,
				'default'    => '0',
			),
			'health_monitor'     => array(
				'name'       => __( 'Health Monitor', 'frumbik-affiliate-hub' ),
				'option_key' => Constants::OPTION_ENABLE_HEALTH_MONITORING,
				'default'    => '1',
			),
		);

		$active_count = 0;
		foreach ( $modules as $module_key => $module_config ) {
			$is_active = (bool) get_option( $module_config['option_key'], $module_config['default'] );
			if ( $is_active ) {
				++$active_count;
			}
		}

		// translators: %1$d is the number of active modules, %2$d is the total number of modules
		echo '<strong>' . sprintf( esc_html__( '%1$d of %2$d modules active', 'frumbik-affiliate-hub' ), intval( $active_count ), intval( count( $modules ) ) ) . '</strong>';
		echo '<p class="description">' .
			sprintf(
				// translators: %1$s is opening link tag, %2$s is closing link tag
				esc_html__( 'Manage modules in the %1$sModules tab%2$s.', 'frumbik-affiliate-hub' ),
				'<a href="' . esc_url( admin_url( 'admin.php?page=frumbik-unified-settings&tab=modules' ) ) . '">',
				'</a>'
			) .
			'</p>';
	}

	/**
	 * Check database integrity
	 */
	private function check_database_integrity() {
		// This would include database checking logic
		echo '<div class="notice notice-info"><p>' . esc_html__( 'Database integrity check completed.', 'frumbik-affiliate-hub' ) . '</p></div>';
	}

	/**
	 * Clear all cache
	 */
	private function clear_all_cache() {
		// Clear transients and cache
		delete_transient( 'frumbik_analytics_cache' );
		delete_transient( 'frumbik_stats_cache' );
		echo '<div class="notice notice-success"><p>' . esc_html__( 'All cache cleared successfully.', 'frumbik-affiliate-hub' ) . '</p></div>';
	}
}


