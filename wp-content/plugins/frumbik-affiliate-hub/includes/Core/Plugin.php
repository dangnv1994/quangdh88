<?php

namespace Frumbik\AffiliateHub\Core;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Main Plugin Class
 *
 * @package AffiliateHub
 * @subpackage Core
 */

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Core\FastRedirect;
use Frumbik\AffiliateHub\Core\DatabaseMigration;

/**
 * Main plugin class - Singleton pattern
 */
class Plugin {
    
    /**
     * Single instance of the plugin
     */
    private static $instance = null;

    /**
     * Option holding "category.check => unix time of the last alert" for the
     * critical-health e-mail, so an unresolved issue is not mailed again on
     * every hourly cron run.
     */
    const HEALTH_ALERT_LOG_OPTION = 'frumbik_health_alert_log';

    /**
     * Minimum time (seconds) before the same critical issue is e-mailed again.
     */
    const HEALTH_ALERT_REPEAT_SECONDS = 86400;

    /**
     * Plugin version
     */
    public $version;
    
    /**
     * Module manager instance
     */
    public $modules;
    
    /**
     * Fast redirect system instance
     */
    public $fast_redirect;
    
    /**
     * Admin instance
     */
    public $admin;
    
    /**
     * Get single instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        $this->version = defined('FRUMBIK_VERSION') ? FRUMBIK_VERSION : '1.0.0';
        $this->init();
    }
    
    /**
     * Initialize the plugin
     */
    private function init() {
        // Initialize core components
    \add_action('init', array($this, 'init_components'), 5);
        
        // Initialize admin
        if (\is_admin()) {
            \add_action('init', array($this, 'init_admin'), 10);
        }
        
        // Initialize frontend
    \add_action('init', array($this, 'init_frontend'), 15);
        
        // Initialize fast redirect system
        $this->fast_redirect = new FastRedirect();
        $this->fast_redirect->init();
        
        // Add rewrite rules
    \add_action('init', array($this, 'add_rewrite_rules'), 20);
        
        // Handle template redirect (only if fast redirect is disabled)
    \add_action('template_redirect', array($this, 'handle_redirect_conditional'));
        
        // Custom permalink structure for affiliate links
    \add_filter('post_type_link', array($this, 'custom_post_type_link'), 10, 2);
        
        // Clean up click data when affiliate link is permanently deleted
        \add_action( 'before_delete_post', array( $this, 'cleanup_link_click_data' ) );

        // Schedule deferred rewrite rules flush when affiliate link is saved
    \add_action('save_post', array($this, 'maybe_flush_rewrite_rules'), 10, 3);

        // Process any deferred rewrite rules flush on admin_init
    \add_action('admin_init', array($this, 'process_deferred_rewrite_flush'));

        // Also flush on plugin activation to ensure our rules are active
    \register_activation_hook(FRUMBIK_FILE, 'flush_rewrite_rules');
        
        // Enqueue scripts and styles
    \add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_assets'));
    \add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));

        // Background bot IP verification (static handler — registered
        // unconditionally so wp-cron always finds it; NOT gated by the
        // enterprise-init transient).
        \add_action('frumbik_verify_bot', array('Frumbik\\AffiliateHub\\Modules\\BotVerifier', 'background_verify'), 10, 1);

        // Cron handlers — also registered unconditionally. They used to sit
        // behind the 5-minute frumbik_enterprise_initialized transient in
        // init_enterprise_components(), so wp-cron runs inside that window
        // found no callbacks and the events fired into the void.
        \add_action('frumbik_health_check', array($this, 'handle_health_check'));
        \add_action('frumbik_cleanup_old_data', array($this, 'handle_cleanup_old_data'));

        // Link expiration (2.4.0): hourly cron drafts published links whose
        // expiry passed with the 'unpublish' action. Self-healing schedule so
        // existing installs pick it up without reactivation.
        \add_action('frumbik_expire_links', array('Frumbik\\AffiliateHub\\Core\\DestinationResolver', 'cron_unpublish_expired'));
        \add_action('init', array($this, 'maybe_schedule_expire_cron'), 20);

        // Weekly analytics e-mail report (2.5.0): opt-in cron; scheduling
        // happens on settings save, the init hook only self-heals a missing
        // event on enabled installs.
        \add_action(\Frumbik\AffiliateHub\Core\WeeklyReport::CRON_HOOK, array('Frumbik\\AffiliateHub\\Core\\WeeklyReport', 'handle'));
        \add_action('init', array('Frumbik\\AffiliateHub\\Core\\WeeklyReport', 'maybe_schedule'), 20);

        // Any status change of an affiliate link must drop its cached
        // path->ID row, or the old redirect keeps working for up to 5 minutes
        // on persistent-object-cache sites.
        \add_action('transition_post_status', array($this, 'flush_redirect_cache_on_status_change'), 10, 3);
    }

    /**
     * Schedule the hourly link-expiration cron if missing.
     */
    public function maybe_schedule_expire_cron() {
        if ( ! \wp_next_scheduled( 'frumbik_expire_links' ) ) {
            \wp_schedule_event( time(), 'hourly', 'frumbik_expire_links' );
        }
    }

    /**
     * Flush the FastRedirect path cache when an affiliate link changes status.
     *
     * @param string   $new_status New post status.
     * @param string   $old_status Old post status.
     * @param \WP_Post $post       The post object.
     */
    public function flush_redirect_cache_on_status_change( $new_status, $old_status, $post ) {
        if ( $new_status === $old_status || ! $post instanceof \WP_Post ) {
            return;
        }
        if ( \Frumbik\AffiliateHub\Core\Constants::POST_TYPE_AFFILIATE_LINK !== $post->post_type ) {
            return;
        }
        FastRedirect::flush_link_cache( $post->ID );
    }
    
    /**
     * Clean up click tracking data when an affiliate link is permanently deleted.
     *
     * @param int $post_id The post ID being deleted.
     */
    public function cleanup_link_click_data( $post_id ) {
        if ( \get_post_type( $post_id ) !== Constants::POST_TYPE_AFFILIATE_LINK ) {
            return;
        }

        global $wpdb;
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup on post deletion
        $wpdb->delete( $table_clicks, array( 'link_id' => $post_id ), array( '%d' ) );

        \delete_post_meta( $post_id, Constants::META_CLICK_COUNT );
        \delete_post_meta( $post_id, Constants::META_UNIQUE_CLICKS );
        \delete_post_meta( $post_id, Constants::META_LAST_CLICKED );
    }

    /**
     * Initialize enterprise core components (Phase 2) with optimization
     */
    private function init_enterprise_components() {
        // Always run migration check first — BEFORE the transient guard.
        // migrate_to_latest() is cheap (one get_option + version_compare) and must not be
        // skipped by the initialization cache, otherwise a plugin upgrade that bumps DB_VERSION
        // would never trigger the data migration on existing installs.
        if (class_exists('Frumbik\\AffiliateHub\\Core\\DatabaseMigration')) {
            $db_migration = new DatabaseMigration();
            $db_migration->migrate_to_latest();
        }

        // Check if enterprise components are already initialized (cache for 5 minutes)
        if (get_transient('frumbik_enterprise_initialized')) {
            return;
        }
        
        // Initialize enterprise components
        \Frumbik\AffiliateHub\Core\Logger::info('Initializing enterprise components');
        
        // Initialize Logger with environment-specific config
        if (class_exists('Frumbik\\AffiliateHub\\Core\\Logger')) {
            \Frumbik\AffiliateHub\Core\Logger::init();
            \Frumbik\AffiliateHub\Core\Logger::info('Enterprise Logger initialized');
        }
        
        // Initialize ValidationEngine
        if (class_exists('Frumbik\\AffiliateHub\\Core\\ValidationEngine')) {
            \Frumbik\AffiliateHub\Core\ValidationEngine::init();
            \Frumbik\AffiliateHub\Core\Logger::info('ValidationEngine initialized');
        }
        
        // Initialize HealthChecker
        if (class_exists('Frumbik\\AffiliateHub\\Core\\HealthChecker')) {
            // Schedule health checks only once
            if (!\wp_next_scheduled('frumbik_health_check')) {
                \wp_schedule_event(time(), 'hourly', 'frumbik_health_check');
            }
            \Frumbik\AffiliateHub\Core\Logger::info('HealthChecker initialized');
        }
        
        // Cron handlers (frumbik_health_check / frumbik_cleanup_old_data) are
        // registered unconditionally in init() — hook registration is
        // per-request and must never be gated by a persistence transient.

        \Frumbik\AffiliateHub\Core\Logger::info('Enterprise core components initialized successfully');
        
        // Initialize Cache Warming System
        if (class_exists('Frumbik\\AffiliateHub\\Core\\CacheWarmer')) {
            new \Frumbik\AffiliateHub\Core\CacheWarmer();
            \Frumbik\AffiliateHub\Core\Logger::info('Cache warming system initialized');
        }
        
        // Cache the initialization for 5 minutes
        set_transient('frumbik_enterprise_initialized', true, 300);
    }
    
    /**
     * Initialize core components
     */
    public function init_components() {
        // Initialize enterprise core components first
        $this->init_enterprise_components();
        
        // Check if safe mode should be enabled
        if (class_exists('Frumbik\\AffiliateHub\\Core\\SafeMode')) {
            if (\Frumbik\AffiliateHub\Core\SafeMode::should_enable()) {
                \Frumbik\AffiliateHub\Core\SafeMode::enable();
            }
        }
        
        // Register custom post type and taxonomy
        $this->register_post_types();
        $this->register_taxonomies();
        
        // Initialize controllers only if not in safe mode
    if (!\get_option(Constants::OPTION_SAFE_MODE, false)) {
            if (class_exists('Frumbik\\AffiliateHub\\Controllers\\LinkController')) {
                new \Frumbik\AffiliateHub\Controllers\LinkController();
            }
            // Note: AnalyticsDashboard is initialized in Admin.php
            
            // Initialize module manager if class exists
            if (class_exists('Frumbik\\AffiliateHub\\Modules\\ModuleManager')) {
                $this->modules = new \Frumbik\AffiliateHub\Modules\ModuleManager();
            }
        }
    }
    
    /**
     * Initialize admin components
     */
    public function init_admin() {
        if (class_exists('Frumbik\\AffiliateHub\\Core\\Admin')) {
            $this->admin = new \Frumbik\AffiliateHub\Core\Admin();
        } else {
        }
    }
    
    /**
     * Initialize frontend components
     */
    public function init_frontend() {
        // Initialize click tracking for frontend (always active unless explicitly disabled)
        if (\get_option(Constants::OPTION_ENABLE_STATS, '1')) {
            // Use the existing ClickTracker instance from ModuleManager to avoid duplicates
            if ($this->modules && $this->modules->has_module('ClickTracker')) {
                $click_tracker = $this->modules->get_module('ClickTracker');
                if ($click_tracker) {
                    // Initialize frontend features (scripts, content filters)
                    if (!\is_admin()) {
                        $click_tracker->init_frontend();
                    }

                    // Always initialize AJAX handlers (needed for admin-ajax.php)
                    $click_tracker->init_ajax();
                }
            }
        }
    }
    
    /**
     * Register custom post types
     */
    private function register_post_types() {
        // Get the current link prefix for rewrite slug
        $link_prefix = \get_option('frumbik_link_prefix', 'go');
        
        // Register affiliate link post type
        \register_post_type(Constants::POST_TYPE_AFFILIATE_LINK, array(
            'labels' => array(
                'name' => \__('Affiliate Links', 'frumbik-affiliate-hub'),
                'singular_name' => \__('Affiliate Link', 'frumbik-affiliate-hub'),
                'all_items' => \__('All Links', 'frumbik-affiliate-hub'),
                'add_new' => \__('Add New', 'frumbik-affiliate-hub'),
                'add_new_item' => \__('Add New Link', 'frumbik-affiliate-hub'),
                'edit_item' => \__('Edit Link', 'frumbik-affiliate-hub'),
                'new_item' => \__('New Link', 'frumbik-affiliate-hub'),
                'view_item' => \__('View Link', 'frumbik-affiliate-hub'),
                'view_items' => \__('View Links', 'frumbik-affiliate-hub'),
                'search_items' => \__('Search Links', 'frumbik-affiliate-hub'),
                'not_found' => \__('No links found.', 'frumbik-affiliate-hub'),
                'not_found_in_trash' => \__('No links found in Trash.', 'frumbik-affiliate-hub'),
            ),
            'public' => false,
            'publicly_queryable' => true,
            'show_ui' => true,
            'show_in_menu' => 'frumbik-affiliate-hub',
            'show_in_admin_bar' => true,
            'query_var' => true,
            'rewrite' => array('slug' => $link_prefix, 'with_front' => false),
            'capability_type' => 'post',
            'has_archive' => false,
            'hierarchical' => false,
            'menu_position' => 85,
            'menu_icon' => 'dashicons-admin-links',
            'supports' => array('title', 'custom-fields'),
            'taxonomies' => array(Constants::TAXONOMY_AFFILIATE_CATEGORY, Constants::TAXONOMY_AFFILIATE_TAG),
            'show_in_rest' => false
        ));
    }
    
    /**
     * Register taxonomies
     */
    private function register_taxonomies() {
        // Register affiliate link categories
        \register_taxonomy(Constants::TAXONOMY_AFFILIATE_CATEGORY, Constants::POST_TYPE_AFFILIATE_LINK, array(
            'labels' => array(
                'name' => \__('Link Categories', 'frumbik-affiliate-hub'),
                'singular_name' => \__('Link Category', 'frumbik-affiliate-hub'),
                'search_items' => \__('Search Categories', 'frumbik-affiliate-hub'),
                'all_items' => \__('All Categories', 'frumbik-affiliate-hub'),
                'parent_item' => \__('Parent Category', 'frumbik-affiliate-hub'),
                'parent_item_colon' => \__('Parent Category:', 'frumbik-affiliate-hub'),
                'edit_item' => \__('Edit Category', 'frumbik-affiliate-hub'),
                'update_item' => \__('Update Category', 'frumbik-affiliate-hub'),
                'add_new_item' => \__('Add New Category', 'frumbik-affiliate-hub'),
                'new_item_name' => \__('New Category Name', 'frumbik-affiliate-hub'),
                'menu_name' => \__('Categories', 'frumbik-affiliate-hub')
            ),
            'hierarchical' => true,
            'show_ui' => true,
            'show_admin_column' => true,
            'query_var' => true,
            'rewrite' => array('slug' => 'affiliate-category'),
            'show_in_rest' => true,
            'public' => false,
            'publicly_queryable' => false,
            'show_in_nav_menus' => false,
            'show_tagcloud' => false,
            'capabilities' => array(
                'manage_terms' => 'manage_categories',
                'edit_terms'   => 'manage_categories',
                'delete_terms' => 'manage_categories',
                'assign_terms' => 'edit_posts',
            ),
        ));
        
        // Register affiliate link tags
        \register_taxonomy(Constants::TAXONOMY_AFFILIATE_TAG, Constants::POST_TYPE_AFFILIATE_LINK, array(
            'labels' => array(
                'name' => \__('Link Tags', 'frumbik-affiliate-hub'),
                'singular_name' => \__('Link Tag', 'frumbik-affiliate-hub'),
                'search_items' => \__('Search Tags', 'frumbik-affiliate-hub'),
                'all_items' => \__('All Tags', 'frumbik-affiliate-hub'),
                'edit_item' => \__('Edit Tag', 'frumbik-affiliate-hub'),
                'update_item' => \__('Update Tag', 'frumbik-affiliate-hub'),
                'add_new_item' => \__('Add New Tag', 'frumbik-affiliate-hub'),
                'new_item_name' => \__('New Tag Name', 'frumbik-affiliate-hub'),
                'menu_name' => \__('Tags', 'frumbik-affiliate-hub'),
                'popular_items' => \__('Popular Tags', 'frumbik-affiliate-hub'),
                'separate_items_with_commas' => \__('Separate tags with commas', 'frumbik-affiliate-hub'),
                'add_or_remove_items' => \__('Add or remove tags', 'frumbik-affiliate-hub'),
                'choose_from_most_used' => \__('Choose from the most used tags', 'frumbik-affiliate-hub'),
                'not_found' => \__('No tags found.', 'frumbik-affiliate-hub'),
            ),
            'hierarchical' => false,
            'show_ui' => true,
            'show_admin_column' => true,
            'query_var' => true,
            'rewrite' => array('slug' => 'affiliate-tag'),
            'show_in_rest' => true,
            'public' => false,
            'publicly_queryable' => false,
            'show_in_nav_menus' => false,
            'show_tagcloud' => true,
            'capabilities' => array(
                'manage_terms' => 'manage_categories',
                'edit_terms'   => 'manage_categories',
                'delete_terms' => 'manage_categories',
                'assign_terms' => 'edit_posts',
            ),
        ));
    }
    
    /**
     * Add rewrite rules for affiliate links
     */
    public function add_rewrite_rules() {
        // Keep the original rule for backward compatibility with global prefix
        $link_prefix = \get_option('frumbik_link_prefix', 'go');
        if (!empty($link_prefix)) {
            \add_rewrite_rule(
                '^' . $link_prefix . '/([^/]+)/?$',
                'index.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK . '&name=$matches[1]',
                'top'
            );
        }
        
        // Add specific rewrite rules for existing affiliate links
        $this->add_specific_affiliate_rules();
        
        // Add rewrite rule for preview links (for WordPress "Preview Changes" button)
        \add_rewrite_rule(
            '^$', // Match empty path (home page with query vars)
            'index.php',
            'top'
        );
        
        // Universal fallback rule for new affiliate links - with exclusions to prevent conflicts
        \add_rewrite_rule(
            '^(?!wp-admin|wp-content|wp-includes|wp-json|xmlrpc|robots\.txt|sitemap|feed|admin|login|register|dashboard|contact|donate|about|privacy|terms)([a-zA-Z0-9\-_/]+)/?$',
            'index.php?affiliate_full_path=$matches[1]',
            'bottom'
        );
        
        // Add query vars to WordPress (only once)
    \add_filter('query_vars', function($vars) {
            $vars[] = 'affiliate_full_path';
            $vars[] = 'affiliate_hub_link';
            return $vars;
        });
    }
    
    /**
     * Add specific rewrite rules for existing affiliate links
     */
    private function add_specific_affiliate_rules() {
        global $wpdb;
        
        // Get all published affiliate links with their full slugs (cached to avoid repeated scans)
        $cache_key = 'ah_specific_rules_links';
        $affiliate_links = \wp_cache_get($cache_key, 'frumbik');
        if (false === $affiliate_links) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only scan to build rewrite rules; cached below
            $affiliate_links = $wpdb->get_results($wpdb->prepare("
            SELECT p.ID, pm.meta_value as full_slug
            FROM %i p
            INNER JOIN %i pm ON p.ID = pm.post_id
            WHERE pm.meta_key = %s
            AND p.post_type = %s
            AND p.post_status = 'publish'
            AND pm.meta_value != ''
        ", $wpdb->posts, $wpdb->postmeta, Constants::META_FULL_SLUG, Constants::POST_TYPE_AFFILIATE_LINK));
            \wp_cache_set($cache_key, $affiliate_links, 'frumbik', 300);
        }
        
        // Add a specific rule for each affiliate link
        foreach ($affiliate_links as $link) {
            $full_slug = trim($link->full_slug, '/');
            if ($full_slug) {
                // Escape special regex characters
                $escaped_slug = preg_quote($full_slug, '/');
                
                \add_rewrite_rule(
                    '^' . $escaped_slug . '/?$',
                    'index.php?affiliate_full_path=' . urlencode($full_slug),
                    'top'
                );
            }
        }
    }
    
    /**
     * Conditional redirect handler - only runs if fast redirect is disabled
     */
    public function handle_redirect_conditional() {
        // Skip if fast redirect is enabled (it handles redirects earlier)
        if (\get_option(Constants::OPTION_ENABLE_FAST_REDIRECT, '1') === '1') {
            return;
        }
        
        // Use the original redirect logic
        $this->handle_redirect();
    }
    
    /**
     * Handle affiliate link redirects (original method)
     */
    public function handle_redirect() {
        global $wp_query;
        
        $affiliate_full_path = \get_query_var('affiliate_full_path');
        
        // Check for full path custom routing first
        if ($affiliate_full_path) {
            // IMPORTANT: Check if this is an existing WordPress page/post first
            $existing_page = \get_page_by_path($affiliate_full_path);
            $existing_post = \get_page_by_path($affiliate_full_path, OBJECT, 'post');
            
            if ($existing_page || $existing_post) {
                return; // Let WordPress handle its own content
            }
            
            // Look for a link with this full path
            $post = $this->find_link_by_full_path($affiliate_full_path);
            
            if ($post && class_exists('Frumbik\\AffiliateHub\\Models\\AffiliateLink')) {
                try {
                    $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post->ID);
                    $affiliate_link->redirect();
                    return; // Stop processing
                } catch (\Exception $e) {
                    // Don't die here, let WordPress handle normally
                }
            } else {
                // CRITICAL: Set 404 if no affiliate link AND no WordPress page found
                $wp_query->set_404();
                \status_header(404);
                return;
            }
        }
        
        // Handle standard WordPress post type routing (including preview)
        else if (\is_singular(Constants::POST_TYPE_AFFILIATE_LINK)) {
            $post = \get_queried_object();
            
            if ($post && class_exists('Frumbik\\AffiliateHub\\Models\\AffiliateLink')) {
                try {
                    // Validate post ID before creating model
                    if (!$post->ID || $post->post_type !== Constants::POST_TYPE_AFFILIATE_LINK) {
                        \wp_die(\esc_html__('Invalid affiliate link.', 'frumbik-affiliate-hub'), \esc_html__('Not Found', 'frumbik-affiliate-hub'), array('response' => 404));
                        return;
                    }
                    
                    $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post->ID);
                    $affiliate_link->redirect();
                } catch (\InvalidArgumentException $e) {
                    // Invalid link arguments
                    \wp_die(\esc_html__('Affiliate link not found.', 'frumbik-affiliate-hub'), \esc_html__('Not Found', 'frumbik-affiliate-hub'), array('response' => 404));
                } catch (\Exception $e) {
                    // Other errors
                    \wp_die(\esc_html__('Affiliate link error.', 'frumbik-affiliate-hub'), \esc_html__('Error', 'frumbik-affiliate-hub'), array('response' => 500));
                }
            }
        }
    }
    
    /**
     * Find affiliate link by full path
     */
    private function find_link_by_full_path($full_path) {
        global $wpdb;
        
        // Clean the path
        $full_path = trim($full_path, '/');
        
        // First try to find by full slug meta field (short cache)
        $cache_key = 'ah_find_full_path_' . md5($full_path);
        $post_id = \wp_cache_get($cache_key, 'frumbik');
        if (false === $post_id) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Targeted lookup on indexed meta
            $post_id = $wpdb->get_var($wpdb->prepare("
            SELECT p.ID
            FROM %i p
            INNER JOIN %i pm ON p.ID = pm.post_id
            WHERE pm.meta_key = %s
            AND pm.meta_value = %s
            AND p.post_type = %s
            AND p.post_status = 'publish'
        ", $wpdb->posts, $wpdb->postmeta, Constants::META_FULL_SLUG, $full_path, Constants::POST_TYPE_AFFILIATE_LINK));
            if ($post_id) { \wp_cache_set($cache_key, $post_id, 'frumbik', 60); }
        }
        
        if ($post_id) {
            return \get_post($post_id);
        }
        
        // SECURITY FIX: DO NOT search by post_name without prefix validation
        // This fallback was allowing unauthorized access to affiliate links
        // If no full_slug match found, return null (404) for security
        return null;
    }
    
    /**
     * Enqueue frontend assets
     */
    public function enqueue_frontend_assets() {
        // Frontend assets are handled by ClickTracker module
        // to avoid conflicts and duplication
    }
    
    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        // Only load on affiliate link pages to avoid conflicts
        $allowed_hooks = array(
            'post.php',
            'post-new.php',
            'edit.php',
            'frumbik-analytics',
            'frumbik-link-scanner',
            'frumbik-unified-settings',
            'frumbik-geolocation',
            'toplevel_page_frumbik-affiliate-hub'
        );
        
        // Check if current page should load admin assets
        $load_assets = false;
        
        // Check hook
        foreach ($allowed_hooks as $allowed_hook) {
            if (strpos($hook, $allowed_hook) !== false) {
                $load_assets = true;
                break;
            }
        }
        
        // Check if we're editing affiliate links
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only admin screen detection.
        if (isset($_GET['post_type'])) {
            $pt = \sanitize_text_field(\wp_unslash($_GET['post_type']));
            if ($pt === Constants::POST_TYPE_AFFILIATE_LINK) {
                $load_assets = true;
            }
        }

        if (isset($_GET['post'])) {
            $post_id = (int) \absint($_GET['post']);
            $post_type = $post_id ? \get_post_type($post_id) : '';
            if ($post_type === Constants::POST_TYPE_AFFILIATE_LINK) {
                $load_assets = true;
            }
        }
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        
        if (!$load_assets) {
            return; // Don't load on other admin pages
        }
        
        \wp_enqueue_script(
            'frumbik-admin',
            FRUMBIK_URL . 'assets/js/admin.js',
            array('jquery'),
            $this->version,
            true
        );
        
        \wp_localize_script('frumbik-admin', 'frumbikAdmin', array(
            'ajaxUrl' => \admin_url('admin-ajax.php'),
            'nonce' => \wp_create_nonce('frumbik_admin_nonce'),
            'homeUrl' => \trailingslashit(\home_url()),
            'linkPrefix' => \sanitize_text_field( (string) \get_option( Constants::OPTION_LINK_PREFIX, 'go' ) ),
            'postType' => Constants::POST_TYPE_AFFILIATE_LINK,
            // Translatable strings
            'testing' => \__('Testing...', 'frumbik-affiliate-hub'),
            'working' => \__('Working!', 'frumbik-affiliate-hub'),
            'error' => \__('Error', 'frumbik-affiliate-hub'),
            'test_link' => \__('Test Link', 'frumbik-affiliate-hub'),
            'copied' => \__('Copied!', 'frumbik-affiliate-hub'),
            'copy_link' => \__('Copy Link', 'frumbik-affiliate-hub'),
            'confirm_delete' => \__('Are you sure you want to delete the selected links?', 'frumbik-affiliate-hub'),
            'clicks' => \__('Clicks', 'frumbik-affiliate-hub'),
            'invalidUrl' => \__('Please enter a valid destination URL first.', 'frumbik-affiliate-hub')
        ));
        
        \wp_enqueue_style(
            'frumbik-admin',
            FRUMBIK_URL . 'assets/css/admin.css',
            array(),
            $this->version
        );
    }
    
    /**
     * Schedule a deferred rewrite rules flush when affiliate link is saved or published.
     * Instead of flushing immediately (expensive DB operation), we set a transient
     * that will be picked up on the next admin_init.
     *
     * @param int $post_id Post ID
     * @param WP_Post $post Post object
     * @param bool $update Whether this is an update or a new post
     */
    public function maybe_flush_rewrite_rules($post_id, $post, $update) {
        // Only for affiliate links
        if ($post->post_type !== Constants::POST_TYPE_AFFILIATE_LINK) {
            return;
        }

        // Only if post is published or being published
        if ($post->post_status !== 'publish') {
            return;
        }

        // Avoid infinite loops and auto-saves
    if (\wp_is_post_revision($post_id) || \wp_is_post_autosave($post_id)) {
            return;
        }

        // Defer the expensive flush to admin_init via a transient flag
        \set_transient('frumbik_flush_rewrite_rules', true, HOUR_IN_SECONDS);
    }

    /**
     * Process deferred rewrite rules flush.
     *
     * Checks for the transient flag set during post save and performs the
     * expensive flush_rewrite_rules() only once on the next admin page load,
     * rather than on every individual post save.
     */
    public function process_deferred_rewrite_flush() {
        if (\get_transient('frumbik_flush_rewrite_rules')) {
            \delete_transient('frumbik_flush_rewrite_rules');
            $this->regenerate_affiliate_rewrite_rules();
        }
    }

    /**
     * Regenerate all affiliate rewrite rules
     * This ensures new links have their rules immediately
     */
    public function regenerate_affiliate_rewrite_rules() {
        // Remove all existing rewrite rules
        global $wp_rewrite;
        $wp_rewrite->flush_rules(false);
        
        // Re-add our rewrite rules (this will call add_rewrite_rules again)
        $this->add_rewrite_rules();
        
        // Final flush to commit changes
    \flush_rewrite_rules(false);
    }
    
    /**
     * Custom permalink structure for affiliate links
     * This ensures WordPress generates the correct URLs for our affiliate links
     * 
     * @param string $post_link The post's permalink
     * @param WP_Post $post The post object
     * @return string Modified permalink
     */
    public function custom_post_type_link($post_link, $post) {
        if ($post->post_type !== Constants::POST_TYPE_AFFILIATE_LINK) {
            return $post_link;
        }
        
        // Get the full slug from meta
    $full_slug = \get_post_meta($post->ID, Constants::META_FULL_SLUG, true);
        
        if ($full_slug) {
            // Use the full slug as stored in meta
            return \trailingslashit(\home_url()) . trim($full_slug, '/') . '/';
        }
        
        // Fallback to post_name if no full slug
    return \trailingslashit(\home_url()) . $post->post_name . '/';
    }
    
    /**
     * Handle cleanup of old data
     */
    public function handle_cleanup_old_data() {
        try {
            \Frumbik\AffiliateHub\Core\Logger::info('Old data cleanup started');

            $cleanup_days = \Frumbik\AffiliateHub\Core\ConfigManager::get('cleanup.retention_days', 90);
            $cutoff_date = gmdate('Y-m-d H:i:s', strtotime("-{$cleanup_days} days"));
            
            // Clean up old click data
            global $wpdb;
            $clicks_table = $wpdb->prefix . Constants::TABLE_LEGACY_CLICKS;
            
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check for legacy clicks table.
            if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $clicks_table)) === $clicks_table) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup of old click data from legacy table.
                $deleted = $wpdb->query($wpdb->prepare(
                    "DELETE FROM %i WHERE created_at < %s",
                    $clicks_table,
                    $cutoff_date
                ));
                
                \Frumbik\AffiliateHub\Core\Logger::info('Old click data cleaned up', [
                    'deleted_rows' => $deleted,
                    'cutoff_date' => $cutoff_date,
                ]);
            }
            
            // Clean up old transients
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup of expired transients.
            $wpdb->query($wpdb->prepare(
                "DELETE FROM %i WHERE option_name LIKE %s AND option_value < %d",
                $wpdb->options,
                '_transient_frumbik_metrics_%',
                time() - 86400
            ));
            
            // Clean up old log files if file logging is enabled
            $log_retention = \Frumbik\AffiliateHub\Core\ConfigManager::get('logging.file_retention_days', 30);

            // Use uploads directory for logs (WordPress.org compliance)
            $upload_dir = wp_upload_dir();
            $log_dir = $upload_dir['basedir'] . '/affiliate-hub-logs/';

            if (is_dir($log_dir)) {
                $files = glob($log_dir . '*.log');
                foreach ($files as $file) {
                    if (filemtime($file) < strtotime("-{$log_retention} days")) {
                        wp_delete_file($file);
                    }
                }
            }
            
        } catch (\Throwable $e) {
            // Catch \Throwable, not just \Exception: a PHP \Error (e.g. TypeError)
            // does NOT extend \Exception and would otherwise escape this handler and
            // kill the wp-cron run. \Throwable covers both \Error and \Exception.
            \Frumbik\AffiliateHub\Core\Logger::error('Cleanup failed', [
                'error' => $e->getMessage(),
                'file'  => $e->getFile(),
                'line'  => $e->getLine(),
            ]);
        }
    }
    
    /**
     * Handle health check
     *
     * HealthChecker::check_health() returns an array (see its @return), so this
     * consumer reads array keys instead of calling result-object methods.
     */
    public function handle_health_check() {
        try {
            // Settings → Health → "Enable Health Monitoring" (default on).
            // Until 2.5.2 the toggle was saved but never read here, so turning
            // the monitor off changed nothing.
            if (!\get_option(Constants::OPTION_ENABLE_HEALTH_MONITORING, '1')) {
                return;
            }

            \Frumbik\AffiliateHub\Core\Logger::debug('Health check started');

            $health_result = \Frumbik\AffiliateHub\Core\HealthChecker::check_health();

            // Defensive: check_health() is documented to return an array.
            if (!is_array($health_result)) {
                \Frumbik\AffiliateHub\Core\Logger::error('Health check returned unexpected type', [
                    'type' => is_object($health_result) ? get_class($health_result) : gettype($health_result),
                ]);
                return;
            }

            $overall_status = $health_result['overall_status'] ?? 'unknown';

            if ('healthy' !== $overall_status) {
                $failed_checks = $this->get_failed_health_checks($health_result);

                \Frumbik\AffiliateHub\Core\Logger::warning('Health check failed', [
                    'status' => $overall_status,
                    'failed_checks' => array_keys($failed_checks),
                ]);

                // E-mail the alert if critical — opt-in and rate-limited.
                if ('critical' === $overall_status) {
                    $this->maybe_send_health_alert($health_result);
                }
            }
        } catch (\Throwable $e) {
            // Catch \Throwable, not just \Exception: a PHP \Error (such as the
            // previous "Call to a member function on array") does NOT extend
            // \Exception, so a bare \Exception catch let it escape and kill the
            // hourly wp-cron run. \Throwable covers both \Error and \Exception.
            \Frumbik\AffiliateHub\Core\Logger::error('Health check failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }
    }

    /**
     * Flatten the nested health-check "checks" structure to the entries whose
     * status is not "healthy".
     *
     * HealthChecker structures checks as
     *   ['checks' => [ category => [ name => ['status'=>.., 'message'=>..] ] ]]
     * so this returns a flat map "category.name" => check-data for non-healthy
     * entries, matching how callers iterate and read ['message'].
     *
     * @param array $health_result Result from HealthChecker::check_health().
     * @return array<string,array>
     */
    private function get_failed_health_checks($health_result) {
        $failed = [];

        if (empty($health_result['checks']) || !is_array($health_result['checks'])) {
            return $failed;
        }

        foreach ($health_result['checks'] as $category => $category_checks) {
            if (!is_array($category_checks)) {
                continue;
            }
            foreach ($category_checks as $name => $check_data) {
                $status = (is_array($check_data) && isset($check_data['status'])) ? $check_data['status'] : 'unknown';
                if ('healthy' !== $status) {
                    $failed[$category . '.' . $name] = is_array($check_data) ? $check_data : [];
                }
            }
        }

        return $failed;
    }
    
    /**
     * Decide whether a critical health result should be e-mailed, and send it.
     *
     * Two gates, both missing until 2.5.2 (the alert went out on every hourly
     * run, to everyone, whatever the settings said):
     *
     *  1. Settings → Health → "Email Alerts" — opt-in, default off.
     *  2. A repeat limit: an issue that was already reported is not mailed
     *     again for HEALTH_ALERT_REPEAT_SECONDS. The limit is tracked per
     *     check ("database.tables"), not per result, so a NEW critical issue
     *     still alerts immediately while an old one is on cooldown, and a
     *     result flapping between two sets of issues cannot mail every hour.
     *
     * @param array $health_result Result from HealthChecker::check_health().
     * @return bool True when an e-mail was sent.
     */
    private function maybe_send_health_alert($health_result) {
        if ('1' !== (string) \get_option(Constants::OPTION_HEALTH_EMAIL_ALERTS, '0')) {
            return false;
        }

        // Only critical checks decide — warnings ride along in the e-mail body
        // but never trigger one.
        $critical_keys = [];
        foreach ($this->get_failed_health_checks($health_result) as $check_name => $check_data) {
            if (isset($check_data['status']) && 'critical' === $check_data['status']) {
                $critical_keys[] = $check_name;
            }
        }

        if (empty($critical_keys)) {
            return false;
        }

        $now = time();
        $alert_log = \get_option(self::HEALTH_ALERT_LOG_OPTION, []);
        if (!is_array($alert_log)) {
            $alert_log = [];
        }

        // Keep only the entries still inside the repeat window.
        foreach ($alert_log as $check_name => $sent_at) {
            if (!is_numeric($sent_at) || ($now - (int) $sent_at) >= self::HEALTH_ALERT_REPEAT_SECONDS) {
                unset($alert_log[$check_name]);
            }
        }

        if (empty(array_diff($critical_keys, array_keys($alert_log)))) {
            // Every current critical issue was already reported recently.
            return false;
        }

        if (!$this->send_health_alert($health_result)) {
            // Not stamped: a failed send is retried on the next run.
            return false;
        }

        foreach ($critical_keys as $check_name) {
            $alert_log[$check_name] = $now;
        }
        \update_option(self::HEALTH_ALERT_LOG_OPTION, $alert_log, false);

        return true;
    }

    /**
     * Send health alert e-mail
     *
     * Callers go through maybe_send_health_alert(), which owns the opt-in and
     * the repeat limit.
     *
     * @param array $health_result Health check result from HealthChecker::check_health().
     * @return bool Whether wp_mail() accepted the message.
     */
    private function send_health_alert($health_result) {
        // Settings → Health → "Alert Email Address"; falls back to the site admin.
        $recipient = \get_option(Constants::OPTION_ALERT_EMAIL_ADDRESS, '');
        if (!is_string($recipient) || !\is_email($recipient)) {
            $recipient = \get_option('admin_email');
        }

        // The subject is a plain-text header, so it takes the raw site name —
        // get_bloginfo('name') returns it entity-encoded ("Tom &amp; Jerry").
        $site_name = \wp_specialchars_decode((string) \get_option('blogname'), ENT_QUOTES);
        $status = $health_result['overall_status'] ?? 'unknown';

        $subject = "[{$site_name}] Affiliate Hub Critical Health Alert";

        $message = "A critical health issue has been detected in Affiliate Hub:\n\n";
        $message .= "Status: " . $status . "\n";
        $message .= "Failed Checks:\n";

        foreach ($this->get_failed_health_checks($health_result) as $check_name => $check_data) {
            $check_message = (is_array($check_data) && isset($check_data['message'])) ? $check_data['message'] : 'Failed';
            $check_status = (is_array($check_data) && isset($check_data['status'])) ? $check_data['status'] : 'unknown';
            $message .= "- [{$check_status}] {$check_name}: {$check_message}\n";
        }

        $recommendations = (isset($health_result['recommendations']) && is_array($health_result['recommendations']))
            ? $health_result['recommendations']
            : [];

        if (!empty($recommendations)) {
            $message .= "\nRecommendations:\n";
            foreach ($recommendations as $recommendation) {
                // generate_recommendations() returns arrays (category/check/status/message/action),
                // not strings — interpolating the array directly would emit "Array to string conversion".
                if (is_array($recommendation)) {
                    $line = $recommendation['message'] ?? '';
                    if (!empty($recommendation['action'])) {
                        $line = ('' !== $line) ? $line . ' -> ' . $recommendation['action'] : $recommendation['action'];
                    }
                } else {
                    $line = (string) $recommendation;
                }
                if ('' !== $line) {
                    $message .= "- {$line}\n";
                }
            }
        }

        $message .= "\nYou are receiving this e-mail because e-mail alerts are enabled under Settings > Affiliate Hub > Health:\n";
        $message .= \admin_url('admin.php?page=frumbik-unified-settings&tab=health') . "\n";
        $message .= "The same issue is reported at most once every 24 hours.";

        $sent = (bool) \wp_mail($recipient, $subject, $message);

        if ($sent) {
            \Frumbik\AffiliateHub\Core\Logger::info('Health alert sent', [
                'recipient' => $recipient,
                'status' => $status,
            ]);
        } else {
            \Frumbik\AffiliateHub\Core\Logger::warning('Health alert could not be sent', [
                'recipient' => $recipient,
                'status' => $status,
            ]);
        }

        return $sent;
    }
}
