<?php

namespace Frumbik\AffiliateHub\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * GeoIP2 Auto-installer
 *
 * One-click installer for geoip2/geoip2 package without requiring composer
 * Downloads and installs GeoIP2 library automatically for WordPress users
 *
 * @package AffiliateHub
 * @subpackage Modules
 */

class GeoIP2AutoInstaller {
    
    private $vendor_dir;
    private $temp_dir;
    private $github_api_url = 'https://api.github.com/repos/maxmind/GeoIP2-php';
    private $backup_dir;
    private $filesystem = null;
    
    public function __construct() {
        $upload_dir = \wp_upload_dir();
        
        // Store GeoIP2 in WordPress uploads directory - survives plugin updates
        $this->vendor_dir = $upload_dir['basedir'] . '/affiliate-hub/geoip2-native/';
        $this->temp_dir = $upload_dir['basedir'] . '/affiliate-hub/temp/';
        $this->backup_dir = $upload_dir['basedir'] . '/affiliate-hub/backups/';
        
        // Migrate from old plugin directory location if needed
        $this->migrate_from_plugin_directory();
        
        $this->ensure_directories();
    }
    
    /**
     * Migrate files from plugin directory to uploads directory
     */
    private function migrate_from_plugin_directory() {
        // Old locations in plugin directory
        $old_plugin_vendor_dir = FRUMBIK_PATH . 'vendor/geoip2-auto/';
        $old_plugin_vendor_alt = FRUMBIK_PATH . 'vendor/';

        // Priority 1: Migrate from vendor/geoip2-auto/
        if (is_dir($old_plugin_vendor_dir) && !is_dir($this->vendor_dir . 'geoip2/')) {
            // Create new uploads directory
            \wp_mkdir_p($this->vendor_dir);

            // Move entire geoip2-auto directory contents
            $this->recursive_copy($old_plugin_vendor_dir, $this->vendor_dir);

            // Remove old directory after successful copy
            if (is_dir($this->vendor_dir . 'geoip2/')) {
                $this->recursive_delete($old_plugin_vendor_dir);
            }

            return;
        }

        // Priority 2: Migrate from old vendor/ (legacy)
        $old_geoip2_dir = $old_plugin_vendor_alt . 'geoip2/';
        $old_maxmind_dir = $old_plugin_vendor_alt . 'maxmind-db/';

        if (is_dir($old_geoip2_dir) && !is_dir($this->vendor_dir . 'geoip2/')) {
            // Create new uploads directory
            \wp_mkdir_p($this->vendor_dir);

            // Move directories
            if (is_dir($old_geoip2_dir)) {
                $this->recursive_copy($old_geoip2_dir, $this->vendor_dir . 'geoip2/');
                $this->recursive_delete($old_geoip2_dir);
            }

            if (is_dir($old_maxmind_dir)) {
                $this->recursive_copy($old_maxmind_dir, $this->vendor_dir . 'maxmind-db/');
                $this->recursive_delete($old_maxmind_dir);
            }

            // Move autoloader if exists
            $old_autoloader = $old_plugin_vendor_alt . 'autoload.php';
            if (file_exists($old_autoloader) && !file_exists($this->vendor_dir . 'autoload.php')) {
                copy($old_autoloader, $this->vendor_dir . 'autoload.php');
                \wp_delete_file($old_autoloader);
            }

            return;
        }
    }
    
	/**
	 * Check if native GeoIP2 is installed.
	 */
	public function is_native_installed() {
		// First check if main vendor autoloader has the classes.
		$main_autoloader = FRUMBIK_PATH . 'vendor/autoload.php';
		$main_geoip2_file = FRUMBIK_PATH . 'vendor/geoip2/geoip2/src/Database/Reader.php';
		$main_maxmind_file = FRUMBIK_PATH . 'vendor/maxmind-db/reader/src/MaxMind/Db/Reader.php';

		if ( file_exists( $main_autoloader ) && file_exists( $main_geoip2_file ) && file_exists( $main_maxmind_file ) ) {
			$this->load_autoloader();

			// Check if both classes are available after loading autoloader.
			$geoip2_exists = class_exists( 'GeoIp2\Database\Reader' );
			$maxmind_exists = class_exists( 'MaxMind\Db\Reader' );

			if ( $geoip2_exists && $maxmind_exists ) {
				return true;
			}
		}

		// Fallback to uploads vendor check.
		$autoload_file = $this->vendor_dir . 'autoload.php';
		$reader_file = $this->vendor_dir . 'geoip2/geoip2/src/Database/Reader.php';
		$maxmind_file = $this->vendor_dir . 'maxmind-db/reader/src/MaxMind/Db/Reader.php';

		if ( ! file_exists( $autoload_file ) || ! file_exists( $reader_file ) || ! file_exists( $maxmind_file ) ) {
			return false;
		}

		// Load autoloader if not already loaded.
		$this->load_autoloader();

		// Check if both classes are available after loading autoloader.
		$geoip2_exists = class_exists( 'GeoIp2\Database\Reader' );
		$maxmind_exists = class_exists( 'MaxMind\Db\Reader' );

		return $geoip2_exists && $maxmind_exists;
    }
    
