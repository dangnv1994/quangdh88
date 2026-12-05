<?php

namespace Frumbik\AffiliateHub\Modules;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Link Shortener Module
 *
 * @package AffiliateHub
 * @subpackage Modules
 */

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Link Shortener Module
 */
class LinkShortener implements ModuleInterface {
    
    /**
     * Initialize the module
     */
    public function init() {
        // Add shortcodes for affiliate links
        add_shortcode( 'frumbik_link', array( $this, 'affiliate_link_shortcode' ) );

        // Add TinyMCE button
        if (is_admin()) {
            $this->add_tinymce_button();
        }

        // Add quick insert functionality to post editor
        add_action('media_buttons', array($this, 'add_media_button'));
        add_action('wp_ajax_frumbik_get_affiliate_links_list', array($this, 'ajax_get_links_list'));
        // Alias used by the classic-editor TinyMCE plugin (tinymce-plugin.js).
        // The action existed in the JS but never had a PHP handler, so the
        // "Insert Affiliate Link" modal always errored out.
        add_action('wp_ajax_frumbik_get_links_for_editor', array($this, 'ajax_get_links_list'));

        // Register Gutenberg block type directly (init hook already fired).
        $this->register_gutenberg_block_type();

        // Enqueue Gutenberg block editor assets.
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor_assets'));
    }
    
    /**
     * Get module information
     *
     * @return array
     */
    public function get_info() {
        return array(
            'name' => __('Link Shortener', 'frumbik-affiliate-hub'),
            'description' => __('Provides shortcode functionality and editor integration for affiliate links.', 'frumbik-affiliate-hub'),
            'version' => '1.0.0',
            'author' => 'Affiliate Hub',
            'required' => true
        );
    }
    
    /**
     * Check if module is enabled
     *
     * @return bool
     */
    public function is_enabled() {
        return true; // Always enabled as it's a core module
    }
    
