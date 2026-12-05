<?php
/**
 * GeoLocation Admin Page
 * 
 * Dashboard and management for geolocation module
 *
 * @package AffiliateHub
 * @subpackage Admin
 */

namespace Frumbik\AffiliateHub\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\GeoLocation;

class GeoLocationAdmin {
    
    private $geolocation_module;
    
    public function __construct() {
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('wp_ajax_frumbik_geo_stats', array($this, 'ajax_get_geo_stats'));
        add_action('wp_ajax_frumbik_maxmind_update', array($this, 'ajax_maxmind_update'));
        add_action('wp_ajax_frumbik_install_native_geoip2', array($this, 'ajax_install_native_geoip2'));
        add_action('wp_ajax_frumbik_uninstall_native_geoip2', array($this, 'ajax_uninstall_native_geoip2'));
        add_action('wp_ajax_frumbik_run_benchmark', array($this, 'ajax_run_benchmark'));
        add_action('wp_ajax_frumbik_test_real_lookup', array($this, 'ajax_test_real_lookup'));
        add_action('wp_ajax_frumbik_reset_performance_metrics', array($this, 'ajax_reset_performance_metrics'));
        add_action('wp_ajax_frumbik_geo_backfill_start', array($this, 'ajax_geo_backfill_start'));

        // Fix submenu highlighting - use earlier hook
        add_action('current_screen', array($this, 'fix_submenu_highlighting'));
        add_filter('parent_file', array($this, 'fix_parent_file'));
        add_filter('submenu_file', array($this, 'fix_submenu_file'));
        
        // Get GeoLocation module instance from ModuleManager
        $plugin = \Frumbik\AffiliateHub\Core\Plugin::get_instance();
        if ($plugin && $plugin->modules) {
            $this->geolocation_module = $plugin->modules->get_module('GeoLocation');
        }
        
        // Fallback if module manager is not available
        if (!$this->geolocation_module) {
            try {
                $this->geolocation_module = new \Frumbik\AffiliateHub\Modules\GeoLocation();
            } catch (\Exception $e) {
                // GeoLocation module creation failed
            }
        }
    }
    
    /**
     * Fix submenu highlighting for GeoLocation page
     */
    public function fix_submenu_highlighting() {
        global $submenu_file, $parent_file;
        
        // Check if we're on the geolocation page
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin menu highlighting, no data modification.
        if (isset($_GET['post_type']) && $_GET['post_type'] === 'affiliate_hub_link' &&
            isset($_GET['page']) && $_GET['page'] === 'frumbik-geolocation') {
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            $parent_file = 'frumbik-affiliate-hub';
            $submenu_file = 'frumbik-geolocation';
        }
    }

