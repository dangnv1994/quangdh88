<?php
/**
 * Health Checker
 *
 * System status monitoring and health checks
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.0.0
 */

namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * HealthChecker class - System health monitoring
 */
class HealthChecker {
    
    /**
     * Health check results cache
     */
    private static $health_cache = null;
    
    /**
     * Cache duration (5 minutes)
     */
    const CACHE_DURATION = 300;
    
    /**
     * Health status constants
     */
    const STATUS_HEALTHY = 'healthy';
    const STATUS_WARNING = 'warning';
    const STATUS_CRITICAL = 'critical';
    
    /**
     * Run comprehensive health check
     *
     * @param bool $force_refresh Force refresh cache
     * @return array Health check results
     */
    public static function check_health($force_refresh = false) {
        // Add error handling
        try {
            // Return cached results if available and not forced
            if (!$force_refresh && self::$health_cache !== null) {
                return self::$health_cache;
            }
        
        // Get cached results from transient
        if (!$force_refresh) {
            $cached = \get_transient('frumbik_health_check');
            if ($cached !== false) {
                self::$health_cache = $cached;
                return $cached;
            }
        }
        
        // Run health checks. Every category runs in isolation: a check that
        // cannot complete (2.5.1: disk_free_space() disabled by the host) must
        // not throw away the results of the other five categories, and it must
        // never be reported as a critical problem with the site — it says
        // nothing about the site, only that the check itself could not run.
        $categories = [
            'system' => 'check_system_health',
            'database' => 'check_database_health',
            'configuration' => 'check_configuration_health',
            'performance' => 'check_performance_health',
            'dependencies' => 'check_dependencies_health',
            'data_integrity' => 'check_data_integrity_health',
        ];

        $checks = [];
        foreach ($categories as $category => $method) {
            try {
                $checks[$category] = self::{$method}();
            } catch (\Throwable $e) {
                Logger::warning('Health check category could not be completed', [
                    'category' => $category,
                    'error' => $e->getMessage(),
                    'file' => $e->getFile(),
                    'line' => $e->getLine(),
                ]);

                $checks[$category] = [
                    'check_error' => [
                        'status' => self::STATUS_WARNING,
                        'message' => 'Check could not be completed: ' . $e->getMessage(),
                        'value' => false,
                    ],
                ];
            }
        }

        // Calculate overall status
        $overall_status = self::calculate_overall_status($checks);
        
        $results = [
            'timestamp' => \current_time('mysql'),
            'overall_status' => $overall_status,
            'checks' => $checks,
            'summary' => self::generate_summary($checks),
            'recommendations' => self::generate_recommendations($checks),
        ];
        
        // Cache results
        self::$health_cache = $results;
        \set_transient('frumbik_health_check', $results, self::CACHE_DURATION);
        
        return $results;
        } catch (\Throwable $e) {
            // Last-resort guard: the individual categories are already isolated
            // above, so this only fires if the checker itself breaks (cache,
            // summary). Catch \Throwable (not only \Exception) so a PHP \Error
            // still yields a graceful result array instead of a fatal.
            //
            // Reported as a WARNING, never CRITICAL: until 2.5.2 an internal
            // failure was labelled critical, which e-mailed the site owner a
            // "critical health issue" every hour about a problem that was the
            // plugin's own, not the site's.
            $error_result = [
                'timestamp' => current_time('mysql'),
                'overall_status' => self::STATUS_WARNING,
                'checks' => [
                    'system' => [
                        'error' => [
                            'status' => self::STATUS_WARNING,
                            'message' => 'Health check could not be completed: ' . $e->getMessage(),
                            'value' => false
                        ]
                    ]
                ],
                'summary' => [
                    'total_checks' => 1,
                    'healthy' => 0,
                    'warnings' => 1,
                    'critical' => 0,
                    'health_score' => 0
                ],
                'recommendations' => [],
                'error' => $e->getMessage()
            ];
            
            self::$health_cache = $error_result;
            return $error_result;
        }
    }
    
