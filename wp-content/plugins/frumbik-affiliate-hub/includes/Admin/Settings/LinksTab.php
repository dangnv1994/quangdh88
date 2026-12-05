<?php
/**
 * Links Settings Tab
 *
 * @package AffiliateHub
 * @subpackage Admin\Settings
 */

namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Links Settings Tab
 */
class LinksTab
{
    /**
     * Constructor
     */
    public function __construct() {
        add_action('admin_enqueue_scripts', array($this, 'enqueue_styles'));
    }

    /**
     * Enqueue admin styles
     */
    public function enqueue_styles() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'frumbik-unified-settings') === false) {
            return;
        }

        $css = '
        .affiliate-hub-tab-content h3 {
            font-size: 14px;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            border-bottom: 2px solid #0073aa;
            padding-bottom: 5px;
        }
        .affiliate-hub-tab-content .form-table th {
            padding-left: 0;
        }
        .affiliate-hub-tab-content code {
            background: #f1f1f1;
            padding: 2px 6px;
            border-radius: 3px;
        }';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
        wp_add_inline_style('wp-admin', $css);
    }

    /**
     * Render the tab content
     */
    public function render()
    {
        $link_prefix = get_option(Constants::OPTION_LINK_PREFIX, 'go');
        $redirect_type = get_option(Constants::OPTION_REDIRECT_TYPE, Constants::REDIRECT_301);
        $enable_stats = get_option(Constants::OPTION_ENABLE_STATS, '1');
        $enable_fast_redirect = get_option(Constants::OPTION_ENABLE_FAST_REDIRECT, '1');
        $nofollow_links = get_option(Constants::OPTION_NOFOLLOW_LINKS, '1');
        $sponsored_links = get_option(Constants::OPTION_SPONSORED_LINKS, '0');
        $tracking_links = get_option(Constants::OPTION_TRACKING_LINKS, '0');
        $open_new_window = get_option(Constants::OPTION_OPEN_NEW_WINDOW, '0');
        $forward_params = get_option(Constants::OPTION_FORWARD_PARAMS, '0');

        ?>
        <div class="affiliate-hub-tab-content">
            <h2><?php esc_html_e('Links Configuration', 'frumbik-affiliate-hub'); ?></h2>
            <p class="description">
                <?php esc_html_e('Configure how your affiliate links behave, including URL structure, redirect types, and link attributes.', 'frumbik-affiliate-hub'); ?>
            </p>

                <table class="form-table" role="presentation">
                    <!-- Link Structure Section -->
                    <tr>
                        <th scope="row" colspan="2">
                            <h3 style="margin: 20px 0 10px 0; color: #1d2327;">
                                <?php esc_html_e('Link Structure', 'frumbik-affiliate-hub'); ?>
                            </h3>
                        </th>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="link_prefix"><?php esc_html_e('Link Prefix', 'frumbik-affiliate-hub'); ?></label>
                        </th>
                        <td>
                            <input type="text" id="link_prefix" name="link_prefix" 
                                   value="<?php echo esc_attr($link_prefix); ?>" 
                                   class="regular-text" />
                            <p class="description">
                                <?php esc_html_e('The prefix used in your affiliate URLs. Example: yoursite.com/[prefix]/link-name', 'frumbik-affiliate-hub'); ?>
                                <br>
                                <strong><?php esc_html_e('Current URL structure:', 'frumbik-affiliate-hub'); ?></strong>
                                <code><?php echo esc_html(home_url('/' . $link_prefix . '/example-link')); ?></code>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <label for="redirect_type"><?php esc_html_e('Redirect Type', 'frumbik-affiliate-hub'); ?></label>
                        </th>
                        <td>
                            <select id="redirect_type" name="redirect_type">
                                <option value="301" <?php selected($redirect_type, '301'); ?>>
                                    <?php esc_html_e('301 Permanent Redirect (Recommended)', 'frumbik-affiliate-hub'); ?>
                                </option>
                                <option value="302" <?php selected($redirect_type, '302'); ?>>
                                    <?php esc_html_e('302 Temporary Redirect', 'frumbik-affiliate-hub'); ?>
                                </option>
                                <option value="307" <?php selected($redirect_type, '307'); ?>>
                                    <?php esc_html_e('307 Temporary Redirect (Strict)', 'frumbik-affiliate-hub'); ?>
                                </option>
                            </select>
                            <p class="description">
                                <?php esc_html_e('301 redirects are permanent and help with SEO. Use 302/307 for temporary campaigns.', 'frumbik-affiliate-hub'); ?>
                            </p>
                        </td>
                    </tr>

                    <!-- Performance Section -->
                    <tr>
                        <th scope="row" colspan="2">
                            <h3 style="margin: 30px 0 10px 0; color: #1d2327;">
                                <?php esc_html_e('Performance & Tracking', 'frumbik-affiliate-hub'); ?>
                            </h3>
                        </th>
                    </tr>

                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Click Statistics', 'frumbik-affiliate-hub'); ?>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" name="enable_stats" value="1" 
                                       <?php checked($enable_stats, '1'); ?> />
                                <?php esc_html_e('Enable click tracking and statistics', 'frumbik-affiliate-hub'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Track clicks, visitor data, and generate analytics reports.', 'frumbik-affiliate-hub'); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Fast Redirect', 'frumbik-affiliate-hub'); ?>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" name="enable_fast_redirect" value="1" 
                                       <?php checked($enable_fast_redirect, '1'); ?> />
                                <?php esc_html_e('Enable optimized redirect performance', 'frumbik-affiliate-hub'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Reduces server processing time for faster redirects. Recommended for high-traffic sites.', 'frumbik-affiliate-hub'); ?>
                            </p>
                        </td>
                    </tr>

                    <!-- SEO & Link Attributes Section -->
                    <tr>
                        <th scope="row" colspan="2">
                            <h3 style="margin: 30px 0 10px 0; color: #1d2327;">
                                <?php esc_html_e('SEO & Link Attributes', 'frumbik-affiliate-hub'); ?>
                            </h3>
                        </th>
                    </tr>

                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Link Attributes', 'frumbik-affiliate-hub'); ?>
                        </th>
                        <td>
                            <fieldset>
                                <label>
                                    <input type="checkbox" name="nofollow_links" value="1" 
                                           <?php checked($nofollow_links, '1'); ?> />
                                    <?php esc_html_e('Add rel="nofollow" to affiliate links', 'frumbik-affiliate-hub'); ?>
                                </label>
                                <br><br>
                                <label>
                                    <input type="checkbox" name="sponsored_links" value="1" 
                                           <?php checked($sponsored_links, '1'); ?> />
                                    <?php esc_html_e('Add rel="sponsored" to affiliate links', 'frumbik-affiliate-hub'); ?>
                                </label>
                                <br><br>
                                <label>
                                    <input type="checkbox" name="tracking_links" value="1" 
                                           <?php checked($tracking_links, '1'); ?> />
                                    <?php esc_html_e('Add rel="ugc" for user-generated content', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </fieldset>
                            <p class="description">
                                <?php esc_html_e('These attributes help search engines understand the nature of your links. "sponsored" is recommended for affiliate links.', 'frumbik-affiliate-hub'); ?>
                            </p>
                        </td>
                    </tr>

                    <!-- User Experience Section -->
                    <tr>
                        <th scope="row" colspan="2">
                            <h3 style="margin: 30px 0 10px 0; color: #1d2327;">
                                <?php esc_html_e('User Experience', 'frumbik-affiliate-hub'); ?>
                            </h3>
                        </th>
                    </tr>

                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Link Behavior', 'frumbik-affiliate-hub'); ?>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" name="open_new_window" value="1"
                                       <?php checked($open_new_window, '1'); ?> />
                                <?php esc_html_e('Open affiliate links in new window/tab', 'frumbik-affiliate-hub'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Keeps visitors on your site while opening affiliate destinations in new tabs.', 'frumbik-affiliate-hub'); ?>
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <th scope="row">
                            <?php esc_html_e('Parameter Forwarding', 'frumbik-affiliate-hub'); ?>
                        </th>
                        <td>
                            <label>
                                <input type="checkbox" name="forward_params" value="1"
                                       <?php checked($forward_params, '1'); ?> />
                                <?php esc_html_e('Forward query parameters to destination URLs', 'frumbik-affiliate-hub'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('When enabled, query parameters from the cloaked link (e.g. UTM tags) are appended to the destination URL. Sensitive WordPress parameters are automatically excluded. Can be overridden per link.', 'frumbik-affiliate-hub'); ?>
                            </p>
                        </td>
                    </tr>
                </table>

                <div style="margin-top: 30px; padding-top: 20px; border-top: 1px solid #ddd;">
                    <?php submit_button(__('Save Links Settings', 'frumbik-affiliate-hub'), 'primary', 'submit', false); ?>
                    <span style="margin-left: 15px; color: #666;">
                        <?php esc_html_e('Changes will affect all affiliate links immediately.', 'frumbik-affiliate-hub'); ?>
                    </span>
                </div>
        </div>
        <?php
    }

    /**
     * Save settings (public method for UnifiedSettings)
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
                 ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_links' ) ) {
                return false;
            }

            // Extract only the specific links fields we need
            $data = array(
                'link_prefix' => isset($_POST['link_prefix']) ? \sanitize_title(\wp_unslash($_POST['link_prefix'])) : null,
                'redirect_type' => isset($_POST['redirect_type']) ? \sanitize_text_field(\wp_unslash($_POST['redirect_type'])) : null,
                'enable_stats' => isset($_POST['enable_stats']) ? \sanitize_text_field(\wp_unslash($_POST['enable_stats'])) : null,
                'enable_fast_redirect' => isset($_POST['enable_fast_redirect']) ? \sanitize_text_field(\wp_unslash($_POST['enable_fast_redirect'])) : null,
                'nofollow_links' => isset($_POST['nofollow_links']) ? \sanitize_text_field(\wp_unslash($_POST['nofollow_links'])) : null,
                'sponsored_links' => isset($_POST['sponsored_links']) ? \sanitize_text_field(\wp_unslash($_POST['sponsored_links'])) : null,
                'tracking_links' => isset($_POST['tracking_links']) ? \sanitize_text_field(\wp_unslash($_POST['tracking_links'])) : null,
                'open_new_window' => isset($_POST['open_new_window']) ? \sanitize_text_field(\wp_unslash($_POST['open_new_window'])) : null,
                'forward_params' => isset($_POST['forward_params']) ? \sanitize_text_field(\wp_unslash($_POST['forward_params'])) : null
            );
        }
        
        try {
            // Save link structure settings
            $link_prefix = $data['link_prefix'] ?? 'go';
            $old_prefix  = get_option(Constants::OPTION_LINK_PREFIX, 'go');
            update_option(Constants::OPTION_LINK_PREFIX, $link_prefix);

            // A changed prefix invalidates the rewrite rules — schedule the
            // deferred flush (consumed on the next admin_init by
            // Plugin::process_deferred_rewrite_flush) and drop the cached
            // prefix whitelist used by FastRedirect.
            if ($old_prefix !== $link_prefix) {
                set_transient('frumbik_flush_rewrite_rules', true, HOUR_IN_SECONDS);
                wp_cache_delete('frumbik_enabled_prefixes', 'frumbik_fast');
            }

            $redirect_type = in_array($data['redirect_type'] ?? '', ['301', '302', '307']) 
                ? $data['redirect_type'] 
                : '301';
            update_option(Constants::OPTION_REDIRECT_TYPE, $redirect_type);

            // Save checkbox settings
            $checkboxes = [
                Constants::OPTION_ENABLE_STATS => 'enable_stats',
                Constants::OPTION_ENABLE_FAST_REDIRECT => 'enable_fast_redirect', 
                Constants::OPTION_NOFOLLOW_LINKS => 'nofollow_links',
                Constants::OPTION_SPONSORED_LINKS => 'sponsored_links',
                Constants::OPTION_TRACKING_LINKS => 'tracking_links',
                Constants::OPTION_OPEN_NEW_WINDOW => 'open_new_window',
                Constants::OPTION_FORWARD_PARAMS => 'forward_params'
            ];

            foreach ($checkboxes as $option_name => $post_field) {
                $value = isset($data[$post_field]) && $data[$post_field] == '1' ? '1' : '0';
                update_option($option_name, $value);
            }
            
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }

}
