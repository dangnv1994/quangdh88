<?php
namespace Frumbik\AffiliateHub\Modules;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\UserAgentParser;

/**
 * Enhanced Click Tracker with comprehensive analytics
 * 
 * Features:
 * - 24-hour unique visitor fingerprinting
 * - Session management
 * - Cache-first geolocation
 * - Browser/OS detection
 * - Performance monitoring
 * - Unified tracking across all entry points
 */
class EnhancedClickTracker {
    
    private static $instance = null;
    private $geo_module = null;
    private $user_agent_parser = null;
    
    /**
     * Singleton instance
     */
    public static function get_instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    private function __construct() {
        $this->init_dependencies();
    }
    
    /**
     * Initialize required modules
     */
    private function init_dependencies() {
        // Load GeoLocation module if available
        if (class_exists('\Frumbik\AffiliateHub\Modules\GeoLocation')) {
            try {
                // GeoLocation is not a singleton, create new instance
                $this->geo_module = new \Frumbik\AffiliateHub\Modules\GeoLocation();
                
                // Initialize if needed (GeoLocation implements ModuleInterface)
                if (method_exists($this->geo_module, 'is_enabled') && $this->geo_module->is_enabled()) {
                    if (method_exists($this->geo_module, 'init')) {
                        $this->geo_module->init();
                    }
                }
            } catch (\Throwable $e) {
                // Catch \Error (PHP fatal) and \Exception so GeoLocation failure
                // never prevents UserAgentParser from being initialized below.
                $this->geo_module = null;
            }
        }

        // Initialize User-Agent parser
        try {
            $this->user_agent_parser = new UserAgentParser();
        } catch (\Throwable $e) {
            $this->user_agent_parser = null;
        }
    }
    
