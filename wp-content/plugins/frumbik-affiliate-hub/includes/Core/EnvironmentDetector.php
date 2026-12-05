<?php
namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Environment Detector
 * 
 * Detects current environment (development, staging, production)
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.0.0
 */

/**
 * EnvironmentDetector class - Smart environment detection
 */
class EnvironmentDetector {
    
    /**
     * Environment cache
     */
    private static $environment_cache = null;
    
    /**
     * Development domain patterns
     */
    private static $dev_patterns = [
        'localhost',
        '127.0.0.1',
        '::1',
        '.local',
        '.dev',
        '.test',
        'staging.',
        'dev.',
        'development.',
    ];
    
    /**
     * Get current environment
     *
     * @return string Environment: 'development', 'staging', or 'production'
     */
    public static function get_environment() {
        if (self::$environment_cache === null) {
            self::$environment_cache = self::detect_environment();
        }
        
        return self::$environment_cache;
    }
    
    /**
     * Detect environment using multiple methods
     *
     * @return string Detected environment
     */
    private static function detect_environment() {
        // Method 1: Custom constant (highest priority)
        if (defined('FRUMBIK_ENV')) {
            $env = strtolower(constant('FRUMBIK_ENV'));
            if (in_array($env, ['development', 'staging', 'production'], true)) {
                return $env;
            }
        }
        
        // Method 2: WordPress debug mode
        if (defined('WP_DEBUG') && constant('WP_DEBUG')) {
            return 'development';
        }
        
        // Method 3: Domain pattern analysis
        $domain_env = self::detect_by_domain();
        if ($domain_env !== 'production') {
            return $domain_env;
        }
        
        // Method 4: Server environment variables
        $server_env = self::detect_by_server();
        if ($server_env !== 'production') {
            return $server_env;
        }
        
        // Method 5: WordPress environment type (WordPress 5.5+)
        if (function_exists('wp_get_environment_type')) {
            $wp_env = \wp_get_environment_type();
            if ($wp_env === 'local' || $wp_env === 'development') {
                return 'development';
            }
            if ($wp_env === 'staging') {
                return 'staging';
            }
        }
        
        // Default to production for safety
        return 'production';
    }
    
    /**
     * Detect environment by domain patterns
     *
     * @return string Environment based on domain
     */
    private static function detect_by_domain() {
        if (!isset($_SERVER['HTTP_HOST'])) {
            return 'production';
        }
        
        $host = strtolower(\sanitize_text_field(\wp_unslash($_SERVER['HTTP_HOST'])));
        
        // Check for development patterns
        foreach (self::$dev_patterns as $pattern) {
            if (strpos($host, $pattern) !== false) {
                // Special case for staging
                if (strpos($host, 'staging') !== false) {
                    return 'staging';
                }
                return 'development';
            }
        }
        
        return 'production';
    }
    
    /**
     * Detect environment by server variables
     *
     * @return string Environment based on server
     */
    private static function detect_by_server() {
        // Check common environment variables
        $env_vars = [
            'APP_ENV',
            'ENVIRONMENT',
            'NODE_ENV',
            'RACK_ENV',
            'RAILS_ENV',
        ];
        
        foreach ($env_vars as $var) {
            if (isset($_SERVER[$var])) {
                $value = strtolower(\sanitize_text_field(\wp_unslash($_SERVER[$var])));
                if (in_array($value, ['dev', 'development', 'local'], true)) {
                    return 'development';
                }
                if (in_array($value, ['staging', 'stage'], true)) {
                    return 'staging';
                }
                if (in_array($value, ['prod', 'production'], true)) {
                    return 'production';
                }
            }
        }
        
        // Check for development server indicators
        if (isset($_SERVER['SERVER_NAME'])) {
            $server_name = strtolower(\sanitize_text_field(\wp_unslash($_SERVER['SERVER_NAME'])));
            if (in_array($server_name, ['localhost', '127.0.0.1'], true)) {
                return 'development';
            }
        }
        
        return 'production';
    }
    
    /**
     * Check if current environment is development
     *
     * @return bool
     */
    public static function is_development() {
        return self::get_environment() === 'development';
    }
    
    /**
     * Check if current environment is staging
     *
     * @return bool
     */
    public static function is_staging() {
        return self::get_environment() === 'staging';
    }
    
    /**
     * Check if current environment is production
     *
     * @return bool
     */
    public static function is_production() {
        return self::get_environment() === 'production';
    }
    
    /**
     * Force set environment (for testing)
     *
     * @param string $environment Environment to set
     * @return bool Success status
     */
    public static function force_environment($environment) {
        if (!in_array($environment, ['development', 'staging', 'production'], true)) {
            return false;
        }
        
        self::$environment_cache = $environment;
        return true;
    }
    
    /**
     * Clear environment cache
     */
    public static function clear_cache() {
        self::$environment_cache = null;
    }
    
    /**
     * Get environment detection details for debugging
     *
     * @return array Detection details
     */
    public static function get_detection_details() {
        return [
            'detected_environment' => self::get_environment(),
            'detection_methods' => [
                'custom_constant' => defined('FRUMBIK_ENV') ? constant('FRUMBIK_ENV') : null,
                'wp_debug' => defined('WP_DEBUG') ? constant('WP_DEBUG') : false,
                'domain_detection' => self::detect_by_domain(),
                'server_detection' => self::detect_by_server(),
                'wp_environment_type' => function_exists('wp_get_environment_type') ? \wp_get_environment_type() : null,
            ],
            'server_info' => [
                'http_host' => isset($_SERVER['HTTP_HOST']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_HOST'])) : null,
                'server_name' => isset($_SERVER['SERVER_NAME']) ? \sanitize_text_field(\wp_unslash($_SERVER['SERVER_NAME'])) : null,
                'server_addr' => isset($_SERVER['SERVER_ADDR']) ? \sanitize_text_field(\wp_unslash($_SERVER['SERVER_ADDR'])) : null,
            ],
            'environment_variables' => array_filter([
                'APP_ENV' => isset($_SERVER['APP_ENV']) ? \sanitize_text_field(\wp_unslash($_SERVER['APP_ENV'])) : null,
                'ENVIRONMENT' => isset($_SERVER['ENVIRONMENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['ENVIRONMENT'])) : null,
                'NODE_ENV' => isset($_SERVER['NODE_ENV']) ? \sanitize_text_field(\wp_unslash($_SERVER['NODE_ENV'])) : null,
            ]),
        ];
    }
    
    /**
     * Get environment-specific configuration defaults
     *
     * @return array Environment defaults
     */
    public static function get_environment_defaults() {
        $environment = self::get_environment();
        
        $defaults = [
            'development' => [
                'debug_level' => 'debug',
                'enable_caching' => false,
                'enable_metrics' => true,
                'admin_email_alerts' => false,
                'max_response_time' => 1000, // More relaxed for development
                'enable_profiling' => true,
            ],
            'staging' => [
                'debug_level' => 'info',
                'enable_caching' => true,
                'enable_metrics' => true,
                'admin_email_alerts' => false,
                'max_response_time' => 200,
                'enable_profiling' => false,
            ],
            'production' => [
                'debug_level' => 'error',
                'enable_caching' => true,
                'enable_metrics' => true,
                'admin_email_alerts' => true,
                'max_response_time' => 100,
                'enable_profiling' => false,
            ],
        ];
        
        return $defaults[$environment] ?? $defaults['production'];
    }
}
