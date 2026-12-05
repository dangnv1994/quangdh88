<?php

namespace Frumbik\AffiliateHub\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Plugin Activator
 *
 * @package AffiliateHub
 * @subpackage Core
 */

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Handles plugin activation
 */
class Activator {
    
    /**
     * Activate the plugin
     */
    public static function activate() {
        // Migrate option prefixes from affiliate_hub_ to frumbik_ on upgrade
        $installed_version = get_option( 'affiliate_hub_version', get_option( 'frumbik_version', '0.0.0' ) );
        if ( version_compare( $installed_version, '1.2.0', '<' ) ) {
            self::migrate_option_prefixes();
            self::migrate_cron_hooks();
        }

        // Detect fresh install BEFORE creating tables: no clicks table yet
        // means there is no click data to backfill.
        global $wpdb;
        $table_clicks  = $wpdb->prefix . 'affiliate_hub_link_clicks';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin activation: table existence check.
        $fresh_install = ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_clicks ) ) !== $table_clicks );

        // Create database tables
        self::create_tables();

        // Fresh installs get the full 2.6.0 schema (is_bot/bot_name) straight
        // from CREATE TABLE, and there are no rows to backfill — so stamp the
        // marker immediately. Without it, headless (WP-CLI) installs never
        // fire the admin_init handler that normally sets it, and the click
        // tracker skips bot columns forever. Upgrades keep the marker unset
        // so the admin_init backfill reclassifies existing rows.
        if ( $fresh_install && ! get_option( 'frumbik_migration_260_done' ) ) {
            update_option( 'frumbik_migration_260_done', '1', true );
        }

        // Set default options
        self::set_default_options();

        // Add capabilities
        self::add_capabilities();
        
        // Migrate GeoIP2 installation if exists
        self::migrate_geoip2_installation();
        
        // Clear cached enterprise-init transient so migration runs on the next page load
        delete_transient('frumbik_enterprise_initialized');

        // Schedule MaxMind GeoIP cron (only runs at activation, not on every page load).
        if ( class_exists( 'Frumbik\\AffiliateHub\\Modules\\MaxMindManager' ) ) {
            \Frumbik\AffiliateHub\Modules\MaxMindManager::schedule_cron();
        }

        // Run database migration BEFORE stamping the version
        // NOTE: migrate_to_latest() writes frumbik_db_version itself — do NOT write it here first
        if (class_exists('Frumbik\\AffiliateHub\\Core\\DatabaseMigration')) {
            $migration = new \Frumbik\AffiliateHub\Core\DatabaseMigration();
            $migration->migrate_to_latest();
        }

        // Register post types and taxonomies before flushing rules
        if (class_exists('Frumbik\\AffiliateHub\\Core\\Plugin')) {
            $plugin = \Frumbik\AffiliateHub\Core\Plugin::get_instance();
            $plugin->init_components();
        }

        // Flush rewrite rules
        flush_rewrite_rules();

        // Set activation flag
        update_option('frumbik_activated', true);

        // Set activation redirect for setup wizard (only on fresh installs).
        if ( ! get_option( 'frumbik_setup_wizard_completed' ) ) {
            set_transient( 'frumbik_activation_redirect', true, 30 );
        }
        // Note: frumbik_db_version is written by DatabaseMigration::migrate_to_latest() above.
        // Do NOT call update_option('frumbik_db_version', ...) here — doing so would pre-stamp the
        // version and permanently prevent future migrations from running.
    }
    
    /**
     * Ensure all tables exist and are up to date
     * Called on admin_init to handle upgrades automatically
     */
    public static function ensure_tables() {
        global $wpdb;
        
        $current_db_version = get_option('frumbik_db_version', '0.0.0');
        $required_db_version = Constants::DB_VERSION;
        
        // Always check if core tables exist, regardless of version.
        // NOTE: this list previously contained 'frumbik_link_meta' — a table
        // that nothing ever creates — so $missing_tables was never empty and a
        // full create_tables() + migrations ran on EVERY hourly check.
        $tables_to_check = [
            $wpdb->prefix . 'affiliate_hub_link_clicks',
            $wpdb->prefix . Constants::TABLE_CLICK_META,
            $wpdb->prefix . 'affiliate_hub_link_scans',
            $wpdb->prefix . 'affiliate_hub_scanned_links',
        ];
        
        $missing_tables = [];
        foreach ($tables_to_check as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Plugin activation: table existence check.
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) !== $table) {
                $missing_tables[] = $table;
            }
        }
        
        // The 2.6.0 bot-flagging backfill uses its own marker: DatabaseMigration
        // (running on init, before this admin_init handler) stamps
        // frumbik_db_version to the latest value first, so a plain version
        // comparison would silently skip the Activator-level data migration.
        $needs_260_backfill = ! get_option( 'frumbik_migration_260_done' );

        // Create tables if missing OR if version needs update
        if (!empty($missing_tables) || version_compare($current_db_version, $required_db_version, '<') || $needs_260_backfill) {
            // Create/update tables
            self::create_tables();

            // Run specific migrations based on version
            self::run_database_migrations($current_db_version);

            // Update version
            update_option('frumbik_db_version', $required_db_version);
        }
    }
    
    /**
     * Run specific database migrations based on current version
     */
    private static function run_database_migrations($from_version) {
        global $wpdb;
        
        // Migration from versions before 1.1.0 - add missing columns and tables
        if (version_compare($from_version, '1.1.0', '<')) {
            // Add created_at column to link_scans table if missing
            $scans_table = $wpdb->prefix . Constants::TABLE_LINK_SCANS;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin activation: column existence check.
            $column_exists = $wpdb->get_results(
                $wpdb->prepare(
                    "SHOW COLUMNS FROM %i LIKE %s",
                    $scans_table,
                    'created_at'
                )
            );

            if (empty($column_exists)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin activation: creating custom tables.
                $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN created_at datetime DEFAULT CURRENT_TIMESTAMP", $scans_table));

                // Update existing records
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin activation: backfilling migration data.
                $wpdb->query($wpdb->prepare("UPDATE %i SET created_at = COALESCE(started_at, NOW()) WHERE created_at IS NULL", $scans_table));
            }

            // Add paused and canceled columns if missing
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin activation: column existence check.
            $paused_exists = $wpdb->get_results(
                $wpdb->prepare(
                    "SHOW COLUMNS FROM %i LIKE %s",
                    $scans_table,
                    'paused'
                )
            );

            if (empty($paused_exists)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin activation: creating custom tables.
                $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN paused tinyint(1) DEFAULT 0", $scans_table));
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin activation: column existence check.
            $canceled_exists = $wpdb->get_results(
                $wpdb->prepare(
                    "SHOW COLUMNS FROM %i LIKE %s",
                    $scans_table,
                    'canceled'
                )
            );

            if (empty($canceled_exists)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin activation: creating custom tables.
                $wpdb->query($wpdb->prepare("ALTER TABLE %i ADD COLUMN canceled tinyint(1) DEFAULT 0", $scans_table));
            }
        }

        // Migration to 2.1.0 - Optimize indexes: replace 14 single-column with 6 composite
        if ( version_compare( $from_version, '2.1.0', '<' ) ) {
            $table = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

            // Check if table exists before modifying indexes
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table ) {
                // Get existing indexes
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $existing_indexes = $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM %i", $table ), ARRAY_A );
                $index_names = array_unique( array_column( $existing_indexes, 'Key_name' ) );

                // Old single-column indexes to drop
                $old_indexes = array(
                    'link_id', 'clicked_at', 'country', 'country_code', 'browser', 'os',
                    'device_type', 'traffic_source', 'is_unique', 'session_fingerprint',
                    'is_unique_24h', 'geo_provider', 'latitude', 'longitude',
                );

                foreach ( $old_indexes as $index_name ) {
                    if ( in_array( $index_name, $index_names, true ) ) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Plugin activation: index optimization.
                        $wpdb->query( $wpdb->prepare( "ALTER TABLE %i DROP INDEX %i", $table, $index_name ) );
                    }
                }

                // New composite indexes to create
                $new_indexes = array(
                    'idx_link_date'       => '(link_id, clicked_at)',
                    'idx_session_unique'  => '(session_fingerprint, clicked_at)',
                    'idx_geo_analytics'   => '(country_code, clicked_at)',
                    'idx_device_analytics' => '(device_type, browser, clicked_at)',
                    'idx_traffic'         => '(traffic_source, clicked_at)',
                    'idx_unique_clicks'   => '(is_unique_24h, clicked_at)',
                );

                // Refresh index list after drops
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $existing_indexes = $wpdb->get_results( $wpdb->prepare( "SHOW INDEX FROM %i", $table ), ARRAY_A );
                $index_names = array_unique( array_column( $existing_indexes, 'Key_name' ) );

                foreach ( $new_indexes as $name => $columns ) {
                    if ( ! in_array( $name, $index_names, true ) ) {
                        // Backtick-escape each column name from the hardcoded $new_indexes array.
                        // $columns is like '(link_id, clicked_at)' — strip parens and split.
                        $raw_cols = array_map( 'trim', explode( ',', trim( $columns, ' ()' ) ) );
                        $escaped_cols = [];
                        $cols_valid = true;
                        foreach ( $raw_cols as $col ) {
                            if ( ! preg_match( '/^[a-zA-Z0-9_]+$/', $col ) ) {
                                $cols_valid = false;
                                break;
                            }
                            $escaped_cols[] = '`' . $col . '`';
                        }
                        if ( ! $cols_valid ) {
                            continue;
                        }
                        $columns_sql = '(' . implode( ', ', $escaped_cols ) . ')';

                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- DDL ALTER TABLE on custom table.
                        $sql = $wpdb->prepare( "ALTER TABLE %i ADD INDEX %i", $table, $name );
                        $sql .= ' ' . $columns_sql;
                        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from $wpdb->prepare() + $columns_sql from hardcoded array with regex-validated column names; no user input.
                        $wpdb->query( $sql );
                    }
                }
            }
        }

        // Migration to 2.2.0: Rename prefixes (delegate to DatabaseMigration)
        if ( version_compare( $from_version, '2.2.0', '<' ) ) {
            if ( class_exists( 'Frumbik\\AffiliateHub\\Core\\DatabaseMigration' ) ) {
                $migration = new \Frumbik\AffiliateHub\Core\DatabaseMigration();
                $migration->ensure_database();
            }
        }

        // v2.4.0: Clean up phantom click records generated by the Link Scanner.
        if ( version_compare( $from_version, '2.4.0', '<' ) ) {
            $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_clicks ) ) === $table_clicks ) {
                // Get affected link IDs before deleting.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $affected_ids = $wpdb->get_col( $wpdb->prepare(
                    "SELECT DISTINCT link_id FROM %i WHERE user_agent LIKE %s",
                    $table_clicks,
                    '%AffiliateHub-Scanner%'
                ) );

                if ( ! empty( $affected_ids ) ) {
                    // Delete scanner-generated click records.
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $wpdb->query( $wpdb->prepare(
                        "DELETE FROM %i WHERE user_agent LIKE %s",
                        $table_clicks,
                        '%AffiliateHub-Scanner%'
                    ) );

                    // Recount clicks for affected links only.
                    foreach ( $affected_ids as $recount_id ) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                        $count = (int) $wpdb->get_var( $wpdb->prepare(
                            "SELECT COUNT(*) FROM %i WHERE link_id = %d",
                            $table_clicks,
                            $recount_id
                        ) );
                        \update_post_meta( (int) $recount_id, Constants::META_CLICK_COUNT, $count );
                    }
                }
            }
        }

        // v2.5.0: Remove orphaned options from removed Conversions & Heatmaps placeholders.
        if ( version_compare( $from_version, '2.5.0', '<' ) ) {
            \delete_option( 'frumbik_enable_conversion_tracking' );
            \delete_option( 'frumbik_enable_heatmaps' );
        }

        // v2.6.0: Bot flagging backfill + geo cache poisoning cleanup.
        // Marker-based (not version-based): DatabaseMigration stamps
        // frumbik_db_version on init before this runs on admin_init, so the
        // version comparison alone would never fire on upgraded sites.
        if ( version_compare( $from_version, '2.6.0', '<' ) || ! get_option( 'frumbik_migration_260_done' ) ) {
            $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_clicks ) ) === $table_clicks ) {

                // (a) Everything the old parser already classified as a bot.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration backfill.
                $wpdb->query( $wpdb->prepare(
                    "UPDATE %i SET is_bot = 1 WHERE device_type = 'Bot'",
                    $table_clicks
                ) );

                // (b) Assign readable names to known crawlers (also catches bots
                // the old UA pattern missed, e.g. curl / python scripts).
                $bot_name_map = array(
                    'Googlebot'           => 'Googlebot',
                    'AdsBot-Google'       => 'Google AdsBot',
                    'bingbot'             => 'Bingbot',
                    'Baiduspider'         => 'Baiduspider',
                    'SeznamBot'           => 'SeznamBot',
                    'YandexBot'           => 'YandexBot',
                    'DuckDuckBot'         => 'DuckDuckBot',
                    'Applebot'            => 'Applebot',
                    'SemrushBot'          => 'SemrushBot',
                    'AhrefsBot'           => 'AhrefsBot',
                    'DotBot'              => 'DotBot',
                    'MJ12bot'             => 'MJ12bot',
                    'PetalBot'            => 'PetalBot',
                    'GPTBot'              => 'GPTBot',
                    'ChatGPT-User'        => 'OpenAI Searchbot',
                    'ClaudeBot'           => 'ClaudeBot',
                    'PerplexityBot'       => 'PerplexityBot',
                    'Bytespider'          => 'Bytespider',
                    'CCBot'               => 'CCBot',
                    'Amazonbot'           => 'Amazonbot',
                    'facebookexternalhit' => 'Meta Crawler',
                    'meta-externalagent'  => 'Meta Crawler',
                    'Twitterbot'          => 'Twitterbot',
                    'LinkedInBot'         => 'LinkedInBot',
                    'TelegramBot'         => 'TelegramBot',
                    'WhatsApp/'           => 'WhatsApp Preview',
                    'Discordbot'          => 'Discordbot',
                    'Slackbot'            => 'Slackbot',
                    'UptimeRobot'         => 'UptimeRobot',
                    'Pingdom'             => 'Pingdom',
                    'HeadlessChrome'      => 'Headless Chrome',
                    'curl/'               => 'curl',
                    'Wget/'               => 'Wget',
                    'python-requests'     => 'Python Client',
                    'Go-http-client'      => 'Go HTTP Client',
                    'Scrapy'              => 'Scrapy',
                );

                foreach ( $bot_name_map as $ua_token => $bot_name ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration backfill.
                    $wpdb->query( $wpdb->prepare(
                        "UPDATE %i SET is_bot = 1, bot_name = %s, device_type = 'Bot'
                         WHERE bot_name = '' AND user_agent LIKE %s",
                        $table_clicks,
                        $bot_name,
                        '%' . $wpdb->esc_like( $ua_token ) . '%'
                    ) );
                }

                // Empty UA = script, not a browser.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration backfill.
                $wpdb->query( $wpdb->prepare(
                    "UPDATE %i SET is_bot = 1, bot_name = 'No User-Agent', device_type = 'Bot'
                     WHERE ( user_agent = '' OR user_agent IS NULL ) AND is_bot = 0",
                    $table_clicks
                ) );

                // (c) Repair false positives of the old bot pattern: social
                // in-app browsers ("Twitter for iPhone", Facebook app) are real
                // mobile users, not bots.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration backfill.
                $wpdb->query( $wpdb->prepare(
                    "UPDATE %i SET is_bot = 0, bot_name = '', device_type = 'Mobile'
                     WHERE device_type = 'Bot'
                       AND ( user_agent LIKE %s OR user_agent LIKE %s OR user_agent LIKE %s
                             OR user_agent LIKE %s OR user_agent LIKE %s )
                       AND user_agent NOT LIKE %s
                       AND user_agent NOT LIKE %s",
                    $table_clicks,
                    '%FBAV%',
                    '%FB\_IAB%',
                    '%Twitter for iPhone%',
                    '%TwitterAndroid%',
                    '%LinkedInApp%',
                    '%facebookexternalhit%',
                    '%FacebookBot%'
                ) );

                // (d) Remaining flagged rows without a name.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration backfill.
                $wpdb->query( $wpdb->prepare(
                    "UPDATE %i SET bot_name = 'Generic Bot' WHERE is_bot = 1 AND bot_name = ''",
                    $table_clicks
                ) );

                // (f) Recount per-link click meta WITHOUT bot clicks.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                $bot_link_ids = $wpdb->get_col( $wpdb->prepare(
                    "SELECT DISTINCT link_id FROM %i WHERE is_bot = 1",
                    $table_clicks
                ) );
                foreach ( $bot_link_ids as $recount_id ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    $count = (int) $wpdb->get_var( $wpdb->prepare(
                        "SELECT COUNT(*) FROM %i WHERE link_id = %d AND is_bot = 0",
                        $table_clicks,
                        $recount_id
                    ) );
                    \update_post_meta( (int) $recount_id, Constants::META_CLICK_COUNT, $count );
                }
            }

            // (e) Purge geo cache entries poisoned by the static fallback
            // location (older versions cached "Poland/Warsaw" for 7 days when
            // all geo API providers failed).
            $table_geo_cache = $wpdb->prefix . 'affiliate_hub_geo_cache';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table_geo_cache ) ) === $table_geo_cache ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time migration cleanup.
                $wpdb->query( $wpdb->prepare(
                    "DELETE FROM %i WHERE provider_used IN ( 'fallback', 'static', 'local_fallback' )",
                    $table_geo_cache
                ) );
            }

            // (g) Repair click rows stored with missing/fabricated geo data.
            if ( ! \wp_next_scheduled( 'frumbik_geo_backfill' ) ) {
                \wp_schedule_single_event( time() + 60, 'frumbik_geo_backfill' );
            }

            // Marker: backfill ran and the is_bot/bot_name columns exist.
            // Autoloaded on purpose — the click hot path reads it per insert.
            \update_option( 'frumbik_migration_260_done', '1', true );
        }
    }

    /**
     * Create database tables
     */
    private static function create_tables() {
        global $wpdb;
        
        // Load dbDelta function
        if (!function_exists('dbDelta')) {
            require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        }
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Link clicks table with enhanced analytics
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
        $sql_clicks = "CREATE TABLE $table_clicks (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            link_id bigint(20) NOT NULL,
            ip_address varchar(45) NOT NULL,
            user_agent text,
            referer text,
            country varchar(100) DEFAULT '',
            country_code char(2) DEFAULT '',
            city varchar(100) DEFAULT '',
            latitude decimal(10,8) DEFAULT NULL,
            longitude decimal(11,8) DEFAULT NULL,
            timezone varchar(100) DEFAULT '',
            browser varchar(50) DEFAULT '',
            browser_version varchar(20) DEFAULT '',
            os varchar(50) DEFAULT '',
            os_version varchar(20) DEFAULT '',
            device_type varchar(20) DEFAULT 'Desktop',
            device_brand varchar(50) DEFAULT '',
            is_bot tinyint(1) DEFAULT 0,
            bot_name varchar(50) DEFAULT '',
            traffic_source varchar(50) DEFAULT '',
            utm_source varchar(100) DEFAULT '',
            utm_medium varchar(100) DEFAULT '',
            utm_campaign varchar(100) DEFAULT '',
            is_unique tinyint(1) DEFAULT 0,
            session_fingerprint varchar(64) DEFAULT '',
            is_unique_24h tinyint(1) DEFAULT 0,
            geo_provider varchar(20) DEFAULT '',
            geo_cached tinyint(1) DEFAULT 0,
            processing_time_ms int DEFAULT 0,
            clicked_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_link_date (link_id, clicked_at),
            KEY idx_session_unique (session_fingerprint, clicked_at),
            KEY idx_geo_analytics (country_code, clicked_at),
            KEY idx_device_analytics (device_type, browser, clicked_at),
            KEY idx_traffic (traffic_source, clicked_at),
            KEY idx_unique_clicks (is_unique_24h, clicked_at),
            KEY idx_bot (is_bot, clicked_at)
        ) $charset_collate;";
        
        // Click meta table
        // TODO(next DB_VERSION bump): replace the two secondary keys with a
        // single composite KEY (click_id, meta_key(32)) — it serves the A/B
        // report JOIN exactly, while KEY meta_key(191) has zero selectivity
        // (every row is 'ab_variant') and only taxes the hot-path INSERT.
        // Needs an explicit DROP INDEX migration; dbDelta only adds indexes.
        $table_meta = $wpdb->prefix . Constants::TABLE_CLICK_META;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
        $sql_meta = "CREATE TABLE $table_meta (
            meta_id bigint(20) NOT NULL AUTO_INCREMENT,
            click_id bigint(20) NOT NULL,
            meta_key varchar(255) NOT NULL,
            meta_value longtext,
            PRIMARY KEY (meta_id),
            KEY click_id (click_id),
            KEY meta_key (meta_key(191))
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        \dbDelta($sql_clicks);
        \dbDelta($sql_meta);

        // Link scanner tables
        $table_scans = $wpdb->prefix . Constants::TABLE_LINK_SCANS;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
        $sql_scans = "CREATE TABLE $table_scans (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            started_at datetime DEFAULT NULL,
            finished_at datetime DEFAULT NULL,
            status varchar(20) DEFAULT 'pending',
            total_urls int DEFAULT 0,
            processed int DEFAULT 0,
            created_by bigint(20) DEFAULT 0,
            paused tinyint(1) DEFAULT 0,
            canceled tinyint(1) DEFAULT 0,
            options longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY created_at (created_at)
        ) $charset_collate;";

        $table_scanned = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
        $sql_scanned = "CREATE TABLE $table_scanned (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            scan_id bigint(20) NOT NULL,
            post_id bigint(20) DEFAULT 0,
            url text NOT NULL,
            anchor_text varchar(255) DEFAULT '',
            context_snippet text,
            status_code int DEFAULT 0,
            status varchar(20) DEFAULT 'pending',
            ignored tinyint(1) DEFAULT 0,
            note text DEFAULT NULL,
            final_url text,
            attempts int DEFAULT 0,
            last_checked datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY scan_id (scan_id),
            KEY status (status),
            KEY post_id (post_id),
            KEY last_checked (last_checked)
        ) $charset_collate;";
        
        // Note: the legacy frumbik_link_scanner_results table is no longer
        // created — no code ever read from it. Uninstaller still drops it
        // on old installs.

        \dbDelta($sql_scans);
        \dbDelta($sql_scanned);
        
        // GeoLocation cache table
        $table_geo_cache = $wpdb->prefix . 'affiliate_hub_geo_cache';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
        $sql_geo_cache = "CREATE TABLE $table_geo_cache (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            ip_address varchar(45) NOT NULL,
            country_name varchar(100) DEFAULT '',
            country_code char(2) DEFAULT '',
            city varchar(100) DEFAULT '',
            latitude decimal(10,8) DEFAULT NULL,
            longitude decimal(11,8) DEFAULT NULL,
            timezone varchar(100) DEFAULT '',
            provider_used varchar(50) DEFAULT '',
            cached_at datetime DEFAULT CURRENT_TIMESTAMP,
            expires_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY ip_address (ip_address),
            KEY expires_at (expires_at),
            KEY cached_at (cached_at),
            KEY country_code (country_code)
        ) $charset_collate;";
        
        \dbDelta($sql_geo_cache);
        
        // Keywords Autolinker cache table
        $table_autolinker = $wpdb->prefix . Constants::TABLE_AUTOLINKER_CACHE;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix . Constants::TABLE_*; dbDelta() requires interpolated SQL.
        $sql_autolinker = "CREATE TABLE $table_autolinker (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            link_id bigint(20) NOT NULL,
            keyword varchar(255) NOT NULL,
            keyword_hash varchar(32) NOT NULL,
            link_url text NOT NULL,
            link_title varchar(255) DEFAULT '',
            priority int DEFAULT 0,
            case_sensitive tinyint(1) DEFAULT 0,
            keyword_limit int DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY unique_link_keyword (link_id, keyword_hash),
            KEY keyword (keyword),
            KEY keyword_hash (keyword_hash),
            KEY priority (priority)
        ) $charset_collate;";
        
        \dbDelta($sql_autolinker);
        
        // Amazon Products module tables
        if ( class_exists( 'Frumbik\\AffiliateHub\\Modules\\AmazonProducts\\DB' ) ) {
            \Frumbik\AffiliateHub\Modules\AmazonProducts\DB::create_tables();
        }

        // After creating/updating tables, upgrade existing data structure
        self::upgrade_click_tracking_table();
    }

    /**
     * Upgrade existing click tracking table with Enhanced Analytics columns
     */
    private static function upgrade_click_tracking_table() {
        global $wpdb;
        
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        
        // Check if new columns already exist
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin activation: column check.
        $columns = $wpdb->get_col($wpdb->prepare("SHOW COLUMNS FROM %i", $table_clicks));
        $existing_columns = array_map('strtolower', $columns);
        
        $new_columns = [
            'session_fingerprint' => 'VARCHAR(64) NULL AFTER user_agent',
            'is_unique_24h' => 'TINYINT(1) DEFAULT 1 AFTER session_fingerprint',
            'geo_provider' => 'VARCHAR(20) NULL AFTER geo_data',
            'geo_cached' => 'TINYINT(1) DEFAULT 0 AFTER geo_provider',
            'processing_time_ms' => 'INT DEFAULT 0 AFTER geo_cached',
            // Bot flagging (schema 2.6.0). Anchor on device_brand — it exists in
            // every schema generation (never anchor on geo_data, see above).
            'is_bot' => 'TINYINT(1) DEFAULT 0 AFTER device_brand',
            'bot_name' => "VARCHAR(50) DEFAULT '' AFTER is_bot"
        ];

        $added_columns = [];

        foreach ($new_columns as $column_name => $column_def) {
            if (!in_array(strtolower($column_name), $existing_columns)) {
                // Validate column name against strict regex whitelist.
                if ( ! preg_match( '/^[a-zA-Z0-9_]+$/', $column_name ) ) {
                    continue;
                }
                // Pre-prepare table identifier; column name validated above; column_def from hardcoded array.
                $alter_sql = $wpdb->prepare( "ALTER TABLE %i ADD COLUMN", $table_clicks );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- Column name validated against regex whitelist; $column_def from hardcoded array; DDL identifiers cannot use prepare() placeholders.
                $result = $wpdb->query( $alter_sql . " `{$column_name}` {$column_def}" );

                if ($result !== false) {
                    $added_columns[] = $column_name;
                }
            }
        }
        
        // Add new indexes if columns were added
        if (!empty($added_columns)) {
            $indexes_to_add = [];
            
            if (in_array('session_fingerprint', $added_columns)) {
                $indexes_to_add[] = 'ADD INDEX idx_session_fingerprint (session_fingerprint)';
            }
            if (in_array('is_unique_24h', $added_columns)) {
                $indexes_to_add[] = 'ADD INDEX idx_unique_24h (is_unique_24h)';
            }
            if (in_array('geo_provider', $added_columns)) {
                $indexes_to_add[] = 'ADD INDEX idx_geo_provider (geo_provider)';
            }
            if (in_array('is_bot', $added_columns)) {
                $indexes_to_add[] = 'ADD INDEX idx_bot (is_bot, clicked_at)';
            }

            if (!empty($indexes_to_add)) {
                $index_clauses = implode(', ', $indexes_to_add);
                $alter_sql = $wpdb->prepare( "ALTER TABLE %i", $table_clicks );
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- $index_clauses from hardcoded array with literal column names; DDL identifiers cannot use prepare() placeholders.
                $wpdb->query( $alter_sql . ' ' . $index_clauses );
            }
            
        }
    }

    /**
     * Set default options
     */
    private static function set_default_options() {
        $defaults = Constants::get_default_options();
        // Add link scanner defaults
        $defaults[Constants::OPTION_LINK_SCANNER_WHITELIST] = '';
        $defaults[Constants::OPTION_LINK_SCANNER_BLACKLIST] = '127.0.0.1,localhost,::1';
        $defaults[Constants::OPTION_LINK_SCANNER_RATE] = 5; // requests per second
        // Frontend/admin visualization defaults
        $defaults[Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS] = false;
        $defaults[Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS] = 200; // milliseconds
        
        // Module enable/disable options - use '1'/'0' strings so update_option()
        // works correctly even when the option didn't previously exist in wp_options.
        // WP.org Guidelines 7 & 9: tracking and external API calls must be OFF by default (opt-in only).
        $defaults[Constants::OPTION_ENABLE_STATS] = '0';
        $defaults[Constants::OPTION_ENHANCED_ANALYTICS_ENABLED] = '0';
        $defaults[Constants::OPTION_ENABLE_GEOLOCATION] = '0';
        $defaults[Constants::OPTION_ANONYMIZE_IP] = true;
        $defaults[Constants::OPTION_LINKSCANNER_ENABLED] = '1';
        $defaults[Constants::OPTION_USERAGENT_ENABLED] = '1';
        $defaults[Constants::OPTION_PERFORMANCE_MONITOR_ENABLED] = '0';
        $defaults[Constants::OPTION_ENABLE_HEALTH_MONITORING] = '1';
        $defaults[Constants::OPTION_CORE_LINKS_ENABLED] = '1';
        $defaults[Constants::OPTION_ENABLE_FAST_REDIRECT] = '1';
        $defaults[Constants::OPTION_EXCLUDE_SCANNER_TRACKING] = '1';

        // Bot detection / data quality (2.3.0). rDNS verification and Accept-CH
        // are opt-in ('0'); bot flagging itself is always on (pure UA parsing).
        add_option( Constants::OPTION_BOT_IP_VERIFY, '0', '', 'no' );
        add_option( Constants::OPTION_SEND_ACCEPT_CH, '0', '', 'no' );
        add_option( Constants::OPTION_ANONYMIZE_IP_DISPLAY, '0', '', 'no' );

        // Add Keywords Autolinker defaults
        $defaults[Constants::OPTION_AUTOLINKER_ENABLED] = '0';
        $defaults[Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT] = 3;
        $defaults[Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT] = false;
        $defaults[Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS] = false;
        $defaults[Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE] = true;
        $defaults[Constants::OPTION_AUTOLINKER_DISABLE_HOME] = false;
        $defaults[Constants::OPTION_AUTOLINKER_ENABLE_FEEDS] = false;
        $defaults[Constants::OPTION_AUTOLINKER_POST_TYPES] = array('post', 'page');
        
        // Link Scanner Auto-Scan & Email defaults (admin-only, autoload='no')
        add_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE, '0', '', 'no' );
        add_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT, '0', '', 'no' );
        add_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY, 'weekly', '', 'no' );
        add_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME, '03', '', 'no' );
        add_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY, '1', '', 'no' ); // Monday
        add_option( Constants::OPTION_LINKSCANNER_EMAIL_ENABLED, '1', '', 'no' );
        add_option( Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT, get_option( 'admin_email' ), '', 'no' );
        add_option( Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY, 'broken_only', '', 'no' );
        add_option( Constants::OPTION_LINKSCANNER_LAST_AUTOSCAN, '', '', 'no' );

        // Broken-link auto-disable (2.4.0) + weekly report (2.5.0).
        // All admin-only — autoload='no' per the plugin convention.
        add_option( Constants::OPTION_LINKSCANNER_AUTODISABLE, '0', '', 'no' );
        add_option( Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD, 3, '', 'no' );
        add_option( Constants::OPTION_WEEKLY_REPORT_ENABLED, '0', '', 'no' );
        add_option( Constants::OPTION_WEEKLY_REPORT_RECIPIENT, get_option( 'admin_email' ), '', 'no' );
        add_option( Constants::OPTION_WEEKLY_REPORT_DAY, '1', '', 'no' );  // Monday
        add_option( Constants::OPTION_WEEKLY_REPORT_HOUR, '8', '', 'no' );

        // Amazon Products module defaults (autoload='no' except ENABLED and DEFAULT_MARKETPLACE).
        // These use add_option() directly to control autoload per-option.
        add_option( Constants::OPTION_AMAZON_PRODUCTS_ENABLED, '0' );         // autoload=yes (checked on every page)
        add_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );     // autoload=yes (needed for URL building)
        add_option( Constants::OPTION_AMAZON_API_MODE, 'zero', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CREATORS_CLIENT_ID, '', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CREATORS_CLIENT_SECRET, '', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CREATORS_ACCESS_TOKEN, '', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CREATORS_REFRESH_TOKEN, '', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CREATORS_TOKEN_EXPIRES, '', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CREATORS_REGION, '', '', 'no' );
            add_option( Constants::OPTION_AMAZON_PAAPI_ACCESS_KEY, '', '', 'no' );
            add_option( Constants::OPTION_AMAZON_PAAPI_SECRET_KEY, '', '', 'no' );
            add_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '', '', 'no' );
            // OPTION_AMAZON_PAAPI_REGION removed — region is determined automatically from marketplace code.
            add_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '{}', '', 'no' );
            add_option( Constants::OPTION_AMAZON_GEO_TARGETING, '0', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CACHE_TTL, '43200', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CACHE_REFRESH_CRON, '1', '', 'no' );
            add_option( Constants::OPTION_AMAZON_REFRESH_INTERVAL, '900', '', 'no' );
            // Price-drop alerts (2.5.0).
            add_option( Constants::OPTION_AMAZON_PRICE_ALERTS, '0', '', 'no' );
            add_option( Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD, '5', '', 'no' );
            add_option( Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT, '', '', 'no' );
            add_option( Constants::OPTION_AMAZON_DEFAULT_TEMPLATE, 'horizontal', '', 'no' );
            add_option( Constants::OPTION_AMAZON_SHOW_RATING, '1', '', 'no' );
            add_option( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE, '1', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CTA_TEXT, 'Check Price on Amazon', '', 'no' );
            add_option( Constants::OPTION_AMAZON_CTA_COLOR, '#FF9900', '', 'no' );
            add_option( Constants::OPTION_AMAZON_NOFOLLOW, '1', '', 'no' );
            add_option( Constants::OPTION_AMAZON_DISCLOSURE_TEXT, 'As an Amazon Associate I earn from qualifying purchases.', '', 'no' );
            add_option( Constants::OPTION_AMAZON_FTC_TEXT, 'This post contains affiliate links. If you use these links to buy something we may earn a commission.', '', 'no' );
            add_option( Constants::OPTION_AMAZON_AUTO_DISCLAIMER, '1', '', 'no' );
            add_option( Constants::OPTION_AMAZON_DISCLAIMER_POSITION, 'after', '', 'no' );
            add_option( Constants::OPTION_AMAZON_API_TIMEOUT, '10', '', 'no' );
            add_option( Constants::OPTION_AMAZON_API_RETRIES, '2', '', 'no' );
            add_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, '0', '', 'no' );

        // Google Analytics 4 Integration defaults.
        // All autoload='yes' — when GA is enabled, all 4 options are read on every frontend page.
        add_option( Constants::OPTION_GA_ENABLED, '0', '', 'yes' );
        add_option( Constants::OPTION_GA_MEASUREMENT_ID, '', '', 'yes' );
        add_option( Constants::OPTION_GA_LOAD_GTAG, '0', '', 'yes' );
        add_option( Constants::OPTION_GA_EVENT_PREFIX, 'afh_', '', 'yes' );
        // Measurement Protocol API secret — server-side only, never sent to the frontend.
        add_option( Constants::OPTION_GA_API_SECRET, '', '', 'no' );

        // Options needed on every frontend page load (redirects, link output) — keep autoload='yes'.
        $autoload_yes = array(
            Constants::OPTION_LINK_PREFIX,
            Constants::OPTION_REDIRECT_TYPE,
            Constants::OPTION_ENABLE_STATS,
            Constants::OPTION_NOFOLLOW_LINKS,
            Constants::OPTION_SPONSORED_LINKS,
            Constants::OPTION_ENABLE_FAST_REDIRECT,
            Constants::OPTION_CORE_LINKS_ENABLED,
        );

        foreach ($defaults as $option => $value) {
            // add_option() only inserts when the option does not already exist,
            // so existing user settings are preserved across re-activations.
            if ( in_array( $option, $autoload_yes, true ) ) {
                add_option( $option, $value );
            } else {
                add_option( $option, $value, '', 'no' );
            }
        }
        
        // Set version
        update_option(Constants::OPTION_VERSION, FRUMBIK_VERSION);
    }
    
    /**
     * Migrate GeoIP2 installation from plugin directory to uploads
     */
    private static function migrate_geoip2_installation() {
        try {
            // Initialize GeoIP2AutoInstaller which will handle migration automatically
            $auto_installer = new \Frumbik\AffiliateHub\Modules\GeoIP2AutoInstaller();
        } catch (\Exception $e) {
            // GeoIP2 migration failed silently
        }
    }
    
    /**
     * Add custom capabilities
     */
    private static function add_capabilities() {
        $role = get_role('administrator');
        if ($role) {
            $role->add_cap(Constants::CAP_MANAGE_AFFILIATE_LINKS);
            $role->add_cap(Constants::CAP_VIEW_AFFILIATE_STATS);
            $role->add_cap('manage_categories'); // For managing affiliate categories
        }
        
        $role = get_role('editor');
        if ($role) {
            $role->add_cap(Constants::CAP_MANAGE_AFFILIATE_LINKS);
            $role->add_cap(Constants::CAP_VIEW_AFFILIATE_STATS);
            $role->add_cap('manage_categories'); // For managing affiliate categories
        }
    }

    /**
     * Migrate wp_options from affiliate_hub_ prefix to frumbik_ prefix.
     * Runs once on upgrade from versions < 1.2.0.
     */
    public static function migrate_option_prefixes(): void {
        $option_map = [
            // Lifecycle
            'affiliate_hub_version'               => 'frumbik_version',
            'affiliate_hub_activated'             => 'frumbik_activated',
            'affiliate_hub_setup_wizard_completed' => 'frumbik_setup_wizard_completed',
            'affiliate_hub_db_version'            => 'frumbik_db_version',
            'affiliate_hub_remove_data_on_uninstall' => 'frumbik_remove_data_on_uninstall',
            // Settings
            'affiliate_hub_settings'              => 'frumbik_settings',
            'affiliate_hub_link_prefix'           => 'frumbik_link_prefix',
            'affiliate_hub_safe_mode'             => 'frumbik_safe_mode',
            'affiliate_hub_enable_stats'          => 'frumbik_enable_stats',
            'affiliate_hub_enable_geolocation'    => 'frumbik_enable_geolocation',
            'affiliate_hub_anonymize_ip'          => 'frumbik_anonymize_ip',
            'affiliate_hub_geo_primary_provider'  => 'frumbik_geo_primary_provider',
            'affiliate_hub_autolinker_enabled'    => 'frumbik_autolinker_enabled',
            'affiliate_hub_exclude_admin_tracking' => 'frumbik_exclude_admin_tracking',
            // DB / Admin
            'affiliate_hub_db_last_check'         => 'frumbik_db_last_check',
            'affiliate_hub_migration_notify'      => 'frumbik_migration_notify',
            'affiliate_hub_debug_mode'            => 'frumbik_debug_mode',
            'affiliate_hub_cache_enabled'         => 'frumbik_cache_enabled',
            // GeoIP / MaxMind
            'affiliate_hub_maxmind_license_key'   => 'frumbik_maxmind_license_key',
            'affiliate_hub_geoip2_backup'         => 'frumbik_geoip2_backup',
            'affiliate_hub_geoip2_version'        => 'frumbik_geoip2_version',
            'affiliate_hub_geoip2_install_date'   => 'frumbik_geoip2_install_date',
            'affiliate_hub_geoip2_install_method' => 'frumbik_geoip2_install_method',
            'affiliate_hub_geoip_performance_metrics' => 'frumbik_geoip_performance_metrics',
            'affiliate_hub_geoip_last_benchmark'  => 'frumbik_geoip_last_benchmark',
            'affiliate_hub_geoip_last_update'     => 'frumbik_geoip_last_update',
            // Performance
            'affiliate_hub_performance_monitoring' => 'frumbik_performance_monitoring',
            'affiliate_hub_memory_mode'           => 'frumbik_memory_mode',
            'affiliate_hub_batch_size'            => 'frumbik_batch_size',
            'affiliate_hub_query_cache'           => 'frumbik_query_cache',
            // Modules
            'affiliate_hub_enable_advanced_stats' => 'frumbik_enable_advanced_stats',
            'affiliate_hub_enable_import_export'  => 'frumbik_enable_import_export',
            'affiliate_hub_autolinker_cache_built' => 'frumbik_autolinker_cache_built',
            'affiliate_hub_geo_cache_ttl'          => 'frumbik_geo_cache_ttl',
        ];

        foreach ( $option_map as $old => $new ) {
            $value = get_option( $old );
            if ( false !== $value ) {
                if ( false === get_option( $new ) ) {
                    update_option( $new, $value );
                }
                delete_option( $old );
            }
        }

        // Dynamic pattern: affiliate_geo_stats_{provider_key} -> frumbik_geo_stats_{provider_key}
        global $wpdb;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $wpdb->options is a trusted WordPress core property, not user input.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like( 'affiliate_geo_stats_' ) . '%'
        ) );
        foreach ( $rows as $row ) {
            $new_name = 'frumbik_geo_stats_' . substr( $row->option_name, strlen( 'affiliate_geo_stats_' ) );
            if ( false === get_option( $new_name ) ) {
                add_option( $new_name, maybe_unserialize( $row->option_value ) );
            }
            delete_option( $row->option_name );
        }
    }

    /**
     * Clear old cron events registered under affiliate_hub_ hook names.
     */
    public static function migrate_cron_hooks(): void {
        $old_hooks = [
            'affiliate_hub_warm_cache',
            'affiliate_hub_cdn_optimization',
            'affiliate_hub_cleanup_old_data',
            'affiliate_hub_database_optimization',
            'affiliate_hub_database_cleanup',
            'affiliate_hub_maxmind_update',
            'affiliate_hub_geo_cleanup',
            'affiliate_hub_performance_cleanup',
            'affiliate_hub_health_check',
            'affiliate_hub_update_geoip',
            'affiliate_hub_deferred_operations',
            'affiliate_hub_linkscanner_process',
            'affiliate_hub_verify_data_sync',
            'affiliate_hub_enrich_geo',
            'affiliate_hub_async_replication',
        ];
        foreach ( $old_hooks as $hook ) {
            wp_clear_scheduled_hook( $hook );
        }
    }
}
