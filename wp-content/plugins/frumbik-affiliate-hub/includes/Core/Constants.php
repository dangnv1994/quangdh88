<?php
/**
 * Plugin Constants
 *
 * @package AffiliateHub
 * @subpackage Core
 */

namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Constants class for the plugin
 */
class Constants {
    
    /**
     * Post type for affiliate links
     */
    const POST_TYPE_AFFILIATE_LINK = 'affiliate_hub_link';

    /**
     * Taxonomy for affiliate link categories
     */
    const TAXONOMY_AFFILIATE_CATEGORY = 'affiliate_hub_category';

    /**
     * Taxonomy for affiliate link tags
     */
    const TAXONOMY_AFFILIATE_TAG = 'affiliate_hub_tag';

    /**
     * Database table names
     */
    const TABLE_LINK_CLICKS = 'affiliate_hub_link_clicks';
    const TABLE_CLICK_META = 'affiliate_hub_click_meta';
    const TABLE_LINK_SCANS = 'affiliate_hub_link_scans';
    const TABLE_SCANNED_LINKS = 'affiliate_hub_scanned_links';
    const TABLE_AUTOLINKER_CACHE = 'affiliate_hub_autolinker_cache';
    const TABLE_LEGACY_CLICKS = 'affiliate_clicks';

    /**
     * Amazon Products database table names
     */
    const TABLE_AMAZON_PRODUCTS         = 'affiliate_hub_amazon_products';
    const TABLE_AMAZON_PRICE_HISTORY    = 'affiliate_hub_amazon_price_history';
    const TABLE_AMAZON_COMPARISONS      = 'affiliate_hub_amazon_comparisons';
    const TABLE_AMAZON_COMPARISON_ITEMS = 'affiliate_hub_amazon_comparison_items';
    const TABLE_AMAZON_POST_PRODUCTS    = 'affiliate_hub_amazon_post_products';
    const TABLE_AMAZON_API_LOG          = 'affiliate_hub_amazon_api_log';
    const TABLE_AMAZON_CLICKS           = 'affiliate_hub_amazon_clicks';

    /**
     * Database version for migration tracking
     */
    const DB_VERSION = '2.6.0';

    /**
     * Options
     */
    const OPTION_VERSION = 'frumbik_version';
    const OPTION_LINK_PREFIX = 'frumbik_link_prefix';
    const OPTION_REDIRECT_TYPE = 'frumbik_redirect_type';
    const OPTION_ENABLE_STATS = 'frumbik_enable_stats';
    const OPTION_NOFOLLOW_LINKS = 'frumbik_nofollow_links';
    const OPTION_SPONSORED_LINKS = 'frumbik_sponsored_links';
    const OPTION_TRACKING_LINKS = 'frumbik_tracking_links';
    const OPTION_OPEN_NEW_WINDOW = 'frumbik_open_new_window';
    const OPTION_FORWARD_PARAMS = 'frumbik_forward_params';
    const OPTION_SAFE_MODE = 'frumbik_safe_mode';
    const OPTION_ENABLE_FAST_REDIRECT = 'frumbik_enable_fast_redirect';
    const OPTION_LINK_SCANNER_WHITELIST = 'frumbik_linkscanner_whitelist';
    const OPTION_LINK_SCANNER_BLACKLIST = 'frumbik_linkscanner_blacklist';
    const OPTION_LINK_SCANNER_RATE = 'frumbik_linkscanner_rate';
    const OPTION_LINK_SCANNER_DISABLE_ANIMATIONS = 'frumbik_linkscanner_disable_animations';
    const OPTION_LINK_SCANNER_DEBOUNCE_MS = 'frumbik_linkscanner_debounce_ms';