	/**
	 * Load GeoIP2 autoloader.
	 */
	public function load_autoloader() {
		// Early exit: if GeoIP2 classes are already available (e.g., from main vendor
		// autoloader loaded at plugin bootstrap), skip all fallback loading.
		if ( class_exists( 'GeoIp2\Database\Reader' ) &&
		     class_exists( 'MaxMind\Db\Reader' ) &&
		     class_exists( 'MaxMind\Db\Reader\Metadata' ) ) {
			return;
		}

		// First priority: Try main plugin vendor autoloader (it has GeoIP2 classes)
		$main_autoloader = FRUMBIK_PATH . 'vendor/autoload.php';

		if ( file_exists( $main_autoloader ) ) {
			require_once $main_autoloader;

			// Check if all required classes are available after main autoloader
			if ( class_exists( 'GeoIp2\Database\Reader' ) &&
			     class_exists( 'MaxMind\Db\Reader' ) &&
			     class_exists( 'MaxMind\Db\Reader\Metadata' ) ) {
				return;
			}
		}

		// Second priority: Try direct class loading from main vendor files
		$this->try_direct_class_loading();

		// Check if direct loading worked
		if ( class_exists( 'GeoIp2\Database\Reader' ) &&
		     class_exists( 'MaxMind\Db\Reader' ) &&
		     class_exists( 'MaxMind\Db\Reader\Metadata' ) ) {
			return;
		}

		// Third priority: Try uploads autoloader (wrapped in try/catch)
		$autoload_file = $this->vendor_dir . 'autoload.php';

		if ( file_exists( $autoload_file ) ) {
			// Check for problematic composer directory that causes the error
			$composer_dir = $this->vendor_dir . 'composer/';
			if ( is_dir( $composer_dir ) ) {
				$this->create_autoloader(); // This will remove composer dir and create new autoloader
			}

			try {
				require_once $autoload_file;
			} catch ( \Exception $e ) {
				// Try to recreate autoloader if it failed
				$this->create_autoloader();
			} catch ( \Error $e ) {
				// Try to recreate autoloader if it failed
				$this->create_autoloader();
			}
		}
	}

	/**
	 * Try to load classes directly from main vendor.
	 */
	private function try_direct_class_loading() {
		// Try to load existing GeoIP2 files from main vendor
		$geoip2_reader_file = FRUMBIK_PATH . 'vendor/geoip2/geoip2/src/Database/Reader.php';
		$maxmind_reader_file = FRUMBIK_PATH . 'vendor/maxmind-db/reader/src/MaxMind/Db/Reader.php';

		if ( file_exists( $geoip2_reader_file ) ) {
			require_once $geoip2_reader_file;
		}

		if ( file_exists( $maxmind_reader_file ) ) {
			require_once $maxmind_reader_file;
		}
	}
    
    /**
     * Get installation status with details
     */
    public function get_status() {
        $native_installed = $this->is_native_installed();
        $fallback_available = class_exists('Frumbik_GeoIp2_Database_Reader');

        $status = array(
            'native_installed' => $native_installed,
            'fallback_available' => $fallback_available,
            'current_mode' => $native_installed ? 'native' : 'fallback',
            'vendor_dir_writable' => \wp_is_writable(dirname($this->vendor_dir)),
            'temp_dir_writable' => \wp_is_writable(dirname($this->temp_dir)),
        );

        if ($native_installed) {
            $status['version'] = $this->get_installed_version();
            $status['install_date'] = $this->get_install_date();
        }

        return $status;
    }
    
