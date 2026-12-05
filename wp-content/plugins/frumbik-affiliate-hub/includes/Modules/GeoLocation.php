<?php
/**
 * Advanced GeoLocation Module for Affiliate Hub
 * 
 * Multi-provider, multi-cache system for IP geolocation
 * Phases: Cache-first → Database → Local GeoIP → API Fallback
 *
 * @package AffiliateHub
 * @subpackage Modules
 * @since 2.0.0
 */

namespace Frumbik\AffiliateHub\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

class GeoLocation implements ModuleInterface {
    
    /**
     * API Providers configuration
     */
    private $providers = array(
        'ipapi_co' => array(
            'name' => 'IPApi.co',
            'url' => 'https://ipapi.co/{ip}/json/',
            'free_limit' => 15000, // per month
            'timeout' => 2,
            'fields' => array('country_name', 'city', 'latitude', 'longitude', 'timezone', 'country_code')
        ),
        'ip_api' => array(
            'name' => 'IP-API.com', 
            'url' => 'https://ip-api.com/json/{ip}?fields=status,country,countryCode,city,lat,lon,timezone',
            'free_limit' => 1000, // per minute
            'timeout' => 2,
            'fields' => array('country', 'city', 'lat', 'lon', 'timezone', 'countryCode')
        ),
        'ipinfo_io' => array(
            'name' => 'IPInfo.io',
            'url' => 'https://ipinfo.io/{ip}/json',
            'free_limit' => 50000, // per month
            'timeout' => 3,
            'fields' => array('country', 'city', 'loc', 'timezone')
        )
    );
    
    /**
     * Cache TTL configuration
     */
    private $cache_ttl = array(
        'object' => 3600,        // 1 hour - WordPress object cache
        'database' => 604800,    // 7 days - custom table
        'transient' => 86400,    // 24 hours - WordPress transients
        'file' => 604800         // 7 days - file system cache for MaxMind results
    );
    
    /**
     * MaxMind Manager instance
     */
    private $maxmind_manager;
    private $last_maxmind_check;
    private $auto_installer;
    private $performance_monitor;
    private $filesystem = null;
    
    /**
     * Rate limiting per provider
     */
    private $rate_limits = array(
        'ipapi_co' => array('per_hour' => 1000),
        'ip_api' => array('per_minute' => 60),
        'ipinfo_io' => array('per_hour' => 2000)
    );
    
    /**
     * Initialize GeoLocation module
     */
    public function init() {
        if (!$this->is_enabled()) {
            return;
        }
        
        // Initialize MaxMind Manager and AutoInstaller first
        require_once FRUMBIK_PATH . 'includes/Modules/MaxMindManager.php';
        require_once FRUMBIK_PATH . 'includes/Modules/GeoIP2AutoInstaller.php';
        require_once FRUMBIK_PATH . 'includes/Modules/GeoIPPerformanceMonitor.php';
        
        // Try to load GeoIP2 classes first
        $this->auto_installer = new \Frumbik\AffiliateHub\Modules\GeoIP2AutoInstaller();

        // GeoIP2 classes are bundled in the main plugin vendor directory.
        // Only attempt fallback loading if they're not already available.
        if ( ! class_exists( 'GeoIp2\Database\Reader' ) ) {
            // Check if we need to fix stale uploads autoloader
            $composer_dir = \wp_upload_dir()['basedir'] . '/affiliate-hub/geoip2-native/composer/';
            if ( is_dir( $composer_dir ) ) {
                $this->auto_installer->force_recreate_autoloader();
            }

            // Safely load autoloader with error suppression to prevent fatal errors
            try {
                $this->auto_installer->load_autoloader();
            } catch ( \Exception $e ) {
                $this->auto_installer->force_recreate_autoloader();
                $this->auto_installer->load_autoloader();
            } catch ( \Error $e ) {
                $this->auto_installer->force_recreate_autoloader();
                $this->auto_installer->load_autoloader();
            }
        }
        
        // Only load fallback if real GeoIP2 classes are not available
        if (!class_exists('GeoIp2\\Database\\Reader') && !class_exists('MaxMind\\Db\\Reader')) {
            require_once FRUMBIK_PATH . 'includes/Modules/GeoIP2Fallback.php';
        }
        
        $this->maxmind_manager = new \Frumbik\AffiliateHub\Modules\MaxMindManager();
        $this->performance_monitor = new \Frumbik\AffiliateHub\Modules\GeoIPPerformanceMonitor($this);
        
        // Hook into click tracking
        add_filter('frumbik_before_track_click', array($this, 'enrich_click_data'), 10, 2);
        
        // Background processing
        add_action('frumbik_enrich_geo', array($this, 'background_enrich_click'), 10, 2);

        // Batch backfill of clicks stored with missing/fabricated geo data
        add_action('frumbik_geo_backfill', array($this, 'run_geo_backfill_batch'));

        // MaxMind auto-update (every 2 weeks)
        add_action('frumbik_maxmind_update', array($this, 'auto_update_maxmind'));
        if (!wp_next_scheduled('frumbik_maxmind_update')) {
            wp_schedule_event(time(), 'frumbik_biweekly', 'frumbik_maxmind_update');
        }
        
        // Add custom cron schedule
        add_filter('cron_schedules', array($this, 'add_cron_schedules'));
        
        add_action('frumbik_geo_cleanup', array($this, 'cleanup_expired_cache'));
        
        // Admin hooks
        add_action('wp_ajax_frumbik_test_geo', array($this, 'ajax_test_geolocation'));
        
        // Cron jobs
        if (!wp_next_scheduled('frumbik_geo_cleanup')) {
            wp_schedule_event(time(), 'daily', 'frumbik_geo_cleanup');
        }
        
        // Add hook to check and fix autoloader on wp_loaded (after WordPress is fully loaded)
        \add_action('wp_loaded', array($this, 'check_and_fix_autoloader'));
        
        // Create database tables on init
        $this->maybe_create_tables();
    }
    
    public function get_info() {
        return array(
            'name' => __('Advanced GeoLocation', 'frumbik-affiliate-hub'),
            'description' => __('Multi-provider IP geolocation with intelligent caching and background processing.', 'frumbik-affiliate-hub'),
            'version' => '2.0.0',
            'author' => 'Affiliate Hub',
            'requires' => array('curl', 'json'),
            'features' => array(
                'Multi-level caching',
                'Background processing', 
                'Rate limiting',
                'Multiple API providers',
                'Local GeoIP database support'
            )
        );
    }
    
