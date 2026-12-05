<?php

namespace Frumbik\AffiliateHub\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * MaxMind GeoLite2 Database Manager
 *
 * Downloads and maintains MaxMind GeoLite2 database for local lookups
 * This is for PHASE 3 implementation - advanced local database
 *
 * @package AffiliateHub
 * @subpackage Modules
 */

class MaxMindManager {
    
    private $database_url = 'https://download.maxmind.com/app/geoip_download?edition_id=GeoLite2-City&license_key={LICENSE_KEY}&suffix=tar.gz';
    
    private $upload_dir;
    private $geoip_dir;
    private $database_file;

    /**
     * Cached WP_Filesystem instance
     * @var \WP_Filesystem_Base|null
     */
    private $filesystem = null;
    
    public function __construct() {
        $upload_dir = wp_upload_dir();
        $this->upload_dir = $upload_dir['basedir'];
        $this->geoip_dir = $this->upload_dir . '/affiliate-hub/geoip';
        $this->database_file = $this->geoip_dir . '/GeoLite2-City.mmdb';

        // Cron scheduling is handled by Activator::activate() at plugin activation time.
        // Only register the cron action handler here (not schedule it on every page load).
        add_action('frumbik_update_geoip', array($this, 'update_database'));
        add_action('wp_ajax_frumbik_download_geoip', array($this, 'ajax_download_database'));
    }

    /**
     * Schedule the weekly GeoIP update cron.
     * Called from Activator::activate() — runs once at activation, not on every page load.
     */
    public static function schedule_cron() {
        if (!wp_next_scheduled('frumbik_update_geoip')) {
            wp_schedule_event(time(), 'weekly', 'frumbik_update_geoip');
        }
    }
    
    /**
     * Get WP_Filesystem instance with lazy initialization
     *
     * @return \WP_Filesystem_Base|null Filesystem instance or null on failure
     */
    private function get_filesystem() {
        if ($this->filesystem !== null) {
            return $this->filesystem;
        }

        global $wp_filesystem;

        if (empty($wp_filesystem)) {
            if (!function_exists('WP_Filesystem')) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            \WP_Filesystem();
        }

        if (!empty($wp_filesystem)) {
            $this->filesystem = $wp_filesystem;
        }

        return $this->filesystem;
    }

    /**
     * Check if MaxMind database exists and is recent
     */
    public function is_database_available() {
        if (!file_exists($this->database_file)) {
            return false;
        }
        
        $file_time = filemtime($this->database_file);
        $week_ago = time() - (7 * 24 * 60 * 60);
        
        return $file_time > $week_ago;
    }
    
