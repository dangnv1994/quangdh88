<?php
/**
 * Keywords Autolinker Settings
 *
 * @package AffiliateHub
 * @subpackage Modules\KeywordsAutolinker
 */

namespace Frumbik\AffiliateHub\Modules\KeywordsAutolinker;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Settings Management for Keywords Autolinker
 */
class Settings {
    
    /**
     * Cache instance
     *
     * @var Cache
     */
    private $cache;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->cache = new Cache();
        
        // Initialize settings
        add_action('admin_init', array($this, 'init_settings'));
        
        // Handle form submission
        add_action('admin_init', array($this, 'handle_form_submission'));
        
        // Enqueue admin scripts and styles
        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));
    }
    
    /**
     * Enqueue admin scripts and styles
     *
     * @param string $hook_suffix The current admin page hook suffix
     */
    public function admin_enqueue_scripts($hook_suffix) {
        // Only load on autolinker settings page
        if ($hook_suffix !== 'affiliate-links_page_affiliate-hub-autolinker') {
            return;
        }
        
        wp_enqueue_style(
            'frumbik-autolinker-admin',
            FRUMBIK_URL . 'assets/css/autolinker-admin.css',
            array(),
            FRUMBIK_VERSION
        );
        
        wp_enqueue_script(
            'frumbik-autolinker-admin',
            FRUMBIK_URL . 'assets/js/autolinker-admin.js',
            array('jquery', 'jquery-ui-sortable'),
            FRUMBIK_VERSION,
            true
        );
        
        // Localize script for AJAX
        wp_localize_script('frumbik-autolinker-admin', 'frumbikAutolinker', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => esc_attr(wp_create_nonce('frumbik_autolinker_nonce')),
            'strings' => array(
                'confirmRebuild' => __('This will rebuild the entire autolinker cache. Continue?', 'frumbik-affiliate-hub'),
                'confirmClear' => __('This will clear all cached keyword data. Continue?', 'frumbik-affiliate-hub'),
                'confirmCleanup' => __('This will remove cache entries for deleted links. Continue?', 'frumbik-affiliate-hub'),
                'rebuildingCache' => __('Rebuilding cache...', 'frumbik-affiliate-hub'),
                'clearingCache' => __('Clearing cache...', 'frumbik-affiliate-hub'),
                'cleaningCache' => __('Cleaning cache...', 'frumbik-affiliate-hub'),
                'cacheRebuilt' => __('Cache rebuilt successfully', 'frumbik-affiliate-hub'),
                'cacheCleared' => __('Cache cleared successfully', 'frumbik-affiliate-hub'),
                'cacheCleaned' => __('Cache cleaned successfully', 'frumbik-affiliate-hub'),
                'error' => __('Error occurred', 'frumbik-affiliate-hub'),
                'errorRebuildingCache' => __('Error rebuilding cache', 'frumbik-affiliate-hub')
            )
        ));
        
        // Register base style handle for inline styles
        wp_register_style('frumbik-autolinker-inline', '', array('frumbik-autolinker-admin'), FRUMBIK_VERSION);
        wp_enqueue_style('frumbik-autolinker-inline');
    }
    
    /**
     * Add settings page to admin menu
     * Note: This is now handled by Admin.php directly
     */
    public function add_settings_page() {
        // This method is kept for compatibility but functionality moved to Admin.php
        // The menu is now added in Admin.php::add_admin_menu()
    }
    
    /**
     * Initialize settings
     */
    public function init_settings() {
        // Register the settings group first
        register_setting(
            'frumbik_autolinker_settings', // Option group
            'frumbik_autolinker_settings', // Option name
            array(
                'type'              => 'array',
                'sanitize_callback' => array( $this, 'sanitize_settings' ),
                'default'           => array(),
            )
        );
        
        // Add settings sections
        add_settings_section(
            'frumbik_autolinker_general',
            __('General Settings', 'frumbik-affiliate-hub'),
            array($this, 'general_section_callback'),
            'frumbik_autolinker_settings'
        );
        
        add_settings_section(
            'frumbik_autolinker_behavior',
            __('Behavior Settings', 'frumbik-affiliate-hub'),
            array($this, 'behavior_section_callback'),
            'frumbik_autolinker_settings'
        );
        
        add_settings_section(
            'frumbik_autolinker_placement',
            __('Placement Settings', 'frumbik-affiliate-hub'),
            array($this, 'placement_section_callback'),
            'frumbik_autolinker_settings'
        );
        
        // Add settings fields
        $this->add_settings_fields();
    }
    
    /**
     * Add settings fields
     */
    private function add_settings_fields() {
        // General Settings
        add_settings_field(
            'autolinker_enabled',
            __('Enable Keywords Autolinker', 'frumbik-affiliate-hub'),
            array($this, 'enabled_callback'),
            'frumbik_autolinker_settings',
            'frumbik_autolinker_general'
        );
        
        add_settings_field(
            'autolinker_keyword_limit',
            __('Global Keyword Limit', 'frumbik-affiliate-hub'),
            array($this, 'keyword_limit_callback'),
            'frumbik_autolinker_settings',
            'frumbik_autolinker_general'
        );
        
        add_settings_field(
            'autolinker_post_types',
            __('Enabled Post Types', 'frumbik-affiliate-hub'),
            array($this, 'post_types_callback'),
            'frumbik_autolinker_settings',
            'frumbik_autolinker_general'
        );
        
        // Behavior Settings
        add_settings_field(
            'autolinker_random_placement',
            __('Random Placement', 'frumbik-affiliate-hub'),
            array($this, 'random_placement_callback'),
            'frumbik_autolinker_settings',
            'frumbik_autolinker_behavior'
        );
        
        add_settings_field(
            'autolinker_link_in_headings',
            __('Link in Headings', 'frumbik-affiliate-hub'),
            array($this, 'link_in_headings_callback'),
            'frumbik_autolinker_settings',
            'frumbik_autolinker_behavior'
        );
        
        // Placement Settings
        add_settings_field(
            'autolinker_disable_archive',
            __('Disable on Archives', 'frumbik-affiliate-hub'),
            array($this, 'disable_archive_callback'),
            'frumbik_autolinker_settings',
            'frumbik_autolinker_placement'
        );
        
        add_settings_field(
            'autolinker_disable_home',
            __('Disable on Homepage', 'frumbik-affiliate-hub'),
            array($this, 'disable_home_callback'),
            'frumbik_autolinker_settings',
            'frumbik_autolinker_placement'
        );
        
        add_settings_field(
            'autolinker_enable_feeds',
            __('Enable in Feeds', 'frumbik-affiliate-hub'),
            array($this, 'enable_feeds_callback'),
            'frumbik_autolinker_settings',
            'frumbik_autolinker_placement'
        );
    }
    
    /**
     * General settings section callback
     */
    public function general_section_callback() {
        echo '<p>' . esc_html__('Configure the basic settings for the Keywords Autolinker.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Behavior settings section callback
     */
    public function behavior_section_callback() {
        echo '<p>' . esc_html__('Control how the autolinker processes content.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Placement settings section callback
     */
    public function placement_section_callback() {
        echo '<p>' . esc_html__('Configure where autolinks should appear on your site.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Render the settings page
     */
    public function render_settings_page() {
        $stats = $this->cache->get_cache_stats();
        ?>
        <div class="wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            
            <?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display check for admin notice, no data modification. ?>
            <?php if (isset($_GET['settings-updated'])): ?>
                <div class="notice notice-success is-dismissible">
                    <p><?php esc_html_e('Settings saved successfully!', 'frumbik-affiliate-hub'); ?></p>
                </div>
            <?php endif; ?>
            
            <?php if (!get_option(Constants::OPTION_AUTOLINKER_ENABLED, '0')): ?>
                <div class="notice notice-warning">
                    <p><?php esc_html_e('Keywords Autolinker is currently disabled. Enable it in the General Settings section below.', 'frumbik-affiliate-hub'); ?></p>
                </div>
            <?php endif; ?>
            
            <div class="affiliate-hub-settings-container">
                <div class="affiliate-hub-settings-main">
                    <form method="post" action="">
                        <?php wp_nonce_field('frumbik_autolinker_settings_nonce', 'frumbik_autolinker_settings_nonce'); ?>
                        <?php settings_fields('frumbik_autolinker_settings'); ?>
                        <?php do_settings_sections('frumbik_autolinker_settings'); ?>
                        <?php submit_button(); ?>
                    </form>
                </div>
                
                <div class="affiliate-hub-settings-sidebar">
                    <?php $this->render_cache_stats(); ?>
                    <?php $this->render_help(); ?>
                </div>
            </div>
        </div>
        
        <?php
        $styles = '
        .affiliate-hub-settings-container {
            display: flex;
            gap: 20px;
        }
        .affiliate-hub-settings-main {
            flex: 2;
            min-width: 0;
        }
        .affiliate-hub-settings-sidebar {
            flex: 1;
            min-width: 280px;
        }
        .affiliate-hub-info-box {
            background: #fff;
            border: 1px solid #ccd0d4;
            border-radius: 4px;
            padding: 16px;
            margin-bottom: 20px;
        }
        .affiliate-hub-info-box h3 {
            margin-top: 0;
            margin-bottom: 12px;
        }
        .affiliate-hub-cache-stats .stat-item {
            display: flex;
            justify-content: space-between;
            margin-bottom: 8px;
        }
        .affiliate-hub-cache-actions {
            margin-top: 16px;
        }
        .affiliate-hub-cache-actions .button {
            margin-right: 8px;
            margin-bottom: 8px;
        }';
        
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
        wp_add_inline_style('frumbik-autolinker-inline', $styles);
    }
    
    /**
     * Render cache statistics box
     */
    private function render_cache_stats() {
        $stats = $this->cache->get_cache_stats();
        ?>
        <div class="affiliate-hub-info-box">
            <h3><?php esc_html_e('Cache Statistics', 'frumbik-affiliate-hub'); ?></h3>
            <div class="affiliate-hub-cache-stats">
                <div class="stat-item">
                    <span><?php esc_html_e('Total Keywords:', 'frumbik-affiliate-hub'); ?></span>
                    <strong><?php echo esc_html($stats['total_keywords']); ?></strong>
                </div>
                <div class="stat-item">
                    <span><?php esc_html_e('Unique Keywords:', 'frumbik-affiliate-hub'); ?></span>
                    <strong><?php echo esc_html($stats['unique_keywords']); ?></strong>
                </div>
                <div class="stat-item">
                    <span><?php esc_html_e('Links with Keywords:', 'frumbik-affiliate-hub'); ?></span>
                    <strong><?php echo esc_html($stats['links_with_keywords']); ?></strong>
                </div>
                <div class="stat-item">
                    <span><?php esc_html_e('Last Rebuilt:', 'frumbik-affiliate-hub'); ?></span>
                    <strong><?php echo esc_html($stats['last_built']); ?></strong>
                </div>
                <div class="stat-item">
                    <span><?php esc_html_e('Cache Size:', 'frumbik-affiliate-hub'); ?></span>
                    <strong><?php echo esc_html($stats['cache_size']); ?></strong>
                </div>
            </div>
            
            <?php if ($stats['needs_rebuild']): ?>
                <div class="notice notice-warning inline" style="margin: 12px 0;">
                    <p><?php esc_html_e('Cache may be outdated and should be rebuilt.', 'frumbik-affiliate-hub'); ?></p>
                </div>
            <?php endif; ?>
            
            <div class="affiliate-hub-cache-actions">
                <button type="button" 
                        class="button button-primary" 
                        data-action="rebuild_cache"
                        data-nonce="<?php echo esc_attr(wp_create_nonce('frumbik_autolinker_nonce')); ?>">
                        <?php esc_html_e('Rebuild Cache', 'frumbik-affiliate-hub'); ?>
                </button>
                
                <button type="button" 
                        class="button button-secondary" 
                        data-action="clear_cache"
                        data-nonce="<?php echo esc_attr(wp_create_nonce('frumbik_autolinker_nonce')); ?>">
                        <?php esc_html_e('Clear Cache', 'frumbik-affiliate-hub'); ?>
                </button>
                
                <button type="button" 
                        class="button button-secondary" 
                        data-action="cleanup_cache"
                        data-nonce="<?php echo esc_attr(wp_create_nonce('frumbik_autolinker_nonce')); ?>">
                        <?php esc_html_e('Cleanup Cache', 'frumbik-affiliate-hub'); ?>
                </button>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render help box
     */
    private function render_help() {
        ?>
        <div class="affiliate-hub-info-box">
            <h3><?php esc_html_e('How to Use', 'frumbik-affiliate-hub'); ?></h3>
            <ol>
                <li><?php esc_html_e('Enable the Keywords Autolinker module above', 'frumbik-affiliate-hub'); ?></li>
                <li><?php esc_html_e('Edit your affiliate links and add keywords in the "Autolink Keywords" meta box', 'frumbik-affiliate-hub'); ?></li>
                <li><?php esc_html_e('Set keyword limits per link or use the global setting', 'frumbik-affiliate-hub'); ?></li>
                <li><?php esc_html_e('Configure behavior settings as needed', 'frumbik-affiliate-hub'); ?></li>
                <li><?php esc_html_e('Your content will automatically include affiliate links for matching keywords', 'frumbik-affiliate-hub'); ?></li>
            </ol>
            
            <h4><?php esc_html_e('Tips:', 'frumbik-affiliate-hub'); ?></h4>
            <ul>
                <li><?php esc_html_e('Use specific, unique keywords to avoid over-linking', 'frumbik-affiliate-hub'); ?></li>
                <li><?php esc_html_e('Set reasonable limits to maintain content quality', 'frumbik-affiliate-hub'); ?></li>
                <li><?php esc_html_e('Test on a staging site before going live', 'frumbik-affiliate-hub'); ?></li>
                <li><?php esc_html_e('Rebuild the cache after making changes to keywords', 'frumbik-affiliate-hub'); ?></li>
            </ul>
        </div>
        <?php
    }
    
    // Settings field callbacks
    public function enabled_callback() {
        $value = get_option(Constants::OPTION_AUTOLINKER_ENABLED, '0');
        echo '<input type="checkbox" id="autolinker_enabled" name="' . esc_attr(Constants::OPTION_AUTOLINKER_ENABLED) . '" value="1" ' . checked($value, true, false) . ' />';
        echo '<label for="autolinker_enabled">' . esc_html__('Enable automatic keyword linking', 'frumbik-affiliate-hub') . '</label>';
        echo '<p class="description">' . esc_html__('When enabled, keywords will be automatically converted to affiliate links in your content.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    public function keyword_limit_callback() {
        $value = get_option(Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT, 0);
        echo '<input type="number" id="autolinker_keyword_limit" name="' . esc_attr(Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT) . '" value="' . esc_attr($value) . '" min="0" max="50" class="small-text" />';
        echo '<p class="description">' . esc_html__('Maximum number of links per keyword per post (0 = unlimited). Individual links can override this setting.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    public function post_types_callback() {
        $enabled_types = get_option(Constants::OPTION_AUTOLINKER_POST_TYPES, array('post', 'page'));
        $post_types = get_post_types(array('public' => true), 'objects');
        
        echo '<fieldset>';
        foreach ($post_types as $post_type) {
            if ($post_type->name === Constants::POST_TYPE_AFFILIATE_LINK) {
                continue; // Skip affiliate link post type
            }
            
            $checked = in_array($post_type->name, $enabled_types) ? 'checked' : '';
            echo '<label><input type="checkbox" name="' . esc_attr(Constants::OPTION_AUTOLINKER_POST_TYPES) . '[]" value="' . esc_attr($post_type->name) . '" ' . esc_attr($checked) . ' /> ' . esc_html($post_type->labels->name) . '</label><br>';
        }
        echo '</fieldset>';
        echo '<p class="description">' . esc_html__('Select post types where autolinker should be active.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    public function random_placement_callback() {
        $value = get_option(Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT, false);
        echo '<input type="checkbox" id="autolinker_random_placement" name="' . esc_attr(Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT) . '" value="1" ' . checked($value, true, false) . ' />';
        echo '<label for="autolinker_random_placement">' . esc_html__('Enable random placement of autolinks', 'frumbik-affiliate-hub') . '</label>';
        echo '<p class="description">' . esc_html__('When enabled, keyword occurrences will be processed in random order rather than sequential.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    public function link_in_headings_callback() {
        $value = get_option(Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS, false);
        echo '<input type="checkbox" id="autolinker_link_in_headings" name="' . esc_attr(Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS) . '" value="1" ' . checked($value, true, false) . ' />';
        echo '<label for="autolinker_link_in_headings">' . esc_html__('Allow linking inside heading tags (H1, H2, H3, etc.)', 'frumbik-affiliate-hub') . '</label>';
        echo '<p class="description">' . esc_html__('Note: This only affects headings in post content, not the post title.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    public function disable_archive_callback() {
        $value = get_option(Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE, false);
        echo '<input type="checkbox" id="autolinker_disable_archive" name="' . esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE) . '" value="1" ' . checked($value, true, false) . ' />';
        echo '<label for="autolinker_disable_archive">' . esc_html__('Disable autolinker on archive pages (category, tag, date, author pages)', 'frumbik-affiliate-hub') . '</label>';
    }
    
    public function disable_home_callback() {
        $value = get_option(Constants::OPTION_AUTOLINKER_DISABLE_HOME, false);
        echo '<input type="checkbox" id="autolinker_disable_home" name="' . esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_HOME) . '" value="1" ' . checked($value, true, false) . ' />';
        echo '<label for="autolinker_disable_home">' . esc_html__('Disable autolinker on home page', 'frumbik-affiliate-hub') . '</label>';
        echo '<p class="description">' . esc_html__('Many sites prefer not to have affiliate links on their home page.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    public function enable_feeds_callback() {
        $value = get_option(Constants::OPTION_AUTOLINKER_ENABLE_FEEDS, false);
        echo '<input type="checkbox" id="autolinker_enable_feeds" name="' . esc_attr(Constants::OPTION_AUTOLINKER_ENABLE_FEEDS) . '" value="1" ' . checked($value, true, false) . ' />';
        echo '<label for="autolinker_enable_feeds">' . esc_html__('Enable autolinker in RSS/Atom feeds', 'frumbik-affiliate-hub') . '</label>';
        echo '<p class="description">' . esc_html__('By default disabled due to potential feed validation issues.', 'frumbik-affiliate-hub') . '</p>';
    }
    
    /**
     * Sanitize settings input
     *
     * @param array $input Raw settings input.
     * @return array Sanitized settings.
     */
    public function sanitize_settings( $input ) {
        if ( ! is_array( $input ) ) {
            return array();
        }

        $sanitized = array();

        // Boolean fields — stored as '1' or '0'.
        $boolean_keys = array(
            Constants::OPTION_AUTOLINKER_ENABLED,
            Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT,
            Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS,
            Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE,
            Constants::OPTION_AUTOLINKER_DISABLE_HOME,
            Constants::OPTION_AUTOLINKER_ENABLE_FEEDS,
        );
        foreach ( $boolean_keys as $key ) {
            if ( array_key_exists( $key, $input ) ) {
                $sanitized[ $key ] = ! empty( $input[ $key ] ) ? '1' : '0';
            }
        }

        // Integer field: keyword limit.
        if ( array_key_exists( Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT, $input ) ) {
            $sanitized[ Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT ] = max( 0, min( 50, absint( $input[ Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT ] ) ) );
        }

        // Array field: post types — validate each against registered public post types.
        if ( array_key_exists( Constants::OPTION_AUTOLINKER_POST_TYPES, $input ) ) {
            if ( is_array( $input[ Constants::OPTION_AUTOLINKER_POST_TYPES ] ) ) {
                $allowed = array_keys( get_post_types( array( 'public' => true ) ) );
                $sanitized[ Constants::OPTION_AUTOLINKER_POST_TYPES ] = array_values(
                    array_filter(
                        array_map( 'sanitize_key', $input[ Constants::OPTION_AUTOLINKER_POST_TYPES ] ),
                        function ( $pt ) use ( $allowed ) {
                            return in_array( $pt, $allowed, true );
                        }
                    )
                );
            } else {
                $sanitized[ Constants::OPTION_AUTOLINKER_POST_TYPES ] = array();
            }
        }

        return $sanitized;
    }
    
    /**
     * Handle form submission
     */
    public function handle_form_submission() {
        // Check if form was submitted
        if (!isset($_POST['submit']) || !isset($_POST['frumbik_autolinker_settings_nonce'])) {
            return;
        }
        
        // Verify nonce
        if (!\wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST['frumbik_autolinker_settings_nonce'])), 'frumbik_autolinker_settings_nonce')) {
            return;
        }
        
        // Check permissions
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Save settings
        $settings_to_save = array(
            Constants::OPTION_AUTOLINKER_ENABLED,
            Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT,
            Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT,
            Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS,
            Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE,
            Constants::OPTION_AUTOLINKER_DISABLE_HOME,
            Constants::OPTION_AUTOLINKER_ENABLE_FEEDS,
            Constants::OPTION_AUTOLINKER_POST_TYPES
        );
        
        foreach ($settings_to_save as $setting) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in handle_form_submission() at line 501; values sanitized below per type (boolean/intval/sanitize_text_field).
            $value = isset($_POST[$setting]) ? wp_unslash( $_POST[$setting] ) : false;
            
            // Special handling for checkboxes
            if (in_array($setting, array(
                Constants::OPTION_AUTOLINKER_ENABLED,
                Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT,
                Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS,
                Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE,
                Constants::OPTION_AUTOLINKER_DISABLE_HOME,
                Constants::OPTION_AUTOLINKER_ENABLE_FEEDS
            ))) {
                $value = !empty($value);
            }
            
            // Special handling for arrays
            if ($setting === Constants::OPTION_AUTOLINKER_POST_TYPES && is_array($value)) {
                $value = array_map('sanitize_text_field', $value);
            }
            
            // Special handling for numbers
            if ($setting === Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT) {
                $value = max(0, intval($value));
            }
            
            update_option($setting, $value);
        }
        
        // Handle cache actions
        if (isset($_POST['rebuild_cache'])) {
            $this->cache->rebuild_all_cache();
        }
        
        // Redirect to prevent resubmission
        wp_safe_redirect(add_query_arg('settings-updated', 'true', wp_get_referer()));
        exit;
    }
}