    /**
     * Fix parent file for menu highlighting
     */
    public function fix_parent_file($parent_file) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin menu highlighting, no data modification.
        if (isset($_GET['post_type']) && $_GET['post_type'] === 'affiliate_hub_link' &&
            isset($_GET['page']) && $_GET['page'] === 'frumbik-geolocation') {
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            return 'frumbik-affiliate-hub';
        }
        return $parent_file;
    }

    /**
     * Fix submenu file for menu highlighting
     */
    public function fix_submenu_file($submenu_file) {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin menu highlighting, no data modification.
        if (isset($_GET['post_type']) && $_GET['post_type'] === 'affiliate_hub_link' &&
            isset($_GET['page']) && $_GET['page'] === 'frumbik-geolocation') {
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            return 'frumbik-geolocation';
        }
        return $submenu_file;
    }
    
    public function enqueue_admin_scripts($hook) {
        
        // Check if we're on the geolocation page
        $is_geolocation_page = false;
        
        // Method 1: Check hook
        if ($hook === 'frumbik_link_page_frumbik-geolocation') {
            $is_geolocation_page = true;
        }
        
        // Method 2: Check GET parameters
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection for script enqueuing, no data modification.
        if (isset($_GET['post_type']) && $_GET['post_type'] === 'affiliate_hub_link' &&
            isset($_GET['page']) && $_GET['page'] === 'frumbik-geolocation') {
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            $is_geolocation_page = true;
        }
        
        // Method 3: Check current screen
        if (function_exists('get_current_screen')) {
            $screen = get_current_screen();
            if ($screen && ($screen->id === 'affiliate-hub_page_frumbik-geolocation' || 
                           $screen->id === 'frumbik_link_page_frumbik-geolocation')) {
                $is_geolocation_page = true;
            }
        }
        
        
        if (!$is_geolocation_page) {
            return;
        }
        
        
        // jsvectormap CSS
        wp_enqueue_style(
            'jsvectormap',
            FRUMBIK_URL . 'assets/css/jsvectormap.min.css',
            array(),
            '1.7.0'
        );

        // jsvectormap JS
        wp_enqueue_script(
            'jsvectormap',
            FRUMBIK_URL . 'assets/js/jsvectormap.min.js',
            array(),
            '1.7.0',
            true
        );

        // jsvectormap world map data
        wp_enqueue_script(
            'jsvectormap-world',
            FRUMBIK_URL . 'assets/js/jsvectormap-world.js',
            array('jsvectormap'),
            '1.7.0',
            true
        );

        wp_enqueue_script(
            'frumbik-geo-admin',
            FRUMBIK_URL . 'assets/js/geo-admin.js',
            array('jquery', 'jsvectormap', 'jsvectormap-world'),
            FRUMBIK_VERSION,
            true
        );
        
        $localize_data = array(
            'ajax_url' => esc_url( admin_url('admin-ajax.php') ),
            'nonce' => wp_create_nonce('frumbik_admin_nonce')
        );
        

        wp_localize_script('frumbik-geo-admin', 'frumbikGeo', $localize_data);

        // Enqueue inline styles
        $css = '
            .affiliate-hub-geo-dashboard {
                margin-top: 20px;
            }

            .geo-stats-cards {
                display: grid;
                grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
                gap: 20px;
                margin-bottom: 30px;
            }

            .geo-card {
                background: #fff;
                border: 1px solid #ccd0d4;
                border-radius: 4px;
                overflow: hidden;
            }

            .geo-card.full-width {
                grid-column: 1 / -1;
            }

            .geo-card-header {
                background: #f1f1f1;
                padding: 15px 20px;
                border-bottom: 1px solid #ccd0d4;
            }

            .geo-card-header h3 {
                margin: 0;
                font-size: 16px;
            }

            .geo-card-body {
                padding: 20px;
            }

            .geo-stat-number {
                font-size: 32px;
                font-weight: bold;
                color: #2271b1;
                margin-bottom: 5px;
            }

            .geo-stat-label {
                font-size: 14px;
                color: #666;
                margin-bottom: 10px;
            }

            .geo-stat-meta {
                font-size: 12px;
                color: #999;
            }

            .provider-stats .provider-stat {
                margin-bottom: 10px;
                padding-bottom: 10px;
                border-bottom: 1px solid #eee;
            }

            .provider-stats .provider-stat:last-child {
                border-bottom: none;
                margin-bottom: 0;
            }

            .geo-charts-section,
            .geo-tools-section,
            .geo-activity-section {
                margin-bottom: 30px;
            }

            .geo-tools-section {
                display: grid;
                grid-template-columns: 2fr 1fr;
                gap: 20px;
            }

            .geo-tool {
                margin-bottom: 25px;
                padding-bottom: 25px;
                border-bottom: 1px solid #eee;
            }

            .geo-tool:last-child {
                border-bottom: none;
                margin-bottom: 0;
            }

            .geo-tool h4 {
                margin: 0 0 10px 0;
            }

            .geo-tool p {
                color: #666;
                margin-bottom: 15px;
            }

            .system-status .status-item {
                display: flex;
                align-items: center;
                margin-bottom: 10px;
            }

            .status-indicator {
                display: inline-block;
                width: 12px;
                height: 12px;
                border-radius: 50%;
                margin-right: 10px;
            }

            .status-indicator.active {
                background-color: #46b450;
            }

            .status-indicator.inactive {
                background-color: #dc3232;
            }

            #bulk-enrich-status,
            #cache-cleanup-status {
                margin-top: 15px;
            }

            .notice.inline {
                display: block;
                margin: 10px 0;
                padding: 10px;
            }

            #geo-world-map {
                background: #f8f9fa;
                border-radius: 4px;
            }

            #geo-country-list table {
                width: 100%;
                border-collapse: collapse;
            }

            #geo-country-list th,
            #geo-country-list td {
                padding: 8px 12px;
                text-align: left;
                border-bottom: 1px solid #eee;
            }

            #geo-country-list th {
                font-weight: 600;
                color: #23282d;
            }

            .geo-country-bar {
                height: 8px;
                background: #2271b1;
                border-radius: 4px;
                display: inline-block;
                vertical-align: middle;
            }

            .jvm-tooltip {
                background-color: #1d2327 !important;
                border-radius: 4px;
                font-size: 13px;
                padding: 6px 10px;
            }
        ';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
        wp_add_inline_style('wp-admin', $css);
    }
    
	public function render_admin_page() {
		$stats = $this->geolocation_module->get_statistics();
        ?>
        <div class="wrap">
            <h1><span class="dashicons dashicons-location-alt"></span> <?php esc_html_e('GeoLocation Analytics', 'frumbik-affiliate-hub'); ?></h1>
            
            <div class="affiliate-hub-geo-dashboard">
                <!-- Overview Cards -->
                <div class="geo-stats-cards">
                    <div class="geo-card">
                        <div class="geo-card-header">
                            <h3><?php esc_html_e('Cache Performance', 'frumbik-affiliate-hub'); ?></h3>
                        </div>
                        <div class="geo-card-body">
                            <div class="geo-stat-number"><?php echo esc_html(number_format_i18n($stats['total_cached_ips'] ?? 0)); ?></div>
                            <div class="geo-stat-label"><?php esc_html_e('Cached IP Addresses', 'frumbik-affiliate-hub'); ?></div>
                            <div class="geo-stat-meta">
                                <?php 
                                // translators: %d is the number of expired cache entries
                                printf(esc_html__('%d expired entries', 'frumbik-affiliate-hub'), absint($stats['expired_cache_entries'] ?? 0));
                                ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="geo-card">
                        <div class="geo-card-header">
                            <h3><?php esc_html_e('Data Coverage', 'frumbik-affiliate-hub'); ?></h3>
                        </div>
                        <div class="geo-card-body">
                            <div class="geo-stat-number"><?php echo esc_html(number_format_i18n($stats['clicks_with_geo'] ?? 0)); ?></div>
                            <div class="geo-stat-label"><?php esc_html_e('Clicks with Geo Data', 'frumbik-affiliate-hub'); ?></div>
                            <div class="geo-stat-meta">
                                <?php 
                                $without_geo = $stats['clicks_without_geo'] ?? 0;
                                if ($without_geo > 0) {
                                    // translators: %d is the number of clicks that need geo enrichment
                                    printf(esc_html__('%d clicks need enrichment', 'frumbik-affiliate-hub'), intval($without_geo));
                                } else {
                                    esc_html_e('All clicks have geo data', 'frumbik-affiliate-hub');
                                }
                                ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="geo-card">
                        <div class="geo-card-header">
                            <h3><?php esc_html_e('API Providers', 'frumbik-affiliate-hub'); ?></h3>
                        </div>
                        <div class="geo-card-body">
						<div class="provider-stats">
							<?php foreach ($stats['providers'] ?? array() as $provider_key => $provider_data): ?>
								<div class="provider-stat">
									<strong><?php echo esc_html($provider_data['name'] ?? $provider_key); ?></strong><br>
									<small>
										<?php 
										echo esc_html(number_format_i18n($provider_data['successful_requests'] ?? 0)) . ' / ' .
											 esc_html(number_format_i18n($provider_data['total_requests'] ?? 0)) . ' ' . esc_html__('requests', 'frumbik-affiliate-hub');
										?>
									</small>
								</div>
							<?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Geographic Distribution Map -->
                <div class="geo-charts-section">
                    <div class="geo-card full-width">
                        <div class="geo-card-header">
                            <h3><?php esc_html_e('Geographic Distribution', 'frumbik-affiliate-hub'); ?></h3>
                        </div>
                        <div class="geo-card-body">
                            <div id="geo-world-map" style="width: 100%; height: 420px;"></div>
                            <div id="geo-country-list" style="margin-top: 20px;"></div>
                        </div>
                    </div>
                </div>
                
                <!-- MaxMind Database Status -->
                <div class="geo-maxmind-section">
                    <div class="geo-card full-width">
                        <div class="geo-card-header">
                            <h3><?php esc_html_e('MaxMind GeoLite2 Database (Primary)', 'frumbik-affiliate-hub'); ?></h3>
                        </div>
                        <div class="geo-card-body">
                            <?php $maxmind_status = $this->geolocation_module->get_maxmind_status(); ?>
                            
                            <div class="maxmind-status">
                                <div class="status-indicator <?php echo \esc_attr( $maxmind_status['available'] ? 'status-good' : 'status-error' ); ?>">
                                    <span class="status-dot"></span>
                                    <?php echo esc_html($maxmind_status['message']); ?>
                                </div>
                                
                                <?php if ($maxmind_status['available']): ?>
                                    <div class="maxmind-info">
                                        <p><strong><?php esc_html_e('Database Size:', 'frumbik-affiliate-hub'); ?></strong> <?php echo esc_html($maxmind_status['file_size']); ?></p>
                                        <p><strong><?php esc_html_e('Last Updated:', 'frumbik-affiliate-hub'); ?></strong> <?php echo esc_html( date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $maxmind_status['last_update']) ); ?></p>
                                        <?php if ($maxmind_status['needs_update']): ?>
                                            <p class="maxmind-warning"><?php esc_html_e('⚠️ Database is older than 2 weeks. Consider updating.', 'frumbik-affiliate-hub'); ?></p>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <button id="maxmind-update-btn" class="button">
                                        <?php esc_html_e('Update Database', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                <?php else: ?>
                                    <div class="maxmind-setup">
                                        <p><?php esc_html_e('MaxMind GeoLite2 provides the most accurate and fastest geolocation data.', 'frumbik-affiliate-hub'); ?></p>
                                        <p><?php esc_html_e('To get started:', 'frumbik-affiliate-hub'); ?></p>
                                        <ol>
                                            <li><?php esc_html_e('Register for a free MaxMind account:', 'frumbik-affiliate-hub'); ?> <a href="https://www.maxmind.com/en/geolite2/signup" target="_blank">maxmind.com/signup</a></li>
                                            <li><?php esc_html_e('Generate a license key in your account', 'frumbik-affiliate-hub'); ?></li>
                                            <li><?php esc_html_e('Enter the license key in GeoLocation Settings', 'frumbik-affiliate-hub'); ?></li>
                                            <li><?php esc_html_e('Database will be automatically downloaded (~70MB)', 'frumbik-affiliate-hub'); ?></li>
                                        </ol>
                                        
                                        <div class="notice notice-info inline" style="margin: 15px 0;">
                                            <p><strong><?php esc_html_e('Performance Note:', 'frumbik-affiliate-hub'); ?></strong></p>
                                            <p><?php esc_html_e('The GeoIP2 reader library is bundled with the plugin — no Composer or manual installation is required.', 'frumbik-affiliate-hub'); ?></p>
                                            <p><?php esc_html_e('To enable fast local lookups: (1) enter your MaxMind license key above, and (2) click Download/Update Database to fetch the GeoLite2-City database (~70MB). Until then, the plugin uses the slower API fallback.', 'frumbik-affiliate-hub'); ?></p>
                                        </div>
                                        
                                        <?php if (!$maxmind_status['geoip2_available']): ?>
                                            <div class="notice notice-warning">
                                                <p><?php esc_html_e('⚠️ GeoIP2 PHP library not detected. MaxMind functionality may be limited.', 'frumbik-affiliate-hub'); ?></p>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <a href="<?php echo esc_url( admin_url('admin.php?page=frumbik-unified-settings&tab=geolocation') ); ?>" class="button button-primary">
                                            <?php esc_html_e('Configure MaxMind Settings', 'frumbik-affiliate-hub'); ?>
                                        </a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Auto-installer & Performance Dashboard -->
                <div class="geo-installer-section">
                    <div class="geo-card full-width">
                        <div class="geo-card-header">
                            <h3><?php esc_html_e('Performance & Auto-installer', 'frumbik-affiliate-hub'); ?></h3>
                        </div>
                        <div class="geo-card-body">
                            <?php $auto_installer = $this->geolocation_module->get_auto_installer(); ?>
                            <?php $installer_status = $auto_installer->get_status(); ?>
                            <?php $performance_monitor = $this->geolocation_module->get_performance_monitor(); ?>
                            <?php $performance = $performance_monitor->get_performance_summary(); ?>
                            
                            <div class="installer-status">
                                <div class="status-row">
                                    <div class="status-column">
                                        <h4><?php esc_html_e('Current Mode', 'frumbik-affiliate-hub'); ?></h4>
                                        <div class="mode-indicator <?php echo esc_attr( $installer_status['current_mode'] ); ?>-mode">
                                            <?php if (esc_attr( $installer_status['current_mode'] ) === 'native'): ?>
                                                <span class="dashicons dashicons-yes-alt"></span>
                                                <?php esc_html_e('Native GeoIP2 (Fast)', 'frumbik-affiliate-hub'); ?>
                                            <?php else: ?>
                                                <span class="dashicons dashicons-clock"></span>
                                                <?php esc_html_e('Fallback Mode (Slower)', 'frumbik-affiliate-hub'); ?>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="status-column">
                                        <h4><?php esc_html_e('Performance', 'frumbik-affiliate-hub'); ?></h4>
                                        <?php if ($performance['performance_improvement'] > 0): ?>
                                            <div class="performance-improvement">
                                                <strong><?php echo esc_html($performance['performance_improvement']); ?>%</strong>
                                                <?php esc_html_e('faster with native', 'frumbik-affiliate-hub'); ?>
                                            </div>
                                        <?php endif; ?>
                                        
                                        <div class="response-times">
                                            <?php if ($performance['fallback_avg_time'] > 0): ?>
                                                <div><?php esc_html_e('Fallback:', 'frumbik-affiliate-hub'); ?> <strong><?php echo esc_html(number_format_i18n($performance['fallback_avg_time'], 1)); ?>ms</strong></div>
                                            <?php endif; ?>
                                            <?php if ($performance['native_avg_time'] > 0): ?>
                                                <div><?php esc_html_e('Native:', 'frumbik-affiliate-hub'); ?> <strong><?php echo esc_html(number_format_i18n($performance['native_avg_time'], 1)); ?>ms</strong></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    
                                    <div class="status-column">
                                        <h4><?php esc_html_e('Actions', 'frumbik-affiliate-hub'); ?></h4>
                                        <?php if (!$installer_status['native_installed']): ?>
                                            <button id="install-native-btn" class="button button-primary">
                                                <span class="dashicons dashicons-download"></span>
                                                <?php esc_html_e('Install Native GeoIP2', 'frumbik-affiliate-hub'); ?>
                                            </button>
                                        <?php else: ?>
                                            <button id="uninstall-native-btn" class="button">
                                                <?php esc_html_e('Uninstall Native', 'frumbik-affiliate-hub'); ?>
                                            </button>
                                        <?php endif; ?>
                                        
                                        <button id="run-benchmark-btn" class="button">
                                            <span class="dashicons dashicons-chart-line"></span>
                                            <?php esc_html_e('Run Benchmark', 'frumbik-affiliate-hub'); ?>
                                        </button>
                                        
                                        <button id="test-real-lookup-btn" class="button">
                                            <span class="dashicons dashicons-location"></span>
                                            <?php esc_html_e('Test Real Lookup', 'frumbik-affiliate-hub'); ?>
                                        </button>
                                    </div>
                                </div>
                                
                                <!-- Performance Recommendation -->
                                <?php if ($performance['recommendation']): ?>
                                    <div class="performance-recommendation <?php echo esc_attr($performance['recommendation']['type']); ?>">
                                        <div class="recommendation-content">
                                            <span class="dashicons dashicons-info"></span>
                                            <?php echo esc_html($performance['recommendation']['message']); ?>
                                            
                                            <?php if ($performance['recommendation']['type'] === 'install_native'): ?>
                                                <div class="expected-improvement">
                                                    <strong><?php esc_html_e('Expected improvement: 80-95% faster lookups', 'frumbik-affiliate-hub'); ?></strong>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                <?php endif; ?>
                                
                                <!-- Installation Status -->
                                <div id="installer-status-display"></div>
                                
                                <!-- Benchmark Results -->
                                <div id="benchmark-results" style="display: none;">
                                    <h4><?php esc_html_e('Benchmark Results', 'frumbik-affiliate-hub'); ?></h4>
                                    <canvas id="benchmark-chart" width="400" height="200"></canvas>
                                </div>
                            </div>
                            
                            <!-- Advanced Mode Toggle -->
                            <div class="advanced-mode-toggle">
                                <h4>
                                    <label>
                                        <input type="checkbox" id="advanced-mode-toggle"> 
                                        <?php esc_html_e('Advanced Mode', 'frumbik-affiliate-hub'); ?>
                                    </label>
                                </h4>
                                
                                <div id="advanced-options" style="display: none;">
                                    <div class="advanced-option">
                                        <label for="custom-vendor-dir"><?php esc_html_e('Custom Vendor Directory:', 'frumbik-affiliate-hub'); ?></label>
                                        <input type="text" id="custom-vendor-dir" value="<?php echo esc_attr(FRUMBIK_PATH . 'vendor/'); ?>" class="regular-text">
                                        <p class="description"><?php esc_html_e('Custom path for GeoIP2 library installation', 'frumbik-affiliate-hub'); ?></p>
                                    </div>
                                    
                                    <div class="advanced-option">
                                        <label>
                                            <input type="checkbox" id="verbose-logging"> 
                                            <?php esc_html_e('Verbose Installation Logging', 'frumbik-affiliate-hub'); ?>
                                        </label>
                                        <p class="description"><?php esc_html_e('Enable detailed logging during installation process', 'frumbik-affiliate-hub'); ?></p>
                                    </div>
                                    
                                    <div class="advanced-option">
                                        <button id="reset-performance-metrics" class="button">
                                            <?php esc_html_e('Reset Performance Metrics', 'frumbik-affiliate-hub'); ?>
                                        </button>
                                        <p class="description"><?php esc_html_e('Clear all collected performance data', 'frumbik-affiliate-hub'); ?></p>
                                    </div>

                                    <div class="advanced-option">
                                        <button id="geo-backfill-btn" class="button">
                                            <?php esc_html_e('Re-enrich Geo Data', 'frumbik-affiliate-hub'); ?>
                                        </button>
                                        <p class="description"><?php esc_html_e('Repair clicks stored with missing or fallback locations (runs in the background).', 'frumbik-affiliate-hub'); ?></p>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <div class="geo-tools-section">
                    <div class="geo-card">
                        <div class="geo-card-header">
                            <h3><?php esc_html_e('System Status', 'frumbik-affiliate-hub'); ?></h3>
                        </div>
                        <div class="geo-card-body">
                            <div class="system-status">
                                <div class="status-item">
                                    <span class="status-indicator <?php echo \esc_attr( \get_option(Constants::OPTION_ENABLE_GEOLOCATION, '1') ? 'active' : 'inactive' ); ?>"></span>
                                    <strong><?php esc_html_e('GeoLocation Module:', 'frumbik-affiliate-hub'); ?></strong>
                                    <?php echo get_option(Constants::OPTION_ENABLE_GEOLOCATION, '1') ? esc_html__('Enabled', 'frumbik-affiliate-hub') : esc_html__('Disabled', 'frumbik-affiliate-hub'); ?>
                                </div>
                                
                                <div class="status-item">
                                    <span class="status-indicator <?php echo \esc_attr( \get_option(Constants::OPTION_ANONYMIZE_IP, false) ? 'active' : 'inactive' ); ?>"></span>
                                    <strong><?php esc_html_e('IP Anonymization:', 'frumbik-affiliate-hub'); ?></strong>
                                    <?php echo get_option(Constants::OPTION_ANONYMIZE_IP, false) ? esc_html__('Enabled (GDPR)', 'frumbik-affiliate-hub') : esc_html__('Disabled', 'frumbik-affiliate-hub'); ?>
                                </div>
                                
                                <div class="status-item">
                                    <span class="status-indicator active"></span>
                                    <strong><?php esc_html_e('Primary Provider:', 'frumbik-affiliate-hub'); ?></strong>
                                    <?php echo esc_html(get_option('frumbik_geo_primary_provider', 'ipapi_co')); ?>
                                </div>
                                
                                <div class="status-item">
                                    <span class="status-indicator active"></span>
                                    <strong><?php esc_html_e('Cache Tables:', 'frumbik-affiliate-hub'); ?></strong>
                                    <?php 
                                    global $wpdb;
                                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table existence check.
                                    $table_exists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $wpdb->prefix . 'affiliate_hub_geo_cache' ) );
                                    echo $table_exists ? esc_html__('Created', 'frumbik-affiliate-hub') : esc_html__('Missing', 'frumbik-affiliate-hub');
                                    ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Recent Activity -->
                <div class="geo-activity-section">
                    <div class="geo-card full-width">
                        <div class="geo-card-header">
                            <h3><?php esc_html_e('Recent Geolocation Activity', 'frumbik-affiliate-hub'); ?></h3>
                        </div>
                        <div class="geo-card-body">
                            <table class="wp-list-table widefat fixed striped">
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('IP Address', 'frumbik-affiliate-hub'); ?></th>
                                        <th><?php esc_html_e('Location', 'frumbik-affiliate-hub'); ?></th>
                                        <th><?php esc_html_e('Provider', 'frumbik-affiliate-hub'); ?></th>
                                        <th><?php esc_html_e('Cached At', 'frumbik-affiliate-hub'); ?></th>
                                        <th><?php esc_html_e('Expires', 'frumbik-affiliate-hub'); ?></th>
                                    </tr>
                                </thead>
                                <tbody id="recent-geo-activity">
                                    <?php $this->render_recent_activity(); ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    private function render_recent_activity() {
        global $wpdb;
        
        $table_cache = $wpdb->prefix . 'affiliate_hub_geo_cache';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only display of recent geolocation activity.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT ip_address, country_name, city, provider_used, cached_at, expires_at
                FROM %i
                ORDER BY cached_at DESC
                LIMIT 10",
                $table_cache
            )
        );

        if (empty($results)) {
            echo '<tr><td colspan="5">' . esc_html__('No geolocation activity yet.', 'frumbik-affiliate-hub') . '</td></tr>';
            return;
        }
        
        foreach ($results as $row) {
            echo '<tr>';
            echo '<td>' . esc_html($row->ip_address) . '</td>';
            echo '<td>' . esc_html($row->country_name . ($row->city ? ', ' . $row->city : '')) . '</td>';
            echo '<td>' . esc_html($row->provider_used) . '</td>';
            echo '<td>' . esc_html($row->cached_at) . '</td>';
            echo '<td>' . esc_html($row->expires_at) . '</td>';
            echo '</tr>';
        }
    }
    
    public function ajax_get_geo_stats() {
        // More lenient nonce check - try both methods with proper sanitization
        $nonce_valid = false;
        if (isset($_POST['nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
            if (\wp_verify_nonce($nonce, 'frumbik_admin_nonce')) {
                $nonce_valid = true;
            }
        } elseif (isset($_POST['_wpnonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['_wpnonce']));
            if (\wp_verify_nonce($nonce, 'frumbik_admin_nonce')) {
                $nonce_valid = true;
            }
        }
        
        if ( ! $nonce_valid ) {
            wp_send_json_error( array( 'message' => 'Security check failed.' ), 403 );
            return;
        }

        if ( ! \current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Access denied.' ), 403 );
            return;
        }
        
        try {
            global $wpdb;
            $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
            
            // Check if table exists
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table existence check.
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_clicks));
            if (!$table_exists) {
                \wp_send_json_success(array('countries' => array()));
                return;
            }
            
            // Get country distribution (same format as Enhanced Analytics)
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Aggregation query for geo stats AJAX response.
            $countries = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT
                        country_code,
                        MAX(NULLIF(country, '')) as country,
                        COUNT(*) as clicks
                    FROM %i
                    WHERE country_code != '' AND country_code IS NOT NULL
                    GROUP BY country_code
                    ORDER BY clicks DESC",
                    $table_clicks
                )
            );
            
            if ($wpdb->last_error) {
                \wp_send_json_success(array('countries' => array()));
                return;
            }
            
            // Format data same as Enhanced Analytics
            $formatted_countries = array();
            foreach ($countries as $country) {
                $formatted_countries[] = array(
                    'code' => strtoupper( $country->country_code ),
                    'name' => $country->country ?? '',
                    'clicks' => (int) $country->clicks,
                );
            }
            
            $chart_data = array(
                'countries' => $formatted_countries
            );
            
            \wp_send_json_success($chart_data);
            
        } catch (\Exception $e) {
            // Return empty data instead of error to prevent JS console errors
            \wp_send_json_success(array('countries' => array()));
        }
    }
    
    /**
     * AJAX handler for MaxMind database update
     */
    public function ajax_maxmind_update() {
        check_ajax_referer('frumbik_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        require_once FRUMBIK_PATH . 'includes/Modules/MaxMindManager.php';
        $maxmind_manager = new \Frumbik\AffiliateHub\Modules\MaxMindManager();
        
        $result = $maxmind_manager->update_database();
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success(array(
                'message' => esc_html__('MaxMind database updated successfully', 'frumbik-affiliate-hub'),
                'status' => $this->geolocation_module->get_maxmind_status()
            ));
        }
    }
    
    /**
     * AJAX handler for native GeoIP2 installation
     */
    public function ajax_install_native_geoip2() {
        
        try {
            check_ajax_referer('frumbik_admin_nonce', 'nonce');

            if (!current_user_can('manage_options')) {
                wp_send_json_error('Insufficient permissions');
                return;
            }

            if (!$this->geolocation_module) {
                wp_send_json_error('GeoLocation module not available');
                return;
            }

            $auto_installer = $this->geolocation_module->get_auto_installer();
            if (!$auto_installer) {
                wp_send_json_error('Auto installer not available');
                return;
            }

            $result = $auto_installer->install();

            if ($result['success']) {
                wp_send_json_success($result);
            } else {
                wp_send_json_error($result['message'] ?? 'Installation failed');
            }
        } catch (\Exception $e) {
            wp_send_json_error('Installation failed: ' . $e->getMessage());
        } catch (\Error $e) {
            wp_send_json_error('Installation failed (PHP Error): ' . $e->getMessage());
        } catch (\Throwable $e) {
            wp_send_json_error('Installation failed (Throwable): ' . $e->getMessage());
        }
    }
    
    /**
     * AJAX handler for native GeoIP2 uninstallation
     */
    public function ajax_uninstall_native_geoip2() {
        check_ajax_referer('frumbik_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        $auto_installer = $this->geolocation_module->get_auto_installer();
        $result = $auto_installer->uninstall();
        
        if ($result['success']) {
            wp_send_json_success($result);
        } else {
            wp_send_json_error($result['message']);
        }
    }
    
    /**
     * AJAX handler for benchmark test
     */
    public function ajax_run_benchmark() {
        
        check_ajax_referer('frumbik_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $performance_monitor = $this->geolocation_module->get_performance_monitor();
            if (!$performance_monitor) {
                wp_send_json_error('Performance monitor not available');
                return;
            }
            
            $results = $performance_monitor->run_benchmark();

            wp_send_json_success(array(
                'message' => esc_html__('Benchmark completed successfully', 'frumbik-affiliate-hub'),
                'results' => $results
            ));
            
        } catch (\Error $e) {
            wp_send_json_success(array(
                'message' => 'Benchmark completed with system errors',
                'results' => array(
                    'error' => 'GeoIP2 library compatibility issue',
                    'details' => 'Class loading failed - check autoloader configuration',
                    'native_performance' => 'N/A - system error',
                    'fallback_performance' => 'Available'
                )
            ));
        } catch (\Exception $e) {
            wp_send_json_error('Benchmark failed: ' . $e->getMessage());
        }
    }
    
    /**
     * AJAX handler for testing real geolocation lookup (not benchmark)
     */
    public function ajax_test_real_lookup() {
        // More lenient nonce check - try both methods with proper sanitization
        $nonce_valid = false;
        if (isset($_POST['nonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['nonce']));
            if (\wp_verify_nonce($nonce, 'frumbik_admin_nonce')) {
                $nonce_valid = true;
            }
        } elseif (isset($_POST['_wpnonce'])) {
            $nonce = sanitize_text_field(wp_unslash($_POST['_wpnonce']));
            if (\wp_verify_nonce($nonce, 'frumbik_admin_nonce')) {
                $nonce_valid = true;
            }
        }
        
        if (!$nonce_valid) {
            \wp_send_json_error( array( 'message' => \__( 'Security check failed.', 'frumbik-affiliate-hub' ) ), 403 );
            return;
        }
        
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error( array( 'message' => \__( 'Insufficient permissions.', 'frumbik-affiliate-hub' ) ), 403 );
            return;
        }
        
        if (!$this->geolocation_module) {
            \wp_send_json_success(array(
                'message' => 'Test completed (module not available)',
                'results' => array()
            ));
            return;
        }
        
        try {
            // Test IPs for real geolocation lookup - use less common IPs to avoid cache hits
            $test_ips = [
                '157.240.1.1',    // Facebook IP
                '31.13.64.1',     // Meta IP
                '142.250.80.1',   // Google IP (different range)
                '185.199.108.1'   // GitHub IP
            ];
            
            $results = [];
            
            foreach ($test_ips as $ip) {
                // Clear cache for this IP to force fresh lookup
                $cache_key = 'geo_' . md5($ip);
                \wp_cache_delete($cache_key, 'frumbik_geo');
                
                // Also clear database cache
                global $wpdb;
                $table_cache = $wpdb->prefix . 'affiliate_hub_geo_cache';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct delete from custom geo cache table.
                $wpdb->delete($table_cache, array('ip_address' => $ip));

                // This calls get_location_data() which should trigger performance monitoring
                $geo_data = $this->geolocation_module->get_location_data($ip, 'admin_test');
                
                $results[$ip] = [
                    'success' => !empty($geo_data),
                    'country' => $geo_data['country'] ?? 'Unknown',
                    'city' => $geo_data['city'] ?? 'Unknown'
                ];
                
            }

            \wp_send_json_success(array(
                'message' => \esc_html__('Real lookup test completed successfully', 'frumbik-affiliate-hub'),
                'results' => $results
            ));
            
        } catch (\Exception $e) {
            \wp_send_json_success(array(
                'message' => 'Test completed with errors: ' . $e->getMessage(),
                'results' => array()
            ));
        }
    }
    
    /**
     * AJAX handler for resetting performance metrics
     */
    public function ajax_reset_performance_metrics() {
        check_ajax_referer('frumbik_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }

        $performance_monitor = $this->geolocation_module->get_performance_monitor();
        $result = $performance_monitor->reset_metrics();

        wp_send_json_success($result);
    }

    /**
     * AJAX: start the geo backfill (repairs click rows stored with missing or
     * fabricated fallback geo data). Processes the first batch immediately and
     * schedules follow-up batches via wp-cron.
     */
    public function ajax_geo_backfill_start() {
        check_ajax_referer('frumbik_admin_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }

        if ( ! $this->geolocation_module ) {
            wp_send_json_error('GeoLocation module unavailable');
        }

        // First batch runs synchronously so the admin sees immediate progress;
        // remaining batches self-schedule on the frumbik_geo_backfill hook.
        $this->geolocation_module->run_geo_backfill_batch();

        wp_send_json_success(array(
            'message' => __('Geo re-enrichment started. Remaining clicks are processed in the background.', 'frumbik-affiliate-hub'),
        ));
    }
}