    /**
     * Main tracking method - unified entry point
     * 
     * @param int $link_id Affiliate link ID
     * @param array $context Additional context data
     * @return array Tracking result with analytics data
     */
    public function track_click($link_id, $context = []) {
        $start_time = microtime(true);
        
        try {
            // Check if admin tracking is excluded
            $exclude_admin = \get_option( Constants::OPTION_EXCLUDE_ADMIN_TRACKING, '1' );
            if ($exclude_admin && \current_user_can('manage_options')) {
                return [
                    'success' => false,
                    'error' => 'Admin tracking excluded',
                    'processing_time_ms' => round((microtime(true) - $start_time) * 1000, 2)
                ];
            }

            // Check if scanner tracking is excluded (Link Scanner uses AffiliateHub-Scanner UA).
            if ( '1' === \get_option( Constants::OPTION_EXCLUDE_SCANNER_TRACKING, '1' ) ) {
                $scanner_ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? \sanitize_text_field( \wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
                if ( false !== strpos( $scanner_ua, 'AffiliateHub-Scanner' ) ) {
                    return [
                        'success'            => false,
                        'error'              => 'Scanner tracking excluded',
                        'processing_time_ms' => round( ( microtime( true ) - $start_time ) * 1000, 2 ),
                    ];
                }
            }

            // Generate session fingerprint for 24h uniqueness
            $fingerprint = $this->generate_session_fingerprint( $link_id );

            // Insert with is_unique_24h = true initially, then verify post-insert
            $click_data = $this->collect_click_data( $link_id, $fingerprint, true, $context );
            $click_id = $this->store_click_record( $click_data );

            // Post-insert uniqueness verification (eliminates TOCTOU race condition)
            $is_unique_24h = true;
            if ( $click_id ) {
                global $wpdb;
                $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Real-time uniqueness check; table name from $wpdb->prefix + constant
                $count = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*) FROM %i WHERE session_fingerprint = %s AND clicked_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)",
                    $table_clicks, $fingerprint
                ) );
                if ( $count > 1 ) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Correcting uniqueness flag
                    $wpdb->update(
                        $table_clicks,
                        array( 'is_unique_24h' => 0 ),
                        array( 'id' => $click_id ),
                        array( '%d' ),
                        array( '%d' )
                    );
                    $is_unique_24h = false;
                }
            }
            
            // Update meta fields if click was successfully stored
            if ($click_id) {
                // Bot clicks are stored (flagged) but must not inflate the
                // per-link click counter meta shown in the admin list.
                if ( ( $click_data['device_type'] ?? '' ) !== 'Bot' ) {
                    $this->update_link_meta_fields($link_id);
                }

                // A/B variant served for this click (DestinationResolver).
                // Written ONLY here, right after the insert — click_meta has
                // no unique index, so single-writer discipline is what keeps
                // it one row per click (enrich_or_track only UPDATEs).
                if ( ! empty( $context['ab_variant'] ) ) {
                    global $wpdb;
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- First-party click meta write; table from $wpdb->prefix + constant.
                    $wpdb->insert(
                        $wpdb->prefix . Constants::TABLE_CLICK_META,
                        array(
                            'click_id'   => $click_id,
                            'meta_key'   => 'ab_variant',
                            'meta_value' => substr( \sanitize_text_field( (string) $context['ab_variant'] ), 0, 10 ),
                        ),
                        array( '%d', '%s', '%s' )
                    );
                }

                // Invalidate ClickCountCache to ensure fresh data
                if (class_exists('\Frumbik\AffiliateHub\Core\ClickCountCache')) {
                    $cache = new \Frumbik\AffiliateHub\Core\ClickCountCache();
                    $cache->invalidate_link_cache($link_id);
                }
            }
            
            // Schedule background bot IP verification (deduplicated, capped;
            // verifies claimed crawlers and unmasks bots with browser UAs).
            if ( $click_id && class_exists( '\Frumbik\AffiliateHub\Modules\BotVerifier' ) ) {
                BotVerifier::schedule(
                    $click_data['ip_address'] ?? '',
                    ( $click_data['device_type'] ?? '' ) === 'Bot'
                );
            }

            // GA4 hybrid split: clicks that never pass through a page of the
            // site (direct/e-mail/social entries hitting /go/ straight) are
            // invisible to client-side gtag — send them server-side via the
            // Measurement Protocol. On-site clicks (traffic_source=internal)
            // stay on the client-side tor to avoid double counting (GA4 does
            // not deduplicate custom events). Runs only for the server-side
            // redirect sources — never for the JS beacon path.
            if ( $click_id
                && ( $click_data['device_type'] ?? '' ) !== 'Bot'
                && ( $click_data['traffic_source'] ?? '' ) !== 'internal'
                && in_array( $context['source'] ?? '', array( 'fast_redirect_immediate', 'AffiliateLink' ), true )
                && class_exists( '\Frumbik\AffiliateHub\Modules\GoogleAnalytics\MeasurementProtocol' )
                && \Frumbik\AffiliateHub\Modules\GoogleAnalytics\MeasurementProtocol::is_enabled() ) {
                try {
                    \Frumbik\AffiliateHub\Modules\GoogleAnalytics\MeasurementProtocol::send_click_event(
                        $click_data,
                        \Frumbik\AffiliateHub\Modules\GoogleAnalytics\MeasurementProtocol::capture_context()
                    );
                } catch ( \Throwable $e ) {
                    // Analytics must never break the redirect path.
                }
            }

            // Calculate processing time
            $processing_time = round((microtime(true) - $start_time) * 1000, 2);

            // Update processing time in database
            if ($click_id) {
                $this->update_processing_time($click_id, $processing_time);
            }
            
            return [
                'success' => true,
                'click_id' => $click_id,
                'is_unique_24h' => $is_unique_24h,
                'processing_time_ms' => $processing_time,
                'session_fingerprint' => $fingerprint,
                'geo_data' => $click_data['geo_data'] ?? null
            ];
            
        } catch (\Throwable $e) {

            return [
                'success' => false,
                'error' => $e->getMessage(),
                'processing_time_ms' => round((microtime(true) - $start_time) * 1000, 2)
            ];
        }
    }
    
    /**
     * Enrich the click row created moments ago by the server-side redirect,
     * or fall back to a regular insert when no such row exists.
     *
     * A real user click produces TWO requests: the navigation through /go/
     * (tracked server-side by FastRedirect) and the async JS beacon. Instead
     * of inserting a duplicate row, the JS path UPDATEs the fresh redirect row
     * with data only the browser knows: Client Hints (real browser version,
     * Windows 11), the exact source page URL and its UTM parameters.
     *
     * @param int   $link_id Affiliate link ID.
     * @param array $context Context from the AJAX request (client_hints,
     *                       referer = validated page URL, utm_*).
     * @return array Result compatible with track_click().
     */
    public function enrich_or_track( $link_id, $context = [] ) {
        try {
            $fingerprint = $this->generate_session_fingerprint( $link_id );

            global $wpdb;
            $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Real-time lookup of the just-inserted redirect click.
            $row = $wpdb->get_row( $wpdb->prepare(
                "SELECT id, referer, traffic_source, utm_source, utm_medium, utm_campaign
                 FROM %i
                 WHERE session_fingerprint = %s
                   AND clicked_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)
                 ORDER BY id DESC LIMIT 1",
                $table_clicks,
                $fingerprint
            ) );

            if ( ! $row ) {
                // No server-side row (e.g. fast redirect disabled, or the
                // navigation never happened) — record the click normally.
                return $this->track_click( $link_id, $context );
            }

            $updates = array();

            // Client Hints beat the frozen UA string.
            $hinted = $this->apply_client_hints( array(), $context['client_hints'] ?? array() );
            if ( ! empty( $hinted['browser'] ) ) {
                $updates['browser'] = $hinted['browser'];
            }
            if ( ! empty( $hinted['browser_version'] ) ) {
                $updates['browser_version'] = $hinted['browser_version'];
            }
            if ( ! empty( $hinted['os'] ) ) {
                $updates['os'] = $hinted['os'];
            }

            // Exact source page URL (validated same-host by the caller) is more
            // reliable than the redirect request's Referer header, which the
            // browser may truncate to the origin (Referrer-Policy).
            $page_url = (string) ( $context['referer'] ?? '' );
            if ( '' !== $page_url && $page_url !== $row->referer ) {
                $updates['referer'] = $page_url;

                // The redirect row may have guessed 'direct' (no Referer sent);
                // with the real page URL the classification can be corrected.
                if ( in_array( $row->traffic_source, array( 'direct', 'mobile_direct', 'social_mobile_webview', '' ), true ) ) {
                    $utm_source = '' !== (string) ( $context['utm_source'] ?? '' )
                        ? (string) $context['utm_source']
                        : (string) $row->utm_source;
                    $updates['traffic_source'] = $this->detect_traffic_source( $page_url, $utm_source );
                }
            }

            // UTM parameters live in the source page URL — the redirect request
            // only sees them when they were appended to the /go/ link itself.
            foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign' ) as $utm_key ) {
                $value = (string) ( $context[ $utm_key ] ?? '' );
                if ( '' !== $value && '' === (string) $row->{$utm_key} ) {
                    $updates[ $utm_key ] = substr( $value, 0, 100 );
                }
            }

            if ( ! empty( $updates ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Enriching the just-inserted click row.
                $wpdb->update( $table_clicks, $updates, array( 'id' => (int) $row->id ) );
            }

            return array(
                'success'  => true,
                'enriched' => true,
                'click_id' => (int) $row->id,
            );
        } catch ( \Throwable $e ) {
            return array(
                'success' => false,
                'error'   => $e->getMessage(),
            );
        }
    }

    /**
     * Generate unique session fingerprint for 24h tracking
     *
     * @param int $link_id
     * @return string SHA256 hash
     */
    private function generate_session_fingerprint($link_id) {
        $ip_address = $this->get_client_ip();
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $date = gmdate('Y-m-d'); // 24h window (UTC)
        
        $fingerprint_data = $ip_address . '|' . $user_agent . '|' . $link_id . '|' . $date;
        
        return hash('sha256', $fingerprint_data);
    }
    
    /**
     * Collect comprehensive click data
     * 
     * @param int $link_id
     * @param string $fingerprint
     * @param bool $is_unique_24h
     * @param array $context
     * @return array
     */
    private function collect_click_data($link_id, $fingerprint, $is_unique_24h, $context) {
        // Use context data when available, fallback to $_SERVER
        $ip_address = $context['ip_address'] ?? $this->get_client_ip();
        $user_agent = $context['user_agent'] ?? (isset($_SERVER['HTTP_USER_AGENT']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '');
        $referer = $context['referer'] ?? (isset($_SERVER['HTTP_REFERER']) ? \sanitize_text_field(\wp_unslash($_SERVER['HTTP_REFERER'])) : '');
        
        // Parse User-Agent for browser/OS info
        $ua_data = [];
        if ($this->user_agent_parser) {
            try {
                $ua_data = $this->user_agent_parser->parse($user_agent);
            } catch (\Throwable $e) {
                $ua_data = [
                    'browser' => 'Unknown',
                    'browser_version' => '',
                    'os' => 'Unknown',
                    'os_version' => '',
                    'device_type' => 'Desktop',
                    'is_bot' => false,
                    'bot_name' => ''
                ];
            }
        } else {
            $ua_data = [
                'browser' => 'Unknown',
                'browser_version' => '',
                'os' => 'Unknown',
                'os_version' => '',
                'device_type' => 'Desktop',
                'is_bot' => false,
                'bot_name' => ''
            ];
        }

        $is_bot = ! empty( $ua_data['is_bot'] );

        // Fallback: simple browser/OS detection if UserAgentParser fails or
        // returns Unknown. Never for bots — it would overwrite the bot name
        // with "Chrome" (Googlebot smartphone UA contains Chrome/Android tokens).
        if ( ! $is_bot ) {
            if (empty($ua_data['browser']) || $ua_data['browser'] === 'Unknown') {
                $ua_data['browser'] = $this->simple_browser_detect($user_agent);
            }
            if (empty($ua_data['os']) || $ua_data['os'] === 'Unknown') {
                $ua_data['os'] = $this->simple_os_detect($user_agent);
            }

            // Client Hints (Chromium only) beat the frozen UA string: real
            // brand, real major version, real platform — incl. Windows 11.
            $ua_data = $this->apply_client_hints( $ua_data, $context['client_hints'] ?? array() );
        }

        // Get geolocation data (cache-first approach). When the caller signals
        // that the HTTP response was already flushed (FastRedirect after
        // fastcgi_finish_request), a synchronous API lookup is allowed — the
        // visitor is already gone, so the extra 1-3 s cost nothing.
        $geo_context = ! empty( $context['response_flushed'] ) ? 'background' : 'enhanced_tracking';
        $geo_data = $this->get_geo_data($ip_address, $geo_context);
        $geo_info = $geo_data['data'] ? json_decode($geo_data['data'], true) : [];
        
        // UTM parameters — callers must pass these in $context.
        $utm_source   = $context['utm_source'] ?? '';
        $utm_medium   = $context['utm_medium'] ?? '';
        $utm_campaign = $context['utm_campaign'] ?? '';

        // Traffic source detection with enhanced logic for missing referrers.
        // Bots get their own bucket instead of polluting "direct".
        $traffic_source = $is_bot
            ? 'bot'
            : $this->detect_traffic_source($referer, $utm_source, $user_agent);

        $click_data = [
            'link_id' => (int) $link_id,
            'ip_address' => $ip_address,
            'user_agent' => $user_agent,
            'referer' => $referer,
            'country' => $geo_info['country'] ?? '',
            'country_code' => $geo_info['country_code'] ?? '',
            'city' => $geo_info['city'] ?? '',
            'latitude' => !empty($geo_info['latitude']) ? (float) $geo_info['latitude'] : null,
            'longitude' => !empty($geo_info['longitude']) ? (float) $geo_info['longitude'] : null,
            'timezone' => $geo_info['timezone'] ?? '',
            'browser' => $ua_data['browser'] ?? '',
            'browser_version' => $ua_data['browser_version'] ?? '',
            'os' => $ua_data['os'] ?? '',
            'os_version' => $ua_data['os_version'] ?? '',
            'device_type' => $ua_data['device_type'] ?? 'Desktop',
            'device_brand' => '', // Could be enhanced in future
            'traffic_source' => $traffic_source,
            'utm_source' => $utm_source,
            'utm_medium' => $utm_medium,
            'utm_campaign' => $utm_campaign,
            'is_unique' => $is_unique_24h ? 1 : 0, // Legacy column
            'session_fingerprint' => $fingerprint,
            'is_unique_24h' => $is_unique_24h ? 1 : 0,
            'geo_provider' => $geo_data['provider'] ?? '',
            'geo_cached' => $geo_data['cached'] ? 1 : 0,
            'processing_time_ms' => 0, // Will be updated later
            'clicked_at' => current_time('mysql')
        ];

        // The is_bot/bot_name columns exist once the 2.6.0 migration marker is
        // set (the marker is written AFTER create_tables, so — unlike the
        // frumbik_db_version stamp — it guarantees the columns are present;
        // an insert with an unknown column would be rejected as a whole).
        if ( get_option( 'frumbik_migration_260_done' ) ) {
            $click_data['is_bot']   = $is_bot ? 1 : 0;
            $click_data['bot_name'] = substr( (string) ( $ua_data['bot_name'] ?? '' ), 0, 50 );
        }

        return $click_data;
    }

    /**
     * Merge User-Agent Client Hints into parsed UA data.
     *
     * Only Chromium browsers send Sec-CH-UA headers; when present they are
     * more truthful than the frozen UA string: real brand (Opera/Brave/Edge),
     * real major version, and — with the high-entropy platform version —
     * Windows 11 vs Windows 10.
     *
     * @param array $ua_data Parsed UA data (browser, os, device_type, ...).
     * @param array $hints   {ua, mobile, platform, platform_version} raw header values.
     * @return array Updated UA data.
     */
    private function apply_client_hints( $ua_data, $hints ) {
        if ( empty( $hints ) || ! is_array( $hints ) ) {
            return $ua_data;
        }

        // Sec-CH-UA: `"Google Chrome";v="150", "Chromium";v="150", "Not?A_Brand";v="99"`
        if ( ! empty( $hints['ua'] ) && preg_match_all( '/"([^"]+)";v="([0-9.]+)"/', $hints['ua'], $m, PREG_SET_ORDER ) ) {
            $brand = '';
            $version = '';
            $chromium_version = '';
            foreach ( $m as $entry ) {
                $name = trim( $entry[1] );
                // Skip GREASE tokens ("Not?A_Brand" with randomized punctuation).
                if ( preg_match( '/not.?a.?brand/i', $name ) ) {
                    continue;
                }
                if ( 'Chromium' === $name ) {
                    $chromium_version = $entry[2];
                    continue;
                }
                $brand   = $name;
                $version = $entry[2];
            }
            if ( '' === $brand && '' !== $chromium_version ) {
                $brand   = 'Chromium';
                $version = $chromium_version;
            }
            if ( '' !== $brand ) {
                // Normalize common brand names to the parser's vocabulary.
                $map = array(
                    'Google Chrome'  => 'Chrome',
                    'Microsoft Edge' => 'Edge',
                    'Opera'          => 'Opera',
                    'Brave'          => 'Brave',
                    'Samsung Internet' => 'Samsung Internet',
                );
                $ua_data['browser'] = $map[ $brand ] ?? $brand;
                if ( '' !== $version ) {
                    $ua_data['browser_version'] = $version;
                }
            }
        }

        // Sec-CH-UA-Platform: "Windows" / "Android" / "macOS" / ...
        $platform = $hints['platform'] ?? '';
        if ( '' !== $platform ) {
            $platform_version = $hints['platform_version'] ?? '';
            if ( 'Windows' === $platform ) {
                if ( '' !== $platform_version ) {
                    // Windows platform version >= 13 means Windows 11
                    // (the value comes from UniversalApiContract, not the marketing name).
                    $ua_data['os'] = version_compare( $platform_version, '13.0.0', '>=' ) ? 'Windows 11' : 'Windows 10';
                }
                // Without the high-entropy hint keep the honest "Windows 10/11" label.
            } else {
                $os_map = array(
                    'macOS'     => 'macOS',
                    'Android'   => 'Android',
                    'Linux'     => 'Linux',
                    'Chrome OS' => 'Chrome OS',
                    'iOS'       => 'iOS',
                );
                if ( isset( $os_map[ $platform ] ) ) {
                    $ua_data['os'] = $os_map[ $platform ];
                }
            }
        }

        // Sec-CH-UA-Mobile: "?1" = mobile device.
        if ( ( $hints['mobile'] ?? '' ) === '?1' && ( $ua_data['device_type'] ?? '' ) === 'Desktop' ) {
            $ua_data['device_type'] = 'Mobile';
        }

        return $ua_data;
    }
    
    /**
     * Detect traffic source from referrer, UTM, and User-Agent
     * 
     * @param string $referer
     * @param string $utm_source  
     * @param string $user_agent
     * @return string
     */
    private function detect_traffic_source($referer, $utm_source, $user_agent = '') {
        // UTM source takes priority
        if (!empty($utm_source)) {
            return 'utm_' . sanitize_key($utm_source);
        }
        
        // Enhanced detection for missing referrers using User-Agent
        if (empty($referer)) {
            // Check User-Agent for mobile app indicators (Reddit, Facebook, etc.)
            if (!empty($user_agent)) {
                $user_agent_lower = strtolower($user_agent);
                
                // Reddit mobile app indicators
                if (strpos($user_agent_lower, 'reddit') !== false ||
                    strpos($user_agent_lower, 'alien') !== false) {
                    return 'social_reddit_app';
                }
                
                // Facebook mobile app indicators  
                if (strpos($user_agent_lower, 'fban') !== false || 
                    strpos($user_agent_lower, 'fbav') !== false ||
                    strpos($user_agent_lower, 'facebook') !== false) {
                    return 'social_facebook_app';
                }
                
                // Twitter mobile app indicators
                if (strpos($user_agent_lower, 'twitter') !== false ||
                    strpos($user_agent_lower, 'twitterandroid') !== false) {
                    return 'social_twitter_app';
                }
                
                // Instagram mobile app indicators
                if (strpos($user_agent_lower, 'instagram') !== false) {
                    return 'social_instagram_app';
                }
                
                // LinkedIn mobile app indicators
                if (strpos($user_agent_lower, 'linkedin') !== false) {
                    return 'social_linkedin_app';
                }
                
                // Check for mobile browsers accessing from likely social context
                $is_mobile = (strpos($user_agent_lower, 'mobile') !== false || 
                             strpos($user_agent_lower, 'android') !== false ||
                             strpos($user_agent_lower, 'iphone') !== false ||
                             strpos($user_agent_lower, 'ipad') !== false);
                
                if ($is_mobile) {
                    // Check for browser patterns that suggest social media webview
                    if (strpos($user_agent_lower, 'crios') !== false ||      // Chrome iOS
                        strpos($user_agent_lower, 'fxios') !== false ||      // Firefox iOS  
                        strpos($user_agent_lower, 'webkit') !== false) {     // Safari/WebKit
                        return 'social_mobile_webview';
                    }
                    return 'mobile_direct';
                }
            }
            
            return 'direct';
        }
        
        // Parse referrer domain
        $referer_host = wp_parse_url($referer, PHP_URL_HOST);
        $site_host = wp_parse_url(home_url(), PHP_URL_HOST);
        
        // Internal referrer
        if ($referer_host === $site_host) {
            return 'internal';
        }
        
        // Common search engines
        $search_engines = [
            'google' => 'google',
            'bing' => 'bing',
            'yahoo' => 'yahoo',
            'duckduckgo' => 'duckduckgo',
            'baidu' => 'baidu'
        ];
        
        foreach ($search_engines as $engine => $name) {
            if (strpos($referer_host, $engine) !== false) {
                return 'search_' . $name;
            }
        }
        
        // Social media - dodano reddit do listy
        $social_networks = [
            'facebook' => 'facebook',
            'twitter' => 'twitter',
            'reddit' => 'reddit',
            'linkedin' => 'linkedin',
            'instagram' => 'instagram',
            'youtube' => 'youtube',
            'tiktok' => 'tiktok'
        ];
        
        foreach ($social_networks as $network => $name) {
            if (strpos($referer_host, $network) !== false) {
                return 'social_' . $name;
            }
        }
        
        // Generic external referrer
        return 'referral';
    }
    
    /**
     * Store click record in database
     * 
     * @param array $click_data
     * @return int|false Click ID or false on failure
     */
    private function store_click_record($click_data) {
        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Direct insert to custom click tracking table.
        $result = $wpdb->insert($table_clicks, $click_data);

        if ($result !== false) {
            return $wpdb->insert_id;
        }

        return false;
    }
    
    /**
     * Update processing time for click record
     * 
     * @param int $click_id
     * @param float $processing_time_ms
     */
    private function update_processing_time($click_id, $processing_time_ms) {
        global $wpdb;
        
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct update to custom click tracking table.
        $wpdb->update(
            $table_clicks,
            ['processing_time_ms' => $processing_time_ms],
            ['id' => $click_id],
            ['%f'],
            ['%d']
        );
    }
    
    /**
     * Get geolocation data with cache-first approach
     *
     * @param string $ip_address
     * @param string $geo_context Lookup context passed to GeoLocation. Use
     *                            'background' only when the HTTP response has
     *                            already been flushed to the client (allows a
     *                            synchronous API lookup at zero UX cost).
     * @return array
     */
    private function get_geo_data($ip_address, $geo_context = 'enhanced_tracking') {
        if (!$this->geo_module) {
            return [
                'data' => null,
                'provider' => null,
                'cached' => false
            ];
        }

        try {
            // Use the correct method name from GeoLocation module
            $geo_result = $this->geo_module->get_location_data($ip_address, $geo_context);

            $provider = $geo_result['provider'] ?? '';

            // Never persist the static fallback location (e.g. Poland/Warsaw)
            // as if it were real visitor data. Store empty values and mark the
            // row as 'pending' — the background enrichment cron fills it in
            // later. Private/dev IPs ('local_fallback') keep the configured
            // fallback on purpose.
            if ( in_array( $provider, array( 'fallback', 'static' ), true ) ) {
                return [
                    'data' => wp_json_encode([
                        'country' => '',
                        'country_code' => '',
                        'city' => '',
                        'latitude' => null,
                        'longitude' => null,
                        'timezone' => '',
                    ]),
                    'provider' => 'pending',
                    'cached' => false,
                ];
            }

            // GeoLocation returns data directly, not nested in 'data' key
            $geo_data = [
                'country' => $geo_result['country'] ?? '',
                'country_code' => $geo_result['country_code'] ?? '',
                'city' => $geo_result['city'] ?? '',
                'latitude' => $geo_result['latitude'] ?? null,
                'longitude' => $geo_result['longitude'] ?? null,
                'timezone' => $geo_result['timezone'] ?? ''
            ];

            return [
                'data' => wp_json_encode($geo_data),
                'provider' => $provider ?: null,
                'cached' => $geo_result['cached'] ?? false
            ];

        } catch (\Throwable $e) {

            return [
                'data' => null,
                'provider' => 'error',
                'cached' => false
            ];
        }
    }
    
    /**
     * Get client IP address with trusted-proxy support.
     *
     * Delegates to the shared Core\IpHelper so every tracking path resolves
     * the same IP (consistent 24h fingerprints, no header spoofing).
     *
     * @return string
     */
    private function get_client_ip() {
        return \Frumbik\AffiliateHub\Core\IpHelper::get_client_ip();
    }
    
    /**
     * Get analytics summary
     * 
     * @param array $filters
     * @return array
     */
    public function get_analytics_summary($filters = []) {
        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // Build WHERE clause from filters - always include at least one prepared value
        // to ensure $wpdb->prepare() is always invoked
        $where_conditions = ['1=%d'];
        $where_values = [1];

        if (!empty($filters['link_id'])) {
            $where_conditions[] = 'link_id = %d';
            $where_values[] = $filters['link_id'];
        }

        if (!empty($filters['date_from'])) {
            $where_conditions[] = 'clicked_at >= %s';
            $where_values[] = $filters['date_from'];
        }

        if (!empty($filters['date_to'])) {
            $where_conditions[] = 'clicked_at <= %s';
            $where_values[] = $filters['date_to'];
        }

        if (!empty($filters['unique_only'])) {
            $where_conditions[] = 'is_unique_24h = 1';
        }

        if ( empty( $filters['include_bots'] ) && get_option( 'frumbik_migration_260_done' ) ) {
            $where_conditions[] = 'is_bot = 0';
        }

        $where_sql = implode( ' AND ', $where_conditions );

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- WHERE built from safe placeholders; placeholders dynamically generated.
        $sql = $wpdb->prepare(
            "SELECT
                    COUNT(*) as total_clicks,
                    COUNT(CASE WHEN is_unique_24h = 1 THEN 1 END) as unique_clicks,
                    COUNT(DISTINCT session_fingerprint) as unique_sessions,
                    AVG(processing_time_ms) as avg_processing_time,
                    COUNT(CASE WHEN geo_cached = 1 THEN 1 END) as geo_cache_hits,
                    COUNT(CASE WHEN geo_provider IS NOT NULL THEN 1 END) as geo_success_rate
                FROM %i
                WHERE " . $where_sql,
            array_merge([$table_clicks], $where_values)
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Real-time analytics summary from custom click table.
        return $wpdb->get_row($sql, ARRAY_A) ?: [];
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    }
    
    /**
     * Get click trends data with proper filtering
     * 
     * @param array $filters
     * @return array
     */
    public function get_click_trends($filters = []) {
        global $wpdb;

        try {
            $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

            // Build WHERE clause from filters - always include at least one prepared value
            // to ensure $wpdb->prepare() is always invoked
            $where_conditions = ['1=%d'];
            $where_values = [1];

            if (!empty($filters['link_id'])) {
                $where_conditions[] = 'link_id = %d';
                $where_values[] = intval($filters['link_id']);
            }

            if (!empty($filters['date_from'])) {
                $where_conditions[] = 'clicked_at >= %s';
                $where_values[] = sanitize_text_field($filters['date_from']);
            }

            if (!empty($filters['date_to'])) {
                $where_conditions[] = 'clicked_at <= %s';
                $where_values[] = sanitize_text_field($filters['date_to']);
            }

            if (!empty($filters['unique_only'])) {
                $where_conditions[] = 'is_unique_24h = 1';
            }

            if ( empty( $filters['include_bots'] ) && get_option( 'frumbik_migration_260_done' ) ) {
                $where_conditions[] = 'is_bot = 0';
            }

            // Fallback to days filter if no date range specified
            if (empty($filters['date_from']) && empty($filters['date_to'])) {
                $days = intval($filters['days'] ?? 30);
                $where_conditions[] = 'clicked_at >= DATE_SUB(NOW(), INTERVAL %d DAY)';
                $where_values[] = $days;
            }

            $where_sql = implode( ' AND ', $where_conditions );

            // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- WHERE built from safe placeholders; placeholders dynamically generated.
            $sql = $wpdb->prepare(
                "SELECT
                    DATE(clicked_at) as date,
                    COUNT(*) as total_clicks,
                    COUNT(CASE WHEN is_unique_24h = 1 THEN 1 END) as unique_clicks
                FROM %i
                WHERE " . $where_sql . "
                GROUP BY DATE(clicked_at)
                ORDER BY date ASC",
                array_merge([$table_clicks], $where_values)
            );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Real-time click trends from custom click table.
            $result = $wpdb->get_results($sql, ARRAY_A) ?: [];
            // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

            return $result;

        } catch (\Exception $e) {
            return [];
        } catch (\Error $e) {
            return [];
        }
    }
    
    /**
     * Simple browser detection fallback
     * 
     * @param string $user_agent
     * @return string
     */
    private function simple_browser_detect($user_agent) {
        if (empty($user_agent)) {
            return 'Unknown';
        }
        
        // Simple detection patterns
        if (strpos($user_agent, 'Edg/') !== false) {
            return 'Edge';
        } elseif (strpos($user_agent, 'Chrome/') !== false) {
            return 'Chrome';
        } elseif (strpos($user_agent, 'Firefox/') !== false) {
            return 'Firefox';
        } elseif (strpos($user_agent, 'Safari/') !== false && strpos($user_agent, 'Chrome') === false) {
            return 'Safari';
        } elseif (strpos($user_agent, 'Opera') !== false || strpos($user_agent, 'OPR/') !== false) {
            return 'Opera';
        } elseif (strpos($user_agent, 'MSIE') !== false || strpos($user_agent, 'Trident/') !== false) {
            return 'Internet Explorer';
        }
        
        return 'Unknown';
    }

    /**
     * Simple OS detection fallback
     *
     * @param string $user_agent
     * @return string
     */
    private function simple_os_detect($user_agent) {
        if (empty($user_agent)) {
            return 'Unknown';
        }

        if (strpos($user_agent, 'Windows') !== false) {
            return 'Windows';
        } elseif (strpos($user_agent, 'Android') !== false) {
            return 'Android';
        } elseif (strpos($user_agent, 'iPhone') !== false || strpos($user_agent, 'iPad') !== false) {
            return 'iOS';
        } elseif (strpos($user_agent, 'Mac OS X') !== false) {
            return 'macOS';
        } elseif (strpos($user_agent, 'Linux') !== false) {
            return 'Linux';
        }

        return 'Unknown';
    }

    /**
     * Update affiliate link meta fields (total clicks count and last clicked)
     * 
     * @param int $link_id
     */
    private function update_link_meta_fields($link_id) {
        try {
            // Get current click count from meta
            $current_count = (int) get_post_meta($link_id, Constants::META_CLICK_COUNT, true);
            
            // Increment click count
            $new_count = $current_count + 1;
            update_post_meta($link_id, Constants::META_CLICK_COUNT, $new_count);
            
            // Update last clicked timestamp
            update_post_meta($link_id, Constants::META_LAST_CLICKED, current_time('mysql'));
            
            
        } catch (\Exception $e) {
            // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Intentional error logging for failed meta update.
            error_log('Frumbik Affiliate Hub: Failed to update link meta: ' . $e->getMessage());
        }
    }
}