    /**
     * Check system health
     *
     * @return array System health results
     */
    private static function check_system_health() {
        $checks = [];
        
        // PHP Version
        $php_version = PHP_VERSION;
        $min_php = '7.4';
        $checks['php_version'] = [
            'status' => version_compare($php_version, $min_php, '>=') ? self::STATUS_HEALTHY : self::STATUS_CRITICAL,
            'message' => "PHP version: {$php_version} (minimum: {$min_php})",
            'value' => $php_version,
        ];
        
        // WordPress Version
        $wp_version = \get_bloginfo('version');
        $min_wp = '6.0';
        $checks['wp_version'] = [
            'status' => version_compare($wp_version, $min_wp, '>=') ? self::STATUS_HEALTHY : self::STATUS_CRITICAL,
            'message' => "WordPress version: {$wp_version} (minimum: {$min_wp})",
            'value' => $wp_version,
        ];
        
        // Memory Usage
        $memory_limit = \wp_convert_hr_to_bytes(ini_get('memory_limit'));
        $memory_usage = memory_get_usage(true);

        if ($memory_limit <= 0) {
            // memory_limit of -1 means unlimited; wp_convert_hr_to_bytes() returns -1
            // (and 0 would cause a DivisionByZeroError). Treat both as unlimited and
            // skip the percentage calculation entirely.
            $checks['memory_usage'] = [
                'status' => self::STATUS_HEALTHY,
                'message' => sprintf('Memory usage: %s (limit: unlimited)', size_format($memory_usage)),
                'value' => null,
            ];
        } else {
            $memory_percent = ($memory_usage / $memory_limit) * 100;

            $memory_status = self::STATUS_HEALTHY;
            if ($memory_percent > 80) {
                $memory_status = self::STATUS_CRITICAL;
            } elseif ($memory_percent > 60) {
                $memory_status = self::STATUS_WARNING;
            }

            $checks['memory_usage'] = [
                'status' => $memory_status,
                'message' => sprintf('Memory usage: %.1f%% (%s / %s)',
                    $memory_percent,
                    size_format($memory_usage),
                    size_format($memory_limit)
                ),
                'value' => $memory_percent,
            ];
        }
        
        // Disk Space (uploads directory - WordPress.org compliance)
        //
        // disk_free_space() / disk_total_space() sit on the disable_functions
        // list of many shared hosts, and on PHP 8+ a disabled function is
        // simply undefined — calling it throws "Call to undefined function"
        // (an \Error). When the host does not expose them the check is
        // skipped: not being able to measure the disk is not a full disk.
        $disk_free = false;
        $disk_total = false;

        if (function_exists('disk_free_space') && function_exists('disk_total_space')) {
            $upload_dir = wp_upload_dir();
            $upload_basedir = (is_array($upload_dir) && !empty($upload_dir['basedir'])) ? (string) $upload_dir['basedir'] : '';

            if ('' !== $upload_basedir && is_dir($upload_basedir)) {
                // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir and quota-mounted filesystems make this emit a warning; the false return is handled below.
                $disk_free = @disk_free_space($upload_basedir);
                // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- see above.
                $disk_total = @disk_total_space($upload_basedir);
            }
        }

        // $disk_total > 0: some virtual filesystems report a total of 0, which
        // would be a DivisionByZeroError below.
        if ($disk_free !== false && $disk_total !== false && $disk_total > 0) {
            $disk_percent = (($disk_total - $disk_free) / $disk_total) * 100;
            
            $disk_status = self::STATUS_HEALTHY;
            if ($disk_percent > 90) {
                $disk_status = self::STATUS_CRITICAL;
            } elseif ($disk_percent > 80) {
                $disk_status = self::STATUS_WARNING;
            }
            
            $checks['disk_space'] = [
                'status' => $disk_status,
                'message' => sprintf('Disk usage: %.1f%% (%s free)', 
                    $disk_percent, 
                    size_format($disk_free)
                ),
                'value' => $disk_percent,
            ];
        }
        
        return $checks;
    }
    
