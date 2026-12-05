<?php

namespace Frumbik\AffiliateHub\Controllers;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Link Controller
 *
 * @package AffiliateHub
 * @subpackage Controllers
 */

use Frumbik\AffiliateHub\Models\AffiliateLink;
use Frumbik\AffiliateHub\Core\Constants;

/**
 * Link Controller
 */
class LinkController {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('wp_ajax_frumbik_create_affiliate_link', array($this, 'ajax_create_link'));
        add_action('wp_ajax_frumbik_update_affiliate_link', array($this, 'ajax_update_link'));
        add_action('wp_ajax_frumbik_delete_affiliate_link', array($this, 'ajax_delete_link'));
        add_action('wp_ajax_frumbik_search_affiliate_links', array($this, 'ajax_search_links'));
        add_action('wp_ajax_frumbik_check_affiliate_slug', array($this, 'ajax_check_slug'));
    }
    
    /**
     * Create a new affiliate link
     *
     * @param array $data Link data
     * @return int|\WP_Error Post ID or error
     */
    public function create_link($data) {
        // Validate required fields
        if (empty($data['title']) || empty($data['destination_url'])) {
            return new \WP_Error('missing_data', __('Title and destination URL are required.', 'frumbik-affiliate-hub'));
        }
        
        // Validate URL
        if (!filter_var($data['destination_url'], FILTER_VALIDATE_URL)) {
            return new \WP_Error('invalid_url', __('Invalid destination URL.', 'frumbik-affiliate-hub'));
        }
        
        // Create the post
        $post_data = array(
            'post_title' => sanitize_text_field($data['title']),
            'post_name' => isset($data['slug']) ? sanitize_title($data['slug']) : '',
            'post_type' => Constants::POST_TYPE_AFFILIATE_LINK,
            'post_status' => 'publish',
            'post_author' => get_current_user_id()
        );
        
        $post_id = wp_insert_post($post_data);
        
        if (is_wp_error($post_id)) {
            return $post_id;
        }
        
        // Create affiliate link object and set metadata
        $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post_id);
        $affiliate_link->set_destination_url($data['destination_url']);
        
        if (isset($data['redirect_type'])) {
            $affiliate_link->set_redirect_type($data['redirect_type']);
        }
        
        if (isset($data['nofollow'])) {
            $affiliate_link->set_nofollow($data['nofollow']);
        }
        
        if (isset($data['new_window'])) {
            $affiliate_link->set_new_window($data['new_window']);
        }
        
        // Set categories if provided
        if (!empty($data['categories'])) {
            wp_set_object_terms($post_id, $data['categories'], Constants::TAXONOMY_AFFILIATE_CATEGORY);
        }
        
        return $post_id;
    }
    
    /**
     * Update an affiliate link
     *
     * @param int $post_id Post ID
     * @param array $data Updated data
     * @return bool|\WP_Error Success or error
     */
    public function update_link($post_id, $data) {
        $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post_id);
        
        $validation = $affiliate_link->validate();
        if (is_wp_error($validation)) {
            return $validation;
        }
        
        // Update post data
        if (isset($data['title'])) {
            wp_update_post(array(
                'ID' => $post_id,
                'post_title' => sanitize_text_field($data['title'])
            ));
        }
        
        // Update metadata
        if (isset($data['destination_url'])) {
            if (!filter_var($data['destination_url'], FILTER_VALIDATE_URL)) {
                return new \WP_Error('invalid_url', __('Invalid destination URL.', 'frumbik-affiliate-hub'));
            }
            $affiliate_link->set_destination_url($data['destination_url']);
        }
        
        if (isset($data['redirect_type'])) {
            $affiliate_link->set_redirect_type($data['redirect_type']);
        }
        
        if (isset($data['nofollow'])) {
            $affiliate_link->set_nofollow($data['nofollow']);
        }
        
        if (isset($data['new_window'])) {
            $affiliate_link->set_new_window($data['new_window']);
        }
        
        // Update categories
        if (isset($data['categories'])) {
            wp_set_object_terms($post_id, $data['categories'], Constants::TAXONOMY_AFFILIATE_CATEGORY);
        }
        
        return true;
    }
    
    /**
     * Delete an affiliate link
     *
     * @param int $post_id Post ID
     * @return bool|\WP_Error Success or error
     */
    public function delete_link($post_id) {
        $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post_id);
        
        $validation = $affiliate_link->validate();
        if (is_wp_error($validation)) {
            return $validation;
        }
        
        $result = wp_delete_post($post_id, true);
        
        if (!$result) {
            return new \WP_Error('delete_failed', __('Failed to delete affiliate link.', 'frumbik-affiliate-hub'));
        }
        
        return true;
    }
    
    /**
     * Search affiliate links
     *
     * @param string $query Search query
     * @param array $args Additional arguments
     * @return array Search results
     */
    public function search_links($query, $args = array()) {
        $defaults = array(
            'posts_per_page' => 10,
            'post_status' => 'publish'
        );
        
        $args = wp_parse_args($args, $defaults);
        $args['post_type'] = Constants::POST_TYPE_AFFILIATE_LINK;
        $args['s'] = $query;
        
        $args['update_post_meta_cache'] = true;
        $args['update_post_term_cache'] = true;

        $posts = get_posts($args);
        $results = array();

        foreach ($posts as $post) {
            $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post->ID);
            $results[] = array(
                'id' => $post->ID,
                'title' => $post->post_title,
                'slug' => $post->post_name,
                'destination_url' => $affiliate_link->get_destination_url(),
                'cloaked_url' => $affiliate_link->get_cloaked_url(),
                'clicks' => $affiliate_link->get_click_count()
            );
        }
        
        return $results;
    }
    
    /**
     * AJAX handler for creating links
     */
    public function ajax_create_link() {
        // Verify nonce for security
        check_ajax_referer('frumbik_nonce', 'nonce');

        // Check user permissions
        if (!current_user_can(Constants::CAP_MANAGE_AFFILIATE_LINKS)) {
            wp_send_json_error(__('Insufficient permissions.', 'frumbik-affiliate-hub'));
            return;
        }
        
        $data = array(
            'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : '',
            'destination_url' => isset($_POST['destination_url']) ? esc_url_raw(wp_unslash($_POST['destination_url'])) : '',
            'slug' => isset($_POST['slug']) ? sanitize_title(wp_unslash($_POST['slug'])) : '',
            'redirect_type' => isset($_POST['redirect_type']) ? sanitize_text_field(wp_unslash($_POST['redirect_type'])) : '',
            'nofollow' => isset($_POST['nofollow']) ? (bool) $_POST['nofollow'] : null,
            'new_window' => isset($_POST['new_window']) ? (bool) $_POST['new_window'] : null,
            'categories' => isset($_POST['categories']) ? array_map('intval', (array) $_POST['categories']) : array()
        );
        
        $result = $this->create_link($data);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success(array('post_id' => $result));
        }
    }
    
    /**
     * AJAX handler for updating links
     */
    public function ajax_update_link() {
        // Verify nonce for security
        check_ajax_referer('frumbik_nonce', 'nonce');

        // Check user permissions
        if (!current_user_can(Constants::CAP_MANAGE_AFFILIATE_LINKS)) {
            wp_send_json_error(__('Insufficient permissions.', 'frumbik-affiliate-hub'));
            return;
        }
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(__('Invalid post ID.', 'frumbik-affiliate-hub'));
        }
        
        $data = array(
            'title' => isset($_POST['title']) ? sanitize_text_field(wp_unslash($_POST['title'])) : null,
            'destination_url' => isset($_POST['destination_url']) ? esc_url_raw(wp_unslash($_POST['destination_url'])) : null,
            'redirect_type' => isset($_POST['redirect_type']) ? sanitize_text_field(wp_unslash($_POST['redirect_type'])) : null,
            'nofollow' => isset($_POST['nofollow']) ? (bool) $_POST['nofollow'] : null,
            'new_window' => isset($_POST['new_window']) ? (bool) $_POST['new_window'] : null,
            'categories' => isset($_POST['categories']) ? array_map('intval', (array) $_POST['categories']) : null
        );
        
        $result = $this->update_link($post_id, $data);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success();
        }
    }
    
    /**
     * AJAX handler for deleting links
     */
    public function ajax_delete_link() {
        // Verify nonce for security
        check_ajax_referer('frumbik_nonce', 'nonce');

        // Check user permissions
        if (!current_user_can(Constants::CAP_MANAGE_AFFILIATE_LINKS)) {
            wp_send_json_error(__('Insufficient permissions.', 'frumbik-affiliate-hub'));
            return;
        }
        
        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(__('Invalid post ID.', 'frumbik-affiliate-hub'));
        }
        
        $result = $this->delete_link($post_id);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        } else {
            wp_send_json_success();
        }
    }
    
    /**
     * AJAX handler for searching links
     */
    public function ajax_search_links() {
        // Verify nonce for security
        check_ajax_referer('frumbik_nonce', 'nonce');

        // Check user permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Insufficient permissions.', 'frumbik-affiliate-hub'));
            return;
        }

        $query = isset($_GET['q']) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : '';
        
        if (strlen($query) < 2) {
            wp_send_json_error(__('Search query must be at least 2 characters.', 'frumbik-affiliate-hub'));
        }
        
        $results = $this->search_links($query);
        wp_send_json_success($results);
    }
    
    /**
     * AJAX handler for checking slug availability
     */
    public function ajax_check_slug() {
        // Verify nonce for security
        check_ajax_referer('frumbik_admin_nonce', 'nonce');

        // Check user permissions
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Insufficient permissions.', 'frumbik-affiliate-hub'));
            return;
        }

        $slug = isset($_POST['slug']) ? sanitize_title(wp_unslash($_POST['slug'])) : '';
        $current_post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        
        
        if (empty($slug)) {
            wp_send_json_error(__('Slug is required.', 'frumbik-affiliate-hub'));
        }
        
        // Check for conflicts with existing WordPress content
        $conflicts = $this->check_slug_conflicts($slug, $current_post_id);
        
        $is_available = empty($conflicts);
        
        
        wp_send_json_success(array(
            'available' => $is_available,
            'slug' => $slug,
            'conflicts' => $conflicts,
            'suggested_slug' => $is_available ? $slug : $this->generate_unique_slug($slug)
        ));
    }
    
    /**
     * Check for slug conflicts with all WordPress content
     */
    private function check_slug_conflicts($slug, $current_post_id = 0) {
        $conflicts = array();
        $found_ids = array(); // Track found IDs to avoid duplicates
        
        
        // 1. Check existing affiliate links
        $existing_affiliate = get_page_by_path($slug, OBJECT, Constants::POST_TYPE_AFFILIATE_LINK);
        if ($existing_affiliate && (!$current_post_id || $existing_affiliate->ID !== $current_post_id)) {
            /* translators: %s: Affiliate link title */
            $conflicts[] = sprintf(__('Affiliate link "%s" already exists', 'frumbik-affiliate-hub'), $existing_affiliate->post_title);
            $found_ids[] = $existing_affiliate->ID;
        }
        
        // 2. Check all post types with direct SQL query (more reliable)
        global $wpdb;
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Cross-post-type slug check needs SQL; used only in admin AJAX
    $all_posts = $wpdb->get_results($wpdb->prepare(
            "SELECT ID, post_title, post_type
            FROM %i
            WHERE post_name = %s
            AND post_type != %s
            AND post_status IN ('publish', 'private', 'draft')
            ORDER BY post_type, post_title",
            $wpdb->posts, $slug, Constants::POST_TYPE_AFFILIATE_LINK));
        
        
        foreach ($all_posts as $post) {
            if (!in_array($post->ID, $found_ids)) {
                $type_label = $post->post_type === 'page' ? __('Page', 'frumbik-affiliate-hub') : 
                             ($post->post_type === 'post' ? __('Post', 'frumbik-affiliate-hub') : 
                             ucfirst($post->post_type));
                /* translators: 1: content type label (e.g. Page/Post), 2: content title */
                $conflicts[] = sprintf(__('%1$s "%2$s" already exists', 'frumbik-affiliate-hub'), 
                    $type_label, $post->post_title);
                $found_ids[] = $post->ID;
            }
        }
        
        // 3. Check categories
        $existing_category = get_category_by_slug($slug);
        if ($existing_category) {
            /* translators: %s: Category name */
            $conflicts[] = sprintf(__('Category "%s" already exists', 'frumbik-affiliate-hub'), $existing_category->name);
        }
        
        // 4. Check tags
        $existing_tag = get_term_by('slug', $slug, 'post_tag');
        if ($existing_tag) {
            /* translators: %s: Tag name */
            $conflicts[] = sprintf(__('Tag "%s" already exists', 'frumbik-affiliate-hub'), $existing_tag->name);
        }
        
        
        return $conflicts;
    }
    
    /**
     * Duplicate an existing affiliate link
     *
     * Creates a draft copy of the specified affiliate link, including all
     * meta fields (except click statistics), taxonomies, and slug configuration.
     *
     * @param int $source_post_id The ID of the affiliate link to duplicate.
     * @return int|\WP_Error The new post ID on success, or WP_Error on failure.
     */
    public function duplicate_link( $source_post_id ) {
        $source = get_post( $source_post_id );
        if ( ! $source || $source->post_type !== Constants::POST_TYPE_AFFILIATE_LINK ) {
            return new \WP_Error( 'invalid_source', __( 'Source affiliate link not found.', 'frumbik-affiliate-hub' ) );
        }

        // Generate unique slug.
        $new_slug = $this->generate_unique_slug( $source->post_name . '-copy' );

        // Create draft copy.
        $new_id = wp_insert_post( array(
            'post_title'  => sprintf(
                /* translators: %s: Original link title */
                __( 'Copy of %s', 'frumbik-affiliate-hub' ),
                $source->post_title
            ),
            'post_name'   => $new_slug,
            'post_type'   => Constants::POST_TYPE_AFFILIATE_LINK,
            'post_status' => 'draft',
            'post_author' => get_current_user_id(),
        ) );

        if ( is_wp_error( $new_id ) ) {
            return $new_id;
        }

        // Copy meta fields (NOT click stats).
        $meta_to_copy = array(
            Constants::META_DESTINATION_URL,
            Constants::META_REDIRECT_TYPE,
            Constants::META_NOFOLLOW,
            Constants::META_SPONSORED,
            Constants::META_TRACKING,
            Constants::META_NEW_WINDOW,
            Constants::META_AUTOLINK_KEYWORDS,
            Constants::META_AUTOLINK_KEYWORD_LIMIT,
            Constants::META_FORWARD_PARAMS,
        );

        foreach ( $meta_to_copy as $key ) {
            $value = get_post_meta( $source_post_id, $key, true );
            if ( $value !== '' && $value !== false ) {
                update_post_meta( $new_id, $key, $value );
            }
        }

        // Build full_slug for new link.
        $prefix = get_post_meta( $source_post_id, Constants::META_CUSTOM_PREFIX, true );
        if ( $prefix === '' || $prefix === false ) {
            $prefix = get_option( Constants::OPTION_LINK_PREFIX, 'go' );
        }
        update_post_meta( $new_id, Constants::META_CUSTOM_PREFIX, $prefix );
        $full_slug = $prefix ? $prefix . '/' . $new_slug : $new_slug;
        update_post_meta( $new_id, Constants::META_FULL_SLUG, $full_slug );

        // Copy taxonomies.
        $cats = wp_get_object_terms( $source_post_id, Constants::TAXONOMY_AFFILIATE_CATEGORY, array( 'fields' => 'ids' ) );
        if ( ! is_wp_error( $cats ) && ! empty( $cats ) ) {
            wp_set_object_terms( $new_id, $cats, Constants::TAXONOMY_AFFILIATE_CATEGORY );
        }
        $tags = wp_get_object_terms( $source_post_id, Constants::TAXONOMY_AFFILIATE_TAG, array( 'fields' => 'ids' ) );
        if ( ! is_wp_error( $tags ) && ! empty( $tags ) ) {
            wp_set_object_terms( $new_id, $tags, Constants::TAXONOMY_AFFILIATE_TAG );
        }

        return $new_id;
    }

    /**
     * Generate a unique slug
     *
     * @param string $base_slug The base slug to check and make unique.
     * @return string A unique slug.
     */
    private function generate_unique_slug($base_slug) {
        $counter = 1;
        $new_slug = $base_slug;
        
        while (get_page_by_path($new_slug, OBJECT, Constants::POST_TYPE_AFFILIATE_LINK)) {
            $new_slug = $base_slug . '-' . $counter;
            $counter++;
            
            // Prevent infinite loop
            if ($counter > 100) {
                $new_slug = $base_slug . '-' . time();
                break;
            }
        }
        
        return $new_slug;
    }
}

