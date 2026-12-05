<?php

namespace Frumbik\AffiliateHub\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

use Frumbik\AffiliateHub\Modules\EnhancedClickTracker;
use Frumbik\AffiliateHub\Modules\UserAgentParser;
use Frumbik\AffiliateHub\Core\Constants;
use Exception;

// PHP resolves global functions via namespace fallback — no use statements needed.

/**
 * Enhanced Click Analytics Dashboard
 * 
 * Provides comprehensive analytics interface with:
 * - Click trends and performance metrics
 * - Geographic distribution
 * - Browser/OS analytics
 * - Session and unique visitor tracking
 * - Filtering and export capabilities
 */
class AnalyticsDashboard {
    
    private $tracker;
    private $user_agent_parser;
    
    public function __construct() {
        $this->tracker = EnhancedClickTracker::get_instance();
        $this->user_agent_parser = new UserAgentParser();
        
        add_action('admin_menu', [$this, 'add_admin_menu'], 20);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('wp_ajax_frumbik_analytics_data', [$this, 'ajax_get_analytics_data']);
        add_action('wp_ajax_frumbik_export_analytics', [$this, 'ajax_export_analytics']);
        add_action('wp_ajax_frumbik_recent_activity', [$this, 'ajax_get_recent_activity']);
        add_action('admin_post_frumbik_stream_export', [$this, 'stream_export_csv']);
    }
    
