<?php

namespace Frumbik\AffiliateHub\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Admin functionality
 *
 * @package AffiliateHub
 * @subpackage Core
 */

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Admin class for handling admin-side functionality
 */
class Admin {
    
    /**
     * Settings instance
     *
     * @var Settings
     */
    private $settings;
    
    /**
     * UnifiedSettings instance
     *
     * @var \Frumbik\AffiliateHub\Admin\UnifiedSettings
     */
    private $unified_settings;
    
    /**
     * MetaBoxes instance
     *
     * @var MetaBoxes
     */
    private $meta_boxes;
    
    /**
     * GeoLocationAdmin instance
     *
     * @var \Frumbik\AffiliateHub\Admin\GeoLocationAdmin
     */
    private $geo_admin;

    /**
     * SetupWizard instance
     *
     * @var \Frumbik\AffiliateHub\Admin\SetupWizard|null
     */
    private $setup_wizard;

    /**
     * Constructor
     */
    public function __construct() {
        $this->init();
    }
    
    /**
     * Initialize admin functionality
     */
    private function init() {
        // Show admin notices first
        add_action('admin_notices', array($this, 'show_admin_notices'));

        // Initialize Setup Wizard (handles its own hooks).
        require_once dirname( dirname( __FILE__ ) ) . '/Admin/SetupWizard.php';
        if ( class_exists( 'Frumbik\\AffiliateHub\\Admin\\SetupWizard' ) ) {
            $this->setup_wizard = new \Frumbik\AffiliateHub\Admin\SetupWizard();
        }

        // Register AJAX handlers immediately - CRITICAL for AJAX to work
        // We can't use 'init' action here because we're already inside 'init'
        $this->register_ajax_handlers();
        
        
        // Initialize components only if not in safe mode
        if (!get_option(Constants::OPTION_SAFE_MODE, false)) {
            // Initialize UnifiedSettings
            require_once dirname(dirname(__FILE__)) . '/Admin/UnifiedSettings.php';
            if (class_exists('Frumbik\\AffiliateHub\\Admin\\UnifiedSettings')) {
                $this->unified_settings = new \Frumbik\AffiliateHub\Admin\UnifiedSettings();
            }
            
            // TEST: Load basic menu test - DISABLED FOR PRODUCTION
            // require_once dirname(dirname(dirname(__FILE__))) . '/test-menu.php';
            
            // ALWAYS initialize Legacy Settings for full functionality
            if (class_exists('Frumbik\\AffiliateHub\\Admin\\Settings')) {
                $this->settings = new \Frumbik\AffiliateHub\Admin\Settings();
            }
            
            if (class_exists('Frumbik\\AffiliateHub\\Admin\\MetaBoxes')) {
                $this->meta_boxes = new \Frumbik\AffiliateHub\Admin\MetaBoxes();
            }
            if (get_option(Constants::OPTION_ENABLE_GEOLOCATION, '0') && class_exists('Frumbik\\AffiliateHub\\Admin\\GeoLocationAdmin')) {
                $this->geo_admin = new \Frumbik\AffiliateHub\Admin\GeoLocationAdmin();
            }
            if (class_exists('Frumbik\\AffiliateHub\\Admin\\DashboardWidget')) {
                new \Frumbik\AffiliateHub\Admin\DashboardWidget();
            }
            if (get_option(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED, '1') && class_exists('Frumbik\\AffiliateHub\\Admin\\AnalyticsDashboard')) {
                new \Frumbik\AffiliateHub\Admin\AnalyticsDashboard();
            }

            // Initialize Migration Tool with all adapters.
            if ( class_exists( 'Frumbik\\AffiliateHub\\Admin\\Migration\\MigrationPage' ) ) {
                $migration_page = new \Frumbik\AffiliateHub\Admin\Migration\MigrationPage();
                $migration_page->add_adapter( new \Frumbik\AffiliateHub\Admin\Migration\Adapters\ThirstyAffiliatesAdapter() );
                $migration_page->add_adapter( new \Frumbik\AffiliateHub\Admin\Migration\Adapters\PrettyLinksAdapter() );
                $migration_page->add_adapter( new \Frumbik\AffiliateHub\Admin\Migration\Adapters\BetterLinksAdapter() );
                $migration_page->add_adapter( new \Frumbik\AffiliateHub\Admin\Migration\Adapters\CsvFileAdapter() );
                $migration_page->register();
            }
        } else {
            // Minimal initialization in safe mode - admin components limited
        }
        
        // Add admin menu
        add_action('admin_menu', array($this, 'add_admin_menu'), 10);

        // Direct visits to admin.php?page=frumbik-affiliate-hub land on the
        // links list (normal navigation never hits the top-level slug — WP
        // swaps the link for the first submenu). Redirect on admin_init,
        // before any output is sent.
        add_action('admin_init', array($this, 'maybe_redirect_root_page'));

        // Keep our menu active for related pages
        add_filter('parent_file', array($this, 'set_parent_menu'));
        add_filter('submenu_file', array($this, 'set_submenu'));
        
        // Additional hook for menu highlighting with higher priority
        add_action('admin_head', array($this, 'highlight_custom_menu'));
        
        // Ensure custom capabilities are granted to administrator (handles upgrades without reactivation)
        add_action('admin_init', array($this, 'ensure_capabilities'));

        // Handle safe mode toggle
        add_action('admin_init', array($this, 'handle_safe_mode_toggle'));
        
        // Add custom columns to post list
        add_filter('manage_' . Constants::POST_TYPE_AFFILIATE_LINK . '_posts_columns', array($this, 'custom_columns'));
        add_action('manage_' . Constants::POST_TYPE_AFFILIATE_LINK . '_posts_custom_column', array($this, 'custom_column_content'), 10, 2);
        add_filter('manage_edit-' . Constants::POST_TYPE_AFFILIATE_LINK . '_sortable_columns', array($this, 'sortable_columns'));
        
        // Block other plugins from adding columns with higher priority
        add_filter('manage_' . Constants::POST_TYPE_AFFILIATE_LINK . '_posts_columns', array($this, 'block_external_columns'), 999);
        
        // Alternative hook for debugging
        add_action('manage_affiliate_link_posts_custom_column', array($this, 'custom_column_content'), 10, 2);
        
        // Handle custom column sorting
        add_action('pre_get_posts', array($this, 'handle_custom_sorting'));
        
        // Add bulk actions
        add_filter('bulk_actions-edit-' . Constants::POST_TYPE_AFFILIATE_LINK, array($this, 'add_bulk_actions'));
        add_filter('handle_bulk_actions-edit-' . Constants::POST_TYPE_AFFILIATE_LINK, array($this, 'handle_bulk_actions'), 10, 3);

        // Add row actions (Duplicate, QR Code).
        add_filter( 'post_row_actions', array( $this, 'add_row_actions' ), 10, 2 );
        // Handle link duplication.
        add_action( 'admin_action_frumbik_duplicate', array( $this, 'handle_duplicate_link' ) );

        // Add filters above the table
        add_action('restrict_manage_posts', array($this, 'add_table_filters'));
        add_filter('parse_query', array($this, 'handle_table_filters'));
        
        // Add pagination controls
        add_filter('edit_posts_per_page', array($this, 'custom_posts_per_page'), 10, 2);
        add_action('restrict_manage_posts', array($this, 'add_per_page_filter'), 5);
        
        // Enqueue admin scripts and styles
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }
    
    
    /**
     * Show admin notices
     */
    public function show_admin_notices() {
        // Show safe mode notice
        if (class_exists('Frumbik\\AffiliateHub\\Core\\SafeMode') && \Frumbik\AffiliateHub\Core\SafeMode::is_active()) {
            echo '<div class="notice notice-warning"><p>';
            echo esc_html(\Frumbik\AffiliateHub\Core\SafeMode::get_status_message());
            echo ' <a href="' . esc_url(wp_nonce_url(add_query_arg('frumbik_disable_safe_mode', 'true'), 'frumbik_disable_safe_mode')) . '">';
            echo esc_html__('Try to Disable Safe Mode', 'frumbik-affiliate-hub') . '</a>';
            echo '</p></div>';
        }

        // Show one-time migration message if set
        $msg = get_option('frumbik_migration_message', '');
        if (!empty($msg)) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Affiliate Hub:', 'frumbik-affiliate-hub') . ' ' . esc_html($msg) . '</p></div>';
            delete_option('frumbik_migration_message');
            delete_option('frumbik_migration_time');
        }
    }
    
    /**
     * Ensure custom capabilities exist for administrator role (handles upgrades without reactivation).
     */
    public function ensure_capabilities() {
        $role = get_role( 'administrator' );
        if ( $role && ! $role->has_cap( 'manage_frumbik_links' ) ) {
            $role->add_cap( 'manage_frumbik_links' );
            $role->add_cap( 'view_frumbik_stats' );
        }
    }

    /**
     * Handle safe mode toggle
     */
    public function handle_safe_mode_toggle() {
        if (isset($_GET['frumbik_disable_safe_mode'])) {
            if (!current_user_can('manage_options')) {
                return;
            }

            if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'frumbik_disable_safe_mode' ) ) {
                wp_die( esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ) );
            }

            if (class_exists('Frumbik\\AffiliateHub\\Core\\SafeMode')) {
                \Frumbik\AffiliateHub\Core\SafeMode::disable();
            } else {
                delete_option(Constants::OPTION_SAFE_MODE);
            }

            wp_safe_redirect(remove_query_arg('frumbik_disable_safe_mode'));
            exit;
        }
        
        // Force disable safe mode if memory usage is low
        if (get_option(Constants::OPTION_SAFE_MODE, false)) {
            $memory_limit = wp_convert_hr_to_bytes(ini_get('memory_limit'));
            $memory_usage = memory_get_usage(true);
            // memory_limit = -1 means unlimited — treat as plenty available.
            $available_memory = ($memory_limit > 0) ? $memory_limit - $memory_usage : PHP_INT_MAX;

            // If we have more than 128MB available, auto-disable safe mode
            if ($available_memory > 134217728) { // 128MB
                if (class_exists('Frumbik\\AffiliateHub\\Core\\SafeMode')) {
                    \Frumbik\AffiliateHub\Core\SafeMode::disable();
                } else {
                    delete_option(Constants::OPTION_SAFE_MODE);
                }
            }
        }
    }

    /**
     * Redirect direct hits on the bare top-level slug to the links list.
     *
     * Runs on admin_init (before any output). Fixes the 500 reported on
     * admin.php?page=frumbik-affiliate-hub.
     */
    public function maybe_redirect_root_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing check, no data modification.
        $page = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        if ( 'frumbik-affiliate-hub' !== $page ) {
            return;
        }

        wp_safe_redirect( admin_url( 'edit.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK ) );
        exit;
    }

    /**
     * Fallback content for the top-level menu page.
     *
     * Normally never rendered — maybe_redirect_root_page() redirects first.
     * Exists so WordPress registers a page_hook for the slug instead of
     * trying to include() the plugin directory as a file.
     */
    public function render_root_page() {
        $url = admin_url( 'edit.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK );
        echo '<div class="wrap"><h1>' . esc_html__( 'Affiliate Hub', 'frumbik-affiliate-hub' ) . '</h1>';
        echo '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Go to your affiliate links', 'frumbik-affiliate-hub' ) . '</a></p></div>';
    }

    /**
     * Add admin menu with all functionality grouped under one main menu
     */
    public function add_admin_menu() {
        // Register top-level menu with custom slug.
        // The CPT uses show_in_menu => 'frumbik-affiliate-hub', so WordPress
        // auto-adds All Links and Add New. Taxonomy submenus must be added manually.
        global $menu;
        $menu_exists = false;
        if ( is_array( $menu ) ) {
            foreach ( $menu as $menu_item ) {
                if ( isset( $menu_item[2] ) && $menu_item[2] === 'frumbik-affiliate-hub' ) {
                    $menu_exists = true;
                    break;
                }
            }
        }

        if ( ! $menu_exists ) {
            add_menu_page(
                __( 'Affiliate Hub', 'frumbik-affiliate-hub' ),
                __( 'Affiliate Hub', 'frumbik-affiliate-hub' ),
                Constants::CAP_MANAGE_AFFILIATE_LINKS,
                'frumbik-affiliate-hub',
                // A real callback is required: with an empty one WordPress has
                // no page_hook and tries to include() the page slug as a FILE —
                // 'frumbik-affiliate-hub' resolves to the plugin DIRECTORY,
                // producing a fatal error on direct visits to
                // admin.php?page=frumbik-affiliate-hub.
                array( $this, 'render_root_page' ),
                'dashicons-admin-links',
                85
            );
        }

        $parent_menu_slug = 'frumbik-affiliate-hub';

        // Taxonomy submenus (not auto-added when CPT uses show_in_menu => custom slug).
        add_submenu_page(
            $parent_menu_slug,
            __( 'Link Categories', 'frumbik-affiliate-hub' ),
            __( 'Categories', 'frumbik-affiliate-hub' ),
            'manage_categories',
            'edit-tags.php?taxonomy=' . Constants::TAXONOMY_AFFILIATE_CATEGORY . '&post_type=' . Constants::POST_TYPE_AFFILIATE_LINK
        );

        add_submenu_page(
            $parent_menu_slug,
            __( 'Link Tags', 'frumbik-affiliate-hub' ),
            __( 'Tags', 'frumbik-affiliate-hub' ),
            'manage_categories',
            'edit-tags.php?taxonomy=' . Constants::TAXONOMY_AFFILIATE_TAG . '&post_type=' . Constants::POST_TYPE_AFFILIATE_LINK
        );

        // Link Scanner submenu
        $linkscanner_enabled = get_option(Constants::OPTION_LINKSCANNER_ENABLED, '1');
        if ($linkscanner_enabled && class_exists('\Frumbik\AffiliateHub\Modules\LinkScanner')) {
            add_submenu_page(
                $parent_menu_slug,
                __('Link Scanner', 'frumbik-affiliate-hub'),
                __('Link Scanner', 'frumbik-affiliate-hub'),
                Constants::CAP_MANAGE_AFFILIATE_LINKS,
                'frumbik-link-scanner',
                array($this, 'display_link_scanner_page')
            );
        }
        
        // Note: Keywords Autolinker menu removed - now in Settings > Autolinker tab
        
        // GeoLocation submenu (if module is enabled)
        $geo_enabled = get_option(Constants::OPTION_ENABLE_GEOLOCATION, '0');
        $safe_mode = get_option(Constants::OPTION_SAFE_MODE, false);
        if ($geo_enabled && !$safe_mode && class_exists('Frumbik\\AffiliateHub\\Admin\\GeoLocationAdmin')) {
            add_submenu_page(
                $parent_menu_slug,
                __('GeoLocation Analytics', 'frumbik-affiliate-hub'),
                __('Geolocation', 'frumbik-affiliate-hub'),
                'manage_options',
                'frumbik-geolocation',
                array($this, 'display_geolocation_page')
            );
        }
        
        // Amazon Products submenu (if module is enabled)
        $amazon_enabled = get_option( Constants::OPTION_AMAZON_PRODUCTS_ENABLED, '0' );
        if ( $amazon_enabled && ! $safe_mode ) {
            add_submenu_page(
                $parent_menu_slug,
                __( 'Amazon Products', 'frumbik-affiliate-hub' ),
                __( 'Amazon Products', 'frumbik-affiliate-hub' ),
                'manage_options',
                'frumbik-amazon-products',
                array( $this, 'display_amazon_products_page' )
            );

            add_submenu_page(
                $parent_menu_slug,
                __( 'Amazon Analytics', 'frumbik-affiliate-hub' ),
                __( 'Amazon Analytics', 'frumbik-affiliate-hub' ),
                'manage_options',
                'frumbik-amazon-analytics',
                array( $this, 'display_amazon_analytics_page' )
            );
        }

        // Migration Tool submenu is registered by MigrationPage::register() with proper adapters.
        // No duplicate registration here — MigrationPage handles its own menu.

        // UnifiedSettings submenu (added here for proper parent menu structure)
        add_submenu_page(
            $parent_menu_slug,
            __('Affiliate Hub Settings', 'frumbik-affiliate-hub'),
            __('Settings', 'frumbik-affiliate-hub'),
            'manage_options',
            'frumbik-unified-settings',
            array($this, 'display_unified_settings_page')
        );

        // Note: Legacy Settings removed - replaced by UnifiedSettings in admin initialization
    }
    

    // Note: Legacy display methods removed - functionality moved to UnifiedSettings
    // (display_settings_page, display_link_scanner_page, display_autolinker_page, display_main_page)

    /**
     * Display Link Scanner page
     */
    public function display_link_scanner_page() {
        if (class_exists('\Frumbik\AffiliateHub\Modules\LinkScanner')) {
            $scanner = new \Frumbik\AffiliateHub\Modules\LinkScanner();
            $scanner->render_admin_page();
        } else {
            echo '<div class="wrap"><h1>Link Scanner</h1><p>Link Scanner module not available.</p></div>';
        }
    }

    /**
     * Display Amazon Products admin page.
     *
     * Delegates rendering to the AmazonProducts module via an action hook.
     * The ProductList class hooks into 'frumbik_render_amazon_products_page'
     * to render the product list/editor UI.
     */
    public function display_amazon_products_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'frumbik-affiliate-hub' ) );
        }

        \do_action( 'frumbik_render_amazon_products_page' );
    }

    /**
     * Display Amazon Analytics page.
     *
     * Shows click tracking stats, top products, marketplace and device
     * breakdowns, and a 30-day trend. Data comes from the amazon_clicks table.
     */
    public function display_amazon_analytics_page() {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'frumbik-affiliate-hub' ) );
        }

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__( 'Amazon Analytics', 'frumbik-affiliate-hub' ) . '</h1>';

        if ( class_exists( '\\Frumbik\\AffiliateHub\\Modules\\AmazonProducts\\Admin\\AmazonAnalytics' ) ) {
            $analytics = new \Frumbik\AffiliateHub\Modules\AmazonProducts\Admin\AmazonAnalytics();
            $analytics->render_widget();
        } else {
            echo '<p>' . esc_html__( 'Amazon Analytics module is not available.', 'frumbik-affiliate-hub' ) . '</p>';
        }

        echo '</div>';
    }

    /**
     * Display Unified Settings page
     */
    public function display_unified_settings_page() {
        if ($this->unified_settings && method_exists($this->unified_settings, 'render_settings_page')) {
            $this->unified_settings->render_settings_page();
        } else {
            echo '<div class="wrap"><h1>Settings Error</h1><p>UnifiedSettings not available.</p></div>';
        }
    }

    /**
     * Check whether any known competitor plugin data exists.
     *
     * Detects ThirstyAffiliates (CPT 'thirstylink') and Pretty Links
     * (custom table prli_links). The result is cached in a short-lived
     * transient so the queries do not run on every admin page load.
     *
     * @return bool
     */
    private function has_competitor_data() {
        $cached = get_transient( 'frumbik_competitor_data_detected' );
        if ( false !== $cached ) {
            return (bool) $cached;
        }

        global $wpdb;

        // Check ThirstyAffiliates (CPT-based).
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $ta_count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft','private') LIMIT 1",
                'thirstylink'
            )
        );

        if ( $ta_count > 0 ) {
            set_transient( 'frumbik_competitor_data_detected', 1, HOUR_IN_SECONDS );
            return true;
        }

        // Check Pretty Links (custom table-based).
        $prli_table = $wpdb->prefix . 'prli_links';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $prli_exists = $wpdb->get_var(
            $wpdb->prepare( 'SHOW TABLES LIKE %s', $prli_table )
        ) === $prli_table;

        if ( $prli_exists ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $prli_count = (int) $wpdb->get_var(
                $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE link_status IN (%s, %s) LIMIT 1", $prli_table, 'enabled', 'disabled' )
            );

            if ( $prli_count > 0 ) {
                set_transient( 'frumbik_competitor_data_detected', 1, HOUR_IN_SECONDS );
                return true;
            }
        }

        // Check BetterLinks (custom table-based).
        $bl_table = $wpdb->prefix . 'betterlinks';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $bl_exists = $wpdb->get_var(
            $wpdb->prepare( 'SHOW TABLES LIKE %s', $bl_table )
        ) === $bl_table;

        if ( $bl_exists ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
            $bl_count = (int) $wpdb->get_var(
                $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE link_status IN (%s, %s)", $bl_table, 'publish', 'draft' )
            );

            if ( $bl_count > 0 ) {
                set_transient( 'frumbik_competitor_data_detected', 1, HOUR_IN_SECONDS );
                return true;
            }
        }

        set_transient( 'frumbik_competitor_data_detected', 0, HOUR_IN_SECONDS );
        return false;
    }

    /**
     * Custom columns for affiliate links list
     */
    public function custom_columns($columns) {
        // Define allowed columns - block all other plugins from adding columns
        $allowed_columns = array(
            'cb',
            'title', 
            'link_id',
            'cloaked_url',
            'destination_url',
            'taxonomy-' . Constants::TAXONOMY_AFFILIATE_CATEGORY,
            'taxonomy-' . Constants::TAXONOMY_AFFILIATE_TAG,
            'redirect_type',
            'clicks',
            'last_clicked',
            'expires',
            'date'
        );
        
        // Start with a clean slate - only use WordPress core columns as base
        $new_columns = array();
        
        // Keep checkbox and title at the beginning (these are WordPress core)
        if (isset($columns['cb'])) {
            $new_columns['cb'] = $columns['cb'];
        }
        if (isset($columns['title'])) {
            $new_columns['title'] = $columns['title'];
        }
        
        // Add our custom columns
        $new_columns['link_id'] = __('Link ID', 'frumbik-affiliate-hub');
        $new_columns['cloaked_url'] = __('Cloaked URL', 'frumbik-affiliate-hub');
        $new_columns['destination_url'] = __('Destination URL', 'frumbik-affiliate-hub');
        
        // Add taxonomy columns only if they exist in original columns
        $category_key = 'taxonomy-' . Constants::TAXONOMY_AFFILIATE_CATEGORY;
        $tag_key = 'taxonomy-' . Constants::TAXONOMY_AFFILIATE_TAG;
        
        if (isset($columns[$category_key])) {
            $new_columns[$category_key] = $columns[$category_key];
        }
        
        if (isset($columns[$tag_key])) {
            $new_columns[$tag_key] = $columns[$tag_key];
        }
        
        // Add redirect type
        $new_columns['redirect_type'] = __('Redirect Type', 'frumbik-affiliate-hub');
        
        // Add stats columns only if stats are enabled
        if (get_option(Constants::OPTION_ENABLE_STATS, '1') && !get_option(Constants::OPTION_SAFE_MODE, false)) {
            $new_columns['clicks'] = __('Clicks', 'frumbik-affiliate-hub');
            $new_columns['last_clicked'] = __('Last Clicked', 'frumbik-affiliate-hub');
        }

        // Expiration column (2.4.0) — unconditional, expiry works without stats
        $new_columns['expires'] = __('Expires', 'frumbik-affiliate-hub');

        // Add date column at the very end (last column)
        if (isset($columns['date'])) {
            $new_columns['date'] = $columns['date'];
        }
        
        // Filter out any columns from other plugins that aren't in our allowed list
        $filtered_columns = array();
        foreach ($new_columns as $key => $label) {
            if (in_array($key, $allowed_columns)) {
                $filtered_columns[$key] = $label;
            }
        }
        
        return $filtered_columns;
    }
    
    /**
     * Truncate URL for display with tooltip
     *
     * @param string $url Full URL
     * @param int $max_length Maximum length before truncation
     * @return string Truncated URL or full URL if short enough
     */
    private function truncate_url($url, $max_length = 50) {
        if (strlen($url) <= $max_length) {
            return esc_html($url);
        }
        // Allow only span tags with class attribute for the truncation indicator
        $allowed_html = array(
            'span' => array(
                'class' => array(),
            ),
        );
        return wp_kses(esc_html(substr($url, 0, $max_length)) . '<span class="url-truncated">...</span>', $allowed_html);
    }

    /**
     * Custom column content
     */
    public function custom_column_content($column, $post_id) {
        switch ($column) {
            case 'link_id':
                echo '<strong>#' . esc_html($post_id) . '</strong>';
                break;

            case 'cloaked_url':
                try {
                    if (class_exists('Frumbik\\AffiliateHub\\Models\\AffiliateLink')) {
                        $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post_id);
                        $cloaked_url = $affiliate_link->get_cloaked_url();
                        echo '<div class="affiliate-url-wrapper">';
                        echo '<a href="' . esc_url($cloaked_url) . '" target="_blank" rel="noopener" class="affiliate-url-link" title="' . esc_attr($cloaked_url) . '">';
                        echo wp_kses( $this->truncate_url( $cloaked_url ), array( 'span' => array( 'class' => array() ) ) );
                        echo '</a>';
                        // Add copy button
                        echo '<button type="button" class="button-link copy-url-btn" data-url="' . esc_attr($cloaked_url) . '" title="' . esc_attr__('Copy URL', 'frumbik-affiliate-hub') . '">';
                        echo '<span class="dashicons dashicons-clipboard"></span>';
                        echo '</button>';
                        echo '</div>';
                    } else {
                        echo '—';
                    }
                } catch (\Exception $e) {
                    echo '—';
                }
                break;

            case 'destination_url':
                $url = get_post_meta($post_id, Constants::META_DESTINATION_URL, true);
                if ($url) {
                    echo '<div class="affiliate-url-wrapper">';
                    echo '<a href="' . esc_url($url) . '" target="_blank" rel="noopener" class="affiliate-url-link" title="' . esc_attr($url) . '">';
                    echo wp_kses( $this->truncate_url( $url ), array( 'span' => array( 'class' => array() ) ) );
                    echo '</a>';
                    // Add copy button
                    echo '<button type="button" class="button-link copy-url-btn" data-url="' . esc_attr($url) . '" title="' . esc_attr__('Copy URL', 'frumbik-affiliate-hub') . '">';
                    echo '<span class="dashicons dashicons-clipboard"></span>';
                    echo '</button>';
                    echo '</div>';
                } else {
                    echo '—';
                }
                break;
                
            case 'redirect_type':
                $redirect_type = get_post_meta($post_id, Constants::META_REDIRECT_TYPE, true);
                if (!$redirect_type) {
                    $redirect_type = get_option(Constants::OPTION_REDIRECT_TYPE, Constants::REDIRECT_301);
                }
                $redirect_types = Constants::get_redirect_types();
                $type_label = isset($redirect_types[$redirect_type]) ? $redirect_types[$redirect_type] : $redirect_type;
                
                echo '<span class="affiliate-hub-redirect-type redirect-' . esc_attr($redirect_type) . '">';
                echo esc_html($redirect_type);
                echo '</span>';
                break;
                
            case 'clicks':
                try {
                    if (class_exists('Frumbik\\AffiliateHub\\Models\\AffiliateLink')) {
                        $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post_id);
                        $total_clicks = $affiliate_link->get_click_count();
                        $unique_clicks = $affiliate_link->get_unique_clicks();
                        
                        $title = sprintf(
                            /* translators: 1: total clicks count, 2: unique clicks count */
                            __('%1$d kliknięć / %2$d unikalnych', 'frumbik-affiliate-hub'),
                            $total_clicks,
                            $unique_clicks
                        );
                        
                        echo '<span class="affiliate-hub-clicks-cell" title="' . esc_attr($title) . '">';
                        echo esc_html($total_clicks . '/' . $unique_clicks);
                        echo '</span>';
                    } else {
                        $clicks = get_post_meta($post_id, Constants::META_CLICK_COUNT, true);
                        echo '<span class="affiliate-hub-clicks-cell">' . esc_html(intval($clicks)) . '</span>';
                    }
                } catch (\Exception $e) {
                    $clicks = get_post_meta($post_id, Constants::META_CLICK_COUNT, true);
                    echo '<span class="affiliate-hub-clicks-cell">' . intval($clicks) . '</span>';
                }
                break;
                
            case 'last_clicked':
                $last_clicked = get_post_meta($post_id, Constants::META_LAST_CLICKED, true);
                if ($last_clicked) {
                    echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($last_clicked)));
                } else {
                    echo '—';
                }
                break;

            case 'expires':
                $expire_raw = get_post_meta($post_id, Constants::META_LINK_EXPIRE, true);
                $expire_ts  = $expire_raw ? strtotime((string) $expire_raw) : false;
                if ($expire_ts) {
                    $label = date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $expire_ts);
                    // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp.Requested -- Must match DestinationResolver's expiry gate exactly (same strtotime/current_time pair) or the badge and the 404 would disagree by the UTC offset.
                    if ($expire_ts <= current_time('timestamp')) {
                        echo '<span style="color:#d63638;font-weight:bold;">' . esc_html($label) . '</span><br /><small>' . esc_html__('Expired', 'frumbik-affiliate-hub') . '</small>';
                    } else {
                        echo esc_html($label);
                    }
                } else {
                    echo '—';
                }
                break;
        }
    }

    /**
     * Make columns sortable
     */
    public function sortable_columns($columns) {
        $columns['link_id'] = 'ID';
        $columns['clicks'] = 'clicks';
        $columns['last_clicked'] = 'last_clicked';
        $columns['categories'] = 'categories';
        $columns['redirect_type'] = 'redirect_type';
        $columns['expires'] = 'expires';
        return $columns;
    }
    
    /**
     * Set parent menu for our custom post type and taxonomy pages
     */
    public function set_parent_menu($parent_file) {
        global $current_screen;
        
        if (!$current_screen) {
            return $parent_file;
        }
        
        // Ensure our CPT and its taxonomies stay under our top-level menu.
        $top_level_slug = 'frumbik-affiliate-hub';

        // For our post type pages
        if (!empty($current_screen->post_type) && $current_screen->post_type === Constants::POST_TYPE_AFFILIATE_LINK) {
            return $top_level_slug;
        }

        // For our taxonomy pages (categories and tags for affiliate links)
        if (!empty($current_screen->taxonomy) && (
            $current_screen->taxonomy === Constants::TAXONOMY_AFFILIATE_CATEGORY ||
            $current_screen->taxonomy === Constants::TAXONOMY_AFFILIATE_TAG
        )) {
            return $top_level_slug;
        }

        // For our custom admin pages
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin menu highlighting, no data modification.
        if (isset($_GET['page'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin menu highlighting, no data modification.
            $page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
            $our_pages = array(
                'frumbik-link-scanner',
                'frumbik-analytics',
                'frumbik-unified-settings',
                'frumbik-amazon-products',
                'frumbik-amazon-analytics',
                'frumbik-amazon-bulk-import',
                'frumbik-migration',
            );

            if (in_array($page, $our_pages)) {
                return $top_level_slug;
            }
        }

        // Also check by current screen base for hook_suffix based identification
        if (!empty($current_screen->base)) {
            $screen_mapping = array(
                'frumbik_link_page_frumbik-link-scanner' => $top_level_slug,
                'frumbik_link_page_frumbik-analytics' => $top_level_slug,
                'frumbik_link_page_frumbik-unified-settings' => $top_level_slug,
                'frumbik_link_page_frumbik-amazon-products' => $top_level_slug,
                'affiliate-hub_page_frumbik-amazon-bulk-import' => $top_level_slug,
                'affiliate-hub_page_frumbik-migration' => $top_level_slug,
            );
            
            if (isset($screen_mapping[$current_screen->base])) {
                return $screen_mapping[$current_screen->base];
            }
        }

        return $parent_file;
    }
    
    /**
     * Set submenu file to highlight correct submenu item
     */
    public function set_submenu($submenu_file) {
        global $current_screen, $pagenow;
        
        if (!$current_screen) {
            return $submenu_file;
        }

        // For taxonomy pages (Categories)
        if (!empty($current_screen->taxonomy) && $current_screen->taxonomy === Constants::TAXONOMY_AFFILIATE_CATEGORY) {
            return 'edit-tags.php?taxonomy=' . Constants::TAXONOMY_AFFILIATE_CATEGORY . '&post_type=' . Constants::POST_TYPE_AFFILIATE_LINK;
        }

        // For taxonomy pages (Tags)
        if (!empty($current_screen->taxonomy) && $current_screen->taxonomy === Constants::TAXONOMY_AFFILIATE_TAG) {
            return 'edit-tags.php?taxonomy=' . Constants::TAXONOMY_AFFILIATE_TAG . '&post_type=' . Constants::POST_TYPE_AFFILIATE_LINK;
        }
        
        // For post list pages
        if (!empty($current_screen->post_type) && $current_screen->post_type === Constants::POST_TYPE_AFFILIATE_LINK && $pagenow === 'edit.php') {
            return 'edit.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK;
        }
        
        // For new post pages
        if (!empty($current_screen->post_type) && $current_screen->post_type === Constants::POST_TYPE_AFFILIATE_LINK && $pagenow === 'post-new.php') {
            return 'post-new.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK;
        }

        // For our custom admin pages - highlight the correct submenu item
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin submenu highlighting, no data modification.
        if (isset($_GET['page'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin submenu highlighting, no data modification.
            $page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
            
            // Map page to correct submenu file
            $page_mapping = array(
                'frumbik-link-scanner' => 'frumbik-link-scanner',
                'frumbik-analytics' => 'frumbik-analytics',
                'frumbik-unified-settings' => 'frumbik-unified-settings',
                'frumbik-amazon-products' => 'frumbik-amazon-products',
                'frumbik-amazon-comparisons' => 'frumbik-amazon-comparisons',
                'frumbik-amazon-compliance' => 'frumbik-amazon-compliance',
                'frumbik-amazon-bulk-import' => 'frumbik-amazon-bulk-import',
                'frumbik-amazon-analytics' => 'frumbik-amazon-analytics',
                'frumbik-migration' => 'frumbik-migration',
            );

            if (isset($page_mapping[$page])) {
                return $page_mapping[$page];
            }
        }

        // Also check by current screen base for hook_suffix based identification
        if (!empty($current_screen->base)) {
            $screen_mapping = array(
                'frumbik_link_page_frumbik-link-scanner' => 'frumbik-link-scanner',
                'frumbik_link_page_frumbik-analytics' => 'frumbik-analytics',
                'frumbik_link_page_frumbik-unified-settings' => 'frumbik-unified-settings',
                'frumbik_link_page_frumbik-amazon-products' => 'frumbik-amazon-products',
                'affiliate-hub_page_frumbik-amazon-comparisons' => 'frumbik-amazon-comparisons',
                'affiliate-hub_page_frumbik-amazon-compliance' => 'frumbik-amazon-compliance',
                'affiliate-hub_page_frumbik-amazon-bulk-import' => 'frumbik-amazon-bulk-import',
                'affiliate-hub_page_frumbik-amazon-analytics' => 'frumbik-amazon-analytics',
                'affiliate-hub_page_frumbik-migration' => 'frumbik-migration',
            );

            if (isset($screen_mapping[$current_screen->base])) {
                return $screen_mapping[$current_screen->base];
            }
        }

        return $submenu_file;
    }
    
    /**
     * Handle custom column sorting
     */
    public function handle_custom_sorting($query) {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }
        
        if ($query->get('post_type') !== Constants::POST_TYPE_AFFILIATE_LINK) {
            return;
        }
        
        $orderby = $query->get('orderby');
        
        switch ($orderby) {
            case 'clicks':
                $query->set('meta_key', Constants::META_CLICK_COUNT);
                $query->set('orderby', 'meta_value_num');
                break;
                
            case 'last_clicked':
                $query->set('meta_key', Constants::META_LAST_CLICKED);
                $query->set('orderby', 'meta_value');
                break;
                
            case 'redirect_type':
                $query->set('meta_key', Constants::META_REDIRECT_TYPE);
                $query->set('orderby', 'meta_value');
                break;
                
            case 'categories':
                $query->set('orderby', 'title');
                break;

            case 'expires':
                // NOT EXISTS clause keeps links without an expiration date in
                // the list (a plain meta_key orderby would INNER JOIN them away).
                $query->set('meta_query', array(
                    'relation' => 'OR',
                    'expire_clause' => array(
                        'key'  => Constants::META_LINK_EXPIRE,
                        'type' => 'DATETIME',
                    ),
                    'no_expire_clause' => array(
                        'key'     => Constants::META_LINK_EXPIRE,
                        'compare' => 'NOT EXISTS',
                    ),
                ));
                $query->set('orderby', array('expire_clause' => $query->get('order') ?: 'ASC'));
                break;
        }
    }
    
    /**
     * Add custom bulk actions
     */
    public function add_bulk_actions($bulk_actions) {
    $bulk_actions['reset_stats'] = __('Reset Statistics', 'frumbik-affiliate-hub');
    $bulk_actions['enable_nofollow'] = __('Enable Nofollow', 'frumbik-affiliate-hub');
    $bulk_actions['disable_nofollow'] = __('Disable Nofollow', 'frumbik-affiliate-hub');
    $bulk_actions['set_301_redirect'] = __('Set 301 Redirect', 'frumbik-affiliate-hub');
    $bulk_actions['set_302_redirect'] = __('Set 302 Redirect', 'frumbik-affiliate-hub');
        return $bulk_actions;
    }
    
    /**
     * Handle custom bulk actions
     */
    public function handle_bulk_actions($redirect_to, $doaction, $post_ids) {
        if (!current_user_can(Constants::CAP_MANAGE_AFFILIATE_LINKS)) {
            return $redirect_to;
        }
        
        $processed = 0;
        
        switch ($doaction) {
            case 'reset_stats':
                foreach ($post_ids as $post_id) {
                    delete_post_meta($post_id, Constants::META_CLICK_COUNT);
                    delete_post_meta($post_id, Constants::META_UNIQUE_CLICKS);
                    delete_post_meta($post_id, Constants::META_LAST_CLICKED);
                    
                    // Also remove click records from database
                    global $wpdb;
                    $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Simple table existence check in admin filter
                    if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_clicks)) === $table_clicks) {
                        $wpdb->delete($table_clicks, array('link_id' => $post_id), array('%d'));
                    }
                    
                    $processed++;
                }
                $redirect_to = add_query_arg('bulk_reset_stats', $processed, $redirect_to);
                break;
                
            case 'enable_nofollow':
                foreach ($post_ids as $post_id) {
                    update_post_meta($post_id, Constants::META_NOFOLLOW, true);
                    $processed++;
                }
                $redirect_to = add_query_arg('bulk_nofollow_enabled', $processed, $redirect_to);
                break;
                
            case 'disable_nofollow':
                foreach ($post_ids as $post_id) {
                    update_post_meta($post_id, Constants::META_NOFOLLOW, false);
                    $processed++;
                }
                $redirect_to = add_query_arg('bulk_nofollow_disabled', $processed, $redirect_to);
                break;
                
            case 'set_301_redirect':
                foreach ($post_ids as $post_id) {
                    update_post_meta($post_id, Constants::META_REDIRECT_TYPE, Constants::REDIRECT_301);
                    $processed++;
                }
                $redirect_to = add_query_arg('bulk_redirect_301', $processed, $redirect_to);
                break;
                
            case 'set_302_redirect':
                foreach ($post_ids as $post_id) {
                    update_post_meta($post_id, Constants::META_REDIRECT_TYPE, Constants::REDIRECT_302);
                    $processed++;
                }
                $redirect_to = add_query_arg('bulk_redirect_302', $processed, $redirect_to);
                break;
        }
        
        return $redirect_to;
    }
    
    /**
     * Add custom row actions to the affiliate links list table
     *
     * Adds Duplicate and QR Code action links for each affiliate link row.
     *
     * @param array    $actions Existing row actions.
     * @param \WP_Post $post    The current post object.
     * @return array Modified row actions.
     */
    public function add_row_actions( $actions, $post ) {
        if ( $post->post_type !== Constants::POST_TYPE_AFFILIATE_LINK ) {
            return $actions;
        }

        if ( ! current_user_can( 'edit_posts' ) ) {
            return $actions;
        }

        // Duplicate action.
        $duplicate_url = wp_nonce_url(
            add_query_arg(
                array(
                    'action' => 'frumbik_duplicate',
                    'post'   => $post->ID,
                ),
                admin_url( 'admin.php' )
            ),
            'frumbik_duplicate_' . $post->ID
        );

        $actions['duplicate'] = sprintf(
            '<a href="%s" aria-label="%s">%s</a>',
            esc_url( $duplicate_url ),
            /* translators: %s: Link title */
            esc_attr( sprintf( __( 'Duplicate "%s"', 'frumbik-affiliate-hub' ), $post->post_title ) ),
            esc_html__( 'Duplicate', 'frumbik-affiliate-hub' )
        );

        // QR Code action (only for published links).
        if ( 'publish' === $post->post_status && class_exists( 'Frumbik\\AffiliateHub\\Models\\AffiliateLink' ) ) {
            $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink( $post->ID );
            $cloaked_url    = $affiliate_link->get_cloaked_url();

            if ( $cloaked_url ) {
                $actions['qr_code'] = sprintf(
                    '<a href="#" class="affiliate-hub-qr-btn" data-url="%s" data-title="%s" aria-label="%s">%s</a>',
                    esc_attr( $cloaked_url ),
                    esc_attr( $post->post_title ),
                    /* translators: %s: Link title */
                    esc_attr( sprintf( __( 'QR Code for "%s"', 'frumbik-affiliate-hub' ), $post->post_title ) ),
                    esc_html__( 'QR Code', 'frumbik-affiliate-hub' )
                );
            }
        }

        return $actions;
    }

    /**
     * Handle the link duplication admin action
     *
     * Processes the 'frumbik_duplicate' admin action, verifying nonce
     * and permissions, then creating a duplicate via LinkController.
     *
     * @return void
     */
    public function handle_duplicate_link() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce verified below via wp_verify_nonce().
        if ( ! isset( $_GET['post'] ) ) {
            wp_die( esc_html__( 'No post ID specified.', 'frumbik-affiliate-hub' ) );
        }

        $post_id = absint( $_GET['post'] );

        // Verify nonce.
        if ( ! isset( $_GET['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'frumbik_duplicate_' . $post_id ) ) {
            wp_die( esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ) );
        }

        // Check capabilities.
        if ( ! current_user_can( 'edit_posts' ) ) {
            wp_die( esc_html__( 'You do not have permission to duplicate links.', 'frumbik-affiliate-hub' ) );
        }

        $controller  = new \Frumbik\AffiliateHub\Controllers\LinkController();
        $new_post_id = $controller->duplicate_link( $post_id );

        if ( is_wp_error( $new_post_id ) ) {
            wp_die( esc_html( $new_post_id->get_error_message() ) );
        }

        wp_safe_redirect( admin_url( 'post.php?action=edit&post=' . $new_post_id ) );
        exit;
    }

    /**
     * Add filters above the table
     */
    public function add_table_filters() {
        $screen = get_current_screen();
        
        if ($screen && $screen->post_type === Constants::POST_TYPE_AFFILIATE_LINK) {
            // Category filter
            $categories = get_terms(array(
                'taxonomy' => Constants::TAXONOMY_AFFILIATE_CATEGORY,
                'hide_empty' => true
            ));
            
            if (!is_wp_error($categories) && !empty($categories)) {
                echo '<select name="filter_by_category" id="filter-by-category">';
                echo '<option value="">' . \esc_html__('All Categories', 'frumbik-affiliate-hub') . '</option>';
                
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter display for admin list table, no data modification.
                $selected_category = isset($_GET['filter_by_category']) ? \sanitize_text_field(\wp_unslash($_GET['filter_by_category'])) : '';
                
                foreach ($categories as $category) {
                    $count = \number_format_i18n((int) $category->count);
                    printf(
                        '<option value="%s" %s>%s (%s)</option>',
                        \esc_attr($category->slug),
                        \selected($selected_category, $category->slug, false),
                        \esc_html($category->name),
                        \esc_html($count)
                    );
                }
                echo '</select>';
            }
            
            // Tags filter
            $tags = get_terms(array(
                'taxonomy' => Constants::TAXONOMY_AFFILIATE_TAG,
                'hide_empty' => true
            ));
            
            if (!is_wp_error($tags) && !empty($tags)) {
                echo '<select name="filter_by_tag" id="filter-by-tag">';
                echo '<option value="">' . \esc_html__('All Tags', 'frumbik-affiliate-hub') . '</option>';
                
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter display for admin list table, no data modification.
                $selected_tag = isset($_GET['filter_by_tag']) ? \sanitize_text_field(\wp_unslash($_GET['filter_by_tag'])) : '';
                
                foreach ($tags as $tag) {
                    $count = \number_format_i18n((int) $tag->count);
                    printf(
                        '<option value="%s" %s>%s (%s)</option>',
                        \esc_attr($tag->slug),
                        \selected($selected_tag, $tag->slug, false),
                        \esc_html($tag->name),
                        \esc_html($count)
                    );
                }
                echo '</select>';
            }
            
            // Redirect type filter
            $redirect_types = Constants::get_redirect_types();
            echo '<select name="filter_by_redirect_type" id="filter-by-redirect-type">';
            echo '<option value="">' . \esc_html__('All Redirect Types', 'frumbik-affiliate-hub') . '</option>';
            
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only filter display for admin list table, no data modification.
            $selected_redirect = isset($_GET['filter_by_redirect_type']) ? \sanitize_text_field(\wp_unslash($_GET['filter_by_redirect_type'])) : '';
            
            foreach ($redirect_types as $type_value => $type_label) {
                printf(
                    '<option value="%s" %s>%s</option>',
                    esc_attr($type_value),
                    selected($selected_redirect, $type_value, false),
                    esc_html($type_label)
                );
            }
            echo '</select>';
            
            // Add CSS styling for admin table
            $styles = '
                #filter-by-category, #filter-by-tag, #filter-by-redirect-type {
                    margin-left: 5px;
                    margin-right: 5px;
                }
                .copy-url-btn {
                    margin-left: 5px;
                    padding: 2px 4px;
                    border: none;
                    background: transparent;
                    cursor: pointer;
                    color: #666;
                    text-decoration: none;
                }
                .copy-url-btn:hover {
                    color: #0073aa;
                }
                .copy-url-btn .dashicons {
                    width: 16px;
                    height: 16px;
                    font-size: 16px;
                }
                .affiliate-cloaked-url {
                    display: inline-block;
                    max-width: 200px;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    white-space: nowrap;
                    vertical-align: middle;
                }
                .affiliate-url-link {
                    display: inline-block;
                    max-width: 200px;
                    overflow: hidden;
                    text-overflow: ellipsis;
                    white-space: nowrap;
                    vertical-align: middle;
                    position: relative;
                }
                .affiliate-url-link:hover {
                    overflow: visible;
                    white-space: normal;
                    z-index: 999;
                }
                .column-link_id {
                    width: 80px;
                }
                .column-cloaked_url {
                    width: 250px;
                }
                .column-destination_url {
                    width: 250px;
                }
                .column-redirect_type {
                    width: 100px;
                }
                .affiliate-hub-redirect-type {
                    display: inline-block;
                    padding: 2px 6px;
                    border-radius: 3px;
                    font-size: 11px;
                    font-weight: bold;
                    text-transform: uppercase;
                }
                .redirect-301 {
                    background: #d1ecf1;
                    color: #0c5460;
                }
                .redirect-302 {
                    background: #fff3cd;
                    color: #856404;
                }
                .redirect-307 {
                    background: #f8d7da;
                    color: #721c24;
                }
            ';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
            wp_add_inline_style('frumbik-admin-inline', $styles);
            
            // Add JavaScript for copy functionality
            $script = '
                jQuery(document).ready(function($) {
                    $(".copy-url-btn").on("click", function(e) {
                        e.preventDefault();
                        var url = $(this).data("url");
                        if (url) {
                            navigator.clipboard.writeText(url).then(function() {
                                // Show success feedback
                                var btn = $(e.target).closest(".copy-url-btn");
                                var originalTitle = btn.attr("title");
                                btn.attr("title", "' . esc_js(__('Copied!', 'frumbik-affiliate-hub')) . '");
                                setTimeout(function() {
                                    btn.attr("title", originalTitle);
                                }, 2000);
                            }).catch(function() {
                                // Fallback for older browsers
                                var textArea = document.createElement("textarea");
                                textArea.value = url;
                                document.body.appendChild(textArea);
                                textArea.select();
                                document.execCommand("copy");
                                document.body.removeChild(textArea);
                            });
                        }
                    });
                });
            ';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
            wp_add_inline_script('frumbik-admin-inline', $script);
        }
    }

    /**
     * Handle table filters
     */
    public function handle_table_filters($query) {
        global $pagenow;
        
        if (!is_admin() || $pagenow !== 'edit.php') {
            return;
        }
        
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post type check for query filter, no data modification.
        if (!isset($_GET['post_type']) || \sanitize_text_field(\wp_unslash($_GET['post_type'])) !== Constants::POST_TYPE_AFFILIATE_LINK) {
            return;
        }
        
        // Handle category filter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table filter, no data modification.
        if (!empty($_GET['filter_by_category'])) {
            $query->query_vars['tax_query'][] = array(
                'taxonomy' => Constants::TAXONOMY_AFFILIATE_CATEGORY,
                'field' => 'slug',
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table filter, no data modification.
                'terms' => \sanitize_text_field(\wp_unslash($_GET['filter_by_category']))
            );
        }

        // Handle tag filter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table filter, no data modification.
        if (!empty($_GET['filter_by_tag'])) {
            $query->query_vars['tax_query'][] = array(
                'taxonomy' => Constants::TAXONOMY_AFFILIATE_TAG,
                'field' => 'slug',
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table filter, no data modification.
                'terms' => \sanitize_text_field(\wp_unslash($_GET['filter_by_tag']))
            );
        }

        // Handle redirect type filter
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table filter, no data modification.
        if (!empty($_GET['filter_by_redirect_type'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin list table filter, no data modification.
            $redirect_type = \sanitize_text_field(\wp_unslash($_GET['filter_by_redirect_type']));
            
            $query->query_vars['meta_query'][] = array(
                'relation' => 'OR',
                array(
                    'key' => Constants::META_REDIRECT_TYPE,
                    'value' => $redirect_type,
                    'compare' => '='
                ),
                array(
                    'key' => Constants::META_REDIRECT_TYPE,
                    'compare' => 'NOT EXISTS',
                    'value' => get_option(Constants::OPTION_REDIRECT_TYPE, Constants::REDIRECT_301) === $redirect_type ? 'match_default' : 'no_match'
                )
            );
            
            // If filtering by default redirect type, also include posts without meta
            if (get_option(Constants::OPTION_REDIRECT_TYPE, Constants::REDIRECT_301) === $redirect_type) {
                $query->query_vars['meta_query'][count($query->query_vars['meta_query']) - 1][1]['compare'] = 'NOT EXISTS';
            }
        }
    }
    
    /**
     * Add per page filter dropdown
     */
    public function add_per_page_filter() {
        global $typenow;
        
        if ($typenow === Constants::POST_TYPE_AFFILIATE_LINK) {
            $current_per_page = $this->get_current_per_page();
            $per_page_options = array(10, 20, 50, 100);
            
            echo '<select name="per_page" id="posts-per-page-select" style="float: none; margin-right: 5px;">';
            echo '<option value="">' . \esc_html__('Items per page', 'frumbik-affiliate-hub') . '</option>';
            
            foreach ($per_page_options as $option) {
                printf(
                    '<option value="%s" %s>%s %s</option>',
                    \esc_attr((string) $option),
                    \selected($current_per_page, $option, false),
                    \esc_html((string) $option),
                    \esc_html__('items', 'frumbik-affiliate-hub')
                );
            }
            
            echo '</select>';
            
            // Add JavaScript for automatic form submission
            $script = '
                jQuery(document).ready(function($) {
                    $("#posts-per-page-select").on("change", function() {
                        var perPage = $(this).val();
                        var url = new URL(window.location.href);
                        if (perPage) {
                            url.searchParams.set("per_page", perPage);
                        } else {
                            url.searchParams.delete("per_page");
                        }
                        url.searchParams.delete("paged"); // Reset to first page
                        window.location.href = url.toString();
                    });
                });
            ';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
            wp_add_inline_script('frumbik-admin-inline', $script);
        }
    }

    /**
     * Get current posts per page setting
     */
    private function get_current_per_page() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination display parameter, no data modification.
        if (isset($_GET['per_page']) && is_numeric($_GET['per_page'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination display parameter, no data modification.
            return intval($_GET['per_page']);
        }
        return 50; // Default
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts($hook_suffix) {
        global $typenow, $pagenow;
        
        // Only load on affiliate link pages and our admin pages
        $our_pages = array(
            'frumbik-link-scanner',
            'frumbik-analytics',
            'frumbik-unified-settings',
            'frumbik-amazon-products',
            'frumbik-amazon-analytics',
            'frumbik-amazon-bulk-import',
            'frumbik-migration',
        );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection for script enqueuing.
        $current_page  = isset( $_GET['page'] ) ? sanitize_text_field( wp_unslash( $_GET['page'] ) ) : '';
        $load_on_pages = $typenow === Constants::POST_TYPE_AFFILIATE_LINK || in_array( $current_page, $our_pages, true );

        if (!$load_on_pages) {
            return;
        }
        
        // Register inline script handles
        wp_register_script('frumbik-admin-inline', false);
        wp_enqueue_script('frumbik-admin-inline');

        wp_register_style('frumbik-admin-inline', false);
        wp_enqueue_style('frumbik-admin-inline');

        // Enqueue QR Code scripts on affiliate link screens (list & edit).
        if ( $typenow === Constants::POST_TYPE_AFFILIATE_LINK ) {
            wp_enqueue_script(
                'frumbik-qrcode-lib',
                FRUMBIK_URL . 'assets/js/qrcode-generator.min.js',
                array(),
                '1.0.0',
                true
            );
            wp_enqueue_script(
                'frumbik-qrcode',
                FRUMBIK_URL . 'assets/js/affiliate-hub-qrcode.js',
                array( 'jquery', 'frumbik-qrcode-lib' ),
                FRUMBIK_VERSION,
                true
            );
            wp_localize_script(
                'frumbik-qrcode',
                'frumbikQR',
                array(
                    'downloadLabel' => __( 'Download PNG', 'frumbik-affiliate-hub' ),
                    'closeLabel'    => __( 'Close', 'frumbik-affiliate-hub' ),
                )
            );
        }
    }
    
    /**
     * Filter posts per page based on user selection
     */
    public function custom_posts_per_page($per_page, $post_type) {
        if ($post_type === Constants::POST_TYPE_AFFILIATE_LINK) {
            $custom_per_page = $this->get_current_per_page();
            if (in_array($custom_per_page, array(10, 20, 50, 100))) {
                return $custom_per_page;
            }
        }
        return $per_page;
    }
    
    /**
     * Force highlight custom menu items using JavaScript as fallback
     */
    public function highlight_custom_menu() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection for menu highlighting, no data modification.
        if (!isset($_GET['page'])) {
            return;
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection for menu highlighting, no data modification.
        $page = sanitize_text_field( wp_unslash( $_GET['page'] ) );
        $our_pages = array(
            'frumbik-link-scanner',
            'frumbik-analytics',
            'frumbik-unified-settings',
            'frumbik-amazon-products',
            'frumbik-amazon-analytics',
            'frumbik-amazon-bulk-import',
            'frumbik-migration',
        );

        if (!in_array($page, $our_pages)) {
            return;
        }
        
        // Add viewport meta tag for responsive design on admin pages
        if ($page === 'frumbik-link-scanner') {
            echo '<meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">';
        }
        
        // Pass dynamic values safely via wp_localize_script; inline JS uses only the localized object.
        wp_localize_script( 'frumbik-admin-inline', 'frumbikMenuData', array(
            'editUrl'     => 'edit.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK,
            'currentPage' => $page,
        ) );

        wp_add_inline_script( 'frumbik-admin-inline',
            'jQuery(document).ready(function($) {' .
            '  var editSel = "#adminmenu a[href=\"" + frumbikMenuData.editUrl + "\"]";' .
            '  var pageSel = "#adminmenu a[href*=\"page=" + frumbikMenuData.currentPage + "\"]";' .
            '  $("#adminmenu .wp-has-submenu").removeClass("wp-has-current-submenu wp-menu-open current");' .
            '  $("#adminmenu .wp-submenu li").removeClass("current");' .
            '  $(editSel).closest(".wp-has-submenu").addClass("wp-has-current-submenu wp-menu-open current");' .
            '  $(pageSel).closest("li").addClass("current");' .
            '  $(editSel).parent().addClass("current");' .
            '});'
        );
    }

    /**
     * Block external plugins from adding columns to affiliate links table
     * This method runs with high priority (999) to override other plugins
     */
    public function block_external_columns($columns) {
        // Define our allowed columns only
        $allowed_columns = array(
            'cb' => isset($columns['cb']) ? $columns['cb'] : '',
            'title' => isset($columns['title']) ? $columns['title'] : '',
            'link_id' => __('Link ID', 'frumbik-affiliate-hub'),
            'cloaked_url' => __('Cloaked URL', 'frumbik-affiliate-hub'),
            'destination_url' => __('Destination URL', 'frumbik-affiliate-hub'),
            'redirect_type' => __('Redirect Type', 'frumbik-affiliate-hub')
        );
        
        // Add taxonomy columns if they exist
        $category_key = 'taxonomy-' . Constants::TAXONOMY_AFFILIATE_CATEGORY;
        $tag_key = 'taxonomy-' . Constants::TAXONOMY_AFFILIATE_TAG;
        
        if (isset($columns[$category_key])) {
            $allowed_columns[$category_key] = $columns[$category_key];
        }
        
        if (isset($columns[$tag_key])) {
            $allowed_columns[$tag_key] = $columns[$tag_key];
        }
        
        // Add stats columns only if enabled
        if (get_option(Constants::OPTION_ENABLE_STATS, '1') && !get_option(Constants::OPTION_SAFE_MODE, false)) {
            $allowed_columns['clicks'] = __('Clicks', 'frumbik-affiliate-hub');
            $allowed_columns['last_clicked'] = __('Last Clicked', 'frumbik-affiliate-hub');
        }

        // Expiration column (2.4.0) — must mirror custom_columns() or this
        // priority-999 filter strips it again.
        $allowed_columns['expires'] = __('Expires', 'frumbik-affiliate-hub');

        // Add date column at the very end (last column)
        if (isset($columns['date'])) {
            $allowed_columns['date'] = $columns['date'];
        }
        
        // Log blocked columns for debugging (only in debug mode)
        if (defined('WP_DEBUG') && WP_DEBUG) {
            $blocked = array_diff_key($columns, $allowed_columns);
            if (!empty($blocked)) {
                // Blocked external columns from other plugins
            }
        }
        
        return $allowed_columns;
    }
    
    /**
     * Display GeoLocation page
     */
    public function display_geolocation_page() {
        if (isset($this->geo_admin)) {
            $this->geo_admin->render_admin_page();
        } elseif (class_exists('Frumbik\\AffiliateHub\\Admin\\GeoLocationAdmin')) {
            $geo_admin = new \Frumbik\AffiliateHub\Admin\GeoLocationAdmin();
            $geo_admin->render_admin_page();
        } else {
            echo '<div class="wrap">';
            echo '<h1>' . esc_html__('GeoLocation Analytics', 'frumbik-affiliate-hub') . '</h1>';
            echo '<div class="notice notice-error"><p>' . esc_html__('GeoLocation module is not available.', 'frumbik-affiliate-hub') . '</p></div>';
            echo '</div>';
        }
    }
    
    /**
     * Register AJAX handlers - must be called during 'init' action
     */
    public function register_ajax_handlers() {
        // Register module save handler
        add_action('wp_ajax_frumbik_save_modules', array($this, 'ajax_save_modules'));
    }

    /**
     * AJAX handler for saving modules
     */
    public function ajax_save_modules() {
        // Verify nonce
        if (!isset($_POST['frumbik_settings_nonce']) || 
            !\wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST['frumbik_settings_nonce'])), 'frumbik_settings_modules')) {
            
            \wp_send_json_error([
                'message' => __('Security check failed. Please refresh the page and try again.', 'frumbik-affiliate-hub')
            ]);
        }
        
        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error([
                'message' => __('You do not have permission to perform this action.', 'frumbik-affiliate-hub')
            ]);
        }
        
        // Get ModulesTab instance and save
        $modules_tab_file = __DIR__ . '/../Admin/Settings/ModulesTab.php';
        
        if (!file_exists($modules_tab_file)) {
            wp_send_json_error([
                'message' => __('ModulesTab file not found.', 'frumbik-affiliate-hub')
            ]);
        }
        
        require_once $modules_tab_file;
        
        if (!class_exists('Frumbik\\AffiliateHub\\Admin\\Settings\\ModulesTab')) {
            wp_send_json_error([
                'message' => __('ModulesTab class not found.', 'frumbik-affiliate-hub')
            ]);
        }
        
        $modules_tab = new \Frumbik\AffiliateHub\Admin\Settings\ModulesTab();
        
        // Extract module data - WordPress sends checkboxes as modules[module_name]=on
        // Instead of looping through entire $_POST, check if modules array exists
        $modules_data = array();

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via wp_verify_nonce().
        if (isset($_POST['modules']) && is_array($_POST['modules'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via wp_verify_nonce().
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each key/value sanitized individually below via sanitize_text_field().
            foreach ($_POST['modules'] as $module_key => $module_value) {
                $sanitized_key = \sanitize_text_field(\wp_unslash($module_key));
                $sanitized_value = \sanitize_text_field(\wp_unslash($module_value));
                $modules_data[$sanitized_key] = $sanitized_value;
            }
        }

        // Prepare data array with only the modules field
        $converted_post = array();
        if (!empty($modules_data)) {
            $converted_post['modules'] = $modules_data;
        }
        
        $result = $modules_tab->save($converted_post);
        
        if ($result === null) {
            wp_send_json_error([
                'message' => __('Save method returned null.', 'frumbik-affiliate-hub')
            ]);
        }
        
        if ($result) {
            wp_send_json_success([
                'message' => __('Settings saved successfully!', 'frumbik-affiliate-hub')
            ]);
        } else {
            wp_send_json_error([
                'message' => __('Save method returned false.', 'frumbik-affiliate-hub')
            ]);
        }
    }
}
