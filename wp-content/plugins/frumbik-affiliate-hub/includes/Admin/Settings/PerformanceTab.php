<?php
namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

class PerformanceTab {

    public function __construct() {
        // No AJAX actions needed for basic settings
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
    }

    /**
     * Enqueue admin scripts
     */
    public function enqueue_scripts() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'frumbik-unified-settings') === false) {
            return;
        }

        $script = '
        function togglePerformanceSettings(checkbox) {
            const settingsDiv = document.querySelector(".performance-main-settings");
            const warningDiv = document.querySelector(".notice-warning");

            if (checkbox.checked) {
                settingsDiv.style.opacity = "1";
                settingsDiv.style.pointerEvents = "auto";
                settingsDiv.removeAttribute("aria-disabled");
                if (warningDiv) warningDiv.style.display = "none";
            } else {
                settingsDiv.style.opacity = "0.5";
                settingsDiv.style.pointerEvents = "none";
                settingsDiv.setAttribute("aria-disabled", "true");
                if (warningDiv) warningDiv.style.display = "block";
            }
        }';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('frumbik-unified-settings-inline', $script);
    }

    /**
     * Render the Performance settings tab
     */
    public function render() {
        ?>
        <div class="performance-settings">
            <!-- Note: Form and nonce are handled by UnifiedSettings -->
            
            <!-- Module Enable/Disable Section -->
            <div class="module-toggle-section">
                <h3><?php esc_html_e('Performance Monitor Module', 'frumbik-affiliate-hub'); ?></h3>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_PERFORMANCE_MONITOR_ENABLED); ?>">
                                    <?php esc_html_e('Enable Performance Monitor', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_performance(); ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <?php 
            $performance_enabled = get_option(Constants::OPTION_PERFORMANCE_MONITOR_ENABLED, '0');
            if (!$performance_enabled): 
            ?>
                <div class="notice notice-warning">
                    <p><strong><?php esc_html_e('Performance Monitor Module is Disabled', 'frumbik-affiliate-hub'); ?></strong></p>
                    <p><?php esc_html_e('Enable the Performance Monitor module above to access these settings and optimization features.', 'frumbik-affiliate-hub'); ?></p>
                    <p><em><?php esc_html_e('Note: Disabling Performance Monitor will stop all performance optimization and monitoring features.', 'frumbik-affiliate-hub'); ?></em></p>
                </div>
            <?php endif; ?>
            
            <div class="performance-main-settings" <?php if (!$performance_enabled) { // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static HTML attribute string, no user-controlled data.
echo 'style="opacity: 0.5; pointer-events: none;" aria-disabled="true"'; } ?>>
            
            <table class="form-table" role="presentation">
                <tbody>
                        
                        <!-- Enable Cache -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_CACHE); ?>">
                                    <?php esc_html_e('Enable Caching', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_cache(); ?>
                            </td>
                        </tr>
                        
                        <!-- Cache TTL -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_CACHE_TTL); ?>">
                                    <?php esc_html_e('Cache Time-to-Live (hours)', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_cache_ttl(); ?>
                            </td>
                        </tr>
                        
                        <!-- Enable Minification -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_MINIFICATION); ?>">
                                    <?php esc_html_e('Enable Minification', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_minification(); ?>
                            </td>
                        </tr>
                        
                        <!-- Enable Lazy Loading -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_LAZY_LOADING); ?>">
                                    <?php esc_html_e('Enable Lazy Loading', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_lazy_loading(); ?>
                            </td>
                        </tr>
                        
                        <!-- Preload Links -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_PRELOAD_LINKS); ?>">
                                    <?php esc_html_e('Preload Links', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_preload_links(); ?>
                            </td>
                        </tr>
                        
                        <!-- Enable Compression -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_COMPRESSION); ?>">
                                    <?php esc_html_e('Enable GZIP Compression', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_compression(); ?>
                            </td>
                        </tr>
                        
                        <!-- Max Concurrent Requests -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_MAX_CONCURRENT_REQUESTS); ?>">
                                    <?php esc_html_e('Max Concurrent Requests', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_max_concurrent_requests(); ?>
                            </td>
                        </tr>
                        
                        <!-- Database Optimization -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_OPTIMIZE_DATABASE); ?>">
                                    <?php esc_html_e('Database Optimization', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_optimize_database(); ?>
                            </td>
                        </tr>
                        
                        <!-- Performance Status -->
                        <tr>
                            <th scope="row">
                                <label><?php esc_html_e('Performance Status', 'frumbik-affiliate-hub'); ?></label>
                            </th>
                            <td>
                                <?php $this->render_performance_status(); ?>
                            </td>
                        </tr>
                        
                    </tbody>
                </table>
                <!-- Note: Submit button is handled by UnifiedSettings -->
        </div>
        <?php
    }

    /**
     * Render enable performance checkbox
     */
    private function render_enable_performance() {
        $enabled = get_option(Constants::OPTION_PERFORMANCE_MONITOR_ENABLED, '0');
        ?>
        <label for="<?php echo esc_attr(Constants::OPTION_PERFORMANCE_MONITOR_ENABLED); ?>">
            <input name="<?php echo esc_attr(Constants::OPTION_PERFORMANCE_MONITOR_ENABLED); ?>" 
                   type="checkbox" 
                   id="<?php echo esc_attr(Constants::OPTION_PERFORMANCE_MONITOR_ENABLED); ?>" 
                   value="1" 
                   <?php checked($enabled, '1'); ?>
                   onchange="togglePerformanceSettings(this)" />
            <?php esc_html_e('Enable Performance Monitor module', 'frumbik-affiliate-hub'); ?>
        </label>
        <p class="description">
            <?php esc_html_e('When enabled, the Performance Monitor will optimize caching, compression, and provide performance insights.', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render enable cache checkbox
     */
    private function render_enable_cache() {
        $enabled = get_option(Constants::OPTION_ENABLE_CACHE, '1');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enable Caching', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_CACHE); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_ENABLE_CACHE); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_ENABLE_CACHE); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Enable caching for affiliate links and analytics data', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Improves performance by storing frequently accessed data in cache.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render cache TTL input
     */
    private function render_cache_ttl() {
        $ttl = get_option(Constants::OPTION_CACHE_TTL, 24);
        ?>
        <input name="<?php echo esc_attr(Constants::OPTION_CACHE_TTL); ?>" 
               type="number" 
               id="<?php echo esc_attr(Constants::OPTION_CACHE_TTL); ?>" 
               value="<?php echo esc_attr($ttl); ?>"
               min="1"
               max="168"
               step="1" />
        <p class="description">
            <?php esc_html_e('How long to keep cached data (1-168 hours). Default: 24 hours.', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render enable minification checkbox
     */
    private function render_enable_minification() {
        $enabled = get_option(Constants::OPTION_ENABLE_MINIFICATION, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enable Minification', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_MINIFICATION); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_ENABLE_MINIFICATION); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_ENABLE_MINIFICATION); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Minify CSS and JavaScript files', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Reduces file sizes by removing unnecessary whitespace and comments.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render enable lazy loading checkbox
     */
    private function render_enable_lazy_loading() {
        $enabled = get_option(Constants::OPTION_ENABLE_LAZY_LOADING, '1');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enable Lazy Loading', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_LAZY_LOADING); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_ENABLE_LAZY_LOADING); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_ENABLE_LAZY_LOADING); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Load analytics and stats data only when needed', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Improves initial page load times by deferring heavy data loading.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render preload links checkbox
     */
    private function render_preload_links() {
        $enabled = get_option(Constants::OPTION_PRELOAD_LINKS, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Preload Links', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_PRELOAD_LINKS); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_PRELOAD_LINKS); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_PRELOAD_LINKS); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Preload affiliate destination URLs on hover', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Speeds up navigation by preloading links when users hover over them.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render enable compression checkbox
     */
    private function render_enable_compression() {
        $enabled = get_option(Constants::OPTION_ENABLE_COMPRESSION, '1');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enable GZIP Compression', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_COMPRESSION); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_ENABLE_COMPRESSION); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_ENABLE_COMPRESSION); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Enable GZIP compression for affiliate hub assets', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Compresses files before sending to browsers, reducing transfer times.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render max concurrent requests input
     */
    private function render_max_concurrent_requests() {
        $max_requests = get_option(Constants::OPTION_MAX_CONCURRENT_REQUESTS, 5);
        ?>
        <input name="<?php echo esc_attr(Constants::OPTION_MAX_CONCURRENT_REQUESTS); ?>" 
               type="number" 
               id="<?php echo esc_attr(Constants::OPTION_MAX_CONCURRENT_REQUESTS); ?>" 
               value="<?php echo esc_attr($max_requests); ?>"
               min="1"
               max="20"
               step="1" />
        <p class="description">
            <?php esc_html_e('Maximum concurrent requests for link checking and analytics (1-20). Lower values reduce server load.', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render database optimization checkbox
     */
    private function render_optimize_database() {
        $enabled = get_option(Constants::OPTION_OPTIMIZE_DATABASE, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Database Optimization', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_OPTIMIZE_DATABASE); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_OPTIMIZE_DATABASE); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_OPTIMIZE_DATABASE); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Enable automatic database optimization', 'frumbik-affiliate-hub'); ?>
            </label>
            <p class="description">
                <?php esc_html_e('Automatically optimizes database tables and cleans up old data weekly.', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render performance status information
     */
    private function render_performance_status() {
        // Get current settings for status display
        $cache_enabled = get_option(Constants::OPTION_ENABLE_CACHE, '1');
        $cache_ttl = get_option(Constants::OPTION_CACHE_TTL, 24);
        $minification = get_option(Constants::OPTION_ENABLE_MINIFICATION, '0');
        $lazy_loading = get_option(Constants::OPTION_ENABLE_LAZY_LOADING, '1');
        $compression = get_option(Constants::OPTION_ENABLE_COMPRESSION, '1');
        $max_requests = get_option(Constants::OPTION_MAX_CONCURRENT_REQUESTS, 5);
        
        // Calculate performance score
        $score = 0;
        if ($cache_enabled) $score += 25;
        if ($minification) $score += 20;
        if ($lazy_loading) $score += 20;
        if ($compression) $score += 20;
        if ($max_requests <= 5) $score += 15;
        
        $score_color = $score >= 80 ? '#46b450' : ($score >= 60 ? '#ffb900' : '#dc3232');
        ?>
        <div class="performance-status">
            <div style="margin-bottom: 15px;">
                <strong><?php esc_html_e('Performance Score:', 'frumbik-affiliate-hub'); ?></strong>
                <span style="color: <?php echo esc_attr($score_color); ?>; font-size: 18px; font-weight: bold;">
                    <?php echo esc_html($score); ?>/100
                </span>
            </div>
            
            <ul>
                <li>
                    <strong><?php esc_html_e('Caching:', 'frumbik-affiliate-hub'); ?></strong> 
                    <?php echo wp_kses_post($cache_enabled ? 
                        '<span style="color: #46b450;">✓ ' . esc_html__('Enabled', 'frumbik-affiliate-hub') . '</span>' : 
                        '<span style="color: #dc3232;">✗ ' . esc_html__('Disabled', 'frumbik-affiliate-hub') . '</span>'); ?>
                    <?php if ($cache_enabled): ?>
                        (<?php echo esc_html($cache_ttl); ?> <?php esc_html_e('hours TTL', 'frumbik-affiliate-hub'); ?>)
                    <?php endif; ?>
                </li>
                <li>
                    <strong><?php esc_html_e('Minification:', 'frumbik-affiliate-hub'); ?></strong>
                    <?php echo wp_kses_post($minification ? 
                        '<span style="color: #46b450;">✓ ' . esc_html__('Enabled', 'frumbik-affiliate-hub') . '</span>' : 
                        '<span style="color: #dc3232;">✗ ' . esc_html__('Disabled', 'frumbik-affiliate-hub') . '</span>'); ?>
                </li>
                <li>
                    <strong><?php esc_html_e('Lazy Loading:', 'frumbik-affiliate-hub'); ?></strong>
                    <?php echo wp_kses_post($lazy_loading ? 
                        '<span style="color: #46b450;">✓ ' . esc_html__('Enabled', 'frumbik-affiliate-hub') . '</span>' : 
                        '<span style="color: #dc3232;">✗ ' . esc_html__('Disabled', 'frumbik-affiliate-hub') . '</span>'); ?>
                </li>
                <li>
                    <strong><?php esc_html_e('Compression:', 'frumbik-affiliate-hub'); ?></strong>
                    <?php echo wp_kses_post($compression ? 
                        '<span style="color: #46b450;">✓ ' . esc_html__('Enabled', 'frumbik-affiliate-hub') . '</span>' : 
                        '<span style="color: #dc3232;">✗ ' . esc_html__('Disabled', 'frumbik-affiliate-hub') . '</span>'); ?>
                </li>
                <li>
                    <strong><?php esc_html_e('Max Concurrent Requests:', 'frumbik-affiliate-hub'); ?></strong>
                    <?php echo esc_html($max_requests); ?>
                    <?php if ($max_requests <= 5): ?>
                        <span style="color: #46b450;">(<?php esc_html_e('Optimized', 'frumbik-affiliate-hub'); ?>)</span>
                    <?php else: ?>
                        <span style="color: #ffb900;">(<?php esc_html_e('Consider lowering', 'frumbik-affiliate-hub'); ?>)</span>
                    <?php endif; ?>
                </li>
            </ul>
            
        </div>
        
        <?php
    }

    /**
     * Handle form submission (called by UnifiedSettings)
     */
    public function save($post_data = null) {
        // Verify user permissions
        if ( ! \current_user_can( 'manage_options' ) ) {
            return false;
        }

        // Use provided post data or extract only needed fields from $_POST
        if ($post_data) {
            $data = $post_data;
        } else {
            // Verify nonce for security (defensive check even though UnifiedSettings also verifies)
            if ( ! isset( $_POST['frumbik_settings_nonce'] ) ||
                 ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_performance' ) ) {
                return false;
            }

            // Extract only the specific performance fields we need
            $data = array(
                Constants::OPTION_PERFORMANCE_MONITOR_ENABLED => isset($_POST[Constants::OPTION_PERFORMANCE_MONITOR_ENABLED]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_PERFORMANCE_MONITOR_ENABLED])) : null,
                Constants::OPTION_ENABLE_CACHE => isset($_POST[Constants::OPTION_ENABLE_CACHE]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_CACHE])) : null,
                Constants::OPTION_CACHE_TTL => isset($_POST[Constants::OPTION_CACHE_TTL]) ? intval(\sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_CACHE_TTL]))) : null,
                Constants::OPTION_ENABLE_MINIFICATION => isset($_POST[Constants::OPTION_ENABLE_MINIFICATION]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_MINIFICATION])) : null,
                Constants::OPTION_ENABLE_LAZY_LOADING => isset($_POST[Constants::OPTION_ENABLE_LAZY_LOADING]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_LAZY_LOADING])) : null,
                Constants::OPTION_PRELOAD_LINKS => isset($_POST[Constants::OPTION_PRELOAD_LINKS]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_PRELOAD_LINKS])) : null,
                Constants::OPTION_ENABLE_COMPRESSION => isset($_POST[Constants::OPTION_ENABLE_COMPRESSION]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_COMPRESSION])) : null,
                Constants::OPTION_MAX_CONCURRENT_REQUESTS => isset($_POST[Constants::OPTION_MAX_CONCURRENT_REQUESTS]) ? intval(\sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_MAX_CONCURRENT_REQUESTS]))) : null,
                Constants::OPTION_OPTIMIZE_DATABASE => isset($_POST[Constants::OPTION_OPTIMIZE_DATABASE]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_OPTIMIZE_DATABASE])) : null
            );
        }
        
        // Save Enable/Disable Performance Monitor Module
        if (isset($data[Constants::OPTION_PERFORMANCE_MONITOR_ENABLED])) {
            update_option(Constants::OPTION_PERFORMANCE_MONITOR_ENABLED, '1');
        } else {
            update_option(Constants::OPTION_PERFORMANCE_MONITOR_ENABLED, '0');
        }

        // Save Enable Cache
        if (isset($data[Constants::OPTION_ENABLE_CACHE])) {
            update_option(Constants::OPTION_ENABLE_CACHE, '1');
        } else {
            update_option(Constants::OPTION_ENABLE_CACHE, '0');
        }

        // Save Cache TTL
        if (isset($data[Constants::OPTION_CACHE_TTL])) {
            $ttl = intval($data[Constants::OPTION_CACHE_TTL]);
            $ttl = max(1, min(168, $ttl)); // Clamp between 1 and 168 hours
            update_option(Constants::OPTION_CACHE_TTL, $ttl);
        }

        // Save Enable Minification
        if (isset($data[Constants::OPTION_ENABLE_MINIFICATION])) {
            update_option(Constants::OPTION_ENABLE_MINIFICATION, '1');
        } else {
            update_option(Constants::OPTION_ENABLE_MINIFICATION, '0');
        }

        // Save Enable Lazy Loading
        if (isset($data[Constants::OPTION_ENABLE_LAZY_LOADING])) {
            update_option(Constants::OPTION_ENABLE_LAZY_LOADING, '1');
        } else {
            update_option(Constants::OPTION_ENABLE_LAZY_LOADING, '0');
        }

        // Save Preload Links
        if (isset($data[Constants::OPTION_PRELOAD_LINKS])) {
            update_option(Constants::OPTION_PRELOAD_LINKS, '1');
        } else {
            update_option(Constants::OPTION_PRELOAD_LINKS, '0');
        }

        // Save Enable Compression
        if (isset($data[Constants::OPTION_ENABLE_COMPRESSION])) {
            update_option(Constants::OPTION_ENABLE_COMPRESSION, '1');
        } else {
            update_option(Constants::OPTION_ENABLE_COMPRESSION, '0');
        }

        // Save Max Concurrent Requests
        if (isset($data[Constants::OPTION_MAX_CONCURRENT_REQUESTS])) {
            $max_requests = intval($data[Constants::OPTION_MAX_CONCURRENT_REQUESTS]);
            $max_requests = max(1, min(20, $max_requests)); // Clamp between 1 and 20
            update_option(Constants::OPTION_MAX_CONCURRENT_REQUESTS, $max_requests);
        }

        // Save Optimize Database
        if (isset($data[Constants::OPTION_OPTIMIZE_DATABASE])) {
            update_option(Constants::OPTION_OPTIMIZE_DATABASE, '1');
        } else {
            update_option(Constants::OPTION_OPTIMIZE_DATABASE, '0');
        }
        
        return true;
    }
}


