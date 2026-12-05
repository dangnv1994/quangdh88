<?php

namespace Frumbik\AffiliateHub\Modules;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Click Tracker Module - ULTRA SIMPLE VERSION
 * Testing with hardcoded values first to isolate the problem
 *
 * @package AffiliateHub
 * @subpackage Modules
 */

use Frumbik\AffiliateHub\Core\Constants;

class ClickTracker implements ModuleInterface {
    
    public function init() {
        if (!get_option(Constants::OPTION_ENABLE_STATS, '0')) {
            return;
        }
        
        // This method is deprecated - use init_frontend() and init_ajax() instead
        $this->init_frontend();
        $this->init_ajax();
    }
    
    public function init_frontend() {
        if (!get_option(Constants::OPTION_ENABLE_STATS, '0')) {
            return;
        }

        add_action('wp_enqueue_scripts', array($this, 'enqueue_tracking_script'));
        add_filter('the_content', array($this, 'add_click_tracking_to_content'));
    }
    
    public function init_ajax() {
        if (!get_option(Constants::OPTION_ENABLE_STATS, '0')) {
            return;
        }

        add_action('wp_ajax_frumbik_track_click', array($this, 'ajax_track_click'));
        add_action('wp_ajax_nopriv_frumbik_track_click', array($this, 'ajax_track_click'));
    }
    
    public function get_info() {
        return array(
            'name' => __('Click Tracker', 'frumbik-affiliate-hub'),
            'description' => __('Ultra simple click tracker for debugging.', 'frumbik-affiliate-hub'),
            'version' => '3.0.0',
            'author' => 'Affiliate Hub'
        );
    }
    
    public function is_enabled() {
        return get_option(Constants::OPTION_ENABLE_STATS, '0');
    }
    