    // Link Scanner Auto-Scan options
    const OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE = 'frumbik_linkscanner_autoscan_affiliate';
    const OPTION_LINKSCANNER_AUTOSCAN_CONTENT   = 'frumbik_linkscanner_autoscan_content';
    const OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY = 'frumbik_linkscanner_autoscan_frequency';
    const OPTION_LINKSCANNER_AUTOSCAN_TIME      = 'frumbik_linkscanner_autoscan_time';
    const OPTION_LINKSCANNER_AUTOSCAN_DAY       = 'frumbik_linkscanner_autoscan_day';
    const OPTION_LINKSCANNER_EMAIL_ENABLED      = 'frumbik_linkscanner_email_enabled';
    const OPTION_LINKSCANNER_EMAIL_RECIPIENT    = 'frumbik_linkscanner_email_recipient';
    const OPTION_LINKSCANNER_EMAIL_NOTIFY       = 'frumbik_linkscanner_email_notify';
    const OPTION_LINKSCANNER_LAST_AUTOSCAN      = 'frumbik_linkscanner_last_autoscan';

    // Keywords Autolinker options
    const OPTION_AUTOLINKER_ENABLED = 'frumbik_autolinker_enabled';
    const OPTION_AUTOLINKER_KEYWORD_LIMIT = 'frumbik_autolinker_keyword_limit';
    const OPTION_AUTOLINKER_RANDOM_PLACEMENT = 'frumbik_autolinker_random_placement';
    const OPTION_AUTOLINKER_LINK_IN_HEADINGS = 'frumbik_autolinker_link_in_headings';
    const OPTION_AUTOLINKER_DISABLE_ARCHIVE = 'frumbik_autolinker_disable_archive';
    const OPTION_AUTOLINKER_DISABLE_HOME = 'frumbik_autolinker_disable_home';
    const OPTION_AUTOLINKER_ENABLE_FEEDS = 'frumbik_autolinker_enable_feeds';
    const OPTION_AUTOLINKER_POST_TYPES = 'frumbik_autolinker_post_types';

    // Module enable/disable options
    const OPTION_CORE_LINKS_ENABLED = 'frumbik_core_links_enabled';
    const OPTION_ENHANCED_ANALYTICS_ENABLED = 'frumbik_enhanced_analytics_enabled';
    const OPTION_LINKSCANNER_ENABLED = 'frumbik_linkscanner_enabled';
    const OPTION_USERAGENT_ENABLED = 'frumbik_useragent_enabled';
    const OPTION_PERFORMANCE_MONITOR_ENABLED = 'frumbik_performance_monitor_enabled';
    
    // GeoLocation module options
    const OPTION_ENABLE_GEOLOCATION = 'frumbik_enable_geolocation';
    const OPTION_ANONYMIZE_IP = 'frumbik_anonymize_ip';
    const OPTION_GEO_PRIMARY_PROVIDER = 'frumbik_geo_primary_provider';
    const OPTION_FALLBACK_COUNTRY = 'frumbik_fallback_country';
    const OPTION_FALLBACK_CITY = 'frumbik_fallback_city';
    const OPTION_ENABLE_LOCAL_GEOIP = 'frumbik_enable_local_geoip';
    const OPTION_GEO_CACHE_TTL = 'frumbik_geo_cache_ttl';
    
    // Performance optimization options
    const OPTION_ENABLE_CACHE = 'frumbik_enable_cache';
    const OPTION_CACHE_TTL = 'frumbik_cache_ttl';
    const OPTION_ENABLE_MINIFICATION = 'frumbik_enable_minification';
    const OPTION_ENABLE_LAZY_LOADING = 'frumbik_enable_lazy_loading';
    const OPTION_OPTIMIZE_DATABASE = 'frumbik_optimize_database';
    const OPTION_ENABLE_COMPRESSION = 'frumbik_enable_compression';
    const OPTION_PRELOAD_LINKS = 'frumbik_preload_links';
    const OPTION_MAX_CONCURRENT_REQUESTS = 'frumbik_max_concurrent_requests';
    
