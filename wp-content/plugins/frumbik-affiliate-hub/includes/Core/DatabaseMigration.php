<?php
/**
 * Database Migration System for Affiliate Hub Enterprise
 * Optimized for Shared Hosting environments
 * 
 * @package AffiliateHub
 * @since 1.0.0
 */

namespace Frumbik\AffiliateHub\Core;

use Frumbik\AffiliateHub\Core\Constants;

if (!defined('ABSPATH')) {
    exit;
}

class DatabaseMigration {

    private $wpdb;
    private $table_prefix;
    private $version_option = 'frumbik_db_version';
    
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table_prefix = $wpdb->prefix . 'frumbik_';
    }
    
    /**
     * Run database migration to latest version
     */
    public function migrate_to_latest() {
        $installed_version = get_option($this->version_option, '0.0.0');

        if (version_compare($installed_version, Constants::DB_VERSION, '<')) {
            $this->create_tables();
            $this->migrate_existing_data($installed_version);
            $this->optimize_for_shared_hosting();

            update_option($this->version_option, Constants::DB_VERSION);
        }
    }
    
    /**
     * Ensure database is up to date - called automatically on admin_init
     */
    public function ensure_database() {
        $this->migrate_to_latest();
    }
    
    /**
     * Create all required tables
     */
    private function create_tables() {
        $charset_collate = $this->wpdb->get_charset_collate();

        // Analytics summary table for fast reporting
        $analytics_table = $this->table_prefix . 'analytics_daily';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; used with dbDelta() which does not support prepare().
        $analytics_sql = "CREATE TABLE IF NOT EXISTS {$analytics_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            date_key date NOT NULL,
            country_code varchar(2),
            device_type varchar(20),
            utm_campaign varchar(100),
            clicks_count int(11) DEFAULT 0,
            unique_clicks int(11) DEFAULT 0,
            revenue_total decimal(10,2) DEFAULT 0.00,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY unique_summary (date_key, country_code, device_type, utm_campaign),
            KEY idx_date (date_key),
            KEY idx_country (country_code),
            KEY idx_campaign (utm_campaign)
        ) {$charset_collate};";
        
        // Geographic data table
        $geo_table = $this->table_prefix . 'geo_data';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; used with dbDelta() which does not support prepare().
        $geo_sql = "CREATE TABLE IF NOT EXISTS {$geo_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            ip_range_start varchar(45) NOT NULL,
            ip_range_end varchar(45) NOT NULL,
            country_code varchar(2),
            country_name varchar(100),
            city varchar(100),
            latitude decimal(10,8),
            longitude decimal(11,8),
            timezone varchar(50),
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_ip_range (ip_range_start, ip_range_end),
            KEY idx_country (country_code)
        ) {$charset_collate};";
        
        // Health monitoring table
        $health_table = $this->table_prefix . 'health_checks';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; used with dbDelta() which does not support prepare().
        $health_sql = "CREATE TABLE IF NOT EXISTS {$health_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            check_type varchar(50) NOT NULL,
            status varchar(20) NOT NULL,
            message text,
            execution_time float DEFAULT 0,
            memory_usage bigint(20) DEFAULT 0,
            timestamp datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_type_timestamp (check_type, timestamp),
            KEY idx_status (status)
        ) {$charset_collate};";
        
        // Performance metrics table
        $metrics_table = $this->table_prefix . 'performance_metrics';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; used with dbDelta() which does not support prepare().
        $metrics_sql = "CREATE TABLE IF NOT EXISTS {$metrics_table} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            metric_name varchar(100) NOT NULL,
            metric_value decimal(15,6) NOT NULL,
            tags json,
            timestamp datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_name_timestamp (metric_name, timestamp),
            KEY idx_timestamp (timestamp)
        ) {$charset_collate};";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');

        \dbDelta($analytics_sql);
        \dbDelta($geo_sql);
        \dbDelta($health_sql);
        \dbDelta($metrics_sql);

        // Verify tables were created
        $this->verify_tables_creation();
    }
    
    /**
     * Migrate existing data from old version
     */
    private function migrate_existing_data($from_version) {
        // Check if old clicks table exists
        $old_table = $this->wpdb->prefix . 'affiliate_clicks';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SHOW TABLES check for migration source table.
        $table_exists = $this->wpdb->get_var(
            $this->wpdb->prepare("SHOW TABLES LIKE %s", $old_table)
        );
        
        if ($table_exists) {
            $new_table = $this->wpdb->prefix . Constants::TABLE_LINK_CLICKS;
            
            // Migrate old data with enhanced fields
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
            $migrated = $this->wpdb->query($this->wpdb->prepare(
                "INSERT IGNORE INTO %i
                (click_id, url, referrer, user_agent, ip_address, user_id, timestamp, created_at)
                SELECT
                    COALESCE(click_id, CONCAT('legacy_', id)) as click_id,
                    url,
                    referrer,
                    user_agent,
                    ip_address,
                    user_id,
                    timestamp,
                    created_at
                FROM %i
                WHERE created_at IS NOT NULL",
                $new_table,
                $old_table
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
            
            if ($migrated !== false) {
                // Records migrated successfully
            }
        }
        
        // Migration for version 2.0.1: Change status_code column from int to varchar
        if (version_compare($from_version, '2.0.1', '<')) {
            // Real table name is Constants::TABLE_SCANNED_LINKS (created by Activator/LinkScanner DB),
            // not the legacy 'frumbik_scanned_links' ghost name.
            $scanned_links_table = $this->wpdb->prefix . Constants::TABLE_SCANNED_LINKS;

            // Guard: only inspect/alter the table if it actually exists.
            // On a fresh install (or sites without the Link Scanner table) this block is a no-op.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SHOW TABLES existence check before schema migration.
            $scanned_links_exists = $this->wpdb->get_var(
                $this->wpdb->prepare("SHOW TABLES LIKE %s", $scanned_links_table)
            );

            if ($scanned_links_exists) {
                // Check if column needs migration
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
                $column_info = $this->wpdb->get_row(
                    $this->wpdb->prepare(
                        "SHOW COLUMNS FROM %i LIKE %s",
                        $scanned_links_table,
                        'status_code'
                    )
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

                if ($column_info && strpos(strtolower($column_info->Type), 'int') !== false) {
                    // Change status_code from int to varchar(20)
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- One-time schema migration; prepare() used correctly with %i identifier placeholder.
                    $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i MODIFY status_code varchar(20) DEFAULT '0'", $scanned_links_table));
                }
            }
        }

        // Migration to 2.2.0: Rename post type, taxonomies, meta keys, and capabilities
        // to use 'frumbik_' prefix for WordPress.org compliance
        if (version_compare($from_version, '2.2.0', '<')) {
            $this->migrate_prefix_names();
        }

        // Migration to 2.2.1: Rename affiliate_hub_ meta keys and wp_options to frumbik_
        // Covers sites that upgraded from the _affiliate_hub_ era (before commit 136be49)
        if (version_compare($from_version, '2.2.1', '<')) {
            $this->migrate_hub_prefix_names();
        }
    }

    /**
     * Migrate post type, taxonomies, meta keys, and capabilities
     * from generic 'affiliate_' prefix to unique 'frumbik_' prefix
     *
     * Required for WordPress.org plugin directory compliance.
     *
     * @since 1.0.0
     */
    private function migrate_prefix_names() {
        // 1. Rename post type: affiliate_link -> frumbik_link
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration query.
        $this->wpdb->update(
            $this->wpdb->posts,
            array( 'post_type' => 'affiliate_hub_link' ),
            array( 'post_type' => 'affiliate_link' ),
            array( '%s' ),
            array( '%s' )
        );

        // 2. Rename taxonomies: affiliate_category -> frumbik_category, affiliate_tag -> frumbik_tag
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration query.
        $this->wpdb->update(
            $this->wpdb->term_taxonomy,
            array( 'taxonomy' => 'affiliate_hub_category' ),
            array( 'taxonomy' => 'affiliate_category' ),
            array( '%s' ),
            array( '%s' )
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration query.
        $this->wpdb->update(
            $this->wpdb->term_taxonomy,
            array( 'taxonomy' => 'affiliate_hub_tag' ),
            array( 'taxonomy' => 'affiliate_tag' ),
            array( '%s' ),
            array( '%s' )
        );

        // 3. Rename meta keys: _affiliate_* -> _frumbik_*
        // Only rename keys that don't already have _hub_ in them
        $old_meta_keys = array(
            '_affiliate_full_slug'           => '_frumbik_full_slug',
            '_affiliate_custom_prefix'       => '_frumbik_custom_prefix',
            '_affiliate_destination_url'     => '_frumbik_destination_url',
            '_affiliate_redirect_type'       => '_frumbik_redirect_type',
            '_affiliate_nofollow'            => '_frumbik_nofollow',
            '_affiliate_sponsored'           => '_frumbik_sponsored',
            '_affiliate_tracking'            => '_frumbik_tracking',
            '_affiliate_new_window'          => '_frumbik_new_window',
            '_affiliate_click_count'         => '_frumbik_click_count',
            '_affiliate_unique_clicks'       => '_frumbik_unique_clicks',
            '_affiliate_last_clicked'        => '_frumbik_last_clicked',
            '_affiliate_autolink_keywords'   => '_frumbik_autolink_keywords',
            '_affiliate_autolink_keyword_limit' => '_frumbik_autolink_keyword_limit',
            '_affiliate_url'                 => '_frumbik_url',
            '_affiliate_slug'                => '_frumbik_slug',
        );

        foreach ($old_meta_keys as $old_key => $new_key) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration query.
            $this->wpdb->update(
                $this->wpdb->postmeta,
                array( 'meta_key' => $new_key ),
                array( 'meta_key' => $old_key ),
                array( '%s' ),
                array( '%s' )
            );
        }

        // 4. Update user capabilities
        $old_caps = array(
            'manage_affiliate_links' => 'manage_frumbik_links',
            'view_affiliate_stats'   => 'view_frumbik_stats',
        );

        foreach ( array( 'administrator', 'editor' ) as $role_name ) {
            $role = \get_role( $role_name );
            if ( $role ) {
                foreach ( $old_caps as $old_cap => $new_cap ) {
                    if ( $role->has_cap( $old_cap ) ) {
                        $role->remove_cap( $old_cap );
                    }
                    $role->add_cap( $new_cap );
                }
            }
        }

        // 5. Flush rewrite rules to register new post type slug
        \flush_rewrite_rules();
    }

    /**
     * Migrate post meta keys and wp_options from affiliate_hub_ prefix to frumbik_
     *
     * Handles sites that upgraded from the _affiliate_hub_ era (plugin version before
     * commit 136be49 "Rename plugin to Frumbik Affiliate Hub").
     *
     * @since 1.1.1
     */
    private function migrate_hub_prefix_names() {
        // 1. Rename meta keys: _affiliate_hub_* -> _frumbik_*
        $old_meta_keys = array(
            '_affiliate_hub_full_slug'              => '_frumbik_full_slug',
            '_affiliate_hub_custom_prefix'          => '_frumbik_custom_prefix',
            '_affiliate_hub_destination_url'        => '_frumbik_destination_url',
            '_affiliate_hub_redirect_type'          => '_frumbik_redirect_type',
            '_affiliate_hub_nofollow'               => '_frumbik_nofollow',
            '_affiliate_hub_sponsored'              => '_frumbik_sponsored',
            '_affiliate_hub_tracking'               => '_frumbik_tracking',
            '_affiliate_hub_new_window'             => '_frumbik_new_window',
            '_affiliate_hub_forward_params'         => '_frumbik_forward_params',
            '_affiliate_hub_click_count'            => '_frumbik_click_count',
            '_affiliate_hub_unique_clicks'          => '_frumbik_unique_clicks',
            '_affiliate_hub_last_clicked'           => '_frumbik_last_clicked',
            '_affiliate_hub_autolink_keywords'      => '_frumbik_autolink_keywords',
            '_affiliate_hub_autolink_keyword_limit' => '_frumbik_autolink_keyword_limit',
        );

        foreach ( $old_meta_keys as $old_key => $new_key ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration query.
            $this->wpdb->update(
                $this->wpdb->postmeta,
                array( 'meta_key' => $new_key ),
                array( 'meta_key' => $old_key ),
                array( '%s' ),
                array( '%s' )
            );
        }

        // 2. Migrate wp_options: affiliate_hub_* -> frumbik_*
        // Only copies if old value exists AND new option is not already set.
        $old_options = array(
            'affiliate_hub_version'                       => 'frumbik_version',
            'affiliate_hub_link_prefix'                   => 'frumbik_link_prefix',
            'affiliate_hub_redirect_type'                 => 'frumbik_redirect_type',
            'affiliate_hub_enable_stats'                  => 'frumbik_enable_stats',
            'affiliate_hub_nofollow_links'                => 'frumbik_nofollow_links',
            'affiliate_hub_sponsored_links'               => 'frumbik_sponsored_links',
            'affiliate_hub_tracking_links'                => 'frumbik_tracking_links',
            'affiliate_hub_open_new_window'               => 'frumbik_open_new_window',
            'affiliate_hub_forward_params'                => 'frumbik_forward_params',
            'affiliate_hub_safe_mode'                     => 'frumbik_safe_mode',
            'affiliate_hub_enable_fast_redirect'          => 'frumbik_enable_fast_redirect',
            'affiliate_hub_linkscanner_whitelist'         => 'frumbik_linkscanner_whitelist',
            'affiliate_hub_linkscanner_blacklist'         => 'frumbik_linkscanner_blacklist',
            'affiliate_hub_linkscanner_rate'              => 'frumbik_linkscanner_rate',
            'affiliate_hub_linkscanner_disable_animations' => 'frumbik_linkscanner_disable_animations',
            'affiliate_hub_linkscanner_debounce_ms'       => 'frumbik_linkscanner_debounce_ms',
            'affiliate_hub_autolinker_enabled'            => 'frumbik_autolinker_enabled',
            'affiliate_hub_autolinker_keyword_limit'      => 'frumbik_autolinker_keyword_limit',
            'affiliate_hub_autolinker_random_placement'   => 'frumbik_autolinker_random_placement',
            'affiliate_hub_autolinker_link_in_headings'   => 'frumbik_autolinker_link_in_headings',
            'affiliate_hub_autolinker_disable_archive'    => 'frumbik_autolinker_disable_archive',
            'affiliate_hub_autolinker_disable_home'       => 'frumbik_autolinker_disable_home',
            'affiliate_hub_autolinker_enable_feeds'       => 'frumbik_autolinker_enable_feeds',
            'affiliate_hub_autolinker_post_types'         => 'frumbik_autolinker_post_types',
            'affiliate_hub_core_links_enabled'            => 'frumbik_core_links_enabled',
            'affiliate_hub_enhanced_analytics_enabled'    => 'frumbik_enhanced_analytics_enabled',
            'affiliate_hub_linkscanner_enabled'           => 'frumbik_linkscanner_enabled',
            'affiliate_hub_useragent_enabled'             => 'frumbik_useragent_enabled',
            'affiliate_hub_performance_monitor_enabled'   => 'frumbik_performance_monitor_enabled',
            'affiliate_hub_enable_geolocation'            => 'frumbik_enable_geolocation',
        );

        foreach ( $old_options as $old_key => $new_key ) {
            $old_val = \get_option( $old_key, null );
            if ( $old_val !== null && \get_option( $new_key, null ) === null ) {
                \update_option( $new_key, $old_val );
            }
            if ( $old_val !== null ) {
                \delete_option( $old_key );
            }
        }

        // 3. Update capabilities: manage_affiliate_hub_links -> manage_frumbik_links
        $old_caps = array(
            'manage_affiliate_hub_links' => 'manage_frumbik_links',
            'view_affiliate_hub_stats'   => 'view_frumbik_stats',
        );

        foreach ( array( 'administrator', 'editor' ) as $role_name ) {
            $role = \get_role( $role_name );
            if ( $role ) {
                foreach ( $old_caps as $old_cap => $new_cap ) {
                    if ( $role->has_cap( $old_cap ) ) {
                        $role->remove_cap( $old_cap );
                    }
                    $role->add_cap( $new_cap );
                }
            }
        }
    }

    /**
     * Optimize database for shared hosting
     */
    private function optimize_for_shared_hosting() {
        $tables = [
            $this->table_prefix . 'analytics_daily',
            $this->table_prefix . 'geo_data',
            $this->table_prefix . 'health_checks',
            $this->table_prefix . 'performance_metrics',
        ];
        
        foreach ($tables as $table) {
            // Optimize table storage
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepare() used correctly with %i identifier placeholder.
            $this->wpdb->query($this->wpdb->prepare("OPTIMIZE TABLE %i", $table));

            // Analyze table for better query performance
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepare() used correctly with %i identifier placeholder.
            $this->wpdb->query($this->wpdb->prepare("ANALYZE TABLE %i", $table));
        }
        
        // Set up automatic cleanup for old data
        $this->setup_data_cleanup();
    }
    
    /**
     * Setup automatic data cleanup for shared hosting resource management
     */
    private function setup_data_cleanup() {
        $retention_days = get_option('frumbik_data_retention_days', 90);
        
        // Schedule cleanup cron job
        if (!\wp_next_scheduled('frumbik_cleanup_old_data')) {
            \wp_schedule_event(time(), 'daily', 'frumbik_cleanup_old_data');
        }
        
        // Add cleanup action
        \add_action('frumbik_cleanup_old_data', [$this, 'cleanup_old_data']);
    }
    
    /**
     * Cleanup old data to save space on shared hosting
     */
    public function cleanup_old_data() {
        $retention_days = get_option('frumbik_data_retention_days', 90);
        $cutoff_date = gmdate('Y-m-d H:i:s', strtotime("-{$retention_days} days"));
        
        // Clean old clicks (keep aggregated data in analytics table)
        $clicks_table = $this->wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        $deleted_clicks = $this->wpdb->query(
            $this->wpdb->prepare(
                "DELETE FROM %i WHERE clicked_at < %s",
                $clicks_table,
                $cutoff_date
            )
        );

        // Clean old health checks (keep recent week only)
        $health_table = $this->table_prefix . 'health_checks';
        $health_cutoff = gmdate('Y-m-d H:i:s', strtotime('-7 days'));
        $deleted_health = $this->wpdb->query(
            $this->wpdb->prepare(
                "DELETE FROM %i WHERE timestamp < %s",
                $health_table,
                $health_cutoff
            )
        );

        // Clean old performance metrics (keep recent month only)
        $metrics_table = $this->table_prefix . 'performance_metrics';
        $metrics_cutoff = gmdate('Y-m-d H:i:s', strtotime('-30 days'));
        $deleted_metrics = $this->wpdb->query(
            $this->wpdb->prepare(
                "DELETE FROM %i WHERE timestamp < %s",
                $metrics_table,
                $metrics_cutoff
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared

        // Log cleanup results
        if ($deleted_clicks > 0 || $deleted_health > 0 || $deleted_metrics > 0) {
            // Cleanup completed successfully
        }

        // Optimize tables after cleanup
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepare() used correctly with %i identifier placeholder.
        $this->wpdb->query($this->wpdb->prepare("OPTIMIZE TABLE %i", $clicks_table));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepare() used correctly with %i identifier placeholder.
        $this->wpdb->query($this->wpdb->prepare("OPTIMIZE TABLE %i", $health_table));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepare() used correctly with %i identifier placeholder.
        $this->wpdb->query($this->wpdb->prepare("OPTIMIZE TABLE %i", $metrics_table));
    }
    
    /**
     * Verify all tables were created successfully
     */
    private function verify_tables_creation() {
        $required_tables = [
            'analytics_daily',
            'geo_data',
            'health_checks',
            'performance_metrics',
        ];
        
        $created_tables = [];
        $failed_tables = [];
        
        foreach ($required_tables as $table) {
            $full_table_name = $this->table_prefix . $table;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- SHOW TABLES check for migration verification.
            $exists = $this->wpdb->get_var(
                $this->wpdb->prepare("SHOW TABLES LIKE %s", $full_table_name)
            );
            
            if ($exists) {
                $created_tables[] = $table;
            } else {
                $failed_tables[] = $table;
            }
        }
        
        // Verification complete - failed_tables tracked for potential future use
    }
    
    /**
     * Get database status for health monitoring
     */
    public function get_database_status() {
        $status = [
            'tables_exist' => true,
            'total_clicks' => 0,
            'total_analytics' => 0,
            'database_size' => 0,
            'last_cleanup' => get_option('frumbik_last_cleanup', 'Never')
        ];
        
        try {
            // Count total clicks
            $clicks_table = $this->wpdb->prefix . Constants::TABLE_LINK_CLICKS;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepare() used correctly with %i identifier placeholder.
            $status['total_clicks'] = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT COUNT(*) FROM %i", $clicks_table));

            // Count analytics records
            $analytics_table = $this->table_prefix . 'analytics_daily';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- prepare() used correctly with %i identifier placeholder.
            $status['total_analytics'] = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT COUNT(*) FROM %i", $analytics_table));
            
            // Calculate approximate database size
            $size_query = $this->wpdb->prepare("
                SELECT ROUND(SUM(data_length + index_length) / 1024 / 1024, 2) as size_mb
                FROM information_schema.tables 
                WHERE table_schema = %s 
                AND table_name LIKE %s
            ", \DB_NAME, $this->table_prefix . '%');
            
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Using wpdb->prepare() with safe database name constant; query stored in variable.
            $size_mb = $this->wpdb->get_var($size_query);
            $status['database_size'] = $size_mb ? $size_mb . ' MB' : 'Unknown';
            
        } catch (\Exception $e) {
            $status['error'] = $e->getMessage();
            $status['tables_exist'] = false;
        }
        
        return $status;
    }
}
