<?php

namespace Frumbik\AffiliateHub\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Settings Page
 *
 * @package AffiliateHub
 * @subpackage Admin
 */

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Settings class
 */
class Settings {
    
    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_init', array($this, 'init_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('wp_ajax_frumbik_maxmind_download', array($this, 'ajax_maxmind_download'));
    }

    /**
     * Link Scanner: disable animations field callback
     */
    public function link_scanner_disable_animations_callback() {
        $value = get_option(Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS, false);
        $field_id = Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS;
        echo '<input type="checkbox" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="1"' . checked($value, true, false) . ' />';
        echo '<label for="' . esc_attr($field_id) . '">' . esc_html__('Disable ApexCharts animations for the Link Scanner (reduces CPU during scans)', 'frumbik-affiliate-hub') . '</label>';
    }

    /**
     * Link Scanner: debounce ms field callback
     */
    public function link_scanner_debounce_ms_callback() {
        $value = get_option(Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS, 200);
        $field_id = Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS;
        echo '<input type="number" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" min="100" max="10000" value="' . esc_attr($value) . '" class="small-text" />';
        echo '<p class="description">' . esc_html__('Debounce interval in milliseconds between UI update polls. Increase to reduce CPU/load during large scans.', 'frumbik-affiliate-hub') . '</p>';
    }

    /**
     * Link Scanner: whitelist field callback
     */
    public function link_scanner_whitelist_callback() {
        $value = get_option(Constants::OPTION_LINK_SCANNER_WHITELIST, '');
        $field_id = Constants::OPTION_LINK_SCANNER_WHITELIST;
        echo '<input type="text" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="' . esc_attr($value) . '" class="regular-text" placeholder="amazon.com, ebay.com, allegro.pl" />';
        echo '<p class="description">' . esc_html__('Comma-separated list of allowed domains. If filled, ONLY links from these domains will be scanned.', 'frumbik-affiliate-hub') . '</p>';
        echo '<p class="description"><strong>' . esc_html__('Example:', 'frumbik-affiliate-hub') . '</strong> amazon.com, ebay.com, allegro.pl</p>';
        echo '<p class="description"><em>' . esc_html__('Leave empty to scan all domains (except those in blacklist).', 'frumbik-affiliate-hub') . '</em></p>';
    }

    /**
     * Link Scanner: blacklist field callback
     */
    public function link_scanner_blacklist_callback() {
        $value = get_option(Constants::OPTION_LINK_SCANNER_BLACKLIST, '');
        $field_id = Constants::OPTION_LINK_SCANNER_BLACKLIST;
        echo '<input type="text" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="' . esc_attr($value) . '" class="regular-text" placeholder="facebook, google, localhost" />';
        echo '<p class="description">' . esc_html__('Comma-separated list of domain fragments to exclude from scanning. Links containing these fragments will be skipped.', 'frumbik-affiliate-hub') . '</p>';
        echo '<p class="description"><strong>' . esc_html__('Example:', 'frumbik-affiliate-hub') . '</strong> facebook, google, localhost, 127.0.0.1</p>';
        echo '<p class="description"><em>' . esc_html__('Use for excluding social media, internal links, or problematic domains.', 'frumbik-affiliate-hub') . '</em></p>';
    }

    /**
     * Link Scanner: rate limit field callback
     */
    public function link_scanner_rate_callback() {
        $value = get_option(Constants::OPTION_LINK_SCANNER_RATE, 5);
        $field_id = Constants::OPTION_LINK_SCANNER_RATE;
        echo '<input type="number" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" min="1" max="20" value="' . esc_attr($value) . '" class="small-text" />';
        echo '<p class="description">' . esc_html__('Maximum number of HTTP requests per second during scanning.', 'frumbik-affiliate-hub') . '</p>';
        echo '<p class="description"><strong>' . esc_html__('Recommended:', 'frumbik-affiliate-hub') . '</strong> ' . esc_html__('1-5 for gentle scanning, 10-15 for faster scanning', 'frumbik-affiliate-hub') . '</p>';
        echo '<p class="description"><em>' . esc_html__('Lower values prevent being blocked by target servers but scan slower.', 'frumbik-affiliate-hub') . '</em></p>';
    }
    
    /**
     * Initialize settings
     */
    public function init_settings() {
        // Register settings group and individual settings
        register_setting(
            'frumbik_settings',
            Constants::OPTION_LINK_PREFIX,
            array(
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_title',
                'default'           => 'go',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_REDIRECT_TYPE,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_redirect_type' ),
                'default'           => Constants::REDIRECT_301,
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_ENABLE_STATS,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
                'default'           => '0',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_ENABLE_FAST_REDIRECT,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
                'default'           => '1',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_NOFOLLOW_LINKS,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
                'default'           => '1',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_SPONSORED_LINKS,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
                'default'           => '0',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_TRACKING_LINKS,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
                'default'           => '0',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_OPEN_NEW_WINDOW,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
                'default'           => '0',
            )
        );

        // GeoLocation settings
        register_setting(
            'frumbik_settings',
            Constants::OPTION_ENABLE_GEOLOCATION,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
                'default'           => '0',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_ANONYMIZE_IP,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
                'default'           => '1',
            )
        );

        register_setting(
            'frumbik_settings',
            'frumbik_geo_primary_provider',
            array(
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'ipapi_co',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_FALLBACK_COUNTRY,
            array(
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'Poland',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_FALLBACK_CITY,
            array(
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => 'Warsaw',
            )
        );

        // MaxMind license key
        register_setting(
            'frumbik_settings',
            'frumbik_maxmind_license_key',
            array(
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_text_field',
                'default'           => '',
            )
        );

        // Link Scanner settings (moved here from add_settings_fields)
        register_setting(
            'frumbik_settings',
            Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS,
            array(
                'type'              => 'string',
                'sanitize_callback' => array( $this, 'sanitize_checkbox' ),
                'default'           => '0',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS,
            array(
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 200,
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_LINK_SCANNER_WHITELIST,
            array(
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => '',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_LINK_SCANNER_BLACKLIST,
            array(
                'type'              => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
                'default'           => '',
            )
        );

        register_setting(
            'frumbik_settings',
            Constants::OPTION_LINK_SCANNER_RATE,
            array(
                'type'              => 'integer',
                'sanitize_callback' => 'absint',
                'default'           => 5,
            )
        );
        
        // Add settings sections
        add_settings_section(
            'frumbik_general',
            esc_html__('General Settings', 'frumbik-affiliate-hub'),
            array($this, 'general_section_callback'),
            'frumbik_settings'
        );
        
        add_settings_section(
            'frumbik_links',
            esc_html__('Link Settings', 'frumbik-affiliate-hub'),
            array($this, 'links_section_callback'),
            'frumbik_settings'
        );
        
        \add_settings_section(
            'frumbik_stats',
            \__('Statistics Settings', 'frumbik-affiliate-hub'),
            array($this, 'stats_section_callback'),
            'frumbik_settings'
        );
        
        \add_settings_section(
            'frumbik_performance',
            \__('Performance Settings', 'frumbik-affiliate-hub'),
            array($this, 'performance_section_callback'),
            'frumbik_settings'
        );
        
        \add_settings_section(
            'frumbik_link_scanner',
            esc_html__('Link Scanner Settings', 'frumbik-affiliate-hub'),
            array($this, 'link_scanner_section_callback'),
            'frumbik_settings'
        );
        
        \add_settings_section(
            'frumbik_geolocation',
            esc_html__('GeoLocation Settings', 'frumbik-affiliate-hub'),
            array($this, 'geolocation_section_callback'),
            'frumbik_settings'
        );
        
        // Add settings fields
        $this->add_settings_fields();
    }
    
    /**
     * Add settings fields
     */
    private function add_settings_fields() {
        // Link prefix field
        add_settings_field(
            'link_prefix',
            esc_html__('Link Prefix', 'frumbik-affiliate-hub'),
            array($this, 'link_prefix_callback'),
            'frumbik_settings',
            'frumbik_general'
        );
        
        // Redirect type field
        add_settings_field(
            'redirect_type',
            esc_html__('Default Redirect Type', 'frumbik-affiliate-hub'),
            array($this, 'redirect_type_callback'),
            'frumbik_settings',
            'frumbik_links'
        );
        
        // Nofollow field
        add_settings_field(
            'nofollow_links',
            esc_html__('Add nofollow to links', 'frumbik-affiliate-hub'),
            array($this, 'nofollow_callback'),
            'frumbik_settings',
            'frumbik_links'
        );
        
        // Fast redirect field
        \add_settings_field(
            'enable_fast_redirect',
            \__('Enable Ultra-Fast Redirects', 'frumbik-affiliate-hub'),
            array($this, 'fast_redirect_callback'),
            'frumbik_settings',
            'frumbik_performance'
        );
        
        // Sponsored field
        \add_settings_field(
            'sponsored_links',
            \__('Add sponsored to links', 'frumbik-affiliate-hub'),
            array($this, 'sponsored_callback'),
            'frumbik_settings',
            'frumbik_links'
        );
        
        // Tracking field
        add_settings_field(
            'tracking_links',
            esc_html__('Add tracking to links', 'frumbik-affiliate-hub'),
            array($this, 'tracking_callback'),
            'frumbik_settings',
            'frumbik_links'
        );
        
        // New window field
        add_settings_field(
            'open_new_window',
            esc_html__('Open links in new window', 'frumbik-affiliate-hub'),
            array($this, 'new_window_callback'),
            'frumbik_settings',
            'frumbik_links'
        );
        
        // Enable stats field
        add_settings_field(
            'enable_stats',
            esc_html__('Enable Click Statistics', 'frumbik-affiliate-hub'),
            array($this, 'enable_stats_callback'),
            'frumbik_settings',
            'frumbik_stats'
        );

        add_settings_field(
            'link_scanner_disable_animations',
            esc_html__('Disable Link Scanner Chart Animations', 'frumbik-affiliate-hub'),
            array($this, 'link_scanner_disable_animations_callback'),
            'frumbik_settings',
            'frumbik_stats'
        );
        
        add_settings_field(
            'link_scanner_whitelist',
            esc_html__('Whitelist (Allowed Domains)', 'frumbik-affiliate-hub'),
            array($this, 'link_scanner_whitelist_callback'),
            'frumbik_settings',
            'frumbik_link_scanner'
        );
        
        add_settings_field(
            'link_scanner_blacklist',
            esc_html__('Blacklist (Excluded Domains)', 'frumbik-affiliate-hub'),
            array($this, 'link_scanner_blacklist_callback'),
            'frumbik_settings',
            'frumbik_link_scanner'
        );
        
        add_settings_field(
            'link_scanner_rate',
            esc_html__('Scan Rate Limit (requests/second)', 'frumbik-affiliate-hub'),
            array($this, 'link_scanner_rate_callback'),
            'frumbik_settings',
            'frumbik_link_scanner'
        );
        
        add_settings_field(
            'link_scanner_disable_animations',
            esc_html__('Chart Performance', 'frumbik-affiliate-hub'),
            array($this, 'link_scanner_disable_animations_callback'),
            'frumbik_settings',
            'frumbik_link_scanner'
        );
        
        add_settings_field(
            'link_scanner_debounce_ms',
            esc_html__('UI Update Interval (ms)', 'frumbik-affiliate-hub'),
            array($this, 'link_scanner_debounce_ms_callback'),
            'frumbik_settings',
            'frumbik_link_scanner'
        );
        
        // GeoLocation Settings
        add_settings_field(
            'enable_geolocation',
            esc_html__('Enable Geolocation', 'frumbik-affiliate-hub'),
            array($this, 'enable_geolocation_callback'),
            'frumbik_settings',
            'frumbik_geolocation'
        );
        
        add_settings_field(
            'anonymize_ip',
            esc_html__('Anonymize IP Addresses (GDPR)', 'frumbik-affiliate-hub'),
            array($this, 'anonymize_ip_callback'),
            'frumbik_settings',
            'frumbik_geolocation'
        );
        
        add_settings_field(
            'geo_primary_provider',
            esc_html__('Primary API Provider', 'frumbik-affiliate-hub'),
            array($this, 'geo_primary_provider_callback'),
            'frumbik_settings',
            'frumbik_geolocation'
        );
        
        add_settings_field(
            'fallback_location',
            esc_html__('Fallback Location', 'frumbik-affiliate-hub'),
            array($this, 'fallback_location_callback'),
            'frumbik_settings',
            'frumbik_geolocation'
        );
        
        add_settings_field(
            'maxmind_license_key',
            esc_html__('MaxMind License Key', 'frumbik-affiliate-hub'),
            array($this, 'maxmind_license_key_callback'),
            'frumbik_settings',
            'frumbik_geolocation'
        );
        
        add_settings_field(
            'maxmind_status',
            esc_html__('MaxMind Status', 'frumbik-affiliate-hub'),
            array($this, 'maxmind_status_callback'),
            'frumbik_settings',
            'frumbik_geolocation'
        );
        
        add_settings_field(
            'geo_test_tool',
            esc_html__('Test Geolocation', 'frumbik-affiliate-hub'),
            array($this, 'geo_test_tool_callback'),
            'frumbik_settings',
            'frumbik_geolocation'
        );
    }
    
    /**
     * General section callback
     */
    public function general_section_callback() {
        echo '<p>' . esc_html__('Configure general plugin settings.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Links section callback
     */
    public function links_section_callback() {
        echo '<p>' . esc_html__('Configure default link behavior.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Stats section callback
     */
    public function stats_section_callback() {
        echo '<p>' . \esc_html__('Configure statistics tracking.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Performance section callback
     */
    public function performance_section_callback() {
        echo '<p>' . \esc_html__('Configure performance optimization settings for faster redirects.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Link Scanner section callback
     */
    public function link_scanner_section_callback() {
        echo '<p>' . \esc_html__('Configure Link Scanner behavior and performance settings.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * GeoLocation section callback
     */
    public function geolocation_section_callback() {
        echo '<p>' . esc_html__('Configure IP geolocation for visitor tracking and analytics. This helps identify where your affiliate link clicks are coming from.', 'frumbik-affiliate-hub') . '</p>';
        echo '<div class="notice notice-info inline">';
        echo '<p><strong>' . esc_html__('Recommended Setup:', 'frumbik-affiliate-hub') . '</strong> ' . esc_html__('Use MaxMind GeoLite2 database for fastest and most accurate results, with API providers as fallback.', 'frumbik-affiliate-hub') . '</p>';
        echo '<p><strong>' . esc_html__('Features:', 'frumbik-affiliate-hub') . '</strong></p>';
        echo '<ul>';
        echo '<li>• ' . esc_html__('MaxMind GeoLite2 local database (PRIMARY - fastest & most accurate)', 'frumbik-affiliate-hub') . '</li>';
        echo '<li>• ' . esc_html__('Multi-level caching for fast lookups', 'frumbik-affiliate-hub') . '</li>';
        echo '<li>• ' . esc_html__('Multiple API providers with automatic failover', 'frumbik-affiliate-hub') . '</li>';
        echo '<li>• ' . esc_html__('Background processing to avoid slowing down clicks', 'frumbik-affiliate-hub') . '</li>';
        echo '<li>• ' . esc_html__('GDPR-compliant IP anonymization option', 'frumbik-affiliate-hub') . '</li>';
        echo '</ul>';
        echo '</div>';
    }
    
    /**
     * Link prefix field callback
     */
    public function link_prefix_callback() {
        $value = get_option(Constants::OPTION_LINK_PREFIX, 'go');
        $field_id = Constants::OPTION_LINK_PREFIX;
        $base_url = home_url('/');
        
    echo '<input type="text" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="' . esc_attr($value) . '" class="regular-text" placeholder="go" />';
        
    echo '<p class="description">' . esc_html__('The prefix for your affiliate links. Links will look like:', 'frumbik-affiliate-hub') . '</p>';
        echo '<p class="description" id="link-preview-container">';
        echo '<code id="link-preview">' . esc_html($base_url) . '<strong id="prefix-display">' . esc_html($value) . '</strong>/link-name/</code>';
        echo '</p>';
        
        // Add JavaScript for dynamic preview
        $script = '
        document.addEventListener("DOMContentLoaded", function() {
            var prefixInput = document.getElementById("' . esc_js($field_id) . '");
            var prefixDisplay = document.getElementById("prefix-display");
            var linkPreview = document.getElementById("link-preview");
            var baseUrl = "' . esc_js($base_url) . '";
            
            function updatePreview() {
                var prefix = prefixInput.value.trim();
                if (prefix === "") {
                    // No prefix - show direct link
                    linkPreview.innerHTML = baseUrl + "link-name/";
                } else {
                    // With prefix - show bold prefix
                    linkPreview.innerHTML = baseUrl + "<strong>" + prefix + "</strong>/link-name/";
                }
            }
            
            // Update on input change
            prefixInput.addEventListener("input", updatePreview);
            prefixInput.addEventListener("keyup", updatePreview);
            prefixInput.addEventListener("change", updatePreview);
            
            // Initial update
            updatePreview();
        });';
        
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('frumbik-settings-inline', $script);
    }

    /**
     * Redirect type field callback
     */
    public function redirect_type_callback() {
        $value = get_option(Constants::OPTION_REDIRECT_TYPE, Constants::REDIRECT_301);
        $types = Constants::get_redirect_types();
        $field_id = Constants::OPTION_REDIRECT_TYPE;
        
    echo '<select id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '">';
        foreach ($types as $type => $label) {
            echo '<option value="' . esc_attr($type) . '"' . selected($value, $type, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    echo '<p class="description">' . esc_html__('Default redirect type for new affiliate links.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Nofollow field callback
     */
    public function nofollow_callback() {
        $value = get_option(Constants::OPTION_NOFOLLOW_LINKS, true);
        $field_id = Constants::OPTION_NOFOLLOW_LINKS;
    echo '<input type="checkbox" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="1"' . checked($value, true, false) . ' />';
    echo '<label for="' . esc_attr($field_id) . '">' . esc_html__('Add rel="nofollow" to affiliate links by default', 'frumbik-affiliate-hub') . '</label>';
    }
    
    /**
     * Sponsored field callback
     */
    public function sponsored_callback() {
        $value = get_option(Constants::OPTION_SPONSORED_LINKS, false);
        $field_id = Constants::OPTION_SPONSORED_LINKS;
    echo '<input type="checkbox" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="1"' . checked($value, true, false) . ' />';
    echo '<label for="' . esc_attr($field_id) . '">' . esc_html__('Add rel="sponsored" to affiliate links by default', 'frumbik-affiliate-hub') . '</label>';
    }
    
    /**
     * Tracking field callback
     */
    public function tracking_callback() {
        $value = get_option(Constants::OPTION_TRACKING_LINKS, false);
        $field_id = Constants::OPTION_TRACKING_LINKS;
    echo '<input type="checkbox" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="1"' . checked($value, true, false) . ' />';
    echo '<label for="' . esc_attr($field_id) . '">' . esc_html__('Add rel="ugc" (User Generated Content/Tracking) to affiliate links by default', 'frumbik-affiliate-hub') . '</label>';
    }
    
    /**
     * New window field callback
     */
    public function new_window_callback() {
        $value = get_option(Constants::OPTION_OPEN_NEW_WINDOW, false);
        $field_id = Constants::OPTION_OPEN_NEW_WINDOW;
    echo '<input type="checkbox" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="1"' . checked($value, true, false) . ' />';
    echo '<label for="' . esc_attr($field_id) . '">' . esc_html__('Open affiliate links in new window by default', 'frumbik-affiliate-hub') . '</label>';
    }
    
    /**
     * Enable stats field callback
     */
    public function enable_stats_callback() {
        $value = \get_option(Constants::OPTION_ENABLE_STATS, '1');
        $field_id = Constants::OPTION_ENABLE_STATS;
    echo '<input type="checkbox" id="' . \esc_attr($field_id) . '" name="' . \esc_attr($field_id) . '" value="1"' . \checked($value, '1', false) . ' />';
    echo '<label for="' . \esc_attr($field_id) . '">' . \esc_html__('Track click statistics for affiliate links', 'frumbik-affiliate-hub') . '</label>';
    }
    
    /**
     * Fast redirect callback
     */
    public function fast_redirect_callback() {
        $value = \get_option(Constants::OPTION_ENABLE_FAST_REDIRECT, '1');
        $field_id = Constants::OPTION_ENABLE_FAST_REDIRECT;
        echo '<input type="checkbox" id="' . \esc_attr($field_id) . '" name="' . \esc_attr($field_id) . '" value="1"' . \checked($value, '1', false) . ' />';
        echo '<label for="' . \esc_attr($field_id) . '">' . \esc_html__('Enable ultra-fast redirects (5-15ms) - RECOMMENDED', 'frumbik-affiliate-hub') . '</label>';
        echo '<p class="description">' . \esc_html__('Ultra-fast redirects with multi-layer tracking: JavaScript + AJAX + tracking pixel fallback. Works with all browsers, bots, and crawlers. Disable only if you experience conflicts with other plugins.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Sanitize redirect type
     */
    public function sanitize_redirect_type($value) {
        $valid_types = array_keys(Constants::get_redirect_types());
        return in_array($value, $valid_types) ? $value : Constants::REDIRECT_301;
    }
    
    /**
     * Sanitize checkbox values
     */
    public function sanitize_checkbox($value) {
        return !empty($value) ? '1' : '0';
    }
    
    /**
     * Display settings page
     */
    public function display_settings_page() {
        // Check user capabilities
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Check if safe mode is active (but bypass for Legacy Settings)
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only page routing check, no data modification.
        $is_legacy_settings = isset($_GET['page']) && $_GET['page'] === 'frumbik-settings-legacy';
        if (get_option('frumbik_safe_mode', false) && !$is_legacy_settings) {
            ?>
            <div class="wrap">
                <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
                
                <div class="notice notice-warning">
                    <p>
                        <strong><?php esc_html_e('Safe Mode is Active', 'frumbik-affiliate-hub'); ?></strong><br>
                        <?php esc_html_e('Settings are currently disabled because the plugin is running in safe mode. This usually happens due to memory constraints.', 'frumbik-affiliate-hub'); ?>
                    </p>
                    <p>
                        <a href="<?php echo esc_url(add_query_arg('frumbik_disable_safe_mode', 'true')); ?>" class="button button-primary">
                            <?php esc_html_e('Disable Safe Mode', 'frumbik-affiliate-hub'); ?>
                        </a>
                    </p>
                </div>
            </div>
            <?php
            return;
        }
        
        // Check if settings were updated
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display check for admin notice, no data modification.
        if (isset($_GET['settings-updated'])) {
            // Flush rewrite rules after saving
            flush_rewrite_rules();
            add_settings_error(
                'frumbik_messages',
                'frumbik_message',
                esc_html__('Settings saved successfully!', 'frumbik-affiliate-hub'),
                'success'
            );
        }
        
        // Show error/update messages
        settings_errors('frumbik_messages');
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <form method="post" action="options.php">
                <?php
                settings_fields('frumbik_settings');
                do_settings_sections('frumbik_settings');
                submit_button();
                ?>
            </form>
            
            <div class="affiliate-hub-settings-info">
                <h2><?php esc_html_e('Quick Start Guide', 'frumbik-affiliate-hub'); ?></h2>
                <ol>
                    <li><?php esc_html_e('Configure your link prefix above (default: "go")', 'frumbik-affiliate-hub'); ?></li>
                    <li><?php 
                        printf(
                            /* translators: %s: Link to "Affiliate Links > Add New" admin page */
                            esc_html__('Create your first affiliate link by going to %s', 'frumbik-affiliate-hub'),
                            '<a href="' . esc_url(admin_url('post-new.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK)) . '">Affiliate Links > Add New</a>'
                        );
                    ?></li>
                    <li><?php esc_html_e('Add the title and destination URL for your affiliate link', 'frumbik-affiliate-hub'); ?></li>
                    <li><?php esc_html_e('Use the generated cloaked URL in your content', 'frumbik-affiliate-hub'); ?></li>
                    <li><?php 
                        printf(
                            /* translators: %s: Link to Statistics admin page */
                            esc_html__('Monitor your link performance in %s', 'frumbik-affiliate-hub'),
                            '<a href="' . esc_url(admin_url('admin.php?page=frumbik-analytics')) . '">Analytics</a>'
                        );
                    ?></li>
                </ol>
            </div>
        </div>
        <?php
    }
    
    /**
     * Enable Geolocation callback
     */
    public function enable_geolocation_callback() {
        $value = get_option(Constants::OPTION_ENABLE_GEOLOCATION, '1');
        $field_id = Constants::OPTION_ENABLE_GEOLOCATION;
        echo '<input type="checkbox" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="1"' . checked($value, '1', false) . ' />';
        echo '<label for="' . esc_attr($field_id) . '">' . esc_html__('Enable IP geolocation for visitor tracking', 'frumbik-affiliate-hub') . '</label>';
        echo '<p class="description">' . esc_html__('Collect country, city, and other geographic data from visitor IP addresses.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Anonymize IP callback
     */
    public function anonymize_ip_callback() {
        $value = get_option(Constants::OPTION_ANONYMIZE_IP, false);
        $field_id = Constants::OPTION_ANONYMIZE_IP;
        echo '<input type="checkbox" id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '" value="1"' . checked($value, true, false) . ' />';
        echo '<label for="' . esc_attr($field_id) . '">' . esc_html__('Anonymize IP addresses (GDPR compliant)', 'frumbik-affiliate-hub') . '</label>';
        echo '<p class="description">' . esc_html__('Removes last octet from IPv4 addresses and last 64 bits from IPv6 addresses before processing.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Primary provider callback
     */
    public function geo_primary_provider_callback() {
        $value = get_option('frumbik_geo_primary_provider', 'ipapi_co');
        $field_id = 'frumbik_geo_primary_provider';
        
        $providers = array(
            'ipapi_co' => 'IPApi.co (15k/month free, fast)',
            'ip_api' => 'IP-API.com (1k/min free)', 
            'ipinfo_io' => 'IPInfo.io (50k/month free)'
        );
        
        echo '<select id="' . esc_attr($field_id) . '" name="' . esc_attr($field_id) . '">';
        foreach ($providers as $provider_key => $provider_name) {
            echo '<option value="' . esc_attr($provider_key) . '"' . selected($value, $provider_key, false) . '>' . esc_html($provider_name) . '</option>';
        }
        echo '</select>';
        echo '<p class="description">' . esc_html__('Primary API provider for geolocation. Other providers will be used as fallbacks.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Fallback location callback
     */
    public function fallback_location_callback() {
        $country = get_option(Constants::OPTION_FALLBACK_COUNTRY, 'Poland');
        $city = get_option(Constants::OPTION_FALLBACK_CITY, 'Warsaw');
        
        echo '<label for="fallback_country">' . esc_html__('Country:', 'frumbik-affiliate-hub') . '</label> ';
        echo '<input type="text" id="fallback_country" name="' . esc_attr(Constants::OPTION_FALLBACK_COUNTRY) . '" value="' . esc_attr($country) . '" class="regular-text" />';
        echo '<br><br>';
        echo '<label for="fallback_city">' . esc_html__('City:', 'frumbik-affiliate-hub') . '</label> ';
        echo '<input type="text" id="fallback_city" name="' . esc_attr(Constants::OPTION_FALLBACK_CITY) . '" value="' . esc_attr($city) . '" class="regular-text" />';
        echo '<p class="description">' . esc_html__('Default location used for local/private IP addresses or when all API providers fail.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Geo test tool callback
     */
    public function geo_test_tool_callback() {
        echo '<div id="geo-test-container">';
        echo '<label for="test_ip">' . esc_html__('Test IP Address:', 'frumbik-affiliate-hub') . '</label> ';
        echo '<input type="text" id="test_ip" value="8.8.8.8" class="regular-text" placeholder="8.8.8.8" />';
        echo '<button type="button" id="test-geo-btn" class="button">' . esc_html__('Test Lookup', 'frumbik-affiliate-hub') . '</button>';
        echo '<div id="geo-test-results" style="margin-top: 15px;"></div>';
        echo '</div>';
        
        // Add JavaScript for testing
        $script = '
        jQuery(document).ready(function($) {
            $("#test-geo-btn").on("click", function() {
                var testIp = $("#test_ip").val().trim();
                var $results = $("#geo-test-results");
                var $button = $(this);
                
                if (!testIp) {
                    $results.html("<div class=\"notice notice-error inline\"><p>Please enter an IP address to test.</p></div>");
                    return;
                }
                
                $button.prop("disabled", true).text("Testing...");
                $results.html("<div class=\"notice notice-info inline\"><p>Testing geolocation for IP: " + testIp + "...</p></div>");
                
                $.ajax({
                    url: ajaxurl,
                    type: "POST",
                    data: {
                        action: "frumbik_test_geo",
                        test_ip: testIp,
                        nonce: "' . esc_attr(wp_create_nonce('frumbik_admin_nonce')) . '"
                    },
                    success: function(response) {
                        if (response.success) {
                            var data = response.data;
                            var html = "<div class=\"notice notice-success inline\">";
                            html += "<p><strong>Geolocation Result:</strong></p>";
                            html += "<ul style=\"margin-left: 20px;\">";
                            html += "<li><strong>Country:</strong> " + (data.country || "Unknown") + "</li>";
                            html += "<li><strong>Country Code:</strong> " + (data.country_code || "Unknown") + "</li>";
                            html += "<li><strong>City:</strong> " + (data.city || "Unknown") + "</li>";
                            html += "<li><strong>Provider:</strong> " + (data.provider || "Unknown") + "</li>";
                            html += "<li><strong>Cache Level:</strong> " + (data.cache_level || "Unknown") + "</li>";
                            html += "<li><strong>Response Time:</strong> " + (data.response_time || "Unknown") + "</li>";
                            html += "</ul>";
                            html += "</div>";
                            $results.html(html);
                        } else {
                            $results.html("<div class=\"notice notice-error inline\"><p>Error: " + (response.data || "Unknown error") + "</p></div>");
                        }
                    },
                    error: function() {
                        $results.html("<div class=\"notice notice-error inline\"><p>AJAX request failed.</p></div>");
                    },
                    complete: function() {
                        $button.prop("disabled", false).text("Test Lookup");
                    }
                });
            });
        });';
        
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('frumbik-settings-inline', $script);

        echo '<p class="description">' . esc_html__('Test the geolocation lookup system with any IP address.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * MaxMind License Key callback
     */
    public function maxmind_license_key_callback() {
        $value = get_option('frumbik_maxmind_license_key', '');
        echo '<input type="password" id="maxmind_license_key" name="frumbik_maxmind_license_key" value="' . esc_attr($value) . '" class="regular-text" autocomplete="new-password" />';
        echo '<div class="maxmind-license-info">';
        echo '<p class="description">';
        echo esc_html__('Required for MaxMind GeoLite2 database access. ', 'frumbik-affiliate-hub');
        echo '<strong>' . esc_html__('Free license available:', 'frumbik-affiliate-hub') . '</strong> ';
        echo '<a href="https://www.maxmind.com/en/geolite2/signup" target="_blank">' . esc_html__('Register at maxmind.com', 'frumbik-affiliate-hub') . '</a>';
        echo '</p>';
        echo '<p class="description">';
        echo esc_html__('After registration: Account → My License Keys → Generate new license key', 'frumbik-affiliate-hub');
        echo '</p>';
        echo '</div>';
    }
    
    /**
     * MaxMind Status callback
     */
    public function maxmind_status_callback() {
        require_once FRUMBIK_PATH . 'includes/Modules/GeoLocation.php';
        $geo_module = new \Frumbik\AffiliateHub\Modules\GeoLocation();
        $geo_module->init();
        $status = $geo_module->get_maxmind_status();
        
        echo '<div class="maxmind-status-display">';
        
        if ($status['available']) {
            echo '<div class="notice notice-success inline">';
            echo '<p><span class="dashicons dashicons-yes-alt"></span> <strong>' . esc_html__('MaxMind Database Active', 'frumbik-affiliate-hub') . '</strong></p>';
            echo '<ul>';
            echo '<li><strong>' . esc_html__('Database Size:', 'frumbik-affiliate-hub') . '</strong> ' . esc_html($status['file_size']) . '</li>';
            echo '<li><strong>' . esc_html__('Last Updated:', 'frumbik-affiliate-hub') . '</strong> ' . esc_html(date_i18n(get_option('date_format'), $status['last_update'])) . '</li>';
            $library_labels = array(
                'native'   => __('Native (composer geoip2/geoip2)', 'frumbik-affiliate-hub'),
                'fallback' => __('Built-in PHP reader', 'frumbik-affiliate-hub'),
                'none'     => __('Missing', 'frumbik-affiliate-hub'),
            );
            echo '<li><strong>' . esc_html__('GeoIP2 Library:', 'frumbik-affiliate-hub') . '</strong> ' . esc_html($library_labels[$status['geoip2_library']] ?? $library_labels['none']) . '</li>';
            if ('native' === $status['geoip2_library']) {
                echo '<li><strong>' . esc_html__('Mode:', 'frumbik-affiliate-hub') . '</strong> <span style="color: #00a32a;">' . esc_html__('Local database, native reader', 'frumbik-affiliate-hub') . '</span></li>';
            } else {
                echo '<li><strong>' . esc_html__('Mode:', 'frumbik-affiliate-hub') . '</strong> <span style="color: #dba617;">' . esc_html__('Local database, built-in PHP reader (no API calls, slightly slower)', 'frumbik-affiliate-hub') . '</span></li>';
            }
            echo '</ul>';
            
            if ($status['needs_update']) {
                echo '<p class="description" style="color: #d63638;">';
                echo '<span class="dashicons dashicons-warning"></span> ';
                echo esc_html__('Database is older than 2 weeks. Consider updating for better accuracy.', 'frumbik-affiliate-hub');
                echo '</p>';
            }
            echo '</div>';
        } else {
            echo '<div class="notice notice-warning inline">';
            echo '<p><span class="dashicons dashicons-warning"></span> <strong>' . esc_html__('MaxMind Database Not Available', 'frumbik-affiliate-hub') . '</strong></p>';
            echo '<p>' . esc_html($status['message']) . '</p>';
            
            echo '<p class="description" style="color: #0073aa;">';
            echo '<span class="dashicons dashicons-info"></span> ';
            echo esc_html__('Without a local database, lookups fall back to external geolocation APIs. Download the MaxMind database below for faster, private, local lookups.', 'frumbik-affiliate-hub');
            echo '</p>';
            echo '</div>';
        }
        
        echo '<button type="button" id="maxmind-download-btn" class="button">';
        echo esc_html__('Download/Update Database', 'frumbik-affiliate-hub');
        echo '</button>';
        echo '<div id="maxmind-download-status"></div>';
        
        echo '</div>';
        
        // Add inline JavaScript for download button
        $script = '
        jQuery(document).ready(function($) {
            $("#maxmind-download-btn").click(function() {
                var $button = $(this);
                var $status = $("#maxmind-download-status");
                
                $button.prop("disabled", true).text("' . esc_js(__('Downloading...', 'frumbik-affiliate-hub')) . '");
                $status.html("<div class=\"notice notice-info inline\"><p>' . esc_js(__('Downloading MaxMind database (~70MB)...', 'frumbik-affiliate-hub')) . '</p></div>");
                
                $.ajax({
                    url: ajaxurl,
                    type: "POST",
                    data: {
                        action: "frumbik_maxmind_download",
                        nonce: "' . esc_attr(wp_create_nonce('frumbik_admin_nonce')) . '"
                    },
                    timeout: 120000, // 2 minutes timeout for large file
                    success: function(response) {
                        if (response.success) {
                            $status.html("<div class=\"notice notice-success inline\"><p>" + response.data.message + "</p></div>");
                            // Refresh page to show updated status
                            setTimeout(function() { location.reload(); }, 2000);
                        } else {
                            $status.html("<div class=\"notice notice-error inline\"><p>Error: " + (response.data || "Unknown error") + "</p></div>");
                        }
                    },
                    error: function() {
                        $status.html("<div class=\"notice notice-error inline\"><p>' . esc_js(__('AJAX request failed. Check server logs.', 'frumbik-affiliate-hub')) . '</p></div>");
                    },
                    complete: function() {
                        $button.prop("disabled", false).text("' . esc_js(__('Download/Update Database', 'frumbik-affiliate-hub')) . '");
                    }
                });
            });
        });';
        
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('frumbik-settings-inline', $script);
    }

    /**
     * AJAX handler for MaxMind database download
     */
    public function ajax_maxmind_download() {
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
                'message' => esc_html__('MaxMind database downloaded successfully!', 'frumbik-affiliate-hub')
            ));
        }
    }
    
    /**
     * Enqueue admin scripts and styles for Settings pages
     */
    public function enqueue_admin_scripts($hook) {
        // Only load on settings pages
        if (strpos($hook, 'settings_page_') === false && strpos($hook, 'options_') === false) {
            return;
        }

        // Register base script handle for inline scripts
        wp_register_script('frumbik-settings-inline', '', ['jquery'], FRUMBIK_VERSION, true);
        wp_enqueue_script('frumbik-settings-inline');

        // Add inline styles for settings info
        $css = '
        .affiliate-hub-settings-info {
            background: #f9f9f9;
            border: 1px solid #e5e5e5;
            padding: 20px;
            margin-top: 20px;
            border-radius: 3px;
        }
        .affiliate-hub-settings-info h2 {
            margin-top: 0;
        }';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
        wp_add_inline_style('wp-admin', $css);
    }
}



