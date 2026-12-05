<?php

namespace Frumbik\AffiliateHub\Admin;

/**
 * Unified Settings System for Affiliate Hub
 * Industry-standard horizontal tabs with responsive design
 *
 * @package AffiliateHub
 * @subpackage Admin
 */

// Import WordPress functions
use function sanitize_text_field;
use function wp_unslash;
use function esc_html;
use function esc_html__;
use function wp_verify_nonce;

// Ensure Constants is loaded
require_once dirname(dirname(__FILE__)) . '/Core/Constants.php';
use Frumbik\AffiliateHub\Core\Constants;

if (!defined('ABSPATH')) {
    exit;
}

class UnifiedSettings {
    
    /**
     * Static test method for debugging
     */
    public static function static_test_callback() {
        echo '<div class="wrap">';
        echo '<h1>Static Method Test Works!</h1>';
        echo '<p>This proves static method callbacks work fine.</p>';
        echo '<p>Time: ' . esc_html( gmdate('Y-m-d H:i:s') ) . '</p>';
        echo '</div>';
    }
    
    /**
     * Simple instance method test
     */
    public function simple_test_callback() {
        echo '<div class="wrap">';
        echo '<h1>Simple Instance Method Works!</h1>';
        echo '<p>This proves instance method callbacks work fine.</p>';
        echo '<p>Time: ' . esc_html( gmdate('Y-m-d H:i:s') ) . '</p>';
        echo '</div>';
    }
    
    /**
     * Available settings tabs
     * @var array
     */
    private $tabs = [];
    
    /**
     * Current active tab
     * @var string
     */
    private $current_tab = 'general';
    
    /**
     * Tab instances
     * @var array
     */
    private $tab_instances = [];
    
    /**
     * Constructor
     */
    public function __construct() {
        
        // Set global instance for callback function
        global $frumbik_unified_settings_instance;
        $frumbik_unified_settings_instance = $this;
        
        $this->init_tabs();
        $this->init_hooks();
    }
    
    /**
     * Get debug log directory (WordPress.org compliant)
     * Uses wp_upload_dir() instead of plugin directory
     */
    private function get_debug_log_dir() {
        $upload_dir = wp_upload_dir();
        $debug_dir = $upload_dir['basedir'] . '/affiliate-hub/debug-logs';
        
        // Create directory if it doesn't exist
        if (!file_exists($debug_dir)) {
            wp_mkdir_p($debug_dir);
        }
        
        return $debug_dir;
    }
    