    // Health monitoring options
    const OPTION_ENABLE_HEALTH_MONITORING = 'frumbik_enable_health_monitoring';
    const OPTION_HEALTH_CHECK_INTERVAL = 'frumbik_health_check_interval';
    const OPTION_ENABLE_ERROR_LOGGING = 'frumbik_enable_error_logging';
    const OPTION_LOG_LEVEL = 'frumbik_log_level';
    const OPTION_ENABLE_DEBUG_MODE = 'frumbik_enable_debug_mode';
    const OPTION_HEALTH_EMAIL_ALERTS = 'frumbik_health_email_alerts';
    const OPTION_ALERT_EMAIL_ADDRESS = 'frumbik_alert_email_address';
    const OPTION_ENABLE_SYSTEM_CHECKS = 'frumbik_enable_system_checks';
    
    // Analytics and tracking options
    const OPTION_ANALYTICS_RETENTION_DAYS = 'frumbik_analytics_retention_days';
    const OPTION_ENABLE_CLICK_TRACKING = 'frumbik_enable_click_tracking';
    const OPTION_TRACK_USER_AGENTS = 'frumbik_track_user_agents';
    const OPTION_TRACK_REFERRERS = 'frumbik_track_referrers';
    const OPTION_ANALYTICS_SAMPLING_RATE = 'frumbik_analytics_sampling_rate';
    const OPTION_EXCLUDE_ADMIN_TRACKING = 'frumbik_exclude_admin_tracking';
    const OPTION_EXCLUDE_SCANNER_TRACKING = 'frumbik_exclude_scanner_tracking';

    // Bot detection / data quality options (since 2.3.0, DB schema 2.6.0)
    const OPTION_BOT_IP_VERIFY = 'frumbik_bot_ip_verify';
    const OPTION_SEND_ACCEPT_CH = 'frumbik_send_accept_ch';
    const OPTION_ANONYMIZE_IP_DISPLAY = 'frumbik_anonymize_ip_display';

    // Amazon Products module options
    const OPTION_AMAZON_PRODUCTS_ENABLED        = 'frumbik_amazon_products_enabled';
    const OPTION_AMAZON_API_MODE                = 'frumbik_amazon_api_mode';
    const OPTION_AMAZON_CREATORS_CLIENT_ID      = 'frumbik_amazon_creators_client_id';
    const OPTION_AMAZON_CREATORS_CLIENT_SECRET  = 'frumbik_amazon_creators_client_secret';
    const OPTION_AMAZON_CREATORS_ACCESS_TOKEN   = 'frumbik_amazon_creators_access_token';
    const OPTION_AMAZON_CREATORS_REFRESH_TOKEN  = 'frumbik_amazon_creators_refresh_token';
    const OPTION_AMAZON_CREATORS_TOKEN_EXPIRES  = 'frumbik_amazon_creators_token_expires';
    const OPTION_AMAZON_CREATORS_REGION         = 'frumbik_amazon_creators_region';
    const OPTION_AMAZON_PAAPI_ACCESS_KEY        = 'frumbik_amazon_paapi_access_key';
    const OPTION_AMAZON_PAAPI_SECRET_KEY        = 'frumbik_amazon_paapi_secret_key';
    const OPTION_AMAZON_PAAPI_PARTNER_TAG       = 'frumbik_amazon_paapi_partner_tag';
    /**
     * @deprecated PA-API region is determined automatically from marketplace code.
     * Kept for backward compatibility. Do not use in new code.
     */
    const OPTION_AMAZON_PAAPI_REGION            = 'frumbik_amazon_paapi_region';
    const OPTION_AMAZON_PARTNER_TAGS            = 'frumbik_amazon_partner_tags';
    const OPTION_AMAZON_DEFAULT_MARKETPLACE     = 'frumbik_amazon_default_marketplace';
    const OPTION_AMAZON_GEO_TARGETING           = 'frumbik_amazon_geo_targeting';
    const OPTION_AMAZON_CACHE_TTL               = 'frumbik_amazon_cache_ttl';
    const OPTION_AMAZON_CACHE_REFRESH_CRON      = 'frumbik_amazon_cache_refresh_cron';
    const OPTION_AMAZON_REFRESH_INTERVAL        = 'frumbik_amazon_refresh_interval';
    const OPTION_AMAZON_DEFAULT_TEMPLATE        = 'frumbik_amazon_default_template';
    const OPTION_AMAZON_SHOW_RATING             = 'frumbik_amazon_show_rating';
    const OPTION_AMAZON_SHOW_PRIME_BADGE        = 'frumbik_amazon_show_prime_badge';
    const OPTION_AMAZON_CTA_TEXT                = 'frumbik_amazon_cta_text';
    const OPTION_AMAZON_CTA_COLOR               = 'frumbik_amazon_cta_color';
    const OPTION_AMAZON_NOFOLLOW                = 'frumbik_amazon_nofollow';
    const OPTION_AMAZON_DISCLOSURE_TEXT          = 'frumbik_amazon_disclosure_text';
    const OPTION_AMAZON_FTC_TEXT                 = 'frumbik_amazon_ftc_text';
    const OPTION_AMAZON_AUTO_DISCLAIMER          = 'frumbik_amazon_auto_disclaimer';
    const OPTION_AMAZON_DISCLAIMER_POSITION     = 'frumbik_amazon_disclaimer_position';
    const OPTION_AMAZON_API_TIMEOUT             = 'frumbik_amazon_api_timeout';
    const OPTION_AMAZON_API_RETRIES             = 'frumbik_amazon_api_retries';
    const OPTION_AMAZON_DEBUG_LOGGING           = 'frumbik_amazon_debug_logging';

