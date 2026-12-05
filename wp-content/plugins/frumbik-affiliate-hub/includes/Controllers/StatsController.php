<?php
/**
 * Advanced Statistics Controller for Affiliate Hub
 *
 * @package AffiliateHub
 * @since 1.0.0
 */

namespace Frumbik\AffiliateHub\Controllers;

use Frumbik\AffiliateHub\Core\Constants;
use Exception;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Advanced Statistics Controller class
 */
class StatsController {
    /**
     * Simple object-cache wrapper
     */
    private function cache_get_set($key, $producer, $ttl = 60) {
        $group = 'frumbik';
        $cached = \wp_cache_get($key, $group);
        if (false !== $cached) {
            return $cached;
        }
        $value = is_callable($producer) ? call_user_func($producer) : $producer;
        \wp_cache_set($key, $value, $group, $ttl);
        return $value;
    }

    /**
     * Constructor
     */
    public function __construct() {
        // Add AJAX endpoints for statistics
        add_action('wp_ajax_frumbik_get_stats', array($this, 'ajax_get_stats')); // New simplified endpoint
        add_action('wp_ajax_frumbik_get_stats_data', array($this, 'ajax_get_stats_data'));
        add_action('wp_ajax_frumbik_get_dashboard_stats', array($this, 'ajax_get_dashboard_stats'));
        add_action('wp_ajax_frumbik_get_chart_data', array($this, 'ajax_get_chart_data'));
        add_action('wp_ajax_frumbik_get_top_links', array($this, 'ajax_get_top_links'));
        add_action('wp_ajax_frumbik_get_geographic_data', array($this, 'ajax_get_geographic_data'));
        add_action('wp_ajax_frumbik_export_stats', array($this, 'ajax_export_stats'));
        add_action('wp_ajax_frumbik_get_table_data', array($this, 'ajax_get_table_data')); // New table data endpoint
    }