    public function enqueue_tracking_script() {
        wp_enqueue_script(
            'frumbik-tracker',
            FRUMBIK_URL . 'assets/js/click-tracker.js',
            array('jquery'),
            FRUMBIK_VERSION,
            true
        );
        
        wp_localize_script('frumbik-tracker', 'frumbikTracker', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('frumbik_tracker_nonce'),
            'linkPrefix' => sanitize_text_field( (string) get_option( Constants::OPTION_LINK_PREFIX, 'go' ) )
        ));
    }
    
    public function add_click_tracking_to_content($content) {
        $link_prefix = get_option(Constants::OPTION_LINK_PREFIX, 'go');
        $home_url = home_url();

        $pattern = '#<a([^>]*?)href=["\'](' . preg_quote($home_url, '#') . '/' . preg_quote($link_prefix, '#') . '/[^"\']+)["\']([^>]*?)>(.*?)</a>#i';

        // Pre-fetch all published affiliate link slugs in a single query to avoid N+1
        $slug_map = wp_cache_get( 'frumbik_slug_map', 'frumbik' );
        if ( false === $slug_map ) {
            $affiliate_posts = get_posts( array(
                'post_type'      => Constants::POST_TYPE_AFFILIATE_LINK,
                'post_status'    => 'publish',
                'posts_per_page' => 2000,
                'fields'         => 'ids',
            ) );
            $slug_map = array();
            foreach ( $affiliate_posts as $pid ) {
                $p = get_post( $pid );
                if ( $p ) {
                    $slug_map[ $p->post_name ] = $p->ID;
                }
            }
            wp_cache_set( 'frumbik_slug_map', $slug_map, 'frumbik', 300 );
        }

        // Build slug extraction pattern once outside the callback
        $slug_pattern = '#/' . preg_quote($link_prefix, '#') . '/([^/]+)/?#';

        return preg_replace_callback($pattern, function($matches) use ($slug_pattern, $slug_map) {
            $before_href = $matches[1];
            $url = $matches[2];
            $after_href = $matches[3];
            $link_text = $matches[4];

            if (preg_match($slug_pattern, $url, $slug_matches)) {
                $slug = $slug_matches[1];

                // Use in-memory lookup instead of get_page_by_path() per match
                if ( isset( $slug_map[ $slug ] ) ) {
                    $tracking_attr = ' data-affiliate-track="' . esc_attr( $slug_map[ $slug ] ) . '"';
                    return '<a' . $before_href . 'href="' . esc_url($url) . '"' . $after_href . $tracking_attr . '>' . wp_kses_post( $link_text ) . '</a>';
                }
            }

            return $matches[0];
        }, $content);
    }
    
    public function ajax_track_click() {
        \check_ajax_referer('frumbik_tracker_nonce', 'nonce');

        // Exclude admin users from tracking if option is enabled
        $exclude_admin = \get_option( Constants::OPTION_EXCLUDE_ADMIN_TRACKING, '1' );
        if ($exclude_admin && \current_user_can('manage_options')) {
            \wp_send_json_success('Admin tracking excluded');
        }

        $link_id = isset($_POST['link_id']) ? \intval($_POST['link_id']) : 0;
        $slug = isset($_POST['slug']) ? \sanitize_text_field( wp_unslash( $_POST['slug'] ) ) : '';
        
        // Get post
        $post = null;
        if ($link_id) {
            $post = \get_post($link_id);
        } elseif ($slug) {
            $post = \get_page_by_path($slug, \OBJECT, Constants::POST_TYPE_AFFILIATE_LINK);
            if ($post) {
                $link_id = $post->ID;
            }
        }
        
        if (!$post || $post->post_type !== Constants::POST_TYPE_AFFILIATE_LINK) {
            \wp_send_json_error('Invalid affiliate link');
        }

        // Track the click
        $result = $this->track_click($link_id, $this->read_ajax_context());

        if ($result) {
            \wp_send_json_success('Click tracked successfully');
        } else {
            \wp_send_json_error('Failed to track click');
        }
    }

    /**
     * Read the tracking context from the AJAX POST body.
     *
     * The beacon carries data only the browser knows: the exact source page
     * URL (validated same-host), the page's utm_* parameters and User-Agent
     * Client Hints. Nonce is already verified in ajax_track_click().
     *
     * @return array Context for EnhancedClickTracker::enrich_or_track().
     */
    private function read_ajax_context() {
        // phpcs:disable WordPress.Security.NonceVerification.Missing -- Nonce verified in ajax_track_click() before this runs.

        // Source page URL — only accept our own host (anything else is spoofed).
        $page_url = \esc_url_raw( \wp_unslash( $_POST['page_url'] ?? '' ) );
        if ( '' !== $page_url ) {
            $page_host = \wp_parse_url( $page_url, PHP_URL_HOST );
            $site_host = \wp_parse_url( \home_url(), PHP_URL_HOST );
            if ( ! $page_host || strtolower( (string) $page_host ) !== strtolower( (string) $site_host ) ) {
                $page_url = '';
            }
        }

        // Client Hints: rebuild the Sec-CH-UA header format from the JSON the
        // JS collected via navigator.userAgentData. Prefer fullVersionList
        // (real, unfrozen versions) over the low-entropy brands list.
        $hints = array(
            'ua'               => '',
            'mobile'           => '',
            'platform'         => \sanitize_text_field( \wp_unslash( $_POST['ch_platform'] ?? '' ) ),
            'platform_version' => \sanitize_text_field( \wp_unslash( $_POST['ch_platform_version'] ?? '' ) ),
        );

        $ch_mobile = \sanitize_text_field( \wp_unslash( $_POST['ch_mobile'] ?? '' ) );
        if ( '1' === $ch_mobile ) {
            $hints['mobile'] = '?1';
        } elseif ( '0' === $ch_mobile ) {
            $hints['mobile'] = '?0';
        }

        $brands_json = \wp_unslash( $_POST['ch_full_version_list'] ?? '' );
        if ( '' === $brands_json ) {
            $brands_json = \wp_unslash( $_POST['ch_brands'] ?? '' );
        }
        $brands = json_decode( (string) $brands_json, true );
        if ( is_array( $brands ) ) {
            $parts = array();
            foreach ( array_slice( $brands, 0, 5 ) as $brand_entry ) {
                if ( ! is_array( $brand_entry ) ) {
                    continue;
                }
                $name    = \sanitize_text_field( (string) ( $brand_entry['brand'] ?? '' ) );
                $version = \sanitize_text_field( (string) ( $brand_entry['version'] ?? '' ) );
                if ( '' === $name || ! preg_match( '/^[0-9.]+$/', $version ) ) {
                    continue;
                }
                $parts[] = '"' . str_replace( '"', '', $name ) . '";v="' . $version . '"';
            }
            $hints['ua'] = implode( ', ', $parts );
        }

        $context = array(
            'source'       => 'ClickTracker',
            'method'       => 'ajax',
            'referer'      => $page_url, // '' -> tracker falls back to HTTP_REFERER
            'client_hints' => $hints,
            'utm_source'   => \sanitize_text_field( \wp_unslash( $_POST['utm_source'] ?? '' ) ),
            'utm_medium'   => \sanitize_text_field( \wp_unslash( $_POST['utm_medium'] ?? '' ) ),
            'utm_campaign' => \sanitize_text_field( \wp_unslash( $_POST['utm_campaign'] ?? '' ) ),
        );
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return $context;
    }

    private function track_click($link_id, $context = array()) {
        // Nonce already verified in ajax_track_click() at entry point.

        try {
            // Use Enhanced Click Tracker for comprehensive analytics
            if (class_exists('\Frumbik\AffiliateHub\Modules\EnhancedClickTracker')) {
                $tracker = \Frumbik\AffiliateHub\Modules\EnhancedClickTracker::get_instance();

                // A real user click produces both a server-side redirect record
                // and this beacon — enrich the fresh redirect row instead of
                // inserting a duplicate. Falls back to a normal insert when no
                // matching row exists (e.g. fast redirect disabled).
                $result = $tracker->enrich_or_track($link_id, $context);

                if (!empty($result['success'])) {
                    return true;
                }

                // Enhanced tracking failed, fall through to basic tracking
            }

            // Fallback to basic tracking if Enhanced tracker not available
            return $this->track_click_basic($link_id);

        } catch (\Exception $e) {
            return $this->track_click_basic($link_id);
        }
    }
    
    private function track_click_basic($link_id) {
        // Nonce already verified in ajax_track_click() at entry point.

        global $wpdb;

        $table_name = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        
        // Get basic data
        $ip = $this->get_real_ip();
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $referer = isset($_SERVER['HTTP_REFERER']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_REFERER'])) : '';
        
        // Prepare basic click data
        $click_data = array(
            'link_id' => $link_id,
            'ip_address' => $ip,
            'user_agent' => $user_agent,
            'referer' => $referer,
            'is_unique' => 1,
            'clicked_at' => current_time('mysql')
        );
        
        // Apply geolocation filter (if GeoLocation module is active)
        $click_data = apply_filters('frumbik_before_track_click', $click_data, $ip);
        
        // Prepare database insert with all fields
        $insert_data = array_merge($click_data, array(
            'country' => $click_data['country'] ?? '',
            'country_code' => $click_data['country_code'] ?? '',
            'city' => $click_data['city'] ?? '',
            'latitude' => $click_data['latitude'] ?? null,
            'longitude' => $click_data['longitude'] ?? null,
            'timezone' => $click_data['timezone'] ?? '',
            'browser' => $this->detect_browser($user_agent)['browser'] ?? '',
            'browser_version' => $this->detect_browser($user_agent)['version'] ?? '',
            'os' => $this->detect_browser($user_agent)['os'] ?? '',
            'os_version' => '',
            'device_type' => $this->detect_device_type($user_agent),
            'device_brand' => '',
            'traffic_source' => $this->detect_traffic_source($referer),
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UTM parameter capture for analytics, no data modification.
            'utm_source' => isset($_GET['utm_source']) ? \sanitize_text_field(\wp_unslash($_GET['utm_source'])) : '',
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UTM parameter capture for analytics, no data modification.
            'utm_medium' => isset($_GET['utm_medium']) ? \sanitize_text_field(\wp_unslash($_GET['utm_medium'])) : '',
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only UTM parameter capture for analytics, no data modification.
            'utm_campaign' => isset($_GET['utm_campaign']) ? \sanitize_text_field(\wp_unslash($_GET['utm_campaign'])) : ''
        ));
    
    // Insert to database
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert via $wpdb->insert with explicit formats
    $result = $wpdb->insert($table_name, $insert_data, array(
            '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s', 
            '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%d', '%s'
        ));
        
        if ($result) {
            $this->update_click_counts($link_id);
        }
        
        return $result !== false;
    }
    
    /**
     * Detect browser from user agent
     */
    private function detect_browser($user_agent) {
        if (empty($user_agent)) {
            return array('browser' => 'Unknown', 'version' => '', 'os' => 'Unknown');
        }
        
        // Detect browser
        if (strpos($user_agent, 'Chrome') !== false && strpos($user_agent, 'Edg') === false) {
            $browser = 'Chrome';
            preg_match('/Chrome\/([0-9.]+)/', $user_agent, $matches);
            $version = $matches[1] ?? '';
        } elseif (strpos($user_agent, 'Firefox') !== false) {
            $browser = 'Firefox';
            preg_match('/Firefox\/([0-9.]+)/', $user_agent, $matches);
            $version = $matches[1] ?? '';
        } elseif (strpos($user_agent, 'Safari') !== false && strpos($user_agent, 'Chrome') === false) {
            $browser = 'Safari';
            $version = '';
        } elseif (strpos($user_agent, 'Edg') !== false) {
            $browser = 'Edge';
            $version = '';
        } else {
            $browser = 'Unknown';
            $version = '';
        }
        
        // Detect OS
        if (strpos($user_agent, 'Windows') !== false) {
            $os = 'Windows';
        } elseif (strpos($user_agent, 'Mac') !== false) {
            $os = 'macOS';
        } elseif (strpos($user_agent, 'Android') !== false) {
            $os = 'Android';
        } elseif (strpos($user_agent, 'Linux') !== false) {
            $os = 'Linux';
        } else {
            $os = 'Unknown';
        }
        
        return array(
            'browser' => $browser,
            'version' => $version,
            'os' => $os
        );
    }
    
    /**
     * Detect device type from user agent
     */
    private function detect_device_type($user_agent) {
        if (empty($user_agent)) {
            return 'Desktop';
        }
        
        if (strpos($user_agent, 'Mobile') !== false || strpos($user_agent, 'Android') !== false) {
            return 'Mobile';
        } elseif (strpos($user_agent, 'Tablet') !== false || strpos($user_agent, 'iPad') !== false) {
            return 'Tablet';
        } else {
            return 'Desktop';
        }
    }
    
    /**
     * Detect traffic source from referer.
     *
     * Uses the same snake_case token dictionary as
     * EnhancedClickTracker::detect_traffic_source() — the two paths used to
     * write incompatible values ('Direct' vs 'direct') into the same column.
     */
    private function detect_traffic_source($referer) {
        if (empty($referer)) {
            return 'direct';
        }

        $domain = (string) wp_parse_url($referer, PHP_URL_HOST);
        $site_host = (string) wp_parse_url(home_url(), PHP_URL_HOST);

        if ($domain !== '' && strtolower($domain) === strtolower($site_host)) {
            return 'internal';
        }

        if (strpos($domain, 'google') !== false) {
            return 'search_google';
        } elseif (strpos($domain, 'bing') !== false) {
            return 'search_bing';
        } elseif (strpos($domain, 'facebook') !== false) {
            return 'social_facebook';
        } elseif (strpos($domain, 'twitter') !== false) {
            return 'social_twitter';
        } elseif (strpos($domain, 'linkedin') !== false) {
            return 'social_linkedin';
        } else {
            return 'referral';
        }
    }
    
    /**
     * Client IP detection — delegates to the shared Core\IpHelper.
     */
    private function get_real_ip() {
        return \Frumbik\AffiliateHub\Core\IpHelper::get_client_ip();
    }
    
    private function update_click_counts($link_id) {
        $current = get_post_meta($link_id, Constants::META_CLICK_COUNT, true);
        update_post_meta($link_id, Constants::META_CLICK_COUNT, intval($current) + 1);
        
        $current_unique = get_post_meta($link_id, Constants::META_UNIQUE_CLICKS, true);
        update_post_meta($link_id, Constants::META_UNIQUE_CLICKS, intval($current_unique) + 1);
        
        update_post_meta($link_id, Constants::META_LAST_CLICKED, current_time('mysql'));

        // Invalidate quick stats caches so dashboard updates promptly
        if (function_exists('delete_transient')) {
            \delete_transient('frumbik_quick_stats');
            \delete_transient('frumbik_top_links_5');
        }
    }
}
