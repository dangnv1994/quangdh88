<?php
/**
 * Plugin Deactivator
 *
 * @package AffiliateHub
 * @subpackage Core
 */

namespace Frumbik\AffiliateHub\Core;

/**
 * Handles plugin deactivation
 */
class Deactivator {

    /**
     * All cache groups used by this plugin.
     *
     * @var string[]
     */
    private static $cache_groups = [
        'frumbik',
        'frumbik_clicks',
        'frumbik_autolinker',
        'frumbik_content',
        'frumbik_geo',
        'frumbik_fast',
        'frumbik_analytics',
        'frumbik_amazon_analytics',
        'frumbik_amazon',
    ];

    /**
     * All recurring and single-event cron hooks registered by this plugin.
     *
     * @var string[]
     */
    private static $cron_hooks = [
        'frumbik_warm_cache',
        'frumbik_database_optimization',
        'frumbik_database_cleanup',
        'frumbik_update_geoip',
        'frumbik_maxmind_update',
        'frumbik_geo_cleanup',
        'frumbik_cdn_optimization',
        'frumbik_cleanup_old_data',
        'frumbik_health_check',
        'frumbik_expire_links',
        'frumbik_weekly_report',
        'frumbik_performance_cleanup',
        'frumbik_linkscanner_process',
        'frumbik_verify_data_sync',
        'frumbik_enrich_geo',
        'frumbik_geo_backfill',
        'frumbik_verify_bot',
        'frumbik_deferred_operations',
        'frumbik_async_replication',
        'frumbik_linkscanner_auto_scan',
        // Amazon Products module cron hooks
        'frumbik_amazon_background_refresh',
        'frumbik_amazon_compliance_audit',
        'frumbik_amazon_data_cleanup',
    ];

    /**
     * Deactivate the plugin
     */
    public static function deactivate() {
        // Flush rewrite rules
        flush_rewrite_rules();

        // Clear only this plugin's caches (not the entire object cache)
        self::flush_plugin_caches();

        // Remove all scheduled cron events
        self::clear_scheduled_hooks();

        // Remove activation flag
        delete_option('frumbik_activated');
    }

    /**
     * Flush only this plugin's object-cache groups and transients.
     *
     * Uses wp_cache_flush_group() when available (WordPress 6.1+),
     * otherwise falls back to deleting known transients directly.
     */
    private static function flush_plugin_caches() {
        // Attempt per-group flush (supported by WP 6.1+ and persistent caches like Redis/Memcached)
        if (function_exists('wp_cache_flush_group')) {
            foreach (self::$cache_groups as $group) {
                wp_cache_flush_group($group);
            }
        }

        // Always clean up plugin transients stored in the options table
        self::delete_plugin_transients();
    }

    /**
     * Delete all transients owned by this plugin.
     */
    private static function delete_plugin_transients() {
        global $wpdb;

        // Delete all plugin transients in one query (covers core + Amazon module).
        // The LIKE pattern '_transient_frumbik_%' matches all plugin prefixes
        // including _transient_frumbik_amazon_* so no separate Amazon query is needed.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin deactivation: bulk transient cleanup.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM %i WHERE option_name LIKE %s OR option_name LIKE %s",
                $wpdb->options,
                $wpdb->esc_like('_transient_frumbik_') . '%',
                $wpdb->esc_like('_transient_timeout_frumbik_') . '%'
            )
        );
    }

    /**
     * Unschedule every cron hook registered by this plugin.
     */
    private static function clear_scheduled_hooks() {
        foreach (self::$cron_hooks as $hook) {
            wp_clear_scheduled_hook($hook);
        }
    }
}
