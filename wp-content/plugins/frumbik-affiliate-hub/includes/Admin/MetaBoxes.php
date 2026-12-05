<?php

namespace Frumbik\AffiliateHub\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Meta Boxes for Affiliate Links
 *
 * @package AffiliateHub
 * @subpackage Admin
 */

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Models\AffiliateLink;

/**
 * MetaBoxes class
 */
class MetaBoxes {
    
    /**
     * Constructor
     */
    public function __construct() {
        // Skip initialization if safe mode is active
        if (get_option('frumbik_safe_mode', false)) {
            return;
        }
        
        add_action('add_meta_boxes', array($this, 'add_meta_boxes'));
        add_action('save_post', array($this, 'save_meta_boxes'), 5, 1); // Higher priority
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
    }
    
    /**
     * Add meta boxes
     */
    public function add_meta_boxes() {
        add_meta_box(
            'frumbik-link-details',
            __('Link Details', 'frumbik-affiliate-hub'),
            array($this, 'link_details_meta_box'),
            Constants::POST_TYPE_AFFILIATE_LINK,
            'normal',
            'high'
        );
        
        add_meta_box(
            'frumbik-link-options',
            __('Link Options', 'frumbik-affiliate-hub'),
            array($this, 'link_options_meta_box'),
            Constants::POST_TYPE_AFFILIATE_LINK,
            'side',
            'default'
        );
        
        add_meta_box(
            'frumbik-link-stats',
            __('Analytics', 'frumbik-affiliate-hub'),
            array($this, 'link_stats_meta_box'),
            Constants::POST_TYPE_AFFILIATE_LINK,
            'side',
            'default'
        );
        
        // Destination rules (2.4.0): expiration, geo-targeting, A/B rotation
        add_meta_box(
            'frumbik-link-rules',
            __('Destination Rules', 'frumbik-affiliate-hub'),
            array($this, 'link_rules_meta_box'),
            Constants::POST_TYPE_AFFILIATE_LINK,
            'normal',
            'default'
        );

        // Keywords meta box — always visible, regardless of module state
        add_meta_box(
            'frumbik-autolinker-keywords',
            __('Autolink Keywords', 'frumbik-affiliate-hub'),
            array($this, 'autolinker_keywords_meta_box'),
            Constants::POST_TYPE_AFFILIATE_LINK,
            'normal',
            'default'
        );
    }

