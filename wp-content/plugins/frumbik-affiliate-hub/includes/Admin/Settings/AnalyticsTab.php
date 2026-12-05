<?php
namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

class AnalyticsTab {

    public function __construct() {
        // No AJAX actions needed for basic settings
    }

    /**
     * Get real analytics data from database
     */
    private function get_real_analytics_data() {
        global $wpdb;
        
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Check if table exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is safe from WordPress prefix
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_clicks)) == $table_clicks;
        if (!$table_exists) {
            return [
                'total_clicks' => 0,
                'top_link' => 'No data available',
                'top_traffic_source' => 'No data available',
                'top_device' => 'No data available',
                'peak_hours' => 'No data available'
            ];
        }
        
        // Get basic stats for last 30 days
        $thirty_days_ago = gmdate('Y-m-d H:i:s', strtotime('-30 days'));

        // Total clicks
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared aggregate.
        $total_clicks = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM %i WHERE clicked_at >= %s",
            $table_clicks,
            $thirty_days_ago
        ));
        
        // Top performing link
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared aggregate.
        $top_link_result = $wpdb->get_row($wpdb->prepare(
            "SELECT c.link_id, p.post_title, COUNT(*) as clicks
             FROM %i c
             LEFT JOIN %i p ON c.link_id = p.ID
             WHERE c.clicked_at >= %s
             GROUP BY c.link_id
             ORDER BY clicks DESC
             LIMIT 1",
            $table_clicks,
            $wpdb->posts,
            $thirty_days_ago
        ));
        
        $top_link = $top_link_result 
            ? $top_link_result->post_title . ' (' . $top_link_result->clicks . ' clicks)'
            : 'No data available';
        
        // Top traffic source
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared aggregate.
        $top_traffic_result = $wpdb->get_row($wpdb->prepare(
            "SELECT
                CASE
                    WHEN traffic_source IS NOT NULL AND traffic_source != '' THEN traffic_source
                    WHEN referer LIKE %s THEN 'Google Search'
                    WHEN referer LIKE %s THEN 'Facebook'
                    WHEN referer LIKE %s THEN 'Twitter'
                    WHEN referer IS NULL OR referer = '' THEN 'Direct'
                    ELSE 'Other'
                END as source,
                COUNT(*) as clicks,
                ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM %i WHERE clicked_at >= %s), 1) as percentage
             FROM %i
             WHERE clicked_at >= %s
             GROUP BY source
             ORDER BY clicks DESC
             LIMIT 1",
            '%google%',
            '%facebook%',
            '%twitter%',
            $table_clicks,
            $thirty_days_ago,
            $table_clicks,
            $thirty_days_ago
        ));
        
        $top_traffic_source = $top_traffic_result 
            ? $top_traffic_result->source . ' (' . $top_traffic_result->percentage . '%)'
            : 'No data available';
        
        // Top device
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared aggregate.
        $top_device_result = $wpdb->get_row($wpdb->prepare(
            "SELECT device_type, COUNT(*) as clicks,
                    ROUND(COUNT(*) * 100.0 / (SELECT COUNT(*) FROM %i WHERE clicked_at >= %s), 1) as percentage
             FROM %i
             WHERE clicked_at >= %s AND device_type IS NOT NULL AND device_type != ''
             GROUP BY device_type
             ORDER BY clicks DESC
             LIMIT 1",
            $table_clicks,
            $thirty_days_ago,
            $table_clicks,
            $thirty_days_ago
        ));
        
        $top_device = $top_device_result 
            ? $top_device_result->device_type . ' (' . $top_device_result->percentage . '%)'
            : 'No data available';
        
        // Peak hours
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared aggregate.
        $peak_hours_result = $wpdb->get_row($wpdb->prepare(
            "SELECT HOUR(clicked_at) as hour, COUNT(*) as clicks
             FROM %i
             WHERE clicked_at >= %s
             GROUP BY HOUR(clicked_at)
             ORDER BY clicks DESC
             LIMIT 1",
            $table_clicks,
            $thirty_days_ago
        ));

        if ($peak_hours_result && $peak_hours_result->hour !== null) {
            $start_hour = str_pad($peak_hours_result->hour, 2, '0', STR_PAD_LEFT);
            $end_hour = str_pad(($peak_hours_result->hour + 1) % 24, 2, '0', STR_PAD_LEFT);
            $peak_hours = $start_hour . ':00-' . $end_hour . ':00';
        } else {
            $peak_hours = 'No data available';
        }
        
        return [
            'total_clicks' => intval($total_clicks),
            'top_link' => $top_link,
            'top_traffic_source' => $top_traffic_source,
            'top_device' => $top_device,
            'peak_hours' => $peak_hours
        ];
    }

    /**
     * Render the Analytics settings tab
     */
    public function render() {
        ?>
        <div class="analytics-settings">
            <!-- Note: Form and nonce are handled by UnifiedSettings -->

            <div class="notice notice-info inline">
                <p><strong><?php esc_html_e( 'Data Collection Notice', 'frumbik-affiliate-hub' ); ?></strong><br>
                <?php esc_html_e( 'When click tracking is enabled, this plugin stores the following data locally in your WordPress database: visitor IP address, user-agent, HTTP referer, UTM parameters, and click timestamp. No data is sent to external servers unless the Geolocation module is also enabled.', 'frumbik-affiliate-hub' ); ?><br>
                <?php esc_html_e( 'Click tracking is disabled by default. Enable it only after updating your privacy policy.', 'frumbik-affiliate-hub' ); ?></p>
            </div>

            <!-- Module Enable/Disable Section -->
            <div class="module-toggle-section">
                <h3><?php esc_html_e('Enhanced Analytics Module', 'frumbik-affiliate-hub'); ?></h3>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED); ?>">
                                    <?php esc_html_e('Enable Enhanced Analytics', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_enhanced_analytics(); ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <?php 
            $analytics_enabled = get_option(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED, '1');
            if (!$analytics_enabled): 
            ?>
                <div class="notice notice-warning">
                    <p><strong><?php esc_html_e('Enhanced Analytics Module is Disabled', 'frumbik-affiliate-hub'); ?></strong></p>
                    <p><?php esc_html_e('Enable the Enhanced Analytics module above to access advanced analytics features and reporting.', 'frumbik-affiliate-hub'); ?></p>
                    <p><em><?php esc_html_e('Note: Basic click tracking (Enable Statistics) can still work independently.', 'frumbik-affiliate-hub'); ?></em></p>
                </div>
            <?php endif; ?>
            
            <div class="analytics-main-settings"<?php if ( ! $analytics_enabled ) { echo ' style="opacity: 0.5; pointer-events: none;" aria-disabled="true"'; } ?>>
            
            <table class="form-table" role="presentation">
                <tbody>
                        
                        <!-- Enable Stats -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_STATS); ?>">
                                    <?php esc_html_e('Enable Statistics', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_stats(); ?>
                            </td>
                        </tr>
                        
                        <!-- Enable Click Tracking -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_CLICK_TRACKING); ?>">
                                    <?php esc_html_e('Enable Click Tracking', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_click_tracking(); ?>
                            </td>
                        </tr>
                        
                        <!-- Track User Agents -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_TRACK_USER_AGENTS); ?>">
                                    <?php esc_html_e('Track User Agents', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_track_user_agents(); ?>
                            </td>
                        </tr>
                        
                        <!-- Track Referrers -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_TRACK_REFERRERS); ?>">
                                    <?php esc_html_e('Track Referrers', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_track_referrers(); ?>
                            </td>
                        </tr>
                        
                        <!-- Analytics Sampling Rate -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ANALYTICS_SAMPLING_RATE); ?>">
                                    <?php esc_html_e('Analytics Sampling Rate (%)', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_analytics_sampling_rate(); ?>
                            </td>
                        </tr>
                        
                        <!-- Data Retention -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ANALYTICS_RETENTION_DAYS); ?>">
                                    <?php esc_html_e('Data Retention (days)', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_analytics_retention(); ?>
                            </td>
                        </tr>
                        
                        <!-- Exclude Admin Tracking -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_EXCLUDE_ADMIN_TRACKING); ?>">
                                    <?php esc_html_e('Exclude Admin Tracking', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_exclude_admin_tracking(); ?>
                            </td>
                        </tr>
                        
                        <!-- Exclude Scanner Tracking -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_EXCLUDE_SCANNER_TRACKING); ?>">
                                    <?php esc_html_e('Exclude Scanner Tracking', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_exclude_scanner_tracking(); ?>
                            </td>
                        </tr>

                        <!-- Analytics Dashboard -->
                        <tr>
                            <th scope="row">
                                <label><?php esc_html_e('Analytics Dashboard', 'frumbik-affiliate-hub'); ?></label>
                            </th>
                            <td>
                                <?php $this->render_analytics_dashboard(); ?>
                            </td>
                        </tr>
                        
                    </tbody>
                </table>
                <!-- Note: Submit button is handled by UnifiedSettings -->
        </div>

        <?php
        // Google Analytics 4 Integration section.
        $ga_section = new GoogleAnalyticsSection();
        $ga_section->render();

        // Weekly e-mail report (2.5.0) — rendered outside the module-toggle
        // wrapper on purpose: the digest works from raw click data even when
        // the Enhanced Analytics dashboard module is off.
        $this->render_weekly_report_section();
        ?>

        <?php
    }

    /**
     * Weekly e-mail report settings (2.5.0).
     */
    private function render_weekly_report_section() {
        $enabled   = get_option(Constants::OPTION_WEEKLY_REPORT_ENABLED, '0');
        $recipient = get_option(Constants::OPTION_WEEKLY_REPORT_RECIPIENT, '');
        $day       = max(1, min(7, (int) get_option(Constants::OPTION_WEEKLY_REPORT_DAY, 1)));
        $hour      = max(0, min(23, (int) get_option(Constants::OPTION_WEEKLY_REPORT_HOUR, 8)));

        $days = array(
            1 => __('Monday', 'frumbik-affiliate-hub'),
            2 => __('Tuesday', 'frumbik-affiliate-hub'),
            3 => __('Wednesday', 'frumbik-affiliate-hub'),
            4 => __('Thursday', 'frumbik-affiliate-hub'),
            5 => __('Friday', 'frumbik-affiliate-hub'),
            6 => __('Saturday', 'frumbik-affiliate-hub'),
            7 => __('Sunday', 'frumbik-affiliate-hub'),
        );
        ?>
        <h3><?php esc_html_e('Weekly E-mail Report', 'frumbik-affiliate-hub'); ?></h3>
        <p class="description">
            <?php esc_html_e('A weekly digest: clicks vs the previous week, top 10 links, bot share and broken links from the last scan.', 'frumbik-affiliate-hub'); ?>
        </p>
        <table class="form-table" role="presentation">
            <tbody>
                <tr>
                    <th scope="row">
                        <label for="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_ENABLED); ?>">
                            <?php esc_html_e('Enable Report', 'frumbik-affiliate-hub'); ?>
                        </label>
                    </th>
                    <td>
                        <label for="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_ENABLED); ?>">
                            <input name="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_ENABLED); ?>"
                                   type="checkbox"
                                   id="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_ENABLED); ?>"
                                   value="1"
                                   <?php checked($enabled, '1'); ?> />
                            <?php esc_html_e('Send me a weekly analytics summary', 'frumbik-affiliate-hub'); ?>
                        </label>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_RECIPIENT); ?>">
                            <?php esc_html_e('Recipient', 'frumbik-affiliate-hub'); ?>
                        </label>
                    </th>
                    <td>
                        <input name="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_RECIPIENT); ?>"
                               type="email"
                               id="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_RECIPIENT); ?>"
                               value="<?php echo esc_attr($recipient); ?>"
                               class="regular-text"
                               placeholder="<?php echo esc_attr(get_option('admin_email')); ?>" />
                        <p class="description"><?php esc_html_e('Leave empty to use the site admin e-mail.', 'frumbik-affiliate-hub'); ?></p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_DAY); ?>">
                            <?php esc_html_e('Send On', 'frumbik-affiliate-hub'); ?>
                        </label>
                    </th>
                    <td>
                        <select name="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_DAY); ?>"
                                id="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_DAY); ?>">
                            <?php foreach ($days as $day_num => $day_label) : ?>
                                <option value="<?php echo esc_attr($day_num); ?>" <?php selected($day, $day_num); ?>><?php echo esc_html($day_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                        <select name="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_HOUR); ?>"
                                id="<?php echo esc_attr(Constants::OPTION_WEEKLY_REPORT_HOUR); ?>">
                            <?php for ($h = 0; $h < 24; $h++) : ?>
                                <option value="<?php echo esc_attr($h); ?>" <?php selected($hour, $h); ?>><?php echo esc_html(sprintf('%02d:00', $h)); ?></option>
                            <?php endfor; ?>
                        </select>
                        <p class="description">
                            <?php
                            printf(
                                /* translators: %s: site timezone name */
                                esc_html__('Site timezone: %s', 'frumbik-affiliate-hub'),
                                esc_html(wp_timezone_string())
                            );
                            ?>
                        </p>
                    </td>
                </tr>
            </tbody>
        </table>
        <?php
    }

    /**
     * Render enable enhanced analytics checkbox
     */
    private function render_enable_enhanced_analytics() {
        $enabled = get_option(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED, '1');
        ?>
        <label for="<?php echo esc_attr(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED); ?>">
            <input name="<?php echo esc_attr(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED); ?>" 
                   type="checkbox" 
                   id="<?php echo esc_attr(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED); ?>" 
                   value="1" 
                   <?php checked($enabled, '1'); ?>
                   onchange="toggleAnalyticsSettings(this)" />
            <?php esc_html_e('Enable Enhanced Analytics module', 'frumbik-affiliate-hub'); ?>
        </label>
        <p class="description">
            <?php esc_html_e('When enabled, provides advanced analytics dashboard with charts, filtering, exports and comprehensive reporting.', 'frumbik-affiliate-hub'); ?>
        </p>
        
        <?php
        $script = '
        function toggleAnalyticsSettings(checkbox) {
            const settingsDiv = document.querySelector(".analytics-main-settings");
            const warningDiv = document.querySelector(".notice-warning");

            if (checkbox.checked) {
                settingsDiv.style.opacity = "1";
                settingsDiv.style.pointerEvents = "auto";
                settingsDiv.removeAttribute("aria-disabled");
                if (warningDiv) warningDiv.style.display = "none";
            } else {
                settingsDiv.style.opacity = "0.5";
                settingsDiv.style.pointerEvents = "none";
                settingsDiv.setAttribute("aria-disabled", "true");
                if (warningDiv) warningDiv.style.display = "block";
            }
        }';
        
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('frumbik-unified-settings-inline', $script);
    }

    /**
     * Render enable stats checkbox
     */
    private function render_enable_stats() {
        $enabled = get_option(Constants::OPTION_ENABLE_STATS, '1');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enable Statistics', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_STATS); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_ENABLE_STATS); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_ENABLE_STATS); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Enable comprehensive statistics tracking for affiliate links', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Master switch for all analytics features. Turning this off disables all tracking.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render enable click tracking checkbox
     */
    private function render_enable_click_tracking() {
        $enabled = get_option(Constants::OPTION_ENABLE_CLICK_TRACKING, '1');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enable Click Tracking', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_CLICK_TRACKING); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_ENABLE_CLICK_TRACKING); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_ENABLE_CLICK_TRACKING); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Track individual clicks on affiliate links', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Records when and how often each affiliate link is clicked.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render track user agents checkbox
     */
    private function render_track_user_agents() {
        $enabled = get_option(Constants::OPTION_TRACK_USER_AGENTS, '1');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Track User Agents', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_TRACK_USER_AGENTS); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_TRACK_USER_AGENTS); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_TRACK_USER_AGENTS); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Track browser and device information', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Collects browser, device, and operating system data for analytics.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render track referrers checkbox
     */
    private function render_track_referrers() {
        $enabled = get_option(Constants::OPTION_TRACK_REFERRERS, '1');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Track Referrers', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_TRACK_REFERRERS); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_TRACK_REFERRERS); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_TRACK_REFERRERS); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Track referrer sources and traffic origins', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Identifies where your traffic is coming from (search engines, social media, etc.).', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render analytics sampling rate input
     */
    private function render_analytics_sampling_rate() {
        $rate = get_option(Constants::OPTION_ANALYTICS_SAMPLING_RATE, 100);
        ?>
        <input name="<?php echo esc_attr(Constants::OPTION_ANALYTICS_SAMPLING_RATE); ?>" 
               type="number" 
               id="<?php echo esc_attr(Constants::OPTION_ANALYTICS_SAMPLING_RATE); ?>" 
               value="<?php echo esc_attr($rate); ?>"
               min="1"
               max="100"
               step="1" />
        <p class="description">
            <?php esc_html_e('Percentage of traffic to analyze (1-100%). Lower values reduce server load but limit data accuracy.', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render analytics retention input
     */
    private function render_analytics_retention() {
        $retention = get_option(Constants::OPTION_ANALYTICS_RETENTION_DAYS, 365);
        ?>
        <input name="<?php echo esc_attr(Constants::OPTION_ANALYTICS_RETENTION_DAYS); ?>" 
               type="number" 
               id="<?php echo esc_attr(Constants::OPTION_ANALYTICS_RETENTION_DAYS); ?>" 
               value="<?php echo esc_attr($retention); ?>"
               min="30"
               max="2555"
               step="1" />
        <p class="description">
            <?php esc_html_e('How long to keep analytics data (30-2555 days). Longer retention uses more database space.', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render exclude admin tracking checkbox
     */
    private function render_exclude_admin_tracking() {
        $enabled = get_option(Constants::OPTION_EXCLUDE_ADMIN_TRACKING, '1');

        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Exclude Admin Tracking', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_EXCLUDE_ADMIN_TRACKING); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_EXCLUDE_ADMIN_TRACKING); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_EXCLUDE_ADMIN_TRACKING); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Exclude admin users from analytics tracking', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Prevents admin clicks from skewing your analytics data.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render exclude scanner tracking checkbox
     */
    private function render_exclude_scanner_tracking() {
        $enabled = \get_option( Constants::OPTION_EXCLUDE_SCANNER_TRACKING, '1' );

        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php \esc_html_e( 'Exclude Scanner Tracking', 'frumbik-affiliate-hub' ); ?></span>
            </legend>
            <label for="<?php echo \esc_attr( Constants::OPTION_EXCLUDE_SCANNER_TRACKING ); ?>">
                <input name="<?php echo \esc_attr( Constants::OPTION_EXCLUDE_SCANNER_TRACKING ); ?>"
                       type="checkbox"
                       id="<?php echo \esc_attr( Constants::OPTION_EXCLUDE_SCANNER_TRACKING ); ?>"
                       value="1"
                       <?php checked( $enabled, '1' ); ?> />
                <?php \esc_html_e( 'Exclude Link Scanner requests from analytics tracking', 'frumbik-affiliate-hub' ); ?>
            </label>
            <p class="description">
                <?php \esc_html_e( 'Prevents the built-in Link Scanner from inflating click statistics when checking affiliate redirect URLs.', 'frumbik-affiliate-hub' ); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render analytics dashboard
     */
    private function render_analytics_dashboard() {
        // Get current settings for dashboard display
        $stats_enabled = get_option(Constants::OPTION_ENABLE_STATS, '1');
        $click_tracking = get_option(Constants::OPTION_ENABLE_CLICK_TRACKING, '1');
        $user_agents = get_option(Constants::OPTION_TRACK_USER_AGENTS, '1');
        $referrers = get_option(Constants::OPTION_TRACK_REFERRERS, '1');
        $sampling_rate = get_option(Constants::OPTION_ANALYTICS_SAMPLING_RATE, 100);
        $retention_days = get_option(Constants::OPTION_ANALYTICS_RETENTION_DAYS, 365);
        $exclude_admin = get_option(Constants::OPTION_EXCLUDE_ADMIN_TRACKING, '1');
        
        // Calculate analytics score
        $analytics_score = 0;
        if ($stats_enabled) $analytics_score += 35;
        if ($click_tracking) $analytics_score += 25;
        if ($user_agents) $analytics_score += 15;
        if ($referrers) $analytics_score += 15;
        if ($exclude_admin) $analytics_score += 5;
        if ($sampling_rate >= 50) $analytics_score += 5;
        
        $score_color = $analytics_score >= 80 ? '#46b450' : ($analytics_score >= 60 ? '#ffb900' : '#dc3232');
        
        // Get real analytics data
        $real_data = $this->get_real_analytics_data();
        $total_clicks = $real_data['total_clicks'];
        ?>
        <div class="analytics-dashboard">
            <div class="affiliate-hub-grid-2col">
                
                <!-- Analytics Configuration -->
                <div>
                    <h4><?php esc_html_e('Analytics Configuration', 'frumbik-affiliate-hub'); ?></h4>
                    <div style="margin-bottom: 15px;">
                        <strong><?php esc_html_e('Analytics Score:', 'frumbik-affiliate-hub'); ?></strong>
                        <span style="color: <?php echo esc_attr($score_color); ?>; font-size: 16px; font-weight: bold;">
                            <?php echo esc_html($analytics_score); ?>/100
                        </span>
                    </div>
                    
                    <ul style="font-size: 13px;">
                        <li>
                            <strong><?php esc_html_e('Statistics:', 'frumbik-affiliate-hub'); ?></strong>
                            <?php echo wp_kses_post($stats_enabled ? 
                                '<span style="color: #46b450;">✓ ' . esc_html__('Enabled', 'frumbik-affiliate-hub') . '</span>' : 
                                '<span style="color: #dc3232;">✗ ' . esc_html__('Disabled', 'frumbik-affiliate-hub') . '</span>'); ?>
                        </li>
                        <li>
                            <strong><?php esc_html_e('Click Tracking:', 'frumbik-affiliate-hub'); ?></strong>
                            <?php echo wp_kses_post($click_tracking ? 
                                '<span style="color: #46b450;">✓ ' . esc_html__('Enabled', 'frumbik-affiliate-hub') . '</span>' : 
                                '<span style="color: #dc3232;">✗ ' . esc_html__('Disabled', 'frumbik-affiliate-hub') . '</span>'); ?>
                        </li>
                        <li>
                            <strong><?php esc_html_e('User Agents:', 'frumbik-affiliate-hub'); ?></strong>
                            <?php echo wp_kses_post($user_agents ? 
                                '<span style="color: #46b450;">✓ ' . esc_html__('Tracked', 'frumbik-affiliate-hub') . '</span>' : 
                                '<span style="color: #dc3232;">✗ ' . esc_html__('Not tracked', 'frumbik-affiliate-hub') . '</span>'); ?>
                        </li>
                        <li>
                            <strong><?php esc_html_e('Referrers:', 'frumbik-affiliate-hub'); ?></strong>
                            <?php echo wp_kses_post($referrers ? 
                                '<span style="color: #46b450;">✓ ' . esc_html__('Tracked', 'frumbik-affiliate-hub') . '</span>' : 
                                '<span style="color: #dc3232;">✗ ' . esc_html__('Not tracked', 'frumbik-affiliate-hub') . '</span>'); ?>
                        </li>
                        <li>
                            <strong><?php esc_html_e('Sampling Rate:', 'frumbik-affiliate-hub'); ?></strong>
                            <span style="color: #666;"><?php echo esc_html($sampling_rate); ?>%</span>
                        </li>
                        <li>
                            <strong><?php esc_html_e('Data Retention:', 'frumbik-affiliate-hub'); ?></strong>
                            <span style="color: #666;"><?php echo esc_html($retention_days); ?> <?php esc_html_e('days', 'frumbik-affiliate-hub'); ?></span>
                        </li>
                    </ul>
                </div>
                
                <!-- Current Analytics Data -->
                <div>
                    <h4><?php esc_html_e('Current Analytics Data', 'frumbik-affiliate-hub'); ?></h4>
                    
                    <div style="background: #f9f9f9; padding: 15px; border-radius: 5px; margin-bottom: 15px;">
                        <div style="text-align: center;">
                            <div style="font-size: 24px; font-weight: bold; color: #2271b1;"><?php echo esc_html($total_clicks); ?></div>
                            <div style="font-size: 12px; color: #666;"><?php esc_html_e('Total Clicks', 'frumbik-affiliate-hub'); ?></div>
                        </div>
                    </div>
                    
                    <div style="font-size: 13px;">
                        <p><strong><?php esc_html_e('Last 30 days:', 'frumbik-affiliate-hub'); ?></strong></p>
                        <ul>
                            <li>📊 <?php
                                /* translators: %s: Name of the top performing affiliate link */
                                echo esc_html(sprintf(__('Top performing link: %s', 'frumbik-affiliate-hub'), $real_data['top_link']));
                            ?></li>
                            <li>🌍 <?php
                                /* translators: %s: Name of the top traffic source (e.g., Google, Facebook) */
                                echo esc_html(sprintf(__('Top traffic source: %s', 'frumbik-affiliate-hub'), $real_data['top_traffic_source']));
                            ?></li>
                            <li>💻 <?php
                                /* translators: %s: Device type (e.g., Desktop, Mobile, Tablet) */
                                echo esc_html(sprintf(__('Top device: %s', 'frumbik-affiliate-hub'), $real_data['top_device']));
                            ?></li>
                            <li>⏰ <?php
                                /* translators: %s: Peak hours time range (e.g., 14:00-16:00) */
                                echo esc_html(sprintf(__('Peak hours: %s', 'frumbik-affiliate-hub'), $real_data['peak_hours']));
                            ?></li>
                        </ul>
                    </div>
                </div>
            </div>
            
        </div>
        
        <?php
    }

    /**
     * Handle form submission (called by UnifiedSettings)
     */
    public function save($post_data = null) {
        // Verify user permissions
        if ( ! \current_user_can( 'manage_options' ) ) {
            return false;
        }

        // Use provided post data or extract only needed fields from $_POST
        if ($post_data) {
            $data = $post_data;
        } else {
            // Verify nonce for security (defensive check even though UnifiedSettings also verifies)
            if ( ! isset( $_POST['frumbik_settings_nonce'] ) ||
                 ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_analytics' ) ) {
                return false;
            }

            // Extract only the specific analytics fields we need
            $data = array(
                Constants::OPTION_ENHANCED_ANALYTICS_ENABLED => isset($_POST[Constants::OPTION_ENHANCED_ANALYTICS_ENABLED]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENHANCED_ANALYTICS_ENABLED])) : null,
                Constants::OPTION_ENABLE_STATS => isset($_POST[Constants::OPTION_ENABLE_STATS]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_STATS])) : null,
                Constants::OPTION_ENABLE_CLICK_TRACKING => isset($_POST[Constants::OPTION_ENABLE_CLICK_TRACKING]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_CLICK_TRACKING])) : null,
                Constants::OPTION_TRACK_USER_AGENTS => isset($_POST[Constants::OPTION_TRACK_USER_AGENTS]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_TRACK_USER_AGENTS])) : null,
                Constants::OPTION_TRACK_REFERRERS => isset($_POST[Constants::OPTION_TRACK_REFERRERS]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_TRACK_REFERRERS])) : null,
                Constants::OPTION_ANALYTICS_SAMPLING_RATE => isset($_POST[Constants::OPTION_ANALYTICS_SAMPLING_RATE]) ? intval(\sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ANALYTICS_SAMPLING_RATE]))) : null,
                Constants::OPTION_ANALYTICS_RETENTION_DAYS => isset($_POST[Constants::OPTION_ANALYTICS_RETENTION_DAYS]) ? intval(\sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ANALYTICS_RETENTION_DAYS]))) : null,
                Constants::OPTION_EXCLUDE_ADMIN_TRACKING => isset($_POST[Constants::OPTION_EXCLUDE_ADMIN_TRACKING]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_EXCLUDE_ADMIN_TRACKING])) : null,
                Constants::OPTION_EXCLUDE_SCANNER_TRACKING => isset($_POST[Constants::OPTION_EXCLUDE_SCANNER_TRACKING]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_EXCLUDE_SCANNER_TRACKING])) : null,
                // Weekly e-mail report (2.5.0).
                Constants::OPTION_WEEKLY_REPORT_ENABLED => isset($_POST[Constants::OPTION_WEEKLY_REPORT_ENABLED]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_WEEKLY_REPORT_ENABLED])) : null,
                Constants::OPTION_WEEKLY_REPORT_RECIPIENT => isset($_POST[Constants::OPTION_WEEKLY_REPORT_RECIPIENT]) ? \sanitize_email(\wp_unslash($_POST[Constants::OPTION_WEEKLY_REPORT_RECIPIENT])) : null,
                Constants::OPTION_WEEKLY_REPORT_DAY => isset($_POST[Constants::OPTION_WEEKLY_REPORT_DAY]) ? \absint($_POST[Constants::OPTION_WEEKLY_REPORT_DAY]) : null,
                Constants::OPTION_WEEKLY_REPORT_HOUR => isset($_POST[Constants::OPTION_WEEKLY_REPORT_HOUR]) ? \absint($_POST[Constants::OPTION_WEEKLY_REPORT_HOUR]) : null
            );
        }
        
        // Save Enable/Disable Enhanced Analytics Module
        if (isset($data[Constants::OPTION_ENHANCED_ANALYTICS_ENABLED])) {
            update_option(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED, '1');
        } else {
            update_option(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED, '0');
        }

        // Save Enable Stats
        if (isset($data[Constants::OPTION_ENABLE_STATS])) {
            update_option(Constants::OPTION_ENABLE_STATS, '1');
        } else {
            update_option(Constants::OPTION_ENABLE_STATS, '0');
        }

        // Save Enable Click Tracking
        if (isset($data[Constants::OPTION_ENABLE_CLICK_TRACKING])) {
            update_option(Constants::OPTION_ENABLE_CLICK_TRACKING, '1');
        } else {
            update_option(Constants::OPTION_ENABLE_CLICK_TRACKING, '0');
        }

        // Save Track User Agents
        if (isset($data[Constants::OPTION_TRACK_USER_AGENTS])) {
            update_option(Constants::OPTION_TRACK_USER_AGENTS, '1');
        } else {
            update_option(Constants::OPTION_TRACK_USER_AGENTS, '0');
        }

        // Save Track Referrers
        if (isset($data[Constants::OPTION_TRACK_REFERRERS])) {
            update_option(Constants::OPTION_TRACK_REFERRERS, '1');
        } else {
            update_option(Constants::OPTION_TRACK_REFERRERS, '0');
        }

        // Save Analytics Sampling Rate
        if (isset($data[Constants::OPTION_ANALYTICS_SAMPLING_RATE])) {
            $rate = intval($data[Constants::OPTION_ANALYTICS_SAMPLING_RATE]);
            $rate = max(1, min(100, $rate)); // Clamp between 1 and 100%
            update_option(Constants::OPTION_ANALYTICS_SAMPLING_RATE, $rate);
        }
        
        // Save Analytics Retention Days
        if (isset($data[Constants::OPTION_ANALYTICS_RETENTION_DAYS])) {
            $retention = intval($data[Constants::OPTION_ANALYTICS_RETENTION_DAYS]);
            $retention = max(30, min(2555, $retention)); // Clamp between 30 and 2555 days
            update_option(Constants::OPTION_ANALYTICS_RETENTION_DAYS, $retention);
        }
        
        // Save Exclude Admin Tracking
        // Use '1'/'0' strings instead of boolean true/false to avoid WordPress
        // update_option() silently skipping the save when the option doesn't yet
        // exist in the DB (get_option returns false === false → no-op).
        if (isset($data[Constants::OPTION_EXCLUDE_ADMIN_TRACKING])) {
            update_option(Constants::OPTION_EXCLUDE_ADMIN_TRACKING, '1');
        } else {
            update_option(Constants::OPTION_EXCLUDE_ADMIN_TRACKING, '0');
        }

        // Save Exclude Scanner Tracking
        if ( isset( $data[ Constants::OPTION_EXCLUDE_SCANNER_TRACKING ] ) ) {
            \update_option( Constants::OPTION_EXCLUDE_SCANNER_TRACKING, '1' );
        } else {
            \update_option( Constants::OPTION_EXCLUDE_SCANNER_TRACKING, '0' );
        }

        // Save Google Analytics 4 Integration settings.
        $ga_section = new GoogleAnalyticsSection();
        $ga_section->save();

        // Save Weekly E-mail Report (2.5.0).
        // Snapshot the schedule-relevant values first: reschedule() clears the
        // pending event, so calling it on every save would push an OVERDUE
        // report (low-traffic site, wp-cron not yet fired) a full week out
        // whenever an unrelated analytics option is saved.
        $weekly_before = array(
            \get_option(Constants::OPTION_WEEKLY_REPORT_ENABLED, '0'),
            (string) \get_option(Constants::OPTION_WEEKLY_REPORT_DAY, 1),
            (string) \get_option(Constants::OPTION_WEEKLY_REPORT_HOUR, 8),
        );

        $weekly_enabled = isset($data[Constants::OPTION_WEEKLY_REPORT_ENABLED]) ? '1' : '0';
        \update_option(Constants::OPTION_WEEKLY_REPORT_ENABLED, $weekly_enabled);

        if (isset($data[Constants::OPTION_WEEKLY_REPORT_RECIPIENT])) {
            $weekly_recipient = $data[Constants::OPTION_WEEKLY_REPORT_RECIPIENT];
            if ('' === $weekly_recipient || \is_email($weekly_recipient)) {
                \update_option(Constants::OPTION_WEEKLY_REPORT_RECIPIENT, $weekly_recipient);
            }
        }

        if (isset($data[Constants::OPTION_WEEKLY_REPORT_DAY])) {
            \update_option(Constants::OPTION_WEEKLY_REPORT_DAY, max(1, min(7, (int) $data[Constants::OPTION_WEEKLY_REPORT_DAY])));
        }

        if (isset($data[Constants::OPTION_WEEKLY_REPORT_HOUR])) {
            \update_option(Constants::OPTION_WEEKLY_REPORT_HOUR, max(0, min(23, (int) $data[Constants::OPTION_WEEKLY_REPORT_HOUR])));
        }

        $weekly_after = array(
            \get_option(Constants::OPTION_WEEKLY_REPORT_ENABLED, '0'),
            (string) \get_option(Constants::OPTION_WEEKLY_REPORT_DAY, 1),
            (string) \get_option(Constants::OPTION_WEEKLY_REPORT_HOUR, 8),
        );

        if ($weekly_before !== $weekly_after) {
            \Frumbik\AffiliateHub\Core\WeeklyReport::reschedule();
        }

        return true;
    }
}




