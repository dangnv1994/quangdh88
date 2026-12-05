<?php
/**
 * Plugin Uninstaller
 *
 * Handles complete removal of all plugin data from the database,
 * including custom tables, options, transients, cron jobs, and post data.
 *
 * @package AffiliateHub
 * @subpackage Core
 */

namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Handles plugin uninstallation
 */
class Uninstaller {

    /**
     * Uninstall the plugin
     */
    public static function uninstall() {
        // No capability check here: WordPress only fires the uninstall hook
        // from already-privileged contexts, and WP-CLI runs it with no user
        // logged in — a current_user_can() guard silently skipped the whole
        // cleanup for `wp plugin uninstall`.

        // Check if we should remove data
        $remove_data = \get_option('frumbik_remove_data_on_uninstall', false);

        if ($remove_data) {
            self::remove_data();
        }
    }

    /**
     * Remove all plugin data
     */
    private static function remove_data() {
        global $wpdb;

        // Remove custom post types and their meta (paginated to avoid memory issues)
        self::remove_posts();

        // Remove taxonomies
        self::remove_taxonomies();

        // Drop all custom tables
        self::drop_tables();

        // Remove all plugin options via SQL LIKE pattern
        self::remove_options();

        // Remove all plugin transients
        self::remove_transients();

        // Clear all scheduled cron hooks
        self::remove_cron_hooks();

        // Remove capabilities
        self::remove_capabilities();

        // Flush rewrite rules
        \flush_rewrite_rules();
    }

    /**
     * Remove all affiliate link posts in batches to avoid memory exhaustion
     */
    private static function remove_posts() {
        global $wpdb;

        $batch_size = 100;
        do {
            // Direct ID query: get_posts with post_status 'any' skips
            // auto-draft and trash, leaving those rows behind forever.
            // No offset: each batch DELETES its posts, so the next 100 slide
            // into position 0. The old growing offset skipped every second
            // batch and left posts behind on sites with >200 links.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup must see every post status.
            $posts = $wpdb->get_col($wpdb->prepare(
                "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s LIMIT %d",
                Constants::POST_TYPE_AFFILIATE_LINK,
                $batch_size
            ));
            foreach ($posts as $post_id) {
                \wp_delete_post((int) $post_id, true);
            }
        } while (count($posts) === $batch_size);
    }

    /**
     * Remove all custom taxonomy terms
     */
    private static function remove_taxonomies() {
        $taxonomies = array(
            Constants::TAXONOMY_AFFILIATE_CATEGORY,
            Constants::TAXONOMY_AFFILIATE_TAG,
        );

        foreach ($taxonomies as $taxonomy) {
            $terms = \get_terms(array(
                'taxonomy'   => $taxonomy,
                'hide_empty' => false,
                'fields'     => 'ids',
            ));

            if (\is_wp_error($terms)) {
                continue;
            }

            foreach ($terms as $term_id) {
                \wp_delete_term($term_id, $taxonomy);
            }
        }
    }

    /**
     * Drop all custom database tables created by the plugin
     *
     * Tables from Activator.php, DatabaseMigration.php, MySQLStorage.php, and GeoLocation.php
     */
    private static function drop_tables() {
        global $wpdb;

        $tables = array(
            // Core tables (from Activator.php / Constants)
            $wpdb->prefix . Constants::TABLE_LINK_CLICKS,      // affiliate_hub_link_clicks
            $wpdb->prefix . Constants::TABLE_CLICK_META,        // affiliate_hub_click_meta
            $wpdb->prefix . Constants::TABLE_LINK_SCANS,        // affiliate_hub_link_scans
            $wpdb->prefix . Constants::TABLE_SCANNED_LINKS,     // affiliate_hub_scanned_links
            $wpdb->prefix . Constants::TABLE_AUTOLINKER_CACHE,  // affiliate_hub_autolinker_cache

            // Tables from Activator.php (hardcoded names)
            $wpdb->prefix . 'frumbik_link_scanner_results',
            $wpdb->prefix . 'affiliate_hub_geo_cache',

            // Tables from DatabaseMigration.php (real names use the frumbik_
            // prefix — the old list dropped non-existent affiliate_hub_*
            // variants and left the real tables behind)
            $wpdb->prefix . 'frumbik_analytics_daily',
            $wpdb->prefix . 'frumbik_geo_data',
            $wpdb->prefix . 'frumbik_health_checks',
            $wpdb->prefix . 'frumbik_performance_metrics',

            // Archive table created by older versions
            $wpdb->prefix . Constants::TABLE_LINK_CLICKS . '_archive',

            // Legacy table from MySQLStorage.php
            $wpdb->prefix . 'affiliate_clicks',
        );

        foreach ($tables as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Intentional cleanup during uninstall: remove plugin-created tables
            $wpdb->query($wpdb->prepare("DROP TABLE IF EXISTS %i", $table));
        }

        // Amazon Products module tables (7 tables — previously never dropped).
        if ( class_exists( 'Frumbik\\AffiliateHub\\Modules\\AmazonProducts\\DB' ) ) {
            \Frumbik\AffiliateHub\Modules\AmazonProducts\DB::drop_tables();
        }
    }

    /**
     * Remove all plugin options using a SQL LIKE pattern
     *
     * This catches all 60+ options (including any added by future updates)
     * rather than maintaining a hardcoded list.
     */
    private static function remove_options() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional bulk cleanup during uninstall
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM %i WHERE option_name LIKE %s",
                $wpdb->options,
                $wpdb->esc_like('frumbik_') . '%'
            )
        );
    }

    /**
     * Remove all plugin transients
     */
    private static function remove_transients() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Intentional bulk cleanup during uninstall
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
     * Clear all plugin scheduled cron hooks
     */
    private static function remove_cron_hooks() {
        $hooks = array(
            'frumbik_warm_cache',
            'frumbik_cdn_optimization',
            'frumbik_cleanup_old_data',
            'frumbik_database_optimization',
            'frumbik_database_cleanup',
            'frumbik_maxmind_update',
            'frumbik_geo_cleanup',
            'frumbik_performance_cleanup',
            'frumbik_health_check',
            'frumbik_update_geoip',
            'frumbik_deferred_operations',
            'frumbik_verify_data_sync',
            'frumbik_async_replication',
            'frumbik_enrich_geo',
            'frumbik_geo_backfill',
            'frumbik_verify_bot',
            'frumbik_linkscanner_process',
            'frumbik_linkscanner_auto_scan',
            'frumbik_expire_links',
            'frumbik_weekly_report',
        );

        foreach ($hooks as $hook) {
            \wp_clear_scheduled_hook($hook);
        }
    }

    /**
     * Remove custom capabilities
     */
    private static function remove_capabilities() {
        $roles = array('administrator', 'editor');

        foreach ($roles as $role_name) {
            $role = \get_role($role_name);
            if ($role) {
                $role->remove_cap(Constants::CAP_MANAGE_AFFILIATE_LINKS);
                $role->remove_cap(Constants::CAP_VIEW_AFFILIATE_STATS);
            }
        }
    }
}