    /**
     * Install GeoIP2 library automatically
     */
    public function install() {
        try {
            // Step 1: Create backup if exists
            if ($this->is_native_installed()) {
                $this->create_backup();
            }
            
            // Step 2: Get latest release info from GitHub
            $release_info = $this->get_latest_release();
            if (!$release_info) {
                throw new \Exception(\esc_html__('Failed to fetch latest GeoIP2 release information', 'frumbik-affiliate-hub'));
            }
            // Step 3: Download package
            $download_url = $release_info['zipball_url'];
            $zip_file = $this->download_package($download_url);
            if (!$zip_file) {
                throw new \Exception(\esc_html__('Failed to download GeoIP2 package', 'frumbik-affiliate-hub'));
            }
            // Step 4: Ensure directories exist
            $this->ensure_directories();

            // Step 5: Extract and install (also installs MaxMind DB Reader dependency)
            $this->extract_and_install($zip_file, $release_info['tag_name']);

            // Step 6: Verify installation
            $verification_result = $this->verify_installation();
            if (!$verification_result) {
                // Get detailed verification info for debugging
                $debug_info = $this->get_verification_debug_info();
                $error_message = \esc_html__('Installation verification failed', 'frumbik-affiliate-hub') . '. Debug: ' . wp_json_encode($debug_info);
                throw new \Exception($error_message);
            }
            
            // Step 6: Cleanup
            $this->cleanup_temp_files();

            // Step 7: Update install metadata
            $this->update_install_metadata($release_info);
            
            return array(
                'success' => true,
                'message' => \esc_html__('GeoIP2 library installed successfully!', 'frumbik-affiliate-hub'),
                'version' => $release_info['tag_name'],
                'mode' => 'native'
            );
            
        } catch (\Exception $e) {
            // Rollback on error
            $this->rollback_from_backup();
            $this->cleanup_temp_files();
            
            return array(
                'success' => false,
                'message' => \sanitize_text_field( $e->getMessage() ),
                'mode' => 'fallback',
                'debug_info' => array(
                    'exception_type' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                )
            );
        } catch (\Error $e) {
            // Rollback on error
            $this->rollback_from_backup();
            $this->cleanup_temp_files();

            return array(
                'success' => false,
                'message' => 'PHP Error: ' . \sanitize_text_field( $e->getMessage() ),
                'mode' => 'fallback',
                'debug_info' => array(
                    'error_type' => get_class($e),
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                )
            );
        }
    }
    
    /**
     * Get latest release from GitHub API
     */
    private function get_latest_release() {
        $url = $this->github_api_url . '/releases/latest';

        $response = \wp_remote_get($url, array(
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'AffiliateHub-WordPress-Plugin',
                'Accept' => 'application/vnd.github.v3+json'
            )
        ));

        if (\is_wp_error($response)) {
            return $this->get_fallback_release();
        }

        $response_code = \wp_remote_retrieve_response_code($response);

        if ($response_code === 403) {
            return $this->get_fallback_release();
        }

        if ($response_code !== 200) {
            return $this->get_fallback_release();
        }

        $body = \wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (!$data) {
            return $this->get_fallback_release();
        }

        if (!isset($data['tag_name'])) {
            return $this->get_fallback_release();
        }

