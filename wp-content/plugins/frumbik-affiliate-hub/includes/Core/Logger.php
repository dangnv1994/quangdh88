<?php
namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Structured Logger
 * 
 * Enterprise-grade logging system with multiple levels and outputs
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.0.0
 */

/**
 * Logger class - PSR-3 compatible structured logging
 */
class Logger {
    
    /**
     * Log levels
     */
    const EMERGENCY = 0;
    const ALERT     = 1;
    const CRITICAL  = 2;
    const ERROR     = 3;
    const WARNING   = 4;
    const NOTICE    = 5;
    const INFO      = 6;
    const DEBUG     = 7;
    
    /**
     * Log level names
     */
    private static $level_names = [
        self::EMERGENCY => 'EMERGENCY',
        self::ALERT     => 'ALERT',
        self::CRITICAL  => 'CRITICAL',
        self::ERROR     => 'ERROR',
        self::WARNING   => 'WARNING',
        self::NOTICE    => 'NOTICE',
        self::INFO      => 'INFO',
        self::DEBUG     => 'DEBUG',
    ];
    
    /**
     * Log handlers
     */
    private static $handlers = [];

    /**
     * Minimum log level
     */
    private static $min_level = null;

    /**
     * Cached WP_Filesystem instance for performance
     * @var \WP_Filesystem_Base|null
     */
    private static $filesystem = null;
    
    /**
     * Initialize logger
     */
    public static function init() {
        if (empty(self::$handlers)) {
            self::add_default_handlers();
        }
        
        if (self::$min_level === null) {
            self::set_min_level_from_config();
        }
    }
    
    /**
     * Add default log handlers
     */
    private static function add_default_handlers() {
        $environment = EnvironmentDetector::get_environment();
        
        // Always add error_log handler
        self::add_handler('error_log', [__CLASS__, 'handle_error_log']);
        
        // Add file handler in development
        if ($environment === 'development') {
            self::add_handler('file', [__CLASS__, 'handle_file']);
        }
        
        // Add admin notices in development/staging
        if (in_array($environment, ['development', 'staging'], true)) {
            self::add_handler('admin_notice', [__CLASS__, 'handle_admin_notice']);
        }
        
        // Add email handler for critical errors in production
        if ($environment === 'production') {
            self::add_handler('email', [__CLASS__, 'handle_email']);
        }
    }
    
    /**
     * Set minimum log level from configuration
     */
    private static function set_min_level_from_config() {
        $debug_level = ConfigManager::get('environment.debug_level', 'error');
        
        $level_map = [
            'emergency' => self::EMERGENCY,
            'alert'     => self::ALERT,
            'critical'  => self::CRITICAL,
            'error'     => self::ERROR,
            'warning'   => self::WARNING,
            'notice'    => self::NOTICE,
            'info'      => self::INFO,
            'debug'     => self::DEBUG,
        ];
        
        self::$min_level = $level_map[$debug_level] ?? self::ERROR;
    }
    
    /**
     * Add log handler
     *
     * @param string $name Handler name
     * @param callable $callback Handler callback
     */
    public static function add_handler($name, $callback) {
        self::$handlers[$name] = $callback;
    }
    
    /**
     * Remove log handler
     *
     * @param string $name Handler name
     */
    public static function remove_handler($name) {
        unset(self::$handlers[$name]);
    }
    