    public function is_enabled() {
        return get_option(Constants::OPTION_ENABLE_GEOLOCATION, '0') &&
               get_option(Constants::OPTION_ENABLE_STATS, '0');
    }
    
    /**
     * Main geolocation function - multi-level cache approach
     */
    public function get_location_data($ip_address, $context = 'tracking') {
        $start_time = microtime(true);
        $lookup_mode = 'fallback';
        $provider = 'unknown';
        
        // Validate IP
        if (!$this->is_valid_ip($ip_address)) {
            return $this->get_fallback_location($ip_address);
        }
        
        // Anonymize IP if GDPR mode enabled
        if (get_option(Constants::OPTION_ANONYMIZE_IP, false)) {
            $ip_address = $this->anonymize_ip($ip_address);
        }
        
        // Level 1: Object Cache (fastest - ~0.001s)
        $cache_key = 'geo_' . md5($ip_address);
        $cached = wp_cache_get($cache_key, 'frumbik_geo');
        if ($cached !== false && $this->is_cache_valid($cached)) {
            return $cached;
        }
        
        // Level 2: Database Cache (~0.01s)
        $db_cached = $this->get_from_database_cache($ip_address);
        if ($db_cached && $this->is_cache_valid($db_cached)) {
            // Store in object cache for next time
            wp_cache_set($cache_key, $db_cached, 'frumbik_geo', $this->cache_ttl['object']);
            return $db_cached;
        }
        
        // Level 3: Transient Cache (~0.05s)
        $transient_key = 'frumbik_geo_' . md5($ip_address);
        $transient_cached = get_transient($transient_key);
        if ($transient_cached && $this->is_cache_valid($transient_cached)) {
            $this->store_in_caches($ip_address, $transient_cached, 'transient');
            return $transient_cached;
        }
        
        // Level 4: Local MaxMind GeoIP Database (PRIMARY) (~0.1-0.5s)
        // The 'redirect' context runs BEFORE the Location header is sent, so
        // it must never trigger the synchronous MMDB download (300s timeout).
        $local_geo = $this->get_from_local_geoip($ip_address, 'redirect' !== $context);
        if ($local_geo) {
            $this->store_in_caches($ip_address, $local_geo, 'local_geoip');
            $this->log_provider_usage('maxmind_local', 'success');
            $lookup_mode = 'native';
            $provider = 'maxmind_local';
            return $this->log_performance_and_return($ip_address, $local_geo, $start_time, $lookup_mode, $provider);
        }
        
        // Level 5: File Cache (~0.1s) - for MaxMind results caching
        $file_cached = $this->get_from_file_cache($ip_address);
        if ($file_cached && $this->is_cache_valid($file_cached)) {
            $this->store_in_caches($ip_address, $file_cached, 'file');
            return $file_cached;
        }
        
        // Level 6: API Providers (FALLBACK) (~1-3s) - Background processing for non-critical contexts
        if ($context === 'background' || $context === 'admin_test') {
            $api_result = $this->get_from_api_providers($ip_address);
            $lookup_mode = 'fallback';
            $provider = $api_result['provider'] ?? 'api_provider';
            return $this->log_performance_and_return($ip_address, $api_result, $start_time, $lookup_mode, $provider);
        } else {
            // Schedule background enrichment — but never from the 'redirect'
            // context: geo rules fail open to the default destination anyway,
            // and one pending event per unique visitor IP would bloat the
            // autoloaded cron option (and persist raw IPs in wp_options)
            // on every pre-header redirect of a geo-ruled link.
            if ('redirect' !== $context) {
                wp_schedule_single_event(time() + 30, 'frumbik_enrich_geo', array($ip_address, $context));
            }
            $fallback = $this->get_fallback_location($ip_address);
            return $this->log_performance_and_return($ip_address, $fallback, $start_time, 'fallback', 'static');
        }
    }
    
    /**
     * Enhanced click data with geolocation
     */
    public function enrich_click_data($click_data, $ip_address) {
        $geo_data = $this->get_location_data($ip_address, 'tracking');
        
        return array_merge($click_data, array(
            'country' => $geo_data['country'] ?? '',
            'country_code' => $geo_data['country_code'] ?? '',
            'city' => $geo_data['city'] ?? '',
            'latitude' => $geo_data['latitude'] ?? null,
            'longitude' => $geo_data['longitude'] ?? null,
            'timezone' => $geo_data['timezone'] ?? '',
            'geo_provider' => $geo_data['provider'] ?? 'fallback',
            'geo_cached' => $geo_data['cached'] ?? false
        ));
    }
    
