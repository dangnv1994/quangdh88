<?php
namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\KeywordsAutolinker\Cache;
use Exception;

class AutolinkerTab {
    private $cache;

    public function __construct() {
    }

    /**
     * Get cache instance (lazy loading)
     */
    private function get_cache() {
        if (!$this->cache) {
            $this->cache = new Cache();
        }
        return $this->cache;
    }

    /**
     * Render the Autolinker settings tab
     */
    public function render() {
        ?>
        <div class="autolinker-settings">
            <!-- Note: Form and nonce are handled by UnifiedSettings -->
            <table class="form-table" role="presentation">
                <tbody>
                        
                        <!-- Enable Autolinker -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_ENABLED); ?>">
                                    <?php esc_html_e('Enable Autolinker', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_autolinker(); ?>
                            </td>
                        </tr>
                        
                        <!-- Keyword Limit -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT); ?>">
                                    <?php esc_html_e('Keywords Limit per Page', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_keyword_limit(); ?>
                            </td>
                        </tr>
                        
                        <!-- Random Placement -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT); ?>">
                                    <?php esc_html_e('Random Keyword Placement', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_random_placement(); ?>
                            </td>
                        </tr>
                        
                        <!-- Link in Headings -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS); ?>">
                                    <?php esc_html_e('Enable Links in Headings', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_link_in_headings(); ?>
                            </td>
                        </tr>
                        
                        <!-- Post Types -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_POST_TYPES); ?>">
                                    <?php esc_html_e('Enabled Post Types', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_post_types(); ?>
                            </td>
                        </tr>
                        
                        <!-- Disable on Archive -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE); ?>">
                                    <?php esc_html_e('Disable on Archive Pages', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_disable_archive(); ?>
                            </td>
                        </tr>
                        
                        <!-- Disable on Home -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_HOME); ?>">
                                    <?php esc_html_e('Disable on Home Page', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_disable_home(); ?>
                            </td>
                        </tr>
                        
                        <!-- Enable Feeds -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_ENABLE_FEEDS); ?>">
                                    <?php esc_html_e('Enable in RSS Feeds', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_feeds(); ?>
                            </td>
                        </tr>
                        
                        <!-- Cache Management -->
                        <tr>
                            <th scope="row">
                                <label><?php esc_html_e('Cache Management', 'frumbik-affiliate-hub'); ?></label>
                            </th>
                            <td>
                                <?php $this->render_cache_management(); ?>
                            </td>
                        </tr>
                        
                    </tbody>
                </table>
                <!-- Note: Submit button is handled by UnifiedSettings -->
        </div>
        <?php
    }

    /**
     * Render Enable Autolinker checkbox
     */
    private function render_enable_autolinker() {
        $enabled = get_option(Constants::OPTION_AUTOLINKER_ENABLED, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enable Autolinker', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_ENABLED); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_ENABLED); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_ENABLED); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Automatically convert keywords to affiliate links', 'frumbik-affiliate-hub'); ?>
            </label>
        </fieldset>
        <?php
    }

