<?php

namespace Frumbik\AffiliateHub\Modules;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Keywords Autolinker Module
 *
 * @package AffiliateHub
 * @subpackage Modules
 */

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Keywords Autolinker Module
 * 
 * Automatically converts keywords in post content to affiliate links
 */
class KeywordsAutolinker implements ModuleInterface {
    
    /**
     * Cache instance
     *
     * @var KeywordsAutolinker\Cache
     */
    private $cache;
    
    /**
     * Processor instance
     *
     * @var KeywordsAutolinker\Processor  
     */
    private $processor;
    
    /**
     * Settings instance
     *
     * @var KeywordsAutolinker\Settings
     */
    private $settings;
    
    /**
     * Initialize the module
     */
    public function init() {
        // Initialize components (always needed for admin)
        $this->cache = new KeywordsAutolinker\Cache();
        $this->processor = new KeywordsAutolinker\Processor($this->cache);
        $this->settings = new KeywordsAutolinker\Settings();
        
        // Only enable content processing if autolinker is enabled
        if ($this->is_enabled()) {
            // Hook into content processing
            \add_filter('the_content', array($this->processor, 'process_content'), 999);
        }
        
        // Hook into save post to update cache (always needed)
        \add_action('save_post', array($this, 'on_save_post'), 10, 3);
        
        // Hook into settings changes
        \add_action('updated_option', array($this, 'on_settings_updated'), 10, 3);
        
        // Add admin AJAX handlers
        \add_action('wp_ajax_frumbik_rebuild_autolinker_cache', array($this, 'ajax_rebuild_cache'));
        \add_action('wp_ajax_frumbik_get_autolinker_stats', array($this, 'ajax_get_stats'));
        \add_action('wp_ajax_frumbik_check_keyword_conflict', array($this, 'ajax_check_keyword_conflict'));
        
        // Initialize admin components
        if (\is_admin()) {
            $this->init_admin();
        }
    }
    
    /**
     * Get module information
     *
     * @return array
     */
    public function get_info() {
        return array(
            'name' => esc_html__('Keywords Autolinker', 'frumbik-affiliate-hub'),
            'description' => esc_html__('Automatically converts keywords in content to affiliate links based on predefined keyword lists for each affiliate link.', 'frumbik-affiliate-hub'),
            'version' => '1.0.0',
            'author' => 'Affiliate Hub'
        );
    }
    
    /**
     * Check if module is enabled
     *
     * @return bool
     */
    public function is_enabled() {
        return (bool) get_option(Constants::OPTION_AUTOLINKER_ENABLED, '0');
    }
    
    /**
     * Initialize admin components
     */
    private function init_admin() {
        // No longer need to add settings page here - handled by Admin.php

        // Ensure cache has data on admin (rebuild if empty, but throttle to max once per hour)
        if ( \is_admin() ) {
            $cached_keywords = $this->cache->get_cached_keywords();
            if ( empty( $cached_keywords ) ) {
                $cache_built = \get_option( 'frumbik_autolinker_cache_built', 0 );
                if ( ( time() - (int) $cache_built ) > 3600 ) {
                    $this->cache->rebuild_all_cache();
                    \update_option( 'frumbik_autolinker_cache_built', time() );
                }
            }
        }
        
        // Enqueue admin assets
        \add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
    }
    
    /**
     * Handle post save to update cache
     *
     * @param int $post_id Post ID
     * @param WP_Post $post Post object
     * @param bool $update Whether this is an update
     */
    public function on_save_post($post_id, $post, $update) {
        // Only process affiliate links
        if ($post->post_type !== Constants::POST_TYPE_AFFILIATE_LINK) {
            return;
        }
        
        // Skip autosaves and revisions
        if (wp_is_post_autosave($post_id) || wp_is_post_revision($post_id)) {
            return;
        }
        
        // Update cache for this link
        $this->cache->update_link_cache($post_id);
        
        // Clear processed content cache
        $this->cache->clear_content_cache();
    }
    
    /**
     * Handle settings updates
     *
     * @param string $option Option name
     * @param mixed $old_value Old value
     * @param mixed $new_value New value
     */
    public function on_settings_updated($option, $old_value, $new_value) {
        // Clear cache if autolinker settings changed
        $autolinker_options = array(
            Constants::OPTION_AUTOLINKER_ENABLED,
            Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT,
            Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT,
            Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS,
            Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE,
            Constants::OPTION_AUTOLINKER_DISABLE_HOME,
            Constants::OPTION_AUTOLINKER_ENABLE_FEEDS,
            Constants::OPTION_AUTOLINKER_POST_TYPES
        );
        
        if (in_array($option, $autolinker_options)) {
            $this->cache->clear_all_cache();
        }
    }
    
    /**
     * AJAX handler to rebuild cache
     */
    public function ajax_rebuild_cache() {
        \check_ajax_referer('frumbik_admin_nonce', 'nonce');
        
        if (!\current_user_can('manage_options')) {
            \wp_die(\esc_html__('Insufficient permissions', 'frumbik-affiliate-hub'));
        }
        
        try {
            $this->cache->rebuild_all_cache();
            
            \wp_send_json_success(array(
                'message' => \esc_html__('Autolinker cache rebuilt successfully.', 'frumbik-affiliate-hub')
            ));
        } catch (\Exception $e) {
            \wp_send_json_error(array(
                // translators: %s is the error message
                'message' => sprintf(\esc_html__('Error rebuilding cache: %s', 'frumbik-affiliate-hub'), \sanitize_text_field( $e->getMessage() ))
            ));
        }
    }
    