    /**
     * Get comprehensive dashboard statistics
     */
    public function get_dashboard_stats($date_range = '30', $link_ids = array()) {
        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Check if table exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check.
        $table_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_clicks));
        if (!$table_exists) {
            return array(
                'total_clicks' => 0,
                'unique_clicks' => 0,
                'ctr' => 0,
                'active_links' => 0,
                'traffic_sources' => array(),
                'browsers' => array(),
                'operating_systems' => array(),
                'devices' => array()
            );
        }

        // Build SQL template fragments with placeholders + separate params
        $date_cond = $this->get_date_condition($date_range);
        $link_cond = $this->prepare_link_condition($link_ids);

        $stats = array();
        $cache_key = 'dash_stats_' . md5(serialize(array($date_range, array_values($link_ids))));
        $cached = \wp_cache_get($cache_key, 'frumbik');
        if (false !== $cached) {
            return $cached;
        }

        // Total clicks with error handling
        try {
            $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $stats['total_clicks'] = $wpdb->get_var($wpdb->prepare(
                implode( ' ', array( "SELECT COUNT(*) FROM %i WHERE 1=1", $date_cond['sql_template'], $link_cond['sql_template'] ) ),
                $params
            ));
            if ($wpdb->last_error) {
                $stats['total_clicks'] = 0;
            }
        } catch (Exception $e) {
            $stats['total_clicks'] = 0;
        }

        // Unique clicks with error handling
        try {
            $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $stats['unique_clicks'] = $wpdb->get_var($wpdb->prepare(
                implode( ' ', array( "SELECT COUNT(*) FROM %i WHERE is_unique = 1", $date_cond['sql_template'], $link_cond['sql_template'] ) ),
                $params
            ));
            if ($wpdb->last_error) {
                $stats['unique_clicks'] = 0;
            }
        } catch (Exception $e) {
            $stats['unique_clicks'] = 0;
        }

        // Click-through rate
        $stats['ctr'] = $stats['total_clicks'] > 0 ? round(($stats['unique_clicks'] / $stats['total_clicks']) * 100, 2) : 0;

        // Active links with error handling
        try {
            $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $stats['active_links'] = $wpdb->get_var($wpdb->prepare(
                implode( ' ', array( "SELECT COUNT(DISTINCT link_id) FROM %i WHERE 1=1", $date_cond['sql_template'], $link_cond['sql_template'] ) ),
                $params
            ));
            if ($wpdb->last_error) {
                $stats['active_links'] = 0;
            }
        } catch (Exception $e) {
            $stats['active_links'] = 0;
        }

        // Top traffic sources with error handling
        try {
            $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $stats['traffic_sources'] = $wpdb->get_results($wpdb->prepare(
                implode( ' ', array( "SELECT traffic_source, COUNT(*) as clicks FROM %i WHERE 1=1", $date_cond['sql_template'], $link_cond['sql_template'], "GROUP BY traffic_source ORDER BY clicks DESC LIMIT 5" ) ),
                $params
            ), ARRAY_A);
            if ($wpdb->last_error) {
                $stats['traffic_sources'] = array();
            }
        } catch (Exception $e) {
            $stats['traffic_sources'] = array();
        }

        // Top browsers
        $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $stats['browsers'] = $wpdb->get_results($wpdb->prepare(
            implode( ' ', array( "SELECT browser, COUNT(*) as clicks FROM %i WHERE browser != '' AND browser != 'Unknown'", $date_cond['sql_template'], $link_cond['sql_template'], "GROUP BY browser ORDER BY clicks DESC LIMIT 5" ) ),
            $params
        ), ARRAY_A);

        // Top operating systems
        $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $stats['operating_systems'] = $wpdb->get_results($wpdb->prepare(
            implode( ' ', array( "SELECT os, COUNT(*) as clicks FROM %i WHERE os != '' AND os != 'Unknown'", $date_cond['sql_template'], $link_cond['sql_template'], "GROUP BY os ORDER BY clicks DESC LIMIT 5" ) ),
            $params
        ), ARRAY_A);

        // Device breakdown
        $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $stats['devices'] = $wpdb->get_results($wpdb->prepare(
            implode( ' ', array( "SELECT device_type, COUNT(*) as clicks FROM %i WHERE 1=1", $date_cond['sql_template'], $link_cond['sql_template'], "GROUP BY device_type ORDER BY clicks DESC" ) ),
            $params
        ), ARRAY_A);

        // Geographic data (top countries)
        $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $stats['countries'] = $wpdb->get_results($wpdb->prepare(
            implode( ' ', array( "SELECT country, COUNT(*) as clicks FROM %i WHERE country != ''", $date_cond['sql_template'], $link_cond['sql_template'], "GROUP BY country ORDER BY clicks DESC LIMIT 10" ) ),
            $params
        ), ARRAY_A);

        \wp_cache_set($cache_key, $stats, 'frumbik', 60);
        return $stats;
    }

    /**
     * Get time-series chart data for clicks
     */
    public function get_chart_data($date_range = '30', $granularity = 'day', $link_ids = array()) {
        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Build SQL template fragments with placeholders + separate params
        $date_cond = $this->get_date_condition($date_range);
        $link_cond = $this->prepare_link_condition($link_ids);

        // Determine date format and grouping based on granularity (hardcoded literals, not user input)
        $group_format = $granularity === 'hour' ? 'DATE_FORMAT(clicked_at, "%Y-%m-%d %H:00:00")' : 'DATE(clicked_at)';

        $cache_key = 'chart_' . md5(serialize(array($date_range, $granularity, array_values($link_ids))));
        $data = \wp_cache_get($cache_key, 'frumbik');
        if (false === $data) {
            $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table chart query; cached via wp_cache_set below.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $data = $wpdb->get_results($wpdb->prepare(
                implode( ' ', array( "SELECT {$group_format} as date_group, COUNT(*) as total_clicks, SUM(is_unique) as unique_clicks FROM %i WHERE 1=1", $date_cond['sql_template'], $link_cond['sql_template'], "GROUP BY date_group ORDER BY date_group ASC" ) ),
                $params
            ), \ARRAY_A);
            \wp_cache_set($cache_key, $data, 'frumbik', 60);
        }

        if ($wpdb->last_error) {
            return array();
        }

        // Fill missing dates for proper chart display
        $filled_data = $this->fill_missing_dates_smart($data, $date_range, $granularity);

        return $filled_data;
    }

    /**
     * Get top performing links
     */
    public function get_top_links($date_range = '30', $limit = 10) {
        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Build SQL template fragments with placeholders + separate params
        $date_cond = $this->get_date_condition($date_range);

        $cache_key = 'top_links_' . md5(serialize(array($date_range, (int) $limit)));
        $results = \wp_cache_get($cache_key, 'frumbik');
        if (false === $results) {
            $params = array_merge(
                array($table_clicks, $wpdb->posts, Constants::POST_TYPE_AFFILIATE_LINK),
                $date_cond['params'],
                array($limit)
            );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Top links query; cached via wp_cache_set below.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    implode( ' ', array(
                        "SELECT
                            c.link_id,
                            COALESCE(p.post_title, CONCAT('Link #', c.link_id)) as post_title,
                            COALESCE(p.post_name, CONCAT('link-', c.link_id)) as post_name,
                            COUNT(*) as total_clicks,
                            SUM(c.is_unique) as unique_clicks,
                            COUNT(DISTINCT c.country) as countries,
                            COUNT(DISTINCT c.traffic_source) as traffic_sources
                         FROM %i c
                         LEFT JOIN %i p ON c.link_id = p.ID AND p.post_type = %s
                         WHERE 1=1",
                        $date_cond['sql_template'],
                        "GROUP BY c.link_id, p.post_title, p.post_name
                         ORDER BY total_clicks DESC
                         LIMIT %d",
                    ) ),
                    $params
                ),
                \ARRAY_A
            );
            \wp_cache_set($cache_key, $results, 'frumbik', 60);
        }

        // Add destination URLs and CTR
        foreach ($results as &$link) {
            $link['destination_url'] = get_post_meta($link['link_id'], Constants::META_DESTINATION_URL, true);
            if (!$link['destination_url']) {
                $link['destination_url'] = 'Not configured';
            }
            $link['ctr'] = $link['total_clicks'] > 0 ? round(($link['unique_clicks'] / $link['total_clicks']) * 100, 2) : 0;
        }

        return $results;
    }

    /**
     * Get detailed geographic data for mapping
     */
    public function get_geographic_data($date_range = '30', $link_ids = array()) {
        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Build SQL template fragments with placeholders + separate params
        $date_cond = $this->get_date_condition($date_range);
        $link_cond = $this->prepare_link_condition($link_ids);

        $cache_key = 'geo_' . md5(serialize(array($date_range, array_values($link_ids))));
        $countries = \wp_cache_get($cache_key, 'frumbik');
        if (false === $countries) {
            $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Geographic data; cached via wp_cache_set below.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $countries = $wpdb->get_results($wpdb->prepare(
                implode( ' ', array( "SELECT country, city, COUNT(*) as clicks, SUM(is_unique) as unique_clicks FROM %i WHERE country != ''", $date_cond['sql_template'], $link_cond['sql_template'], "GROUP BY country, city ORDER BY clicks DESC" ) ),
                $params
            ), \ARRAY_A);
            \wp_cache_set($cache_key, $countries, 'frumbik', 60);
        }

        return $countries;
    }

    /**
     * Get date condition for SQL queries -- returns a SQL template with placeholders and separate params.
     *
     * @param string $date_range Date range parameter
     * @return array{sql_template: string, params: array} SQL template fragment with placeholders and params array.
     */
    private function get_date_condition($date_range) {
        // Bot clicks are excluded from every StatsController aggregate (this
        // fragment is appended to all click-table queries in this controller).
        // The is_bot column exists from DB schema 2.6.0 — guard for safety.
        $bot_sql = get_option( 'frumbik_migration_260_done' )
            ? ' AND is_bot = 0'
            : '';

        if (is_numeric($date_range)) {
            $start_date = gmdate('Y-m-d', strtotime("-{$date_range} days"));
            return array(
                'sql_template' => $bot_sql . ' AND clicked_at >= %s',
                'params' => array($start_date),
            );
        } elseif (strpos($date_range, '|') !== false) {
            list($start, $end) = explode('|', $date_range);
            return array(
                'sql_template' => $bot_sql . ' AND clicked_at BETWEEN %s AND %s',
                'params' => array($start, $end . ' 23:59:59'),
            );
        } elseif ($date_range === 'this_month') {
            $start_date = gmdate('Y-m-01');
            $end_date = gmdate('Y-m-t');
            return array(
                'sql_template' => $bot_sql . ' AND clicked_at BETWEEN %s AND %s',
                'params' => array($start_date, $end_date . ' 23:59:59'),
            );
        } elseif ($date_range === 'last_month') {
            $start_date = gmdate('Y-m-01', strtotime('first day of last month'));
            $end_date = gmdate('Y-m-t', strtotime('last day of last month'));
            return array(
                'sql_template' => $bot_sql . ' AND clicked_at BETWEEN %s AND %s',
                'params' => array($start_date, $end_date . ' 23:59:59'),
            );
        }

        return array('sql_template' => $bot_sql, 'params' => array());
    }

    /**
     * Get date condition for period-based queries -- returns a SQL template with placeholders and separate params.
     *
     * @param string $period Period identifier (e.g., 'this_month', 'last_month', 'custom')
     * @param string $start_date Custom start date
     * @param string $end_date Custom end date
     * @return array{sql_template: string, params: array} SQL template fragment with placeholders and params array.
     */
    private function get_date_condition_for_period($period, $start_date = '', $end_date = '') {
        // Same bot exclusion as get_date_condition() — see comment there.
        $bot_sql = get_option( 'frumbik_migration_260_done' )
            ? ' AND is_bot = 0'
            : '';

        if ($period === 'custom' && !empty($start_date) && !empty($end_date)) {
            return array(
                'sql_template' => $bot_sql . ' AND clicked_at BETWEEN %s AND %s',
                'params' => array($start_date, $end_date . ' 23:59:59'),
            );
        } elseif ($period === 'this_month') {
            $start = gmdate('Y-m-01');
            $end = gmdate('Y-m-t');
            return array(
                'sql_template' => $bot_sql . ' AND clicked_at BETWEEN %s AND %s',
                'params' => array($start, $end . ' 23:59:59'),
            );
        } elseif ($period === 'last_month') {
            $start = gmdate('Y-m-01', strtotime('first day of last month'));
            $end = gmdate('Y-m-t', strtotime('last day of last month'));
            return array(
                'sql_template' => $bot_sql . ' AND clicked_at BETWEEN %s AND %s',
                'params' => array($start, $end . ' 23:59:59'),
            );
        } elseif ($period === 'this_year') {
            $start = gmdate('Y-01-01');
            $end = gmdate('Y-12-31');
            return array(
                'sql_template' => $bot_sql . ' AND clicked_at BETWEEN %s AND %s',
                'params' => array($start, $end . ' 23:59:59'),
            );
        } elseif (is_numeric($period)) {
            $start = gmdate('Y-m-d', strtotime("-{$period} days"));
            return array(
                'sql_template' => $bot_sql . ' AND clicked_at >= %s',
                'params' => array($start),
            );
        }

        return array('sql_template' => $bot_sql, 'params' => array());
    }

    /**
     * Build a link_id IN(...) condition template with params.
     *
     * @param int[] $link_ids Array of link IDs (already intval'd).
     * @return array{sql_template: string, params: array} SQL template fragment with placeholders and params array.
     */
    private function prepare_link_condition(array $link_ids) {
        if (empty($link_ids)) {
            return array('sql_template' => '', 'params' => array());
        }
        $link_ids_int = array_map('intval', $link_ids);
        $placeholders = implode(', ', array_fill(0, count($link_ids_int), '%d'));
        return array(
            'sql_template' => "AND link_id IN ($placeholders)",
            'params' => $link_ids_int,
        );
    }

    /**
     * Smart date range filling that handles all date range types
     */
    private function fill_missing_dates_smart($data, $date_range, $granularity) {
        $filled_data = array();
        $data_by_date = array();

        // Index existing data by date
        foreach ($data as $row) {
            $data_by_date[$row['date_group']] = $row;
        }

        // Determine start and end dates based on date range type
        if (is_numeric($date_range)) {
            // Numeric range (e.g., "30" = last 30 days)
            $start_timestamp = strtotime("-{$date_range} days");
            $end_timestamp = time();
        } elseif (strpos($date_range, '|') !== false) {
            // Custom range (e.g., "2025-08-01|2025-08-31")
            list($start, $end) = explode('|', $date_range);
            $start_timestamp = strtotime($start);
            $end_timestamp = strtotime($end . ' 23:59:59');
        } elseif ($date_range === 'this_month') {
            // This month
            $start_timestamp = strtotime(gmdate('Y-m-01'));
            $end_timestamp = strtotime(gmdate('Y-m-t') . ' 23:59:59');
        } elseif ($date_range === 'last_month') {
            // Last month
            $start_timestamp = strtotime(gmdate('Y-m-01', strtotime('first day of last month')));
            $end_timestamp = strtotime(gmdate('Y-m-t', strtotime('last day of last month')) . ' 23:59:59');
        } else {
            // Default to last 30 days
            $start_timestamp = strtotime('-30 days');
            $end_timestamp = time();
        }

        // Generate all dates in the range
        $interval = $granularity === 'hour' ? 3600 : 86400; // 1 hour or 1 day

        for ($current = $start_timestamp; $current <= $end_timestamp; $current += $interval) {
            $date_key = gmdate($granularity === 'hour' ? 'Y-m-d H:00:00' : 'Y-m-d', $current);

            if (isset($data_by_date[$date_key])) {
                $filled_data[] = $data_by_date[$date_key];
            } else {
                // Fill missing date with zero values
                $filled_data[] = array(
                    'date_group' => $date_key,
                    'total_clicks' => 0,
                    'unique_clicks' => 0
                );
            }
        }

        return $filled_data;
    }

    /**
     * Fill missing dates in chart data (legacy method)
     */
    private function fill_missing_dates($data, $date_range, $granularity) {
        $filled_data = array();
        $data_by_date = array();

        // Index existing data by date
        foreach ($data as $row) {
            $data_by_date[$row['date_group']] = $row;
        }

        // Generate all dates in range
        $start_date = strtotime("-{$date_range} days");
        $end_date = time();
        $interval = $granularity === 'hour' ? 3600 : 86400;

        for ($current = $start_date; $current <= $end_date; $current += $interval) {
            $date_key = gmdate($granularity === 'hour' ? 'Y-m-d H:00:00' : 'Y-m-d', $current);

            if (isset($data_by_date[$date_key])) {
                $filled_data[] = $data_by_date[$date_key];
            } else {
                $filled_data[] = array(
                    'date_group' => $date_key,
                    'total_clicks' => 0,
                    'unique_clicks' => 0
                );
            }
        }

        return $filled_data;
    }

    /**
     * AJAX handlers
     */

    /**
     * Simplified AJAX handler for basic stats
     */
    public function ajax_get_stats() {
        // Check nonce
        $nonce = isset($_POST['nonce']) ? \sanitize_text_field(\wp_unslash($_POST['nonce'])) : '';
        if (!\wp_verify_nonce($nonce, 'frumbik_admin_nonce')) {
            \wp_send_json_error(['message' => 'Invalid nonce']);
            return;
        }

        // Check permissions
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(['message' => 'Insufficient permissions']);
            return;
        }

        global $wpdb;
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Get parameters
    $period = isset($_POST['period']) ? \sanitize_text_field(\wp_unslash($_POST['period'])) : 'this_month';
    $link_id = isset($_POST['link_id']) ? intval(\wp_unslash($_POST['link_id'])) : 0;
    $granularity = isset($_POST['granularity']) ? \sanitize_text_field(\wp_unslash($_POST['granularity'])) : 'day';
    $start_date = isset($_POST['start_date']) ? \sanitize_text_field(\wp_unslash($_POST['start_date'])) : '';
    $end_date = isset($_POST['end_date']) ? \sanitize_text_field(\wp_unslash($_POST['end_date'])) : '';

        // Build SQL template fragments with placeholders + separate params
        $date_cond = $this->get_date_condition_for_period($period, $start_date, $end_date);
        $link_cond_tpl = '';
        $link_cond_params = array();
        if ($link_id) {
            $link_cond_tpl = 'AND link_id = %d';
            $link_cond_params = array($link_id);
        }

        $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond_params);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $total_clicks = $wpdb->get_var($wpdb->prepare(
            implode( ' ', array( "SELECT COUNT(*) FROM %i WHERE 1=1", $date_cond['sql_template'], $link_cond_tpl ) ),
            $params
        )) ?: 0;

        $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond_params);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table aggregate.
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $unique_clicks = $wpdb->get_var($wpdb->prepare(
            implode( ' ', array( "SELECT COUNT(DISTINCT ip_address) FROM %i WHERE 1=1", $date_cond['sql_template'], $link_cond_tpl ) ),
            $params
        )) ?: 0;

        // Get active links count
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only aggregate for admin stats.
        $active_links = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(DISTINCT p.ID) FROM %i p WHERE p.post_type = %s AND p.post_status = 'publish'",
            $wpdb->posts,
            Constants::POST_TYPE_AFFILIATE_LINK
        )) ?: 0;

        // Calculate CTR (simple approximation)
        $ctr = $active_links > 0 ? round(($total_clicks / $active_links), 2) : 0;

        // Get clicks over time data (both total and unique)
        $link_ids = $link_id ? array( $link_id ) : array();
        $chart_data = $this->get_chart_data( $period, $granularity, $link_ids );
        $clicks_over_time = array_map( function ( $row ) {
            return array( 'date_group' => $row['date_group'], 'total_clicks' => (int) $row['total_clicks'] );
        }, $chart_data );
        $unique_clicks_over_time = array_map( function ( $row ) {
            return array( 'date_group' => $row['date_group'], 'unique_clicks' => (int) $row['unique_clicks'] );
        }, $chart_data );

    \wp_send_json_success([
            'total_clicks' => $total_clicks,
            'unique_clicks' => $unique_clicks,
            'ctr_rate' => $ctr,
            'active_links' => $active_links,
            'clicks_over_time' => $clicks_over_time,
            'unique_clicks_over_time' => $unique_clicks_over_time
        ]);
    }

    public function ajax_get_stats_data() {
        if ( ! check_ajax_referer( 'frumbik_admin_nonce', 'nonce', false ) ) {
            wp_send_json_error( array( 'message' => 'Nonce verification failed' ) );
            return;
        }

        if (!\current_user_can(Constants::CAP_VIEW_AFFILIATE_STATS) && !\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Access denied'));
            return;
        }

    $date_range = isset($_POST['date_range']) ? \sanitize_text_field(\wp_unslash($_POST['date_range'])) : '30';

        // Handle link_ids from both formats
        $link_ids = array();
        if (isset($_POST['link_ids'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Sanitized via wp_unslash and intval below
            $raw_link_ids = \wp_unslash($_POST['link_ids']);
            if (is_array($raw_link_ids)) {
                $link_ids = array_map('intval', $raw_link_ids);
            } else {
                $link_ids = array_map('intval', explode(',', (string) $raw_link_ids));
            }
            // Remove empty values
            $link_ids = array_filter($link_ids);
        }

        try {
            $stats = $this->get_dashboard_stats($date_range, $link_ids);

            // Add table data for the Detailed Statistics table
            $stats['table_data'] = $this->get_table_data($date_range, !empty($link_ids) ? $link_ids[0] : '');

            \wp_send_json_success($stats);
        } catch (Exception $e) {
            \wp_send_json_error(array('message' => 'Failed to load statistics'));
        }
    }

    /**
     * AJAX handler for dashboard stats (alternative endpoint)
     */
    public function ajax_get_dashboard_stats() {
        // Verify nonce for security - dies on failure
        \check_ajax_referer('frumbik_analytics_nonce', 'nonce', true);

        // Check user permissions
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(\__('Insufficient permissions.', 'frumbik-affiliate-hub'));
            return;
        }

        $date_range = isset($_POST['date_range']) ? sanitize_text_field(wp_unslash($_POST['date_range'])) : '30';
        $link_ids = isset($_POST['link_ids']) ? array_map('intval', (array) wp_unslash($_POST['link_ids'])) : array();

        $stats = $this->get_dashboard_stats($date_range, $link_ids);

        wp_send_json_success($stats);
    }

    public function ajax_get_chart_data() {
        // Verify nonce for security - dies on failure
        \check_ajax_referer('frumbik_admin_nonce', 'nonce', true);

        if (!\current_user_can(Constants::CAP_VIEW_AFFILIATE_STATS) && !\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Access denied'));
            return;
        }

    $date_range = isset($_POST['date_range']) ? \sanitize_text_field(\wp_unslash($_POST['date_range'])) : '30';
    $granularity = isset($_POST['granularity']) ? \sanitize_text_field(\wp_unslash($_POST['granularity'])) : 'day';
    $link_ids = isset($_POST['link_ids']) ? array_map('intval', (array) \wp_unslash($_POST['link_ids'])) : array();

        try {
            $chart_data = $this->get_chart_data($date_range, $granularity, $link_ids);

            \wp_send_json_success($chart_data);
        } catch (Exception $e) {
            \wp_send_json_error(array('message' => 'Failed to load chart data'));
        }
    }

    public function ajax_get_top_links() {
        // Verify nonce for security - dies on failure
        \check_ajax_referer('frumbik_admin_nonce', 'nonce', true);

        if (!\current_user_can(Constants::CAP_VIEW_AFFILIATE_STATS) && !\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Access denied'));
            return;
        }

    $date_range = isset($_POST['date_range']) ? \sanitize_text_field(\wp_unslash($_POST['date_range'])) : '30';
    $limit = isset($_POST['limit']) ? intval(\wp_unslash($_POST['limit'])) : 10;

        try {
            $top_links = $this->get_top_links($date_range, $limit);
            \wp_send_json_success($top_links);
        } catch (Exception $e) {
            \wp_send_json_error(array('message' => 'Failed to load top links'));
        }
    }

    public function ajax_get_geographic_data() {
        // Verify nonce first - dies on failure
        \check_ajax_referer('frumbik_admin_nonce', 'nonce', true);

        // Check user permissions
        if (!current_user_can(Constants::CAP_VIEW_AFFILIATE_STATS) && !current_user_can('manage_options')) {
            wp_send_json_error(array('message' => 'Access denied'));
            return;
        }

        // Nonce and permissions verified - safe to access POST data
        $date_range = isset($_POST['date_range']) ? \sanitize_text_field(\wp_unslash($_POST['date_range'])) : '30';
        $link_ids = isset($_POST['link_ids']) ? array_map('intval', (array) \wp_unslash($_POST['link_ids'])) : array();

        try {
            $geo_data = $this->get_geographic_data($date_range, $link_ids);
            wp_send_json_success($geo_data);
        } catch (Exception $e) {
            wp_send_json_error(array('message' => 'Failed to load geographic data'));
        }
    }

    /**
     * AJAX handler for exporting stats data
     */
    public function ajax_export_stats() {
        // Verify nonce for security
        check_ajax_referer('frumbik_admin_nonce', 'nonce');

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(__('Insufficient permissions.', 'frumbik-affiliate-hub'));
            return;
        }

        $date_range = isset($_POST['date_range']) ? sanitize_text_field(wp_unslash($_POST['date_range'])) : '30';
        $link_ids = isset($_POST['link_ids']) ? array_map('intval', (array) wp_unslash($_POST['link_ids'])) : array();
        $format = isset($_POST['format']) ? sanitize_text_field(wp_unslash($_POST['format'])) : 'csv';

        global $wpdb;
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Build SQL template fragments with placeholders + separate params
        $date_cond = $this->get_date_condition($date_range);
        $link_cond = $this->prepare_link_condition($link_ids);

        $params = array_merge(array($table_clicks), $date_cond['params'], $link_cond['params']);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Export query; result not cached (large dataset).
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
        $results = $wpdb->get_results($wpdb->prepare(
            implode( ' ', array( "SELECT link_id, clicked_at, referer, user_agent, country, browser, os, device_type FROM %i WHERE 1=1", $date_cond['sql_template'], $link_cond['sql_template'], "ORDER BY clicked_at DESC LIMIT 50000" ) ),
            $params
        ), \ARRAY_A);

        if ($format === 'csv') {
            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="affiliate_stats_' . gmdate('Y-m-d') . '.csv"');

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fopen -- Streaming CSV via php://output is acceptable
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming CSV via php://output is acceptable
            $output = fopen('php://output', 'w');

            if (!empty($results)) {
                fputcsv($output, array_keys($results[0]));
                foreach ($results as $row) {
                    fputcsv($output, $row);
                }
            }

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_fclose -- Closing php://output stream after writing response
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing php://output stream after CSV export
            fclose($output);
            exit;
        }

    \wp_send_json_success($results);
    }

    /**
     * AJAX handler for table data
     */
    public function ajax_get_table_data() {
        // Verify nonce
        $nonce = isset($_POST['nonce']) ? \sanitize_text_field(\wp_unslash($_POST['nonce'])) : '';
        if (!\wp_verify_nonce($nonce, 'frumbik_admin_nonce')) {
            \wp_send_json_error('Invalid nonce');
            return;
        }

        // Check user permissions
        if (!\current_user_can(Constants::CAP_VIEW_AFFILIATE_STATS)) {
            \wp_send_json_error('Insufficient permissions');
            return;
        }

        try {
            $date_range = isset($_POST['date_range']) ? \sanitize_text_field(\wp_unslash($_POST['date_range'])) : 'last_month';
            $general_filter = isset($_POST['general_filter']) ? \sanitize_text_field(\wp_unslash($_POST['general_filter'])) : '';

            $table_data = $this->get_table_data($date_range, $general_filter);

            \wp_send_json_success($table_data);

        } catch (Exception $e) {
            \wp_send_json_error(__('Failed to load statistics data.', 'frumbik-affiliate-hub'));
        }
    }

    /**
     * Get detailed table data for statistics dashboard - individual clicks
     */
    public function get_table_data($date_range = 'last_month', $general_filter = '') {
        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Check if table exists first (cache the existence for a short time)
        $exists_cache_key = 'frumbik_tbl_exists_' . md5($table_clicks);
        $exists_cached = \wp_cache_get($exists_cache_key, 'frumbik');
        if (false === $exists_cached) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema existence check; result cached via wp_cache for 5 minutes
            $exists_cached = ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table_clicks)) === $table_clicks) ? 'yes' : 'no';
            \wp_cache_set($exists_cache_key, $exists_cached, 'frumbik', 300);
        }
        $table_exists = ($exists_cached === 'yes');
        if (!$table_exists) {
            // No clicks table = no data. (Older versions returned fabricated
            // sample rows here, which real users saw as fake clicks.)
            return array();
        }

        // Build SQL template fragments with placeholders + separate params
        $date_cond = $this->get_date_condition($date_range);
        $link_cond_tpl = '';
        $link_cond_params = array();
        if (!empty($general_filter)) {
            $link_cond_tpl = 'AND c.link_id = %d';
            $link_cond_params = array(intval($general_filter));
        }

        // Cache table data briefly to reduce repeated admin loads
        $cache_key = 'affhub_table_data_' . md5(serialize(array($date_range, $general_filter)));
        $results = \wp_cache_get($cache_key, 'frumbik');
        if (false === $results) {
            $params = array_merge(
                array($table_clicks, $wpdb->posts),
                $date_cond['params'],
                $link_cond_params
            );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin stats table; cached via wp_cache_set below.
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Template from hardcoded SQL fragments with placeholders; all values via prepare().
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    implode( ' ', array(
                        "SELECT
                            p.post_title as title,
                            c.ip_address,
                            c.clicked_at as timestamp,
                            c.referer,
                            c.traffic_source,
                            c.os,
                            c.browser,
                            c.device_type,
                            c.country,
                            c.link_id,
                            c.id as click_id,
                            1 as click_count
                        FROM %i c
                        LEFT JOIN %i p ON p.ID = c.link_id
                        WHERE 1=1",
                        $date_cond['sql_template'],
                        $link_cond_tpl,
                        "ORDER BY c.clicked_at DESC
                        LIMIT 100",
                    ) ),
                    $params
                ),
                \ARRAY_A
            ) ?: array();
            \wp_cache_set($cache_key, $results, 'frumbik', 60);
        }

        $table_data = array();

        foreach ($results as $row) {
            // Format timestamp
            $formatted_timestamp = '';
            if ($row['timestamp']) {
                $formatted_timestamp = date_i18n(
                    get_option('date_format') . ' ' . get_option('time_format'),
                    strtotime($row['timestamp'])
                );
            }

            // Clean up referer URL
            $referer = $row['referer'] ?: __('Direct', 'frumbik-affiliate-hub');
            if (strlen($referer) > 50) {
                $referer = substr($referer, 0, 50) . '...';
            }

            // Format traffic source
            $traffic_source = $row['traffic_source'] ?: __('Unknown', 'frumbik-affiliate-hub');

            // Format OS and browser
            $os = $row['os'] ?: __('Unknown', 'frumbik-affiliate-hub');
            $browser = $row['browser'] ?: __('Unknown', 'frumbik-affiliate-hub');

            // Format device type
            $device_type = $row['device_type'] ?: 'Desktop';

            // Format country
            $country = $row['country'] ?: __('Unknown', 'frumbik-affiliate-hub');

            $table_data[] = array(
                'title' => $row['title'] ?: __('Unknown Link', 'frumbik-affiliate-hub'),
                'ip_address' => $row['ip_address'],
                'timestamp' => $formatted_timestamp,
                'referer' => $referer,
                'traffic_source' => $traffic_source,
                'os' => $os,
                'browser' => $browser,
                'device_type' => $device_type,
                'country' => $country,
                'clicks' => intval($row['click_count'])
            );
        }

        return $table_data;
    }
}