    /**
     * Download and install MaxMind database
     */
    public function download_database($license_key = '') {
        if (empty($license_key)) {
            $license_key = \get_option('frumbik_maxmind_license_key', '');
        }
        
        if (empty($license_key)) {
            return new \WP_Error('no_license', __('MaxMind license key required', 'frumbik-affiliate-hub'));
        }
        
        // Ensure WP_Filesystem and the FS_CHMOD_* permission constants it defines are
        // available for the whole download/extract flow. Those constants are defined inside
        // the WP_Filesystem() function body (wp-admin/includes/file.php) and are NOT present
        // in admin-ajax / WP-Cron until it has run — referencing them unqualified from this
        // namespace is a fatal Error in PHP 8 when undefined.
        $this->get_filesystem();

        // Create directory if it doesn't exist
        if (!file_exists($this->geoip_dir)) {
            \wp_mkdir_p($this->geoip_dir);
            // Add .htaccess for security
            $fs = $this->get_filesystem();
            if ($fs) {
                $fs->put_contents($this->geoip_dir . '/.htaccess', "deny from all\n", defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : 0644);
            }
        }
        
        $download_url = str_replace('{LICENSE_KEY}', $license_key, $this->database_url);
        $temp_file = $this->geoip_dir . '/geoip_temp.tar.gz';
        
        // Download the file
        $response = \wp_remote_get($download_url, array(
            'timeout' => 300, // 5 minutes
            'stream' => true,
            'filename' => $temp_file
        ));
        
        if (\is_wp_error($response)) {
            return $response;
        }
        
        $response_code = \wp_remote_retrieve_response_code($response);
        if ($response_code !== 200) {
            // On a streamed request the body was written to $temp_file, not kept in
            // $response. MaxMind returns a short plain-text reason (e.g. "Invalid license
            // key" / "License key required") with the error status — surface it.
            $reason = '';
            if (file_exists($temp_file) && filesize($temp_file) < 5000) {
                $reason = trim((string) @file_get_contents($temp_file));
            }
            \wp_delete_file($temp_file);
            return new \WP_Error(
                'download_failed',
                sprintf(
                    /* translators: 1: HTTP status code, 2: MaxMind error message */
                    __('MaxMind download failed (HTTP %1$s). %2$s', 'frumbik-affiliate-hub'),
                    $response_code,
                    $reason !== '' ? $reason : __('Check that your license key is correct and active.', 'frumbik-affiliate-hub')
                )
            );
        }
        
        // Extract the .mmdb file from tar.gz
        if (!$this->extract_database($temp_file)) {
            \wp_delete_file($temp_file);
            return new \WP_Error('extract_failed', __('Failed to extract MaxMind database', 'frumbik-affiliate-hub'));
        }
        
        // Cleanup temp file
        \wp_delete_file($temp_file);
        
        // Update last download timestamp
        \update_option('frumbik_geoip_last_update', time());
        
        return true;
    }
    
    /**
     * Extract .mmdb file from downloaded tar.gz
     */
    private function extract_database($tar_file) {
        // Debug: Starting database extraction from: $tar_file
        // Debug: Target database file: $this->database_file
        
        // Check if PharData is available for extraction
        if (!class_exists('PharData')) {
            // Debug: PharData not available, trying system tar command
            
            // Fallback: look for system tar command
            if ($this->is_command_available('tar')) {
                // Debug: System tar command available
                $extract_dir = $this->geoip_dir . '/temp_extract';
                \wp_mkdir_p($extract_dir);
                
                $command = sprintf('tar -xzf %s -C %s --strip-components=1 --wildcards "*/GeoLite2-City.mmdb"', 
                    escapeshellarg($tar_file), 
                    escapeshellarg($extract_dir)
                );
                
                // Debug: Running tar command: $command
                exec($command, $output, $return_code);
                // Debug: Tar return code: $return_code
                // Debug: Tar output: print_r($output, true)
                
                if ($return_code === 0 && file_exists($extract_dir . '/GeoLite2-City.mmdb')) {
                    $fs = $this->get_filesystem();
                    if ($fs) {
                        $fs->move($extract_dir . '/GeoLite2-City.mmdb', $this->database_file);
                    }
                    $this->cleanup_directory($extract_dir);
                    // Debug: Database successfully extracted using tar
                    return true;
                }
                
                $this->cleanup_directory($extract_dir);
                // Debug: Tar extraction failed
                return false;
            }
            
            // Debug: Neither PharData nor tar command available
            return false;
        }
        
        try {
            // Debug: Using PharData for extraction
            
            // Use PharData to extract
            $phar = new \PharData($tar_file);
            // Debug: PharData object created successfully
            
            // Use RecursiveIteratorIterator to search through all files and subdirectories
            $iterator = new \RecursiveIteratorIterator($phar);
            foreach ($iterator as $file) {
                $filename = $file->getFilename();
                // Debug: Found file: $filename
                
                if (strpos($filename, '.mmdb') !== false) {
                    // Debug: Found .mmdb file: $filename
                    // $file->getPathname() is a phar:// stream path. Use native copy(),
                    // which streams the ~70MB file directly to disk (no full read into
                    // memory) and understands the phar:// wrapper — unlike
                    // WP_Filesystem::get_contents(), which returns false on non-direct
                    // transports and would buffer the whole file in RAM on direct ones.
                    if (copy($file->getPathname(), $this->database_file)) {
                        if (function_exists('chmod')) {
                            @chmod($this->database_file, defined('FS_CHMOD_FILE') ? FS_CHMOD_FILE : 0644);
                        }
                        // Debug: Database successfully extracted using PharData
                        return true;
                    }
                    return false;
                }
            }
            
            // Debug: No .mmdb file found in entire archive
            return false;
            
        } catch (\Throwable $e) {
            // Catch \Throwable (not just \Exception) so a PHP Error during extraction
            // (e.g. a corrupt archive or an undefined constant) degrades to a clean failure
            // — letting download_database() delete the temp file — instead of a fatal that
            // aborts the request and orphans the ~70MB download.
            // Debug: MaxMind extraction error: {$e->getMessage()}
            return false;
        }
    }
    
