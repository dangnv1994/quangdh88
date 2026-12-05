<?php
namespace Frumbik\AffiliateHub\Modules\LinkScanner;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class AdminPage {
    
    private $active_tab = 'affiliate-links';
    
    public function __construct() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab routing check, no data modification.
        $this->active_tab = isset($_GET['tab']) ? \sanitize_text_field( \wp_unslash( $_GET['tab'] ) ) : 'affiliate-links';
    }
    
    public function render() {
        ?>
        <div class="wrap">
            <h1 class="wp-heading-inline">
                <span class="dashicons dashicons-search" style="margin-right: 8px; color: #3c434a;"></span>
                <?php echo esc_html__('Link Scanner', 'frumbik-affiliate-hub'); ?>
            </h1>
            
            <div class="page-title-action-wrapper" style="margin-bottom: 20px;">
                <a href="<?php echo esc_url(admin_url('admin.php?page=frumbik-unified-settings&tab=linkscanner')); ?>"
                   class="page-title-action">
                    <span class="dashicons dashicons-admin-settings" style="margin-right: 4px; font-size: 16px; vertical-align: text-top;"></span>
                    <?php echo \esc_html__('Scanner Settings', 'frumbik-affiliate-hub'); ?>
                </a>
            </div>
            
            <!-- Unified Header Notice -->
            <div class="notice notice-info analytics-header-notice" style="margin-bottom: 20px; border-left: 4px solid #0073aa;">
                <p>
                    <strong><?php echo esc_html__('Link Scanner Dashboard', 'frumbik-affiliate-hub'); ?></strong> - 
                    <?php echo esc_html__('Monitor and analyze your affiliate links and content links for broken or inactive URLs.', 'frumbik-affiliate-hub'); ?>
                </p>
            </div>
            
            <!-- Tabbed Navigation -->
            <nav class="nav-tab-wrapper analytics-nav-wrapper" style="margin-bottom: 20px;" role="tablist">
                <a href="<?php echo esc_url(add_query_arg(['tab' => 'affiliate-links'], remove_query_arg('tab'))); ?>"
                   class="nav-tab <?php echo esc_attr($this->active_tab === 'affiliate-links' ? 'nav-tab-active' : ''); ?>"
                   id="tab-affiliate-links" role="tab" aria-selected="<?php echo esc_attr($this->active_tab === 'affiliate-links' ? 'true' : 'false'); ?>" aria-controls="affiliate-links-container">
                    <span class="dashicons dashicons-admin-links" style="margin-right: 6px;"></span>
                    <?php echo \esc_html__('Affiliate Links Scanner', 'frumbik-affiliate-hub'); ?>
                </a>
                <a href="<?php echo \esc_url(\add_query_arg(['tab' => 'content-links'], \remove_query_arg('tab'))); ?>"
                   class="nav-tab <?php echo esc_attr($this->active_tab === 'content-links' ? 'nav-tab-active' : ''); ?>"
                   id="tab-content-links" role="tab" aria-selected="<?php echo esc_attr($this->active_tab === 'content-links' ? 'true' : 'false'); ?>" aria-controls="content-links-container">
                    <span class="dashicons dashicons-admin-page" style="margin-right: 6px;"></span>
                    <?php echo \esc_html__('Content Links Scanner', 'frumbik-affiliate-hub'); ?>
                </a>
            </nav>
            
            <!-- Tab Content Container -->
            <div class="analytics-container">
                <!-- Always render both tabs, but hide inactive ones with CSS -->
                <div id="affiliate-links-container" role="tabpanel" aria-labelledby="tab-affiliate-links" style="<?php echo esc_attr($this->active_tab !== 'affiliate-links' ? 'display: none;' : ''); ?>">
                    <?php $this->render_affiliate_links_tab(); ?>
                </div>
                <div id="content-links-container" role="tabpanel" aria-labelledby="tab-content-links" style="<?php echo esc_attr($this->active_tab !== 'content-links' ? 'display: none;' : ''); ?>">
                    <?php $this->render_content_links_tab(); ?>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render Affiliate Links Scanner Tab
     */
    private function render_affiliate_links_tab() {
        ?>
        <div class="analytics-tab-content" id="affiliate-links-tab">
            <!-- Quick Stats Cards Row - Using Analytics Style -->
            <div class="analytics-summary">
                <div class="summary-card">
                    <h3><?php echo esc_html__('Total Affiliate Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="affiliate-total-links"></div>
                    <div class="summary-unit"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Active Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="affiliate-active-links" style="color: #46b450;"></div>
                    <div class="summary-unit" id="affiliate-active-change"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Broken Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="affiliate-broken-links" style="color: #dc3232;"></div>
                    <div class="summary-unit" id="affiliate-broken-change"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Forbidden Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="affiliate-forbidden-links" style="color: #ffb900;"></div>
                    <div class="summary-unit" id="affiliate-forbidden-change"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Ignored Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="affiliate-ignored-links" style="color: #666;"></div>
                    <div class="summary-unit" id="affiliate-ignored-change"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Last Scan', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="affiliate-last-scan" style="font-size: 18px;"></div>
                    <div class="summary-unit" id="affiliate-scan-status"><?php esc_html_e('Loading...', 'frumbik-affiliate-hub'); ?></div>
                </div>
            </div>
            

            
            <!-- Scanner Controls & Chart Section - Side by Side -->
            <div class="analytics-side-by-side">
                <!-- Scanner Controls -->
                <div class="left-column">
                    <div class="chart-container">
                        <h3><?php echo esc_html__('Scanner Controls', 'frumbik-affiliate-hub'); ?></h3>
                        <div class="scanner-controls-content">
                            <!-- Scan Controls -->
                            <div class="scanner-controls-section" style="margin-bottom: 20px;">
                                <div class="scanner-control-buttons" style="margin-bottom: 15px;">
                                    <button id="ah-start-affiliate-scan" class="button button-primary button-large">
                                        <span class="dashicons dashicons-search" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Start Affiliate Scan', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                    <button id="ah-pause-affiliate-scan" class="button button-secondary" style="display:none;">
                                        <span class="dashicons dashicons-controls-pause" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Pause', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                    <button id="ah-resume-affiliate-scan" class="button button-secondary" style="display:none;">
                                        <span class="dashicons dashicons-controls-play" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Resume', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                </div>
                                
                                <div class="scanner-control-buttons">
                                    <button id="ah-cancel-affiliate-scan" class="button" style="display:none;">
                                        <span class="dashicons dashicons-no" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Cancel', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                    <button id="ah-force-finish-affiliate" class="button button-secondary" style="display:none;">
                                        <span class="dashicons dashicons-yes" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Force Finish', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Scan Options -->
                            <div class="scanner-options-section">
                                <h4 style="margin-bottom: 10px;"><?php echo esc_html__('Scan Options', 'frumbik-affiliate-hub'); ?></h4>
                                <label class="scanner-option">
                                    <input type="checkbox" id="ah-include-ignored-affiliate"> 
                                    <?php echo esc_html__('Include ignored affiliate links', 'frumbik-affiliate-hub'); ?>
                                </label>
                                <label class="scanner-option">
                                    <input type="checkbox" id="ah-full-rescan-affiliate"> 
                                    <?php echo esc_html__('Force full rescan (ignore cache)', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Status Chart -->
                <div class="right-column">
                    <div class="chart-container">
                        <h3><?php echo esc_html__('Affiliate Links Status', 'frumbik-affiliate-hub'); ?></h3>
                        <div id="ah-affiliate-scan-chart" class="chart-placeholder"></div>
                    </div>
                </div>
            </div>
            
            <!-- Affiliate Links Results Table -->
            <div class="analytics-card analytics-full-width">
                <div class="analytics-card-header">
                    <h3><?php echo esc_html__('Affiliate Links Scan Results', 'frumbik-affiliate-hub'); ?></h3>
                </div>
                <div class="analytics-card-content">
                    <!-- Table Filters -->
                    <div class="analytics-table-filters" style="margin-bottom: 20px;">
                        <div class="analytics-filter-row">
                            <div class="analytics-filter-group">
                                <label for="affiliate-status-filter"><?php echo esc_html__('Status:', 'frumbik-affiliate-hub'); ?></label>
                                <select id="affiliate-status-filter" class="analytics-filter-select">
                                    <option value=""><?php echo esc_html__('All Statuses', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="active"><?php echo esc_html__('Active', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="broken"><?php echo esc_html__('Broken', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="forbidden"><?php echo esc_html__('Forbidden', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="pending"><?php echo esc_html__('Pending', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="not_found"><?php echo esc_html__('Not Found', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="server_error"><?php echo esc_html__('Server Error', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="network_error"><?php echo esc_html__('Network Error', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="domain_not_found"><?php echo esc_html__('Domain Not Found', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="timeout"><?php echo esc_html__('Timeout', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="ssl_error"><?php echo esc_html__('SSL Error', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="failed"><?php echo esc_html__('Failed', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="skipped"><?php echo esc_html__('Skipped', 'frumbik-affiliate-hub'); ?></option>
                                </select>
                            </div>
                            
                            <div class="analytics-filter-group">
                                <label for="affiliate-search-filter"><?php echo \esc_html__('Search:', 'frumbik-affiliate-hub'); ?></label>
                                <input type="text" id="affiliate-search-filter" class="analytics-filter-input" 
                                       placeholder="<?php echo \esc_attr__('Search affiliate links...', 'frumbik-affiliate-hub'); ?>">
                            </div>
                            
                            <div class="analytics-filter-group">
                                <label>
                                    <input type="checkbox" id="affiliate-show-ignored" style="margin-right: 8px;">
                                    <?php echo esc_html__('Show only ignored links', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </div>
                            
                            <div class="analytics-filter-group">
                                <button id="affiliate-apply-filters" class="button button-secondary">
                                    <span class="dashicons dashicons-filter" style="margin-right: 5px;"></span>
                                    <?php echo esc_html__('Apply Filters', 'frumbik-affiliate-hub'); ?>
                                </button>
                                <button id="affiliate-clear-filters" class="button">
                                    <span class="dashicons dashicons-dismiss" style="margin-right: 5px;"></span>
                                    <?php echo esc_html__('Clear', 'frumbik-affiliate-hub'); ?>
                                </button>
                                <button id="ah-export-affiliate-csv" class="button button-secondary">
                                    <span class="dashicons dashicons-download" style="margin-right: 5px;"></span>
                                    <?php echo esc_html__('Export CSV', 'frumbik-affiliate-hub'); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Bulk Actions (2.4.0) -->
                    <div class="frumbik-bulk-actions" style="margin-bottom: 15px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                        <select id="affiliate-bulk-action" class="analytics-filter-select">
                            <option value=""><?php echo esc_html__('Bulk actions', 'frumbik-affiliate-hub'); ?></option>
                            <option value="replace_destination"><?php echo esc_html__('Replace destination URL', 'frumbik-affiliate-hub'); ?></option>
                            <option value="disable_draft"><?php echo esc_html__('Disable links (set to draft)', 'frumbik-affiliate-hub'); ?></option>
                        </select>
                        <input type="url" id="affiliate-bulk-url" placeholder="https://new-destination.example" style="display:none; min-width: 280px;" class="analytics-filter-input" />
                        <button id="affiliate-bulk-apply" class="button button-secondary"><?php echo esc_html__('Apply to selected', 'frumbik-affiliate-hub'); ?></button>
                        <span id="affiliate-bulk-status" class="description"></span>
                    </div>

                    <!-- Pagination Controls Top -->
                    <div class="pagination-info" style="margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center;">
                        <span id="affiliate-results-info"><?php esc_html_e('Loading...', 'frumbik-affiliate-hub'); ?></span>
                        <div class="pagination-controls">
                            <label><?php echo esc_html__('Show:', 'frumbik-affiliate-hub'); ?></label>
                            <select id="affiliate-per-page" class="analytics-filter-select">
                                <option value="25">25</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                            <span><?php echo esc_html__('entries', 'frumbik-affiliate-hub'); ?></span>
                        </div>
                    </div>
                    
                    <!-- Results Table with Analytics Styling -->
                    <div class="table-container activity-table-container">
                        <table id="affiliate-links-table" class="analytics-table activity-table">
                            <thead>
                                <tr>
                                    <th scope="col" style="width:28px;"><input type="checkbox" id="affiliate-select-all" aria-label="<?php echo esc_attr__('Select all', 'frumbik-affiliate-hub'); ?>" /></th>
                                    <th scope="col" class="sortable" data-sort="link_title"><?php echo esc_html__('Affiliate Link', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col" class="sortable" data-sort="destination_url"><?php echo esc_html__('Destination URL', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col" class="sortable" data-sort="status"><?php echo esc_html__('Status', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col" class="sortable" data-sort="response_code"><?php echo esc_html__('Response Code', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col" class="sortable" data-sort="last_checked"><?php echo esc_html__('Last Checked', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col"><?php echo esc_html__('Actions', 'frumbik-affiliate-hub'); ?></th>
                                </tr>
                            </thead>
                            <tbody id="affiliate-links-tbody">
                                <tr class="analytics-loading-row">
                                    <td colspan="7" class="analytics-loading-cell">
                                        <div class="analytics-loading-content">
                                            <span class="spinner is-active" style="float: none; margin-right: 10px;"></span>
                                            <?php echo esc_html__('Loading affiliate links data...', 'frumbik-affiliate-hub'); ?>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Bottom Pagination with Analytics Style -->
                    <div class="activity-pagination" id="affiliate-pagination" style="display: none;">
                        <div class="pagination-nav">
                            <button id="affiliate-prev" class="pagination-btn" disabled>
                                <span class="dashicons dashicons-arrow-left-alt2"></span>
                                <?php echo esc_html__('Previous', 'frumbik-affiliate-hub'); ?>
                            </button>
                            
                            <div class="pagination-pages" id="affiliate-pages">
                                <!-- Page numbers will be generated by JavaScript -->
                            </div>
                            
                            <button id="affiliate-next" class="pagination-btn" disabled>
                                <?php echo esc_html__('Next', 'frumbik-affiliate-hub'); ?>
                                <span class="dashicons dashicons-arrow-right-alt2"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render Content Links Scanner Tab
     */
    private function render_content_links_tab() {
        ?>
        <div class="analytics-tab-content" id="content-links-tab">
            <!-- Quick Stats Cards Row - Using Analytics Style -->
            <div class="analytics-summary">
                <div class="summary-card">
                    <h3><?php echo esc_html__('Total Content Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="content-total-links"></div>
                    <div class="summary-unit"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Active Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="content-active-links" style="color: #46b450;"></div>
                    <div class="summary-unit" id="content-active-change"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Broken Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="content-broken-links" style="color: #dc3232;"></div>
                    <div class="summary-unit" id="content-broken-change"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Forbidden Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="content-forbidden-links" style="color: #ff8c00;"></div>
                    <div class="summary-unit" id="content-forbidden-change"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Ignored Links', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="content-ignored-links" style="color: #666;"></div>
                    <div class="summary-unit" id="content-ignored-change"></div>
                </div>
                
                <div class="summary-card">
                    <h3><?php echo esc_html__('Last Scan', 'frumbik-affiliate-hub'); ?></h3>
                    <div class="summary-value" id="content-last-scan" style="font-size: 18px;"></div>
                    <div class="summary-unit" id="content-scan-status"><?php esc_html_e('Loading...', 'frumbik-affiliate-hub'); ?></div>
                </div>
            </div>
            
            <!-- Controls and Chart Side by Side -->
            <div class="analytics-side-by-side">
                <!-- Scanner Controls -->
                <div class="left-column">
                    <div class="chart-container">
                        <h3><?php echo esc_html__('Content Scanner Controls', 'frumbik-affiliate-hub'); ?></h3>
                        <div class="scanner-controls-content">
                            <!-- Post Type Selection -->
                            <div class="scanner-controls-section" style="margin-bottom: 20px;">
                                <h4 style="margin-bottom: 10px;"><?php echo esc_html__('Content Types to Scan', 'frumbik-affiliate-hub'); ?></h4>
                                <div class="content-post-types" style="margin-bottom: 15px;">
                                    <?php // name="post_types[]" is what the dashboard JS collects — without it the selection never reached the scan request. ?>
                                    <label class="scanner-option">
                                        <input type="checkbox" id="scan-posts" name="post_types[]" value="post" checked>
                                        <?php echo esc_html__('Posts', 'frumbik-affiliate-hub'); ?>
                                    </label>
                                    <label class="scanner-option">
                                        <input type="checkbox" id="scan-pages" name="post_types[]" value="page" checked>
                                        <?php echo esc_html__('Pages', 'frumbik-affiliate-hub'); ?>
                                    </label>
                                    <label class="scanner-option">
                                        <input type="checkbox" id="scan-custom-posts" name="post_types[]" value="custom">
                                        <?php echo esc_html__('Custom Post Types', 'frumbik-affiliate-hub'); ?>
                                    </label>
                                </div>
                            </div>
                            
                            <!-- Scan Controls -->
                            <div class="scanner-controls-section" style="margin-bottom: 20px;">
                                <div class="scanner-control-buttons" style="margin-bottom: 15px;">
                                    <button id="ah-start-content-scan" class="button button-primary button-large">
                                        <span class="dashicons dashicons-search" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Start Content Scan', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                    <button id="ah-pause-content-scan" class="button button-secondary" style="display:none;">
                                        <span class="dashicons dashicons-controls-pause" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Pause', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                    <button id="ah-resume-content-scan" class="button button-secondary" style="display:none;">
                                        <span class="dashicons dashicons-controls-play" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Resume', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                </div>
                                
                                <div class="scanner-control-buttons">
                                    <button id="ah-cancel-content-scan" class="button" style="display:none;">
                                        <span class="dashicons dashicons-no" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Cancel', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                    <button id="ah-force-finish-content" class="button button-secondary" style="display:none;">
                                        <span class="dashicons dashicons-yes" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Force Finish', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                    <button id="ah-process-pending-content" class="button button-primary" style="display:none;">
                                        <span class="dashicons dashicons-update" style="margin-right: 5px;"></span>
                                        <?php echo esc_html__('Process PENDING', 'frumbik-affiliate-hub'); ?>
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Scan Options -->
                            <div class="scanner-options-section">
                                <h4 style="margin-bottom: 10px;"><?php echo esc_html__('Scan Options', 'frumbik-affiliate-hub'); ?></h4>
                                <label class="scanner-option">
                                    <input type="checkbox" id="ah-include-ignored-content"> 
                                    <?php echo esc_html__('Include ignored content links', 'frumbik-affiliate-hub'); ?>
                                </label>
                                <label class="scanner-option">
                                    <input type="checkbox" id="ah-full-rescan-content"> 
                                    <?php echo esc_html__('Force full rescan (ignore cache)', 'frumbik-affiliate-hub'); ?>
                                </label>
                                <label class="scanner-option">
                                    <input type="checkbox" id="ah-deep-scan-content"> 
                                    <?php echo esc_html__('Deep scan (check all external links)', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Status Chart -->
                <div class="right-column">
                    <div class="chart-container">
                        <h3><?php echo esc_html__('Content Links Status', 'frumbik-affiliate-hub'); ?></h3>
                        <div id="ah-content-scan-chart" class="chart-placeholder"></div>
                    </div>
                </div>
            </div>
            
            <!-- Content Links Results Table -->
            <div class="analytics-card analytics-full-width">
                <div class="analytics-card-header">
                    <h3><?php echo esc_html__('Content Links Results', 'frumbik-affiliate-hub'); ?></h3>
                </div>
                <div class="analytics-card-content">
                    <!-- Table Filters -->
                    <div class="analytics-table-filters" style="margin-bottom: 20px;">
                        <div class="analytics-filter-row">
                            <div class="analytics-filter-group">
                                <label for="content-status-filter"><?php echo esc_html__('Status:', 'frumbik-affiliate-hub'); ?></label>
                                <select id="content-status-filter" class="analytics-filter-select">
                                    <option value=""><?php echo esc_html__('All Statuses', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="active"><?php echo esc_html__('Active', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="broken"><?php echo esc_html__('Broken', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="forbidden"><?php echo esc_html__('Forbidden', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="pending"><?php echo esc_html__('Pending', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="not_found"><?php echo esc_html__('Not Found', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="server_error"><?php echo esc_html__('Server Error', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="network_error"><?php echo esc_html__('Network Error', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="domain_not_found"><?php echo esc_html__('Domain Not Found', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="timeout"><?php echo esc_html__('Timeout', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="ssl_error"><?php echo esc_html__('SSL Error', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="failed"><?php echo esc_html__('Failed', 'frumbik-affiliate-hub'); ?></option>
                                    <option value="skipped"><?php echo esc_html__('Skipped', 'frumbik-affiliate-hub'); ?></option>
                                </select>
                            </div>
                            
                            <div class="analytics-filter-group">
                                <label for="content-search-filter"><?php echo \esc_html__('Search:', 'frumbik-affiliate-hub'); ?></label>
                                <input type="text" id="content-search-filter" class="analytics-filter-input" 
                                       placeholder="<?php echo \esc_attr__('Search content links...', 'frumbik-affiliate-hub'); ?>">
                            </div>
                            
                            <div class="analytics-filter-group">
                                <label>
                                    <input type="checkbox" id="content-show-ignored" style="margin-right: 8px;">
                                    <?php echo esc_html__('Show only ignored links', 'frumbik-affiliate-hub'); ?>
                                </label>
                            </div>
                            
                            <div class="analytics-filter-group">
                                <button id="content-apply-filters" class="button button-secondary">
                                    <span class="dashicons dashicons-filter" style="margin-right: 5px;"></span>
                                    <?php echo esc_html__('Apply Filters', 'frumbik-affiliate-hub'); ?>
                                </button>
                                <button id="content-clear-filters" class="button">
                                    <span class="dashicons dashicons-dismiss" style="margin-right: 5px;"></span>
                                    <?php echo esc_html__('Clear', 'frumbik-affiliate-hub'); ?>
                                </button>
                                <button id="content-export-csv" class="button button-secondary">
                                    <span class="dashicons dashicons-download" style="margin-right: 5px;"></span>
                                    <?php echo esc_html__('Export CSV', 'frumbik-affiliate-hub'); ?>
                                </button>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Pagination Controls Top -->
                    <div class="pagination-info" style="margin-bottom: 15px; display: flex; justify-content: space-between; align-items: center;">
                        <span id="content-results-info"><?php esc_html_e('Loading...', 'frumbik-affiliate-hub'); ?></span>
                        <div class="pagination-controls">
                            <label><?php echo esc_html__('Show:', 'frumbik-affiliate-hub'); ?></label>
                            <select id="content-per-page" class="analytics-filter-select">
                                <option value="25">25</option>
                                <option value="50">50</option>
                                <option value="100">100</option>
                            </select>
                            <span><?php echo esc_html__('entries', 'frumbik-affiliate-hub'); ?></span>
                        </div>
                    </div>
                    
                    <!-- Results Table with Analytics Styling -->
                    <div class="table-container activity-table-container">
                        <table id="content-links-table" class="analytics-table activity-table">
                            <thead>
                                <tr>
                                    <th scope="col" class="sortable" data-sort="link_url"><?php echo esc_html__('URL', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col" class="sortable" data-sort="post_title"><?php echo esc_html__('Found in Post', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col" class="sortable" data-sort="status"><?php echo esc_html__('Status', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col" class="sortable" data-sort="response_code"><?php echo esc_html__('Response', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col" class="sortable" data-sort="last_check"><?php echo esc_html__('Last Check', 'frumbik-affiliate-hub'); ?> <span class="sort-icon">↕</span></th>
                                    <th scope="col"><?php echo esc_html__('Actions', 'frumbik-affiliate-hub'); ?></th>
                                </tr>
                            </thead>
                            <tbody id="content-links-tbody">
                                <tr class="analytics-loading-row">
                                    <td colspan="6" class="analytics-loading-cell">
                                        <div class="analytics-loading-content">
                                            <span class="spinner is-active" style="float: none; margin-right: 10px;"></span>
                                            <?php echo esc_html__('Loading content links data...', 'frumbik-affiliate-hub'); ?>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <!-- Bottom Pagination with Analytics Style -->
                    <div class="activity-pagination" id="content-pagination" style="display: none;">
                        <div class="pagination-nav">
                            <button id="content-prev" class="pagination-btn" disabled>
                                <span class="dashicons dashicons-arrow-left-alt2"></span>
                                <?php echo esc_html__('Previous', 'frumbik-affiliate-hub'); ?>
                            </button>

                            <div class="pagination-pages" id="content-pages">
                                <!-- Page numbers will be generated by JavaScript -->
                            </div>

                            <button id="content-next" class="pagination-btn" disabled>
                                <?php echo esc_html__('Next', 'frumbik-affiliate-hub'); ?>
                                <span class="dashicons dashicons-arrow-right-alt2"></span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php
    }
}