    /**
     * Initialize tabs configuration
     */
    private function init_tabs() {
        $this->tabs = [
            'modules' => [
                'label' => esc_html__('Modules', 'frumbik-affiliate-hub'),
                'icon' => 'admin-plugins',
                'description' => esc_html__('Enable/disable plugin modules', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\ModulesTab'
            ],
            'general' => [
                'label' => esc_html__('General', 'frumbik-affiliate-hub'),
                'icon' => 'admin-settings', 
                'description' => esc_html__('Basic plugin settings', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\GeneralTab'
            ],
            'links' => [
                'label' => esc_html__('Links', 'frumbik-affiliate-hub'),
                'icon' => 'admin-links',
                'description' => esc_html__('Link behavior and redirects', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\LinksTab'
            ],
            'analytics' => [
                'label' => esc_html__('Analytics', 'frumbik-affiliate-hub'),
                'icon' => 'chart-bar',
                'description' => esc_html__('Tracking and analytics configuration', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\AnalyticsTab'
            ],
            'geolocation' => [
                'label' => esc_html__('GeoLocation', 'frumbik-affiliate-hub'),
                'icon' => 'location-alt',
                'description' => esc_html__('Geographic tracking settings', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\GeolocationTab'
            ],
            'autolinker' => [
                'label' => esc_html__('Autolinker', 'frumbik-affiliate-hub'),
                'icon' => 'editor-insertmore',
                'description' => esc_html__('Keywords autolinker configuration', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\AutolinkerTab'
            ],
            'linkscanner' => [
                'label' => esc_html__('Link Scanner', 'frumbik-affiliate-hub'),
                'icon' => 'search',
                'description' => esc_html__('Broken link detection settings', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\LinkScannerTab'
            ],
            'performance' => [
                'label' => esc_html__('Performance', 'frumbik-affiliate-hub'),
                'icon' => 'performance',
                'description' => esc_html__('Performance optimization settings', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\PerformanceTab'
            ],
            'health' => [
                'label' => esc_html__('Health', 'frumbik-affiliate-hub'),
                'icon' => 'heart',
                'description' => esc_html__('System health monitoring', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\HealthTab'
            ],
            'amazon' => [
                'label' => esc_html__('Amazon', 'frumbik-affiliate-hub'),
                'icon' => 'cart',
                'description' => esc_html__('Amazon Products integration settings', 'frumbik-affiliate-hub'),
                'class' => 'Frumbik\\AffiliateHub\\Admin\\Settings\\AmazonTab'
            ]
        ];
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        // Menu is registered in Admin.php to ensure proper parent menu structure
        // DISABLED: add_action('admin_menu', [$this, 'add_admin_menu']);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_admin_scripts']);
        add_action('admin_init', [$this, 'init_settings']);
        
        // AJAX handlers moved to Admin.php for earlier registration
        // DISABLED: add_action('wp_ajax_frumbik_save_modules', [$this, 'ajax_save_modules']);
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        
        // Debug: Check if method exists
        if (method_exists($this, 'render_settings_page')) {
        } else {
        }
        
        // ALWAYS add as main menu item to avoid conflicts
        $hook = add_options_page(
            esc_html__('Affiliate Hub Settings', 'frumbik-affiliate-hub'),
            esc_html__('Affiliate Hub', 'frumbik-affiliate-hub'),
            'manage_options',
            'frumbik-unified-settings',
            'frumbik_unified_settings_page'
        );
        
        
        // Add hook to detect when page is loaded
        if ($hook) {
            $hook_name = $hook; // Capture for closure
            add_action('load-' . $hook, function() use ($hook_name) {
            });
            
            // Add more specific debugging for current_screen
            add_action('current_screen', function($screen) use ($hook_name) {
                if ($screen && $screen->id === $hook_name) {
                }
            });
        }
        
        // Add global admin_init hook to debug all page loads
        add_action('admin_init', function() {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection for debugging, no data modification.
            if (isset($_GET['page']) && $_GET['page'] === 'frumbik-unified-settings') {
            }
        });
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts($hook) {
        // Only load on our settings page
        if (strpos($hook, 'frumbik-unified-settings') === false) {
            return;
        }
        
        // Enqueue WordPress admin styles only
        wp_enqueue_style('wp-admin');
        
        // Note: External CSS/JS files removed - using inline styles in templates
        // This prevents 404 errors for non-existent assets

        // Register base script handle for inline scripts
        wp_register_script('frumbik-unified-settings-inline', '', ['jquery'], FRUMBIK_VERSION, true);
        wp_enqueue_script('frumbik-unified-settings-inline');

        // Register base style handle for inline styles
        wp_register_style('frumbik-unified-settings-inline', '', [], FRUMBIK_VERSION);
        wp_enqueue_style('frumbik-unified-settings-inline');

        // Localize script for any future AJAX needs
        wp_localize_script('frumbik-unified-settings-inline', 'frumbikSettings', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('frumbik_settings_nonce'),
            'strings' => [
                'saving' => esc_html__('Saving...', 'frumbik-affiliate-hub'),
                'saved' => esc_html__('Settings saved!', 'frumbik-affiliate-hub'),
                'error' => esc_html__('Error saving settings.', 'frumbik-affiliate-hub'),
                'confirm_disable' => esc_html__('Are you sure you want to disable this module?', 'frumbik-affiliate-hub'),
                'dependency_warning' => esc_html__('This module is required by other enabled modules.', 'frumbik-affiliate-hub'),
                'dep_disable_warning' => esc_html__('Disabling this module will affect the following dependent modules:', 'frumbik-affiliate-hub'),
                'dep_enable_warning' => esc_html__('This module requires the following modules to be enabled first:', 'frumbik-affiliate-hub'),
                'affected_modules' => esc_html__('Affected modules:', 'frumbik-affiliate-hub'),
                'dep_note' => esc_html__('Note:', 'frumbik-affiliate-hub'),
                'dep_satisfied' => esc_html__('All required dependencies are already satisfied.', 'frumbik-affiliate-hub'),
            ]
        ]);

        // Add inline styles for unified settings
        $this->enqueue_unified_styles();
    }

    /**
     * Enqueue unified settings styles
     */
    private function enqueue_unified_styles() {
        $css = '
        .frumbik-unified-settings .nav-tab-wrapper {
            border-bottom: 1px solid #ccd0d4;
            margin: 0 0 20px 0;
        }

        .frumbik-unified-settings .nav-tab {
            position: relative;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 12px 16px;
            text-decoration: none;
            border: 1px solid transparent;
            border-bottom: none;
            background: #f1f1f1;
            color: #646970;
            font-weight: 500;
        }

        .frumbik-unified-settings .nav-tab:hover {
            background: #fff;
            color: #2271b1;
        }

        .frumbik-unified-settings .nav-tab-active {
            background: #fff;
            color: #1d2327;
            border-color: #ccd0d4;
            border-bottom-color: #fff;
            margin-bottom: -1px;
        }

        .frumbik-unified-settings .nav-tab .dashicons {
            font-size: 16px;
            width: 16px;
            height: 16px;
        }

        .frumbik-unified-settings .tab-content {
            background: #fff;
            border: 1px solid #ccd0d4;
            border-top: none;
            padding: 20px;
            min-height: 400px;
        }

        .frumbik-unified-settings .tab-header {
            margin-bottom: 20px;
            padding-bottom: 15px;
            border-bottom: 1px solid #dcdcde;
        }

        .frumbik-unified-settings .tab-header h2 {
            margin: 0 0 8px 0;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 20px;
            font-weight: 600;
        }

        .frumbik-unified-settings .tab-header .description {
            margin: 0;
            color: #646970;
            font-size: 14px;
        }

        .affiliate-hub-grid-2col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 20px;
            margin-bottom: 20px;
        }

        /* Responsive Design */
        @media screen and (max-width: 768px) {
            .frumbik-unified-settings .nav-tab-wrapper {
                display: flex;
                flex-wrap: wrap;
            }

            .frumbik-unified-settings .nav-tab {
                flex: 1;
                min-width: calc(50% - 2px);
                justify-content: center;
            }

            .frumbik-unified-settings .nav-tab span.dashicons {
                display: none;
            }
        }

        @media screen and (max-width: 480px) {
            .frumbik-unified-settings .nav-tab {
                min-width: 100%;
                text-align: center;
            }

            .affiliate-hub-grid-2col {
                grid-template-columns: 1fr;
            }
        }';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
        wp_add_inline_style('frumbik-unified-settings-inline', $css);
    }
    
    /**
     * Initialize settings
     */
    public function init_settings() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab routing check, no data modification.
        $this->current_tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'general';
        
        // Validate tab exists
        if (!array_key_exists($this->current_tab, $this->tabs)) {
            $this->current_tab = 'general';
        }
        
        // Initialize current tab instance
        $this->init_current_tab();
    }
    
    /**
     * Initialize current tab instance
     */
    private function init_current_tab() {
        $tab_config = $this->tabs[$this->current_tab];
        $tab_class = $tab_config['class'];
        
        if (class_exists($tab_class)) {
            $this->tab_instances[$this->current_tab] = new $tab_class();
        }
    }
    
    /**
     * Get current tab instance
     */
    private function get_current_tab_instance() {
        return $this->tab_instances[$this->current_tab] ?? null;
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        // Check user permissions first
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'frumbik-affiliate-hub'));
        }

        // Handle form submission - verify nonce FIRST before accessing POST data
        if (!empty($_POST) && current_user_can('manage_options')) {
            // Verify nonce immediately - die on failure (check_admin_referer dies by default)
            check_admin_referer('frumbik_settings_' . $this->current_tab, 'frumbik_settings_nonce');

            // Process the form submission
            $this->handle_form_submission();
        }
        
        ?>
        <div class="wrap frumbik-unified-settings">
            <h1><?php esc_html_e('Affiliate Hub Settings', 'frumbik-affiliate-hub'); ?></h1>

            <!-- Display admin notices -->
            <?php \settings_errors('frumbik_settings'); ?>
            
            <!-- Tab Navigation -->
            <nav class="nav-tab-wrapper wp-clearfix" role="tablist">
                <?php $this->render_tab_navigation(); ?>
            </nav>
            
            <!-- Tab Content -->
            <div class="tab-content" role="tabpanel" id="tabpanel-<?php echo esc_attr($this->current_tab); ?>" aria-labelledby="tab-<?php echo esc_attr($this->current_tab); ?>">
                <?php $this->render_current_tab_content(); ?>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render tab navigation
     */
    private function render_tab_navigation() {
        foreach ($this->tabs as $tab_key => $tab_config) {
            $is_active = ($tab_key === $this->current_tab);
            $url = add_query_arg([
                'page' => 'frumbik-unified-settings',
                'tab' => $tab_key
            ], admin_url('admin.php'));
            
            printf(
                '<a href="%s" class="nav-tab%s" id="tab-%s" data-tab="%s" role="tab" aria-selected="%s" aria-controls="tabpanel-%s">
                    <span class="dashicons dashicons-%s"></span>
                    %s
                </a>',
                esc_url($url),
                $is_active ? ' nav-tab-active' : '',
                esc_attr($tab_key),
                esc_attr($tab_key),
                $is_active ? 'true' : 'false',
                esc_attr($tab_key),
                esc_attr($tab_config['icon']),
                esc_html($tab_config['label'])
            );
        }
    }
    
    /**
     * Render current tab content
     */
    private function render_current_tab_content() {
        $tab_instance = $this->get_current_tab_instance();
        $tab_config = $this->tabs[$this->current_tab];
        
        echo '<div class="tab-content-wrapper">';
        
        // Tab header with description
        printf(
            '<div class="tab-header">
                <h2><span class="dashicons dashicons-%s"></span> %s</h2>
                <p class="description">%s</p>
            </div>',
            esc_attr($tab_config['icon']),
            esc_html($tab_config['label']),
            esc_html($tab_config['description'])
        );
        
        // Tab content form
        echo '<form method="post" action="">';
        wp_nonce_field('frumbik_settings_' . $this->current_tab, 'frumbik_settings_nonce');
        
        if ($tab_instance && method_exists($tab_instance, 'render')) {
            $tab_instance->render();
        } else {
            $this->render_placeholder_content();
        }
        
        // Save button - hide for modules tab since it has auto-save
        if ($this->current_tab !== 'modules') {
            printf(
                '<p class="submit">
                    <input type="submit" name="submit" class="button-primary" value="%s" />
                </p>',
                esc_attr(__('Save Settings', 'frumbik-affiliate-hub'))
            );
        } else {
            // For modules tab, show auto-save info instead
            echo '<p class="submit" style="opacity: 0.7; font-style: italic;">';
            echo '<span class="dashicons dashicons-info" style="margin-right: 5px;"></span>';
            echo esc_html__('Module settings are saved automatically when you toggle them.', 'frumbik-affiliate-hub');
            echo '</p>';
        }
        
        echo '</form>';
        echo '</div>';
    }
    
    /**
     * Render error content for tabs that failed to load
     */
    private function render_placeholder_content() {
        echo '<div class="notice notice-error"><p>';
        esc_html_e( 'This settings tab could not be loaded. Please try deactivating and reactivating the plugin.', 'frumbik-affiliate-hub' );
        echo '</p></div>';
    }
    
    /**
     * Handle form submission
     */
    private function handle_form_submission() {
        $tab_instance = $this->get_current_tab_instance();
        
        // Detect AJAX request
        $is_ajax = false;

        // Method 1: Standard X-Requested-With
        if (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
            strtolower(sanitize_text_field(wp_unslash($_SERVER['HTTP_X_REQUESTED_WITH']))) === 'xmlhttprequest') {
            $is_ajax = true;
        }

        // Method 2: Custom header check
        if (!$is_ajax && function_exists('getallheaders')) {
            $headers = getallheaders();
            if (isset($headers['X-Requested-With']) &&
                strtolower($headers['X-Requested-With']) === 'xmlhttprequest') {
                $is_ajax = true;
            }
        }

        // Method 3: Check for JSON content type expectation
        if (!$is_ajax && isset($_SERVER['HTTP_ACCEPT']) &&
            strpos(sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT'])), 'application/json') !== false) {
            $is_ajax = true;
        }

        // Method 4: Check for custom AJAX flag
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in render_settings_page() at line 424 before calling this method.
        if (!$is_ajax && isset($_POST['ajax_request']) && $_POST['ajax_request'] === '1') {
            $is_ajax = true;
        }

        if ($tab_instance && method_exists($tab_instance, 'save')) {
            // Pass null to let tab extract only the fields it needs from $_POST
            // instead of passing entire $_POST array
            $result = $tab_instance->save(null);
            
            if ($result) {
                if ($is_ajax) {
                    // Send JSON response for AJAX
                    wp_send_json_success([
                        'message' => esc_html__('Settings saved successfully!', 'frumbik-affiliate-hub')
                    ]);
                } else {
                    // Standard form submission - show admin notice and redirect
                    \add_settings_error(
                        'frumbik_settings',
                        'settings_saved',
                        esc_html__('Settings saved successfully!', 'frumbik-affiliate-hub'),
                        'success'
                    );
                    
                    // Redirect to prevent resubmission
                    $redirect_url = \add_query_arg([
                        'page' => 'frumbik-unified-settings',
                        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab routing for redirect URL, no data modification.
                        'tab' => isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : 'modules',
                        'settings-updated' => 'true'
                    ], \admin_url('admin.php'));
                    
                    \wp_safe_redirect($redirect_url);
                    exit;
                }
            } else {
                if ($is_ajax) {
                    // Send JSON error response for AJAX
                    wp_send_json_error([
                        'message' => esc_html__('Error saving settings. Please try again.', 'frumbik-affiliate-hub')
                    ]);
                } else {
                    // Standard form submission - show admin notice
                    \add_settings_error(
                        'frumbik_settings',
                        'settings_error',
                        esc_html__('Error saving settings. Please try again.', 'frumbik-affiliate-hub'),
                        'error'
                    );
                }
            }
        }
    }
}

/**
 * Global callback function for UnifiedSettings menu item
 * Required for WordPress admin menu registration
 */
function frumbik_unified_settings_page() {
    global $frumbik_unified_settings_instance;
    
    if ($frumbik_unified_settings_instance && method_exists($frumbik_unified_settings_instance, 'render_settings_page')) {
        $frumbik_unified_settings_instance->render_settings_page();
    } else {
        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Settings Error', 'frumbik-affiliate-hub') . '</h1>';
        echo '<p>' . esc_html__('UnifiedSettings instance not available. Please contact support.', 'frumbik-affiliate-hub') . '</p>';
        echo '</div>';
    }
}