    // Google Analytics 4 Integration.
    const OPTION_GA_ENABLED        = 'frumbik_ga_enabled';
    const OPTION_GA_MEASUREMENT_ID = 'frumbik_ga_measurement_id';
    const OPTION_GA_LOAD_GTAG      = 'frumbik_ga_load_gtag';
    const OPTION_GA_EVENT_PREFIX   = 'frumbik_ga_event_prefix';
    const OPTION_GA_API_SECRET     = 'frumbik_ga_api_secret';

    /**
     * User capabilities
     */
    const CAP_MANAGE_AFFILIATE_LINKS = 'manage_frumbik_links';
    const CAP_VIEW_AFFILIATE_STATS = 'view_frumbik_stats';
    
    /**
     * Redirect types
     */
    const REDIRECT_301 = '301';
    const REDIRECT_302 = '302';
    const REDIRECT_307 = '307';
    
    /**
     * Meta keys
     */
    const META_FULL_SLUG = '_frumbik_full_slug';
    const META_CUSTOM_PREFIX = '_frumbik_custom_prefix';
    const META_DESTINATION_URL = '_frumbik_destination_url';
    const META_REDIRECT_TYPE = '_frumbik_redirect_type';
    const META_NOFOLLOW = '_frumbik_nofollow';
    const META_SPONSORED = '_frumbik_sponsored';
    const META_TRACKING = '_frumbik_tracking';
    const META_NEW_WINDOW = '_frumbik_new_window';
    const META_FORWARD_PARAMS = '_frumbik_forward_params';
    const META_CLICK_COUNT = '_frumbik_click_count';
    const META_UNIQUE_CLICKS = '_frumbik_unique_clicks';
    const META_LAST_CLICKED = '_frumbik_last_clicked';
    // Keywords Autolinker meta keys
    const META_AUTOLINK_KEYWORDS = '_frumbik_autolink_keywords';
    const META_AUTOLINK_KEYWORD_LIMIT = '_frumbik_autolink_keyword_limit';

    // Migration tracking meta keys.
    const META_MIGRATED_FROM        = '_frumbik_migrated_from';
    const META_MIGRATED_ORIGINAL_ID = '_frumbik_migrated_original_id';
    const META_MIGRATED_AT          = '_frumbik_migrated_at';