    /**
     * Render keyword limit input
     */
    private function render_keyword_limit() {
        $limit = get_option(Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT, 5);
        ?>
        <input name="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT); ?>" 
               type="number" 
               id="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT); ?>" 
               value="<?php echo esc_attr($limit); ?>"
               min="1"
               max="50"
               step="1" />
        <p class="description">
            <?php esc_html_e('Maximum number of keywords to link per page (1-50)', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render random placement checkbox
     */
    private function render_random_placement() {
        $enabled = get_option(Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Random Keyword Placement', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Randomize keyword placement instead of first occurrence', 'frumbik-affiliate-hub'); ?>
            </label>
        </fieldset>
        <?php
    }

    /**
     * Render link in headings checkbox
     */
    private function render_link_in_headings() {
        $enabled = get_option(Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enable Links in Headings', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Allow autolinks in headings (H1, H2, H3, etc.)', 'frumbik-affiliate-hub'); ?>
            </label>
        </fieldset>
        <?php
    }

    /**
     * Render post types selection
     */
    private function render_post_types() {
        $selected_types = get_option(Constants::OPTION_AUTOLINKER_POST_TYPES, array('post', 'page'));
        if (!is_array($selected_types)) {
            $selected_types = array('post', 'page');
        }
        
        // Define common post types manually to avoid namespace issues
        $post_types = array(
            'post' => (object) array('name' => 'post', 'label' => 'Posts'),
            'page' => (object) array('name' => 'page', 'label' => 'Pages'),
            'product' => (object) array('name' => 'product', 'label' => 'Products'),
        );
        
        // Try to get actual post types if possible
        // Note: Commented out due to namespace issues
        // if (function_exists('get_post_types')) {
        //     try {
        //         $wp_post_types = \get_post_types(array('public' => true), 'objects');
        //         if ($wp_post_types) {
        //             $post_types = $wp_post_types;
        //         }
        //     } catch (Exception $e) {
        //         // Fall back to default types
        //     }
        // }
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enabled Post Types', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <?php foreach ($post_types as $post_type): ?>
                <label for="autolinker_post_type_<?php echo esc_attr($post_type->name); ?>">
                    <input name="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_POST_TYPES); ?>[]" 
                           type="checkbox" 
                           id="autolinker_post_type_<?php echo esc_attr($post_type->name); ?>" 
                           value="<?php echo esc_attr($post_type->name); ?>" 
                           <?php checked(in_array($post_type->name, $selected_types)); ?> />
                    <?php echo esc_html($post_type->label); ?>
                </label><br>
            <?php endforeach; ?>
            <p class="description">
                <?php esc_html_e('Select post types where autolinker should be active', 'frumbik-affiliate-hub'); ?>
            </p>
        </fieldset>
        <?php
    }

    /**
     * Render disable archive checkbox
     */
    private function render_disable_archive() {
        $disabled = get_option(Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Disable on Archive Pages', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE); ?>" 
                       value="1" 
                       <?php checked($disabled, '1'); ?> />
                <?php esc_html_e('Disable autolinker on archive pages (category, tag, date archives)', 'frumbik-affiliate-hub'); ?>
            </label>
        </fieldset>
        <?php
    }

    /**
     * Render disable home checkbox
     */
    private function render_disable_home() {
        $disabled = get_option(Constants::OPTION_AUTOLINKER_DISABLE_HOME, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Disable on Home Page', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_HOME); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_HOME); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_DISABLE_HOME); ?>" 
                       value="1" 
                       <?php checked($disabled, '1'); ?> />
                <?php esc_html_e('Disable autolinker on home page', 'frumbik-affiliate-hub'); ?>
            </label>
        </fieldset>
        <?php
    }

    /**
     * Render enable feeds checkbox
     */
    private function render_enable_feeds() {
        $enabled = get_option(Constants::OPTION_AUTOLINKER_ENABLE_FEEDS, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Enable in RSS Feeds', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_ENABLE_FEEDS); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_ENABLE_FEEDS); ?>" 
                       type="checkbox" 
                       id="<?php echo esc_attr(Constants::OPTION_AUTOLINKER_ENABLE_FEEDS); ?>" 
                       value="1" 
                       <?php checked($enabled, '1'); ?> />
                <?php esc_html_e('Enable autolinker in RSS feeds', 'frumbik-affiliate-hub'); ?>
            </label>
        </fieldset>
        <?php
    }

    /**
     * Render cache stats (read-only). Stats are cached in a transient to avoid
     * running 4 DB queries on every settings page load.
     */
    private function render_cache_management() {
        $transient_key = 'frumbik_autolinker_cache_stats';
        $cache_stats   = get_transient( $transient_key );
        if ( false === $cache_stats ) {
            try {
                $cache_stats = $this->get_cache()->get_cache_stats();
            } catch ( Exception $e ) {
                $cache_stats = array();
            }
            set_transient( $transient_key, $cache_stats, 5 * MINUTE_IN_SECONDS );
        }

        $total         = isset( $cache_stats['total_keywords'] )      ? absint( $cache_stats['total_keywords'] )      : 0;
        $links         = isset( $cache_stats['links_with_keywords'] ) ? absint( $cache_stats['links_with_keywords'] ) : 0;
        $last_built    = isset( $cache_stats['last_built'] )          ? $cache_stats['last_built']                    : __( 'Never', 'frumbik-affiliate-hub' );
        $size          = isset( $cache_stats['cache_size'] )          ? $cache_stats['cache_size']                    : __( 'Unknown', 'frumbik-affiliate-hub' );
        $needs_rebuild = ! empty( $cache_stats['needs_rebuild'] );
        ?>
        <div class="frumbik-cache-stats">
            <table class="widefat striped" style="max-width:400px;">
                <tbody>
                    <tr>
                        <td><?php esc_html_e( 'Cached keywords:', 'frumbik-affiliate-hub' ); ?></td>
                        <td><strong><?php echo esc_html( $total ); ?></strong></td>
                    </tr>
                    <tr>
                        <td><?php esc_html_e( 'Affiliate links indexed:', 'frumbik-affiliate-hub' ); ?></td>
                        <td><strong><?php echo esc_html( $links ); ?></strong></td>
                    </tr>
                    <tr>
                        <td><?php esc_html_e( 'Last rebuilt:', 'frumbik-affiliate-hub' ); ?></td>
                        <td><strong><?php echo esc_html( $last_built ); ?></strong></td>
                    </tr>
                    <tr>
                        <td><?php esc_html_e( 'Cache size:', 'frumbik-affiliate-hub' ); ?></td>
                        <td><strong><?php echo esc_html( $size ); ?></strong></td>
                    </tr>
                </tbody>
            </table>
            <?php if ( $needs_rebuild ) : ?>
            <div class="notice notice-warning inline" style="margin-top:8px;">
                <p><?php esc_html_e( 'Cache may be out of date. It will be automatically rebuilt on the next admin page load or when a link is saved.', 'frumbik-affiliate-hub' ); ?></p>
            </div>
            <?php endif; ?>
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
                 ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_autolinker' ) ) {
                return false;
            }

            // Extract only the specific autolinker fields we need
            $data = array(
                Constants::OPTION_AUTOLINKER_ENABLED => isset($_POST[Constants::OPTION_AUTOLINKER_ENABLED]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_AUTOLINKER_ENABLED])) : null,
                Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT => isset($_POST[Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT]) ? intval(\sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT]))) : null,
                Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT => isset($_POST[Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT])) : null,
                Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS => isset($_POST[Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS])) : null,
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array values sanitized via array_map('sanitize_text_field').
                Constants::OPTION_AUTOLINKER_POST_TYPES => isset($_POST[Constants::OPTION_AUTOLINKER_POST_TYPES]) && is_array($_POST[Constants::OPTION_AUTOLINKER_POST_TYPES]) ? \array_map('sanitize_text_field', \array_map('wp_unslash', $_POST[Constants::OPTION_AUTOLINKER_POST_TYPES])) : array(),
                Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE => isset($_POST[Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE])) : null,
                Constants::OPTION_AUTOLINKER_DISABLE_HOME => isset($_POST[Constants::OPTION_AUTOLINKER_DISABLE_HOME]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_AUTOLINKER_DISABLE_HOME])) : null,
                Constants::OPTION_AUTOLINKER_ENABLE_FEEDS => isset($_POST[Constants::OPTION_AUTOLINKER_ENABLE_FEEDS]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_AUTOLINKER_ENABLE_FEEDS])) : null
            );
        }
        
        // Save Enable Autolinker
        if (isset($data[Constants::OPTION_AUTOLINKER_ENABLED])) {
            update_option(Constants::OPTION_AUTOLINKER_ENABLED, '1');
        } else {
            update_option(Constants::OPTION_AUTOLINKER_ENABLED, '0');
        }

        // Save Keyword Limit
        if (isset($data[Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT])) {
            $limit = intval($data[Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT]);
            $limit = max(1, min(50, $limit)); // Clamp between 1 and 50
            update_option(Constants::OPTION_AUTOLINKER_KEYWORD_LIMIT, $limit);
        }

        // Save Random Placement
        if (isset($data[Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT])) {
            update_option(Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT, '1');
        } else {
            update_option(Constants::OPTION_AUTOLINKER_RANDOM_PLACEMENT, '0');
        }

        // Save Link in Headings
        if (isset($data[Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS])) {
            update_option(Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS, '1');
        } else {
            update_option(Constants::OPTION_AUTOLINKER_LINK_IN_HEADINGS, '0');
        }

        // Save Post Types
        if (isset($data[Constants::OPTION_AUTOLINKER_POST_TYPES]) && is_array($data[Constants::OPTION_AUTOLINKER_POST_TYPES])) {
            update_option(Constants::OPTION_AUTOLINKER_POST_TYPES, $data[Constants::OPTION_AUTOLINKER_POST_TYPES]);
        } else {
            update_option(Constants::OPTION_AUTOLINKER_POST_TYPES, array());
        }

        // Save Disable Archive
        if (isset($data[Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE])) {
            update_option(Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE, '1');
        } else {
            update_option(Constants::OPTION_AUTOLINKER_DISABLE_ARCHIVE, '0');
        }

        // Save Disable Home
        if (isset($data[Constants::OPTION_AUTOLINKER_DISABLE_HOME])) {
            update_option(Constants::OPTION_AUTOLINKER_DISABLE_HOME, '1');
        } else {
            update_option(Constants::OPTION_AUTOLINKER_DISABLE_HOME, '0');
        }

        // Save Enable Feeds
        if (isset($data[Constants::OPTION_AUTOLINKER_ENABLE_FEEDS])) {
            update_option(Constants::OPTION_AUTOLINKER_ENABLE_FEEDS, '1');
        } else {
            update_option(Constants::OPTION_AUTOLINKER_ENABLE_FEEDS, '0');
        }
        
        return true;
    }
}




