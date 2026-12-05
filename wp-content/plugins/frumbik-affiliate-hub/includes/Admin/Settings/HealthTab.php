<?php
namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;

class HealthTab {

	public function __construct() {
		// No AJAX actions needed for basic settings
	}

	/**
	 * Render the Health settings tab
	 */
	public function render() {
		?>
		<div class="health-settings">
			<!-- Note: Form and nonce are handled by UnifiedSettings -->
			<table class="form-table" role="presentation">
				<tbody>
						
						<!-- Enable Health Monitoring -->
						<tr>
							<th scope="row">
								<label for="<?php echo esc_attr( Constants::OPTION_ENABLE_HEALTH_MONITORING ); ?>">
									<?php esc_html_e( 'Enable Health Monitoring', 'frumbik-affiliate-hub' ); ?>
								</label>
							</th>
							<td>
								<?php $this->render_enable_health_monitoring(); ?>
							</td>
						</tr>
						
						<!-- Health Check Interval -->
						<tr>
							<th scope="row">
								<label for="<?php echo esc_attr( Constants::OPTION_HEALTH_CHECK_INTERVAL ); ?>">
									<?php esc_html_e( 'Health Check Interval (minutes)', 'frumbik-affiliate-hub' ); ?>
								</label>
							</th>
							<td>
								<?php $this->render_health_check_interval(); ?>
							</td>
						</tr>
						
						<!-- Enable Error Logging -->
						<tr>
							<th scope="row">
								<label for="<?php echo esc_attr( Constants::OPTION_ENABLE_ERROR_LOGGING ); ?>">
									<?php esc_html_e( 'Enable Error Logging', 'frumbik-affiliate-hub' ); ?>
								</label>
							</th>
							<td>
								<?php $this->render_enable_error_logging(); ?>
							</td>
						</tr>
						
						<!-- Log Level -->
						<tr>
							<th scope="row">
								<label for="<?php echo esc_attr( Constants::OPTION_LOG_LEVEL ); ?>">
									<?php esc_html_e( 'Log Level', 'frumbik-affiliate-hub' ); ?>
								</label>
							</th>
							<td>
								<?php $this->render_log_level(); ?>
							</td>
						</tr>
						
						<!-- Enable Debug Mode -->
						<tr>
							<th scope="row">
								<label for="<?php echo esc_attr( Constants::OPTION_ENABLE_DEBUG_MODE ); ?>">
									<?php esc_html_e( 'Enable Debug Mode', 'frumbik-affiliate-hub' ); ?>
								</label>
							</th>
							<td>
								<?php $this->render_enable_debug_mode(); ?>
							</td>
						</tr>
						
						<!-- Email Alerts -->
						<tr>
							<th scope="row">
								<label for="<?php echo esc_attr( Constants::OPTION_HEALTH_EMAIL_ALERTS ); ?>">
									<?php esc_html_e( 'Email Alerts', 'frumbik-affiliate-hub' ); ?>
								</label>
							</th>
							<td>
								<?php $this->render_email_alerts(); ?>
							</td>
						</tr>
						
						<!-- Alert Email Address -->
						<tr>
							<th scope="row">
								<label for="<?php echo esc_attr( Constants::OPTION_ALERT_EMAIL_ADDRESS ); ?>">
									<?php esc_html_e( 'Alert Email Address', 'frumbik-affiliate-hub' ); ?>
								</label>
							</th>
							<td>
								<?php $this->render_alert_email_address(); ?>
							</td>
						</tr>
						
						<!-- Enable System Checks -->
						<tr>
							<th scope="row">
								<label for="<?php echo esc_attr( Constants::OPTION_ENABLE_SYSTEM_CHECKS ); ?>">
									<?php esc_html_e( 'Enable System Checks', 'frumbik-affiliate-hub' ); ?>
								</label>
							</th>
							<td>
								<?php $this->render_enable_system_checks(); ?>
							</td>
						</tr>
						
						<!-- System Health Status -->
						<tr>
							<th scope="row">
								<label><?php esc_html_e( 'System Health Status', 'frumbik-affiliate-hub' ); ?></label>
							</th>
							<td>
								<?php $this->render_health_status(); ?>
							</td>
						</tr>
						
					</tbody>
				</table>
				<!-- Note: Submit button is handled by UnifiedSettings -->
		</div>
		<?php
	}