    // Preserved fields (imported but not currently used by Frumbik).
    const META_UNCLOAK            = '_frumbik_uncloak';
    const META_CSS_CLASSES        = '_frumbik_css_classes';
    const META_LINK_EXPIRE        = '_frumbik_link_expire';
    const META_DYNAMIC_REDIRECT   = '_frumbik_dynamic_redirect';
    const META_WILDCARD           = '_frumbik_wildcard';
    const META_PARAM_STRUCT       = '_frumbik_param_struct';
    const META_IMAGE_IDS          = '_frumbik_image_ids';

    // Destination rules (2.4.0): expiration, geo-targeting, A/B rotation.
    // META_LINK_EXPIRE above doubles as the expiration timestamp (it is
    // already populated by the BetterLinks migration in an unnormalized
    // format, so readers must go through strtotime()).
    const META_EXPIRE_ACTION = '_frumbik_expire_action'; // '404' | 'redirect' | 'unpublish'
    const META_EXPIRE_URL    = '_frumbik_expire_url';
    const META_GEO_RULES     = '_frumbik_geo_rules';     // array of ['country' => 'DE', 'url' => '...']
    const META_AB_VARIANTS   = '_frumbik_ab_variants';   // array of ['url' => '...', 'weight' => int]
    // Consecutive autoscan failure streak (Link Scanner auto-disable).
    const META_SCAN_FAIL_STREAK = '_frumbik_scan_fail_streak';

    // Link Scanner auto-disable of repeatedly broken links.
    const OPTION_LINKSCANNER_AUTODISABLE           = 'frumbik_linkscanner_autodisable';
    const OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD = 'frumbik_linkscanner_autodisable_threshold';
    // Post IDs auto-disabled by the scanner, awaiting admin review/restore.
    const OPTION_AUTODISABLED_LINKS = 'frumbik_linkscanner_autodisabled_links';

    // Amazon price-drop admin alerts (2.5.0).
    const OPTION_AMAZON_PRICE_ALERTS           = 'frumbik_amazon_price_alerts';
    const OPTION_AMAZON_PRICE_ALERT_THRESHOLD  = 'frumbik_amazon_price_alert_threshold'; // percent, 1-90
    const OPTION_AMAZON_PRICE_ALERT_RECIPIENT  = 'frumbik_amazon_price_alert_recipient';

    // Weekly analytics e-mail report (2.5.0).
    const OPTION_WEEKLY_REPORT_ENABLED   = 'frumbik_weekly_report_enabled';
    const OPTION_WEEKLY_REPORT_RECIPIENT = 'frumbik_weekly_report_recipient';
    const OPTION_WEEKLY_REPORT_DAY       = 'frumbik_weekly_report_day';  // ISO 1 (Mon) - 7 (Sun)
    const OPTION_WEEKLY_REPORT_HOUR      = 'frumbik_weekly_report_hour'; // 0-23, site timezone
    
    /**
     * Get available redirect types
     *
     * @return array
     */
    public static function get_redirect_types() {
        return array(
            self::REDIRECT_301 => \__('301 Permanent', 'frumbik-affiliate-hub'),
            self::REDIRECT_302 => \__('302 Temporary', 'frumbik-affiliate-hub'),
            self::REDIRECT_307 => \__('307 Temporary (HTTP/1.1)', 'frumbik-affiliate-hub')
        );
    }
    
    /**
     * Get default options
     *
     * @return array
     */
    public static function get_default_options() {
        return array(
            self::OPTION_LINK_PREFIX => 'go',
            self::OPTION_REDIRECT_TYPE => self::REDIRECT_301,
            self::OPTION_ENABLE_STATS => '0',
            self::OPTION_NOFOLLOW_LINKS => true,
            self::OPTION_SPONSORED_LINKS => false,
            self::OPTION_TRACKING_LINKS => false,
            self::OPTION_OPEN_NEW_WINDOW => false
        );
    }
}
