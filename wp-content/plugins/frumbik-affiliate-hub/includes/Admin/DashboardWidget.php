<?php
/**
 * Dashboard Widget for Affiliate Hub
 *
 * @package AffiliateHub
 * @subpackage Admin
 */

namespace Frumbik\AffiliateHub\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Models\AffiliateLink;

/**
 * Dashboard Widget class
 */
class DashboardWidget {
    
    /**
     * Initialize the dashboard widget
     */
    public function __construct() {
        add_action('wp_dashboard_setup', array($this, 'add_dashboard_widget'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_dashboard_styles'));
    }

    /**
     * Enqueue dashboard widget styles
     */
    public function enqueue_dashboard_styles($hook) {
        // Only load on dashboard
        if ('index.php' !== $hook) {
            return;
        }

        $css = '
            .affiliate-hub-dashboard-widget {
                padding: 0;
            }

            .affiliate-hub-widget-stats {
                display: flex;
                flex-wrap: wrap;
                gap: 10px;
                margin-bottom: 15px;
            }

            .stat-box {
                flex: 1;
                min-width: 100px;
                text-align: center;
                padding: 10px;
                background: #f9f9f9;
                border-radius: 4px;
            }

            .stat-number {
                font-size: 24px;
                font-weight: bold;
                color: #0073aa;
                line-height: 1;
            }

            .stat-label {
                font-size: 11px;
                color: #666;
                text-transform: uppercase;
                margin-top: 5px;
            }

            .affiliate-hub-widget-top-links h4 {
                margin: 0 0 10px 0;
                font-size: 13px;
            }

            .affiliate-hub-widget-top-links ul {
                margin: 0;
                list-style: none;
            }

            .affiliate-hub-widget-top-links li {
                padding: 5px 0;
                border-bottom: 1px solid #eee;
                display: flex;
                justify-content: space-between;
                align-items: center;
            }

            .affiliate-hub-widget-top-links li:last-child {
                border-bottom: none;
            }

            .affiliate-hub-widget-top-links a {
                text-decoration: none;
                color: #0073aa;
            }

            .affiliate-hub-widget-top-links a:hover {
                text-decoration: underline;
            }

            .clicks-count {
                color: #666;
                font-size: 12px;
            }

            .affiliate-hub-widget-actions {
                margin-top: 15px;
                padding-top: 10px;
                border-top: 1px solid #eee;
                text-align: center;
            }

            .affiliate-hub-widget-actions .button {
                margin: 0 3px;
            }
        ';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
        wp_add_inline_style('wp-admin', $css);
    }
    
    /**
     * Add dashboard widget
     */
    public function add_dashboard_widget() {
        // Check if user can view affiliate stats
        if (!current_user_can(Constants::CAP_VIEW_AFFILIATE_STATS)) {
            return;
        }
        
        wp_add_dashboard_widget(
            'frumbik_stats_widget',
            __('Affiliate Hub - Quick Stats', 'frumbik-affiliate-hub'),
            array($this, 'dashboard_widget_content'),
            array($this, 'dashboard_widget_control')
        );
    }
    
    /**
     * Dashboard widget content
     */
    public function dashboard_widget_content() {
        // Get basic stats
        $stats = $this->get_quick_stats();
        
        ?>
        <div class="affiliate-hub-dashboard-widget">
            <div class="affiliate-hub-widget-stats">
                <div class="stat-box">
                    <div class="stat-number"><?php echo esc_html(number_format_i18n($stats['total_links'])); ?></div>
                    <div class="stat-label"><?php esc_html_e('Total Links', 'frumbik-affiliate-hub'); ?></div>
                </div>
                <div class="stat-box">
                    <div class="stat-number"><?php echo esc_html(number_format_i18n($stats['total_clicks'])); ?></div>
                    <div class="stat-label"><?php esc_html_e('Total Clicks', 'frumbik-affiliate-hub'); ?></div>
                </div>
                <div class="stat-box">
                    <div class="stat-number"><?php echo esc_html(number_format_i18n($stats['clicks_today'])); ?></div>
                    <div class="stat-label"><?php esc_html_e('Clicks Today', 'frumbik-affiliate-hub'); ?></div>
                </div>
                <div class="stat-box">
                    <div class="stat-number"><?php echo esc_html(number_format_i18n($stats['clicks_this_month'])); ?></div>
                    <div class="stat-label"><?php esc_html_e('Clicks This Month', 'frumbik-affiliate-hub'); ?></div>
                </div>
            </div>
            
            <?php if (!empty($stats['top_links'])): ?>
            <div class="affiliate-hub-widget-top-links">
                <h4><?php esc_html_e('Top Performing Links', 'frumbik-affiliate-hub'); ?></h4>
                <ul>
                    <?php foreach ($stats['top_links'] as $link): ?>
                    <li>
                        <a href="<?php echo esc_url(admin_url('post.php?post=' . $link['id'] . '&action=edit')); ?>">
                            <?php echo esc_html($link['title']); ?>
                        </a>
                        <span class="clicks-count">(<?php echo esc_html(number_format_i18n($link['clicks'])); ?> <?php esc_html_e('clicks', 'frumbik-affiliate-hub'); ?>)</span>
                    </li>
                    <?php endforeach; ?>
                </ul>
            </div>
            <?php endif; ?>
            
            <div class="affiliate-hub-widget-actions">
                <a href="<?php echo esc_url(admin_url('post-new.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK)); ?>" class="button button-primary">
                    <?php esc_html_e('Add New Link', 'frumbik-affiliate-hub'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('edit.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK)); ?>" class="button">
                    <?php esc_html_e('Manage Links', 'frumbik-affiliate-hub'); ?>
                </a>
                <?php if (get_option(Constants::OPTION_ENABLE_STATS, '1')): ?>
                <?php $analytics_url = 'admin.php?page=frumbik-analytics'; ?>
                <a href="<?php echo esc_url(admin_url($analytics_url)); ?>" class="button">
                    <?php esc_html_e('View Stats', 'frumbik-affiliate-hub'); ?>
                </a>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Dashboard widget control (configuration)
     */
    public function dashboard_widget_control() {
        // Widget configuration options could go here
        // For now, we'll keep it simple
        echo '<p>' . esc_html__('Configure widget settings here if needed.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Get quick stats for dashboard
     *
     * @return array
     */
    private function get_quick_stats() {
        global $wpdb;

        // Short cache to avoid repeated queries on dashboard loads
        $cache_key = 'frumbik_quick_stats';
        $cached = \get_transient($cache_key);
        if ($cached !== false && is_array($cached)) {
            return $cached;
        }

        // Total links
        $total_links = \wp_count_posts(Constants::POST_TYPE_AFFILIATE_LINK);
        $total_links_count = isset($total_links->publish) ? (int) $total_links->publish : 0;

    // Total clicks
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        $total_clicks = 0;
        $clicks_today = 0;
        $clicks_this_month = 0;

        // Check if clicks table exists (prepared, safe)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Safe table existence check; overall method is transient-cached.
        $table_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_clicks)) === $table_clicks);
        if ($table_exists) {
            // Bot clicks are excluded from the widget counters (column exists
            // from DB schema 2.6.0).
            $bot_sql = \get_option( 'frumbik_migration_260_done' )
                ? ' AND is_bot = 0'
                : '';

            // Count ALL clicks
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $bot_sql is a hardcoded fragment without placeholders.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregates from custom table; function-level transient caching applied.
            $total_clicks = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE 1=1{$bot_sql}", $table_clicks ) );

            // Clicks today (sargable range, uses WP-local time)
            $today = \current_time('Y-m-d');
            $today_start = $today . ' 00:00:00';
            $today_end = $today . ' 23:59:59';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared aggregate; function-level transient caching applied
            $clicks_today = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE clicked_at >= %s AND clicked_at <= %s{$bot_sql}",
                $table_clicks,
                $today_start,
                $today_end
            ) );

            // Clicks this month (start of month to start of next month)
            $month_start = \current_time('Y-m-01 00:00:00');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared aggregate; function-level transient caching applied
            $clicks_this_month = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE clicked_at >= %s AND clicked_at < DATE_ADD(%s, INTERVAL 1 MONTH){$bot_sql}",
                $table_clicks,
                $month_start,
                $month_start
            ) );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        }

        // Top performing links
        $top_links = $this->get_top_performing_links(5);

    $result = array(
            'total_links'      => $total_links_count,
            'total_clicks'     => $total_clicks,
            'clicks_today'     => $clicks_today,
            'clicks_this_month'=> $clicks_this_month,
            'top_links'        => $top_links,
        );
        
    $ttl = (\defined('MINUTE_IN_SECONDS') ? \constant('MINUTE_IN_SECONDS') : 60);
    \set_transient($cache_key, $result, 1 * $ttl);

        return $result;
    }
    
    /**
     * Get top performing links
     *
     * @param int $limit Number of links to return
     * @return array
     */
    private function get_top_performing_links($limit = 5) {
        $limit = max(1, intval($limit));
        $cache_key = 'frumbik_top_links_' . $limit;
        $cached = \get_transient($cache_key);
        if ($cached !== false && is_array($cached)) {
            return $cached;
        }

        // Use new cache system for top links
        $cache = new \Frumbik\AffiliateHub\Core\ClickCountCache();
        $top_links_data = $cache->get_top_links($limit);
        
        $top_links = array();
        foreach ($top_links_data as $link_data) {
            $post = \get_post($link_data['link_id']);
            if ($post && $post->post_status === 'publish') {
                $top_links[] = array(
                    'id' => $post->ID,
                    'title' => $post->post_title,
                    'clicks' => $link_data['total_clicks']
                );
            }
        }

        $ttl = (\defined('MINUTE_IN_SECONDS') ? \constant('MINUTE_IN_SECONDS') : 60);
        \set_transient($cache_key, $top_links, 5 * $ttl);

        return $top_links;
    }
}
