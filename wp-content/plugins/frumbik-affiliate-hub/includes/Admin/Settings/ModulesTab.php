<?php

namespace Frumbik\AffiliateHub\Admin\Settings;

/**
 * Modules Tab for Unified Settings
 * Enable/disable plugin modules with dependency warnings
 *
 * @package AffiliateHub
 * @subpackage Admin\Settings
 */

use Frumbik\AffiliateHub\Core\Constants;

if (!defined('ABSPATH')) {
    exit;
}

class ModulesTab {
    
    /**
     * Module definitions with dependencies
     * @var array
     */
    private $modules = [];
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->init_modules();
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
    }

    /**
     * Enqueue admin styles and scripts
     */
    public function enqueue_assets() {
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'frumbik-unified-settings') === false) {
            return;
        }

        // Add inline styles
        $this->enqueue_module_styles();

        // Add inline scripts
        $this->enqueue_module_scripts();
    }

    /**
     * Enqueue module styles
     */
    private function enqueue_module_styles() {
        $css = '
        .modules-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(350px, 1fr));
            gap: 20px;
            margin-bottom: 20px;
        }

        .module-card {
            background: #fff;
            border: 1px solid #c3c4c7;
            border-radius: 4px;
            padding: 20px;
            transition: all 0.2s ease;
        }

        .module-card:hover {
            border-color: #2271b1;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .module-card.active {
            border-left: 4px solid #00a32a;
        }

        .module-card.inactive {
            border-left: 4px solid #dba617;
        }

        .module-card.required-module {
            border-left: 4px solid #2271b1;
            background: #f6f7f7;
        }

        .module-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 12px;
        }

        .module-title-wrapper {
            flex: 1;
        }

        .module-title {
            margin: 0 0 8px 0;
            font-size: 16px;
            font-weight: 600;
        }

        .module-toggle {
            margin-left: 15px;
        }

        .toggle-switch {
            position: relative;
            display: inline-block;
            width: 48px;
            height: 24px;
        }

        .toggle-switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .toggle-slider {
            position: absolute;
            cursor: pointer;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background-color: #ccc;
            transition: .4s;
            border-radius: 24px;
        }

        .toggle-slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
        }

        input:checked + .toggle-slider {
            background-color: #2271b1;
        }

        input:checked + .toggle-slider:before {
            transform: translateX(24px);
        }

        .toggle-disabled {
            display: flex;
            align-items: center;
            gap: 5px;
            color: #646970;
            font-size: 12px;
            font-weight: 500;
        }

        .module-status {
            display: flex;
            align-items: center;
        }

        .status-badge {
            display: flex;
            align-items: center;
            gap: 4px;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }

        .status-badge.active {
            background: #d1e7dd;
            color: #0f5132;
        }

        .status-badge.inactive {
            background: #fff3cd;
            color: #664d03;
        }

        .module-description {
            margin-bottom: 12px;
        }

        .module-description p {
            margin: 0;
            color: #646970;
            font-size: 14px;
            line-height: 1.4;
        }

        .module-dependencies,
        .module-required-by {
            margin-top: 8px;
            padding: 8px;
            background: #f6f7f7;
            border-radius: 4px;
            font-size: 12px;
        }

        .module-dependencies strong,
        .module-required-by strong {
            color: #1d2327;
        }

        .module-note {
            display: flex;
            align-items: center;
            gap: 4px;
            margin-top: 8px;
            padding: 8px;
            background: #f0f6fc;
            border-left: 3px solid #72aee6;
            border-radius: 4px;
            font-size: 12px;
            color: #2c3338;
        }

        .module-note .dashicons {
            font-size: 16px;
            width: 16px;
            height: 16px;
            color: #72aee6;
        }

        /* Dependency Modal */
        .dependency-modal {
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            z-index: 100000;
        }

        .modal-overlay {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: rgba(0,0,0,0.5);
        }

        .modal-content {
            position: absolute;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            background: #fff;
            border-radius: 4px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
            max-width: 500px;
            width: 90%;
        }

        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 20px 20px 0 20px;
        }

        .modal-header h3 {
            margin: 0;
            color: #d63638;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 24px;
            cursor: pointer;
            color: #646970;
        }

        .modal-body {
            padding: 20px;
        }

        .modal-footer {
            display: flex;
            justify-content: flex-end;
            gap: 10px;
            padding: 0 20px 20px 20px;
        }

        .affected-modules {
            margin-top: 15px;
            padding: 10px;
            background: #fef7f0;
            border-left: 4px solid #dba617;
            border-radius: 4px;
        }

        /* Responsive */
        @media screen and (max-width: 768px) {
            .modules-grid {
                grid-template-columns: 1fr;
            }

            .module-header {
                flex-direction: column;
                align-items: flex-start;
                gap: 10px;
            }

            .module-toggle {
                margin-left: 0;
            }
        }';

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
        wp_add_inline_style('wp-admin', $css);
    }

    /**
     * Enqueue module scripts
     */
    private function enqueue_module_scripts() {
        $script = "
        jQuery(document).ready(function($) {
            // Handle module toggle changes
            $('.toggle-switch input[type=\"checkbox\"]').on('change', function() {
                $(this).attr('aria-checked', $(this).prop('checked') ? 'true' : 'false');
                const checkbox = $(this);
                const moduleKey = checkbox.attr('id');
                const isEnabled = checkbox.prop('checked');
                const dependencies = JSON.parse(checkbox.attr('data-dependencies') || '[]');
                const requiredBy = JSON.parse(checkbox.attr('data-required-by') || '[]');

                // Check if disabling a module that others depend on
                if (!isEnabled && requiredBy.length > 0) {
                    // Check which dependent modules are currently enabled
                    const activeDependents = requiredBy.filter(dep =>
                        $('#' + dep).prop('checked')
                    );

                    if (activeDependents.length > 0) {
                        // Show warning modal
                        showDependencyWarning(moduleKey, activeDependents, 'disable');
                        checkbox.prop('checked', true); // Revert change temporarily
                        return;
                    }
                }

                // Check if enabling a module with unmet dependencies
                if (isEnabled && dependencies.length > 0) {
                    const inactiveDependencies = dependencies.filter(dep => {
                        const depCheckbox = $('#' + dep);

                        // If dependency checkbox doesn't exist, assume it's a required module (always active)
                        if (depCheckbox.length === 0) {
                            return false; // Required modules are always considered active
                        }
                        return !depCheckbox.prop('checked');
                    });

                    // Only show modal if there are actually unmet dependencies
                    if (inactiveDependencies.length > 0) {
                        showDependencyWarning(moduleKey, inactiveDependencies, 'enable');
                        checkbox.prop('checked', false); // Revert change temporarily
                        return;
                    }
                }

                // Update visual state
                updateModuleCardState(checkbox.closest('.module-card'), isEnabled);

                // Auto-save after successful change using AJAX
                saveModuleChanges();
            });

            function saveModuleChanges() {
                // Collect all module states
                const moduleData = {};
                $('.toggle-switch input[type=\"checkbox\"]').each(function() {
                    const moduleKey = $(this).attr('id');
                    const isEnabled = $(this).prop('checked');
                    moduleData['modules[' + moduleKey + ']'] = isEnabled ? '1' : '0';
                });

                // Add nonce
                const nonce = $('input[name=\"frumbik_settings_nonce\"]').val();

                if (nonce) {
                    moduleData['frumbik_settings_nonce'] = nonce;
                }

                // Add AJAX flag as fallback
                moduleData['ajax_request'] = '1';

                // Use localized ajax_url if ajaxurl is not available
                const ajax_url = typeof ajaxurl !== 'undefined' ? ajaxurl :
                                 (typeof frumbikSettings !== 'undefined' ? frumbikSettings.ajax_url : '');

                // Show saving indicator
                showSavingStatus('saving');

                // Use WordPress AJAX endpoint instead
                const ajaxData = {
                    action: 'frumbik_save_modules',
                    ...moduleData
                };

                // Send AJAX request to WordPress admin-ajax.php
                $.ajax({
                    url: ajax_url,
                    method: 'POST',
                    data: ajaxData,
                    dataType: 'json' // Expect JSON response
                })
                    .done(function(response) {
                        if (response && typeof response === 'object') {
                            if (response.success) {
                                showSavingStatus('saved');
                            } else {
                                showSavingStatus('error');
                            }
                        } else {
                            showSavingStatus('error');
                        }
                    })
                    .fail(function(xhr, status, error) {
                        showSavingStatus('error');
                    });
            }

            function showSavingStatus(status) {
                let message = '';
                let className = '';
                var strings = (typeof frumbikSettings !== 'undefined' && frumbikSettings.strings) ? frumbikSettings.strings : {};

                switch(status) {
                    case 'saving':
                        message = strings.saving || 'Saving...';
                        className = 'notice notice-info';
                        break;
                    case 'saved':
                        message = strings.saved || 'Settings saved successfully!';
                        className = 'notice notice-success';
                        break;
                    case 'error':
                        message = strings.error || 'Error saving settings. Please try again.';
                        className = 'notice notice-error';
                        break;
                }

                // Update aria-live region for screen readers
                var liveRegion = $('.save-status-region');
                if (liveRegion.length) {
                    liveRegion.html('<p>' + message + '</p>');
                }

                // Remove any existing visible status message
                $('.save-status').remove();

                const statusDiv = $('<div class=\"save-status ' + className + '\"><p>' + message + '</p></div>');
                $('.modules-grid').before(statusDiv);

                // Auto-remove success/error messages after 3 seconds
                if (status !== 'saving') {
                    setTimeout(function() {
                        statusDiv.fadeOut(500, function() {
                            $(this).remove();
                        });
                    }, 3000);
                }
            }

            function showDependencyWarning(moduleKey, affectedModules, action) {
                const modal = $('#dependency-warning-modal');

                // Get module names from the module cards
                const moduleNames = affectedModules.map(key => {
                    // Try to find the module card by its checkbox ID
                    const moduleCard = $('.module-card').filter(function() {
                        return $(this).find('#' + key).length > 0;
                    });

                    if (moduleCard.length > 0) {
                        return moduleCard.find('.module-title').text();
                    }

                    // Fallback: return the key itself if module card not found
                    return key.replace('_', ' ').replace(/\\b\\w/g, l => l.toUpperCase());
                });

                var strings = (typeof frumbikSettings !== 'undefined' && frumbikSettings.strings) ? frumbikSettings.strings : {};
                let message = '';
                if (action === 'disable') {
                    message = strings.dep_disable_warning || 'Disabling this module will affect the following dependent modules:';
                } else {
                    message = strings.dep_enable_warning || 'This module requires the following modules to be enabled first:';
                }

                $('#dependency-message').text(message);

                if (moduleNames.length > 0) {
                    $('#affected-modules').html('<strong>' + (strings.affected_modules || 'Affected modules:') + '</strong> ' + moduleNames.join(', '));
                } else {
                    $('#affected-modules').html('<strong>' + (strings.dep_note || 'Note:') + '</strong> ' + (strings.dep_satisfied || 'All required dependencies are already satisfied.'));
                }

                modal.show();

                // Handle modal actions
                $('#confirm-change').off('click').on('click', function() {
                    if (action === 'enable') {
                        // Auto-enable dependencies
                        affectedModules.forEach(dep => {
                            const depCheckbox = $('#' + dep);
                            depCheckbox.prop('checked', true);
                            updateModuleCardState(depCheckbox.closest('.module-card'), true);
                        });
                        // Enable the target module
                        const targetCheckbox = $('#' + moduleKey);
                        targetCheckbox.prop('checked', true);
                        updateModuleCardState(targetCheckbox.closest('.module-card'), true);
                    } else {
                        // Disable dependent modules and target
                        affectedModules.forEach(dep => {
                            const depCheckbox = $('#' + dep);
                            depCheckbox.prop('checked', false);
                            updateModuleCardState(depCheckbox.closest('.module-card'), false);
                        });
                        // Disable the target module
                        const targetCheckbox = $('#' + moduleKey);
                        targetCheckbox.prop('checked', false);
                        updateModuleCardState(targetCheckbox.closest('.module-card'), false);
                    }
                    modal.hide();

                    // Auto-save after modal confirmation
                    saveModuleChanges();
                });

                $('#cancel-change').off('click').on('click', function() {
                    modal.hide();
                });

                $('.modal-close, .modal-overlay').off('click').on('click', function() {
                    modal.hide();
                });
            }

            function updateModuleCardState(card, isActive) {
                if (isActive) {
                    card.removeClass('inactive').addClass('active');
                    card.find('.status-badge').removeClass('inactive').addClass('active')
                        .html('<span class=\"dashicons dashicons-yes-alt\"></span> Active');
                } else {
                    card.removeClass('active').addClass('inactive');
                    card.find('.status-badge').removeClass('active').addClass('inactive')
                        .html('<span class=\"dashicons dashicons-dismiss\"></span> Inactive');
                }
            }
        });";

        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('frumbik-unified-settings-inline', $script);
    }

    /**
     * Initialize module definitions
     */
    private function init_modules() {
        $this->modules = [
            'core_links' => [
                'name' => __('Core Link Management', 'frumbik-affiliate-hub'),
                'description' => __('Basic affiliate link creation and management functionality. This is the core feature and cannot be disabled.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_CORE_LINKS_ENABLED,
                'default' => '1',
                'required' => true,
                'dependencies' => [],
                'required_by' => ['click_tracking', 'analytics', 'autolinker', 'linkscanner', 'amazon_products'],
                'status' => $this->get_module_status('core')
            ],
            'click_tracking' => [
                'name' => __('Click Tracking', 'frumbik-affiliate-hub'),
                'description' => __('Track clicks on affiliate links with basic analytics. Required for Enhanced Analytics.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_ENABLE_STATS,
                'default' => '1',
                'required' => false,
                'dependencies' => ['core_links'],
                'required_by' => ['analytics', 'geolocation'],
                'status' => $this->get_module_status('click_tracking')
            ],
            'analytics' => [
                'name' => __('Enhanced Analytics', 'frumbik-affiliate-hub'),
                'description' => __('Advanced analytics dashboard with charts, filtering, exports and comprehensive reporting.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_ENHANCED_ANALYTICS_ENABLED,
                'default' => '1',
                'required' => false,
                'dependencies' => ['click_tracking'],
                'required_by' => [],
                'status' => $this->get_module_status('analytics')
            ],
            'geolocation' => [
                'name' => __('GeoLocation Tracking', 'frumbik-affiliate-hub'),
                'description' => __('Geographic data collection with MaxMind integration. Enhances analytics with location data.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_ENABLE_GEOLOCATION,
                'default' => '1',
                'required' => false,
                'dependencies' => ['click_tracking'],
                'required_by' => [],
                'status' => $this->get_module_status('geolocation')
            ],
            'autolinker' => [
                'name' => __('Keywords Autolinker', 'frumbik-affiliate-hub'),
                'description' => __('Automatically convert keywords in content to affiliate links based on predefined keyword lists.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_AUTOLINKER_ENABLED,
                'default' => '0',
                'required' => false,
                'dependencies' => ['core_links'],
                'required_by' => [],
                'status' => $this->get_module_status('autolinker')
            ],
            'linkscanner' => [
                'name' => __('Link Scanner', 'frumbik-affiliate-hub'),
                'description' => __('Scan for broken/active links across your site with automated monitoring and reporting.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_LINKSCANNER_ENABLED,
                'default' => '1',
                'required' => false,
                'dependencies' => ['core_links'],
                'required_by' => [],
                'status' => $this->get_module_status('linkscanner')
            ],
            'useragent_detection' => [
                'name' => __('User Agent Detection', 'frumbik-affiliate-hub'),
                'description' => __('Browser and device detection for enhanced analytics. Automatically enabled when Enhanced Analytics is active.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_USERAGENT_ENABLED,
                'default' => '1',
                'required' => false,
                'dependencies' => ['analytics'],
                'required_by' => [],
                'status' => $this->get_module_status('useragent')
            ],
            'performance_monitor' => [
                'name' => __('Performance Monitor', 'frumbik-affiliate-hub'),
                'description' => __('Monitor system performance, database optimization and caching for better site speed.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_PERFORMANCE_MONITOR_ENABLED,
                'default' => '0',
                'required' => false,
                'dependencies' => [],
                'required_by' => [],
                'status' => $this->get_module_status('performance')
            ],
            'health_monitor' => [
                'name' => __('Health Monitor', 'frumbik-affiliate-hub'),
                'description' => __('Monitor system health, error logging and diagnostic tools for maintaining optimal functionality.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_ENABLE_HEALTH_MONITORING,
                'default' => '1',
                'required' => false,
                'dependencies' => [],
                'required_by' => [],
                'status' => $this->get_module_status('health')
            ],
            'amazon_products' => [
                'name' => __('Amazon Products', 'frumbik-affiliate-hub'),
                'description' => __('Display Amazon products beautifully with product boxes, comparison tables, and bestseller grids. Includes geo-targeting for 22 marketplaces, automatic TOS compliance, and works even without API credentials in Zero-API manual mode. Connect Amazon Creators API for fully automatic product data enrichment — titles, prices, images, and ratings fetched and refreshed automatically.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_AMAZON_PRODUCTS_ENABLED,
                'default' => '0',
                'required' => false,
                'dependencies' => ['core_links'],
                'required_by' => [],
                'note' => __('Optional — requires Amazon API credentials or Zero-API mode.', 'frumbik-affiliate-hub'),
                'status' => $this->get_module_status('amazon_products')
            ],
            'google_analytics' => [
                'name' => __('Google Analytics 4', 'frumbik-affiliate-hub'),
                'description' => __('Send affiliate link and Amazon product click events to Google Analytics 4. Requires GA4 already active on your site or a Measurement ID.', 'frumbik-affiliate-hub'),
                'option_key' => Constants::OPTION_GA_ENABLED,
                'default' => '0',
                'required' => false,
                'dependencies' => ['click_tracking'],
                'required_by' => [],
                'status' => $this->get_module_status('google_analytics')
            ]
        ];
    }
    
    /**
     * Get module status
     */
    private function get_module_status($module_type) {
        switch ($module_type) {
            case 'core':
                return 'active'; // Always active

            case 'click_tracking':
                return get_option(Constants::OPTION_ENABLE_STATS, '1') ? 'active' : 'inactive';

            case 'analytics':
                return get_option(Constants::OPTION_ENHANCED_ANALYTICS_ENABLED, '1') ? 'active' : 'inactive';

            case 'geolocation':
                return get_option(Constants::OPTION_ENABLE_GEOLOCATION, '1') ? 'active' : 'inactive';

            case 'autolinker':
                return get_option(Constants::OPTION_AUTOLINKER_ENABLED, '0') ? 'active' : 'inactive';

            case 'linkscanner':
                return get_option(Constants::OPTION_LINKSCANNER_ENABLED, '1') ? 'active' : 'inactive';

            case 'useragent':
                return get_option(Constants::OPTION_USERAGENT_ENABLED, '1') ? 'active' : 'inactive';

            case 'performance':
                return get_option(Constants::OPTION_PERFORMANCE_MONITOR_ENABLED, '0') ? 'active' : 'inactive';

            case 'health':
                return get_option(Constants::OPTION_ENABLE_HEALTH_MONITORING, '1') ? 'active' : 'inactive';

            case 'amazon_products':
                return get_option(Constants::OPTION_AMAZON_PRODUCTS_ENABLED, '0') ? 'active' : 'inactive';

            case 'google_analytics':
                return get_option(Constants::OPTION_GA_ENABLED, '0') ? 'active' : 'inactive';

            default:
                return 'inactive';
        }
    }
    
    /**
     * Render modules tab content
     */
    public function render() {
        ?>
        <div aria-live="polite" class="save-status-region screen-reader-text"></div>
        <div class="modules-grid">
            <?php foreach ($this->modules as $module_key => $module): ?>
                <div class="module-card <?php echo esc_attr($module['status']); ?><?php echo esc_attr($module['required'] ? ' required-module' : ''); ?>">
                    <div class="module-header">
                        <div class="module-title-wrapper">
                            <h3 class="module-title"><?php echo esc_html($module['name']); ?></h3>
                            <div class="module-toggle">
                                <?php if ($module['required']): ?>
                                    <span class="toggle-disabled">
                                        <span class="dashicons dashicons-lock"></span>
                                        <?php esc_html_e('Required', 'frumbik-affiliate-hub'); ?>
                                    </span>
                                <?php else: ?>
                                    <label class="toggle-switch" for="<?php echo esc_attr($module_key); ?>">
                                        <input
                                            type="checkbox"
                                            id="<?php echo esc_attr( $module_key ); ?>"
                                            name="modules[<?php echo esc_attr( $module_key ); ?>]"
                                            value="1"
                                            role="switch"
                                            aria-checked="<?php echo \esc_attr( ( $module['status'] === 'active' ) ? 'true' : 'false' ); ?>"
                                            aria-label="<?php
                                            // translators: %s is the module name.
                                            echo esc_attr( sprintf( __( 'Toggle %s module', 'frumbik-affiliate-hub' ), $module['name'] ) ); ?>"
                                            <?php checked( $module['status'], 'active' ); ?>
                                            data-dependencies="<?php echo esc_attr( wp_json_encode( $module['dependencies'] ) ); ?>"
                                            data-required-by="<?php echo esc_attr( wp_json_encode( $module['required_by'] ) ); ?>"
                                        />
                                        <span class="toggle-slider"></span>
                                    </label>
                                <?php endif; ?>
                            </div>
                        </div>
                        <div class="module-status">
                            <?php if ($module['status'] === 'active'): ?>
                                <span class="status-badge active">
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <?php esc_html_e('Active', 'frumbik-affiliate-hub'); ?>
                                </span>
                            <?php else: ?>
                                <span class="status-badge inactive">
                                    <span class="dashicons dashicons-dismiss"></span>
                                    <?php esc_html_e('Inactive', 'frumbik-affiliate-hub'); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    
                    <div class="module-description">
                        <p><?php echo esc_html($module['description']); ?></p>
                    </div>
                    
                    <?php if (!empty($module['dependencies'])): ?>
                        <div class="module-dependencies">
                            <strong><?php esc_html_e('Requires:', 'frumbik-affiliate-hub'); ?></strong>
                            <?php 
                            $dep_names = array_map(function($dep) {
                                return $this->modules[$dep]['name'] ?? $dep;
                            }, $module['dependencies']);
                            echo esc_html(implode(', ', $dep_names));
                            ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($module['required_by'])): ?>
                        <div class="module-required-by">
                            <strong><?php esc_html_e('Required by:', 'frumbik-affiliate-hub'); ?></strong>
                            <?php
                            $req_names = array_map(function($req) {
                                return $this->modules[$req]['name'] ?? $req;
                            }, $module['required_by']);
                            echo esc_html(implode(', ', $req_names));
                            ?>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($module['note'])): ?>
                        <div class="module-note">
                            <span class="dashicons dashicons-info-outline"></span>
                            <?php echo esc_html($module['note']); ?>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- Dependency Warning Modal -->
        <div id="dependency-warning-modal" class="dependency-modal" style="display: none;">
            <div class="modal-overlay"></div>
            <div class="modal-content" role="dialog" aria-modal="true" aria-labelledby="dependency-modal-title">
                <div class="modal-header">
                    <h3 id="dependency-modal-title"><?php esc_html_e('Dependency Warning', 'frumbik-affiliate-hub'); ?></h3>
                    <button type="button" class="modal-close" aria-label="<?php esc_attr_e('Close dialog', 'frumbik-affiliate-hub'); ?>">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <p id="dependency-message"></p>
                    <div class="affected-modules" id="affected-modules"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="button" id="cancel-change"><?php esc_html_e('Cancel', 'frumbik-affiliate-hub'); ?></button>
                    <button type="button" class="button button-primary" id="confirm-change"><?php esc_html_e('Continue Anyway', 'frumbik-affiliate-hub'); ?></button>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Save modules settings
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
                 ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_modules' ) ) {
                return false;
            }

            // Extract only the modules field we need
            $data = array(
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array values sanitized via array_map('sanitize_text_field').
                'modules' => isset($_POST['modules']) && is_array($_POST['modules']) ? array_map('sanitize_text_field', array_map('wp_unslash', $_POST['modules'])) : array()
            );
        }
        
        if (!isset($data['modules'])) {
            return true; // No modules data to save
        }
        
        $modules = $data['modules'];
        
        foreach ($this->modules as $module_key => $module_config) {
            if ($module_config['required']) {
                continue; // Skip required modules
            }
            
            $is_enabled = isset($modules[$module_key]) && $modules[$module_key] === '1';
            $option_key = $module_config['option_key'];
            
            // Store as '1'/'0' strings to ensure update_option() works even when
            // the option doesn't yet exist (WordPress skips update if old == new == false).
            update_option($option_key, $is_enabled ? '1' : '0');
        }
        
        // Always return true for now to test if this fixes the issue
        return true;
    }
}