    /**
     * AJAX handler to get autolinker stats
     */
    public function ajax_get_stats() {
        \check_ajax_referer('frumbik_admin_nonce', 'nonce');
        
        if (!\current_user_can('manage_options')) {
            \wp_die(\esc_html__('Insufficient permissions', 'frumbik-affiliate-hub'));
        }
        
        $stats = $this->cache->get_cache_stats();
        
        \wp_send_json_success($stats);
    }
    
    /**
     * Enqueue admin assets
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_admin_assets($hook) {
        // Check if assets are already loaded to prevent duplicates
        if (\wp_script_is('frumbik-autolinker-admin', 'enqueued')) {
            return;
        }
        
        // Debug: Log hook and context
        global $typenow;
        
        // Only load on affiliate link edit pages and settings
        $load_assets = false;
        
        if (strpos($hook, 'frumbik') !== false) {
            $load_assets = true;
        }
        
        // Check for existing post edit
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection for script enqueuing, no data modification.
        if (isset($_GET['post'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection for script enqueuing, no data modification.
            $post_id = intval($_GET['post']);
            $post_type = \get_post_type($post_id);
            if ($post_type === Constants::POST_TYPE_AFFILIATE_LINK) {
                $load_assets = true;
            }
        }

        // Check for new post creation
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection for script enqueuing, no data modification.
        if (isset($_GET['post_type']) && $_GET['post_type'] === Constants::POST_TYPE_AFFILIATE_LINK) {
            $load_assets = true;
        }
        
        // Also check if we're on post-new.php for affiliate links
        global $typenow;
        if ($typenow === Constants::POST_TYPE_AFFILIATE_LINK) {
            $load_assets = true;
        }
        
        if (!$load_assets) {
            return;
        }
        
        
        \wp_enqueue_script('jquery-ui-sortable');
        
        \wp_enqueue_style(
            'frumbik-autolinker-admin',
            FRUMBIK_URL . 'assets/css/autolinker-admin.css',
            array(),
            FRUMBIK_VERSION
        );
        
        \wp_enqueue_script(
            'frumbik-autolinker-admin',
            FRUMBIK_URL . 'assets/js/autolinker-admin.js',
            array('jquery', 'jquery-ui-sortable'),
            FRUMBIK_VERSION,
            true
        );
        
        \wp_localize_script('frumbik-autolinker-admin', 'frumbikAutolinker', array(
            'ajaxUrl' => \admin_url('admin-ajax.php'),
            'nonce' => \wp_create_nonce('frumbik_admin_nonce'),
            'strings' => array(
                'confirmRebuildCache' => \esc_html__('Are you sure you want to rebuild the autolinker cache? This will clear all cached data.', 'frumbik-affiliate-hub'),
                'rebuildingCache' => \esc_html__('Rebuilding cache...', 'frumbik-affiliate-hub'),
                'cacheRebuilt' => \esc_html__('Cache rebuilt successfully!', 'frumbik-affiliate-hub'),
                'errorRebuildingCache' => \esc_html__('Error rebuilding cache. Please try again.', 'frumbik-affiliate-hub'),
                'enterKeyword' => \esc_html__('Enter keyword', 'frumbik-affiliate-hub')
            )
        ));
    }
    
    /**
     * Get cache instance
     *
     * @return KeywordsAutolinker\Cache
     */
    public function get_cache() {
        return $this->cache;
    }
    
    /**
     * Get processor instance
     *
     * @return KeywordsAutolinker\Processor
     */
    public function get_processor() {
        return $this->processor;
    }
    
    /**
     * Get settings instance
     *
     * @return KeywordsAutolinker\Settings
     */
    public function get_settings() {
        return $this->settings;
    }
    
    /**
     * AJAX handler to check for keyword conflicts
     */
    public function ajax_check_keyword_conflict() {
        \check_ajax_referer('frumbik_admin_nonce', 'nonce');
        
        if (!\current_user_can('manage_options')) {
            \wp_die(\esc_html__('Insufficient permissions', 'frumbik-affiliate-hub'));
        }
        
        $keyword = \sanitize_text_field( wp_unslash( $_POST['keyword'] ?? '' ) );
        $current_post_id = intval($_POST['post_id'] ?? 0);
        
        // Debug logging
        
        if (empty($keyword)) {
            \wp_send_json_error(['message' => \esc_html__('Keyword cannot be empty', 'frumbik-affiliate-hub')]);
        }
        
        // Check if keyword exists in cache (case-insensitive)
        $existing_keywords = $this->cache->get_cached_keywords();
        
        // Debug: Log what we're checking
        
        $found_conflict = false;
        foreach ($existing_keywords as $cached_keyword) {
            // Use case-insensitive comparison
            $keyword_lower = strtolower(trim($keyword));
            $cached_lower = strtolower(trim($cached_keyword['keyword']));
            
            
            // Check if keywords match and it's a different post (use link_id not post_id!)
            if ($keyword_lower === $cached_lower && intval($cached_keyword['link_id']) !== intval($current_post_id)) {
                
                // Get link details
                $existing_post = \get_post($cached_keyword['link_id']);
                if ($existing_post) {
                    \wp_send_json_success([
                        'conflict' => true,
                        'existing_link_id' => $cached_keyword['link_id'],
                        'existing_link_name' => $existing_post->post_title,
                        'existing_link_edit_url' => \admin_url('post.php?post=' . $cached_keyword['link_id'] . '&action=edit'),
                        'message' => sprintf(
                            'RYZYKO! Używane w: %s (ID: %d)',
                            $existing_post->post_title,
                            $cached_keyword['link_id']
                        )
                    ]);
                }
                break; // Found conflict, no need to continue
            }
        }
        
        // No conflict found
        \wp_send_json_success([
            'conflict' => false,
            'message' => \__('Available - you can use this keyword', 'frumbik-affiliate-hub'),
        ]);
    }
}