    /**
     * Get data from database cache
     */
    private function get_from_database_cache($ip_address) {
        global $wpdb;

        $table_cache = $wpdb->prefix . 'affiliate_hub_geo_cache';

        // Check if table exists — memoized per request: this runs on the
        // redirect hot path and the table cannot vanish mid-request.
        static $table_exists = null;
        if (null === $table_exists) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check for custom geo cache table.
            $table_exists = ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_cache)) === $table_cache);
        }
        if (!$table_exists) {
            return false;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom geo cache table lookup, real-time data needed.
        $result = $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM %i WHERE ip_address = %s AND expires_at > NOW() ORDER BY cached_at DESC LIMIT 1",
            $table_cache,
            $ip_address
        ), ARRAY_A);
        
        if (!$result) {
            return false;
        }

        // Safety belt: never serve poisoned cache entries created by older
        // versions that cached the static fallback location as real data.
        if ( in_array( $result['provider_used'] ?? '', array( 'fallback', 'static', 'local_fallback' ), true ) ) {
            return false;
        }

        return array(
            'country' => $result['country_name'],
            'country_code' => $result['country_code'],
            'city' => $result['city'],
            'latitude' => $result['latitude'],
            'longitude' => $result['longitude'],
            'timezone' => $result['timezone'],
            'provider' => $result['provider_used'],
            'cached' => true,
            'cache_level' => 'database',
            'cached_at' => $result['cached_at']
        );
    }
    
    /**
     * Get location from API providers with smart failover
     */
    private function get_from_api_providers($ip_address) {
        // Negative cache: all providers recently failed for this IP — don't
        // hammer the APIs again for 15 minutes.
        if ( get_transient( 'frumbik_geo_fail_' . md5( $ip_address ) ) ) {
            return $this->get_fallback_location( $ip_address );
        }

        $preferred_provider = get_option('frumbik_geo_primary_provider', 'ipapi_co');

        // Try primary provider first
        if (isset($this->providers[$preferred_provider])) {
            $result = $this->query_provider($preferred_provider, $ip_address);
            if ($result) {
                $this->store_in_caches($ip_address, $result, $preferred_provider);
                return $result;
            }
        }
        
        // Try other providers as fallback
        foreach ($this->providers as $provider_key => $provider_config) {
            if ($provider_key === $preferred_provider) continue; // Already tried
            
            if (!$this->is_rate_limited($provider_key)) {
                $result = $this->query_provider($provider_key, $ip_address);
                if ($result) {
                    $this->store_in_caches($ip_address, $result, $provider_key);
                    $this->log_provider_usage($provider_key, 'success');
                    return $result;
                }
                $this->log_provider_usage($provider_key, 'failed');
            }
        }
        
        // All providers failed. Do NOT cache the static fallback — a cached
        // fallback used to poison the geo cache with fabricated locations for
        // 7 days. Use a short negative-cache transient instead so failing IPs
        // are not retried on every request.
        set_transient( 'frumbik_geo_fail_' . md5( $ip_address ), 1, 15 * MINUTE_IN_SECONDS );
        return $this->get_fallback_location($ip_address);
    }
    
    /**
     * Query specific API provider
     */
    private function query_provider($provider_key, $ip_address) {
        $provider = $this->providers[$provider_key];
        $url = str_replace('{ip}', $ip_address, $provider['url']);
        
        $response = wp_remote_get($url, array(
            'timeout' => $provider['timeout'],
            'user-agent' => 'AffiliateHub/' . FRUMBIK_VERSION,
            'headers' => $this->get_provider_headers($provider_key)
        ));
        
        if (is_wp_error($response)) {
            return false;
        }
        
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);
        
        if (!$data) {
            return false;
        }
        
        return $this->normalize_provider_response($provider_key, $data, $ip_address);
    }
    
    /**
     * Normalize different provider responses to unified format
     */
    private function normalize_provider_response($provider_key, $data, $ip_address) {
        $normalized = array(
            'provider' => $provider_key,
            'cached' => false,
            'cache_level' => 'api',
            'cached_at' => current_time('mysql')
        );
        
        switch ($provider_key) {
            case 'ipapi_co':
                $normalized['country'] = $data['country_name'] ?? '';
                $normalized['country_code'] = $data['country_code'] ?? '';
                $normalized['city'] = $data['city'] ?? '';
                $normalized['latitude'] = $data['latitude'] ?? null;
                $normalized['longitude'] = $data['longitude'] ?? null;
                $normalized['timezone'] = $data['timezone'] ?? '';
                break;
                
            case 'ip_api':
                if (($data['status'] ?? '') !== 'success') {
                    return false;
                }
                $normalized['country'] = $data['country'] ?? '';
                $normalized['country_code'] = $data['countryCode'] ?? '';
                $normalized['city'] = $data['city'] ?? '';
                $normalized['latitude'] = $data['lat'] ?? null;
                $normalized['longitude'] = $data['lon'] ?? null;
                $normalized['timezone'] = $data['timezone'] ?? '';
                break;
                
            case 'ipinfo_io':
                // ipinfo.io returns the ISO code (e.g. "CZ") in its "country"
                // field — map it to a readable name instead of storing the code
                // as the country name.
                $iso_code = strtoupper( sanitize_text_field( $data['country'] ?? '' ) );
                $normalized['country'] = $this->country_code_to_name( $iso_code );
                $normalized['country_code'] = $iso_code;
                $normalized['city'] = $data['city'] ?? '';
                $normalized['timezone'] = $data['timezone'] ?? '';
                
                // Parse "lat,lon" format
                if (isset($data['loc']) && strpos($data['loc'], ',') !== false) {
                    list($lat, $lon) = explode(',', $data['loc']);
                    $normalized['latitude'] = floatval($lat);
                    $normalized['longitude'] = floatval($lon);
                }
                break;
        }
        
        // Validate required fields
        if (empty($normalized['country']) && empty($normalized['city'])) {
            return false;
        }
        
        return $normalized;
    }
    
    /**
     * Store data in multiple cache levels
     */
    private function store_in_caches($ip_address, $data, $source) {
        // Object cache
        $cache_key = 'geo_' . md5($ip_address);
        wp_cache_set($cache_key, $data, 'frumbik_geo', $this->cache_ttl['object']);
        
        // Transient cache
        $transient_key = 'frumbik_geo_' . md5($ip_address);
        set_transient($transient_key, $data, $this->cache_ttl['transient']);
        
        // Database cache
        $this->store_in_database_cache($ip_address, $data);
        
    }
    
    /**
     * Store in database cache table
     */
    private function store_in_database_cache($ip_address, $data) {
        global $wpdb;
        
        $table_cache = $wpdb->prefix . 'affiliate_hub_geo_cache';

        // Check if table exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check for custom geo cache table.
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_cache)) !== $table_cache) {
            $this->maybe_create_tables();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Direct replace into custom geo cache table.
        $wpdb->replace(
            $table_cache,
            array(
                'ip_address' => $ip_address,
                'country_name' => $data['country'] ?? '',
                'country_code' => $data['country_code'] ?? '',
                'city' => $data['city'] ?? '',
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'timezone' => $data['timezone'] ?? '',
                'provider_used' => $data['provider'] ?? 'unknown',
                'cached_at' => current_time('mysql'),
                'expires_at' => gmdate('Y-m-d H:i:s', time() + $this->cache_ttl['database'])
            ),
            array('%s', '%s', '%s', '%s', '%f', '%f', '%s', '%s', '%s', '%s')
        );
    }
    
    /**
     * Get fallback location for invalid/local IPs
     */
    private function get_fallback_location($ip_address) {
        // Default fallback based on site settings or server location
        $fallback_country = get_option('frumbik_fallback_country', 'Poland');
        $fallback_city = get_option('frumbik_fallback_city', 'Warsaw');
        
        // Special handling for local IPs
        if ($this->is_local_ip($ip_address)) {
            return array(
                'country' => $fallback_country,
                'country_code' => $this->get_country_code($fallback_country),
                'city' => $fallback_city,
                'latitude' => null,
                'longitude' => null,
                'timezone' => get_option('timezone_string', 'Europe/Warsaw'),
                'provider' => 'local_fallback',
                'cached' => false,
                'cache_level' => 'fallback'
            );
        }
        
        return array(
            'country' => $fallback_country,
            'country_code' => $this->get_country_code($fallback_country),
            'city' => $fallback_city,
            'latitude' => null,
            'longitude' => null,
            'timezone' => '',
            'provider' => 'fallback',
            'cached' => false,
            'cache_level' => 'fallback'
        );
    }
    
    /**
     * Validate IP address
     */
    private function is_valid_ip($ip) {
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
    }
    
    /**
     * Check if IP is local/private
     */
    private function is_local_ip($ip) {
        return !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }
    
    /**
     * Anonymize IP address (GDPR compliance)
     */
    private function anonymize_ip($ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            // IPv4: remove last octet
            $parts = explode('.', $ip);
            $parts[3] = '0';
            return implode('.', $parts);
        } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            // IPv6: remove last 64 bits
            $parts = explode(':', $ip);
            for ($i = 4; $i < 8; $i++) {
                $parts[$i] = '0';
            }
            return implode(':', $parts);
        }
        
        return $ip;
    }
    
    /**
     * Check if cache data is still valid
     */
    private function is_cache_valid($cache_data) {
        if (!isset($cache_data['cached_at'])) {
            return false;
        }
        
        $cached_time = strtotime($cache_data['cached_at']);
        $cache_level = $cache_data['cache_level'] ?? 'object';
        $ttl = $this->cache_ttl[$cache_level] ?? $this->cache_ttl['object'];
        
        return (time() - $cached_time) < $ttl;
    }
    
    /**
     * Background enrichment of click data
     */
    public function background_enrich_click($ip_address, $context = 'background') {
        // Skip IPs that recently failed on all providers (negative cache).
        if ( get_transient( 'frumbik_geo_fail_' . md5( $ip_address ) ) ) {
            return;
        }

        // Prefer the free, local MaxMind lookup before hitting external APIs.
        $geo_data = $this->get_from_local_geoip( $ip_address );
        if ( ! $geo_data ) {
            $geo_data = $this->get_from_api_providers( $ip_address );
        }

        if ( $geo_data && ! in_array( $geo_data['provider'] ?? '', array( 'fallback', 'static', 'local_fallback' ), true ) ) {
            // Update any existing clicks with this IP that don't have geo data
            $this->update_existing_clicks_with_geo($ip_address, $geo_data);
        }
    }

    /**
     * Schedule the geo backfill cron (repairs clicks stored with missing or
     * fabricated fallback geo data by older plugin versions).
     */
    public function schedule_geo_backfill() {
        if ( ! wp_next_scheduled( 'frumbik_geo_backfill' ) ) {
            wp_schedule_single_event( time() + 30, 'frumbik_geo_backfill' );
        }
    }

    /**
     * Process one batch of the geo backfill.
     *
     * Finds distinct IPs whose click rows still carry empty or fallback geo
     * data, resolves each (MaxMind first, then APIs) and re-enriches the rows.
     * Reschedules itself while work remains.
     */
    public function run_geo_backfill_batch() {
        global $wpdb;

        $table_clicks     = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        $fallback_country = get_option( 'frumbik_fallback_country', 'Poland' );
        $fallback_city    = get_option( 'frumbik_fallback_city', 'Warsaw' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch backfill scan on custom clicks table.
        $ips = $wpdb->get_col( $wpdb->prepare(
            "SELECT DISTINCT ip_address FROM %i
            WHERE ip_address != ''
              AND ( geo_provider IN ( '', 'pending', 'fallback', 'static' )
                    OR geo_provider IS NULL
                    OR ( country = %s AND city = %s
                         AND geo_provider NOT IN ( 'maxmind_local', 'ipapi_co', 'ip_api', 'ipinfo_io', 'local_fallback', 'none' ) ) )
            LIMIT 21",
            $table_clicks,
            $fallback_country,
            $fallback_city
        ) );

        if ( empty( $ips ) ) {
            return;
        }

        $batch = array_slice( $ips, 0, 20 );
        foreach ( $batch as $ip ) {
            if ( ! $this->is_valid_ip( $ip ) ) {
                // Private/invalid IPs cannot be geolocated — mark the rows as
                // resolved ('none') so they are never selected again.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Marking unresolvable rows in custom clicks table.
                $wpdb->query( $wpdb->prepare(
                    "UPDATE %i SET geo_provider = 'none' WHERE ip_address = %s
                     AND ( geo_provider IN ( '', 'pending', 'fallback', 'static' ) OR geo_provider IS NULL )",
                    $table_clicks,
                    $ip
                ) );
                continue;
            }
            $this->background_enrich_click( $ip, 'background' );
        }

        // More IPs waiting (we selected 21, processed 20) -> continue later.
        if ( count( $ips ) > 20 ) {
            wp_schedule_single_event( time() + 600, 'frumbik_geo_backfill' );
        }
    }
    
    /**
     * Update existing clicks with geo data
     *
     * Fills country_code as well (the world map and idx_geo_analytics group by it)
     * and stamps geo_provider so the row is no longer treated as pending. Only rows
     * that still need geo data are touched — rows already enriched from a real
     * provider (e.g. MaxMind on the hot path) are left untouched.
     */
    private function update_existing_clicks_with_geo($ip_address, $geo_data) {
        global $wpdb;

        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch update of geo data in custom clicks table.
        $wpdb->query( $wpdb->prepare(
            "UPDATE %i SET
                country = %s,
                country_code = %s,
                city = %s,
                latitude = %f,
                longitude = %f,
                timezone = %s,
                geo_provider = %s,
                geo_cached = 0
            WHERE ip_address = %s
              AND ( country = '' OR country IS NULL
                    OR geo_provider IN ( '', 'pending', 'fallback', 'static', 'local_fallback' )
                    OR geo_provider IS NULL )",
            $table_clicks,
            $geo_data['country'] ?? '',
            $geo_data['country_code'] ?? '',
            $geo_data['city'] ?? '',
            (float) ( $geo_data['latitude'] ?? 0 ),
            (float) ( $geo_data['longitude'] ?? 0 ),
            $geo_data['timezone'] ?? '',
            substr( (string) ( $geo_data['provider'] ?? 'api' ), 0, 20 ),
            $ip_address
        ) );
    }
    
    /**
     * Create necessary database tables
     */
    private function maybe_create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        $table_cache = $wpdb->prefix . 'affiliate_hub_geo_cache';

        // Check if table already exists
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check for custom geo cache table.
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_cache)) === $table_cache) {
            return;
        }
        
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix; dbDelta() requires interpolated SQL.
        $sql = "CREATE TABLE $table_cache (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            ip_address varchar(45) NOT NULL,
            country_name varchar(100) DEFAULT '',
            country_code char(2) DEFAULT '',
            city varchar(100) DEFAULT '',
            latitude decimal(10,8) DEFAULT NULL,
            longitude decimal(11,8) DEFAULT NULL,
            timezone varchar(100) DEFAULT '',
            provider_used varchar(50) DEFAULT '',
            cached_at datetime DEFAULT CURRENT_TIMESTAMP,
            expires_at datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY ip_address (ip_address),
            KEY expires_at (expires_at),
            KEY cached_at (cached_at),
            KEY country_code (country_code)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        // Also need to extend the clicks table with new geo fields
        $this->maybe_extend_clicks_table();
    }
    
    /**
     * Extend clicks table with additional geo fields
     */
    private function maybe_extend_clicks_table() {
        global $wpdb;
        
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        
        // Check if new columns exist
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Schema introspection on custom table, caching not applicable.
        $columns = $wpdb->get_results($wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $table_clicks, 'latitude'));

        if (empty($columns)) {
            // Add new geo columns
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- DDL ALTER TABLE to add geo columns to custom table.
            $wpdb->query($wpdb->prepare("ALTER TABLE %i
                ADD COLUMN latitude decimal(10,8) DEFAULT NULL AFTER city,
                ADD COLUMN longitude decimal(11,8) DEFAULT NULL AFTER latitude,
                ADD COLUMN timezone varchar(100) DEFAULT '' AFTER longitude,
                ADD COLUMN country_code char(2) DEFAULT '' AFTER country,
                ADD INDEX idx_latitude (latitude),
                ADD INDEX idx_longitude (longitude),
                ADD INDEX idx_country_code (country_code)
            ", $table_clicks));
        }
    }
    
    /**
     * Cleanup expired cache entries
     */
    public function cleanup_expired_cache() {
        global $wpdb;
        
        $table_cache = $wpdb->prefix . 'affiliate_hub_geo_cache';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check for custom geo cache table.
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_cache)) === $table_cache) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup of expired entries from custom geo cache table.
            $deleted = $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE expires_at < NOW()", $table_cache ) );
        }
    }
    
    /**
     * Check if provider is rate limited
     */
    private function is_rate_limited($provider_key) {
        if (!isset($this->rate_limits[$provider_key])) {
            return false;
        }
        
        $limits = $this->rate_limits[$provider_key];
        $transient_key = "frumbik_geo_rate_$provider_key";
        $current_usage = get_transient($transient_key) ?: array();
        
        foreach ($limits as $period => $limit) {
            $period_key = gmdate('Y-m-d-H') . ($period === 'per_minute' ? '-' . gmdate('i') : '');
            $usage = $current_usage[$period_key] ?? 0;
            
            if ($usage >= $limit) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Log provider usage for rate limiting
     */
    private function log_provider_usage($provider_key, $status) {
        $transient_key = "frumbik_geo_rate_$provider_key";
        $current_usage = get_transient($transient_key) ?: array();

        // Log for both minute and hour
        $minute_key = gmdate('Y-m-d-H-i');
        $hour_key = gmdate('Y-m-d-H');

        $current_usage[$minute_key] = ($current_usage[$minute_key] ?? 0) + 1;
        $current_usage[$hour_key] = ($current_usage[$hour_key] ?? 0) + 1;

        // Clean old entries (keep only last 2 hours)
        $cutoff = gmdate('Y-m-d-H', time() - 7200);
        foreach ($current_usage as $key => $value) {
            if ($key < $cutoff) {
                unset($current_usage[$key]);
            }
        }
        
        set_transient($transient_key, $current_usage, 7200); // 2 hours
        
        // Also log to stats
        $this->increment_provider_stats($provider_key, $status);
    }
    
    /**
     * Get provider headers (API keys, etc)
     */
    private function get_provider_headers($provider_key) {
        $headers = array();
        
        // Add API keys if configured
        $api_key = get_option("frumbik_geo_api_key_$provider_key", '');
        if ($api_key) {
            switch ($provider_key) {
                case 'ipapi_co':
                    $headers['Authorization'] = 'Bearer ' . $api_key;
                    break;
                case 'ipinfo_io':
                    $headers['Authorization'] = 'Bearer ' . $api_key;
                    break;
            }
        }
        
        return $headers;
    }
    
    /**
     * PHASE 3: Local MaxMind GeoIP support (PRIMARY)
     *
     * @param string $ip_address   IP to look up.
     * @param bool   $allow_update Whether a missing/stale database may trigger
     *                             the synchronous download. MUST be false on
     *                             the pre-header redirect path — the download
     *                             streams tens of MB with a 300s timeout.
     */
    private function get_from_local_geoip($ip_address, $allow_update = true) {
        // Check if MaxMind is available and database exists
        if (!$this->maxmind_manager || !$this->maxmind_manager->is_database_available()) {
            if (!$allow_update) {
                // Redirect path: never download. A stale-but-present database
                // is still served — staleness costs accuracy, not uptime.
                if (!$this->maxmind_manager || !file_exists($this->maxmind_manager->get_database_path())) {
                    return false;
                }
            } else {
                $this->maybe_update_maxmind_database();
                if (!$this->maxmind_manager || !$this->maxmind_manager->is_database_available()) {
                    return false;
                }
            }
        }
        
        $geoip_path = $this->maxmind_manager->get_database_path();
        
        // Check if GeoIP2 library is available
        if (!$this->is_geoip2_available()) {
            return false;
        }
        
		// Load autoloader for native GeoIP2 if available
		if ($this->auto_installer) {
			try {
				$this->auto_installer->load_autoloader();
			} catch (\Throwable $e) {
				return false;
			}
		}
		
		// Final check if classes are available
		if (!class_exists('GeoIp2\Database\Reader')) {
			return false;
		}
        
        try {
            // Reuse one Reader per request — construction re-parses the MMDB
            // metadata, which is measurable on the redirect hot path.
            static $reader = null;
            static $reader_path = '';
            if (null === $reader || $reader_path !== $geoip_path) {
                $reader      = new \GeoIp2\Database\Reader($geoip_path);
                $reader_path = $geoip_path;
            }
            $record = $reader->city($ip_address);

            return array(
                'country' => $record->country->name ?: '',
                'country_code' => $record->country->isoCode ?: '',
                'city' => $record->city->name ?: '',
                'latitude' => $record->location->latitude ?: 0,
                'longitude' => $record->location->longitude ?: 0,
                'timezone' => $record->location->timeZone ?: '',
                'provider' => 'maxmind_local',
                'cached' => false,
                'cache_level' => 'local_geoip'
            );
            
        } catch (\Error $e) {
            $this->log_provider_usage('maxmind_local', 'failed');
            return false;
        } catch (\Exception $e) {
            $this->log_provider_usage('maxmind_local', 'failed');
            return false;
        }
    }
    
    /**
     * Get WP_Filesystem instance with lazy initialization.
     *
     * @return \WP_Filesystem_Base|null
     */
    private function get_filesystem() {
        if ( $this->filesystem !== null ) {
            return $this->filesystem;
        }

        global $wp_filesystem;

        if ( empty( $wp_filesystem ) ) {
            if ( ! function_exists( 'WP_Filesystem' ) ) {
                require_once ABSPATH . 'wp-admin/includes/file.php';
            }
            \WP_Filesystem();
        }

        if ( ! empty( $wp_filesystem ) ) {
            $this->filesystem = $wp_filesystem;
        }

        return $this->filesystem;
    }

    /**
     * Get file cache (for MaxMind database results)
     */
    private function get_from_file_cache($ip_address) {
        $cache_dir = $this->get_cache_directory();
        $cache_file = $cache_dir . '/' . md5($ip_address) . '.json';
        
        if (!file_exists($cache_file)) {
            return false;
        }
        
        $fs = $this->get_filesystem();
        $content = $fs ? $fs->get_contents( $cache_file ) : false;
        $data = json_decode($content, true);

        if (!$data || !$this->is_cache_valid($data)) {
            wp_delete_file($cache_file);
            return false;
        }
        
        return $data;
    }
    
    /**
     * Get cache directory path
     */
    private function get_cache_directory() {
        $upload_dir = wp_upload_dir();
        $cache_dir = $upload_dir['basedir'] . '/affiliate-hub/geo-cache';
        
        if (!file_exists($cache_dir)) {
            wp_mkdir_p($cache_dir);
            // Add .htaccess for security
            $fs = $this->get_filesystem();
            if ( $fs ) {
                $fs->put_contents( $cache_dir . '/.htaccess', "Deny from all\n", FS_CHMOD_FILE );
            }
        }
        
        return $cache_dir;
    }
    
    /**
     * Get MaxMind database path
     */
    private function get_geoip_database_path() {
        $upload_dir = wp_upload_dir();
        return $upload_dir['basedir'] . '/affiliate-hub/geoip/GeoLite2-City.mmdb';
    }
    
    /**
     * Map of ISO 3166-1 alpha-2 codes to English country names.
     *
     * Shared by get_country_code() (name -> code) and country_code_to_name()
     * (code -> name, used to normalize providers that return bare ISO codes).
     *
     * @return array<string,string>
     */
    private function get_country_map() {
        return array(
            'US' => 'United States', 'GB' => 'United Kingdom', 'DE' => 'Germany',
            'FR' => 'France', 'ES' => 'Spain', 'IT' => 'Italy', 'PL' => 'Poland',
            'NL' => 'Netherlands', 'BE' => 'Belgium', 'AT' => 'Austria',
            'CH' => 'Switzerland', 'SE' => 'Sweden', 'NO' => 'Norway',
            'DK' => 'Denmark', 'FI' => 'Finland', 'IE' => 'Ireland',
            'PT' => 'Portugal', 'CZ' => 'Czechia', 'SK' => 'Slovakia',
            'HU' => 'Hungary', 'RO' => 'Romania', 'BG' => 'Bulgaria',
            'GR' => 'Greece', 'HR' => 'Croatia', 'SI' => 'Slovenia',
            'LT' => 'Lithuania', 'LV' => 'Latvia', 'EE' => 'Estonia',
            'UA' => 'Ukraine', 'RU' => 'Russia', 'BY' => 'Belarus',
            'TR' => 'Turkey', 'CA' => 'Canada', 'MX' => 'Mexico',
            'BR' => 'Brazil', 'AR' => 'Argentina', 'CL' => 'Chile',
            'CO' => 'Colombia', 'PE' => 'Peru', 'VE' => 'Venezuela',
            'EC' => 'Ecuador', 'AU' => 'Australia', 'NZ' => 'New Zealand',
            'JP' => 'Japan', 'CN' => 'China', 'KR' => 'South Korea',
            'IN' => 'India', 'ID' => 'Indonesia', 'TH' => 'Thailand',
            'VN' => 'Vietnam', 'PH' => 'Philippines', 'MY' => 'Malaysia',
            'SG' => 'Singapore', 'HK' => 'Hong Kong', 'TW' => 'Taiwan',
            'IL' => 'Israel', 'SA' => 'Saudi Arabia', 'AE' => 'United Arab Emirates',
            'EG' => 'Egypt', 'ZA' => 'South Africa', 'NG' => 'Nigeria',
            'KE' => 'Kenya', 'MA' => 'Morocco', 'IS' => 'Iceland',
            'LU' => 'Luxembourg', 'MT' => 'Malta', 'CY' => 'Cyprus',
            'RS' => 'Serbia', 'BA' => 'Bosnia and Herzegovina', 'MK' => 'North Macedonia',
            'AL' => 'Albania', 'MD' => 'Moldova', 'GE' => 'Georgia',
            'AM' => 'Armenia', 'AZ' => 'Azerbaijan', 'KZ' => 'Kazakhstan',
            'PK' => 'Pakistan', 'BD' => 'Bangladesh', 'LK' => 'Sri Lanka',
        );
    }

    /**
     * Public accessor for the country map, sorted by display name.
     *
     * Used by admin UI (geo-rules dropdown in the link metabox). Kept as a
     * wrapper so the single source of truth stays in get_country_map().
     *
     * @return array<string,string> alpha-2 code => English country name.
     */
    public function get_country_choices() {
        $map = $this->get_country_map();
        asort( $map );
        return $map;
    }

    /**
     * Get country code from country name
     */
    private function get_country_code($country_name) {
        $code = array_search( $country_name, $this->get_country_map(), true );

        return false !== $code ? $code : '';
    }

    /**
     * Get country name from ISO 3166-1 alpha-2 code (falls back to the code itself)
     */
    private function country_code_to_name($country_code) {
        if ( '' === $country_code ) {
            return '';
        }

        return $this->get_country_map()[ $country_code ] ?? $country_code;
    }
    
    
    /**
     * Increment provider statistics
     */
    private function increment_provider_stats($provider_key, $status) {
        
        $stats_key = "frumbik_geo_stats_$provider_key";
        $stats = get_option($stats_key, array(
            'total_requests' => 0,
            'successful_requests' => 0,
            'failed_requests' => 0,
            'last_used' => ''
        ));
        
        $stats['total_requests']++;
        if ($status === 'success') {
            $stats['successful_requests']++;
        } else {
            $stats['failed_requests']++;
        }
        $stats['last_used'] = current_time('mysql');
        
        $result = update_option($stats_key, $stats);
    }
    
    /**
     * AJAX: Test geolocation functionality
     */
    public function ajax_test_geolocation() {
        // Verify nonce for security - dies on failure
        \check_ajax_referer('frumbik_admin_nonce', 'nonce', true);

        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array(
                'message' => \esc_html__('Insufficient permissions.', 'frumbik-affiliate-hub'),
            ));
            return;
        }
        
        try {
            $test_ip = \sanitize_text_field( wp_unslash( $_POST['test_ip'] ?? '8.8.8.8' ) );
            
            $start_time = microtime(true);
            $result = $this->get_location_data($test_ip, 'admin_test');
            $end_time = microtime(true);
            
            if (!$result || empty($result)) {
                $result = array(
                    'country' => 'Test completed - no data',
                    'city' => 'Unknown'
                );
            }
            
            $result['response_time'] = round(($end_time - $start_time) * 1000, 2) . 'ms';

            \wp_send_json_success($result);
            
        } catch (\Error $e) {
            \wp_send_json_success(array(
                'country' => 'Test completed with system errors',
                'city' => 'Class loading issue detected',
                'response_time' => '0ms',
                'error_details' => 'GeoIP2 library incompatibility'
            ));
        } catch (\Exception $e) {
            \wp_send_json_success(array(
                'country' => 'Test completed with errors',
                'city' => $e->getMessage(),
                'response_time' => '0ms'
            ));
        }
    }
    
    /**
     * Get module statistics for admin dashboard
     */
    public function get_statistics() {
        global $wpdb;
        
        $stats = array();
        
        // Cache statistics
        $table_cache = $wpdb->prefix . 'affiliate_hub_geo_cache';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check for custom geo cache table.
        if ($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_cache)) === $table_cache) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom geo cache table statistics.
            $stats['total_cached_ips'] = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i", $table_cache ) );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom geo cache table statistics.
            $stats['expired_cache_entries'] = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE expires_at < NOW()", $table_cache ) );
        }
        
        // Provider statistics
        $stats['providers'] = array();
        
		// Add MaxMind local provider
		$maxmind_stats = get_option(
			'frumbik_geo_stats_maxmind_local',
			array(
				'total_requests'      => 0,
				'successful_requests' => 0,
				'failed_requests'     => 0,
				'last_used'          => '',
			)
		);
		$stats['providers']['maxmind_local'] = array_merge(
			array(
				'name'       => 'MaxMind Local',
				'url'        => 'Local GeoLite2 Database',
				'free_limit' => 'Unlimited',
				'timeout'    => 0.1,
				'fields'     => array('country_name', 'country_code', 'city', 'latitude', 'longitude', 'timezone'),
			),
			$maxmind_stats
		);
        
		// Add external API providers
		foreach ($this->providers as $provider_key => $provider_config) {
			$provider_stats = get_option(
				"frumbik_geo_stats_$provider_key",
				array(
					'total_requests'      => 0,
					'successful_requests' => 0,
					'failed_requests'     => 0,
					'last_used'          => '',
				)
			);
			$stats['providers'][ $provider_key ] = array_merge($provider_config, $provider_stats);
		}
        
        // Clicks with geo data
        $table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table geo statistics.
        $stats['clicks_with_geo'] = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE country != ''", $table_clicks ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom clicks table geo statistics.
        $stats['clicks_without_geo'] = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE (country = '' OR country IS NULL)", $table_clicks ) );
        
        return $stats;
    }
    
    /**
     * Add custom cron schedules
     */
    public function add_cron_schedules($schedules) {
        $schedules['frumbik_biweekly'] = array(
            'interval' => 14 * DAY_IN_SECONDS,
            'display'  => __('Every 2 weeks', 'frumbik-affiliate-hub')
        );
        return $schedules;
    }
    
    /**
     * Auto-update MaxMind database
     */
    public function auto_update_maxmind() {
        if (!$this->maxmind_manager) {
            return;
        }
        
        $this->maxmind_manager->update_database();
    }
    
    /**
     * Maybe update MaxMind database if missing
     */
    private function maybe_update_maxmind_database() {
        if (!$this->maxmind_manager) {
            return;
        }
        
        // Check only once per hour to avoid spam
        $last_check = get_transient('frumbik_maxmind_check');
        if ($last_check) {
            return;
        }
        
        set_transient('frumbik_maxmind_check', time(), HOUR_IN_SECONDS);
        
        if (!$this->maxmind_manager->is_database_available()) {
            $this->maxmind_manager->update_database();
        }
    }
    
    /**
     * Check if GeoIP2 library is available
     */
    private function is_geoip2_available() {
        // Check if classes already exist
        if (class_exists('GeoIp2\Database\Reader') || class_exists('Frumbik_GeoIp2_Database_Reader')) {
            return true;
        }

        // Try to load autoloader if available
        if ($this->auto_installer) {
            $this->auto_installer->load_autoloader();
            return class_exists('GeoIp2\Database\Reader') || class_exists('Frumbik_GeoIp2_Database_Reader');
        }

        // Our fallback implementation is always available
        return class_exists('Frumbik_GeoIp2_Database_Reader');
    }
    
    /**
     * Get MaxMind database status for admin
     */
    public function get_maxmind_status() {
        if (!$this->maxmind_manager) {
            return array(
                'available' => false,
                'message' => __('MaxMind Manager not initialized', 'frumbik-affiliate-hub'),
                'geoip2_available' => $this->is_geoip2_available(),
                'geoip2_native' => false,
                'geoip2_library' => $this->is_geoip2_available() ? 'fallback' : 'none',
                'using_fallback' => true
            );
        }
        
        $is_available = $this->maxmind_manager->is_database_available();
        $last_update = $this->maxmind_manager->get_last_update();

        // Use GeoIP2AutoInstaller to determine if native is installed
        $auto_installer = new \Frumbik\AffiliateHub\Modules\GeoIP2AutoInstaller();
        $geoip2_native = $auto_installer->is_native_installed();

        // 'native'   = composer geoip2/geoip2 package,
        // 'fallback' = bundled pure-PHP MMDB reader (local reads, no API),
        // 'none'     = no reader at all.
        if ( $geoip2_native ) {
            $geoip2_library = 'native';
        } elseif ( $this->is_geoip2_available() ) {
            $geoip2_library = 'fallback';
        } else {
            $geoip2_library = 'none';
        }

        return array(
            'available' => $is_available,
            'last_update' => $last_update,
            'file_size' => $is_available ? size_format(filesize($this->maxmind_manager->get_database_path())) : 0,
            'needs_update' => $last_update && (time() - $last_update) > (14 * DAY_IN_SECONDS),
            'geoip2_available' => $this->is_geoip2_available(),
            'geoip2_native' => $geoip2_native,
            'geoip2_library' => $geoip2_library,
            'using_fallback' => !$geoip2_native,
            'message' => $is_available ?
                __('MaxMind database ready', 'frumbik-affiliate-hub') :
                __('No local database — lookups use external geolocation APIs', 'frumbik-affiliate-hub')
        );
    }
    
    /**
     * Get MaxMind Manager instance
     */
    public function get_maxmind_manager() {
        if (!$this->maxmind_manager) {
            require_once FRUMBIK_PATH . 'includes/Modules/MaxMindManager.php';
            $this->maxmind_manager = new \Frumbik\AffiliateHub\Modules\MaxMindManager();
        }
        return $this->maxmind_manager;
    }
    
    /**
     * Log performance metrics and return result
     */
    private function log_performance_and_return($ip_address, $result, $start_time, $mode, $provider) {
        $end_time = microtime(true);
        $response_time_ms = ($end_time - $start_time) * 1000;

        // Log performance if monitor is available
        if ($this->performance_monitor) {
            $this->performance_monitor->record_lookup($ip_address, $mode, $response_time_ms, $provider);
        }

        return $result;
    }
    
    /**
     * Get auto-installer instance
     */
    public function get_auto_installer() {
        if (null === $this->auto_installer) {
            require_once FRUMBIK_PATH . 'includes/Modules/GeoIP2AutoInstaller.php';
            $this->auto_installer = new \Frumbik\AffiliateHub\Modules\GeoIP2AutoInstaller();
        }
        return $this->auto_installer;
    }
    
    /**
     * Get performance monitor instance  
     */
    public function get_performance_monitor() {
        if (null === $this->performance_monitor) {
            require_once FRUMBIK_PATH . 'includes/Modules/GeoIPPerformanceMonitor.php';
            $this->performance_monitor = new \Frumbik\AffiliateHub\Modules\GeoIPPerformanceMonitor($this);
        }
        return $this->performance_monitor;
    }
    
    /**
     * Check and fix autoloader on wp_loaded
     */
    public function check_and_fix_autoloader() {
        // Only run this once per request to avoid multiple executions
        static $checked = false;
        if ($checked) {
            return;
        }
        $checked = true;
        
        // Allow manual trigger via URL parameter for testing
        $manual_trigger = isset( $_GET['fix_geoip_autoloader'] )
            && \current_user_can( 'manage_options' )
            && isset( $_GET['_wpnonce'] )
            && \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_GET['_wpnonce'] ) ), 'fix_geoip_autoloader' );
        
        // Check if we need to fix autoloader (detect composer/autoload_real.php issue)
        $upload_dir = \wp_upload_dir();
        $autoload_file = $upload_dir['basedir'] . '/affiliate-hub/geoip2-native/autoload.php';
        $composer_dir = $upload_dir['basedir'] . '/affiliate-hub/geoip2-native/composer/';
        
        if ((is_dir($composer_dir) && file_exists($autoload_file)) || $manual_trigger) {
            if ($this->auto_installer) {
                $this->auto_installer->force_recreate_autoloader();

                if ($manual_trigger) {
                    \wp_die(
                        \esc_html__('GeoIP2 autoloader has been fixed. Check error logs for details.', 'frumbik-affiliate-hub'),
                        \esc_html__('Autoloader Fixed', 'frumbik-affiliate-hub'),
                        array('response' => 200)
                    );
                }
            } else {
                if ($manual_trigger) {
                    \wp_die(
                        \esc_html__('Auto-installer component is not available.', 'frumbik-affiliate-hub'),
                        \esc_html__('Autoloader Fix Failed', 'frumbik-affiliate-hub'),
                        array('response' => 500)
                    );
                }
            }
        } else if ($manual_trigger) {
            \wp_die(
                \esc_html__('No problematic autoloader detected.', 'frumbik-affiliate-hub'),
                \esc_html__('Autoloader Status', 'frumbik-affiliate-hub'),
                array('response' => 200)
            );
        }
    }
}