    /**
     * Get WP_Filesystem instance with lazy initialization
     *
     * Caches the instance in a static property to avoid repeated
     * initialization overhead on every log write.
     *
     * @return \WP_Filesystem_Base|null Filesystem instance or null on failure
     */
    private static function get_filesystem() {
        if (self::$filesystem !== null) {
            return self::$filesystem;
        }

        global $wp_filesystem;

        if (empty($wp_filesystem)) {
            if (!function_exists('WP_Filesystem')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            WP_Filesystem();
        }

        if (!empty($wp_filesystem)) {
            self::$filesystem = $wp_filesystem;
        }

        return self::$filesystem;
    }

    /**
     * Log emergency message
     *
     * @param string $message Log message
     * @param array $context Context data
     */
    public static function emergency($message, array $context = []) {
        self::log(self::EMERGENCY, $message, $context);
    }
    
    /**
     * Log alert message
     *
     * @param string $message Log message
     * @param array $context Context data
     */
    public static function alert($message, array $context = []) {
        self::log(self::ALERT, $message, $context);
    }
    
    /**
     * Log critical message
     *
     * @param string $message Log message
     * @param array $context Context data
     */
    public static function critical($message, array $context = []) {
        self::log(self::CRITICAL, $message, $context);
    }
    
    /**
     * Log error message
     *
     * @param string $message Log message
     * @param array $context Context data
     */
    public static function error($message, array $context = []) {
        self::log(self::ERROR, $message, $context);
    }
    
    /**
     * Log warning message
     *
     * @param string $message Log message
     * @param array $context Context data
     */
    public static function warning($message, array $context = []) {
        self::log(self::WARNING, $message, $context);
    }
    
    /**
     * Log notice message
     *
     * @param string $message Log message
     * @param array $context Context data
     */
    public static function notice($message, array $context = []) {
        self::log(self::NOTICE, $message, $context);
    }
    
    /**
     * Log info message
     *
     * @param string $message Log message
     * @param array $context Context data
     */
    public static function info($message, array $context = []) {
        self::log(self::INFO, $message, $context);
    }
    
    /**
     * Log debug message
     *
     * @param string $message Log message
     * @param array $context Context data
     */
    public static function debug($message, array $context = []) {
        self::log(self::DEBUG, $message, $context);
    }
    
    /**
     * Main log method
     *
     * @param int $level Log level
     * @param string $message Log message
     * @param array $context Context data
     */
    public static function log($level, $message, array $context = []) {
        self::init();
        
        // Check if we should log this level
        if ($level > self::$min_level) {
            return;
        }
        
        // Prepare log entry
        $entry = self::prepare_log_entry($level, $message, $context);
        
        // Send to all handlers
        foreach (self::$handlers as $name => $handler) {
            try {
                call_user_func($handler, $entry, $level, $name);
            } catch (\Exception $e) {
                // Prevent infinite loop - log handler errors to PHP error log
                // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional: Logger class uses error_log() for WordPress debug logging.
                \error_log("AffiliateHub Logger: Handler '{$name}' failed: " . $e->getMessage());
            }
        }
    }
    
    /**
     * Prepare log entry
     *
     * @param int $level Log level
     * @param string $message Log message
     * @param array $context Context data
     * @return array Log entry
     */
    private static function prepare_log_entry($level, $message, array $context) {
        // Interpolate message with context
        $message = self::interpolate($message, $context);
        
        // Get caller information
        $caller = self::get_caller_info();
        
        return [
            'timestamp' => \current_time('mysql'),
            'microtime' => microtime(true),
            'level' => $level,
            'level_name' => self::$level_names[$level],
            'message' => $message,
            'context' => $context,
            'caller' => $caller,
            'environment' => EnvironmentDetector::get_environment(),
            'memory_usage' => memory_get_usage(true),
            'request_id' => self::get_request_id(),
        ];
    }
    
    /**
     * Interpolate message with context values
     *
     * @param string $message Message template
     * @param array $context Context values
     * @return string Interpolated message
     */
    private static function interpolate($message, array $context) {
        // Build replacement array with braces around the context keys
        $replace = [];
        foreach ($context as $key => $val) {
            // Check if the value can be casted to string
            if (!is_array($val) && (!is_object($val) || method_exists($val, '__toString'))) {
                $replace['{' . $key . '}'] = $val;
            }
        }
        
        // Interpolate replacement values into the message and return
        return strtr($message, $replace);
    }
    
    /**
     * Get caller information
     *
     * @return array Caller info
     */
    private static function get_caller_info() {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- Intentional: captures call stack for structured logging.
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);
        
        // Skip logger methods
        foreach ($trace as $frame) {
            if (isset($frame['class']) && $frame['class'] === __CLASS__) {
                continue;
            }
            
            return [
                'file' => $frame['file'] ?? 'unknown',
                'line' => $frame['line'] ?? 0,
                'function' => $frame['function'] ?? 'unknown',
                'class' => $frame['class'] ?? null,
            ];
        }
        
        return ['file' => 'unknown', 'line' => 0, 'function' => 'unknown', 'class' => null];
    }
    
    /**
     * Get unique request ID
     *
     * @return string Request ID
     */
    private static function get_request_id() {
        static $request_id = null;
        
        if ($request_id === null) {
            $request_id = substr(md5(uniqid('', true)), 0, 8);
        }
        
        return $request_id;
    }
    
    /**
     * Error log handler
     *
     * @param array $entry Log entry
     * @param int $level Log level
     * @param string $handler_name Handler name
     */
    public static function handle_error_log($entry, $level, $handler_name) {
        $formatted = self::format_for_error_log($entry);
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional: Logger class uses error_log() for WordPress debug logging.
        \error_log($formatted);
    }
    
    /**
     * File handler - saves logs to uploads directory (WordPress.org compliant)
     *
     * @param array $entry Log entry
     * @param int $level Log level
     * @param string $handler_name Handler name
     */
    public static function handle_file($entry, $level, $handler_name) {
        $upload_dir = \wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/affiliate-hub/logs';
        if (!file_exists($log_dir)) {
            \wp_mkdir_p($log_dir);
        }

        $log_file = $log_dir . '/affiliate-hub-' . gmdate('Y-m-d') . '.log';
        $formatted = self::format_for_file($entry);

        $fs = self::get_filesystem();
        if ($fs) {
            $existing = $fs->exists($log_file) ? $fs->get_contents($log_file) : '';
            $fs->put_contents($log_file, $existing . $formatted . "\n", FS_CHMOD_FILE);
        }
    }
    