    /**
     * Add analytics menu to WordPress admin
     */
    public function add_admin_menu() {
        // Don't register menu if Enhanced Analytics module is disabled
        if ( ! get_option(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED, '1') ) {
            return;
        }

        $parent_menu = 'frumbik-affiliate-hub';
        
        add_submenu_page(
            $parent_menu,
            __('Analytics Dashboard', 'frumbik-affiliate-hub'),
            __('Analytics', 'frumbik-affiliate-hub'),
            'manage_options',
            'frumbik-analytics',
            [$this, 'render_analytics_page']
        );
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'frumbik-analytics') === false) {
            return;
        }
        
        // Load ApexCharts locally (WordPress.org compliance - no external CDN calls)
        $apexcharts_local = FRUMBIK_URL . 'assets/js/apexcharts.min.js';
        
        // Load local ApexCharts only
        wp_enqueue_script(
            'frumbik-apexcharts',
            $apexcharts_local,
            [],
            '5.3.3',
            true
        );
        
        wp_enqueue_script(
            'frumbik-analytics',
            FRUMBIK_URL . 'assets/js/analytics-dashboard-production.js',
            ['jquery', 'wp-util'],
            FRUMBIK_VERSION,
            true
        );

        wp_enqueue_script(
            'frumbik-advanced-multiselect',
            FRUMBIK_URL . 'assets/js/advanced-multi-select.js',
            ['jquery', 'frumbik-analytics'],
            FRUMBIK_VERSION,
            true
        );
        
        wp_enqueue_style(
            'frumbik-analytics',
            FRUMBIK_URL . 'assets/css/analytics-dashboard.css',
            [],
            FRUMBIK_VERSION
        );
        
        // Localize script for the analytics dashboard
        wp_localize_script('frumbik-analytics', 'frumbikAnalytics', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('frumbik_analytics_nonce'),
            'stream_nonce' => wp_create_nonce('frumbik_stream_export'),
            'admin_url' => admin_url(),
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Safe reading for preselection, no data processing
            'preselected_link_id' => isset($_GET['link_id']) ? absint($_GET['link_id']) : 0,
            'labels' => [
                'total_clicks' => __('Total Clicks', 'frumbik-affiliate-hub'),
                'unique_clicks' => __('Unique Clicks (24h)', 'frumbik-affiliate-hub'),
                'unique_sessions' => __('Unique Sessions', 'frumbik-affiliate-hub'),
                'avg_processing_time' => __('Avg Processing Time (ms)', 'frumbik-affiliate-hub'),
                'geo_cache_rate' => __('Geo Cache Hit Rate (%)', 'frumbik-affiliate-hub'),
                'loading' => __('Loading...', 'frumbik-affiliate-hub'),
                'error' => __('Error loading data', 'frumbik-affiliate-hub')
            ]
        ]);
    }
    
    /**
     * Render main analytics dashboard page
     */
    public function render_analytics_page() {
        
        ?>
        <div class="wrap">
            <h1><?php esc_html_e('Analytics', 'frumbik-affiliate-hub'); ?></h1>
            
            <div id="analytics-loading" class="analytics-loading">
                <p><?php esc_html_e('Loading analytics dashboard...', 'frumbik-affiliate-hub'); ?></p>
            </div>
            
            <div id="analytics-content" style="display:none;">
            <!-- Filters -->
            <div class="analytics-filters">
                <form id="analytics-filters-form">
                    <div class="filter-group">
                        <label for="date-range"><?php esc_html_e('Date Range:', 'frumbik-affiliate-hub'); ?></label>
                        <select id="date-range" name="date_range">
                            <option value="7"><?php esc_html_e('Last 7 days', 'frumbik-affiliate-hub'); ?></option>
                            <option value="30" selected><?php esc_html_e('Last 30 days', 'frumbik-affiliate-hub'); ?></option>
                            <option value="90"><?php esc_html_e('Last 90 days', 'frumbik-affiliate-hub'); ?></option>
                            <option value="custom"><?php esc_html_e('Custom range', 'frumbik-affiliate-hub'); ?></option>
                        </select>
                    </div>
                    
                    <div class="filter-group custom-date-range" style="display:none;">
                        <label for="date-from"><?php esc_html_e('From:', 'frumbik-affiliate-hub'); ?></label>
                        <input type="date" id="date-from" name="date_from">
                        
                        <label for="date-to"><?php esc_html_e('To:', 'frumbik-affiliate-hub'); ?></label>
                        <input type="date" id="date-to" name="date_to">
                    </div>
                    
                    <div class="filter-group">
                        <label for="link-filter"><?php esc_html_e('Affiliate Link:', 'frumbik-affiliate-hub'); ?></label>
                        <select id="link-filter" name="link_id">
                            <option value=""><?php esc_html_e('All Links', 'frumbik-affiliate-hub'); ?></option>
                            <?php $this->render_link_options(); ?>
                        </select>
                    </div>
                    
                    <div class="filter-group filter-group-wide">
                        <label for="category-filter"><?php esc_html_e('Categories:', 'frumbik-affiliate-hub'); ?></label>
                        <div class="multi-select-container" id="category-multi-select">
                            <div class="multi-select-input">
                                <input type="text" 
                                       id="category-search" 
                                       placeholder="<?php esc_html_e('Search categories...', 'frumbik-affiliate-hub'); ?>"
                                       autocomplete="off">
                                <div class="selected-tags" id="selected-categories"></div>
                                <div class="dropdown-arrow">▼</div>
                            </div>
                            <div class="multi-select-dropdown" id="category-dropdown" style="display:none;">
                                <div class="quick-filters">
                                    <span class="quick-filter-label"><?php esc_html_e('Popular:', 'frumbik-affiliate-hub'); ?></span>
                                    <?php $this->render_popular_categories(); ?>
                                </div>
                                <div class="dropdown-options" id="category-options">
                                    <?php $this->render_category_options_advanced(); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="filter-group filter-group-wide">
                        <label for="tag-filter"><?php esc_html_e('Tags:', 'frumbik-affiliate-hub'); ?></label>
                        <div class="multi-select-container" id="tag-multi-select">
                            <div class="multi-select-input">
                                <input type="text" 
                                       id="tag-search" 
                                       placeholder="<?php esc_html_e('Search tags...', 'frumbik-affiliate-hub'); ?>"
                                       autocomplete="off">
                                <div class="selected-tags" id="selected-tags"></div>
                                <div class="dropdown-arrow">▼</div>
                            </div>
                            <div class="multi-select-dropdown" id="tag-dropdown" style="display:none;">
                                <div class="quick-filters">
                                    <span class="quick-filter-label"><?php esc_html_e('Popular:', 'frumbik-affiliate-hub'); ?></span>
                                    <?php $this->render_popular_tags(); ?>
                                </div>
                                <div class="dropdown-options" id="tag-options">
                                    <?php $this->render_tag_options_advanced(); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="filter-group">
                        <label for="unique-only">
                            <input type="checkbox" id="unique-only" name="unique_only" value="1">
                            <?php esc_html_e('Unique clicks only (24h)', 'frumbik-affiliate-hub'); ?>
                        </label>
                    </div>

                    <div class="filter-group">
                        <label for="include-bots" title="<?php esc_attr_e('Bot and crawler clicks are excluded from all statistics by default.', 'frumbik-affiliate-hub'); ?>">
                            <input type="checkbox" id="include-bots" name="include_bots" value="1">
                            <?php esc_html_e('Include bot traffic', 'frumbik-affiliate-hub'); ?>
                        </label>
                    </div>

                    <button type="button" id="apply-filters" class="button button-primary">
                        <?php esc_html_e('Apply Filters', 'frumbik-affiliate-hub'); ?>
                    </button>
                    
                    <button type="button" id="export-data" class="button">
                        <?php esc_html_e('Export CSV', 'frumbik-affiliate-hub'); ?>
                    </button>
                </form>
            </div>
            
            <!-- Summary Cards -->
            <div class="analytics-summary">
                <div class="summary-card">
                    <h3><?php esc_html_e('Total Clicks', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="total-clicks">-</div>
                </div>
                
                <div class="summary-card">
                    <h3><?php esc_html_e('Unique Clicks (24h)', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="unique-clicks">-</div>
                </div>
                
                <div class="summary-card">
                    <h3><?php esc_html_e('Unique Sessions', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="unique-sessions">-</div>
                </div>
                
                <div class="summary-card">
                    <h3><?php esc_html_e('Avg Processing Time', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="avg-processing-time">-</div>
                    <div class="summary-unit">ms</div>
                </div>
                
                <div class="summary-card">
                    <h3><?php esc_html_e('Geo Cache Hit Rate', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="geo-cache-rate">-</div>
                    <div class="summary-unit">%</div>
                </div>
            </div>
            
            <!-- Click Trends Section - Full Width -->
            <div class="analytics-full-width">
                <div class="chart-container full-width">
                    <h3><?php esc_html_e('Click Trends', 'frumbik-affiliate-hub'); ?></h3>
                    <div id="clicks-chart" class="chart-placeholder"></div>
                </div>
            </div>
            
            <!-- Charts and Tables Section - Side by Side -->
            <div class="analytics-side-by-side">
                <div class="left-column">
                    <div class="table-container">
                        <h3><?php esc_html_e('Top Performing Links', 'frumbik-affiliate-hub'); ?></h3>
                        <table id="top-links-table" class="analytics-table">
                            <thead>
                                <tr>
                                    <th scope="col"><?php esc_html_e('Link Name', 'frumbik-affiliate-hub'); ?></th>
                                    <th scope="col"><?php esc_html_e('URL', 'frumbik-affiliate-hub'); ?></th>
                                    <th scope="col"><?php esc_html_e('Total Clicks', 'frumbik-affiliate-hub'); ?></th>
                                    <th scope="col"><?php esc_html_e('Unique Clicks', 'frumbik-affiliate-hub'); ?></th>
                                    <th scope="col"><?php esc_html_e('CTR', 'frumbik-affiliate-hub'); ?></th>
                                    <th scope="col"><?php esc_html_e('Last Click', 'frumbik-affiliate-hub'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- Data will be populated by JavaScript -->
                            </tbody>
                        </table>
                    </div>
                </div>
                
                <div class="right-column">
                    <div class="chart-container">
                        <h3><?php esc_html_e('Top Links Performance', 'frumbik-affiliate-hub'); ?></h3>
                        <div id="top-links-chart" class="chart-placeholder"></div>
                    </div>
                </div>
            </div>

            <!-- Analytics Breakdown -->
            <div class="analytics-breakdown-grid">
                <div class="analytics-breakdown-card">
                    <h3><?php esc_html_e( 'Top Referrers', 'frumbik-affiliate-hub' ); ?></h3>
                    <div id="top-referrers-chart"></div>
                    <table id="top-referrers-table" class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Referrer', 'frumbik-affiliate-hub' ); ?></th>
                                <th><?php esc_html_e( 'Clicks', 'frumbik-affiliate-hub' ); ?></th>
                            </tr>
                        </thead>
                        <tbody><!-- JS populated --></tbody>
                    </table>
                </div>
                <div class="analytics-breakdown-card">
                    <h3><?php esc_html_e( 'Browsers', 'frumbik-affiliate-hub' ); ?></h3>
                    <div id="browsers-breakdown-chart"></div>
                </div>
                <div class="analytics-breakdown-card">
                    <h3><?php esc_html_e( 'Countries', 'frumbik-affiliate-hub' ); ?></h3>
                    <div id="countries-breakdown-chart"></div>
                </div>
                <div class="analytics-breakdown-card" id="ab-variants-card" style="display:none;">
                    <h3><?php esc_html_e( 'A/B Test Variants', 'frumbik-affiliate-hub' ); ?></h3>
                    <table id="ab-variants-table" class="widefat striped">
                        <thead>
                            <tr>
                                <th><?php esc_html_e( 'Link', 'frumbik-affiliate-hub' ); ?></th>
                                <th><?php esc_html_e( 'Variant', 'frumbik-affiliate-hub' ); ?></th>
                                <th><?php esc_html_e( 'Clicks', 'frumbik-affiliate-hub' ); ?></th>
                                <th><?php esc_html_e( 'Share', 'frumbik-affiliate-hub' ); ?></th>
                            </tr>
                        </thead>
                        <tbody><!-- JS populated --></tbody>
                    </table>
                    <p class="description"><?php esc_html_e( 'Share is within each link\'s A/B traffic. Bot clicks follow the "Include bot traffic" filter.', 'frumbik-affiliate-hub' ); ?></p>
                </div>
            </div>

            <!-- Recent Activity Section - Full Width -->
            <div class="recent-activity-section">
                <div class="recent-activity-header">
                    <h3><?php esc_html_e('Recent Activity', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="activity-controls">
                        <div class="pagination-info">
                            <span id="activity-showing"><?php esc_html_e('Loading...', 'frumbik-affiliate-hub'); ?></span>
                        </div>
                        <div class="pagination-controls">
                            <label for="activity-per-page"><?php esc_html_e('Show:', 'frumbik-affiliate-hub'); ?></label>
                            <select id="activity-per-page">
                                <option value="25">25</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                                <option value="200">200</option>
                            </select>
                            <span><?php esc_html_e('entries', 'frumbik-affiliate-hub'); ?></span>
                        </div>
                    </div>
                </div>
                
                <div class="table-container activity-table-container">
                    <table id="recent-activity-table" class="analytics-table activity-table">
                        <thead>
                            <tr>
                                <th scope="col" class="sortable" data-sort="click_time"><?php esc_html_e('Date/Time', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                <th scope="col" class="sortable" data-sort="link_title"><?php esc_html_e('Link', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                <th scope="col" class="sortable" data-sort="referrer"><?php esc_html_e('Referrer', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                <th scope="col" class="sortable" data-sort="ip_address"><?php esc_html_e('IP Address', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                <th scope="col" class="sortable" data-sort="browser"><?php esc_html_e('Browser', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                <th scope="col" class="sortable" data-sort="os"><?php esc_html_e('OS', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                <th scope="col" class="sortable" data-sort="device"><?php esc_html_e('Device', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                <th scope="col" class="sortable" data-sort="country"><?php esc_html_e('Location', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Data will be populated by JavaScript -->
                        </tbody>
                    </table>
                </div>
                
                <div class="activity-pagination">
                    <div class="pagination-nav">
                        <button id="activity-prev" class="pagination-btn" disabled>
                            <span class="dashicons dashicons-arrow-left-alt2"></span>
                            <?php esc_html_e('Previous', 'frumbik-affiliate-hub'); ?>
                        </button>
                        
                        <div class="pagination-pages" id="activity-pages">
                            <!-- Page numbers will be generated by JavaScript -->
                        </div>
                        
                        <button id="activity-next" class="pagination-btn" disabled>
                            <?php esc_html_e('Next', 'frumbik-affiliate-hub'); ?>
                            <span class="dashicons dashicons-arrow-right-alt2"></span>
                        </button>
                    </div>
                </div>
            </div>
            
            <div id="loading-indicator" style="display:none;">
                <?php esc_html_e('Loading analytics data...', 'frumbik-affiliate-hub'); ?>
            </div>
            </div> <!-- End analytics-content -->
        </div>
        <?php
    }
    
    /**
     * Render affiliate link options for filter dropdown
     */
    private function render_link_options() {
        $links = get_posts([
            'post_type' => Constants::POST_TYPE_AFFILIATE_LINK,
            'post_status' => 'publish',
            'numberposts' => 500,
            'orderby' => 'title',
            'order' => 'ASC'
        ]);
        
        foreach ($links as $link) {
            echo '<option value="' . esc_attr($link->ID) . '">' . esc_html($link->post_title) . '</option>';
        }
    }
    
    /**
     * Render category options for filter dropdown
     */
    private function render_category_options() {
        $categories = get_terms([
            'taxonomy' => Constants::TAXONOMY_AFFILIATE_CATEGORY,
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC'
        ]);
        
        if (!is_wp_error($categories) && ($categories && count($categories) > 0)) {
            foreach ($categories as $category) {
                $count = $this->get_category_links_count($category->term_id);
                echo '<option value="' . esc_attr($category->term_id) . '">' . 
                     esc_html($category->name) . ' (' . esc_html( $count ) . ')</option>';
            }
        }
    }
    
    /**
     * Render advanced category options for multi-select
     */
    private function render_category_options_advanced() {
        $categories = get_terms([
            'taxonomy' => Constants::TAXONOMY_AFFILIATE_CATEGORY,
            'hide_empty' => false,
            'orderby' => 'count',
            'order' => 'DESC'
        ]);
        
        if (!is_wp_error($categories) && ($categories && count($categories) > 0)) {
            foreach ($categories as $category) {
                $count = $this->get_category_links_count($category->term_id);
                echo '<div class="dropdown-option" data-value="' . esc_attr($category->term_id) . '" data-text="' . esc_attr($category->name) . '">';
                echo '<span class="option-name">' . esc_html($category->name) . '</span>';
                echo '<span class="option-count">(' . esc_html( $count ) . ')</span>';
                echo '</div>';
            }
        }
    }
    
    /**
     * Render popular categories as quick filter buttons
     */
    private function render_popular_categories() {
        $categories = get_terms([
            'taxonomy' => Constants::TAXONOMY_AFFILIATE_CATEGORY,
            'hide_empty' => false,
            'orderby' => 'count',
            'order' => 'DESC',
            'number' => 5 // Top 5 most used categories
        ]);
        
        if (!is_wp_error($categories) && $categories && count($categories) > 0) {
            foreach ($categories as $category) {
                echo '<button type="button" class="quick-filter-btn" data-type="category" data-value="' . esc_attr($category->term_id) . '">';
                echo esc_html($category->name);
                echo '</button>';
            }
        }
    }
    
    /**
     * Render tag options for filter dropdown
     */
    private function render_tag_options() {
        $tags = get_terms([
            'taxonomy' => Constants::TAXONOMY_AFFILIATE_TAG,
            'hide_empty' => false,
            'orderby' => 'name',
            'order' => 'ASC'
        ]);
        
        if (!is_wp_error($tags) && ($tags && count($tags) > 0)) {
            foreach ($tags as $tag) {
                $count = $this->get_tag_links_count($tag->term_id);
                echo '<option value="' . esc_attr($tag->term_id) . '">' . 
                     esc_html($tag->name) . ' (' . esc_html( $count ) . ')</option>';
            }
        }
    }
    
    /**
     * Render advanced tag options for multi-select
     */
    private function render_tag_options_advanced() {
        $tags = get_terms([
            'taxonomy' => Constants::TAXONOMY_AFFILIATE_TAG,
            'hide_empty' => false,
            'orderby' => 'count',
            'order' => 'DESC'
        ]);
        
        if (!is_wp_error($tags) && ($tags && count($tags) > 0)) {
            foreach ($tags as $tag) {
                $count = $this->get_tag_links_count($tag->term_id);
                echo '<div class="dropdown-option" data-value="' . esc_attr($tag->term_id) . '" data-text="' . esc_attr($tag->name) . '">';
                echo '<span class="option-name">' . esc_html($tag->name) . '</span>';
                echo '<span class="option-count">(' . esc_html( $count ) . ')</span>';
                echo '</div>';
            }
        }
    }
    
    /**
     * Render popular tags as quick filter buttons
     */
    private function render_popular_tags() {
        $tags = get_terms([
            'taxonomy' => Constants::TAXONOMY_AFFILIATE_TAG,
            'hide_empty' => false,
            'orderby' => 'count',
            'order' => 'DESC',
            'number' => 5 // Top 5 most used tags
        ]);
        
        if (!is_wp_error($tags) && ($tags && count($tags) > 0)) {
            foreach ($tags as $tag) {
                echo '<button type="button" class="quick-filter-btn" data-type="tag" data-value="' . esc_attr($tag->term_id) . '">';
                echo esc_html($tag->name);
                echo '</button>';
            }
        }
    }
    
    /**
     * Get count of links in specific category
     */
    private function get_category_links_count($category_id) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight COUNT query replaces N+1 get_posts pattern; only used in admin dashboard.
        $count = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM %i p
             INNER JOIN %i tr ON p.ID = tr.object_id
             INNER JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
             WHERE p.post_type = %s AND p.post_status = 'publish' AND tt.term_id = %d",
            $wpdb->posts,
            $wpdb->term_relationships,
            $wpdb->term_taxonomy,
            Constants::POST_TYPE_AFFILIATE_LINK,
            $category_id
        ) );
        return (int) $count;
    }

    /**
     * Get count of links with specific tag
     */
    private function get_tag_links_count($tag_id) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight COUNT query replaces N+1 get_posts pattern; only used in admin dashboard.
        $count = $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM %i p
             INNER JOIN %i tr ON p.ID = tr.object_id
             INNER JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
             WHERE p.post_type = %s AND p.post_status = 'publish' AND tt.term_id = %d",
            $wpdb->posts,
            $wpdb->term_relationships,
            $wpdb->term_taxonomy,
            Constants::POST_TYPE_AFFILIATE_LINK,
            $tag_id
        ) );
        return (int) $count;
    }
    
    /**
     * AJAX handler for analytics data
     */
    public function ajax_get_analytics_data() {
        try {
            // Verify nonce - dies on failure
            check_ajax_referer('frumbik_analytics_nonce', 'nonce', true);

            if ( ! current_user_can( 'manage_options' ) ) {
                wp_send_json_error( 'Unauthorized', 403 );
            }

            // Extract only needed filter fields
            $filter_data = array(
                'date_range' => isset($_POST['date_range']) ? \sanitize_text_field(\wp_unslash($_POST['date_range'])) : '',
                'date_from' => isset($_POST['date_from']) ? \sanitize_text_field(\wp_unslash($_POST['date_from'])) : '',
                'date_to' => isset($_POST['date_to']) ? \sanitize_text_field(\wp_unslash($_POST['date_to'])) : '',
                'link_id' => isset($_POST['link_id']) ? intval($_POST['link_id']) : '',
                'category_ids' => isset($_POST['category_ids']) && is_array($_POST['category_ids']) ? array_map('intval', $_POST['category_ids']) : (isset($_POST['category_ids']) ? intval($_POST['category_ids']) : ''),
                'category_id' => isset($_POST['category_id']) ? intval($_POST['category_id']) : '',
                'tag_ids' => isset($_POST['tag_ids']) && is_array($_POST['tag_ids']) ? array_map('intval', $_POST['tag_ids']) : (isset($_POST['tag_ids']) ? intval($_POST['tag_ids']) : ''),
                'tag_id' => isset($_POST['tag_id']) ? intval($_POST['tag_id']) : '',
                'unique_only' => isset($_POST['unique_only']) ? \sanitize_text_field(\wp_unslash($_POST['unique_only'])) : '',
                'include_bots' => isset($_POST['include_bots']) ? \sanitize_text_field(\wp_unslash($_POST['include_bots'])) : ''
            );
            $filters = $this->parse_filters($filter_data);

            $data = [
                'summary'        => $this->get_summary_data( $filters ),
                'trends'         => $this->get_trends_data( $filters ),
                'browser_stats'  => $this->get_browser_stats( $filters ),
                'os_stats'       => $this->get_os_stats( $filters ),
                'device_stats'   => $this->get_device_stats( $filters ),
                'geo_stats'      => $this->get_geo_stats( $filters ),
                'top_links'      => $this->get_top_links( $filters ),
                'top_referrers'  => $this->get_top_referrers( $filters ),
                'ab_variants'    => $this->get_ab_variant_stats( $filters ),
                'recent_activity' => $this->get_recent_activity( $filters ),
            ];
            
            wp_send_json_success($data);
            
        } catch (\Exception $e) {
            wp_send_json_error(esc_html__('An error occurred. Please try again.', 'frumbik-affiliate-hub'));
        } catch (\Error $e) {
            wp_send_json_error(esc_html__('An error occurred. Please try again.', 'frumbik-affiliate-hub'));
        }
    }
    
    /**
     * Parse filters from request
     */
    private function parse_filters($request) {
        $filters = [];
        
        // Default date range - last 30 days if nothing specified
        $default_range_applied = false;
        
        // Date range
        if (isset($request['date_range']) && $request['date_range'] !== '') {
            $date_range = sanitize_text_field($request['date_range']);
            
            // Only process numeric date ranges, not 'custom'
            if (is_numeric($date_range)) {
                $range = intval($date_range);
                if ($range > 0) {
                    // Start from beginning of day X days ago
                    $filters['date_from'] = gmdate('Y-m-d 00:00:00', strtotime("-{$range} days"));
                    // End at end of today
                    $filters['date_to'] = gmdate('Y-m-d 23:59:59');
                    $default_range_applied = true;
                }
            } elseif ($date_range === 'custom') {
                // For custom range, we need both date_from and date_to
                if ((!isset($request['date_from']) || $request['date_from'] === '') || (!isset($request['date_to']) || $request['date_to'] === '')) {
                    
                    // Fallback to 30 days if custom dates are not provided
                    $filters['date_from'] = gmdate('Y-m-d 00:00:00', strtotime('-30 days'));
                    $filters['date_to'] = gmdate('Y-m-d 23:59:59');
                    $default_range_applied = true;
                }
            }
        }
        
        // Custom date range - these should override any date_range settings
        if (isset($request['date_from']) && $request['date_from'] !== '') {
            $filters['date_from'] = sanitize_text_field($request['date_from']) . ' 00:00:00';
        }
        
        if (isset($request['date_to']) && $request['date_to'] !== '') {
            $filters['date_to'] = sanitize_text_field($request['date_to']) . ' 23:59:59';
        }
        
        // Link filter
        if (isset($request['link_id']) && $request['link_id'] !== '') {
            $filters['link_id'] = intval($request['link_id']);
        }
        
        // Category filter - support multiple categories
        if (isset($request['category_ids']) && (is_array($request['category_ids']) ? count($request['category_ids']) > 0 : $request['category_ids'] !== '')) {
            if (is_array($request['category_ids'])) {
                $filters['category_ids'] = array_map('intval', $request['category_ids']);
            } else {
                // Single category as string (backward compatibility)
                $filters['category_ids'] = [intval($request['category_ids'])];
            }
        } elseif (isset($request['category_id']) && $request['category_id'] !== '') {
            // Backward compatibility with old single category filter
            $filters['category_ids'] = [intval($request['category_id'])];
        }
        
        // Tag filter - support multiple tags
        if (isset($request['tag_ids']) && (is_array($request['tag_ids']) ? count($request['tag_ids']) > 0 : $request['tag_ids'] !== '')) {
            if (is_array($request['tag_ids'])) {
                $filters['tag_ids'] = array_map('intval', $request['tag_ids']);
            } else {
                // Single tag as string (backward compatibility)
                $filters['tag_ids'] = [intval($request['tag_ids'])];
            }
        } elseif (isset($request['tag_id']) && $request['tag_id'] !== '') {
            // Backward compatibility with old single tag filter
            $filters['tag_ids'] = [intval($request['tag_id'])];
        }
        
        // Unique only
        if (isset($request['unique_only']) && $request['unique_only'] !== '') {
            $filters['unique_only'] = true;
        }

        // Include bot traffic (excluded from all counters by default)
        if (isset($request['include_bots']) && $request['include_bots'] !== '' && $request['include_bots'] !== '0') {
            $filters['include_bots'] = true;
        }

        // Apply default date range if none was set
        if (!$default_range_applied && !isset($filters['date_from']) && !isset($filters['date_to'])) {
            $filters['date_from'] = gmdate('Y-m-d 00:00:00', strtotime('-30 days'));
            $filters['date_to'] = gmdate('Y-m-d 23:59:59');
        }
        
        return $filters;
    }
    
    /**
     * Get summary analytics data
     */
    private function get_summary_data($filters) {
        $cache_key = 'summary_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        try {
            global $wpdb;
            $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
            $where_data  = $this->build_where_template( $filters );

            $params = array_merge( array( $table_clicks ), $where_data['params'] );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $result = $wpdb->get_row(
                $wpdb->prepare(
                    implode( ' ', array(
                        "SELECT
                            COUNT(*) as total_clicks,
                            COUNT(CASE WHEN is_unique_24h = 1 THEN 1 END) as unique_clicks,
                            COUNT(DISTINCT ip_address) as unique_sessions,
                            AVG(processing_time_ms) as avg_processing_time,
                            AVG(CASE WHEN country IS NOT NULL AND country != '' THEN 100 ELSE 0 END) as geo_cache_hit_rate
                        FROM %i
                        WHERE",
                        $where_data['template'],
                    ) ),
                    $params
                ),
                ARRAY_A
            );
            
            // Ensure numeric values
            if ($result) {
                $result['total_clicks'] = intval($result['total_clicks']);
                $result['unique_clicks'] = intval($result['unique_clicks']);
                $result['unique_sessions'] = intval($result['unique_sessions']);
                $result['avg_processing_time'] = round(floatval($result['avg_processing_time']), 2);
                $result['geo_cache_hit_rate'] = round(floatval($result['geo_cache_hit_rate']), 1);
            }
            
            $data = $result ?: [
                'total_clicks' => 0,
                'unique_clicks' => 0,
                'unique_sessions' => 0,
                'avg_processing_time' => 0,
                'geo_cache_hit_rate' => 0
            ];

            wp_cache_set( $cache_key, $data, 'frumbik_analytics', 60 );
            return $data;

        } catch (\Exception $e) {
            return [
                'total_clicks' => 0,
                'unique_clicks' => 0,
                'unique_sessions' => 0,
                'avg_processing_time' => 0,
                'geo_cache_hit_rate' => 0
            ];
        }
    }
    
    /**
     * Get click trends data
     */
    private function get_trends_data($filters) {
        $cache_key = 'trends_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        try {

            global $wpdb;
            $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

            // Use the centralized build_where_template method that handles all filters including categories and tags
            $where_data = $this->build_where_template( $filters );

            // Fallback to days filter if no date range specified
            $extra_where = '';
            if ((!isset($filters['date_from']) || $filters['date_from'] === "") &&
                (!isset($filters['date_to']) || $filters['date_to'] === "")) {
                $extra_where = ' AND clicked_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)';
            }

            $params = array_merge( array( $table_clicks ), $where_data['params'] );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $result = $wpdb->get_results(
                $wpdb->prepare(
                    implode( ' ', array(
                        "SELECT
                            DATE(clicked_at) as date,
                            COUNT(*) as total_clicks,
                            COUNT(CASE WHEN is_unique_24h = 1 THEN 1 END) as unique_clicks
                        FROM %i
                        WHERE",
                        $where_data['template'],
                        $extra_where,
                        "GROUP BY DATE(clicked_at)
                        ORDER BY date ASC",
                    ) ),
                    $params
                ),
                ARRAY_A
            ) ?: [];

            wp_cache_set( $cache_key, $result, 'frumbik_analytics', 60 );
            return $result;

        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * Get browser statistics
     */
    private function get_browser_stats($filters) {
        $cache_key = 'browser_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Check if table exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table existence check.
        $table_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $table_clicks ) ) == $table_clicks;

        if (!$table_exists) {
            return [];
        }

        // Check total row count
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics table query, caching not applicable.
        $total_rows = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $table_clicks ) );

        $where_data = $this->build_where_template( $filters );
        $params = array_merge( array( $table_clicks ), $where_data['params'] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $result = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT browser, COUNT(*) as count
                    FROM %i
                    WHERE",
                    $where_data['template'],
                    "AND browser != ''
                    GROUP BY browser
                    ORDER BY count DESC
                    LIMIT 10",
                ) ),
                $params
            ),
            ARRAY_A
        ) ?: [];

        wp_cache_set( $cache_key, $result, 'frumbik_analytics', 60 );
        return $result;
    }

    /**
     * Get operating system statistics
     */
    private function get_os_stats($filters) {
        $cache_key = 'os_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        $where_data  = $this->build_where_template( $filters );

        $params = array_merge( array( $table_clicks ), $where_data['params'] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $result = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT os, COUNT(*) as count
                    FROM %i
                    WHERE",
                    $where_data['template'],
                    "AND os != ''
                    GROUP BY os
                    ORDER BY count DESC
                    LIMIT 10",
                ) ),
                $params
            ),
            ARRAY_A
        ) ?: [];

        wp_cache_set( $cache_key, $result, 'frumbik_analytics', 60 );
        return $result;
    }

    /**
     * Get device type statistics
     */
    private function get_device_stats($filters) {
        $cache_key = 'device_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        $where_data  = $this->build_where_template( $filters );

        $params = array_merge( array( $table_clicks ), $where_data['params'] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $result = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT device_type, COUNT(*) as count
                    FROM %i
                    WHERE",
                    $where_data['template'],
                    "AND device_type != ''
                    GROUP BY device_type
                    ORDER BY count DESC",
                ) ),
                $params
            ),
            ARRAY_A
        ) ?: [];

        wp_cache_set( $cache_key, $result, 'frumbik_analytics', 60 );
        return $result;
    }

    /**
     * Get geographic statistics
     */
    private function get_geo_stats($filters) {
        $cache_key = 'geo_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        $where_data  = $this->build_where_template( $filters );

        $params = array_merge( array( $table_clicks ), $where_data['params'] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $result = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT country, COUNT(*) as count
                    FROM %i
                    WHERE",
                    $where_data['template'],
                    "AND country != ''
                    GROUP BY country
                    ORDER BY count DESC
                    LIMIT 15",
                ) ),
                $params
            ),
            ARRAY_A
        ) ?: [];

        wp_cache_set( $cache_key, $result, 'frumbik_analytics', 60 );
        return $result;
    }

    /**
     * Get top performing links
     */
    private function get_top_links($filters) {
        $cache_key = 'top_links_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        $where_data   = $this->build_where_template( $filters );

        // First, let's see what link_ids we have in clicks table
        $params = array_merge( array( $table_clicks ), $where_data['params'] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $link_ids_result = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT DISTINCT link_id, COUNT(*) as count FROM %i WHERE",
                    $where_data['template'],
                    "GROUP BY link_id ORDER BY count DESC LIMIT 20",
                ) ),
                $params
            ),
            ARRAY_A
        );

        // Now let's check if these posts exist and what post type they are
        if ( ( $link_ids_result && count( $link_ids_result ) > 0 ) ) {
            $ids = array_map( function( $row ) { return intval( $row['link_id'] ); }, $link_ids_result );
            $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders generated dynamically for IN clause
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
            $posts_result = $wpdb->get_results( $wpdb->prepare(
                "SELECT ID, post_title, post_type, post_status FROM %i WHERE ID IN ($placeholders)",
                $wpdb->posts, ...$ids
            ), ARRAY_A );
        }

        $params = array_merge(
            array( $table_clicks, $wpdb->posts, $wpdb->postmeta, Constants::META_DESTINATION_URL ),
            $where_data['params']
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $result = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT
                        c.link_id,
                        p.post_title as link_title,
                        p.post_type,
                        p.post_status,
                        m.meta_value as destination_url,
                        COUNT(*) as total_clicks,
                        COUNT(DISTINCT c.ip_address) as unique_clicks,
                        AVG(c.processing_time_ms) as avg_processing_time,
                        ROUND(
                            CASE
                                WHEN COUNT(*) > 0 THEN (COUNT(DISTINCT c.ip_address) / COUNT(*)) * 100
                                ELSE 0
                            END, 2
                        ) as ctr_rate,
                        MAX(c.clicked_at) as last_click
                    FROM %i c
                    LEFT JOIN %i p ON c.link_id = p.ID
                    LEFT JOIN %i m ON p.ID = m.post_id AND m.meta_key = %s
                    WHERE",
                    $where_data['template'],
                    "GROUP BY c.link_id, p.post_title, p.post_type, p.post_status, m.meta_value
                    ORDER BY total_clicks DESC
                    LIMIT 10",
                ) ),
                $params
            ),
            ARRAY_A
        );

        $data = $result ?: [];
        wp_cache_set( $cache_key, $data, 'frumbik_analytics', 60 );
        return $data;
    }

    /**
     * Get recent activity
     */
    private function get_recent_activity( $filters ) {
        $cache_key = 'recent_activity_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        $where_data   = $this->build_where_template( $filters );

        $params = array_merge( array( $table_clicks, $wpdb->posts ), $where_data['params'] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $items = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT
                        c.clicked_at,
                        c.link_id,
                        COALESCE(p.post_title, 'Unknown') as link_title,
                        c.referer as referrer,
                        c.traffic_source,
                        c.ip_address,
                        c.user_agent,
                        c.country,
                        c.country_code,
                        c.city,
                        c.browser,
                        c.browser_version,
                        c.os,
                        c.os_version,
                        c.device_type,
                        c.device_brand,
                        c.is_unique,
                        c.is_unique_24h,
                        c.processing_time_ms,
                        c.utm_source,
                        c.utm_medium,
                        c.utm_campaign
                    FROM %i c
                    LEFT JOIN %i p ON c.link_id = p.ID
                    WHERE",
                    $where_data['template'],
                    "ORDER BY c.clicked_at DESC
                    LIMIT 50",
                ) ),
                $params
            ),
            ARRAY_A
        ) ?: [];

        // Post-process items for display (same logic as get_recent_activity_paginated).
        foreach ( $items as &$item ) {
            // Process referrer with enhanced traffic source detection.
            if ( ! empty( $item['traffic_source'] ) && $item['traffic_source'] !== 'Direct' ) {
                $item['referrer_display'] = $this->format_traffic_source_display( $item['traffic_source'] );
                $item['referrer_url']     = $item['referrer'] ?: '';
            } elseif ( empty( $item['referrer'] ) || $item['referrer'] === 'Direct' ) {
                $item['referrer_display'] = 'Direct';
                $item['referrer_url']     = '';
            } else {
                $parsed_url               = wp_parse_url( $item['referrer'] );
                $item['referrer_display'] = $parsed_url['host'] ?? $item['referrer'];
                $item['referrer_url']     = $item['referrer'];

                // Add UTM info if available.
                if ( ! empty( $item['utm_source'] ) || ! empty( $item['utm_campaign'] ) ) {
                    $utm_parts = array();
                    if ( ! empty( $item['utm_source'] ) ) {
                        $utm_parts[] = 'Source: ' . $item['utm_source'];
                    }
                    if ( ! empty( $item['utm_medium'] ) ) {
                        $utm_parts[] = 'Medium: ' . $item['utm_medium'];
                    }
                    if ( ! empty( $item['utm_campaign'] ) ) {
                        $utm_parts[] = 'Campaign: ' . $item['utm_campaign'];
                    }
                    $item['utm_info'] = implode( ' | ', $utm_parts );
                }
            }

            // Enhanced browser display.
            $browser_display = $item['browser'];
            if ( ! empty( $item['browser_version'] ) ) {
                $browser_display .= ' ' . $item['browser_version'];
            }
            $item['browser_display'] = $browser_display;

            // Enhanced OS display.
            $os_display = $item['os'] ?? '';
            if ( ! empty( $item['os_version'] ) ) {
                $os_display .= ' ' . $item['os_version'];
            }
            $item['os_display'] = $os_display;

            // Enhanced device display with brand.
            $device_display = $item['device_type'];
            if ( ! empty( $item['device_brand'] ) ) {
                $device_display .= ' (' . $item['device_brand'] . ')';
            }
            $item['device_display'] = $device_display;

            // Location display.
            if ( ! empty( $item['city'] ) ) {
                $item['location_display'] = $item['city'] . ', ' . $item['country'];
            } else {
                $item['location_display'] = $item['country'];
            }

            // Country display with code.
            $country_display = $item['country'];
            if ( ! empty( $item['country_code'] ) ) {
                $country_display = $item['country'] . ' (' . $item['country_code'] . ')';
            }
            $item['country_display'] = $country_display;
        }
        unset( $item );

        wp_cache_set( $cache_key, $items, 'frumbik_analytics', 60 );
        return $items;
    }

    /**
     * Get top referrers data
     *
     * Extracts domain from referer URL or falls back to traffic_source.
     * Groups by computed domain and returns counts ordered descending.
     *
     * @param array $filters Filter parameters from parse_filters().
     * @return array Top referrers with domain and count keys.
     */
    private function get_top_referrers( $filters ) {
        $cache_key = 'referrers_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        $where_data   = $this->build_where_template( $filters );

        // Bots (visible only with include_bots) get their own bucket instead of
        // polluting "Direct"; internal clicks are grouped as 'internal' instead
        // of showing the site's own domain as a "top referrer".
        $bot_case = $this->bots_excludable() ? "WHEN is_bot = 1 THEN 'bot'" : '';

        $params = array_merge( array( $table_clicks ), $where_data['params'] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $result = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT
                        CASE
                            {$bot_case}
                            WHEN traffic_source = 'internal' THEN 'internal'
                            WHEN referer IS NOT NULL AND referer != ''
                                THEN SUBSTRING_INDEX(
                                    SUBSTRING_INDEX(
                                        REPLACE(REPLACE(referer, 'https://', ''), 'http://', ''),
                                        '/', 1
                                    ), '?', 1
                                )
                            WHEN traffic_source IS NOT NULL AND traffic_source != '' AND traffic_source != 'direct'
                                THEN traffic_source
                            ELSE 'Direct'
                        END AS domain,
                        COUNT(*) AS count
                    FROM %i
                    WHERE",
                    $where_data['template'],
                    "GROUP BY domain
                    ORDER BY count DESC
                    LIMIT 15",
                ) ),
                $params
            ),
            ARRAY_A
        ) ?: array();

        wp_cache_set( $cache_key, $result, 'frumbik_analytics', 60 );
        return $result;
    }

    /**
     * A/B variant stats: clicks per (link, variant) with share of the link's
     * A/B traffic (2.4.0).
     *
     * Joins click_meta (meta_key='ab_variant', written once per click by
     * EnhancedClickTracker). Bot filtering must stay query-time — BotVerifier
     * can flip is_bot after the insert. click_meta's columns (meta_id,
     * click_id, meta_key, meta_value) don't collide with any clicks column,
     * so the unaliased WHERE template is unambiguous in this JOIN.
     *
     * @param array $filters Filter array from parse_filters().
     * @return array[] Rows: link_id, link_title, variant, clicks, share (0-100).
     */
    private function get_ab_variant_stats( $filters ) {
        $cache_key = 'ab_variants_' . md5( wp_json_encode( $filters ) );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        $table_meta   = $wpdb->prefix . Constants::TABLE_CLICK_META;
        $where_data   = $this->build_where_template( $filters );

        $params = array_merge( array( $table_clicks, $table_meta ), $where_data['params'] );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics query
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT link_id, m.meta_value AS variant, COUNT(*) AS clicks
                    FROM %i c
                    INNER JOIN %i m ON m.click_id = c.id AND m.meta_key = 'ab_variant'
                    WHERE",
                    $where_data['template'],
                    'GROUP BY link_id, variant
                    ORDER BY link_id ASC, variant ASC
                    LIMIT 1000',
                ) ),
                $params
            ),
            ARRAY_A
        ) ?: array();

        // If the LIMIT was hit, the cut can land mid-link — drop the last
        // link's rows entirely rather than render a share computed from a
        // partial denominator (a truncated link showing "Variant A 100%"
        // would be worse than not showing it at all).
        if ( count( $rows ) === 1000 ) {
            $last_link_id = (int) $rows[ count( $rows ) - 1 ]['link_id'];
            $rows         = array_values( array_filter( $rows, function ( $row ) use ( $last_link_id ) {
                return (int) $row['link_id'] !== $last_link_id;
            } ) );
        }

        // One IN() query instead of a get_the_title() lookup per row.
        $link_ids = array_values( array_unique( array_map( 'intval', array_column( $rows, 'link_id' ) ) ) );
        if ( ! empty( $link_ids ) && function_exists( '_prime_post_caches' ) ) {
            _prime_post_caches( $link_ids, false, false );
        }

        // Per-link totals for share calculation + resolve titles.
        $totals = array();
        foreach ( $rows as $row ) {
            $link_id            = (int) $row['link_id'];
            $totals[ $link_id ] = ( $totals[ $link_id ] ?? 0 ) + (int) $row['clicks'];
        }

        $result = array();
        foreach ( $rows as $row ) {
            $link_id  = (int) $row['link_id'];
            $clicks   = (int) $row['clicks'];
            $total    = max( 1, $totals[ $link_id ] );
            $title    = get_the_title( $link_id );
            $result[] = array(
                'link_id'    => $link_id,
                'link_title' => $title ? $title : ( '#' . $link_id ),
                'variant'    => (string) $row['variant'],
                'clicks'     => $clicks,
                'share'      => round( 100 * $clicks / $total, 1 ),
            );
        }

        wp_cache_set( $cache_key, $result, 'frumbik_analytics', 60 );
        return $result;
    }

    /**
     * Build a WHERE template with placeholders and separate params from filters.
     *
     * Returns an array with 'template' (SQL with %s/%d placeholders) and
     * 'params' (corresponding values). Callers merge these into their own
     * prepare() call so that prepare() is always the outermost wrapper.
     *
     * @param array $filters Filter array from parse_filters().
     * @return array{template: string, params: array} WHERE template and params.
     */
    private function build_where_template( $filters ) {
        $result = $this->build_where_clause( $filters );

        return array(
            'template' => $result['where_clause'],
            'params'   => $result['params'],
        );
    }

    /**
     * Build WHERE clause from filters - SECURE VERSION
     */
    private function build_where_clause($filters) {
        global $wpdb;
        $conditions = ['1=1'];
        $params = array();

        // link_id filter - use placeholder for consistency
        if (!empty($filters['link_id'])) {
            $conditions[] = 'link_id = %d';
            $params[] = intval($filters['link_id']);
        }

        // Category filter - get all link IDs that belong to selected categories
        if (!empty($filters['category_ids']) && is_array($filters['category_ids'])) {
            $category_links = get_posts([
                'post_type' => Constants::POST_TYPE_AFFILIATE_LINK,
                'post_status' => 'publish',
                'numberposts' => 1000,
                'fields' => 'ids',
                'tax_query' => [
                    [
                        'taxonomy' => Constants::TAXONOMY_AFFILIATE_CATEGORY,
                        'field' => 'term_id',
                        'terms' => $filters['category_ids'],
                        'operator' => 'IN'
                    ]
                ]
            ]);

            if (!empty($category_links)) {
                $link_ids = array_map('intval', $category_links);
                $placeholders = implode(',', array_fill(0, count($link_ids), '%d'));
                $conditions[] = "link_id IN ($placeholders)";
                $params = array_merge($params, $link_ids);
            } else {
                // No links in selected categories, return no results
                $conditions[] = '1=0';
            }
        }

        // Tag filter - get all link IDs that have selected tags
        if (!empty($filters['tag_ids']) && is_array($filters['tag_ids'])) {
            $tag_links = get_posts([
                'post_type' => Constants::POST_TYPE_AFFILIATE_LINK,
                'post_status' => 'publish',
                'numberposts' => 1000,
                'fields' => 'ids',
                'tax_query' => [
                    [
                        'taxonomy' => Constants::TAXONOMY_AFFILIATE_TAG,
                        'field' => 'term_id',
                        'terms' => $filters['tag_ids'],
                        'operator' => 'IN'
                    ]
                ]
            ]);

            if (!empty($tag_links)) {
                $link_ids = array_map('intval', $tag_links);
                $placeholders = implode(',', array_fill(0, count($link_ids), '%d'));
                $conditions[] = "link_id IN ($placeholders)";
                $params = array_merge($params, $link_ids);
            } else {
                // No links with selected tags, return no results
                $conditions[] = '1=0';
            }
        }

        if (!empty($filters['date_from'])) {
            $conditions[] = "clicked_at >= %s";
            $params[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $conditions[] = "clicked_at <= %s";
            $params[] = $filters['date_to'];
        }

        if (!empty($filters['unique_only'])) {
            $conditions[] = 'is_unique_24h = 1';
        }

        // Exclude bot traffic by default — opt back in with the
        // "Include bot traffic" checkbox (include_bots filter).
        if ( empty( $filters['include_bots'] ) && $this->bots_excludable() ) {
            $conditions[] = 'is_bot = 0';
        }

        // Join conditions - they contain placeholders, params array has corresponding values
        $where_clause = implode(' AND ', $conditions);

        return ['where_clause' => $where_clause, 'params' => $params];
    }

    /**
     * Whether the is_bot column exists (DB schema >= 2.6.0). Guards every
     * query that references the bot columns so a pre-migration request never
     * produces a SQL error.
     *
     * @return bool
     */
    private function bots_excludable() {
        static $excludable = null;
        if ( null === $excludable ) {
            // Marker is written only after the is_bot/bot_name columns exist.
            $excludable = (bool) get_option( 'frumbik_migration_260_done' );
        }
        return $excludable;
    }

    /**
     * Human-readable label for an internal referrer: the source page title
     * (or path) instead of the bare "Internal".
     *
     * @param string $referer_url Full internal referrer URL.
     * @return string
     */
    private function format_internal_referrer( $referer_url ) {
        $cache_key = 'ref_title_' . md5( $referer_url );
        $cached    = wp_cache_get( $cache_key, 'frumbik_analytics' );
        if ( false !== $cached ) {
            return $cached;
        }

        $path  = wp_parse_url( $referer_url, PHP_URL_PATH );
        $label = $path ? $path : '/';

        $post_id = url_to_postid( $referer_url );
        if ( $post_id ) {
            $title = get_the_title( $post_id );
            if ( '' !== $title ) {
                $label = $title;
            }
        }

        wp_cache_set( $cache_key, $label, 'frumbik_analytics', 3600 );

        return $label;
    }
    
    /**
     * AJAX handler for data export
     */
    public function ajax_export_analytics() {
        // Verify nonce - dies on failure
        check_ajax_referer('frumbik_analytics_nonce', 'nonce', true);

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        // Extract only needed filter fields
        $filter_data = array(
            'date_range' => isset($_POST['date_range']) ? \sanitize_text_field(\wp_unslash($_POST['date_range'])) : '',
            'date_from' => isset($_POST['date_from']) ? \sanitize_text_field(\wp_unslash($_POST['date_from'])) : '',
            'date_to' => isset($_POST['date_to']) ? \sanitize_text_field(\wp_unslash($_POST['date_to'])) : '',
            'link_id' => isset($_POST['link_id']) ? intval($_POST['link_id']) : '',
            'category_ids' => isset($_POST['category_ids']) && is_array($_POST['category_ids']) ? array_map('intval', $_POST['category_ids']) : (isset($_POST['category_ids']) ? intval($_POST['category_ids']) : ''),
            'category_id' => isset($_POST['category_id']) ? intval($_POST['category_id']) : '',
            'tag_ids' => isset($_POST['tag_ids']) && is_array($_POST['tag_ids']) ? array_map('intval', $_POST['tag_ids']) : (isset($_POST['tag_ids']) ? intval($_POST['tag_ids']) : ''),
            'tag_id' => isset($_POST['tag_id']) ? intval($_POST['tag_id']) : '',
            'unique_only' => isset($_POST['unique_only']) ? \sanitize_text_field(\wp_unslash($_POST['unique_only'])) : '',
            'include_bots' => isset($_POST['include_bots']) ? \sanitize_text_field(\wp_unslash($_POST['include_bots'])) : ''
        );
        $filters = $this->parse_filters($filter_data);

        try {
            $data = $this->get_export_data($filters);
            $filename = 'frumbik-analytics-' . gmdate('Y-m-d-H-i-s') . '.csv';
            
            // Create CSV content in memory
            $csv_content = '';
            
            // Add UTF-8 BOM for proper encoding
            $csv_content .= "\xEF\xBB\xBF";
            
            // Create CSV headers
            $headers = [
                'ID',
                'Date/Time',
                'Link ID',
                'Link Title',
                'Link Slug',
                'Link URL',
                'IP Address',
                'Click Type',
                'User Agent',
                'Referrer',
                'Country',
                'Country Code',
                'City',
                'Latitude',
                'Longitude',
                'Timezone',
                'Browser',
                'Browser Version',
                'OS',
                'OS Version',
                'Device Type',
                'Device Brand',
                'Traffic Source',
                'UTM Source',
                'UTM Medium',
                'UTM Campaign',
                'Is Unique',
                'Is Unique 24h',
                'Session Fingerprint',
                'Geo Provider',
                'Geo Cached',
                'Processing Time (ms)'
            ];
            
            // Convert headers to CSV line
            $csv_content .= '"' . implode('","', $headers) . '"' . "\n";
            
            // Add data rows
            foreach ($data as $row) {
                $link_slug = \get_post_meta( $row['link_id'], Constants::META_FULL_SLUG, true );
                $csv_row = [
                    $row['id'],
                    $row['clicked_at'],
                    $row['link_id'],
                    $row['link_title'] ?? 'Unknown',
                    $link_slug,
                    $row['link_url'] ?? '',
                    $this->anonymize_ip( $row['ip_address'] ),
                    ! empty( $row['is_unique_24h'] ) ? 'Unique' : 'Repeat',
                    $row['user_agent'],
                    $row['referer'],
                    $row['country'],
                    $row['country_code'],
                    $row['city'],
                    $row['latitude'],
                    $row['longitude'],
                    $row['timezone'],
                    $row['browser'],
                    $row['browser_version'],
                    $row['os'],
                    $row['os_version'],
                    $row['device_type'],
                    $row['device_brand'],
                    $row['traffic_source'],
                    $row['utm_source'],
                    $row['utm_medium'],
                    $row['utm_campaign'],
                    $row['is_unique'] ? 'Yes' : 'No',
                    $row['is_unique_24h'] ? 'Yes' : 'No',
                    $row['session_fingerprint'],
                    $row['geo_provider'],
                    $row['geo_cached'] ? 'Yes' : 'No',
                    $row['processing_time_ms']
                ];
                
                // Escape CSV values and add to content
                $escaped_row = array_map(function($value) {
                    // Convert to string and escape quotes
                    $value = (string) $value;
                    $value = str_replace('"', '""', $value);
                    return '"' . $value . '"';
                }, $csv_row);
                
                $csv_content .= implode(',', $escaped_row) . "\n";
            }
            
            // Return success response with CSV data
            wp_send_json_success([
                'csv_data' => $csv_content,
                'filename' => $filename,
                'record_count' => count($data)
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error(esc_html__('An error occurred. Please try again.', 'frumbik-affiliate-hub'));
        }
    }
    
    /**
     * Get data for export
     */
    private function get_export_data($filters) {
        global $wpdb;

        $table_clicks = $wpdb->prefix . \Frumbik\AffiliateHub\Core\Constants::TABLE_LINK_CLICKS;

        // Build WHERE clause using same logic as recent activity
        $where_conditions = ['1=1'];
        $where_values = [];

        // Date filters
        if (!empty($filters['date_from'])) {
            $where_conditions[] = 'c.clicked_at >= %s';
            $where_values[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $where_conditions[] = 'c.clicked_at <= %s';
            $where_values[] = $filters['date_to'];
        }

        // Link filter
        if (!empty($filters['link_id'])) {
            $where_conditions[] = 'c.link_id = %d';
            $where_values[] = $filters['link_id'];
        }

        // Category filter
        if (!empty($filters['category_ids']) && is_array($filters['category_ids'])) {
            $category_placeholders = implode(',', array_fill(0, count($filters['category_ids']), '%d'));
            $where_conditions[] = "c.link_id IN (
                SELECT DISTINCT object_id
                FROM %i tr
                JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                WHERE tt.taxonomy = %s
                AND tt.term_id IN ($category_placeholders)
            )";
            $where_values[] = $wpdb->term_relationships;
            $where_values[] = $wpdb->term_taxonomy;
            $where_values[] = \Frumbik\AffiliateHub\Core\Constants::TAXONOMY_AFFILIATE_CATEGORY;
            $where_values = \array_merge($where_values, $filters['category_ids']);
        }

        // Tag filter
        if (!empty($filters['tag_ids']) && is_array($filters['tag_ids'])) {
            $tag_placeholders = implode(',', array_fill(0, count($filters['tag_ids']), '%d'));
            $where_conditions[] = "c.link_id IN (
                SELECT DISTINCT object_id
                FROM %i tr
                JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                WHERE tt.taxonomy = %s
                AND tt.term_id IN ($tag_placeholders)
            )";
            $where_values[] = $wpdb->term_relationships;
            $where_values[] = $wpdb->term_taxonomy;
            $where_values[] = \Frumbik\AffiliateHub\Core\Constants::TAXONOMY_AFFILIATE_TAG;
            $where_values = \array_merge($where_values, $filters['tag_ids']);
        }

        // Unique clicks filter — was missing here, so "Unique clicks only" had
        // no effect on the CSV.
        if ( ! empty( $filters['unique_only'] ) ) {
            $where_conditions[] = 'c.is_unique_24h = 1';
        }

        // Exclude bot traffic by default — mirrors build_where_clause() and
        // get_export_data_batch() (the streaming export already did this, so the
        // same site got different CSVs depending on whether it crossed the
        // 5000-click streaming threshold).
        if ( empty( $filters['include_bots'] ) && $this->bots_excludable() ) {
            $where_conditions[] = 'c.is_bot = 0';
        }

        // Build single SQL template with all placeholders and a single prepare() call.
        $where_clause_tpl = implode( ' AND ', $where_conditions );

        $params = array_merge( array( $table_clicks, $wpdb->posts ), $where_values );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics export query; caching not applicable for large datasets
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        return $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT
                        c.id,
                        c.clicked_at,
                        c.link_id,
                        COALESCE(p.post_title, 'Unknown') as link_title,
                        p.guid as link_url,
                        c.ip_address,
                        c.user_agent,
                        c.referer,
                        c.country,
                        c.country_code,
                        c.city,
                        c.latitude,
                        c.longitude,
                        c.timezone,
                        c.browser,
                        c.browser_version,
                        c.os,
                        c.os_version,
                        c.device_type,
                        c.device_brand,
                        c.traffic_source,
                        c.utm_source,
                        c.utm_medium,
                        c.utm_campaign,
                        c.is_unique,
                        c.is_unique_24h,
                        c.session_fingerprint,
                        c.geo_provider,
                        c.geo_cached,
                        c.processing_time_ms
                    FROM %i c
                    LEFT JOIN %i p ON c.link_id = p.ID
                    WHERE",
                    $where_clause_tpl,
                    "ORDER BY c.clicked_at DESC
                    LIMIT 50000",
                ) ),
                $params
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * AJAX handler for paginated recent activity
     */
    public function ajax_get_recent_activity() {
        header('Content-Type: application/json');

        // Verify nonce - dies on failure
        check_ajax_referer('frumbik_analytics_nonce', 'nonce', true);

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }

        try {
            // Get parameters safely
            $page = \max(1, \intval($_POST['page'] ?? 1));
            $per_page = \max(1, \min(200, \intval($_POST['per_page'] ?? 25)));
            $sort_by = sanitize_text_field(wp_unslash($_POST['sort_by'] ?? 'click_time'));
            $sort_order = sanitize_text_field(wp_unslash($_POST['sort_order'] ?? 'DESC'));
            
            
            
            // Get filters
            $filters = [];
            if (!empty($_POST['date_from'])) {
                $filters['date_from'] = sanitize_text_field(wp_unslash($_POST['date_from']));
            }
            if (!empty($_POST['date_to'])) {
                $filters['date_to'] = sanitize_text_field(wp_unslash($_POST['date_to']));
            }
            
            // Apply default date range if none specified (last 30 days)
            if (empty($filters['date_from']) && empty($filters['date_to'])) {
                // Check if date_range is provided in request
                $date_range = sanitize_text_field(wp_unslash($_POST['date_range'] ?? '30'));
                if (is_numeric($date_range) && intval($date_range) > 0) {
                    $range = intval($date_range);
                    $filters['date_from'] = gmdate('Y-m-d 00:00:00', strtotime("-{$range} days"));
                    $filters['date_to'] = gmdate('Y-m-d 23:59:59');
                } else {
                    // Fallback to 30 days
                    $filters['date_from'] = gmdate('Y-m-d 00:00:00', strtotime('-30 days'));
                    $filters['date_to'] = gmdate('Y-m-d 23:59:59');
                }
            }
            
            if (!empty($_POST['link_id'])) {
                $filters['link_id'] = \intval($_POST['link_id']);
            }
            if (!empty($_POST['category_ids']) && is_array($_POST['category_ids'])) {
                $filters['category_ids'] = array_map('intval', $_POST['category_ids']);
            }
            if (!empty($_POST['tag_ids']) && is_array($_POST['tag_ids'])) {
                $filters['tag_ids'] = array_map('intval', $_POST['tag_ids']);
            }
            if ( ! empty( $_POST['unique_only'] ) ) {
                $filters['unique_only'] = true;
            }

            // Include bot traffic — same semantics as parse_filters(): any value
            // other than '' / '0' turns bots back on. This read was missing, so
            // the "Include bot traffic" checkbox had no effect on this table
            // while it worked everywhere else on the dashboard.
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified at the top of this handler.
            if ( isset( $_POST['include_bots'] ) ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified at the top of this handler.
                $include_bots = sanitize_text_field( wp_unslash( $_POST['include_bots'] ) );
                if ( '' !== $include_bots && '0' !== $include_bots ) {
                    $filters['include_bots'] = true;
                }
            }

            // Get data using existing method
            $data = $this->get_recent_activity_paginated($filters, $page, $per_page, $sort_by, $sort_order);
            
            
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON API response for admin AJAX endpoint; wp_json_encode() ensures valid JSON encoding.
            echo wp_json_encode(['success' => true, 'data' => $data]);
            wp_die();
            
        } catch (\Exception $e) {
            
            echo wp_json_encode([
                'success' => false,
                'data' => [
                    'message' => esc_html__('Error loading recent activity.', 'frumbik-affiliate-hub'),
                ]
            ]);
            wp_die();
        }
    }

    /**
     * Get paginated recent activity data
     */
    private function get_recent_activity_paginated($filters, $page = 1, $per_page = 25, $sort_by = 'click_time', $sort_order = 'DESC') {
        global $wpdb;
        
        
        $table_name = $wpdb->prefix . 'affiliate_hub_link_clicks';
        
        // Check if table exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table existence check.
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name));
        if (!$table_exists) {

            throw new Exception("Clicks table does not exist");
        }



        // Simple query first - just count all records
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics table query, caching not applicable.
        $total_count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $table_name ) );
        
        
        if ($total_count == 0) {
            
            return [
                'items' => [],
                'pagination' => [
                    'current_page' => 1,
                    'per_page' => $per_page,
                    'total_items' => 0,
                    'total_pages' => 0,
                    'showing_from' => 0,
                    'showing_to' => 0
                ],
                'sort' => [
                    'column' => $sort_by,
                    'order' => $sort_order
                ]
            ];
        }
        
        // If we have records, continue with the full query
        
        
        // Build WHERE clause
        $where_conditions = ['1=1'];
        $where_values = [];

        // Date filters
        if (!empty($filters['date_from'])) {
            $where_conditions[] = 'clicked_at >= %s';
            $where_values[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $where_conditions[] = 'clicked_at <= %s';
            $where_values[] = $filters['date_to'];
        }

        // Link filter
        if (!empty($filters['link_id'])) {
            $where_conditions[] = 'link_id = %d';
            $where_values[] = $filters['link_id'];
        }

        // Category filter
        if (!empty($filters['category_ids']) && is_array($filters['category_ids'])) {
            $category_placeholders = implode(',', array_fill(0, count($filters['category_ids']), '%d'));
            $where_conditions[] = "link_id IN (
                SELECT DISTINCT object_id
                FROM %i tr
                JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                WHERE tt.taxonomy = %s
                AND tt.term_id IN ($category_placeholders)
            )";
            $where_values[] = $wpdb->term_relationships;
            $where_values[] = $wpdb->term_taxonomy;
            $where_values[] = Constants::TAXONOMY_AFFILIATE_CATEGORY;
            $where_values = \array_merge($where_values, $filters['category_ids']);
        }

        // Tag filter
        if (!empty($filters['tag_ids']) && is_array($filters['tag_ids'])) {
            $tag_placeholders = implode(',', array_fill(0, count($filters['tag_ids']), '%d'));
            $where_conditions[] = "link_id IN (
                SELECT DISTINCT object_id
                FROM %i tr
                JOIN %i tt ON tr.term_taxonomy_id = tt.term_taxonomy_id
                WHERE tt.taxonomy = %s
                AND tt.term_id IN ($tag_placeholders)
            )";
            $where_values[] = $wpdb->term_relationships;
            $where_values[] = $wpdb->term_taxonomy;
            $where_values[] = Constants::TAXONOMY_AFFILIATE_TAG;
            $where_values = \array_merge($where_values, $filters['tag_ids']);
        }

        // Unique clicks filter.
        if ( ! empty( $filters['unique_only'] ) ) {
            $where_conditions[] = 'is_unique_24h = 1';
        }

        // Exclude bot traffic by default — mirrors build_where_clause().
        // Must stay ABOVE the implode() below so it applies to BOTH the count
        // query and the data query. The bots_excludable() guard is mandatory:
        // sites that have not run the 2.6.0 migration have no is_bot column.
        if ( empty( $filters['include_bots'] ) && $this->bots_excludable() ) {
            $where_conditions[] = 'is_bot = 0';
        }

        // Build WHERE clause - conditions already have placeholders, just join with AND
        //
        // NOTE: this method deliberately builds its own WHERE instead of using
        // build_where_template() (pagination + a separate COUNT query + the %i
        // table names passed through $where_values make a swap risky). The cost
        // is that EVERY filter must be implemented twice — that duplication is
        // exactly why "Include bot traffic" silently did nothing here until 2.5.1.
        // Add any new filter in BOTH places.
        $where_clause_tpl = \count($where_conditions) > 0 ? implode( ' AND ', $where_conditions ) : '1=1';

        // Validate sort column - use whitelist to prevent SQL injection
        $allowed_sort_columns = [
            'click_time' => 'clicked_at',
            'link_title' => 'link_title',
            'referrer' => 'referer',
            'ip_address' => 'ip_address',
            'browser' => 'browser',
            'os' => 'os',
            'device' => 'device_type',
            'country' => 'country'
        ];

        $sort_column = $allowed_sort_columns[$sort_by] ?? 'clicked_at';
        // Validate sort order - use whitelist
        $sort_order = \in_array( \strtoupper( $sort_order ), ['ASC', 'DESC'], true ) ? \strtoupper( $sort_order ) : 'DESC';

        // Get total count - single prepare() with all placeholders
        $count_params = array_merge( array( $table_name, $wpdb->posts ), $where_values );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics table query, caching not applicable
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $total_items = $wpdb->get_var(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT COUNT(*) FROM %i c LEFT JOIN %i p ON c.link_id = p.ID WHERE",
                    $where_clause_tpl,
                ) ),
                $count_params
            )
        );

        // Check for database errors
        if ($wpdb->last_error) {
            throw new Exception("Count query failed");
        }

        // Calculate pagination
        $offset = ($page - 1) * $per_page;
        $total_pages = \ceil($total_items / $per_page);

        // Bot columns exist from schema 2.6.0 only — select them conditionally.
        $bot_columns = $this->bots_excludable()
            ? "c.is_bot,
                        c.bot_name,"
            : "0 as is_bot,
                        '' as bot_name,";

        // Get data - $sort_column/$sort_order validated against whitelists above
        $data_params = array_merge( array( $table_name, $wpdb->posts ), $where_values, array( $per_page, $offset ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics table query, caching not applicable
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; $sort_column/$sort_order validated against strict whitelists; all values via prepare().
        $items = $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT
                        c.clicked_at,
                        c.link_id,
                        COALESCE(p.post_title, 'Unknown') as link_title,
                        c.referer as referrer,
                        c.ip_address,
                        c.browser,
                        c.browser_version,
                        c.os,
                        c.os_version,
                        c.device_type,
                        c.device_brand,
                        {$bot_columns}
                        c.country,
                        c.country_code,
                        c.city,
                        c.geo_provider,
                        c.traffic_source,
                        c.utm_source,
                        c.utm_medium,
                        c.utm_campaign,
                        c.is_unique,
                        c.is_unique_24h,
                        c.processing_time_ms
                    FROM %i c
                    LEFT JOIN %i p ON c.link_id = p.ID
                    WHERE",
                    $where_clause_tpl,
                    "ORDER BY {$sort_column} {$sort_order}
                    LIMIT %d OFFSET %d",
                ) ),
                $data_params
            ),
            ARRAY_A
        );

        // Check for database errors
        if ($wpdb->last_error) {
            throw new Exception("Database query failed");
        }
        
        
        
        $anonymize_display = ( '1' === get_option( Constants::OPTION_ANONYMIZE_IP_DISPLAY, '0' ) );
        $site_host         = (string) wp_parse_url( home_url(), PHP_URL_HOST );

        // Process items for display
        foreach ($items as &$item) {
            // Format date
            $item['formatted_date'] = gmdate('Y-m-d H:i:s', strtotime($item['clicked_at']));

            $is_bot_row = ! empty( $item['is_bot'] ) || 'Bot' === $item['device_type'];

            // Process referrer with enhanced traffic source detection
            if ( $is_bot_row ) {
                $item['referrer_display'] = __( 'Bot / Crawler', 'frumbik-affiliate-hub' );
                $item['referrer_url'] = $item['referrer'] ?: '';
            } elseif ( 'internal' === $item['traffic_source'] && ! empty( $item['referrer'] ) ) {
                // Show WHICH page the click came from instead of a bare "Internal".
                $item['referrer_display'] = $this->format_internal_referrer( $item['referrer'] );
                $item['referrer_url'] = $item['referrer'];
                $item['referrer_kind'] = 'internal';
            } elseif (!empty($item['traffic_source']) && $item['traffic_source'] !== 'Direct' && strtolower($item['traffic_source']) !== 'direct') {
                // Use enhanced traffic source when available - format for display
                $label = $this->format_traffic_source_display($item['traffic_source']);
                $host  = $item['referrer'] ? ( wp_parse_url( $item['referrer'], PHP_URL_HOST ) ?: '' ) : '';
                if ( $host && strtolower( $host ) !== strtolower( $site_host ) && false === stripos( $label, $host ) ) {
                    $label .= ' (' . $host . ')';
                }
                $item['referrer_display'] = $label;
                $item['referrer_url'] = $item['referrer'] ?: '';
            } else if ((!$item['referrer'] || $item['referrer'] === "") || $item['referrer'] === 'Direct') {
                $item['referrer_display'] = 'Direct';
                $item['referrer_url'] = '';
            } else {
                $parsed_url = wp_parse_url($item['referrer']);
                $item['referrer_display'] = $parsed_url['host'] ?? $item['referrer'];
                $item['referrer_url'] = $item['referrer'];
            }

            // Add UTM info if available (regardless of the referrer branch).
            if (!empty($item['utm_source']) || !empty($item['utm_campaign'])) {
                $utm_parts = [];
                if (!empty($item['utm_source'])) $utm_parts[] = 'Source: ' . $item['utm_source'];
                if (!empty($item['utm_medium'])) $utm_parts[] = 'Medium: ' . $item['utm_medium'];
                if (!empty($item['utm_campaign'])) $utm_parts[] = 'Campaign: ' . $item['utm_campaign'];
                $item['utm_info'] = implode(' | ', $utm_parts);
            }

            // Optional GDPR-friendly display: mask the last IP octet in the UI
            // (full IP stays in the database for geo/dedup purposes).
            if ( $anonymize_display && ! empty( $item['ip_address'] ) ) {
                $item['ip_address'] = $this->anonymize_ip( $item['ip_address'] );
            }

            // Enhanced device info with brand
            $device_icons = [
                'Desktop' => '🖥️',
                'Mobile' => '📱',
                'Tablet' => '📱',
                'Bot' => '🤖'
            ];
            $item['device_icon'] = $device_icons[$item['device_type']] ?? '❓';

            // Enhanced device display with brand if available
            $device_display = $item['device_type'];
            if (!empty($item['device_brand'])) {
                $device_display .= ' (' . $item['device_brand'] . ')';
            }
            $item['device_display'] = $device_display;

            // Enhanced browser info with version
            if ( $is_bot_row && ! empty( $item['bot_name'] ) ) {
                // Show the crawler's name where the browser would be —
                // "SeznamBot" instead of "Unknown".
                $browser_display = $item['bot_name'];
            } else {
                $browser_display = $item['browser'];
                if (!empty($item['browser_version'])) {
                    $browser_display .= ' ' . $item['browser_version'];
                }
            }
            $item['browser_display'] = $browser_display;

            // Enhanced OS info with version
            $os_display = $item['os'];
            if (!empty($item['os_version'])) {
                $os_display .= ' ' . $item['os_version'];
            }
            if ( '' === $os_display ) {
                $os_display = $is_bot_row ? '—' : 'Unknown';
            }
            $item['os_display'] = $os_display;

            // Enhanced country display with flag and code
            $country_display = $item['country'];
            if (!empty($item['country_code'])) {
                // Simple flag display - just use country code in brackets
                $country_display = $item['country'] . ' (' . $item['country_code'] . ')';
            }
            $item['country_display'] = $country_display;

            // City info
            if (!empty($item['city']) && !empty($item['country'])) {
                $item['location_display'] = $item['city'] . ', ' . $item['country'];
            } elseif (!empty($item['country'])) {
                $item['location_display'] = $item['country'];
            } else {
                // No geo data stored: distinguish "enrichment still running"
                // from a permanently unresolved location.
                $is_fresh = ( strtotime( $item['clicked_at'] ) > ( time() - 15 * MINUTE_IN_SECONDS ) );
                $item['location_display'] = ( 'pending' === ( $item['geo_provider'] ?? '' ) && $is_fresh )
                    ? __( 'Pending…', 'frumbik-affiliate-hub' )
                    : __( 'Unknown', 'frumbik-affiliate-hub' );
            }
            
            // Unique indicators
            $item['unique_indicator'] = '';
            if ($item['is_unique']) {
                $item['unique_indicator'] .= '🆕 ';
            }
            if ($item['is_unique_24h']) {
                $item['unique_indicator'] .= '24h ';
            }
            
            // Processing time formatting
            if ($item['processing_time_ms'] > 0) {
                $item['processing_time_display'] = $item['processing_time_ms'] . 'ms';
            } else {
                $item['processing_time_display'] = '-';
            }
            
            // Link edit URL
            $item['edit_url'] = \admin_url("post.php?post={$item['link_id']}&action=edit");
        }
        
        $result = [
            'items' => $items,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $per_page,
                'total_items' => (int)$total_items,
                'total_pages' => $total_pages,
                'showing_from' => \min($offset + 1, $total_items),
                'showing_to' => \min($offset + $per_page, $total_items)
            ],
            'sort' => [
                'column' => $sort_by,
                'order' => $sort_order
            ]
        ];
        
        
        
        return $result;
    }
    
    /**
     * Format traffic source for display
     * 
     * @param string $traffic_source
     * @return string
     */
    private function format_traffic_source_display($traffic_source) {
        $display_names = [
            // Social media apps
            'social_reddit_app' => 'Reddit (App)',
            'social_facebook_app' => 'Facebook (App)',
            'social_twitter_app' => 'Twitter (App)',
            'social_instagram_app' => 'Instagram (App)',
            'social_linkedin_app' => 'LinkedIn (App)',
            
            // Social media web
            'social_reddit' => 'Reddit',
            'social_facebook' => 'Facebook',
            'social_twitter' => 'Twitter',
            'social_instagram' => 'Instagram',
            'social_linkedin' => 'LinkedIn',
            'social_youtube' => 'YouTube',
            'social_tiktok' => 'TikTok',
            
            // Mobile browsers and webviews
            'social_mobile_webview' => 'Social Media (Mobile)',
            'mobile_direct' => 'Mobile Browser',
            
            // Search engines
            'search_google' => 'Google Search',
            'search_bing' => 'Bing Search',
            'search_yahoo' => 'Yahoo Search',
            'search_duckduckgo' => 'DuckDuckGo',
            'search_baidu' => 'Baidu',
            
            // UTM sources
            'utm_email' => 'Email Campaign',
            'utm_newsletter' => 'Newsletter',
            'utm_campaign' => 'Campaign',
            
            // Generic
            'referral' => 'External Website',
            'internal' => 'Internal',
            'direct' => 'Direct',
            'bot' => 'Bot / Crawler'
        ];
        
        // Check if we have a custom display name
        if (isset($display_names[$traffic_source])) {
            return $display_names[$traffic_source];
        }
        
        // If it starts with utm_, format it nicely
        if (strpos($traffic_source, 'utm_') === 0) {
            $source = substr($traffic_source, 4);
            return ucfirst($source) . ' (UTM)';
        }
        
        // Fallback to the original traffic source
        return ucfirst(str_replace('_', ' ', $traffic_source));
    }

    /**
     * Anonymize an IP address for GDPR compliance in exports.
     *
     * Replaces the last octet of IPv4 with "xxx" and the last group of IPv6 with "xxxx".
     *
     * @param string $ip The IP address to anonymize.
     * @return string The anonymized IP address.
     */
    private function anonymize_ip( $ip ) {
        if ( empty( $ip ) ) {
            return '';
        }

        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 ) ) {
            return preg_replace( '/\.\d+$/', '.xxx', $ip );
        }

        if ( filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 ) ) {
            $last_colon = strrpos( $ip, ':' );
            if ( false !== $last_colon ) {
                return substr( $ip, 0, $last_colon ) . ':xxxx';
            }
        }

        return $ip;
    }

    /**
     * Stream large CSV exports directly to the browser.
     *
     * Processes data in batches of 1000 rows to keep memory usage low.
     * Registered on admin_post_frumbik_stream_export action.
     */
    public function stream_export_csv() {
        // Verify capabilities.
        if ( ! \current_user_can( 'manage_options' ) ) {
            \wp_die( \esc_html__( 'You do not have permission to export analytics data.', 'frumbik-affiliate-hub' ), 403 );
        }

        // Verify nonce.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified immediately below with check_admin_referer.
        if ( ! isset( $_GET['_wpnonce'] ) || ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'frumbik_stream_export' ) ) {
            \wp_die( \esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ), 403 );
        }

        // Parse filters from GET parameters.
        $filters = array();

        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Nonce already verified above.
        $date_range = isset( $_GET['date_range'] ) ? \sanitize_text_field( \wp_unslash( $_GET['date_range'] ) ) : '30';
        $link_id    = isset( $_GET['link_id'] ) ? \absint( $_GET['link_id'] ) : 0;

        if ( isset( $_GET['date_from'] ) && isset( $_GET['date_to'] ) ) {
            $filters['date_from'] = \sanitize_text_field( \wp_unslash( $_GET['date_from'] ) );
            $filters['date_to']   = \sanitize_text_field( \wp_unslash( $_GET['date_to'] ) );
        } elseif ( is_numeric( $date_range ) && intval( $date_range ) > 0 ) {
            $range                = intval( $date_range );
            $filters['date_from'] = gmdate( 'Y-m-d 00:00:00', strtotime( "-{$range} days" ) );
            $filters['date_to']   = gmdate( 'Y-m-d 23:59:59' );
        } else {
            $filters['date_from'] = gmdate( 'Y-m-d 00:00:00', strtotime( '-30 days' ) );
            $filters['date_to']   = gmdate( 'Y-m-d 23:59:59' );
        }

        if ( $link_id > 0 ) {
            $filters['link_id'] = $link_id;
        }

        if ( isset( $_GET['unique_only'] ) && '1' === $_GET['unique_only'] ) {
            $filters['unique_only'] = '1';
        }

        if ( isset( $_GET['include_bots'] ) && '1' === $_GET['include_bots'] ) {
            $filters['include_bots'] = '1';
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        $filename = 'frumbik-analytics-' . gmdate( 'Y-m-d-H-i-s' ) . '.csv';

        // Set streaming headers.
        \nocache_headers();
        header( 'Content-Type: text/csv; charset=utf-8' );
        header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );

        // Open output stream.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Writing CSV to php://output for streaming download.
        $output = fopen( 'php://output', 'w' );

        if ( ! $output ) {
            exit;
        }

        // UTF-8 BOM for proper encoding in Excel.
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Writing BOM to php://output stream.
        fwrite( $output, "\xEF\xBB\xBF" );

        // CSV headers.
        $csv_headers = array(
            'ID',
            'Date/Time',
            'Link ID',
            'Link Title',
            'Link Slug',
            'Link URL',
            'IP Address',
            'Click Type',
            'User Agent',
            'Referrer',
            'Country',
            'Country Code',
            'City',
            'Latitude',
            'Longitude',
            'Timezone',
            'Browser',
            'Browser Version',
            'OS',
            'OS Version',
            'Device Type',
            'Device Brand',
            'Traffic Source',
            'UTM Source',
            'UTM Medium',
            'UTM Campaign',
            'Is Unique',
            'Is Unique 24h',
            'Session Fingerprint',
            'Geo Provider',
            'Geo Cached',
            'Processing Time (ms)',
        );

        fputcsv( $output, $csv_headers );

        // Process in batches.
        $batch_size = 1000;
        $offset     = 0;

        do {
            $rows = $this->get_export_data_batch( $filters, $batch_size, $offset );

            foreach ( $rows as $row ) {
                $link_slug = \get_post_meta( $row['link_id'], Constants::META_FULL_SLUG, true );

                $csv_row = array(
                    $row['id'],
                    $row['clicked_at'],
                    $row['link_id'],
                    $row['link_title'] ?? 'Unknown',
                    $link_slug,
                    $row['link_url'] ?? '',
                    $this->anonymize_ip( $row['ip_address'] ),
                    ! empty( $row['is_unique_24h'] ) ? 'Unique' : 'Repeat',
                    $row['user_agent'],
                    $row['referer'],
                    $row['country'],
                    $row['country_code'],
                    $row['city'],
                    $row['latitude'],
                    $row['longitude'],
                    $row['timezone'],
                    $row['browser'],
                    $row['browser_version'],
                    $row['os'],
                    $row['os_version'],
                    $row['device_type'],
                    $row['device_brand'],
                    $row['traffic_source'],
                    $row['utm_source'],
                    $row['utm_medium'],
                    $row['utm_campaign'],
                    $row['is_unique'] ? 'Yes' : 'No',
                    $row['is_unique_24h'] ? 'Yes' : 'No',
                    $row['session_fingerprint'],
                    $row['geo_provider'],
                    $row['geo_cached'] ? 'Yes' : 'No',
                    $row['processing_time_ms'],
                );

                fputcsv( $output, $csv_row );
            }

            // Flush output buffer after each batch to keep memory low.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fflush -- Flushing php://output stream for streaming CSV.
            fflush( $output );

            $fetched = count( $rows );
            $offset += $batch_size;

        } while ( $fetched === $batch_size );

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing php://output stream.
        fclose( $output );
        exit;
    }

    /**
     * Get a batch of export data for streaming.
     *
     * @param array $filters Query filters (date_from, date_to, link_id, unique_only).
     * @param int   $limit   Number of rows per batch.
     * @param int   $offset  Row offset.
     * @return array Array of click data rows.
     */
    private function get_export_data_batch( $filters, $limit, $offset ) {
        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Build WHERE clause -- conditions use only %s/%d placeholders; no user data in SQL fragment.
        $where_conditions = array( '1=1' );
        $where_values     = array();

        if ( ! empty( $filters['date_from'] ) ) {
            $where_conditions[] = 'c.clicked_at >= %s';
            $where_values[]     = $filters['date_from'];
        }

        if ( ! empty( $filters['date_to'] ) ) {
            $where_conditions[] = 'c.clicked_at <= %s';
            $where_values[]     = $filters['date_to'];
        }

        if ( ! empty( $filters['link_id'] ) ) {
            $where_conditions[] = 'c.link_id = %d';
            $where_values[]     = intval( $filters['link_id'] );
        }

        if ( ! empty( $filters['unique_only'] ) ) {
            $where_conditions[] = 'c.is_unique_24h = 1';
        }

        if ( empty( $filters['include_bots'] ) && $this->bots_excludable() ) {
            $where_conditions[] = 'c.is_bot = 0';
        }

        // Build single SQL template with all placeholders and a single prepare() call.
        $where_clause_tpl = implode( ' AND ', $where_conditions );

        $params = array_merge( array( $table_clicks, $wpdb->posts ), $where_values, array( $limit, $offset ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom analytics streaming export, caching not applicable.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        return $wpdb->get_results(
            $wpdb->prepare(
                implode( ' ', array(
                    "SELECT
                        c.id,
                        c.clicked_at,
                        c.link_id,
                        COALESCE(p.post_title, 'Unknown') as link_title,
                        p.guid as link_url,
                        c.ip_address,
                        c.user_agent,
                        c.referer,
                        c.country,
                        c.country_code,
                        c.city,
                        c.latitude,
                        c.longitude,
                        c.timezone,
                        c.browser,
                        c.browser_version,
                        c.os,
                        c.os_version,
                        c.device_type,
                        c.device_brand,
                        c.traffic_source,
                        c.utm_source,
                        c.utm_medium,
                        c.utm_campaign,
                        c.is_unique,
                        c.is_unique_24h,
                        c.session_fingerprint,
                        c.geo_provider,
                        c.geo_cached,
                        c.processing_time_ms
                    FROM %i c
                    LEFT JOIN %i p ON c.link_id = p.ID
                    WHERE",
                    $where_clause_tpl,
                    "ORDER BY c.clicked_at DESC
                    LIMIT %d OFFSET %d",
                ) ),
                $params
            ),
            ARRAY_A
        ) ?: array();
    }
}























