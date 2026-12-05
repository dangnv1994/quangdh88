<?php
namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Cache Warming System
 * 
 * Ensures meta fields stay synchronized with cached data for WP_Query compatibility
 * 
 * @package Frumbik\AffiliateHub\Core
 * @since 1.0.0
 */
class CacheWarmer {
    
    /**
     * Cache instance
     */
    private $cache;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->cache = new ClickCountCache();
        $this->init_hooks();
    }
    
    /**
     * Initialize WordPress hooks
     */
    private function init_hooks() {
        // Warm cache on admin init
        add_action('admin_init', [$this, 'warm_admin_cache']);
        
        // Warm cache periodically
        add_action('frumbik_warm_cache', [$this, 'warm_cache_batch']);
        
        // Schedule warming if not already scheduled
        if (!wp_next_scheduled('frumbik_warm_cache')) {
            wp_schedule_event(time(), 'hourly', 'frumbik_warm_cache');
        }
        
        // Warm cache when viewing admin lists
        add_action('pre_get_posts', [$this, 'warm_cache_for_query']);
    }
    
    /**
     * Warm cache for admin pages
     */
    public function warm_admin_cache() {
        // Only on affiliate links admin pages
        if (!$this->is_affiliate_links_admin_page()) {
            return;
        }
        
        // Warm top 20 links for admin display
        $this->cache->warm_top_links_cache(20);
    }
    
    /**
     * Warm cache in batches
     */
    public function warm_cache_batch() {
        // Get links that need cache warming
        $links = $this->get_links_needing_cache_refresh();
        
        if (!empty($links)) {
            $link_ids = array_column($links, 'ID');
            
            // Process in chunks of 10
            $chunks = array_chunk($link_ids, 10);
            
            foreach ($chunks as $chunk) {
                $this->cache->get_bulk_stats($chunk);
                
                // Small delay to prevent overloading
                if (function_exists('usleep')) {
                    usleep(100000); // 0.1 second
                }
            }
        }
    }
    
    /**
     * Warm cache for specific query
     */
    public function warm_cache_for_query($query) {
        // Only for main query on affiliate links admin page
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }
        
        if ($query->get('post_type') !== Constants::POST_TYPE_AFFILIATE_LINK) {
            return;
        }
        
        // Get current page links and warm their cache
        add_action('the_posts', [$this, 'warm_query_results_cache'], 10, 1);
    }
    
    /**
     * Warm cache for query results
     */
    public function warm_query_results_cache($posts) {
        if (empty($posts)) {
            return $posts;
        }
        
        // Extract link IDs
        $link_ids = array();
        foreach ($posts as $post) {
            if ($post->post_type === Constants::POST_TYPE_AFFILIATE_LINK) {
                $link_ids[] = $post->ID;
            }
        }
        
        if (!empty($link_ids)) {
            // Warm cache for these links
            $this->cache->get_bulk_stats($link_ids);
        }
        
        return $posts;
    }
    
    /**
     * Force synchronization of meta fields for specific links
     */
    public function sync_meta_fields($link_ids = null) {
        if ($link_ids === null) {
            // Get all affiliate links
            $query = new \WP_Query([
                'post_type' => Constants::POST_TYPE_AFFILIATE_LINK,
                'post_status' => 'any',
                'posts_per_page' => 1000,
                'fields' => 'ids',
                'no_found_rows' => true,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false
            ]);
            $link_ids = $query->posts;
        }
        
        if (!is_array($link_ids)) {
            $link_ids = [$link_ids];
        }
        
        // Process in batches
        $batches = array_chunk($link_ids, 20);
        
        foreach ($batches as $batch) {
            $stats = $this->cache->get_bulk_stats($batch);
            
            foreach ($stats as $link_id => $data) {
                // Force update meta fields
                update_post_meta($link_id, Constants::META_CLICK_COUNT, $data['total_clicks']);
                if ($data['last_clicked']) {
                    update_post_meta($link_id, Constants::META_LAST_CLICKED, $data['last_clicked']);
                }
            }
        }
    }
    
    /**
     * Check if current page is affiliate links admin
     */
    private function is_affiliate_links_admin_page() {
        global $pagenow, $typenow;
        
        return $pagenow === 'edit.php' && $typenow === Constants::POST_TYPE_AFFILIATE_LINK;
    }
    
    /**
     * Get links that need cache refresh
     */
    private function get_links_needing_cache_refresh() {
        global $wpdb;
        
        // Get links that have clicks but might have stale meta
        $clicks_table = $wpdb->prefix . 'affiliate_hub_link_clicks';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table join query for cache warming, caching not applicable.
        $results = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT p.ID
             FROM %i p
             INNER JOIN %i c ON p.ID = c.link_id
             WHERE p.post_type = %s
             AND p.post_status IN ('publish', 'private')
             GROUP BY p.ID
             ORDER BY COUNT(c.id) DESC
             LIMIT 50",
            $wpdb->posts,
            $clicks_table,
            Constants::POST_TYPE_AFFILIATE_LINK
        ), ARRAY_A);
        
        return $results ?: [];
    }
    
    /**
     * Clear warming schedule on deactivation
     */
    public static function clear_scheduled_warming() {
        wp_clear_scheduled_hook('frumbik_warm_cache');
    }
    
    /**
     * Manual cache warming trigger (for admin use)
     */
    public function manual_warm_cache() {
        // Verify nonce and permissions in caller
        
        $this->warm_cache_batch();
        $this->sync_meta_fields();
        
        return [
            'success' => true,
            'message' => __('Cache warming completed successfully.', 'frumbik-affiliate-hub')
        ];
    }
    
    /**
     * Get warming statistics
     */
    public function get_warming_stats() {
        $next_scheduled = wp_next_scheduled('frumbik_warm_cache');
        
        return [
            'next_scheduled' => $next_scheduled ? gmdate('Y-m-d H:i:s', $next_scheduled) : null,
            'cache_stats' => $this->cache->get_cache_stats(),
            'links_needing_refresh' => count($this->get_links_needing_cache_refresh())
        ];
    }
}
