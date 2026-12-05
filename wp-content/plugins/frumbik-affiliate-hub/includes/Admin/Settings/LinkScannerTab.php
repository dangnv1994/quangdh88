<?php
namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

class LinkScannerTab {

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
        function toggleLinkScannerSettings(checkbox) {
            const settingsDiv = document.querySelector(".linkscanner-main-settings");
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
        }

        function updateAutoscanVisibility() {
            var affiliateCheck = document.getElementById("' . esc_js(Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE) . '");
            var contentCheck = document.getElementById("' . esc_js(Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT) . '");
            var frequencySelect = document.querySelector(".autoscan-frequency-select");
            var emailCheck = document.getElementById("' . esc_js(Constants::OPTION_LINKSCANNER_EMAIL_ENABLED) . '");

            if (!affiliateCheck || !contentCheck) return;

            var anyAutoscan = affiliateCheck.checked || contentCheck.checked;

            // Show/hide dependent rows based on auto-scan toggles
            var dependentRows = document.querySelectorAll(".autoscan-dependent-row");
            for (var i = 0; i < dependentRows.length; i++) {
                dependentRows[i].style.display = anyAutoscan ? "" : "none";
            }

            // Show/hide day row based on frequency
            if (frequencySelect) {
                var freq = frequencySelect.value;
                var dayRows = document.querySelectorAll(".autoscan-day-row");
                var showDay = (freq === "weekly" || freq === "frumbik_biweekly");
                for (var j = 0; j < dayRows.length; j++) {
                    dayRows[j].style.display = (anyAutoscan && showDay) ? "" : "none";
                }
            }

            // Show/hide email dependent rows
            var emailEnabled = emailCheck && emailCheck.checked && anyAutoscan;
            var emailRows = document.querySelectorAll(".email-dependent-row");
            for (var k = 0; k < emailRows.length; k++) {
                emailRows[k].style.display = emailEnabled ? "" : "none";
            }
        }