        return $data;
    }

    /**
     * Fallback method when GitHub API is unavailable
     */
    private function get_fallback_release() {
        // Use a known stable version as fallback
        return array(
            'tag_name' => 'v3.2.0',
            'zipball_url' => 'https://github.com/maxmind/GeoIP2-php/archive/refs/tags/v3.2.0.zip',
            'name' => 'GeoIP2 v3.2.0 (Fallback)',
            'published_at' => '2024-01-01T00:00:00Z'
        );
    }
    
    /**
     * Download package from GitHub
     */
    private function download_package($url, $filename = null) {
        if (!$filename) {
            $filename = 'geoip2-' . time() . '.zip';
        }
        $temp_file = $this->temp_dir . $filename;

        $response = \wp_remote_get($url, array(
            'timeout' => 60,
            'stream' => true,
            'filename' => $temp_file,
            'headers' => array(
                'User-Agent' => 'AffiliateHub-WordPress-Plugin'
            )
        ));

        if (\is_wp_error($response)) {
            return false;
        }

        $response_code = \wp_remote_retrieve_response_code($response);

        if ($response_code !== 200) {
            return false;
        }

        if (file_exists($temp_file)) {
            return $temp_file;
        } else {
            return false;
        }
    }
    
    /**
     * Extract and install the package
     */
    private function extract_and_install($zip_file, $version) {
        if (!class_exists('ZipArchive')) {
            throw new \Exception(\esc_html__('ZipArchive class not available. Cannot extract package.', 'frumbik-affiliate-hub'));
        }

        $zip = new \ZipArchive();
        $extract_path = $this->temp_dir . 'extract/';

        \wp_mkdir_p($extract_path);

        if ($zip->open($zip_file) !== TRUE) {
            throw new \Exception(\esc_html__('Failed to open downloaded package', 'frumbik-affiliate-hub'));
        }

        // Extract to temp directory
        if (!$zip->extractTo($extract_path)) {
            $zip->close();
            throw new \Exception(\esc_html__('Failed to extract package', 'frumbik-affiliate-hub'));
        }
        $zip->close();

        // Find extracted directory - could be from GitHub zipball (GeoIP2-php-version) or other formats
        $extracted_dirs = glob($extract_path . 'maxmind-GeoIP2-php-*');
        if (empty($extracted_dirs)) {
            // Try alternative naming pattern for GitHub tag archives
            $extracted_dirs = glob($extract_path . 'GeoIP2-php-*');
        }

        if (empty($extracted_dirs)) {
            throw new \Exception(\esc_html__('Extracted package structure not recognized', 'frumbik-affiliate-hub'));
        }

        $source_dir = $extracted_dirs[0];
        
        // Copy only GeoIP2 files (GitHub zipball has no vendor dependencies)
        $this->copy_geoip2_files($source_dir);
        
        // Separately install MaxMind DB Reader dependency
        $this->install_maxmind_db_reader();
        
        return true;
    }
    
    /**
     * Copy GeoIP2 files to vendor directory
     */
    private function copy_geoip2_files($source_dir) {
        // Create vendor structure for GeoIP2 only
        $geoip2_target = $this->vendor_dir . 'geoip2/geoip2/';

        \wp_mkdir_p($geoip2_target);

        // Copy GeoIP2 src directory
        $geoip2_src = $source_dir . '/src/';
        if (is_dir($geoip2_src)) {
            $this->recursive_copy($geoip2_src, $geoip2_target . 'src/');
        } else {
            throw new \Exception(\esc_html__('GeoIP2 src directory not found in package', 'frumbik-affiliate-hub'));
        }

        // Note: MaxMind dependency will be installed separately by install_maxmind_db_reader()
        // GitHub zipball does not contain vendor dependencies

        // Create autoloader
        $this->create_autoloader();
    }
    
    /**
     * Recursively copy directory
     */
    private function recursive_copy($source, $destination) {
        if (!is_dir($source)) {
            return false;
        }
        
        \wp_mkdir_p($destination);
        
        $directory = opendir($source);
        while (($file = readdir($directory)) !== false) {
            if ($file == '.' || $file == '..') {
                continue;
            }
            
            $source_path = $source . $file;
            $dest_path = $destination . $file;
            
            if (is_dir($source_path)) {
                $this->recursive_copy($source_path . '/', $dest_path . '/');
            } else {
                copy($source_path, $dest_path);
            }
        }
        closedir($directory);
        
        return true;
    }
    
    /**
     * Get WP_Filesystem instance with lazy initialization.
     *
     * @return \WP_Filesystem_Base|null
     */
    private function get_filesystem() {
        if ( $this->filesystem !== null ) {
            return $this->filesystem;
        }

        global $wp_filesystem;

        if ( empty( $wp_filesystem ) ) {
            if ( ! function_exists( 'WP_Filesystem' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            \WP_Filesystem();
        }

        if ( ! empty( $wp_filesystem ) ) {
            $this->filesystem = $wp_filesystem;
        }

        return $this->filesystem;
    }

    /**
     * Create autoloader for installed packages
     */
    private function create_autoloader() {
        $autoloader_content = '<?php
/**
 * Auto-generated autoloader for GeoIP2 library
 * Created by AffiliateHub Auto-installer
 * Replaces Composer autoloader to avoid missing composer/autoload_real.php errors
 */

// Prevent loading if this is being called incorrectly (e.g., old Composer autoloader still exists)
if (defined(\'FRUMBIK_GEOIP2_AUTOLOADER_LOADED\')) {
    return;
}
define(\'FRUMBIK_GEOIP2_AUTOLOADER_LOADED\', true);

spl_autoload_register(function ($class) {
    $base_dir = __DIR__ . \'/\';

    // Only handle GeoIP2 and MaxMind classes
    if (strpos($class, \'GeoIp2\\\\\') !== 0 && strpos($class, \'MaxMind\\\\\') !== 0) {
        return false;
    }

    $prefix_map = array(
        \'GeoIp2\\\\\' => $base_dir . \'geoip2/geoip2/src/\',
        \'MaxMind\\\\Db\\\\\' => $base_dir . \'maxmind-db/reader/src/MaxMind/Db/\'
    );

    foreach ($prefix_map as $prefix => $dir) {
        if (strpos($class, $prefix) === 0) {
            $relative_class = substr($class, strlen($prefix));
            $file = $dir . str_replace(\'\\\\\', \'/\', $relative_class) . \'.php\';

            if (file_exists($file)) {
                require_once $file;
                return true;
            }
        }
    }

    return false;
});
';
        
        $autoloader_path = $this->vendor_dir . 'autoload.php';
        
        // Remove old autoloader first if it exists
        if (file_exists($autoloader_path)) {
            \wp_delete_file($autoloader_path);
        }

        // Remove old composer directory if it exists (causing the error)
        $composer_dir = $this->vendor_dir . 'composer/';
        if (is_dir($composer_dir)) {
            $this->recursive_delete($composer_dir);
        }

        $fs = $this->get_filesystem();
        if ( $fs ) {
            $fs->put_contents( $autoloader_path, $autoloader_content, FS_CHMOD_FILE );
        }
    }
    
    /**
     * Verify installation success
     */
    private function verify_installation() {
        // Check if vendor directory exists
        if (!is_dir($this->vendor_dir)) {
            return false;
        }

        // Native mode requires BOTH the GeoIP2 reader AND its MaxMind\Db dependency
        // to actually load. Previously this returned success on mere file existence,
        // which reported a false "installed" while MaxMind\Db\Reader could not be
        // autoloaded (e.g. the generated autoloader's path mapping was wrong) — so the
        // mode silently stayed on API fallback after a "successful" install.
        if (class_exists('GeoIp2\\Database\\Reader') && class_exists('MaxMind\\Db\\Reader')) {
            return true;
        }

        // Load the generated autoloader so the classes can be resolved.
        $autoload_file = $this->vendor_dir . 'autoload.php';
        if (file_exists($autoload_file)) {
            include_once $autoload_file; // Use include_once to avoid redeclaration
        } else {
            return false;
        }

        // Installation is successful only when both classes are genuinely loadable.
        return class_exists('GeoIp2\\Database\\Reader') && class_exists('MaxMind\\Db\\Reader');
    }
    
    /**
     * Get detailed verification debug information
     */
    private function get_verification_debug_info() {
        $info = array();
        
        // Check vendor directory
        $info['vendor_dir_exists'] = is_dir($this->vendor_dir);
        $info['vendor_dir_path'] = $this->vendor_dir;
        
        // Check autoloader
        $autoload_file = $this->vendor_dir . 'autoload.php';
        $info['autoloader_exists'] = file_exists($autoload_file);
        $info['autoloader_path'] = $autoload_file;
        
        // Check specific files
        $reader_file = $this->vendor_dir . 'geoip2/geoip2/src/Database/Reader.php';
        $maxmind_file = $this->vendor_dir . 'maxmind-db/reader/src/MaxMind/Db/Reader.php';
        
        $info['reader_file_exists'] = file_exists($reader_file);
        $info['reader_file_path'] = $reader_file;
        $info['maxmind_file_exists'] = file_exists($maxmind_file);
        $info['maxmind_file_path'] = $maxmind_file;
        
        // Check classes
        $info['reader_class_exists'] = class_exists('GeoIp2\Database\Reader');
        $info['maxmind_class_exists'] = class_exists('MaxMind\Db\Reader');
        
        // List vendor directory contents
        if (is_dir($this->vendor_dir)) {
            $info['vendor_contents'] = scandir($this->vendor_dir);
            
            // Check maxmind-db directory structure
            $maxmind_db_dir = $this->vendor_dir . 'maxmind-db/';
            if (is_dir($maxmind_db_dir)) {
                $info['maxmind_db_contents'] = $this->scan_directory_recursive($maxmind_db_dir, 3); // 3 levels deep
            } else {
                $info['maxmind_db_contents'] = 'Directory does not exist';
            }
        } else {
            $info['vendor_contents'] = 'Directory does not exist';
        }
        
        return $info;
    }
    
    /**
     * Recursively scan directory structure for debugging
     */
    private function scan_directory_recursive($dir, $max_depth = 2, $current_depth = 0) {
        if ($current_depth >= $max_depth || !is_dir($dir)) {
            return 'Max depth reached or not a directory';
        }
        
        $result = array();
        $items = scandir($dir);
        
        foreach ($items as $item) {
            if ($item == '.' || $item == '..') continue;
            
            $path = $dir . $item;
            if (is_dir($path)) {
                $result[$item] = $this->scan_directory_recursive($path . '/', $max_depth, $current_depth + 1);
            } else {
                $result[] = $item;
            }
        }
        
        return $result;
    }
    
    /**
     * Install MaxMind DB Reader dependency separately
     */
    private function install_maxmind_db_reader() {
        $maxmind_db_api_url = 'https://api.github.com/repos/maxmind/MaxMind-DB-Reader-php';

        // Get latest release
        $response = \wp_remote_get($maxmind_db_api_url . '/releases/latest', array(
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'AffiliateHub-GeoIP2-AutoInstaller/1.0',
                'Accept' => 'application/vnd.github.v3+json'
            )
        ));

        $release_data = null;

        if (\is_wp_error($response) || \wp_remote_retrieve_response_code($response) !== 200) {
            // Use fallback version info
            $release_data = array(
                'tag_name' => 'v1.11.1',
                'zipball_url' => 'https://github.com/maxmind/MaxMind-DB-Reader-php/archive/refs/tags/v1.11.1.zip',
                'name' => 'MaxMind DB Reader v1.11.1 (Fallback)'
            );
        } else {
            $release_data = json_decode(\wp_remote_retrieve_body($response), true);
            if (!$release_data || !isset($release_data['zipball_url'])) {
                $release_data = array(
                    'tag_name' => 'v1.11.1',
                    'zipball_url' => 'https://github.com/maxmind/MaxMind-DB-Reader-php/archive/refs/tags/v1.11.1.zip',
                    'name' => 'MaxMind DB Reader v1.11.1 (Fallback)'
                );
            }
        }
        
        // Download MaxMind DB Reader
        $zip_file = $this->download_package($release_data['zipball_url'], 'maxmind-db-reader.zip');
        if (!$zip_file) {
            throw new \Exception(\esc_html__('Failed to download MaxMind DB Reader package', 'frumbik-affiliate-hub'));
        }
        
        // Extract MaxMind DB Reader
        if (!class_exists('ZipArchive')) {
            throw new \Exception(\esc_html__('ZipArchive class not available for MaxMind DB Reader extraction', 'frumbik-affiliate-hub'));
        }
        
        $zip = new \ZipArchive();
        $extract_path = $this->temp_dir . 'maxmind-db-extract/';
        
        \wp_mkdir_p($extract_path);
        
        if ($zip->open($zip_file) !== TRUE) {
            throw new \Exception(\esc_html__('Failed to open MaxMind DB Reader package', 'frumbik-affiliate-hub'));
        }
        
        if (!$zip->extractTo($extract_path)) {
            $zip->close();
            throw new \Exception(\esc_html__('Failed to extract MaxMind DB Reader package', 'frumbik-affiliate-hub'));
        }
        $zip->close();
        
        // Find extracted directory (GitHub zipball format)
        $extracted_dirs = glob($extract_path . 'maxmind-MaxMind-DB-Reader-php-*');
        if (empty($extracted_dirs)) {
            // Try alternative naming pattern for GitHub tag archives
            $extracted_dirs = glob($extract_path . 'MaxMind-DB-Reader-php-*');
        }
        if (empty($extracted_dirs)) {
            throw new \Exception(\esc_html__('MaxMind DB Reader package structure not recognized', 'frumbik-affiliate-hub'));
        }

        $source_dir = $extracted_dirs[0];
        $maxmind_target = $this->vendor_dir . 'maxmind-db/reader/';

        // Copy MaxMind DB Reader src files
        $src_path = $source_dir . '/src/';
        if (is_dir($src_path)) {
            \wp_mkdir_p($maxmind_target);
            $this->recursive_copy($src_path, $maxmind_target . 'src/');
        } else {
            throw new \Exception(\esc_html__('MaxMind DB Reader src directory not found', 'frumbik-affiliate-hub'));
        }
        
        return true;
    }
    
    /**
     * Create backup of existing installation
     */
    private function create_backup() {
        if (!is_dir($this->vendor_dir)) {
            return;
        }

        $backup_name = 'vendor_backup_' . gmdate('Y-m-d_H-i-s');
        $backup_path = $this->backup_dir . $backup_name;
        
        $this->recursive_copy($this->vendor_dir, $backup_path . '/');
        
        // Store backup reference
        \update_option('frumbik_geoip2_backup', $backup_path);
    }
    
    /**
     * Rollback from backup
     */
    private function rollback_from_backup() {
        $backup_path = \get_option('frumbik_geoip2_backup');
        if (!$backup_path || !is_dir($backup_path)) {
            return false;
        }
        
        // Remove failed installation
        if (is_dir($this->vendor_dir)) {
            $this->recursive_delete($this->vendor_dir);
        }
        
        // Restore backup
        $this->recursive_copy($backup_path . '/', $this->vendor_dir);
        
        return true;
    }
    
    /**
     * Recursively delete directory
     */
    private function recursive_delete($dir) {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), array('.', '..'));
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->recursive_delete($path);
            } else {
                \wp_delete_file($path);
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Recursive directory cleanup, no WP_Filesystem alternative
        rmdir($dir);
    }
    
    /**
     * Cleanup temporary files
     */
    private function cleanup_temp_files() {
        if (is_dir($this->temp_dir)) {
            $this->recursive_delete($this->temp_dir);
        }
    }
    
    /**
     * Force recreate autoloader (removes old composer structure)
     */
    public function force_recreate_autoloader() {
        $autoload_file = $this->vendor_dir . 'autoload.php';
        $composer_dir = $this->vendor_dir . 'composer/';

        // Remove old autoloader
        if (file_exists($autoload_file)) {
            \wp_delete_file($autoload_file);
        }

        // Remove problematic composer directory
        if (is_dir($composer_dir)) {
            $this->recursive_delete($composer_dir);
        }

        // Recreate autoloader
        $this->create_autoloader();

        return true;
    }
    
    /**
     * Update installation metadata
     */
    private function update_install_metadata($release_info) {
        \update_option('frumbik_geoip2_version', $release_info['tag_name']);
        \update_option('frumbik_geoip2_install_date', time());
        \update_option('frumbik_geoip2_install_method', 'auto-installer');
    }
    
    /**
     * Get installed version
     */
    private function get_installed_version() {
        return \get_option('frumbik_geoip2_version', 'unknown');
    }
    
    /**
     * Get install date
     */
    private function get_install_date() {
        return \get_option('frumbik_geoip2_install_date', 0);
    }
    
    /**
     * Ensure required directories exist
     */
    private function ensure_directories() {
        \wp_mkdir_p($this->temp_dir);
        \wp_mkdir_p($this->backup_dir);
        \wp_mkdir_p($this->vendor_dir); // Create vendor directory directly
    }
    
    /**
     * Uninstall GeoIP2 (revert to fallback)
     */
    public function uninstall() {
        if (is_dir($this->vendor_dir)) {
            $this->recursive_delete($this->vendor_dir);
        }
        
        // Clean options
        \delete_option('frumbik_geoip2_version');
        \delete_option('frumbik_geoip2_install_date');
        \delete_option('frumbik_geoip2_install_method');
        \delete_option('frumbik_geoip2_backup');
        
        return array(
            'success' => true,
            'message' => \esc_html__('GeoIP2 library uninstalled. Reverted to fallback mode.', 'frumbik-affiliate-hub')
        );
    }
}