    /**
     * Destination Rules meta box: expiration, geo rules, A/B variants.
     *
     * Relies on the shared 'frumbik_meta_box' nonce printed by
     * link_details_meta_box().
     *
     * @param \WP_Post $post The link being edited.
     */
    public function link_rules_meta_box($post) {
        // --- Expiration ---------------------------------------------------
        $expire_raw    = get_post_meta($post->ID, Constants::META_LINK_EXPIRE, true);
        $expire_value  = '';
        if ('' !== $expire_raw && null !== $expire_raw) {
            // Normalize whatever is stored (incl. BetterLinks imports) into
            // the datetime-local input format.
            $expire_ts = strtotime((string) $expire_raw);
            if ($expire_ts) {
                $expire_value = gmdate('Y-m-d\TH:i', $expire_ts);
            }
        }
        $expire_action = get_post_meta($post->ID, Constants::META_EXPIRE_ACTION, true);
        if (!in_array($expire_action, array('404', 'redirect', 'unpublish'), true)) {
            $expire_action = '404';
        }
        $expire_url = get_post_meta($post->ID, Constants::META_EXPIRE_URL, true);

        // --- Geo rules ----------------------------------------------------
        $geo_rules = get_post_meta($post->ID, Constants::META_GEO_RULES, true);
        if (!is_array($geo_rules)) {
            $geo_rules = array();
        }

        $countries = array();
        $plugin    = \Frumbik\AffiliateHub\Core\Plugin::get_instance();
        $geo_module = ($plugin && isset($plugin->modules)) ? $plugin->modules->get_module('GeoLocation') : null;
        if ($geo_module instanceof \Frumbik\AffiliateHub\Modules\GeoLocation) {
            $countries = $geo_module->get_country_choices();
        }

        // --- A/B variants -------------------------------------------------
        $ab_variants = get_post_meta($post->ID, Constants::META_AB_VARIANTS, true);
        if (!is_array($ab_variants)) {
            $ab_variants = array();
        }

        ?>
        <div class="frumbik-link-rules">

            <h4 style="margin-bottom:4px;"><?php esc_html_e('Link Expiration', 'frumbik-affiliate-hub'); ?></h4>
            <p style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:0;">
                <label>
                    <?php esc_html_e('Expires at:', 'frumbik-affiliate-hub'); ?>
                    <input type="datetime-local" name="frumbik_link_expire" value="<?php echo esc_attr($expire_value); ?>" />
                </label>
                <label>
                    <?php esc_html_e('When expired:', 'frumbik-affiliate-hub'); ?>
                    <select name="frumbik_expire_action" id="frumbik-expire-action">
                        <option value="404" <?php selected($expire_action, '404'); ?>><?php esc_html_e('Show 404 page', 'frumbik-affiliate-hub'); ?></option>
                        <option value="redirect" <?php selected($expire_action, 'redirect'); ?>><?php esc_html_e('Redirect to another URL', 'frumbik-affiliate-hub'); ?></option>
                        <option value="unpublish" <?php selected($expire_action, 'unpublish'); ?>><?php esc_html_e('Unpublish the link (draft)', 'frumbik-affiliate-hub'); ?></option>
                    </select>
                </label>
                <label id="frumbik-expire-url-wrap" style="<?php echo ('redirect' === $expire_action) ? '' : 'display:none;'; ?>flex:1;min-width:260px;">
                    <?php esc_html_e('Fallback URL:', 'frumbik-affiliate-hub'); ?>
                    <input type="url" name="frumbik_expire_url" value="<?php echo esc_attr($expire_url); ?>" placeholder="https://" style="width:100%;" />
                </label>
            </p>
            <p class="description"><?php esc_html_e('Leave the date empty to never expire. Times use the site timezone.', 'frumbik-affiliate-hub'); ?></p>

            <hr />

            <h4 style="margin-bottom:4px;"><?php esc_html_e('Geo Rules', 'frumbik-affiliate-hub'); ?></h4>
            <p class="description" style="margin-top:0;">
                <?php esc_html_e('Send visitors from specific countries to alternative destinations. Everyone else gets the main Destination URL. Links with geo rules always redirect with 302 (a cached 301 would pin the first destination in the browser).', 'frumbik-affiliate-hub'); ?>
            </p>
            <?php if (empty($countries)) : ?>
                <p class="description" style="color:#d63638;">
                    <?php esc_html_e('GeoLocation module unavailable — enter two-letter country codes (e.g. DE, US) manually.', 'frumbik-affiliate-hub'); ?>
                </p>
            <?php endif; ?>
            <?php
            $geo_status_ok = false;
            if ($geo_module instanceof \Frumbik\AffiliateHub\Modules\GeoLocation) {
                $mm = $geo_module->get_maxmind_manager();
                $geo_status_ok = $mm && $mm->is_database_available();
            }
            if (!$geo_status_ok) :
            ?>
                <p class="description" style="color:#dba617;">
                    <?php
                    printf(
                        /* translators: %s: link to the geolocation settings tab */
                        esc_html__('The local MaxMind database is not installed — geo rules will fall back to the main destination for most visitors. Download it under %s.', 'frumbik-affiliate-hub'),
                        '<a href="' . esc_url(admin_url('admin.php?page=frumbik-unified-settings&tab=geolocation')) . '">' . esc_html__('Settings → Geolocation', 'frumbik-affiliate-hub') . '</a>'
                    );
                    ?>
                </p>
            <?php endif; ?>

            <div id="frumbik-geo-rules">
                <?php
                $geo_render = $geo_rules;
                if (empty($geo_render)) {
                    $geo_render[] = array('country' => '', 'url' => '');
                }
                foreach ($geo_render as $rule) :
                    $rule_country = isset($rule['country']) ? strtoupper((string) $rule['country']) : '';
                    $rule_url     = isset($rule['url']) ? (string) $rule['url'] : '';
                ?>
                <div class="frumbik-geo-rule" style="display:flex;gap:8px;margin-bottom:6px;align-items:center;">
                    <?php if (!empty($countries)) : ?>
                        <select name="geo_rules_country[]" style="width:220px;">
                            <option value=""><?php esc_html_e('— Select country —', 'frumbik-affiliate-hub'); ?></option>
                            <?php foreach ($countries as $code => $name) : ?>
                                <option value="<?php echo esc_attr($code); ?>" <?php selected($rule_country, $code); ?>><?php echo esc_html($name . ' (' . $code . ')'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else : ?>
                        <input type="text" name="geo_rules_country[]" value="<?php echo esc_attr($rule_country); ?>" maxlength="2" placeholder="DE" style="width:70px;text-transform:uppercase;" />
                    <?php endif; ?>
                    <input type="url" name="geo_rules_url[]" value="<?php echo esc_attr($rule_url); ?>" placeholder="https://" style="flex:1;" />
                    <button type="button" class="button frumbik-remove-geo-rule" aria-label="<?php esc_attr_e('Remove rule', 'frumbik-affiliate-hub'); ?>">&times;</button>
                </div>
                <?php endforeach; ?>
            </div>
            <p><button type="button" class="button" id="frumbik-add-geo-rule"><?php esc_html_e('+ Add geo rule', 'frumbik-affiliate-hub'); ?></button></p>

            <hr />

            <h4 style="margin-bottom:4px;"><?php esc_html_e('A/B Testing', 'frumbik-affiliate-hub'); ?></h4>
            <p class="description" style="margin-top:0;">
                <?php esc_html_e('Rotate between destination URLs by weight. Needs at least two rows to activate; the main Destination URL is then ignored (use it as row A if you want to keep it in the test). Variants are labeled A, B, C… by row order — reordering rows reassigns labels in the report. When a geo rule matches, it wins over the A/B split.', 'frumbik-affiliate-hub'); ?>
            </p>
            <div id="frumbik-ab-variants">
                <?php
                $ab_render = $ab_variants;
                if (empty($ab_render)) {
                    $ab_render[] = array('url' => '', 'weight' => 50);
                }
                foreach ($ab_render as $i => $variant) :
                    $variant_url    = isset($variant['url']) ? (string) $variant['url'] : '';
                    $variant_weight = isset($variant['weight']) ? (int) $variant['weight'] : 50;
                ?>
                <div class="frumbik-ab-variant" style="display:flex;gap:8px;margin-bottom:6px;align-items:center;">
                    <span class="frumbik-ab-label" style="font-weight:bold;width:18px;"><?php echo esc_html(chr(65 + min($i, 25))); ?></span>
                    <input type="url" name="ab_urls[]" value="<?php echo esc_attr($variant_url); ?>" placeholder="https://" style="flex:1;" />
                    <label><?php esc_html_e('Weight:', 'frumbik-affiliate-hub'); ?>
                        <input type="number" name="ab_weights[]" value="<?php echo esc_attr($variant_weight); ?>" min="1" max="100" style="width:70px;" />
                    </label>
                    <button type="button" class="button frumbik-remove-ab-variant" aria-label="<?php esc_attr_e('Remove variant', 'frumbik-affiliate-hub'); ?>">&times;</button>
                </div>
                <?php endforeach; ?>
            </div>
            <p><button type="button" class="button" id="frumbik-add-ab-variant"><?php esc_html_e('+ Add variant', 'frumbik-affiliate-hub'); ?></button></p>
        </div>
        <?php

        $script = '
        jQuery(function($) {
            $("#frumbik-expire-action").on("change", function() {
                $("#frumbik-expire-url-wrap").toggle($(this).val() === "redirect");
            });

            function relabelVariants() {
                $("#frumbik-ab-variants .frumbik-ab-variant").each(function(i) {
                    $(this).find(".frumbik-ab-label").text(String.fromCharCode(65 + Math.min(i, 25)));
                });
            }

            $("#frumbik-add-geo-rule").on("click", function() {
                var $row = $("#frumbik-geo-rules .frumbik-geo-rule").first().clone();
                $row.find("input").val("");
                $row.find("select").prop("selectedIndex", 0);
                $("#frumbik-geo-rules").append($row);
            });
            $("#frumbik-geo-rules").on("click", ".frumbik-remove-geo-rule", function() {
                var $rows = $("#frumbik-geo-rules .frumbik-geo-rule");
                if ($rows.length > 1) {
                    $(this).closest(".frumbik-geo-rule").remove();
                } else {
                    $rows.first().find("input").val("");
                    $rows.first().find("select").prop("selectedIndex", 0);
                }
            });

            $("#frumbik-add-ab-variant").on("click", function() {
                var $row = $("#frumbik-ab-variants .frumbik-ab-variant").first().clone();
                $row.find("input[type=url]").val("");
                $row.find("input[type=number]").val(50);
                $("#frumbik-ab-variants").append($row);
                relabelVariants();
            });
            $("#frumbik-ab-variants").on("click", ".frumbik-remove-ab-variant", function() {
                var $rows = $("#frumbik-ab-variants .frumbik-ab-variant");
                if ($rows.length > 1) {
                    $(this).closest(".frumbik-ab-variant").remove();
                } else {
                    $rows.first().find("input[type=url]").val("");
                    $rows.first().find("input[type=number]").val(50);
                }
                relabelVariants();
            });
        });';
        wp_add_inline_script('frumbik-metaboxes-inline', $script);
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_scripts($hook_suffix) {
        global $post_type;

        // Only load on affiliate link edit pages
        if ($post_type !== Constants::POST_TYPE_AFFILIATE_LINK) {
            return;
        }

        // Register the inline script handle
        wp_register_script('frumbik-metaboxes-inline', false, array( 'jquery' ), FRUMBIK_VERSION, true);
        wp_enqueue_script('frumbik-metaboxes-inline');

        // Add inline styles for slug container
        $css = '
        .affiliate-hub-slug-container {
            display: flex;
            align-items: center;
            gap: 0;
        }
        .slug-prefix, .slug-suffix {
            background: #f1f1f1;
            border: 1px solid #ddd;
            padding: 3px 8px;
            color: #666;
            font-family: monospace;
        }
        .slug-prefix {
            border-right: none;
            border-radius: 4px 0 0 4px;
        }
        .slug-suffix {
            border-left: none;
            border-radius: 0 4px 4px 0;
        }
        #link_slug {
            border-radius: 0;
            border-left: none;
            border-right: none;
            font-family: monospace;
        }
        #slug-validation .validation-message {
            font-size: 12px;
            padding: 2px 0;
        }
        .validation-available { color: #46b450; }
        .validation-unavailable { color: #dc3232; }
        .validation-checking { color: #0073aa; }
        .validation-suggestion { color: #ffb900; }

        .affiliate-hub-stats .click-count {
            font-size: 18px;
            font-weight: bold;
            color: #0073aa;
        }';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
        wp_add_inline_style('wp-admin', $css);

        // Autolinker keywords meta box assets — always load on affiliate link edit screens
        if ( ! \wp_script_is( 'frumbik-autolinker-admin', 'enqueued' ) ) {
            \wp_enqueue_script( 'jquery-ui-sortable' );

            \wp_enqueue_style(
                'frumbik-autolinker-admin',
                FRUMBIK_URL . 'assets/css/autolinker-admin.css',
                array(),
                FRUMBIK_VERSION
            );

            \wp_enqueue_script(
                'frumbik-autolinker-admin',
                FRUMBIK_URL . 'assets/js/autolinker-admin.js',
                array( 'jquery', 'jquery-ui-sortable' ),
                FRUMBIK_VERSION,
                true
            );

            \wp_localize_script(
                'frumbik-autolinker-admin',
                'frumbikAutolinker',
                array(
                    'ajaxUrl' => \admin_url( 'admin-ajax.php' ),
                    'nonce'   => \wp_create_nonce( 'frumbik_admin_nonce' ),
                    'strings' => array(
                        'enterKeyword' => \esc_html__( 'Enter keyword', 'frumbik-affiliate-hub' ),
                    ),
                )
            );
        }
    }
    
    /**
     * Link details meta box
     */
    public function link_details_meta_box($post) {
        wp_nonce_field('frumbik_meta_box', 'frumbik_meta_box_nonce');
        
        $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post->ID);
        $destination_url = $affiliate_link->get_destination_url();
        $link_slug = $affiliate_link->get_slug();
        $global_prefix = get_option(Constants::OPTION_LINK_PREFIX, 'go');
        
        // Check if this link has a custom prefix saved
        $custom_prefix = get_post_meta($post->ID, '_frumbik_custom_prefix', true);
        
        // For new posts, check if meta exists. For existing posts that were saved with the new system,
        // the meta key will exist even if the value is empty string (no prefix)
        $meta_all = get_post_meta($post->ID, '_frumbik_custom_prefix');
        $has_custom_setting = !empty($meta_all); // Meta key exists
        
        // Determine the display value for the input field
        if ($has_custom_setting) {
            // This link was saved with the new system - respect saved prefix (even if empty)
            if ($custom_prefix === '') {
                $display_value = $link_slug; // No prefix
            } else {
                $display_value = $custom_prefix . '/' . $link_slug;
            }
        } else if ($link_slug) {
            // Old link or first edit - use global prefix for backward compatibility
            $display_value = $global_prefix . '/' . $link_slug;
        } else {
            // New link - start with global prefix (if exists)
            $display_value = $global_prefix ? $global_prefix . '/' : '';
        }
        
        $home_url = trailingslashit(home_url());
        ?>
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="destination_url"><?php esc_html_e('Destination URL', 'frumbik-affiliate-hub'); ?></label>
                </th>
                <td>
                    <input type="url" id="destination_url" name="destination_url" value="<?php echo esc_attr($destination_url); ?>" class="large-text" required />
                    <p class="description"><?php esc_html_e('The URL where visitors will be redirected when they click your affiliate link.', 'frumbik-affiliate-hub'); ?></p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label for="link_slug"><?php esc_html_e('Link Slug', 'frumbik-affiliate-hub'); ?></label>
                </th>
                <td>
                    <div class="affiliate-hub-slug-container">
                        <span class="slug-prefix"><?php echo esc_html($home_url); ?></span>
                        <input type="text" id="link_slug" name="link_slug" 
                               value="<?php echo esc_attr($display_value); ?>" 
                               class="regular-text" 
                               placeholder="<?php echo esc_attr($global_prefix ? $global_prefix . '/link-name' : 'link-name'); ?>" />
                        <span class="slug-suffix">/</span>
                        <button type="button" class="button button-small" id="generate-slug-btn" style="margin-left: 10px;">
                            <?php esc_html_e('Generate from title', 'frumbik-affiliate-hub'); ?>
                        </button>
                    </div>
                    <div id="slug-validation" style="margin-top: 5px;"></div>
                    <p class="description">
                        <?php esc_html_e('Enter the complete path for your affiliate link. You can modify or remove the prefix as needed.', 'frumbik-affiliate-hub'); ?>
                        <br>
                        <?php esc_html_e('Examples:', 'frumbik-affiliate-hub'); ?>
                        <br>
                        • <code><?php echo esc_html($global_prefix); ?>/amazon-product</code> - <?php esc_html_e('Using default prefix', 'frumbik-affiliate-hub'); ?>
                        <br>
                        • <code>shop/amazon-product</code> - <?php esc_html_e('Using custom prefix', 'frumbik-affiliate-hub'); ?>
                        <br>
                        • <code>amazon-product</code> - <?php esc_html_e('No prefix', 'frumbik-affiliate-hub'); ?>
                        <br>
                        <?php esc_html_e('Final URL will be:', 'frumbik-affiliate-hub'); ?> <code><?php echo esc_html($home_url); ?>[your-input]/</code>
                    </p>
                </td>
            </tr>
            <tr>
                <th scope="row">
                    <label><?php esc_html_e('Generated Cloaked URL', 'frumbik-affiliate-hub'); ?></label>
                </th>
                <td>
                    <input type="url" id="cloaked_url_preview" class="large-text" readonly style="background-color: #f9f9f9;" />
                    <p class="description"><?php esc_html_e('This is your final cloaked URL that will be generated based on the slug above.', 'frumbik-affiliate-hub'); ?></p>
                    
                    <div id="cloaked-url-actions" style="margin-top: 10px;">
                        <button type="button" class="button button-secondary" id="test-link-btn" style="display: none;" 
                                title="<?php esc_attr_e('Test the link (for unpublished posts: tests destination URL directly)', 'frumbik-affiliate-hub'); ?>">
                            <?php esc_html_e('Test Link', 'frumbik-affiliate-hub'); ?>
                        </button>
                        <button type="button" class="button button-secondary" id="copy-url-btn" style="display: none;">
                            <?php esc_html_e('Copy URL', 'frumbik-affiliate-hub'); ?>
                        </button>
                        <button type="button" class="button button-secondary affiliate-hub-qr-btn"
                                id="generate-qr-btn"
                                style="display: none;"
                                data-url=""
                                data-title="<?php echo esc_attr( $post->post_title ); ?>">
                            <span class="dashicons dashicons-smartphone" style="vertical-align: text-bottom;"></span>
                            <?php esc_html_e( 'QR Code', 'frumbik-affiliate-hub' ); ?>
                        </button>
                        <span id="copy-success" style="color: green; margin-left: 10px; display: none;">
                            <?php esc_html_e('Copied!', 'frumbik-affiliate-hub'); ?>
                        </span>
                    </div>
                    
                    <p class="description" style="margin-top: 10px; color: #666;">
                        <strong><?php esc_html_e('Note:', 'frumbik-affiliate-hub'); ?></strong> 
                        <?php esc_html_e('Test Link will open the destination URL directly until this post is published and the cloaked URL is active.', 'frumbik-affiliate-hub'); ?>
                    </p>
                </td>
            </tr>
        </table>

        <?php
        
        // Add inline script for meta box functionality
        $script = "
        jQuery(document).ready(function($) {
            var \$slugField = $('#link_slug');
            var \$previewField = $('#cloaked_url_preview');
            var \$testBtn = $('#test-link-btn');
            var \$copyBtn = $('#copy-url-btn');
            var \$validation = $('#slug-validation');
            var \$generateBtn = $('#generate-slug-btn');
            var \$titleField = $('#title');
            var linkPrefix = " . wp_json_encode($global_prefix) . ";
            var homeUrl = " . wp_json_encode($home_url) . ";
            var currentPostId = " . intval($post->ID) . ";
            
            // Function to generate slug from title
            function generateSlugFromTitle(title) {
                var slug = title
                    .toLowerCase()
                    .trim()
                    // Replace Polish characters
                    .replace(/ą/g, 'a').replace(/ć/g, 'c').replace(/ę/g, 'e')
                    .replace(/ł/g, 'l').replace(/ń/g, 'n').replace(/ó/g, 'o')
                    .replace(/ś/g, 's').replace(/ź/g, 'z').replace(/ż/g, 'z')
                    // Replace German characters
                    .replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue')
                    .replace(/ß/g, 'ss')
                    // Replace Spanish characters
                    .replace(/ñ/g, 'n').replace(/á/g, 'a').replace(/é/g, 'e')
                    .replace(/í/g, 'i').replace(/ó/g, 'o').replace(/ú/g, 'u')
                    // Remove other special characters
                    .replace(/[^\w\s-]/g, '')
                    // Replace spaces with hyphens
                    .replace(/\s+/g, '-')
                    // Replace multiple hyphens with single hyphen
                    .replace(/-+/g, '-')
                    // Remove leading/trailing hyphens
                    .replace(/^-|-$/g, '');
                
                // Check if user has already customized the prefix
                var currentValue = \$slugField.val().trim();
                var currentPrefix = '';
                
                if (currentValue && currentValue !== linkPrefix + '/') {
                    // User has custom content, try to preserve their prefix
                    var parsed = parseCombinedSlug(currentValue);
                    if (parsed.prefix) {
                        currentPrefix = parsed.prefix;
                    }
                }
                
                // Use custom prefix if exists, otherwise default
                var finalPrefix = currentPrefix || linkPrefix;
                
                if (finalPrefix) {
                    return finalPrefix + '/' + slug;
                } else {
                    return slug; // No prefix
                }
            }
            
            // Function to extract prefix and slug from combined input
            function parseCombinedSlug(combined) {
                if (!combined) return { prefix: '', slug: '' };
                
                // Find the last slash to split prefix and slug
                var lastSlashIndex = combined.lastIndexOf('/');
                
                if (lastSlashIndex === -1) {
                    // No slash found, treat entire string as slug
                    return { prefix: '', slug: combined };
                }
                
                var prefix = combined.substring(0, lastSlashIndex);
                var slug = combined.substring(lastSlashIndex + 1);
                
                return { prefix: prefix, slug: slug };
            }
            
            // Function to sanitize slug part only
            function sanitizeSlugPart(slug) {
                return slug
                    .toLowerCase()
                    .replace(/[^a-z0-9\-]/g, '-')
                    .replace(/-+/g, '-')
                    .replace(/^-|-$/g, '');
            }
            
            // Function to sanitize combined input while preserving custom prefix
            function sanitizeCombinedSlug(value) {
                if (!value) return '';
                
                var parsed = parseCombinedSlug(value);
                var sanitizedSlug = sanitizeSlugPart(parsed.slug);
                
                // Allow completely custom format - no restrictions
                if (parsed.prefix === '') {
                    return sanitizedSlug;
                }
                
                // Sanitize prefix part too (allow letters, numbers, hyphens)
                var sanitizedPrefix = parsed.prefix
                    .toLowerCase()
                    .replace(/[^a-z0-9\-]/g, '-')
                    .replace(/-+/g, '-')
                    .replace(/^-|-$/g, '');
                
                return sanitizedPrefix + '/' + sanitizedSlug;
            }
            
            // Function to update preview URL
            function updatePreview() {
                var combinedValue = \$slugField.val().trim();

                if (combinedValue) {
                    var fullUrl = homeUrl + combinedValue + '/';
                    \$previewField.val(fullUrl);
                    \$testBtn.show().attr('data-url', fullUrl);
                    \$copyBtn.show().attr('data-url', fullUrl);
                    $('#generate-qr-btn').show().data('url', fullUrl);

                    // Extract slug for validation
                    var parsed = parseCombinedSlug(combinedValue);
                    if (parsed.slug) {
                        validateSlug(parsed.slug);
                    }
                } else {
                    \$previewField.val('');
                    \$testBtn.hide();
                    \$copyBtn.hide();
                    $('#generate-qr-btn').hide();
                    \$validation.html('');
                }
            }
            
            // Function to validate slug
            function validateSlug(slug) {
                \$validation.html('<span class=\"validation-message validation-checking\">Checking availability...</span>');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'frumbik_check_affiliate_slug',
                        slug: slug,
                        post_id: currentPostId,
                        nonce: '" . esc_js(wp_create_nonce('frumbik_admin_nonce')) . "'
                    },
                    success: function(response) {
                        if (response.success) {
                            if (response.data.available) {
                                \$validation.html('<span class=\"validation-message validation-available\">✓ Slug is available</span>');
                            } else {
                                var message = '<span class=\"validation-message validation-unavailable\">✗ Slug conflicts detected:</span>';
                                if (response.data.conflicts && response.data.conflicts.length > 0) {
                                    message += '<ul style=\"margin: 5px 0; padding-left: 20px;\">';
                                    response.data.conflicts.forEach(function(conflict) {
                                        message += '<li style=\"color: #d63638;\">' + conflict + '</li>';
                                    });
                                    message += '</ul>';
                                }
                                message += '<span class=\"validation-message validation-suggestion\">Suggestion: ' + response.data.suggested_slug + '</span>';
                                \$validation.html(message);
                            }
                        } else {
                            \$validation.html('<span class=\"validation-message validation-unavailable\">Error checking availability</span>');
                        }
                    },
                    error: function(xhr, status, error) {
                        \$validation.html('<span class=\"validation-message validation-unavailable\">Connection error</span>');
                    }
                });
            }
            
            // Generate slug from title button
            \$generateBtn.on('click', function() {
                var title = \$titleField.val().trim();
                if (title) {
                    var generatedSlug = generateSlugFromTitle(title);
                    \$slugField.val(generatedSlug);
                    updatePreview();
                } else {
                    alert('" . esc_js(__('Please enter a title first.', 'frumbik-affiliate-hub')) . "');
                }
            });
            
            // Auto-sanitize input - allow full freedom while maintaining URL safety
            \$slugField.on('input', function() {
                var currentValue = $(this).val();
                var sanitized = sanitizeCombinedSlug(currentValue);
                
                // Only apply sanitization if user pasted invalid content
                // Allow free typing without interference
                if (sanitized !== currentValue && 
                    (currentValue.indexOf(' ') !== -1 || 
                     currentValue.match(/[^a-zA-Z0-9\-\/]/))) {
                    var currentCursor = this.selectionStart;
                    $(this).val(sanitized);
                    this.setSelectionRange(currentCursor, currentCursor);
                }
                updatePreview();
            });
            
            // Initialize field with default PREFIX/ only if completely empty (new post)
            if (!\$slugField.val() && window.location.href.indexOf('post-new.php') !== -1) {
                if (linkPrefix) {
                    \$slugField.val(linkPrefix + '/');
                } else {
                    \$slugField.val(''); // No prefix configured
                }
            }
            
            // Force update after a short delay to ensure all elements are loaded
            setTimeout(function() {
                updatePreview();
            }, 100);
        });
        ";
        
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('frumbik-metaboxes-inline', $script);
        ?>
        <?php
    }
    