    /**
     * Affiliate link shortcode
     *
     * @param array $atts Shortcode attributes
     * @param string $content Shortcode content
     * @return string
     */
    public function affiliate_link_shortcode($atts, $content = '') {
        $atts = shortcode_atts(array(
            'id' => '',
            'slug' => '',
            'title' => '',
            'text' => '',
            'class' => '',
            'target' => '',
            'rel' => ''
        ), $atts, 'affiliate_hub_link');
        
        // Get link by ID, slug, or title
        $post = null;
        
        if (!empty($atts['id'])) {
            // Get by ID
            $post = get_post($atts['id']);
        } elseif (!empty($atts['slug'])) {
            // Get by slug - search in post_name or custom slug meta
            $posts = get_posts(array(
                'post_type' => Constants::POST_TYPE_AFFILIATE_LINK,
                'name' => $atts['slug'],
                'posts_per_page' => 1,
                'post_status' => 'publish'
            ));
            
            // If not found by post_name, try custom slug meta
            if (empty($posts)) {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only lookup for published affiliate link by custom slug; limited to single row
                $post_id = $wpdb->get_var($wpdb->prepare("
                    SELECT p.ID
                    FROM %i p
                    INNER JOIN %i pm ON p.ID = pm.post_id
                    WHERE p.post_type = %s
                    AND p.post_status = 'publish'
                    AND pm.meta_key = '_frumbik_slug'
                    AND pm.meta_value = %s
                    LIMIT 1
                ", $wpdb->posts, $wpdb->postmeta, Constants::POST_TYPE_AFFILIATE_LINK, $atts['slug']));
                
                if ($post_id) {
                    $post = get_post($post_id);
                }
            } else {
                $post = $posts[0];
            }
        } elseif (!empty($atts['title'])) {
            // Get by title
            $posts = get_posts(array(
                'post_type' => Constants::POST_TYPE_AFFILIATE_LINK,
                'title' => $atts['title'],
                'posts_per_page' => 1,
                'post_status' => 'publish'
            ));
            $post = !empty($posts) ? $posts[0] : null;
        } else {
            return '<!-- Affiliate Hub: No link ID, slug, or title specified -->';
        }
        
        if (!$post || $post->post_type !== Constants::POST_TYPE_AFFILIATE_LINK) {
            return '<!-- Affiliate Hub: Link not found -->';
        }
        
        $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post->ID);
        $cloaked_url = $affiliate_link->get_cloaked_url();
        
        // Build link attributes
        $link_atts = array(
            'href' => $cloaked_url,
            'data-affiliate-id' => $post->ID
        );
        
        // Add CSS class
        $classes = array('affiliate-link');
        if (!empty($atts['class'])) {
            $classes[] = $atts['class'];
        }
        $link_atts['class'] = implode(' ', $classes);
        
        // Add target
        if (!empty($atts['target']) || $affiliate_link->is_new_window()) {
            $link_atts['target'] = !empty($atts['target']) ? $atts['target'] : '_blank';
            if ($link_atts['target'] === '_blank') {
                // Preserve existing rel attributes and add noopener noreferrer
                $existing_rel = !empty($link_atts['rel']) ? $link_atts['rel'] : '';
                $security_rel = 'noopener noreferrer';
                $link_atts['rel'] = trim($existing_rel . ' ' . $security_rel);
            }
        }
        
        // Add rel attribute
        $rel_parts = array();
        if (!empty($atts['rel'])) {
            $rel_parts[] = $atts['rel'];
        }
        if ($affiliate_link->is_nofollow()) {
            $rel_parts[] = 'nofollow';
        }
        if ($affiliate_link->is_sponsored()) {
            $rel_parts[] = 'sponsored';
        }
        if ($affiliate_link->is_tracking()) {
            $rel_parts[] = 'ugc';
        }
        // If target="_blank" was set above, preserve those rel attributes
        if (!empty($link_atts['rel']) && $link_atts['target'] === '_blank') {
            $rel_parts[] = $link_atts['rel'];
        }
        if (!empty($rel_parts)) {
            $link_atts['rel'] = implode(' ', array_unique(array_filter($rel_parts)));
        }
        
        // Build link HTML
        $link_html = '<a';
        foreach ($link_atts as $attr => $value) {
            $link_html .= ' ' . $attr . '="' . esc_attr($value) . '"';
        }
        $link_html .= '>';
        
        // Determine link text priority: shortcode text > content > post title
        $link_text = '';
        if (!empty($atts['text'])) {
            $link_text = $atts['text'];
        } elseif (!empty($content)) {
            $link_text = $content;
        } else {
            $link_text = $post->post_title;
        }
        
        $link_html .= esc_html($link_text);
        $link_html .= '</a>';
        
        return $link_html;
    }
    
    /**
     * Add TinyMCE button
     */
    public function add_tinymce_button() {
        if (!current_user_can('edit_posts') || !current_user_can('edit_pages')) {
            return;
        }

        if (get_user_option('rich_editing') === 'true') {
            add_filter('mce_external_plugins', array($this, 'add_tinymce_plugin'));
            add_filter('mce_buttons', array($this, 'register_tinymce_button'));
            // TinyMCE plugins are loaded by TinyMCE itself (no WP handle), so
            // the config object has to be printed directly.
            add_action('admin_print_footer_scripts', array($this, 'print_tinymce_config'));
        }
    }

    /**
     * Add TinyMCE plugin
     */
    public function add_tinymce_plugin($plugin_array) {
        $plugin_array['affiliate_hub'] = FRUMBIK_URL . 'assets/js/tinymce-plugin.js';
        return $plugin_array;
    }

    /**
     * Register TinyMCE button
     *
     * The button id must match the one defined by tinymce-plugin.js
     * (editor.addButton('affiliate_hub', ...)) — the old 'frumbik_button'
     * pointed at a button that never existed, so nothing showed on the toolbar.
     */
    public function register_tinymce_button($buttons) {
        array_push($buttons, 'affiliate_hub');
        return $buttons;
    }

    /**
     * Print the config object consumed by tinymce-plugin.js.
     *
     * The JS referenced frumbikTinyMCE which was never localized anywhere,
     * throwing a ReferenceError when the modal opened.
     */
    public function print_tinymce_config() {
        $config = array(
            'nonce'     => wp_create_nonce('frumbik_nonce'),
            'addNewUrl' => admin_url('post-new.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK),
        );
        echo '<script>window.frumbikTinyMCE = ' . wp_json_encode($config) . ';</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode() output of sanitized values.
    }
    
    /**
     * Add media button for affiliate links
     */
    public function add_media_button() {
        if (!current_user_can('edit_posts') || !current_user_can('edit_pages')) {
            return;
        }
        
    echo '<button type="button" class="button affiliate-hub-media-button" data-editor="content">';
    echo '<span class="wp-media-buttons-icon dashicons dashicons-admin-links"></span>';
    echo esc_html__('Add Affiliate Link', 'frumbik-affiliate-hub');
    echo '</button>';
    }
    
    /**
     * AJAX handler to get affiliate links list
     */
    public function ajax_get_links_list() {
        check_ajax_referer('frumbik_nonce', 'nonce');

        if (!\current_user_can('edit_posts')) {
            \wp_send_json_error('Insufficient permissions');
            return;
        }

        // Accept both GET and POST parameters (TinyMCE uses GET, Gutenberg block uses POST).
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce already verified above.
        $search = isset($_REQUEST['search']) ? \sanitize_text_field(\wp_unslash($_REQUEST['search'])) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Nonce already verified above.
        $page = isset($_REQUEST['page']) ? max(1, intval(\sanitize_text_field(\wp_unslash($_REQUEST['page'])))) : 1;
        $per_page = 20;
        
        $args = array(
            'post_type' => Constants::POST_TYPE_AFFILIATE_LINK,
            'post_status' => 'publish',
            'posts_per_page' => $per_page,
            'paged' => $page,
            'orderby' => 'title',
            'order' => 'ASC'
        );
        
        if (!empty($search)) {
            $args['s'] = $search;
        }
        
        $query = new \WP_Query($args);
        $links = array();
        
        foreach ($query->posts as $post) {
            $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post->ID);
            $links[] = array(
                'id' => $post->ID,
                'title' => $post->post_title,
                'url' => $affiliate_link->get_cloaked_url(),
                'destination' => $affiliate_link->get_destination_url(),
                'clicks' => $affiliate_link->get_click_count()
            );
        }
        
        wp_send_json_success(array(
            'links' => $links,
            'total' => $query->found_posts,
            'pages' => $query->max_num_pages,
            'current_page' => $page
        ));
    }

    /**
     * Register the Gutenberg block type (must run on init for frontend rendering).
     *
     * @return void
     */
    public function register_gutenberg_block_type() {
        register_block_type(
            'frumbik-affiliate-hub/link',
            array(
                'render_callback' => array( $this, 'render_affiliate_link_block' ),
                'attributes'      => array(
                    'linkId'       => array(
                        'type'    => 'number',
                        'default' => 0,
                    ),
                    'linkText'     => array(
                        'type'    => 'string',
                        'default' => '',
                    ),
                    'linkUrl'      => array(
                        'type'    => 'string',
                        'default' => '',
                    ),
                    'linkTitle'    => array(
                        'type'    => 'string',
                        'default' => '',
                    ),
                    'openInNewTab' => array(
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                ),
            )
        );
    }

    /**
     * Enqueue Gutenberg block editor assets.
     *
     * @return void
     */
    public function enqueue_block_editor_assets() {
        if ( ! current_user_can( 'edit_posts' ) ) {
            return;
        }

        wp_enqueue_script(
            'frumbik-block',
            FRUMBIK_URL . 'assets/js/affiliate-hub-block.js',
            array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-i18n', 'jquery' ),
            FRUMBIK_VERSION,
            true
        );

        wp_enqueue_style(
            'frumbik-block',
            FRUMBIK_URL . 'assets/css/affiliate-hub-block.css',
            array( 'wp-components' ),
            FRUMBIK_VERSION
        );

        wp_localize_script(
            'frumbik-block',
            'frumbikBlock',
            array(
                'ajax_url' => admin_url( 'admin-ajax.php' ),
                'nonce'    => wp_create_nonce( 'frumbik_nonce' ),
                'site_url' => site_url( '/' ),
            )
        );
    }

    /**
     * Server-side render callback for the frumbik-affiliate-hub/link block.
     *
     * @param array $attributes Block attributes.
     * @return string Rendered HTML.
     */
    public function render_affiliate_link_block( $attributes ) {
        $link_id = isset( $attributes['linkId'] ) ? absint( $attributes['linkId'] ) : 0;

        if ( ! $link_id ) {
            return '';
        }

        $post = get_post( $link_id );

        if ( ! $post || Constants::POST_TYPE_AFFILIATE_LINK !== $post->post_type || 'publish' !== $post->post_status ) {
            return '';
        }

        try {
            $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink( $link_id );
        } catch ( \InvalidArgumentException $e ) {
            return '';
        }

        $cloaked_url   = $affiliate_link->get_cloaked_url();
        $open_new_tab  = ! empty( $attributes['openInNewTab'] ) || $affiliate_link->is_new_window();

        // Build link text: block attribute > post title.
        $link_text = ! empty( $attributes['linkText'] ) ? $attributes['linkText'] : $post->post_title;

        // Build rel attribute parts.
        $rel_parts = array();
        if ( $affiliate_link->is_nofollow() ) {
            $rel_parts[] = 'nofollow';
        }
        if ( $affiliate_link->is_sponsored() ) {
            $rel_parts[] = 'sponsored';
        }
        if ( $open_new_tab ) {
            $rel_parts[] = 'noopener';
            $rel_parts[] = 'noreferrer';
        }

        $rel_attr    = ! empty( $rel_parts ) ? ' rel="' . esc_attr( implode( ' ', array_unique( $rel_parts ) ) ) . '"' : '';
        $target_attr = $open_new_tab ? ' target="_blank"' : '';

        return sprintf(
            '<a href="%1$s" class="affiliate-hub-link" data-affiliate-id="%2$d"%3$s%4$s>%5$s</a>',
            esc_url( $cloaked_url ),
            absint( $link_id ),
            $target_attr,
            $rel_attr,
            wp_kses_post( $link_text )
        );
    }
}