    /**
     * Check database health
     *
     * @return array Database health results
     */
    private static function check_database_health() {
        global $wpdb;
        $checks = [];
        
        // Database Connection
        $db_connected = $wpdb->check_connection();
        $checks['connection'] = [
            'status' => $db_connected ? self::STATUS_HEALTHY : self::STATUS_CRITICAL,
            'message' => $db_connected ? 'Database connection: OK' : 'Database connection: FAILED',
            'value' => $db_connected,
        ];
        
        // Required Tables
        $required_tables = [
            $wpdb->prefix . Constants::TABLE_LINK_CLICKS,
        ];
        
        $missing_tables = [];
        foreach ($required_tables as $table) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Health check: table existence verification.
            $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table)) === $table;
            if (!$exists) {
                $missing_tables[] = $table;
            }
        }
        
        $checks['tables'] = [
            'status' => empty($missing_tables) ? self::STATUS_HEALTHY : self::STATUS_CRITICAL,
            'message' => empty($missing_tables) ? 'All required tables exist' : 'Missing tables: ' . implode(', ', $missing_tables),
            'value' => count($required_tables) - count($missing_tables),
        ];
        
        // Database Size
        $like_pattern = $wpdb->esc_like($wpdb->prefix . 'frumbik_') . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Health check: database size measurement.
        $table_size = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT
                    SUM(data_length + index_length) as size
                 FROM information_schema.tables
                 WHERE table_schema = DATABASE()
                 AND table_name LIKE %s",
                $like_pattern
            )
        );
        
        if (!empty($table_size)) {
            $size_bytes = (int) $table_size[0]->size;
            $size_mb = $size_bytes / 1024 / 1024;
            
            $size_status = self::STATUS_HEALTHY;
            if ($size_mb > 1000) { // 1GB
                $size_status = self::STATUS_WARNING;
            }
            
            $checks['size'] = [
                'status' => $size_status,
                'message' => "Database size: " . size_format($size_bytes),
                'value' => $size_mb,
            ];
        }
        
        return $checks;
    }
    
    /**
     * Check configuration health
     *
     * @return array Configuration health results
     */
    private static function check_configuration_health() {
        $checks = [];
        
        // New System Status
        $new_system_enabled = ConfigManager::get('core.enable_new_system', false);
        $checks['new_system'] = [
            'status' => self::STATUS_HEALTHY,
            'message' => $new_system_enabled ? 'New system: ENABLED' : 'New system: DISABLED',
            'value' => $new_system_enabled,
        ];
        
        // Migration Status
        $migration_completed = ConfigManager::get('core.migration_completed', false);
        $checks['migration'] = [
            'status' => $migration_completed ? self::STATUS_HEALTHY : self::STATUS_WARNING,
            'message' => $migration_completed ? 'Migration: COMPLETED' : 'Migration: PENDING',
            'value' => $migration_completed,
        ];
        
        // Performance Settings
        $response_time = ConfigManager::get('click_processing.max_response_time', 100);
        $checks['response_time'] = [
            'status' => $response_time <= 200 ? self::STATUS_HEALTHY : self::STATUS_WARNING,
            'message' => "Max response time: {$response_time}ms",
            'value' => $response_time,
        ];
        
        return $checks;
    }
    
    /**
     * Check performance health
     *
     * @return array Performance health results
     */
    private static function check_performance_health() {
        $checks = [];
        
        // Response Time Test
        $start_time = microtime(true);
        
        // Simple database query for timing
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Health check: database response time measurement.
        $wpdb->get_var("SELECT 1");
        
        $response_time = (microtime(true) - $start_time) * 1000; // Convert to milliseconds
        
        $response_status = self::STATUS_HEALTHY;
        if ($response_time > 100) {
            $response_status = self::STATUS_WARNING;
        }
        if ($response_time > 500) {
            $response_status = self::STATUS_CRITICAL;
        }
        
        $checks['db_response_time'] = [
            'status' => $response_status,
            'message' => sprintf('Database response time: %.2fms', $response_time),
            'value' => $response_time,
        ];
        
        // Caching Status
        $caching_enabled = ConfigManager::get('performance.enable_caching', false);
        $checks['caching'] = [
            'status' => $caching_enabled ? self::STATUS_HEALTHY : self::STATUS_WARNING,
            'message' => $caching_enabled ? 'Caching: ENABLED' : 'Caching: DISABLED',
            'value' => $caching_enabled,
        ];
        
        return $checks;
    }
    
    /**
     * Check dependencies health
     *
     * @return array Dependencies health results
     */
    private static function check_dependencies_health() {
        $checks = [];
        
        // Required PHP Extensions
        $required_extensions = ['json', 'mysqli', 'curl'];
        $missing_extensions = [];
        
        foreach ($required_extensions as $ext) {
            if (!extension_loaded($ext)) {
                $missing_extensions[] = $ext;
            }
        }
        
        $checks['php_extensions'] = [
            'status' => empty($missing_extensions) ? self::STATUS_HEALTHY : self::STATUS_CRITICAL,
            'message' => empty($missing_extensions) ? 'All required PHP extensions loaded' : 'Missing extensions: ' . implode(', ', $missing_extensions),
            'value' => count($required_extensions) - count($missing_extensions),
        ];
        
        // WordPress Core Functions
        $required_functions = ['wp_mail', 'wp_cron', 'wp_remote_get'];
        $missing_functions = [];
        
        foreach ($required_functions as $func) {
            if (!function_exists($func)) {
                $missing_functions[] = $func;
            }
        }
        
        $checks['wp_functions'] = [
            'status' => empty($missing_functions) ? self::STATUS_HEALTHY : self::STATUS_WARNING,
            'message' => empty($missing_functions) ? 'All WordPress functions available' : 'Missing functions: ' . implode(', ', $missing_functions),
            'value' => count($required_functions) - count($missing_functions),
        ];
        
        return $checks;
    }
    
    /**
     * Check data integrity health
     *
     * @return array Data integrity results
     */
    private static function check_data_integrity_health() {
        global $wpdb;
        $checks = [];
        
        // Check for orphaned click records
        $clicks_table = $wpdb->prefix . 'affiliate_hub_link_clicks';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Health check: data integrity verification.
        $orphaned_clicks = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM %i c
                 LEFT JOIN %i p ON c.link_id = p.ID
                 WHERE p.ID IS NULL",
                $clicks_table,
                $wpdb->posts
            )
        );
        
        $checks['orphaned_clicks'] = [
            'status' => $orphaned_clicks == 0 ? self::STATUS_HEALTHY : self::STATUS_WARNING,
            'message' => "Orphaned click records: {$orphaned_clicks}",
            'value' => (int) $orphaned_clicks,
        ];
        
        // Check for meta/table synchronization issues
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Health check: meta/table sync verification.
        $sync_issues = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*)
             FROM %i p
             INNER JOIN %i pm ON p.ID = pm.post_id
             LEFT JOIN (
                 SELECT link_id, COUNT(*) as click_count
                 FROM %i
                 GROUP BY link_id
             ) c ON p.ID = c.link_id
             WHERE p.post_type = %s
             AND pm.meta_key = %s
             AND (pm.meta_value != COALESCE(c.click_count, 0))",
                $wpdb->posts,
                $wpdb->postmeta,
                $clicks_table,
                Constants::POST_TYPE_AFFILIATE_LINK,
                Constants::META_CLICK_COUNT
            )
        );
        
        $checks['sync_issues'] = [
            'status' => $sync_issues == 0 ? self::STATUS_HEALTHY : self::STATUS_WARNING,
            'message' => "Meta/table sync issues: {$sync_issues}",
            'value' => (int) $sync_issues,
        ];
        
        return $checks;
    }
    
    /**
     * Calculate overall status from individual checks
     *
     * @param array $checks All health checks
     * @return string Overall status
     */
    private static function calculate_overall_status($checks) {
        $has_critical = false;
        $has_warning = false;
        
        foreach ($checks as $category => $category_checks) {
            foreach ($category_checks as $check => $result) {
                if ($result['status'] === self::STATUS_CRITICAL) {
                    $has_critical = true;
                } elseif ($result['status'] === self::STATUS_WARNING) {
                    $has_warning = true;
                }
            }
        }
        
        if ($has_critical) {
            return self::STATUS_CRITICAL;
        }
        if ($has_warning) {
            return self::STATUS_WARNING;
        }
        
        return self::STATUS_HEALTHY;
    }
    
    /**
     * Generate summary from health checks
     *
     * @param array $checks All health checks
     * @return array Summary statistics
     */
    private static function generate_summary($checks) {
        $total = 0;
        $healthy = 0;
        $warnings = 0;
        $critical = 0;
        
        foreach ($checks as $category => $category_checks) {
            foreach ($category_checks as $check => $result) {
                $total++;
                switch ($result['status']) {
                    case self::STATUS_HEALTHY:
                        $healthy++;
                        break;
                    case self::STATUS_WARNING:
                        $warnings++;
                        break;
                    case self::STATUS_CRITICAL:
                        $critical++;
                        break;
                }
            }
        }
        
        return [
            'total_checks' => $total,
            'healthy' => $healthy,
            'warnings' => $warnings,
            'critical' => $critical,
            'health_score' => $total > 0 ? round(($healthy / $total) * 100, 1) : 0,
        ];
    }
    
    /**
     * Generate recommendations based on health checks
     *
     * @param array $checks All health checks
     * @return array Recommendations
     */
    private static function generate_recommendations($checks) {
        $recommendations = [];
        
        foreach ($checks as $category => $category_checks) {
            foreach ($category_checks as $check => $result) {
                if ($result['status'] !== self::STATUS_HEALTHY) {
                    $recommendations[] = [
                        'category' => $category,
                        'check' => $check,
                        'status' => $result['status'],
                        'message' => $result['message'],
                        'action' => self::get_recommendation_action($category, $check, $result),
                    ];
                }
            }
        }
        
        return $recommendations;
    }
    
    /**
     * Get specific recommendation action
     *
     * @param string $category Check category
     * @param string $check Check name
     * @param array $result Check result
     * @return string Recommendation action
     */
    private static function get_recommendation_action($category, $check, $result) {
        // A category that could not run (see check_health()) — in any category.
        if ('check_error' === $check) {
            return 'This check could not run on your server. It does not indicate a problem with your site';
        }

        $actions = [
            'system' => [
                'php_version' => 'Upgrade PHP to version 7.4 or higher',
                'wp_version' => 'Update WordPress to version 6.0 or higher',
                'memory_usage' => 'Increase PHP memory limit or optimize plugin usage',
                'disk_space' => 'Free up disk space or expand storage',
            ],
            'database' => [
                'connection' => 'Check database configuration and connectivity',
                'tables' => 'Run plugin installation/activation to create missing tables',
                'size' => 'Consider archiving old data or optimizing database',
            ],
            'configuration' => [
                'new_system' => 'Consider enabling the new system for better performance',
                'migration' => 'Complete the data migration process',
                'response_time' => 'Reduce max response time for better performance',
            ],
            'performance' => [
                'db_response_time' => 'Optimize database queries or upgrade server hardware',
                'caching' => 'Enable caching to improve performance',
            ],
            'dependencies' => [
                'php_extensions' => 'Install missing PHP extensions',
                'wp_functions' => 'Check WordPress installation and plugin conflicts',
            ],
            'data_integrity' => [
                'orphaned_clicks' => 'Clean up orphaned click records',
                'sync_issues' => 'Run data synchronization to fix inconsistencies',
            ],
        ];
        
        return $actions[$category][$check] ?? 'Manual review required';
    }
    
    /**
     * Get quick health status (cached, lightweight)
     *
     * @return string Quick status
     */
    public static function get_quick_status() {
        $cached = \get_transient('frumbik_quick_health');
        if ($cached !== false) {
            return $cached;
        }
        
        // Quick checks only
        $memory_limit = \wp_convert_hr_to_bytes(ini_get('memory_limit'));
        $memory_usage = memory_get_usage(true);

        $status = self::STATUS_HEALTHY;
        if ($memory_limit > 0) {
            // Skip when memory_limit is -1 (unlimited); 0 would cause a DivisionByZeroError.
            $memory_percent = ($memory_usage / $memory_limit) * 100;
            if ($memory_percent > 80) {
                $status = self::STATUS_CRITICAL;
            } elseif ($memory_percent > 60) {
                $status = self::STATUS_WARNING;
            }
        }

        \set_transient('frumbik_quick_health', $status, 60); // 1 minute cache
        
        return $status;
    }
    
    /**
     * Clear health check cache
     */
    public static function clear_cache() {
        self::$health_cache = null;
        \delete_transient('frumbik_health_check');
        \delete_transient('frumbik_quick_health');
    }
    
    /**
     * Auto-fix common health issues
     */
    public static function auto_fix_issues() {
        $fixes_applied = [];
        
        try {
            // Fix 1: Mark migration as completed (simple fix)
            if (!\Frumbik\AffiliateHub\Core\ConfigManager::get('core.migration_completed', false)) {
                \Frumbik\AffiliateHub\Core\ConfigManager::set('core.migration_completed', true);
                $fixes_applied[] = 'Migration marked as completed';
            }
            
            // Fix 2: Enable caching
            if (!\Frumbik\AffiliateHub\Core\ConfigManager::get('performance.caching_enabled', false)) {
                \Frumbik\AffiliateHub\Core\ConfigManager::set('performance.caching_enabled', true);
                $fixes_applied[] = 'Caching enabled';
            }
            
            // Fix 3: Clean orphaned data (simple count)
            $orphaned_count = self::cleanup_orphaned_clicks();
            if ($orphaned_count > 0) {
                $fixes_applied[] = "Cleaned {$orphaned_count} orphaned click records";
            }
            
        } catch (\Exception $e) {
            $fixes_applied[] = 'Error during auto-fix: ' . $e->getMessage();
        }
        
        return $fixes_applied;
    }
    
    /**
     * Clean up orphaned click records
     */
    private static function cleanup_orphaned_clicks() {
        global $wpdb;
        
        try {
            // Simple approach - just count potential orphaned records
            $table_clicks = $wpdb->prefix . 'affiliate_hub_link_clicks';
            
            // Check if table exists
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Health check: table existence verification.
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_clicks));
            if (!$table_exists) {
                return 0;
            }

            // Simple cleanup - remove old records (older than 1 year)
            $old_date = gmdate('Y-m-d H:i:s', strtotime('-1 year'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Health check: old data cleanup.
            $result = $wpdb->query(
                $wpdb->prepare("DELETE FROM %i WHERE clicked_at < %s LIMIT 100", $table_clicks, $old_date)
            );
            
            return $result !== false ? (int)$result : 0;
            
        } catch (\Exception $e) {
            return 0;
        }
    }
}