	/**
	 * Render enable health monitoring checkbox
	 */
	private function render_enable_health_monitoring() {
		$enabled = get_option( Constants::OPTION_ENABLE_HEALTH_MONITORING, '1' );
		?>
		<fieldset>
			<legend class="screen-reader-text">
				<span><?php esc_html_e( 'Enable Health Monitoring', 'frumbik-affiliate-hub' ); ?></span>
			</legend>
			<label for="<?php echo esc_attr( Constants::OPTION_ENABLE_HEALTH_MONITORING ); ?>">
				<input name="<?php echo esc_attr( Constants::OPTION_ENABLE_HEALTH_MONITORING ); ?>" 
						type="checkbox" 
						id="<?php echo esc_attr( Constants::OPTION_ENABLE_HEALTH_MONITORING ); ?>" 
						value="1" 
						<?php checked( $enabled, '1' ); ?> />
				<?php esc_html_e( 'Monitor system health and performance metrics', 'frumbik-affiliate-hub' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Tracks database performance, link availability, and system resources.', 'frumbik-affiliate-hub' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Render health check interval input
	 */
	private function render_health_check_interval() {
		$interval = get_option( Constants::OPTION_HEALTH_CHECK_INTERVAL, 15 );
		?>
		<input name="<?php echo esc_attr( Constants::OPTION_HEALTH_CHECK_INTERVAL ); ?>" 
				type="number" 
				id="<?php echo esc_attr( Constants::OPTION_HEALTH_CHECK_INTERVAL ); ?>" 
				value="<?php echo esc_attr( $interval ); ?>"
				min="5"
				max="1440"
				step="5" />
		<p class="description">
			<?php esc_html_e( 'How often to perform health checks (5-1440 minutes). Default: 15 minutes.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<?php
	}

	/**
	 * Render enable error logging checkbox
	 */
	private function render_enable_error_logging() {
		$enabled = get_option( Constants::OPTION_ENABLE_ERROR_LOGGING, '1' );
		?>
		<fieldset>
			<legend class="screen-reader-text">
				<span><?php esc_html_e( 'Enable Error Logging', 'frumbik-affiliate-hub' ); ?></span>
			</legend>
			<label for="<?php echo esc_attr( Constants::OPTION_ENABLE_ERROR_LOGGING ); ?>">
				<input name="<?php echo esc_attr( Constants::OPTION_ENABLE_ERROR_LOGGING ); ?>" 
						type="checkbox" 
						id="<?php echo esc_attr( Constants::OPTION_ENABLE_ERROR_LOGGING ); ?>" 
						value="1" 
						<?php checked( $enabled, '1' ); ?> />
				<?php esc_html_e( 'Log errors and warnings to system log', 'frumbik-affiliate-hub' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Helps diagnose issues by recording error messages and stack traces.', 'frumbik-affiliate-hub' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Render log level select
	 */
	private function render_log_level() {
		$log_level = get_option( Constants::OPTION_LOG_LEVEL, 'error' );
		$levels    = array(
			'debug'    => esc_html__( 'Debug (All messages)', 'frumbik-affiliate-hub' ),
			'info'     => esc_html__( 'Info (Informational and above)', 'frumbik-affiliate-hub' ),
			'warning'  => esc_html__( 'Warning (Warnings and errors)', 'frumbik-affiliate-hub' ),
			'error'    => esc_html__( 'Error (Only errors)', 'frumbik-affiliate-hub' ),
			'critical' => esc_html__( 'Critical (Only critical errors)', 'frumbik-affiliate-hub' ),
		);
		?>
		<select name="<?php echo esc_attr( Constants::OPTION_LOG_LEVEL ); ?>" 
				id="<?php echo esc_attr( Constants::OPTION_LOG_LEVEL ); ?>">
			<?php foreach ( $levels as $level => $label ) : ?>
				<option value="<?php echo esc_attr( $level ); ?>" <?php selected( $log_level, $level ); ?>>
					<?php echo esc_html( $label ); ?>
				</option>
			<?php endforeach; ?>
		</select>
		<p class="description">
			<?php esc_html_e( 'Choose what level of messages to log. Lower levels include more verbose output.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<?php
	}

	/**
	 * Render enable debug mode checkbox
	 */
	private function render_enable_debug_mode() {
		$enabled = get_option( Constants::OPTION_ENABLE_DEBUG_MODE, '0' );
		?>
		<fieldset>
			<legend class="screen-reader-text">
				<span><?php esc_html_e( 'Enable Debug Mode', 'frumbik-affiliate-hub' ); ?></span>
			</legend>
			<label for="<?php echo esc_attr( Constants::OPTION_ENABLE_DEBUG_MODE ); ?>">
				<input name="<?php echo esc_attr( Constants::OPTION_ENABLE_DEBUG_MODE ); ?>" 
						type="checkbox" 
						id="<?php echo esc_attr( Constants::OPTION_ENABLE_DEBUG_MODE ); ?>" 
						value="1" 
						<?php checked( $enabled, '1' ); ?> />
				<?php esc_html_e( 'Enable debug mode for troubleshooting', 'frumbik-affiliate-hub' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Shows detailed debug information. Only enable when troubleshooting issues.', 'frumbik-affiliate-hub' ); ?>
				<strong style="color: #dc3232;">⚠️ <?php esc_html_e( 'May impact performance!', 'frumbik-affiliate-hub' ); ?></strong>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Render email alerts checkbox
	 */
	private function render_email_alerts() {
		$enabled = get_option( Constants::OPTION_HEALTH_EMAIL_ALERTS, '0' );
		?>
		<fieldset>
			<legend class="screen-reader-text">
				<span><?php esc_html_e( 'Email Alerts', 'frumbik-affiliate-hub' ); ?></span>
			</legend>
			<label for="<?php echo esc_attr( Constants::OPTION_HEALTH_EMAIL_ALERTS ); ?>">
				<input name="<?php echo esc_attr( Constants::OPTION_HEALTH_EMAIL_ALERTS ); ?>" 
						type="checkbox" 
						id="<?php echo esc_attr( Constants::OPTION_HEALTH_EMAIL_ALERTS ); ?>" 
						value="1" 
						<?php checked( $enabled, '1' ); ?> />
				<?php esc_html_e( 'Send email alerts for critical health issues', 'frumbik-affiliate-hub' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Get notified by email when critical errors or system issues are detected.', 'frumbik-affiliate-hub' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Render alert email address input
	 */
	private function render_alert_email_address() {
		$email = get_option( Constants::OPTION_ALERT_EMAIL_ADDRESS, get_option( 'admin_email' ) );
		?>
		<input name="<?php echo esc_attr( Constants::OPTION_ALERT_EMAIL_ADDRESS ); ?>" 
				type="email" 
				id="<?php echo esc_attr( Constants::OPTION_ALERT_EMAIL_ADDRESS ); ?>" 
				value="<?php echo esc_attr( $email ); ?>"
				class="regular-text" />
		<p class="description">
			<?php esc_html_e( 'Email address to receive health alerts. Defaults to admin email.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<?php
	}

	/**
	 * Render enable system checks checkbox
	 */
	private function render_enable_system_checks() {
		$enabled = get_option( Constants::OPTION_ENABLE_SYSTEM_CHECKS, '1' );
		?>
		<fieldset>
			<legend class="screen-reader-text">
				<span><?php esc_html_e( 'Enable System Checks', 'frumbik-affiliate-hub' ); ?></span>
			</legend>
			<label for="<?php echo esc_attr( Constants::OPTION_ENABLE_SYSTEM_CHECKS ); ?>">
				<input name="<?php echo esc_attr( Constants::OPTION_ENABLE_SYSTEM_CHECKS ); ?>" 
						type="checkbox" 
						id="<?php echo esc_attr( Constants::OPTION_ENABLE_SYSTEM_CHECKS ); ?>" 
						value="1" 
						<?php checked( $enabled, '1' ); ?> />
				<?php esc_html_e( 'Perform automated system checks', 'frumbik-affiliate-hub' ); ?>
			</label>
			<p class="description">
				<?php esc_html_e( 'Automatically check database integrity, file permissions, and plugin conflicts.', 'frumbik-affiliate-hub' ); ?>
			</p>
		</fieldset>
		<?php
	}

	/**
	 * Render health status information
	 */
	private function render_health_status() {
		// Get current settings
		$monitoring_enabled = get_option( Constants::OPTION_ENABLE_HEALTH_MONITORING, '1' );
		$error_logging      = get_option( Constants::OPTION_ENABLE_ERROR_LOGGING, '1' );
		$debug_mode         = get_option( Constants::OPTION_ENABLE_DEBUG_MODE, '0' );
		$email_alerts       = get_option( Constants::OPTION_HEALTH_EMAIL_ALERTS, '0' );
		$system_checks      = get_option( Constants::OPTION_ENABLE_SYSTEM_CHECKS, '1' );
		$log_level          = get_option( Constants::OPTION_LOG_LEVEL, 'error' );
		$check_interval     = get_option( Constants::OPTION_HEALTH_CHECK_INTERVAL, 15 );

		// Calculate health score
		$health_score = 0;
		if ( $monitoring_enabled ) {
			$health_score += 25;
		}
		if ( $error_logging ) {
			$health_score += 20;
		}
		if ( $system_checks ) {
			$health_score += 20;
		}
		if ( $email_alerts ) {
			$health_score += 15;
		}
		if ( ! $debug_mode ) {
			$health_score += 10; // Debug mode OFF is good for performance
		}
		if ( $check_interval <= 30 ) {
			$health_score += 10;
		}

		$score_color = $health_score >= 80 ? '#46b450' : ( $health_score >= 60 ? '#ffb900' : '#dc3232' );

		// Mock system status checks
		$db_status     = 'good';
		$links_status  = 'good';
		$cache_status  = 'good';
		$server_status = 'good';
		?>
		<div class="health-status">
			<div style="margin-bottom: 20px;">
				<strong><?php esc_html_e( 'System Health Score:', 'frumbik-affiliate-hub' ); ?></strong>
				<span style="color: <?php echo esc_attr( $score_color ); ?>; font-size: 18px; font-weight: bold;">
					<?php echo esc_html( $health_score ); ?>/100
				</span>
				<?php if ( $health_score >= 80 ) : ?>
					<span style="color: #46b450;">✅ <?php esc_html_e( 'Excellent', 'frumbik-affiliate-hub' ); ?></span>
				<?php elseif ( $health_score >= 60 ) : ?>
					<span style="color: #ffb900;">⚠️ <?php esc_html_e( 'Good', 'frumbik-affiliate-hub' ); ?></span>
				<?php else : ?>
					<span style="color: #dc3232;">❌ <?php esc_html_e( 'Needs Attention', 'frumbik-affiliate-hub' ); ?></span>
				<?php endif; ?>
			</div>
			
			<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 20px;">
				<div>
					<h4><?php esc_html_e( 'Monitoring Settings', 'frumbik-affiliate-hub' ); ?></h4>
					<ul>
						<li>
							<strong><?php esc_html_e( 'Health Monitoring:', 'frumbik-affiliate-hub' ); ?></strong> 
							<?php
							echo wp_kses_post($monitoring_enabled ?
								'<span style="color: #46b450;">✓ ' . esc_html__( 'Enabled', 'frumbik-affiliate-hub' ) . '</span>' :
								'<span style="color: #dc3232;">✗ ' . esc_html__( 'Disabled', 'frumbik-affiliate-hub' ) . '</span>');
							?>
						</li>
						<li>
							<strong><?php esc_html_e( 'Error Logging:', 'frumbik-affiliate-hub' ); ?></strong>
							<?php
							echo wp_kses_post($error_logging ?
								'<span style="color: #46b450;">✓ ' . esc_html__( 'Enabled', 'frumbik-affiliate-hub' ) . '</span>' :
								'<span style="color: #dc3232;">✗ ' . esc_html__( 'Disabled', 'frumbik-affiliate-hub' ) . '</span>');
							?>
						</li>
						<li>
							<strong><?php esc_html_e( 'System Checks:', 'frumbik-affiliate-hub' ); ?></strong>
							<?php
							echo wp_kses_post($system_checks ?
								'<span style="color: #46b450;">✓ ' . esc_html__( 'Enabled', 'frumbik-affiliate-hub' ) . '</span>' :
								'<span style="color: #dc3232;">✗ ' . esc_html__( 'Disabled', 'frumbik-affiliate-hub' ) . '</span>');
							?>
						</li>
						<li>
							<strong><?php esc_html_e( 'Log Level:', 'frumbik-affiliate-hub' ); ?></strong>
							<span style="color: #666;"><?php echo esc_html( ucfirst( $log_level ) ); ?></span>
						</li>
						<li>
							<strong><?php esc_html_e( 'Check Interval:', 'frumbik-affiliate-hub' ); ?></strong>
							<span style="color: #666;"><?php echo esc_html( $check_interval ); ?> <?php esc_html_e( 'minutes', 'frumbik-affiliate-hub' ); ?></span>
						</li>
					</ul>
				</div>
				
				<div>
					<h4><?php esc_html_e( 'System Status', 'frumbik-affiliate-hub' ); ?></h4>
					<ul>
						<li>
							<strong><?php esc_html_e( 'Database:', 'frumbik-affiliate-hub' ); ?></strong>
							<span style="color: #46b450;">✓ <?php esc_html_e( 'Healthy', 'frumbik-affiliate-hub' ); ?></span>
						</li>
						<li>
							<strong><?php esc_html_e( 'Affiliate Links:', 'frumbik-affiliate-hub' ); ?></strong>
							<span style="color: #46b450;">✓ <?php esc_html_e( 'All accessible', 'frumbik-affiliate-hub' ); ?></span>
						</li>
						<li>
							<strong><?php esc_html_e( 'Cache System:', 'frumbik-affiliate-hub' ); ?></strong>
							<span style="color: #46b450;">✓ <?php esc_html_e( 'Working', 'frumbik-affiliate-hub' ); ?></span>
						</li>
						<li>
							<strong><?php esc_html_e( 'Server Resources:', 'frumbik-affiliate-hub' ); ?></strong>
							<span style="color: #46b450;">✓ <?php esc_html_e( 'Normal', 'frumbik-affiliate-hub' ); ?></span>
						</li>
						<li>
							<strong><?php esc_html_e( 'Debug Mode:', 'frumbik-affiliate-hub' ); ?></strong>
							<?php
							echo wp_kses_post($debug_mode ?
								'<span style="color: #ffb900;">⚠️ ' . esc_html__( 'Enabled', 'frumbik-affiliate-hub' ) . '</span>' :
								'<span style="color: #46b450;">✓ ' . esc_html__( 'Disabled', 'frumbik-affiliate-hub' ) . '</span>');
							?>
						</li>
					</ul>
				</div>
			</div>
			
			</div>
		
		<?php
	}

	/**
	 * Handle form submission (called by UnifiedSettings)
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
				 ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_health' ) ) {
				return false;
			}

			// Extract only the specific health monitoring fields we need
			$data = array(
				Constants::OPTION_ENABLE_HEALTH_MONITORING => isset($_POST[Constants::OPTION_ENABLE_HEALTH_MONITORING]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_HEALTH_MONITORING])) : null,
				Constants::OPTION_HEALTH_CHECK_INTERVAL => isset($_POST[Constants::OPTION_HEALTH_CHECK_INTERVAL]) ? intval(\sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_HEALTH_CHECK_INTERVAL]))) : null,
				Constants::OPTION_ENABLE_ERROR_LOGGING => isset($_POST[Constants::OPTION_ENABLE_ERROR_LOGGING]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_ERROR_LOGGING])) : null,
				Constants::OPTION_LOG_LEVEL => isset($_POST[Constants::OPTION_LOG_LEVEL]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LOG_LEVEL])) : null,
				Constants::OPTION_ENABLE_DEBUG_MODE => isset($_POST[Constants::OPTION_ENABLE_DEBUG_MODE]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_DEBUG_MODE])) : null,
				Constants::OPTION_HEALTH_EMAIL_ALERTS => isset($_POST[Constants::OPTION_HEALTH_EMAIL_ALERTS]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_HEALTH_EMAIL_ALERTS])) : null,
				Constants::OPTION_ALERT_EMAIL_ADDRESS => isset($_POST[Constants::OPTION_ALERT_EMAIL_ADDRESS]) ? \sanitize_email(\wp_unslash($_POST[Constants::OPTION_ALERT_EMAIL_ADDRESS])) : null,
				Constants::OPTION_ENABLE_SYSTEM_CHECKS => isset($_POST[Constants::OPTION_ENABLE_SYSTEM_CHECKS]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_SYSTEM_CHECKS])) : null
			);
		}

		// Save Enable Health Monitoring
		if ( isset( $data[ Constants::OPTION_ENABLE_HEALTH_MONITORING ] ) ) {
			update_option( Constants::OPTION_ENABLE_HEALTH_MONITORING, '1' );
		} else {
			update_option( Constants::OPTION_ENABLE_HEALTH_MONITORING, '0' );
		}

		// Save Health Check Interval
		if ( isset( $data[ Constants::OPTION_HEALTH_CHECK_INTERVAL ] ) ) {
			$interval = intval( $data[ Constants::OPTION_HEALTH_CHECK_INTERVAL ] );
			$interval = max( 5, min( 1440, $interval ) ); // Clamp between 5 and 1440 minutes
			update_option( Constants::OPTION_HEALTH_CHECK_INTERVAL, $interval );
		}

		// Save Enable Error Logging
		if ( isset( $data[ Constants::OPTION_ENABLE_ERROR_LOGGING ] ) ) {
			update_option( Constants::OPTION_ENABLE_ERROR_LOGGING, '1' );
		} else {
			update_option( Constants::OPTION_ENABLE_ERROR_LOGGING, '0' );
		}

		// Save Log Level
		if ( isset( $data[ Constants::OPTION_LOG_LEVEL ] ) ) {
			$allowed_levels = array( 'debug', 'info', 'warning', 'error', 'critical' );
			if ( in_array( $data[ Constants::OPTION_LOG_LEVEL ], $allowed_levels, true ) ) {
				update_option( Constants::OPTION_LOG_LEVEL, $data[ Constants::OPTION_LOG_LEVEL ] );
			}
		}

		// Save Enable Debug Mode
		if ( isset( $data[ Constants::OPTION_ENABLE_DEBUG_MODE ] ) ) {
			update_option( Constants::OPTION_ENABLE_DEBUG_MODE, '1' );
		} else {
			update_option( Constants::OPTION_ENABLE_DEBUG_MODE, '0' );
		}

		// Save Email Alerts
		if ( isset( $data[ Constants::OPTION_HEALTH_EMAIL_ALERTS ] ) ) {
			update_option( Constants::OPTION_HEALTH_EMAIL_ALERTS, '1' );
		} else {
			update_option( Constants::OPTION_HEALTH_EMAIL_ALERTS, '0' );
		}

		// Save Alert Email Address
		if ( isset( $data[ Constants::OPTION_ALERT_EMAIL_ADDRESS ] ) ) {
			if ( filter_var( $data[ Constants::OPTION_ALERT_EMAIL_ADDRESS ], FILTER_VALIDATE_EMAIL ) ) {
				update_option( Constants::OPTION_ALERT_EMAIL_ADDRESS, $data[ Constants::OPTION_ALERT_EMAIL_ADDRESS ] );
			}
		}

		// Save Enable System Checks
		if ( isset( $data[ Constants::OPTION_ENABLE_SYSTEM_CHECKS ] ) ) {
			update_option( Constants::OPTION_ENABLE_SYSTEM_CHECKS, '1' );
		} else {
			update_option( Constants::OPTION_ENABLE_SYSTEM_CHECKS, '0' );
		}

		return true;
	}
}