    /**
     * Link options meta box
     */
    public function link_options_meta_box($post) {
        $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post->ID);
        $redirect_type = $affiliate_link->get_redirect_type();
        $is_nofollow = $affiliate_link->is_nofollow();
        $is_sponsored = $affiliate_link->is_sponsored();
        $is_tracking = $affiliate_link->is_tracking();
        $is_new_window = $affiliate_link->is_new_window();
        $is_forward_params = $affiliate_link->is_forward_params();
        $redirect_types = Constants::get_redirect_types();
        ?>
        <p>
            <label for="redirect_type"><strong><?php esc_html_e('Redirect Type', 'frumbik-affiliate-hub'); ?></strong></label><br>
            <select id="redirect_type" name="redirect_type" style="width: 100%;">
                <?php foreach ($redirect_types as $type => $label): ?>
                    <option value="<?php echo esc_attr($type); ?>" <?php selected($redirect_type, $type); ?>>
                        <?php echo esc_html($label); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </p>
        
        <p>
            <label>
                <input type="checkbox" name="nofollow" value="1" <?php checked($is_nofollow); ?> />
                <?php esc_html_e('Add rel="nofollow"', 'frumbik-affiliate-hub'); ?>
            </label>
        </p>
        
        <p>
            <label>
                <input type="checkbox" name="sponsored" value="1" <?php checked($is_sponsored); ?> />
                <?php esc_html_e('Add rel="sponsored"', 'frumbik-affiliate-hub'); ?>
            </label>
        </p>
        
