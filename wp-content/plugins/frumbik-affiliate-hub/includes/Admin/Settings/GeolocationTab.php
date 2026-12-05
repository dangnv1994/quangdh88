<?php
/**
 * Geolocation Settings Tab
 *
 * @package AffiliateHub
 * @subpackage Admin\Settings
 */

namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Geolocation tab implementation
 */
class GeolocationTab {
    
    /**
     * Render the Geolocation settings tab
     */
    public function render() {
        ?>
        <div class="geolocation-settings">
            <!-- Note: Form and nonce are handled by UnifiedSettings -->

            <?php if ( get_option( Constants::OPTION_ENABLE_GEOLOCATION, '0' ) ) : ?>
            <div class="notice notice-warning inline">
                <p><strong><?php esc_html_e( 'External Data Transfer Notice', 'frumbik-affiliate-hub' ); ?></strong><br>
                <?php esc_html_e( 'Geolocation is enabled. When a visitor clicks an affiliate link, their IP address is sent to a third-party geolocation API to determine country and city. No personal data is sent to Frumbik servers.', 'frumbik-affiliate-hub' ); ?><br>
                <?php esc_html_e( 'Third-party services used:', 'frumbik-affiliate-hub' ); ?>
                <a href="https://ipapi.co/privacy/" target="_blank" rel="noopener noreferrer">ipapi.co</a>,
                <a href="https://ip-api.com/docs/legal" target="_blank" rel="noopener noreferrer">ip-api.com</a>,
                <a href="https://ipinfo.io/privacy-policy" target="_blank" rel="noopener noreferrer">ipinfo.io</a>.
                <?php esc_html_e( 'Enable "Anonymize IP" below to truncate the last octet before transmission.', 'frumbik-affiliate-hub' ); ?>
                </p>
            </div>
            <?php else : ?>
            <div class="notice notice-info inline">
                <p><?php esc_html_e( 'Geolocation is currently disabled. When enabled, visitor IP addresses will be sent to a third-party API to resolve country and city data. Enable only after reviewing your privacy policy obligations.', 'frumbik-affiliate-hub' ); ?></p>
            </div>
            <?php endif; ?>

            <table class="form-table" role="presentation">
                <tbody>
                        
                        <!-- Enable Geolocation -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ENABLE_GEOLOCATION); ?>">
                                    <?php esc_html_e('Enable Geolocation', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_geolocation(); ?>
                            </td>
                        </tr>
                        
                        <!-- Anonymize IP -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_ANONYMIZE_IP); ?>">
                                    <?php esc_html_e('Anonymize IP Addresses (GDPR)', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_anonymize_ip(); ?>
                            </td>
                        </tr>
                        
                        <!-- Primary Provider -->
                        <tr>
                            <th scope="row">
                                <label for="frumbik_geo_primary_provider">
                                    <?php esc_html_e('Primary API Provider', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_primary_provider(); ?>
                            </td>
                        </tr>
                        
                        <!-- Fallback Location -->
                        <tr>
                            <th scope="row">
                                <label><?php esc_html_e('Fallback Location', 'frumbik-affiliate-hub'); ?></label>
                            </th>
                            <td>
                                <?php $this->render_fallback_location(); ?>
                            </td>
                        </tr>
                        
                        <!-- MaxMind License Key -->
                        <tr>
                            <th scope="row">
                                <label for="frumbik_maxmind_license_key">
                                    <?php esc_html_e('MaxMind License Key', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_maxmind_license_key(); ?>
                            </td>
                        </tr>
                        
                        <!-- MaxMind Status -->
                        <tr>
                            <th scope="row">
                                <label><?php esc_html_e('MaxMind Status', 'frumbik-affiliate-hub'); ?></label>
                            </th>
                            <td>
                                <?php $this->render_maxmind_status(); ?>
                            </td>
                        </tr>
                        
                        <!-- Geo Test Tool -->
                        <tr>
                            <th scope="row">
                                <label for="test_ip"><?php esc_html_e('Test Geolocation', 'frumbik-affiliate-hub'); ?></label>
                            </th>
                            <td>
                                <?php $this->render_geo_test_tool(); ?>
                            </td>
                        </tr>
                        
                    </tbody>
                </table>
                <!-- Note: Submit button is handled by UnifiedSettings -->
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
                 ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_geolocation' ) ) {
                return false;
            }

            // Extract only the specific geolocation fields we need
            $data = array(
                Constants::OPTION_ENABLE_GEOLOCATION => isset($_POST[Constants::OPTION_ENABLE_GEOLOCATION]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ENABLE_GEOLOCATION])) : null,
                Constants::OPTION_ANONYMIZE_IP => isset($_POST[Constants::OPTION_ANONYMIZE_IP]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_ANONYMIZE_IP])) : null,
                'frumbik_geo_primary_provider' => isset($_POST['frumbik_geo_primary_provider']) ? \sanitize_text_field(\wp_unslash($_POST['frumbik_geo_primary_provider'])) : null,
                Constants::OPTION_FALLBACK_COUNTRY => isset($_POST[Constants::OPTION_FALLBACK_COUNTRY]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_FALLBACK_COUNTRY])) : null,
                Constants::OPTION_FALLBACK_CITY => isset($_POST[Constants::OPTION_FALLBACK_CITY]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_FALLBACK_CITY])) : null,
                'frumbik_maxmind_license_key' => isset($_POST['frumbik_maxmind_license_key']) ? \sanitize_text_field(\wp_unslash($_POST['frumbik_maxmind_license_key'])) : null
            );
        }
        
        // Save Enable Geolocation
        if (isset($data[Constants::OPTION_ENABLE_GEOLOCATION])) {
            update_option(Constants::OPTION_ENABLE_GEOLOCATION, '1');
        } else {
            update_option(Constants::OPTION_ENABLE_GEOLOCATION, '0');
        }

        // Save Anonymize IP
        if (isset($data[Constants::OPTION_ANONYMIZE_IP])) {
            update_option(Constants::OPTION_ANONYMIZE_IP, '1');
        } else {
            update_option(Constants::OPTION_ANONYMIZE_IP, '0');
        }

        // Save Primary Provider (whitelist validation)
        if (isset($data['frumbik_geo_primary_provider'])) {
            $provider = $data['frumbik_geo_primary_provider'];
            $allowed_providers = array( 'ipapi_co', 'ip_api', 'ipinfo_io' );
            if ( ! in_array( $provider, $allowed_providers, true ) ) {
                $provider = 'ipapi_co'; // default
            }
            update_option('frumbik_geo_primary_provider', $provider);
        }
        
        // Save Fallback Location
        if (isset($data[Constants::OPTION_FALLBACK_COUNTRY])) {
            update_option(Constants::OPTION_FALLBACK_COUNTRY, $data[Constants::OPTION_FALLBACK_COUNTRY]);
        }
        if (isset($data[Constants::OPTION_FALLBACK_CITY])) {
            update_option(Constants::OPTION_FALLBACK_CITY, $data[Constants::OPTION_FALLBACK_CITY]);
        }
        
        // Save MaxMind License Key
        if (isset($data['frumbik_maxmind_license_key'])) {
            update_option('frumbik_maxmind_license_key', $data['frumbik_maxmind_license_key']);
        }
        
        return true;
    }
    
    /**
     * Render Enable Geolocation field
     */
    private function render_enable_geolocation() {
        $value = get_option(Constants::OPTION_ENABLE_GEOLOCATION, '1');
        $field_id = Constants::OPTION_ENABLE_GEOLOCATION;
        ?>
        <input type="checkbox" id="<?php echo esc_attr($field_id); ?>" name="<?php echo esc_attr($field_id); ?>" value="1" <?php checked($value, '1'); ?> />
        <label for="<?php echo esc_attr($field_id); ?>"><?php esc_html_e('Enable IP geolocation for visitor tracking', 'frumbik-affiliate-hub'); ?></label>
        <p class="description"><?php esc_html_e('Collect country, city, and other geographic data from visitor IP addresses.', 'frumbik-affiliate-hub'); ?></p>
        <?php
    }
    
    /**
     * Render Anonymize IP field
     */
    private function render_anonymize_ip() {
        $value = get_option(Constants::OPTION_ANONYMIZE_IP, '0');
        $field_id = Constants::OPTION_ANONYMIZE_IP;
        ?>
        <input type="checkbox" id="<?php echo esc_attr($field_id); ?>" name="<?php echo esc_attr($field_id); ?>" value="1" <?php checked($value, '1'); ?> />
        <label for="<?php echo esc_attr($field_id); ?>"><?php esc_html_e('Anonymize IP addresses (GDPR compliant)', 'frumbik-affiliate-hub'); ?></label>
        <p class="description"><?php esc_html_e('Removes last octet from IPv4 addresses and last 64 bits from IPv6 addresses before processing.', 'frumbik-affiliate-hub'); ?></p>
        <?php
    }
    
    /**
     * Render Primary Provider field
     */
    private function render_primary_provider() {
        $value = get_option('frumbik_geo_primary_provider', 'ipapi_co');
        $field_id = 'frumbik_geo_primary_provider';
        
        $providers = array(
            'ipapi_co' => 'IPApi.co (15k/month free, fast)',
            'ip_api' => 'IP-API.com (1k/min free)', 
            'ipinfo_io' => 'IPInfo.io (50k/month free)'
        );
        ?>
        <select id="<?php echo esc_attr($field_id); ?>" name="<?php echo esc_attr($field_id); ?>">
            <?php foreach ($providers as $provider_key => $provider_name) : ?>
                <option value="<?php echo esc_attr($provider_key); ?>" <?php selected($value, $provider_key); ?>>
                    <?php echo esc_html($provider_name); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <p class="description"><?php esc_html_e('Primary API provider for geolocation. Other providers will be used as fallbacks.', 'frumbik-affiliate-hub'); ?></p>
        <?php
    }
    
    /**
     * Render Fallback Location field
     */
    private function render_fallback_location() {
        $country = get_option(Constants::OPTION_FALLBACK_COUNTRY, 'Poland');
        $city = get_option(Constants::OPTION_FALLBACK_CITY, 'Warsaw');
        ?>
        <label for="fallback_country"><?php esc_html_e('Country:', 'frumbik-affiliate-hub'); ?></label>
        <input type="text" id="fallback_country" name="<?php echo \esc_attr( Constants::OPTION_FALLBACK_COUNTRY ); ?>" value="<?php echo \esc_attr($country); ?>" class="regular-text" />
        <br><br>
        <label for="fallback_city"><?php esc_html_e('City:', 'frumbik-affiliate-hub'); ?></label>
        <input type="text" id="fallback_city" name="<?php echo esc_attr( Constants::OPTION_FALLBACK_CITY ); ?>" value="<?php echo esc_attr($city); ?>" class="regular-text" />
        <p class="description"><?php esc_html_e('Default location used for local/private IP addresses or when all API providers fail.', 'frumbik-affiliate-hub'); ?></p>
        <?php
    }
    
    /**
     * Render MaxMind License Key field
     */
    private function render_maxmind_license_key() {
        $value = get_option('frumbik_maxmind_license_key', '');
        ?>
        <input type="password" id="maxmind_license_key" name="frumbik_maxmind_license_key" value="<?php echo esc_attr($value); ?>" class="regular-text" autocomplete="new-password" />
        <div class="maxmind-license-info">
            <p class="description">
                <?php esc_html_e('Required for MaxMind GeoLite2 database access. ', 'frumbik-affiliate-hub'); ?>
                <strong><?php esc_html_e('Free license available:', 'frumbik-affiliate-hub'); ?></strong>
                <a href="https://www.maxmind.com/en/geolite2/signup" target="_blank"><?php esc_html_e('Register at maxmind.com', 'frumbik-affiliate-hub'); ?></a>
            </p>
            <p class="description">
                <?php esc_html_e('After registration: Account → My License Keys → Generate new license key', 'frumbik-affiliate-hub'); ?>
            </p>
        </div>
        <?php
    }
    
    /**
     * Render MaxMind Status field
     */
    private function render_maxmind_status() {
        // Check if GeoLocation module exists
        $geo_module_path = FRUMBIK_PATH . 'includes/Modules/GeoLocation.php';
        if (!file_exists($geo_module_path)) {
            echo '<div class="notice notice-error inline">';
            echo '<p><span class="dashicons dashicons-warning"></span> <strong>'  . esc_html__('GeoLocation module not found', 'frumbik-affiliate-hub') . '</strong></p>';
            echo '</div>';
            return;
        }
        
        require_once $geo_module_path;
        
        if (!class_exists('\Frumbik\AffiliateHub\Modules\GeoLocation')) {
            echo '<div class="notice notice-error inline">';
            echo '<p><span class="dashicons dashicons-warning"></span> <strong>'  . esc_html__('GeoLocation class not available', 'frumbik-affiliate-hub') . '</strong></p>';
            echo '</div>';
            return;
        }
        
        try {
            $geo_module = new \Frumbik\AffiliateHub\Modules\GeoLocation();
            $geo_module->init();
            $status = $geo_module->get_maxmind_status();
            
            echo '<div class="maxmind-status-display">';
            
            if ($status['available']) {
                echo '<div class="notice notice-success inline">';
                echo '<p><span class="dashicons dashicons-yes-alt"></span> <strong>'  . esc_html__('MaxMind Database Active', 'frumbik-affiliate-hub') . '</strong></p>';
                echo '<ul>';
                echo '<li><strong>'  . esc_html__('Database Size:', 'frumbik-affiliate-hub') . '</strong> ' . esc_html($status['file_size']) . '</li>';
                echo '<li><strong>'  . esc_html__('Last Updated:', 'frumbik-affiliate-hub') . '</strong> ' . esc_html( date_i18n(get_option('date_format'), $status['last_update'] ) ) . '</li>';
                $library_labels = array(
                    'native'   => __('Native (composer geoip2/geoip2)', 'frumbik-affiliate-hub'),
                    'fallback' => __('Built-in PHP reader', 'frumbik-affiliate-hub'),
                    'none'     => __('Missing', 'frumbik-affiliate-hub'),
                );
                echo '<li><strong>'  . esc_html__('GeoIP2 Library:', 'frumbik-affiliate-hub') . '</strong> ' . esc_html($library_labels[$status['geoip2_library']] ?? $library_labels['none']) . '</li>';
                if ('native' === $status['geoip2_library']) {
                    echo '<li><strong>'  . esc_html__('Mode:', 'frumbik-affiliate-hub') . '</strong> <span style="color: #00a32a;">' . esc_html__('Local database, native reader', 'frumbik-affiliate-hub') . '</span></li>';
                } else {
                    echo '<li><strong>'  . esc_html__('Mode:', 'frumbik-affiliate-hub') . '</strong> <span style="color: #dba617;">' . esc_html__('Local database, built-in PHP reader (no API calls, slightly slower)', 'frumbik-affiliate-hub') . '</span></li>';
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
                echo '<p><span class="dashicons dashicons-warning"></span> <strong>'  . esc_html__('MaxMind Database Not Available', 'frumbik-affiliate-hub') . '</strong></p>';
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
            
        } catch (\Exception $e) {
            echo '<div class="notice notice-error inline">';
            echo '<p><span class="dashicons dashicons-warning"></span> <strong>'  . esc_html__('Error loading MaxMind status:', 'frumbik-affiliate-hub') . '</strong> ' . esc_html($e->getMessage()) . '</p>';
            echo '</div>';
        }
        
        // Add JavaScript for MaxMind download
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
                        nonce: "' . esc_attr( wp_create_nonce('frumbik_admin_nonce') ) . '"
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
        });
        ';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('frumbik-unified-settings-inline', $script);

    }

    /**
     * Render Geo Test Tool field
     */
    private function render_geo_test_tool() {
        ?>
        <div id="geo-test-container">
            <label for="test_ip"><?php esc_html_e('Test IP Address:', 'frumbik-affiliate-hub'); ?></label>
            <input type="text" id="test_ip" value="8.8.8.8" class="regular-text" placeholder="8.8.8.8" />
            <button type="button" id="test-geo-btn" class="button"><?php esc_html_e('Test Lookup', 'frumbik-affiliate-hub'); ?></button>
            <div id="geo-test-results" style="margin-top: 15px;"></div>
        </div>
        
        <?php
        $script2 = '
        jQuery(document).ready(function($) {
            var geoStrings = (typeof frumbikGeoTest !== "undefined") ? frumbikGeoTest : {};

            $("#test-geo-btn").on("click", function() {
                var testIp = $("#test_ip").val().trim();
                var $results = $("#geo-test-results");
                var $button = $(this);

                if (!testIp) {
                    $results.html("<div class=\"notice notice-error inline\"><p>" + (geoStrings.enter_ip || "Please enter an IP address to test.") + "</p></div>");
                    return;
                }

                $button.prop("disabled", true).text(geoStrings.testing || "Testing...");
                $results.html("<div class=\"notice notice-info inline\"><p>" + (geoStrings.testing_ip || "Testing geolocation for IP:") + " " + testIp + "...</p></div>");

                $.ajax({
                    url: ajaxurl,
                    type: "POST",
                    data: {
                        action: "frumbik_test_geo",
                        test_ip: testIp,
                        nonce: "' . esc_attr( wp_create_nonce('frumbik_admin_nonce') ) . '"
                    },
                    success: function(response) {
                        if (response.success) {
                            var data = response.data;
                            var unknown = geoStrings.unknown || "Unknown";
                            var html = "<div class=\"notice notice-success inline\">";
                            html += "<p><strong>" + (geoStrings.result_title || "Geolocation Result:") + "</strong></p>";
                            html += "<ul style=\"margin-left: 20px;\">";
                            html += "<li><strong>" + (geoStrings.country || "Country:") + "</strong> " + (data.country || unknown) + "</li>";
                            html += "<li><strong>" + (geoStrings.country_code || "Country Code:") + "</strong> " + (data.country_code || unknown) + "</li>";
                            html += "<li><strong>" + (geoStrings.city || "City:") + "</strong> " + (data.city || unknown) + "</li>";
                            html += "<li><strong>" + (geoStrings.provider || "Provider:") + "</strong> " + (data.provider || unknown) + "</li>";
                            html += "<li><strong>" + (geoStrings.cache_level || "Cache Level:") + "</strong> " + (data.cache_level || unknown) + "</li>";
                            html += "<li><strong>" + (geoStrings.response_time || "Response Time:") + "</strong> " + (data.response_time || unknown) + "</li>";
                            html += "</ul>";
                            html += "</div>";
                            $results.html(html);
                        } else {
                            $results.html("<div class=\"notice notice-error inline\"><p>" + (geoStrings.error_prefix || "Error:") + " " + (response.data || geoStrings.unknown_error || "Unknown error") + "</p></div>");
                        }
                    },
                    error: function() {
                        $results.html("<div class=\"notice notice-error inline\"><p>" + (geoStrings.ajax_failed || "AJAX request failed.") + "</p></div>");
                    },
                    complete: function() {
                        $button.prop("disabled", false).text(geoStrings.test_lookup || "Test Lookup");
                    }
                });
            });
        });
        ';
        wp_localize_script('frumbik-unified-settings-inline', 'frumbikGeoTest', [
            'enter_ip'      => esc_html__('Please enter an IP address to test.', 'frumbik-affiliate-hub'),
            'testing'       => esc_html__('Testing...', 'frumbik-affiliate-hub'),
            'testing_ip'    => esc_html__('Testing geolocation for IP:', 'frumbik-affiliate-hub'),
            'result_title'  => esc_html__('Geolocation Result:', 'frumbik-affiliate-hub'),
            'country'       => esc_html__('Country:', 'frumbik-affiliate-hub'),
            'country_code'  => esc_html__('Country Code:', 'frumbik-affiliate-hub'),
            'city'          => esc_html__('City:', 'frumbik-affiliate-hub'),
            'provider'      => esc_html__('Provider:', 'frumbik-affiliate-hub'),
            'cache_level'   => esc_html__('Cache Level:', 'frumbik-affiliate-hub'),
            'response_time' => esc_html__('Response Time:', 'frumbik-affiliate-hub'),
            'unknown'       => esc_html__('Unknown', 'frumbik-affiliate-hub'),
            'error_prefix'  => esc_html__('Error:', 'frumbik-affiliate-hub'),
            'unknown_error' => esc_html__('Unknown error', 'frumbik-affiliate-hub'),
            'ajax_failed'   => esc_html__('AJAX request failed.', 'frumbik-affiliate-hub'),
            'test_lookup'   => esc_html__('Test Lookup', 'frumbik-affiliate-hub'),
        ]);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string with esc_html__() translated labels only, no user-controlled data.
        wp_add_inline_script('frumbik-unified-settings-inline', $script2);
        ?>

        <p class="description"><?php esc_html_e('Test the geolocation lookup system with any IP address.', 'frumbik-affiliate-hub'); ?></p>
        <?php
    }
}