        document.addEventListener("DOMContentLoaded", function() {
            updateAutoscanVisibility();

            var toggles = document.querySelectorAll(".autoscan-toggle");
            for (var i = 0; i < toggles.length; i++) {
                toggles[i].addEventListener("change", updateAutoscanVisibility);
            }

            var freqSelect = document.querySelector(".autoscan-frequency-select");
            if (freqSelect) {
                freqSelect.addEventListener("change", updateAutoscanVisibility);
            }

            var emailToggle = document.querySelector(".email-notifications-toggle");
            if (emailToggle) {
                emailToggle.addEventListener("change", updateAutoscanVisibility);
            }
        });';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('frumbik-unified-settings-inline', $script);
    }

    /**
     * Render the Link Scanner settings tab
     */
    public function render() {
        ?>
        <div class="linkscanner-settings">
            <!-- Note: Form and nonce are handled by UnifiedSettings -->
            
            <!-- Module Enable/Disable Section -->
            <div class="module-toggle-section">
                <h3><?php esc_html_e('Link Scanner Module', 'frumbik-affiliate-hub'); ?></h3>
                <table class="form-table" role="presentation">
                    <tbody>
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_ENABLED); ?>">
                                    <?php esc_html_e('Enable Link Scanner', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_enable_linkscanner(); ?>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
            <?php 
            $linkscanner_enabled = get_option(Constants::OPTION_LINKSCANNER_ENABLED, '1');
            if (!$linkscanner_enabled): 
            ?>
                <div class="notice notice-warning">
                    <p><strong><?php esc_html_e('Link Scanner Module is Disabled', 'frumbik-affiliate-hub'); ?></strong></p>
                    <p><?php esc_html_e('Enable the Link Scanner module above to access these settings and functionality.', 'frumbik-affiliate-hub'); ?></p>
                    <p><em><?php esc_html_e('Note: Disabling Link Scanner will stop all link monitoring and reporting features.', 'frumbik-affiliate-hub'); ?></em></p>
                </div>
            <?php endif; ?>
            
            <div class="linkscanner-main-settings" <?php if (!$linkscanner_enabled) { // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static HTML attribute string, no user-controlled data.
echo 'style="opacity: 0.5; pointer-events: none;" aria-disabled="true"'; } ?>>
                
            <table class="form-table" role="presentation">
                <tbody>
                        
                        <!-- Whitelist Domains -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_WHITELIST); ?>">
                                    <?php esc_html_e('Whitelist Domains', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_whitelist(); ?>
                            </td>
                        </tr>
                        
                        <!-- Blacklist Domains -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_BLACKLIST); ?>">
                                    <?php esc_html_e('Blacklist Domains', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_blacklist(); ?>
                            </td>
                        </tr>
                        
                        <!-- Scan Rate -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_RATE); ?>">
                                    <?php esc_html_e('Scan Rate (seconds)', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_scan_rate(); ?>
                            </td>
                        </tr>
                        
                        <!-- Disable Animations -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS); ?>">
                                    <?php esc_html_e('Disable Animations', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_disable_animations(); ?>
                            </td>
                        </tr>
                        
                        <!-- Debounce Time -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS); ?>">
                                    <?php esc_html_e('Debounce Time (milliseconds)', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php $this->render_debounce_time(); ?>
                            </td>
                        </tr>
                        
                        <!-- Scanner Status -->
                        <tr>
                            <th scope="row">
                                <label><?php esc_html_e('Scanner Status', 'frumbik-affiliate-hub'); ?></label>
                            </th>
                            <td>
                                <?php $this->render_scanner_status(); ?>
                            </td>
                        </tr>

                    </tbody>
                </table>

                <h3><?php esc_html_e('Automatic Scanning', 'frumbik-affiliate-hub'); ?></h3>
                <p class="description"><?php esc_html_e('Configure scheduled background scans. Links will be checked automatically using WP-Cron.', 'frumbik-affiliate-hub'); ?></p>
                <table class="form-table" role="presentation">
                    <tbody>
                        <!-- Auto-Scan Affiliate Links -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE); ?>">
                                    <?php esc_html_e('Auto-Scan Affiliate Links', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php
                                $autoscan_affiliate = get_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE, '0');
                                ?>
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE); ?>">
                                    <input name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE); ?>"
                                           type="checkbox"
                                           id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE); ?>"
                                           value="1"
                                           <?php checked($autoscan_affiliate, '1'); ?>
                                           class="autoscan-toggle" />
                                    <?php esc_html_e('Automatically scan affiliate links on schedule', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </td>
                        </tr>

                        <!-- Auto-Scan Content Links -->
                        <tr>
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT); ?>">
                                    <?php esc_html_e('Auto-Scan Content Links', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php
                                $autoscan_content = get_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT, '0');
                                ?>
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT); ?>">
                                    <input name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT); ?>"
                                           type="checkbox"
                                           id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT); ?>"
                                           value="1"
                                           <?php checked($autoscan_content, '1'); ?>
                                           class="autoscan-toggle" />
                                    <?php esc_html_e('Automatically scan content links on schedule', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </td>
                        </tr>

                        <!-- Auto-disable broken links (2.4.0) -->
                        <tr class="autoscan-dependent-row">
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTODISABLE); ?>">
                                    <?php esc_html_e('Auto-Disable Broken Links', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php
                                $autodisable           = get_option(Constants::OPTION_LINKSCANNER_AUTODISABLE, '0');
                                $autodisable_threshold = (int) get_option(Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD, 3);
                                ?>
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTODISABLE); ?>">
                                    <input name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTODISABLE); ?>"
                                           type="checkbox"
                                           id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTODISABLE); ?>"
                                           value="1"
                                           <?php checked($autodisable, '1'); ?> />
                                    <?php esc_html_e('Set a link to draft after consecutive failed auto-scans', 'frumbik-affiliate-hub'); ?>
                                </label>
                                <p style="margin-top:8px;">
                                    <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD); ?>">
                                        <?php esc_html_e('Failures required:', 'frumbik-affiliate-hub'); ?>
                                        <input name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD); ?>"
                                               type="number" min="2" max="10" class="small-text"
                                               id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD); ?>"
                                               value="<?php echo esc_attr($autodisable_threshold); ?>" />
                                    </label>
                                </p>
                                <p class="description">
                                    <?php esc_html_e('Disabled links stop redirecting (404). You get an admin notice with a one-click Restore. Only automatic scheduled scans count — manual scans never disable links.', 'frumbik-affiliate-hub'); ?>
                                </p>
                            </td>
                        </tr>

                        <!-- Scan Frequency -->
                        <tr class="autoscan-dependent-row">
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY); ?>">
                                    <?php esc_html_e('Scan Frequency', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php
                                $frequency = get_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY, 'weekly');
                                ?>
                                <select name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY); ?>"
                                        id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY); ?>"
                                        class="autoscan-frequency-select">
                                    <option value="daily" <?php selected($frequency, 'daily'); ?>><?php esc_html_e('Daily', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="weekly" <?php selected($frequency, 'weekly'); ?>><?php esc_html_e('Weekly', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="frumbik_biweekly" <?php selected($frequency, 'frumbik_biweekly'); ?>><?php esc_html_e('Biweekly', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="frumbik_monthly" <?php selected($frequency, 'frumbik_monthly'); ?>><?php esc_html_e('Monthly', 'frumbik-affiliate-hub'); ?></option>
                                </select>
                            </td>
                        </tr>

                        <!-- Preferred Scan Time -->
                        <tr class="autoscan-dependent-row">
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME); ?>">
                                    <?php esc_html_e('Preferred Scan Time', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php
                                $scan_time = get_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME, '3');
                                ?>
                                <select name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME); ?>"
                                        id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME); ?>">
                                    <?php for ($h = 0; $h < 24; $h++) : ?>
                                        <option value="<?php echo esc_attr($h); ?>" <?php selected($scan_time, (string) $h); ?>>
                                            <?php echo esc_html(sprintf('%02d:00', $h)); ?>
                                        </option>
                                    <?php endfor; ?>
                                </select>
                                <p class="description">
                                    <?php
                                    printf(
                                        /* translators: %s: WordPress timezone string, e.g. "Europe/Warsaw" or "+02:00" */
                                        \esc_html__( 'Hour of day to run the scan (timezone: %s).', 'frumbik-affiliate-hub' ),
                                        \esc_html( \wp_timezone_string() )
                                    );
                                    ?>
                                </p>
                            </td>
                        </tr>

                        <!-- Preferred Scan Day -->
                        <tr class="autoscan-dependent-row autoscan-day-row">
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY); ?>">
                                    <?php esc_html_e('Preferred Scan Day', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php
                                $scan_day = get_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY, '1');
                                $days = array(
                                    '1' => __('Monday', 'frumbik-affiliate-hub'),
                                    '2' => __('Tuesday', 'frumbik-affiliate-hub'),
                                    '3' => __('Wednesday', 'frumbik-affiliate-hub'),
                                    '4' => __('Thursday', 'frumbik-affiliate-hub'),
                                    '5' => __('Friday', 'frumbik-affiliate-hub'),
                                    '6' => __('Saturday', 'frumbik-affiliate-hub'),
                                    '7' => __('Sunday', 'frumbik-affiliate-hub'),
                                );
                                ?>
                                <select name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY); ?>"
                                        id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY); ?>">
                                    <?php foreach ($days as $value => $label) : ?>
                                        <option value="<?php echo esc_attr($value); ?>" <?php selected($scan_day, $value); ?>>
                                            <?php echo esc_html($label); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <p class="description">
                                    <?php esc_html_e('Day of week to run the scan (for weekly/biweekly frequency).', 'frumbik-affiliate-hub'); ?>
                                </p>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <h3><?php esc_html_e('Scan Notifications', 'frumbik-affiliate-hub'); ?></h3>
                <table class="form-table" role="presentation">
                    <tbody>
                        <!-- Email Notifications -->
                        <tr class="autoscan-dependent-row">
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_ENABLED); ?>">
                                    <?php esc_html_e('Email Notifications', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php
                                $email_enabled = get_option(Constants::OPTION_LINKSCANNER_EMAIL_ENABLED, '0');
                                ?>
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_ENABLED); ?>">
                                    <input name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_ENABLED); ?>"
                                           type="checkbox"
                                           id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_ENABLED); ?>"
                                           value="1"
                                           <?php checked($email_enabled, '1'); ?>
                                           class="email-notifications-toggle" />
                                    <?php esc_html_e('Send email notifications after auto-scans', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </td>
                        </tr>

                        <!-- Email Recipient -->
                        <tr class="autoscan-dependent-row email-dependent-row">
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT); ?>">
                                    <?php esc_html_e('Email Recipient', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php
                                $email_recipient = get_option(Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT, get_option('admin_email'));
                                ?>
                                <input name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT); ?>"
                                       type="email"
                                       id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT); ?>"
                                       value="<?php echo esc_attr($email_recipient); ?>"
                                       class="regular-text" />
                                <p class="description">
                                    <?php esc_html_e('Email address to receive scan notifications. Defaults to site admin email.', 'frumbik-affiliate-hub'); ?>
                                </p>
                            </td>
                        </tr>

                        <!-- Notify When -->
                        <tr class="autoscan-dependent-row email-dependent-row">
                            <th scope="row">
                                <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY); ?>">
                                    <?php esc_html_e('Notify When', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </th>
                            <td>
                                <?php
                                $notify_when = get_option(Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY, 'broken_only');
                                ?>
                                <select name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY); ?>"
                                        id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY); ?>">
                                    <option value="broken_only" <?php selected($notify_when, 'broken_only'); ?>><?php esc_html_e('Only when broken links found', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="always" <?php selected($notify_when, 'always'); ?>><?php esc_html_e('After every scan', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="never" <?php selected($notify_when, 'never'); ?>><?php esc_html_e('Never', 'frumbik-affiliate-hub'); ?></option>
                                </select>
                            </td>
                        </tr>
                    </tbody>
                </table>
                <!-- Note: Submit button is handled by UnifiedSettings -->
        </div>
        <?php
    }

    /**
     * Render enable linkscanner checkbox
     */
    private function render_enable_linkscanner() {
        $enabled = get_option(Constants::OPTION_LINKSCANNER_ENABLED, '1');
        ?>
        <label for="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_ENABLED); ?>">
            <input name="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_ENABLED); ?>" 
                   type="checkbox" 
                   id="<?php echo esc_attr(Constants::OPTION_LINKSCANNER_ENABLED); ?>" 
                   value="1" 
                   <?php checked($enabled, '1'); ?>
                   onchange="toggleLinkScannerSettings(this)" />
            <?php esc_html_e('Enable Link Scanner module', 'frumbik-affiliate-hub'); ?>
        </label>
        <p class="description">
            <?php esc_html_e('When enabled, the Link Scanner will monitor your affiliate links for broken/inactive URLs and provide reporting.', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render whitelist domains textarea
     */
    private function render_whitelist() {
        $whitelist = get_option(Constants::OPTION_LINK_SCANNER_WHITELIST, '');
        ?>
        <textarea name="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_WHITELIST); ?>" 
                  id="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_WHITELIST); ?>" 
                  rows="5" 
                  cols="50" 
                  class="large-text"><?php echo esc_html($whitelist); ?></textarea>
        <p class="description">
            <?php esc_html_e('Enter domains to always scan (one per line). Example: example.com, affiliate-network.com', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render blacklist domains textarea
     */
    private function render_blacklist() {
        $blacklist = get_option(Constants::OPTION_LINK_SCANNER_BLACKLIST, '');
        ?>
        <textarea name="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_BLACKLIST); ?>" 
                  id="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_BLACKLIST); ?>" 
                  rows="5" 
                  cols="50" 
                  class="large-text"><?php echo esc_html($blacklist); ?></textarea>
        <p class="description">
            <?php esc_html_e('Enter domains to never scan (one per line). Example: spam-site.com, untrusted-domain.com', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render scan rate input
     */
    private function render_scan_rate() {
        $rate = get_option(Constants::OPTION_LINK_SCANNER_RATE, 30);
        ?>
        <input name="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_RATE); ?>" 
               type="number" 
               id="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_RATE); ?>" 
               value="<?php echo esc_attr($rate); ?>"
               min="5"
               max="300"
               step="1" />
        <p class="description">
            <?php esc_html_e('How often to check links (5-300 seconds). Lower values = more frequent checks but higher server load.', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render disable animations checkbox
     */
    private function render_disable_animations() {
        $disabled = get_option(Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS, '0');
        ?>
        <fieldset>
            <legend class="screen-reader-text">
                <span><?php esc_html_e('Disable Animations', 'frumbik-affiliate-hub'); ?></span>
            </legend>
            <label for="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS); ?>">
                <input name="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS); ?>"
                       type="checkbox"
                       id="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS); ?>"
                       value="1"
                       <?php checked($disabled, '1'); ?> />
                <?php esc_html_e('Disable scanning animations in admin interface', 'frumbik-affiliate-hub'); ?>
            </label>
        </fieldset>
        <?php
    }

    /**
     * Render debounce time input
     */
    private function render_debounce_time() {
        $debounce = get_option(Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS, 1000);
        ?>
        <input name="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS); ?>" 
               type="number" 
               id="<?php echo esc_attr(Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS); ?>" 
               value="<?php echo esc_attr($debounce); ?>"
               min="100"
               max="5000"
               step="100" />
        <p class="description">
            <?php esc_html_e('Delay between scan requests (100-5000ms). Higher values prevent server overload.', 'frumbik-affiliate-hub'); ?>
        </p>
        <?php
    }

    /**
     * Render scanner status information
     */
    private function render_scanner_status() {
        // Get current settings for status display
        $rate = get_option(Constants::OPTION_LINK_SCANNER_RATE, 30);
        $animations_disabled = get_option(Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS, '0');
        $debounce = get_option(Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS, 1000);
        
        $whitelist = get_option(Constants::OPTION_LINK_SCANNER_WHITELIST, '');
        $blacklist = get_option(Constants::OPTION_LINK_SCANNER_BLACKLIST, '');
        
        $whitelist_count = !empty($whitelist) ? count(array_filter(explode("\n", $whitelist))) : 0;
        $blacklist_count = !empty($blacklist) ? count(array_filter(explode("\n", $blacklist))) : 0;
        ?>
        <div class="scanner-status">
            <ul>
                <li><strong><?php esc_html_e('Scan Interval:', 'frumbik-affiliate-hub'); ?></strong> <?php echo esc_html($rate); ?> <?php esc_html_e('seconds', 'frumbik-affiliate-hub'); ?></li>
                <li><strong><?php esc_html_e('Debounce Time:', 'frumbik-affiliate-hub'); ?></strong> <?php echo esc_html($debounce); ?> <?php esc_html_e('milliseconds', 'frumbik-affiliate-hub'); ?></li>
                <li><strong><?php esc_html_e('Animations:', 'frumbik-affiliate-hub'); ?></strong> 
                    <?php echo $animations_disabled ? esc_html__('Disabled', 'frumbik-affiliate-hub') : esc_html__('Enabled', 'frumbik-affiliate-hub'); ?>
                </li>
                <li><strong><?php esc_html_e('Whitelisted Domains:', 'frumbik-affiliate-hub'); ?></strong> <?php echo esc_html($whitelist_count); ?></li>
                <li><strong><?php esc_html_e('Blacklisted Domains:', 'frumbik-affiliate-hub'); ?></strong> <?php echo esc_html($blacklist_count); ?></li>
                <li><strong><?php esc_html_e('Next Auto-Scan:', 'frumbik-affiliate-hub'); ?></strong>
                    <?php
                    $next_scheduled = \wp_next_scheduled('frumbik_linkscanner_auto_scan');
                    if ($next_scheduled) {
                        echo esc_html(
                            \wp_date(
                                \get_option('date_format') . ' ' . \get_option('time_format'),
                                $next_scheduled
                            )
                        );
                    } else {
                        esc_html_e('Not scheduled', 'frumbik-affiliate-hub');
                    }
                    ?>
                </li>
                <li><strong><?php esc_html_e('Last Auto-Scan:', 'frumbik-affiliate-hub'); ?></strong>
                    <?php
                    $last_autoscan = get_option(Constants::OPTION_LINKSCANNER_LAST_AUTOSCAN, '');
                    if ($last_autoscan) {
                        echo esc_html(
                            \wp_date(
                                \get_option('date_format') . ' ' . \get_option('time_format'),
                                (int) $last_autoscan
                            )
                        );
                    } else {
                        esc_html_e('Never', 'frumbik-affiliate-hub');
                    }
                    ?>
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
                 ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_linkscanner' ) ) {
                return false;
            }

            // Extract only the specific link scanner fields we need
            $data = array(
                Constants::OPTION_LINKSCANNER_ENABLED => isset($_POST[Constants::OPTION_LINKSCANNER_ENABLED]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_ENABLED])) : null,
                Constants::OPTION_LINK_SCANNER_WHITELIST => isset($_POST[Constants::OPTION_LINK_SCANNER_WHITELIST]) ? \sanitize_textarea_field(\wp_unslash($_POST[Constants::OPTION_LINK_SCANNER_WHITELIST])) : null,
                Constants::OPTION_LINK_SCANNER_BLACKLIST => isset($_POST[Constants::OPTION_LINK_SCANNER_BLACKLIST]) ? \sanitize_textarea_field(\wp_unslash($_POST[Constants::OPTION_LINK_SCANNER_BLACKLIST])) : null,
                Constants::OPTION_LINK_SCANNER_RATE => isset($_POST[Constants::OPTION_LINK_SCANNER_RATE]) ? intval(\sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINK_SCANNER_RATE]))) : null,
                Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS => isset($_POST[Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS])) : null,
                Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS => isset($_POST[Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS]) ? intval(\sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS]))) : null,
                // Auto-scan fields
                Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE => isset($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE])) : null,
                Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT => isset($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT])) : null,
                Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY => isset($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY])) : null,
                Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME => isset($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME])) : null,
                Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY => isset($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY])) : null,
                // Auto-disable broken links (2.4.0)
                Constants::OPTION_LINKSCANNER_AUTODISABLE => isset($_POST[Constants::OPTION_LINKSCANNER_AUTODISABLE]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_AUTODISABLE])) : null,
                Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD => isset($_POST[Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD]) ? intval(\sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD]))) : null,
                // Email notification fields
                Constants::OPTION_LINKSCANNER_EMAIL_ENABLED => isset($_POST[Constants::OPTION_LINKSCANNER_EMAIL_ENABLED]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_EMAIL_ENABLED])) : null,
                Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT => isset($_POST[Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT]) ? \sanitize_email(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT])) : null,
                Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY => isset($_POST[Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY]) ? \sanitize_text_field(\wp_unslash($_POST[Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY])) : null,
            );
        }
        
        // Save Enable/Disable LinkScanner Module
        $linkscanner_enabled = isset($data[Constants::OPTION_LINKSCANNER_ENABLED]) ? '1' : '0';
        update_option(Constants::OPTION_LINKSCANNER_ENABLED, $linkscanner_enabled);
        
        // Save Whitelist
        if (isset($data[Constants::OPTION_LINK_SCANNER_WHITELIST])) {
            update_option(Constants::OPTION_LINK_SCANNER_WHITELIST, $data[Constants::OPTION_LINK_SCANNER_WHITELIST]);
        }
        
        // Save Blacklist
        if (isset($data[Constants::OPTION_LINK_SCANNER_BLACKLIST])) {
            update_option(Constants::OPTION_LINK_SCANNER_BLACKLIST, $data[Constants::OPTION_LINK_SCANNER_BLACKLIST]);
        }
        
        // Save Scan Rate
        if (isset($data[Constants::OPTION_LINK_SCANNER_RATE])) {
            $rate = intval($data[Constants::OPTION_LINK_SCANNER_RATE]);
            $rate = max(5, min(300, $rate)); // Clamp between 5 and 300 seconds
            update_option(Constants::OPTION_LINK_SCANNER_RATE, $rate);
        }
        
        // Save Disable Animations
        $disable_animations = isset($data[Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS]) ? '1' : '0';
        update_option(Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS, $disable_animations);
        
        // Save Debounce Time
        if (isset($data[Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS])) {
            $debounce = intval($data[Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS]);
            $debounce = max(100, min(5000, $debounce)); // Clamp between 100 and 5000 ms
            update_option(Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS, $debounce);
        }

        // Save Auto-Scan Affiliate Links (checkbox)
        $autoscan_affiliate = isset($data[Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE]) ? '1' : '0';
        update_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE, $autoscan_affiliate);

        // Save Auto-Scan Content Links (checkbox)
        $autoscan_content = isset($data[Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT]) ? '1' : '0';
        update_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT, $autoscan_content);

        // Save Auto-Disable Broken Links (checkbox + threshold, 2.4.0)
        $autodisable = isset($data[Constants::OPTION_LINKSCANNER_AUTODISABLE]) ? '1' : '0';
        update_option(Constants::OPTION_LINKSCANNER_AUTODISABLE, $autodisable);
        if (isset($data[Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD])) {
            $threshold = max(2, min(10, intval($data[Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD])));
            update_option(Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD, $threshold);
        }

        // Save Scan Frequency (validate against allowed values)
        $allowed_frequencies = array('daily', 'weekly', 'frumbik_biweekly', 'frumbik_monthly');
        if (isset($data[Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY])) {
            $frequency = sanitize_text_field($data[Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY]);
            if (!in_array($frequency, $allowed_frequencies, true)) {
                $frequency = 'weekly';
            }
            update_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY, $frequency);
        }

        // Save Preferred Scan Time (validate 0-23)
        if (isset($data[Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME])) {
            $scan_time = absint($data[Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME]);
            $scan_time = min(23, $scan_time);
            update_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME, (string) $scan_time);
        }

        // Save Preferred Scan Day (validate 1-7)
        if (isset($data[Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY])) {
            $scan_day = absint($data[Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY]);
            $scan_day = max(1, min(7, $scan_day));
            update_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY, (string) $scan_day);
        }

        // Save Email Notifications (checkbox)
        $email_enabled = isset($data[Constants::OPTION_LINKSCANNER_EMAIL_ENABLED]) ? '1' : '0';
        update_option(Constants::OPTION_LINKSCANNER_EMAIL_ENABLED, $email_enabled);

        // Save Email Recipient (fallback to admin_email if empty/invalid)
        if (isset($data[Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT])) {
            $email_recipient = sanitize_email($data[Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT]);
            if (empty($email_recipient) || !is_email($email_recipient)) {
                $email_recipient = get_option('admin_email');
            }
            update_option(Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT, $email_recipient);
        }

        // Save Notify When (validate against allowed values)
        $allowed_notify = array('broken_only', 'always', 'never');
        if (isset($data[Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY])) {
            $notify_when = sanitize_text_field($data[Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY]);
            if (!in_array($notify_when, $allowed_notify, true)) {
                $notify_when = 'broken_only';
            }
            update_option(Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY, $notify_when);
        }

        // Reschedule or clear cron based on auto-scan settings.
        \wp_clear_scheduled_hook( 'frumbik_linkscanner_auto_scan' );
        $affiliate = \get_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE, '0' );
        $content   = \get_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT, '0' );

        if ( '1' === $affiliate || '1' === $content ) {
            $cron_frequency = \get_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_FREQUENCY, 'weekly' );
            $scan_hour      = (int) \get_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_TIME, '3' );
            $scan_day       = (int) \get_option( Constants::OPTION_LINKSCANNER_AUTOSCAN_DAY, '1' );

            // Calculate the next occurrence in the WordPress timezone.
            $tz        = \wp_timezone();
            $now       = new \DateTimeImmutable( 'now', $tz );
            $candidate = $now->setTime( $scan_hour, 0, 0 );

            // For weekly/biweekly/monthly: also match the preferred day (ISO: 1=Mon…7=Sun).
            if ( 'daily' !== $cron_frequency ) {
                $current_day = (int) $candidate->format( 'N' );
                $diff        = $scan_day - $current_day;
                if ( $diff < 0 ) {
                    $diff += 7;
                }
                $candidate = $candidate->modify( "+{$diff} days" );
            }

            // If the candidate is in the past, advance by one interval.
            if ( $candidate <= $now ) {
                $advance_map = array(
                    'daily'            => '+1 day',
                    'weekly'           => '+7 days',
                    'frumbik_biweekly' => '+14 days',
                    'frumbik_monthly'  => '+30 days',
                );
                $advance   = $advance_map[ $cron_frequency ] ?? '+7 days';
                $candidate = $candidate->modify( $advance );
            }

            \wp_schedule_event( $candidate->getTimestamp(), $cron_frequency, 'frumbik_linkscanner_auto_scan' );
        }

        return true;
    }
}