    /**
     * Admin notice handler
     *
     * @param array $entry Log entry
     * @param int $level Log level
     * @param string $handler_name Handler name
     */
    public static function handle_admin_notice($entry, $level, $handler_name) {
        // Only show ERROR and above as admin notices
        if ($level > self::ERROR) {
            return;
        }
        
        $notices = \get_transient('frumbik_admin_notices') ?: [];
        
        $notice_type = $level <= self::ERROR ? 'error' : 'warning';
        
        $notices[] = [
            'type' => $notice_type,
            'message' => $entry['message'],
            'timestamp' => $entry['timestamp'],
        ];
        
        // Keep only last 5 notices
        $notices = array_slice($notices, -5);
        
        \set_transient('frumbik_admin_notices', $notices, 300); // 5 minutes
    }
    
    /**
     * Email handler for critical errors
     *
     * @param array $entry Log entry
     * @param int $level Log level
     * @param string $handler_name Handler name
     */
    public static function handle_email($entry, $level, $handler_name) {
        // Only send emails for critical errors
        if ($level > self::ERROR) {
            return;
        }
        
        // Check if email alerts are enabled
        if (!ConfigManager::get('monitoring.admin_email_alerts', false)) {
            return;
        }
        
        // Rate limiting - max 1 email per hour for same error
        $rate_key = 'frumbik_email_' . md5($entry['message']);
        if (\get_transient($rate_key)) {
            return;
        }
        \set_transient($rate_key, true, 3600); // 1 hour
        
        $admin_email = \get_option('admin_email');
        if (!$admin_email) {
            return;
        }
        
        $subject = sprintf(
            '[%s] Affiliate Hub %s: %s',
            \get_bloginfo('name'),
            $entry['level_name'],
            $entry['message']
        );
        
        $body = self::format_for_email($entry);
        
        \wp_mail($admin_email, $subject, $body);
    }
    
    /**
     * Format log entry for error_log
     *
     * @param array $entry Log entry
     * @return string Formatted message
     */
    private static function format_for_error_log($entry) {
        return sprintf(
            'AffiliateHub [%s] %s: %s (in %s:%d)',
            $entry['level_name'],
            $entry['timestamp'],
            $entry['message'],
            basename($entry['caller']['file']),
            $entry['caller']['line']
        );
    }
    
    /**
     * Format log entry for file
     *
     * @param array $entry Log entry
     * @return string Formatted message
     */
    private static function format_for_file($entry) {
        $context_str = !empty($entry['context']) ? ' ' . json_encode($entry['context']) : '';
        
        return sprintf(
            '[%s] %s.%s %s: %s (in %s:%d) [%s]%s',
            $entry['timestamp'],
            $entry['request_id'],
            substr((string) $entry['microtime'], -3),
            $entry['level_name'],
            $entry['message'],
            basename($entry['caller']['file']),
            $entry['caller']['line'],
            $entry['environment'],
            $context_str
        );
    }
    
    /**
     * Format log entry for email
     *
     * @param array $entry Log entry
     * @return string Formatted message
     */
    private static function format_for_email($entry) {
        return sprintf(
            "Affiliate Hub Error Report\n\n" .
            "Level: %s\n" .
            "Message: %s\n" .
            "Time: %s\n" .
            "Environment: %s\n" .
            "File: %s:%d\n" .
            "Function: %s\n" .
            "Memory: %s MB\n" .
            "Request ID: %s\n\n" .
            "Context: %s\n\n" .
            "This is an automated message from Affiliate Hub plugin.",
            $entry['level_name'],
            $entry['message'],
            $entry['timestamp'],
            $entry['environment'],
            $entry['caller']['file'],
            $entry['caller']['line'],
            $entry['caller']['function'],
            round($entry['memory_usage'] / 1024 / 1024, 2),
            $entry['request_id'],
            json_encode($entry['context'], JSON_PRETTY_PRINT)
        );
    }
    
    /**
     * Get recent log entries from file
     *
     * @param int $lines Number of lines to read
     * @return array Log entries
     */
    public static function get_recent_logs($lines = 100) {
        $upload_dir = \wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/affiliate-hub/logs';
        $log_file = $log_dir . '/affiliate-hub-' . gmdate('Y-m-d') . '.log';

        $fs = self::get_filesystem();
        if (!$fs || !$fs->exists($log_file)) {
            return [];
        }

        $raw_content = $fs->get_contents($log_file);
        if (empty($raw_content)) {
            return [];
        }

        $content = array_filter(
            explode("\n", $raw_content),
            function ($line) {
                return $line !== '';
            }
        );

        return array_slice($content, -$lines);
    }
    
    /**
     * Clear old log files
     *
     * @param int $days Keep logs for this many days
     */
    public static function cleanup_old_logs($days = 30) {
        $upload_dir = \wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/affiliate-hub/logs';
        if (!is_dir($log_dir)) {
            return;
        }
        
        $cutoff = time() - ($days * 24 * 60 * 60);

        foreach (glob($log_dir . '/affiliate-hub-*.log') as $file) {
            if (filemtime($file) < $cutoff) {
                \wp_delete_file($file);
            }
        }
    }
}