        <p>
            <label>
                <input type="checkbox" name="tracking" value="1" <?php checked($is_tracking); ?> />
                <?php esc_html_e('Add rel="ugc" (User Generated Content/Tracking)', 'frumbik-affiliate-hub'); ?>
            </label>
        </p>
        
        <p>
            <label>
                <input type="checkbox" name="new_window" value="1" <?php checked($is_new_window); ?> />
                <?php esc_html_e('Open in new window', 'frumbik-affiliate-hub'); ?>
            </label>
        </p>

        <p>
            <label>
                <input type="checkbox" name="forward_params" value="1" <?php checked($is_forward_params); ?> />
                <?php esc_html_e('Forward query parameters to destination', 'frumbik-affiliate-hub'); ?>
            </label>
            <br>
            <span class="description">
                <?php esc_html_e('Append URL parameters from the cloaked link to the destination URL.', 'frumbik-affiliate-hub'); ?>
            </span>
        </p>
        <?php
    }
    
    /**
     * Link analytics meta box
     */
    public function link_stats_meta_box($post) {
        try {
            $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post->ID);
            $click_count = $affiliate_link->get_click_count();
            $unique_clicks = $affiliate_link->get_unique_clicks();
            $last_clicked = $affiliate_link->get_last_clicked();
        } catch (\Exception $e) {
            // Fallback to meta fields if cache system fails
            $click_count = get_post_meta($post->ID, Constants::META_CLICK_COUNT, true) ?: 0;
            $unique_clicks = 0;
            $last_clicked = get_post_meta($post->ID, Constants::META_LAST_CLICKED, true);
        }
        ?>
        <div class="affiliate-hub-stats">
            <p>
                <strong><?php esc_html_e('Total Clicks:', 'frumbik-affiliate-hub'); ?></strong>
                <span class="click-count"><?php echo esc_html($click_count); ?></span>
            </p>
            
            <?php if ($unique_clicks > 0): ?>
                <p>
                    <strong><?php esc_html_e('Unique Clicks:', 'frumbik-affiliate-hub'); ?></strong>
                    <span><?php echo esc_html($unique_clicks); ?></span>
                </p>
            <?php endif; ?>
            
            <?php if ($last_clicked): ?>
                <p>
                    <strong><?php esc_html_e('Last Clicked:', 'frumbik-affiliate-hub'); ?></strong><br>
                    <?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($last_clicked))); ?>
                </p>
            <?php else: ?>
                <p>
                    <em><?php esc_html_e('No clicks yet', 'frumbik-affiliate-hub'); ?></em>
                </p>
            <?php endif; ?>
            
            <?php if ($post->post_status === 'publish'): ?>
                <p>
                    <?php 
                    // Link to Enhanced Click Analytics with pre-selected link
                    $stats_url = add_query_arg(
                        array(
                            'page'    => 'frumbik-analytics',
                            'link_id' => absint($post->ID),
                        ),
                        admin_url('admin.php')
                    );
                    ?>
                    <a href="<?php echo esc_url($stats_url); ?>" class="button button-secondary">
                        <?php esc_html_e('View Detailed Statistics', 'frumbik-affiliate-hub'); ?>
                    </a>
                </p>
            <?php endif; ?>
        </div>
        <?php
    }
    
    /**
     * Save meta box data
     */
    public function save_meta_boxes($post_id) {
        // Check if this is an autosave
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        
        // Check the post type
        if (get_post_type($post_id) !== Constants::POST_TYPE_AFFILIATE_LINK) {
            return;
        }
        
        // Check user permissions
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }
        
        // Verify nonce
        if (!isset($_POST['frumbik_meta_box_nonce']) || 
            !\wp_verify_nonce(\sanitize_text_field(\wp_unslash($_POST['frumbik_meta_box_nonce'])), 'frumbik_meta_box')) {
            return;
        }
        
        // Prevent infinite recursion
        static $saved_posts = array();
        if (in_array($post_id, $saved_posts)) {
            return;
        }
        $saved_posts[] = $post_id;

        // Capture the paths the link is cached under BEFORE any slug/prefix
        // change — both old and new paths get flushed at the end of the save,
        // otherwise a renamed slug keeps redirecting from cache for 5 minutes
        // and a new custom prefix 404s for up to a day (stale whitelist).
        $pre_save_paths = \Frumbik\AffiliateHub\Core\FastRedirect::candidate_paths($post_id);

        $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post_id);
        
        // Save custom slug if provided
        if (isset($_POST['link_slug'])) {
            $input_slug = \sanitize_text_field(\wp_unslash($_POST['link_slug']));
            
            if (!empty($input_slug)) {
                // Parse the combined input to extract prefix and slug parts
                $last_slash_pos = strrpos($input_slug, '/');
                
                if ($last_slash_pos !== false) {
                    // Has prefix/slug format
                    $custom_prefix = substr($input_slug, 0, $last_slash_pos);
                    $actual_slug = substr($input_slug, $last_slash_pos + 1);
                } else {
                    // No slash, treat entire input as slug (no prefix)
                    $custom_prefix = '';
                    $actual_slug = $input_slug;
                }
                
                // Sanitize the actual slug part
                $actual_slug = sanitize_title($actual_slug);
                
                if (!empty($actual_slug)) {
                    // Save the full slug path for complex routing
                    update_post_meta($post_id, '_frumbik_full_slug', $input_slug);
                    
                    // Save the custom prefix as meta field (can be different from global setting)
                    update_post_meta($post_id, '_frumbik_custom_prefix', $custom_prefix);
                    
                    // Mark rewrite rules for deferred regeneration (handled on next admin_init).
                    // Avoids calling the expensive regenerate_affiliate_rewrite_rules() on every save.
                    set_transient('frumbik_flush_rewrite_rules', true, HOUR_IN_SECONDS);
                    
                    // Remove this hook temporarily to prevent recursion
                    remove_action('save_post', array($this, 'save_meta_boxes'));
                    
                    // Update post slug with just the last segment for WordPress compatibility
                    wp_update_post(array(
                        'ID' => $post_id,
                        'post_name' => $actual_slug
                    ));
                    
                    // Re-add the hook
                    add_action('save_post', array($this, 'save_meta_boxes'));
                    
                    // Defer rewrite rules flush to admin_init to avoid expensive DB operation on every save.
                    // The flush only needs to happen once, not per-save.
                    set_transient('frumbik_flush_rewrite_rules', true, HOUR_IN_SECONDS);
                    
                } else {
                    // Remove custom prefix and full slug if slug is empty
                    delete_post_meta($post_id, '_frumbik_custom_prefix');
                    delete_post_meta($post_id, '_frumbik_full_slug');
                }
            } else {
                // Remove custom prefix and full slug if input is empty
                delete_post_meta($post_id, '_frumbik_custom_prefix');
                delete_post_meta($post_id, '_frumbik_full_slug');
            }
        }
        
        // Save destination URL
        if (isset($_POST['destination_url'])) {
            $destination_url = \esc_url_raw(\wp_unslash($_POST['destination_url']));
            if (filter_var($destination_url, FILTER_VALIDATE_URL)) {
                $affiliate_link->set_destination_url($destination_url);
            }
        }
        
        // Save redirect type
        if (isset($_POST['redirect_type'])) {
            $redirect_type = \sanitize_text_field(\wp_unslash($_POST['redirect_type']));
            $affiliate_link->set_redirect_type($redirect_type);
        }
        
        // Save nofollow setting
        $nofollow = isset($_POST['nofollow']) ? true : false;
        $affiliate_link->set_nofollow($nofollow);
        
        // Save sponsored setting
        $sponsored = isset($_POST['sponsored']) ? true : false;
        $affiliate_link->set_sponsored($sponsored);
        
        // Save tracking setting
        $tracking = isset($_POST['tracking']) ? true : false;
        $affiliate_link->set_tracking($tracking);
        
        // Save new window setting
        $new_window = isset($_POST['new_window']) ? true : false;
        $affiliate_link->set_new_window($new_window);

        // Save forward params setting
        $forward_params = isset($_POST['forward_params']) ? true : false;
        $affiliate_link->set_forward_params($forward_params);

        // Save destination rules (2.4.0): expiration, geo rules, A/B variants
        $this->save_link_rules($post_id);

        // Save Keywords Autolinker settings — always save, regardless of module state
        $this->save_autolinker_keywords($post_id);

        // Flush the redirect cache for the pre-save paths AND the new ones
        // (meta is saved now, so candidate_paths() reflects the new state).
        \Frumbik\AffiliateHub\Core\FastRedirect::flush_paths(array_merge(
            $pre_save_paths,
            \Frumbik\AffiliateHub\Core\FastRedirect::candidate_paths($post_id)
        ));

        // Remove post from saved array to allow future saves
        if (($key = array_search($post_id, $saved_posts)) !== false) {
            unset($saved_posts[$key]);
        }
    }
    
    /**
     * Autolinker keywords meta box
     */
    public function autolinker_keywords_meta_box($post) {
        // Get existing keywords
        $keywords = get_post_meta($post->ID, Constants::META_AUTOLINK_KEYWORDS, true);
        $keyword_limit = get_post_meta($post->ID, Constants::META_AUTOLINK_KEYWORD_LIMIT, true);

        // Default values
        $keywords = !empty($keywords) ? $keywords : array();
        $keyword_limit = !empty($keyword_limit) ? intval($keyword_limit) : 0;

        ?>
        <?php if ( ! get_option( Constants::OPTION_AUTOLINKER_ENABLED, '0' ) ) : ?>
            <div class="notice notice-warning inline" style="margin: 0 0 12px;">
                <p>
                    <?php esc_html_e( 'The Keywords Autolinker module is currently disabled. Keywords saved here will take effect once you enable the module in Settings > Autolinker.', 'frumbik-affiliate-hub' ); ?>
                </p>
            </div>
        <?php endif; ?>
        <div class="frumbik-autolinker-keywords">
            <p class="description">
                <?php esc_html_e('Enter a list of keywords you wish to automatically link with this affiliate link (case-insensitive).', 'frumbik-affiliate-hub'); ?>
            </p>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="autolink_keywords"><?php esc_html_e('Keywords', 'frumbik-affiliate-hub'); ?></label>
                    </th>
                    <td>
                        <div id="autolink-keywords-container">
                            <?php if (!empty($keywords)): ?>
                                <?php foreach ($keywords as $index => $keyword): ?>
                                    <div class="keyword-tag">
                                        <input type="text" name="autolink_keywords[]" value="<?php echo esc_attr($keyword); ?>" placeholder="<?php esc_attr_e('Enter keyword', 'frumbik-affiliate-hub'); ?>" />
                                        <button type="button" class="button remove-keyword" aria-label="<?php esc_attr_e('Remove keyword', 'frumbik-affiliate-hub'); ?>"><span aria-hidden="true">&times;</span></button>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <div class="keyword-tag">
                                    <input type="text" name="autolink_keywords[]" value="" placeholder="<?php esc_attr_e('Enter keyword', 'frumbik-affiliate-hub'); ?>" />
                                    <button type="button" class="button remove-keyword" aria-label="<?php esc_attr_e('Remove keyword', 'frumbik-affiliate-hub'); ?>"><span aria-hidden="true">&times;</span></button>
                                </div>
                            <?php endif; ?>
                        </div>
                        <p>
                            <button type="button" id="add-keyword" class="button"><?php esc_html_e('Add Keyword', 'frumbik-affiliate-hub'); ?></button>
                        </p>
                        <p class="description">
                            <?php esc_html_e('Note: Place your keywords in order of precedence. Type your entries rather than copy/pasting to eliminate encoding issues.', 'frumbik-affiliate-hub'); ?>
                        </p>
                    </td>
                </tr>
                <tr>
                    <th scope="row">
                        <label for="autolink_keyword_limit"><?php esc_html_e('Limit (per keyword)', 'frumbik-affiliate-hub'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="autolink_keyword_limit" name="autolink_keyword_limit" value="<?php echo esc_attr($keyword_limit); ?>" min="0" max="100" class="small-text" />
                        <p class="description">
                            <?php esc_html_e('Maximum number of links per keyword (0 = use global setting). If you have 2 keywords and set limit to 3, you\'ll have maximum 6 links total.', 'frumbik-affiliate-hub'); ?>
                        </p>
                    </td>
                </tr>
            </table>
        </div>
        <?php
    }
    
    /**
     * Save autolinker keywords
     *
     * @param int $post_id Post ID
     */
    private function save_autolinker_keywords($post_id) {
        // Extract and sanitize autolink_keywords field from $_POST
        $autolink_keywords = array();
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes() at line 608.
        if (isset($_POST['autolink_keywords']) && is_array($_POST['autolink_keywords'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes() at line 608.
            foreach ($_POST['autolink_keywords'] as $keyword) {
                // Sanitize each keyword before adding to array
                $sanitized_keyword = trim(\sanitize_text_field(\wp_unslash($keyword)));
                if (!empty($sanitized_keyword)) {
                    $autolink_keywords[] = $sanitized_keyword; // Already sanitized above
                }
            }
        }
        
        // Extract and sanitize autolink_keyword_limit field from $_POST
        $autolink_keyword_limit = null;
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes() at line 608.
        if (isset($_POST['autolink_keyword_limit'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes() at line 608.
            $autolink_keyword_limit = intval(\sanitize_text_field(\wp_unslash($_POST['autolink_keyword_limit'])));
        }
        
        // Save keywords
        if (!empty($autolink_keywords)) {
            update_post_meta($post_id, Constants::META_AUTOLINK_KEYWORDS, $autolink_keywords);
        } else {
            delete_post_meta($post_id, Constants::META_AUTOLINK_KEYWORDS);
        }
        
        // Save keyword limit
        if ($autolink_keyword_limit !== null && $autolink_keyword_limit > 0) {
            update_post_meta($post_id, Constants::META_AUTOLINK_KEYWORD_LIMIT, $autolink_keyword_limit);
        } else {
            delete_post_meta($post_id, Constants::META_AUTOLINK_KEYWORD_LIMIT);
        }
        
        // Update cache for this link
        if (class_exists('\\Frumbik\\AffiliateHub\\Modules\\KeywordsAutolinker\\Cache')) {
            $cache = new \Frumbik\AffiliateHub\Modules\KeywordsAutolinker\Cache();
            $cache->update_link_cache($post_id);
        }
    }

    /**
     * Save destination rules: expiration, geo rules, A/B variants (2.4.0).
     *
     * Nonce verified in save_meta_boxes(); all $_POST reads below carry the
     * standard phpcs annotation for that reason.
     *
     * @param int $post_id Post ID
     */
    private function save_link_rules($post_id) {
        // --- Expiration ---------------------------------------------------
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
        if (isset($_POST['frumbik_link_expire'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
            $expire_input = trim(\sanitize_text_field(\wp_unslash($_POST['frumbik_link_expire'])));

            if ('' !== $expire_input && strtotime($expire_input)) {
                // datetime-local gives 'Y-m-d\TH:i' — normalize to MySQL
                // format so cron can compare it as DATETIME.
                $normalized = gmdate('Y-m-d H:i:s', strtotime($expire_input));
                update_post_meta($post_id, Constants::META_LINK_EXPIRE, $normalized);
            } else {
                delete_post_meta($post_id, Constants::META_LINK_EXPIRE);
            }
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
        if (isset($_POST['frumbik_expire_action'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
            $expire_action = \sanitize_text_field(\wp_unslash($_POST['frumbik_expire_action']));
            if (in_array($expire_action, array('404', 'redirect', 'unpublish'), true) && '404' !== $expire_action) {
                update_post_meta($post_id, Constants::META_EXPIRE_ACTION, $expire_action);
            } else {
                // '404' is the default — no need to store it.
                delete_post_meta($post_id, Constants::META_EXPIRE_ACTION);
            }
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
        if (isset($_POST['frumbik_expire_url'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
            $expire_url = \esc_url_raw(\wp_unslash($_POST['frumbik_expire_url']));
            if ($expire_url && filter_var($expire_url, FILTER_VALIDATE_URL)) {
                update_post_meta($post_id, Constants::META_EXPIRE_URL, $expire_url);
            } else {
                delete_post_meta($post_id, Constants::META_EXPIRE_URL);
            }
        }

        // --- Geo rules ----------------------------------------------------
        // Parallel arrays geo_rules_country[] / geo_rules_url[], paired by index.
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
        if (isset($_POST['geo_rules_country'], $_POST['geo_rules_url'])
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
            && is_array($_POST['geo_rules_country']) && is_array($_POST['geo_rules_url'])) {

            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in save_meta_boxes(); items sanitized per-field below.
            $raw_countries = \wp_unslash($_POST['geo_rules_country']);
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in save_meta_boxes(); items sanitized per-field below.
            $raw_urls      = \wp_unslash($_POST['geo_rules_url']);

            $geo_rules = array();
            $seen      = array();
            foreach ($raw_countries as $index => $raw_country) {
                // A crafted nested submission (geo_rules_country[0][x]=y)
                // would make these values arrays — skip non-scalars instead
                // of letting the (string) cast raise PHP 8 warnings mid-save.
                if (!is_scalar($raw_country) || (isset($raw_urls[$index]) && !is_scalar($raw_urls[$index]))) {
                    continue;
                }
                $country = strtoupper(\sanitize_text_field((string) $raw_country));
                $url     = isset($raw_urls[$index]) ? \esc_url_raw((string) $raw_urls[$index]) : '';

                if (!preg_match('/^[A-Z]{2}$/', $country)) {
                    continue;
                }
                if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
                    continue;
                }
                // First rule per country wins — mirror the resolver's loop.
                if (isset($seen[$country])) {
                    continue;
                }
                $seen[$country] = true;
                $geo_rules[]    = array('country' => $country, 'url' => $url);
            }

            if (!empty($geo_rules)) {
                update_post_meta($post_id, Constants::META_GEO_RULES, $geo_rules);
            } else {
                delete_post_meta($post_id, Constants::META_GEO_RULES);
            }
        }

        // --- A/B variants -------------------------------------------------
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
        if (isset($_POST['ab_urls'], $_POST['ab_weights'])
            // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in save_meta_boxes().
            && is_array($_POST['ab_urls']) && is_array($_POST['ab_weights'])) {

            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in save_meta_boxes(); items sanitized per-field below.
            $raw_ab_urls    = \wp_unslash($_POST['ab_urls']);
            // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Nonce verified in save_meta_boxes(); items sanitized per-field below.
            $raw_ab_weights = \wp_unslash($_POST['ab_weights']);

            $ab_variants = array();
            foreach ($raw_ab_urls as $index => $raw_url) {
                if (!is_scalar($raw_url) || (isset($raw_ab_weights[$index]) && !is_scalar($raw_ab_weights[$index]))) {
                    continue;
                }
                $url = \esc_url_raw((string) $raw_url);
                if (!$url || !filter_var($url, FILTER_VALIDATE_URL)) {
                    continue;
                }
                $weight        = isset($raw_ab_weights[$index]) ? (int) $raw_ab_weights[$index] : 50;
                $ab_variants[] = array(
                    'url'    => $url,
                    'weight' => max(1, min(100, $weight)),
                );
                // Variant labels are A-Z; the resolver walks this array on
                // every public redirect — hard-cap the row count.
                if (count($ab_variants) >= 26) {
                    break;
                }
            }

            if (!empty($ab_variants)) {
                update_post_meta($post_id, Constants::META_AB_VARIANTS, $ab_variants);
            } else {
                delete_post_meta($post_id, Constants::META_AB_VARIANTS);
            }
        }
    }
}