    /**
     * Check if system command is available
     */
    private function is_command_available($command) {
        $test = shell_exec("which $command 2>/dev/null");
        return !empty($test);
    }
    
    /**
     * Recursively remove directory
     */
    private function cleanup_directory($dir) {
        if (!is_dir($dir)) {
            return;
        }

        $files = array_diff(scandir($dir), array('.', '..'));
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            is_dir($path) ? $this->cleanup_directory($path) : \wp_delete_file($path);
        }

        $fs = $this->get_filesystem();
        if ($fs) {
            $fs->rmdir($dir);
        }
    }
    
    /**
     * Scheduled / manual database update.
     *
     * @return true|\WP_Error True on success, WP_Error on failure. The AJAX handler
     *                        relies on this return value to surface real errors to the UI,
     *                        so it must NOT be swallowed here.
     */
    public function update_database() {
        $license_key = \get_option('frumbik_maxmind_license_key', '');

        if (empty($license_key)) {
            return new \WP_Error('no_license', __('MaxMind license key required. Enter it above and save before downloading.', 'frumbik-affiliate-hub'));
        }

        return $this->download_database($license_key);
    }
    
    /**
     * AJAX handler for manual database download
     */
    public function ajax_download_database() {
        check_ajax_referer('frumbik_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $license_key = sanitize_text_field(\wp_unslash($_POST['license_key'] ?? ''));
        
        if (empty($license_key)) {
            wp_send_json_error(__('License key is required', 'frumbik-affiliate-hub'));
        }
        
        $result = $this->download_database($license_key);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        
        // Save license key for future updates
        \update_option('frumbik_maxmind_license_key', $license_key);
        
        wp_send_json_success(array(
            'message' => __('MaxMind database downloaded and installed successfully', 'frumbik-affiliate-hub'),
            'file_size' => $this->get_database_info()
        ));
    }
    
    /**
     * Get database file information
     */
    public function get_database_info() {
        if (!file_exists($this->database_file)) {
            return null;
        }
        
        return array(
            'size' => filesize($this->database_file),
            'size_formatted' => size_format(filesize($this->database_file)),
            'modified' => gmdate('Y-m-d H:i:s', filemtime($this->database_file)),
            'path' => $this->database_file
        );
    }
    
    /**
     * Check MaxMind Reader dependency
     */
    public function check_dependencies() {
        $checks = array(
            'phar_data' => class_exists('PharData'),
            'geoip2_reader' => class_exists('GeoIp2\Database\Reader'),
            'writable_dir' => wp_is_writable($this->upload_dir),
            'tar_command' => $this->is_command_available('tar')
        );

        return $checks;
    }
    
    /**
     * Get database path
     */
    public function get_database_path() {
        return $this->database_file;
    }
    
    /**
     * Get last update timestamp
     */
    public function get_last_update() {
        if (!file_exists($this->database_file)) {
            return false;
        }
        return filemtime($this->database_file);
    }
}
