<?php
/**
 * Configuration Manager
 *
 * Centralized configuration management with environment-specific settings
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.0.0
 */

namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;

/**
 * ConfigManager class - Enterprise configuration management
 */
class ConfigManager {
    
    /**
     * Configuration cache
     */
    private static $config_cache = null;
    
    /**
     * Default configuration
     */
    private static $default_config = [
        'core' => [
            'enable_new_system' => true,
            'migration_completed' => false, // Will be set dynamically
            'plugin_version' => '1.0.0'
        ],
        'performance' => [
            'enable_caching' => true, // Enable by default for better health score
            'cache_duration' => 3600,
            'max_response_time' => 200,
            'optimize_queries' => true
        ],
        'click_processing' => [
            'max_response_time' => 100,
            'batch_size' => 50,
            'enable_async' => true
        ],
        'health' => [
            'monitoring_enabled' => true,
            'check_interval' => 300,
            'alert_threshold' => 70
        ],
        'database' => [
            'auto_cleanup' => true,
            'cleanup_interval' => 86400, // Daily
            'max_orphaned_records' => 10
        ]
    ];
    
    /**
     * Get configuration value
     *
     * @param string $key Configuration key using dot notation (e.g., 'core.version')
     * @param mixed $default Default value if key doesn't exist
     * @return mixed Configuration value
     */
    public static function get($key, $default = null) {
        $config = self::get_config();
        
        $keys = explode('.', $key);
        $value = $config;
        
        foreach ($keys as $k) {
            if (!is_array($value) || !isset($value[$k])) {
                return $default;
            }
            $value = $value[$k];
        }
        
        return $value;
    }
    
    /**
     * Set configuration value
     *
     * @param string $key Configuration key using dot notation
     * @param mixed $value Configuration value
     * @return bool Success status
     */
    public static function set($key, $value) {
        $config = self::get_config();
        
        $keys = explode('.', $key);
        $current = &$config;
        
        for ($i = 0; $i < count($keys) - 1; $i++) {
            $k = $keys[$i];
            if (!isset($current[$k]) || !is_array($current[$k])) {
                $current[$k] = [];
            }
            $current = &$current[$k];
        }
        
        $current[end($keys)] = $value;
        
        return self::save_config($config);
    }
    
    /**
     * Get full configuration array
     *
     * @return array Complete configuration
     */
    public static function get_config() {
        if (self::$config_cache === null) {
            self::load_config();
        }
        
        return self::$config_cache;
    }
    
    /**
     * Load configuration from WordPress options
     */
    private static function load_config() {
        $saved_config = \get_option('frumbik_config_v2', []);
        
        // Merge with defaults, giving priority to saved config
        self::$config_cache = array_replace_recursive(
            self::$default_config,
            $saved_config
        );
        
        // Set dynamic values that require WordPress functions
        if (!isset(self::$config_cache['core']['migration_completed'])) {
            self::$config_cache['core']['migration_completed'] = \get_option('frumbik_migration_completed', false);
        }
        
        if (!isset(self::$config_cache['core']['plugin_version']) && defined('FRUMBIK_VERSION')) {
            self::$config_cache['core']['plugin_version'] = FRUMBIK_VERSION;
        }
        
        // Apply environment-specific overrides
        self::apply_environment_overrides();
    }
    
    /**
     * Save configuration to WordPress options
     *
     * @param array $config Configuration to save
     * @return bool Success status
     */
    private static function save_config($config) {
        self::$config_cache = $config;
        
        // Only save non-default values to keep options table clean
        $config_to_save = self::get_non_default_values($config);
        
        return \update_option('frumbik_config_v2', $config_to_save, false);
    }
    
    /**
     * Apply environment-specific configuration overrides
     */
    private static function apply_environment_overrides() {
        $environment = EnvironmentDetector::get_environment();
        
        switch ($environment) {
            case 'development':
                self::$config_cache['environment']['debug_level'] = 'debug';
                self::$config_cache['monitoring']['enable_metrics'] = true;
                self::$config_cache['monitoring']['admin_email_alerts'] = false;
                self::$config_cache['performance']['enable_caching'] = false;
                break;
                
            case 'staging':
                self::$config_cache['environment']['debug_level'] = 'info';
                self::$config_cache['monitoring']['enable_metrics'] = true;
                self::$config_cache['monitoring']['admin_email_alerts'] = false;
                break;
                
            case 'production':
                self::$config_cache['environment']['debug_level'] = 'error';
                self::$config_cache['monitoring']['admin_email_alerts'] = true;
                self::$config_cache['performance']['enable_caching'] = true;
                break;
        }
    }
    
    /**
     * Get only non-default configuration values
     *
     * @param array $config Current configuration
     * @return array Non-default values only
     */
    private static function get_non_default_values($config) {
        $result = [];
        
        foreach ($config as $section => $values) {
            if (is_array($values)) {
                $section_diff = [];
                foreach ($values as $key => $value) {
                    if (!isset(self::$default_config[$section][$key]) || 
                        self::$default_config[$section][$key] !== $value) {
                        $section_diff[$key] = $value;
                    }
                }
                if (!empty($section_diff)) {
                    $result[$section] = $section_diff;
                }
            } else {
                if (!isset(self::$default_config[$section]) || 
                    self::$default_config[$section] !== $values) {
                    $result[$section] = $values;
                }
            }
        }
        
        return $result;
    }
    
    /**
     * Reset configuration to defaults
     *
     * @param string|null $section Optional section to reset (null for all)
     * @return bool Success status
     */
    public static function reset($section = null) {
        if ($section === null) {
            // Reset entire configuration
            self::$config_cache = self::$default_config;
            return \update_option('frumbik_config_v2', [], false);
        }
        
        // Reset specific section
        if (isset(self::$default_config[$section])) {
            $config = self::get_config();
            $config[$section] = self::$default_config[$section];
            return self::save_config($config);
        }
        
        return false;
    }
    
    /**
     * Check if new system is enabled
     *
     * @return bool
     */
    public static function is_new_system_enabled() {
        return (bool) self::get('core.enable_new_system', false);
    }
    
    /**
     * Check if migration is completed
     *
     * @return bool
     */
    public static function is_migration_completed() {
        return (bool) self::get('core.migration_completed', false);
    }
    
    /**
     * Get environment-aware configuration
     *
     * @param string $key Configuration key
     * @param mixed $default Default value
     * @return mixed Environment-specific value
     */
    public static function get_env($key, $default = null) {
        $environment = EnvironmentDetector::get_environment();
        $env_key = $environment . '.' . $key;
        
        // Try environment-specific key first
        $value = self::get($env_key, null);
        if ($value !== null) {
            return $value;
        }
        
        // Fall back to general key
        return self::get($key, $default);
    }
    
    /**
     * Export configuration for debugging
     *
     * @param bool $include_sensitive Include sensitive data
     * @return array Configuration export
     */
    public static function export($include_sensitive = false) {
        $config = self::get_config();
        
        if (!$include_sensitive) {
            // Remove sensitive information
            unset($config['monitoring']['webhook_url']);
            unset($config['security']['ip_whitelist']);
        }
        
        return [
            'config' => $config,
            'environment' => EnvironmentDetector::get_environment(),
            'wp_debug' => defined('WP_DEBUG') && constant('WP_DEBUG'),
            'plugin_version' => defined('FRUMBIK_VERSION') ? constant('FRUMBIK_VERSION') : 'unknown',
            'php_version' => PHP_VERSION,
            'wp_version' => \get_bloginfo('version'),
            'exported_at' => \current_time('mysql'),
        ];
    }
}
