<?php

namespace Frumbik\AffiliateHub\Modules;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Link Scanner Module
 *
 * @package AffiliateHub
 * @subpackage Modules
 */

use Frumbik\AffiliateHub\Core\Constants;

class LinkScanner implements ModuleInterface {

    const CRON_HOOK = 'frumbik_linkscanner_process';
    const CRON_HOOK_AUTOSCAN = 'frumbik_linkscanner_auto_scan';

    /**
     * Allowlisted email redirect targets.
     *
     * @var array<string, string>
     */
    private static $email_redirect_targets = array(
        'scanner'  => 'admin.php?page=frumbik-link-scanner',
        'settings' => 'admin.php?page=frumbik-unified-settings&tab=linkscanner',
    );

    public function __construct() {
        // Register AJAX handlers immediately in constructor
        \add_action('wp_ajax_frumbik_start_scan', array($this, 'ajax_start_scan'));
        \add_action('wp_ajax_frumbik_get_scan_status', array($this, 'ajax_get_scan_status'));
        \add_action('wp_ajax_frumbik_export_scan', array($this, 'ajax_export_scan'));
        \add_action('wp_ajax_frumbik_scan_details', array($this, 'ajax_scan_details'));
        \add_action('wp_ajax_frumbik_retry_link', array($this, 'ajax_retry_link'));
        \add_action('wp_ajax_frumbik_recheck_link_now', array($this, 'ajax_recheck_link_now'));
        \add_action('wp_ajax_frumbik_immediate_recheck', array($this, 'ajax_recheck_link_now'));
        \add_action('wp_ajax_frumbik_ignore_link', array($this, 'ajax_ignore_link'));
        \add_action('wp_ajax_frumbik_unignore_link', array($this, 'ajax_unignore_link'));
        \add_action('wp_ajax_frumbik_ignore_content_link', array($this, 'ajax_ignore_content_link'));
        \add_action('wp_ajax_frumbik_recheck_content_link', array($this, 'ajax_recheck_content_link'));
        \add_action('wp_ajax_frumbik_toggle_scanner_animation', array($this, 'ajax_toggle_animations'));
        \add_action('wp_ajax_frumbik_pause_scan', array($this, 'ajax_pause_scan'));
        \add_action('wp_ajax_frumbik_resume_scan', array($this, 'ajax_resume_scan'));
        \add_action('wp_ajax_frumbik_cancel_scan', array($this, 'ajax_cancel_scan'));
        // BUGFIX: Add new AJAX endpoint to force finish stuck scans
        \add_action('wp_ajax_frumbik_force_finish_scan', array($this, 'ajax_force_finish_scan'));
        
        // Processing endpoint
        \add_action('wp_ajax_frumbik_process_pending', array($this, 'ajax_process_pending'));
        
        // Chart/Stats endpoints for dashboard
        \add_action('wp_ajax_frumbik_get_affiliate_scan_stats', array($this, 'ajax_get_affiliate_stats'));
        \add_action('wp_ajax_frumbik_get_content_scan_stats', array($this, 'ajax_get_content_stats'));
        \add_action('wp_ajax_frumbik_get_affiliate_scan_results', array($this, 'ajax_get_affiliate_results'));
        \add_action('wp_ajax_frumbik_get_content_scan_results', array($this, 'ajax_get_content_results'));
        \add_action('wp_ajax_frumbik_export_affiliate_csv', array($this, 'ajax_export_affiliate_csv'));
        \add_action('wp_ajax_frumbik_export_content_csv', array($this, 'ajax_export_content_csv'));

        // Bulk action endpoint
        \add_action('wp_ajax_frumbik_linkscanner_bulk_action', array($this, 'ajax_bulk_action'));

        // Broken-link actions (2.4.0): auto-disable notice + restore.
        \add_action('admin_notices', array($this, 'render_autodisabled_notice'));
        \add_action('wp_ajax_frumbik_restore_disabled_link', array($this, 'ajax_restore_disabled_link'));
        \add_action('wp_ajax_frumbik_dismiss_autodisabled', array($this, 'ajax_dismiss_autodisabled'));

        // Email redirect handler (works for both logged-in and anonymous users).
        \add_action('wp_ajax_frumbik_email_redirect', array($this, 'handle_email_redirect'));
        \add_action('wp_ajax_nopriv_frumbik_email_redirect', array($this, 'handle_email_redirect'));
    }

    public function init() {
        if (!$this->is_enabled()) {
            return;
        }

    // Ensure DB schema is up to date
    $db = new LinkScanner\DB();
    $db->ensure_schema();

        // Admin UI
    \add_action('admin_menu', array($this, 'register_admin'));
    \add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));

        // Cron processing
    \add_action(self::CRON_HOOK, array($this, 'process_batch'));

        // Auto-scan cron
        \add_action(self::CRON_HOOK_AUTOSCAN, array($this, 'handle_autoscan'));
        \add_filter('cron_schedules', array($this, 'register_autoscan_schedules'));
    }

    public function get_info() {
        return array(
            'name' => 'Link Scanner',
            'description' => 'Scans posts for broken/forbidden links',
            'version' => '0.1',
        );
    }

    public function is_enabled() {
        return (bool) get_option(Constants::OPTION_LINKSCANNER_ENABLED, '1');
    }

    public function register_admin() {
        // Link Scanner is now registered in Core\Admin.php to maintain proper menu hierarchy
        // This method is kept for interface compatibility but doesn't register duplicate menu
    }

    public function enqueue_admin_assets($hook) {
        // The link scanner page can appear under different admin hooks (e.g. edit.php when added on CPT screens).
        // Check the hook string or fallback to the 'page' query var so the scripts are always enqueued on the scanner page.
        $is_scanner_page = false;
        if (is_string($hook) && strpos($hook, 'frumbik-link-scanner') !== false) {
            $is_scanner_page = true;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page detection for script enqueuing, no data modification.
        if (!$is_scanner_page && isset($_GET['page']) && \sanitize_text_field(\wp_unslash($_GET['page'])) === 'frumbik-link-scanner') {
            $is_scanner_page = true;
        }
        if (!$is_scanner_page) {
            return;
        }

        // ApexCharts for better performance and visual appearance - using local file
        \wp_enqueue_script('frumbik-apexcharts', \plugins_url('assets/js/apexcharts.min.js', FRUMBIK_FILE), array(), '5.3.3', true);
        
        // Load Analytics Dashboard CSS for consistent styling
        \wp_enqueue_style('frumbik-analytics-dashboard', \plugins_url('assets/css/analytics-dashboard.css', FRUMBIK_FILE), array(), FRUMBIK_VERSION);

        // New enhanced dashboard JavaScript (replaces old link-scanner-admin.js)
        \wp_enqueue_script('frumbik-link-scanner-dashboard', \plugins_url('assets/js/link-scanner-dashboard.js', FRUMBIK_FILE), array('frumbik-apexcharts', 'jquery'), FRUMBIK_VERSION, true);
            // Build post types list for selective scanning
            $pts = get_post_types(array('public' => true), 'objects');
            $post_types = array();
            foreach ($pts as $key => $obj) {
                $post_types[] = array('name' => $key, 'label' => $obj->labels->singular_name);
            }

            \wp_localize_script('frumbik-link-scanner-dashboard', 'FrumbikLinkScanner', array(
                    'ajax_url' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('frumbik_linkscanner'),
                    'strings' => array(
                        'start_scan' => __('Start scan', 'frumbik-affiliate-hub'),
                        'confirm_retry' => __('Retry this link?', 'frumbik-affiliate-hub'),
                        'confirm_ignore' => __('Ignore this link?', 'frumbik-affiliate-hub')
                    ),
                    'chart' => array(
                        'disable_animations' => (bool) get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS, false),
                        'debounce_ms' => (int) get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_LINK_SCANNER_DEBOUNCE_MS, 200)
                    ),
                    'post_types' => $post_types,
                    'endpoints' => array(
                        'start' => 'frumbik_start_scan',
                        'status' => 'frumbik_get_scan_status',
                        'details' => 'frumbik_scan_details',
                        'pause' => 'frumbik_pause_scan',
                        'resume' => 'frumbik_resume_scan',
                        'cancel' => 'frumbik_cancel_scan'
                    )
                ));
    }

    public function render_admin_page() {
        // Defensive fallback: ensure assets and localization are enqueued even if the admin_enqueue_scripts
        // hook didn't run for this specific hook name (common when the page is shown under CPT edit.php).
        if (function_exists('wp_script_is') && !wp_script_is('frumbik-link-scanner-dashboard', 'enqueued')) {
            // call the same enqueue routine with a scanner-like hook name to force localize data
            $this->enqueue_admin_assets('frumbik-link-scanner');
        }

        $admin = new LinkScanner\AdminPage();
        $admin->render();
    }

    public function ajax_start_scan() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }

            // Get scan type (content or affiliate) - NO DEFAULT to enforce explicit declaration
            $scan_type = isset($_POST['scan_type']) ? \sanitize_text_field(\wp_unslash($_POST['scan_type'])) : null;

            if (empty($scan_type) || !in_array($scan_type, ['affiliate', 'content'])) {
                \wp_send_json_error(array('message' => 'Invalid or missing scan_type parameter'));
                return;
            }

            // Get scan options
            $include_ignored_raw = isset( $_POST['include_ignored'] ) ? \sanitize_text_field( \wp_unslash( $_POST['include_ignored'] ) ) : '';
            $include_ignored = ( $include_ignored_raw === 'true' || $include_ignored_raw === '1' );
            $force_rescan_raw = isset( $_POST['force_rescan'] ) ? \sanitize_text_field( \wp_unslash( $_POST['force_rescan'] ) ) : '';
            $force_rescan = ( $force_rescan_raw === 'true' || $force_rescan_raw === '1' );

            // Accept optional post_types array from request (only used for content scan)
            $post_types = array();
            if ($scan_type === 'content' && isset($_POST['post_types']) && is_array($_POST['post_types'])) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Array values sanitized via array_map('sanitize_text_field').
                $post_types = \array_map('sanitize_text_field', \array_map('wp_unslash', $_POST['post_types']));
            }

            $scan_id = $this->start_scan_programmatic($scan_type, array(
                'include_ignored' => $include_ignored,
                'force_rescan'    => $force_rescan,
                'post_types'      => $post_types,
                'triggered_by'    => 'manual',
            ));

            if (false === $scan_id) {
                \wp_send_json_error(array('message' => 'Failed to start scan'));
                return;
            }

            \wp_send_json_success(array('scan_id' => $scan_id));
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    /**
     * Start a scan programmatically (without AJAX context).
     *
     * @param string $scan_type  'affiliate' or 'content'.
     * @param array  $options    Optional overrides: include_ignored, force_rescan, post_types, triggered_by.
     * @return int|false  Scan ID on success, false on failure.
     */
    public function start_scan_programmatic($scan_type, $options = array()) {
        if (empty($scan_type) || !in_array($scan_type, array('affiliate', 'content'), true)) {
            return false;
        }

        $defaults = array(
            'include_ignored' => false,
            'force_rescan'    => false,
            'post_types'      => array(),
            'triggered_by'    => 'programmatic',
        );
        $opts = \wp_parse_args($options, $defaults);

        $scanner = new LinkScanner\Scanner();
        $db      = new LinkScanner\DB();

        $scan_options = array(
            'scan_type'       => $scan_type,
            'post_types'      => \maybe_serialize($opts['post_types']),
            'include_ignored' => $opts['include_ignored'],
            'force_rescan'    => $opts['force_rescan'],
            'triggered_by'    => \sanitize_text_field($opts['triggered_by']),
        );

        $scan_id = $db->create_scan(array(
            'scan_type'  => $scan_type,
            'started_at' => \current_time('mysql'),
            'status'     => 'pending',
            'total_urls' => 0,
            'processed'  => 0,
            'options'    => \maybe_serialize($scan_options),
        ));

        if (!$scan_id) {
            return false;
        }

        // Extract links based on scan type
        if ($scan_type === 'affiliate') {
            $links_count = $scanner->queue_affiliate_links($scan_id, $opts['include_ignored'], $opts['force_rescan']);
        } else {
            $links_count = $scanner->queue_all_posts($scan_id, $opts['post_types'], $opts['include_ignored'], $opts['force_rescan']);
        }

        $db->update_scan($scan_id, array('total_urls' => $links_count, 'status' => 'running'));

        // Schedule immediate processing via WP-Cron
        \wp_schedule_single_event(time() + 1, self::CRON_HOOK, array($scan_id));
        \spawn_cron();

        return $scan_id;
    }

    public function ajax_pause_scan() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            $scan_id = isset($_POST['scan_id']) ? intval(\sanitize_text_field(\wp_unslash($_POST['scan_id']))) : 0;
            if (!$scan_id) \wp_send_json_error(array('message' => 'Invalid scan id'), 400);
            
            $db = new LinkScanner\DB();
            
            // BUGFIX: Verify scan exists and is not already finished
            $scan = $db->get_scan($scan_id);
            if (!$scan) {
                \wp_send_json_error(array('message' => 'Scan not found'), 404);
            }
            if (in_array($scan->status, ['finished', 'cancelled', 'failed'])) {
                \wp_send_json_error(array('message' => 'Scan already completed'), 400);
            }
            
            // Pause the scan in database
            $db->set_scan_paused($scan_id, true);
            
            // Clear any scheduled cron events to actually stop processing
            wp_clear_scheduled_hook(self::CRON_HOOK, array($scan_id));
            
            \wp_send_json_success(array('message' => 'paused', 'scan_id' => $scan_id));
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    public function ajax_resume_scan() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            
            $scan_id = isset($_POST['scan_id']) ? intval(\sanitize_text_field(\wp_unslash($_POST['scan_id']))) : 0;
            
            if (!$scan_id) {
                \wp_send_json_error(array('message' => 'Invalid scan id'), 400);
            }
            
            $db = new LinkScanner\DB();
            
            // BUGFIX: Verify scan exists and can be resumed
            $scan = $db->get_scan($scan_id);
            if (!$scan) {
                \wp_send_json_error(array('message' => 'Scan not found'), 404);
            }
            
            if (in_array($scan->status, ['finished', 'cancelled', 'failed'])) {
                \wp_send_json_error(array('message' => 'Scan already completed', 'status' => $scan->status), 400);
            }
            
            // BUGFIX: Clear any existing scheduled events first to prevent duplicates
            wp_clear_scheduled_hook(self::CRON_HOOK, array($scan_id));
            
            $db->set_scan_paused($scan_id, false);
            
            // Check if scan should be finished immediately
            if ($db->finish_scan_if_complete($scan_id)) {
                \wp_send_json_success(array('message' => 'resumed', 'status' => 'finished'));
                return;
            }
            
            // Schedule processing immediately if there are pending links
            \wp_schedule_single_event(time() + 3, self::CRON_HOOK, array($scan_id));
            
            // BUGFIX: Return current scan status so JavaScript can restart polling
            $scan_status = $db->get_scan($scan_id);
            
            \wp_send_json_success(array(
                'message' => 'resumed', 
                'status' => $scan_status ? $scan_status->status : 'running'
            ));
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    public function ajax_cancel_scan() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            $scan_id = isset($_POST['scan_id']) ? intval(\sanitize_text_field(\wp_unslash($_POST['scan_id']))) : 0;
            if (!$scan_id) \wp_send_json_error(array('message' => 'Invalid scan id'), 400);
            
            $db = new LinkScanner\DB();
            
            // Cancel the scan in database
            $db->set_scan_canceled($scan_id, true);
            
            // Clear any scheduled cron events for this scan
            wp_clear_scheduled_hook(self::CRON_HOOK, array($scan_id));
            
            \wp_send_json_success(array('message' => 'canceled', 'scan_id' => $scan_id));
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    /**
     * BUGFIX: Force finish a scan that got stuck (e.g., after multiple pause/resume)
     */
    public function ajax_force_finish_scan() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            $scan_id = isset($_POST['scan_id']) ? intval(\sanitize_text_field(\wp_unslash($_POST['scan_id']))) : 0;
            if (!$scan_id) \wp_send_json_error(array('message' => 'Invalid scan id'), 400);
            
            $db = new LinkScanner\DB();
            
            // Clear any remaining cron jobs
            wp_clear_scheduled_hook(self::CRON_HOOK, array($scan_id));
            
            // Force scan to finish
            $db->update_scan($scan_id, array('status' => 'finished', 'finished_at' => \current_time('mysql')));
            
            \wp_send_json_success(array('message' => 'Scan force-finished', 'status' => 'finished'));
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    /**
     * Manual processing for PENDING entries
     */
    public function ajax_process_pending() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            
            $scan_id = isset($_POST['scan_id']) ? intval(\sanitize_text_field(\wp_unslash($_POST['scan_id']))) : 0;
            if (!$scan_id) {
                \wp_send_json_error(array('message' => 'Invalid scan id'), 400);
            }
            
            $db = new LinkScanner\DB();
            $checker = new LinkScanner\HttpChecker();
            
            // Get all pending links for this scan (increased batch size)
            $pending_links = $db->get_pending_links(100, $scan_id);
            
            $processed = 0;
            $batch_updates = array();

            foreach ($pending_links as $link) {
                try {
                    $attempts = $link->attempts + 1;
                    $res = $checker->check($link->url);
                    $status = $this->map_http_code_to_status($res['code'], $res['note']);

                    // Special handling for DNS errors - set custom response code
                    $response_code = $res['code'];
                    if ($response_code == 0 && strpos($res['note'], 'dns_error') !== false) {
                        $response_code = 'DNS_ERROR';
                    }

                    $update = array(
                        'status_code' => $response_code,
                        'status' => $status,
                        'final_url' => $res['final_url'],
                        'last_checked' => \current_time('mysql'),
                        'attempts' => $attempts
                    );
                    if (!empty($res['note'])) {
                        $update['note'] = $res['note'];
                    }

                    $batch_updates[] = array( 'id' => $link->id, 'data' => $update );
                    $processed++;
                } catch (\Throwable $e) {
                    // Mark as failed and continue
                    $batch_updates[] = array(
                        'id' => $link->id,
                        'data' => array(
                            'status' => 'failed',
                            'note' => 'fatal_error: ' . \sanitize_text_field( $e->getMessage() ),
                            'last_checked' => \current_time('mysql'),
                            'attempts' => $link->attempts + 1
                        )
                    );
                    $processed++;
                }
            }

            // Batch all link updates in a single transaction
            $db->bulk_update_links( $batch_updates );

            // Single increment for all processed links
            if ( $processed > 0 ) {
                $db->increment_processed( $scan_id, $processed );
            }
            
            // Check if scan should be marked as finished
            $db->finish_scan_if_complete($scan_id);
            
            \wp_send_json_success(array(
                'message' => "Processed {$processed} pending links",
                'processed' => $processed
            ));
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    public function ajax_get_scan_status() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }

            $scan_id = isset($_POST['scan_id']) ? intval(\sanitize_text_field(\wp_unslash($_POST['scan_id']))) : 0;
            
            if (!$scan_id) {
                \wp_send_json_error(array('message' => 'Invalid scan id'), 400);
            }
            
            $db = new LinkScanner\DB();
            $status = $db->get_scan($scan_id);
            
            wp_send_json_success($status);
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    public function ajax_scan_details() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            $scan_id = isset($_GET['scan_id']) ? intval(\sanitize_text_field(\wp_unslash($_GET['scan_id']))) : 0;
            if (!$scan_id) {
                \wp_send_json_error(array('message' => 'Invalid scan id'), 400);
            }
            $page = isset($_GET['page']) ? max(1, intval(\sanitize_text_field(\wp_unslash($_GET['page'])))) : 1;
            $per_page = isset($_GET['per_page']) ? max(1, intval(\sanitize_text_field(\wp_unslash($_GET['per_page'])))) : 50;
            $include_ignored = isset( $_GET['include_ignored'] ) ? ( \sanitize_text_field( \wp_unslash( $_GET['include_ignored'] ) ) === 'true' || \sanitize_text_field( \wp_unslash( $_GET['include_ignored'] ) ) === '1' ) : false;
            $search = isset($_GET['search']) ? \sanitize_text_field(\wp_unslash($_GET['search'])) : '';
            $status = isset($_GET['status']) ? \sanitize_text_field( \wp_unslash( $_GET['status'] ) ) : '';
            $post_type = isset($_GET['post_type']) ? \sanitize_text_field( \wp_unslash( $_GET['post_type'] ) ) : '';
            $since_id = isset($_GET['since_id']) ? intval($_GET['since_id']) : 0;
            $offset = ($page - 1) * $per_page;
            $db = new LinkScanner\DB();
            $links = $db->get_links_for_scan_filtered($scan_id, $per_page, $offset, $include_ignored, $search, $status, $post_type, $since_id);
            // compute total for these filters using DB helper
            // post_type may be a comma-separated list from the client; keep as-is to allow multi-type filtering
            $total = $db->count_links_for_scan_filtered($scan_id, $include_ignored, $search, $status, $post_type, $since_id);
            // compute max id returned for incremental polling
            $max_id = 0;
            foreach ($links as $l) { if (isset($l->id) && intval($l->id) > $max_id) $max_id = intval($l->id); }
            \wp_send_json_success(array('links' => $links, 'total' => $total, 'page' => $page, 'per_page' => $per_page, 'include_ignored' => $include_ignored, 'search' => $search, 'status' => $status, 'post_type' => $post_type, 'max_id' => $max_id));
        } catch (\Throwable $e) {
            // Debug: LinkScanner ajax_scan_details exception: {$e->getMessage()}
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    public function ajax_unignore_link() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                // Debug: [Security log removed for production]
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            $link_id = isset($_POST['link_id']) ? intval($_POST['link_id']) : 0;
            if (!$link_id) \wp_send_json_error(array('message' => 'Invalid link id'), 400);
            $db = new LinkScanner\DB();
            $db->set_link_ignored($link_id, false);
            \wp_send_json_success(array('message' => 'unignored'));
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    public function ajax_retry_link() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            $link_id = isset($_POST['link_id']) ? intval($_POST['link_id']) : 0;
            if (!$link_id) \wp_send_json_error(array('message' => 'Invalid link id'), 400);
            
            $db = new LinkScanner\DB();
            
            // JavaScript sends POST_ID, not link table ID! We need to find by post_id
            $link = $db->get_link_by_post_id($link_id);
            if (!$link) {
                \wp_send_json_error(array('message' => 'Link not found'), 404);
            }

            // Get the REAL URL from postmeta (same as table display)
            $real_url = \get_post_meta($link->post_id, \Frumbik\AffiliateHub\Core\Constants::META_DESTINATION_URL, true);

            if (empty($real_url)) {
                \wp_send_json_error(array('message' => 'No destination URL found'), 404);
            }
            
            // Check the link immediately using SAME LOGIC as process_batch
            $checker = new LinkScanner\HttpChecker();
            
            try {
                // Manual recheck should reset attempts to 0 since user is manually retrying
                $attempts = 1; // Start fresh for manual recheck
                
                $res = $checker->check($real_url);
                $status = $this->map_http_code_to_status($res['code'], $res['note']);

                // Special handling for DNS errors - EXACT SAME LOGIC as process_batch
                $response_code = $res['code'];
                if ($response_code == 0 && strpos($res['note'], 'dns_error') !== false) {
                    $response_code = 'DNS_ERROR'; // Custom response code for DNS errors
                }

                // For manual recheck, don't apply the 3-attempts failure rule
                // The user is manually retrying, so show the actual status
                
                // EXACT SAME update structure as process_batch
                $update = array(
                    'status_code' => $response_code,
                    'status' => $status,
                    'final_url' => $res['final_url'],
                    'last_checked' => \current_time('mysql'),
                    'attempts' => $attempts
                );
                if (!empty($res['note'])) {
                    $update['note'] = $res['note'];
                }
                
                // Update in database using link->id, not link_id (post_id)
                $result = $db->update_link($link->id, $update);
                
                // ALSO update the scanned_links table for latest scan (so table shows updated data)
                $latest_scan = $db->get_latest_scan();
                if ($latest_scan) {
                    $scanned_update = array(
                        'status_code' => $response_code,
                        'status' => $status,
                        'final_url' => $res['final_url'],
                        'last_checked' => \current_time('mysql'),
                        'attempts' => $attempts
                    );
                    if (!empty($res['note'])) {
                        $scanned_update['note'] = $res['note'];
                    }
                    $scanned_result = $db->update_scanned_link_by_post_id($link_id, $latest_scan->id, $scanned_update);
                }
                
            } catch (\Throwable $e) {
                // Same error handling as process_batch
                $update = array(
                    'status' => 'failed',
                    'note' => 'fatal_error: ' . \sanitize_text_field( $e->getMessage() ),
                    'last_checked' => \current_time('mysql'),
                    'attempts' => $link->attempts + 1
                );
                $db->update_link($link->id, $update);
                
                // ALSO update the scanned_links table for latest scan in error case
                $latest_scan = $db->get_latest_scan();
                if ($latest_scan) {
                    $db->update_scanned_link_by_post_id($link_id, $latest_scan->id, $update);
                }
                
            }
            
            // Get fresh data from database to return latest values
            $fresh_link = $db->get_link_by_post_id($link_id);
            
            \wp_send_json_success(array(
                'message' => 'Link rechecked successfully',
                'link_id' => $link_id, // This should be post_id for JS consistency
                'status' => $fresh_link->status ?? $update['status'],
                'status_code' => $fresh_link->status_code ?? $update['status_code'],
                'url' => $real_url, // Return the real URL for consistency
                'final_url' => $fresh_link->final_url ?? ($update['final_url'] ?? ''),
                'last_checked' => $fresh_link->last_checked ?? $update['last_checked'],
                'attempts' => $fresh_link->attempts ?? $update['attempts'],
                // Additional data for table column updates
                'title' => \get_the_title($link_id),
                'edit_url' => \admin_url('post.php?post=' . $link_id . '&action=edit'),
                'destination_url' => $real_url
            ));
            
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    public function ajax_recheck_link_now() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            
            $link_id = isset($_POST['link_id']) ? intval($_POST['link_id']) : 0;
            if (!$link_id) \wp_send_json_error(array('message' => 'Invalid link id'), 400);
            
            $db = new LinkScanner\DB();
            
            // Get link details
            $link = $db->get_link_by_id($link_id);
            if (!$link) {
                \wp_send_json_error(array('message' => 'Link not found'), 404);
            }
            
            // Check the link immediately
            $checker = new LinkScanner\HttpChecker();
            $res = $checker->check($link->url);
            $status = $this->map_http_code_to_status($res['code'], $res['note']);
            
            // Special handling for DNS errors
            $response_code = $res['code'];
            if ($response_code == 0 && strpos($res['note'], 'dns_error') !== false) {
                $response_code = 'DNS_ERROR';
            }
            
            // Update the link with new status
            $update = array(
                'status_code' => $response_code,
                'status' => $status,
                'final_url' => $res['final_url'],
                'last_checked' => \current_time('mysql'),
                'attempts' => $link->attempts + 1
            );
            
            $db->update_link($link_id, $update);
            
            \wp_send_json_success(array(
                'message' => 'Link rechecked successfully',
                'link_id' => $link_id,
                'status' => $status,
                'status_code' => $response_code,
                'final_url' => $res['final_url'],
                'last_checked' => $update['last_checked']
            ));
            
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    public function ajax_ignore_link() {
        try {
            // Check user permissions first
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }

            // Verify nonce - die on failure for security
            \check_ajax_referer('frumbik_linkscanner', 'nonce', true);
            $link_id = isset($_POST['link_id']) ? intval($_POST['link_id']) : 0;
            $ignore = isset( $_POST['ignore'] ) ? ( sanitize_text_field( wp_unslash( $_POST['ignore'] ) ) === 'true' ) : true;
            if (!$link_id) {
                \wp_send_json_error(array('message' => 'Invalid link id'), 400);
            }
            
            $db = new LinkScanner\DB();
            $result = $db->set_link_ignored_by_post_id($link_id, $ignore);
            
            \wp_send_json_success(array('message' => 'updated', 'link_id' => $link_id, 'ignored' => $ignore));
        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    public function ajax_bulk_action() {
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Forbidden'), 403);
        }
        if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
            \wp_send_json_error(array('message' => 'Invalid nonce'), 403);
        }
        $action = isset($_POST['bulk_action']) ? \sanitize_text_field(\wp_unslash($_POST['bulk_action'])) : '';
        $items = isset($_POST['items']) && is_array($_POST['items']) ? array_map('intval', $_POST['items']) : array();
        $db = new LinkScanner\DB();
        if (empty($items) || empty($action)) {
            \wp_send_json_error(array('message' => 'No items'), 400);
        }

        // 2.4.0 actions operate on affiliate POST ids (what the affiliate tab
        // JS sends as data-link-id) — unlike retry/ignore below, which take
        // scanned_links ROW ids. Never mix the two ID spaces.
        if ('replace_destination' === $action || 'disable_draft' === $action) {
            $new_url = isset($_POST['new_url']) ? \esc_url_raw(\wp_unslash($_POST['new_url'])) : '';

            if ('replace_destination' === $action && (!$new_url || !filter_var($new_url, FILTER_VALIDATE_URL))) {
                \wp_send_json_error(array('message' => \esc_html__('A valid replacement URL is required.', 'frumbik-affiliate-hub')), 400);
            }

            $processed = 0;
            foreach ($items as $post_id) {
                if (\get_post_type($post_id) !== \Frumbik\AffiliateHub\Core\Constants::POST_TYPE_AFFILIATE_LINK) {
                    continue;
                }

                if ('replace_destination' === $action) {
                    $affiliate_link = new \Frumbik\AffiliateHub\Models\AffiliateLink($post_id);
                    $affiliate_link->set_destination_url($new_url);
                    \delete_post_meta($post_id, \Frumbik\AffiliateHub\Core\Constants::META_SCAN_FAIL_STREAK);
                    // A fixed link no longer belongs in the auto-disabled registry.
                    $registry = \get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS, array());
                    if (is_array($registry) && isset($registry[$post_id])) {
                        unset($registry[$post_id]);
                        \update_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS, $registry, false);
                    }
                    // Reflect the new URL in the latest scan row so the results
                    // table doesn't keep showing the broken one as current.
                    $latest = $db->get_link_by_post_id($post_id);
                    if ($latest) {
                        $db->update_link($latest->id, array(
                            'url'    => $new_url,
                            'status' => 'pending',
                            'note'   => 'destination_replaced',
                        ));
                    }
                } else {
                    \wp_update_post(array('ID' => $post_id, 'post_status' => 'draft'));
                }

                // Destination/status changed — drop the cached path->ID row.
                \Frumbik\AffiliateHub\Core\FastRedirect::flush_link_cache($post_id);
                $processed++;
            }

            \wp_send_json_success(array('processed' => $processed));
        }

        foreach ($items as $id) {
            if ($action === 'retry') {
                $db->requeue_link($id);
            } elseif ($action === 'ignore') {
                $db->set_link_ignored($id, true);
            } elseif ($action === 'unignore') {
                $db->set_link_ignored($id, false);
            }
        }
        \wp_send_json_success(array('processed' => count($items)));
    }

    /**
     * Track consecutive autoscan failures per affiliate link (2.4.0).
     *
     * Called from process_batch() for affiliate autoscans only. A broken
     * result bumps the streak; a healthy one clears it. The per-scan
     * 'attempts' column resets each scan, hence this cross-scan post meta.
     *
     * @param int    $post_id Affiliate link post ID.
     * @param string $status  Final scan status for this link.
     */
    private function update_fail_streak($post_id, $status) {
        $broken_family = array('broken', 'failed', 'not_found', 'domain_not_found', 'server_error', 'timeout', 'network_error');

        if (in_array($status, $broken_family, true)) {
            $streak = (int) \get_post_meta($post_id, \Frumbik\AffiliateHub\Core\Constants::META_SCAN_FAIL_STREAK, true) + 1;
            \update_post_meta($post_id, \Frumbik\AffiliateHub\Core\Constants::META_SCAN_FAIL_STREAK, $streak);
            $this->maybe_auto_disable($post_id, $streak);
        } elseif ('active' === $status) {
            \delete_post_meta($post_id, \Frumbik\AffiliateHub\Core\Constants::META_SCAN_FAIL_STREAK);
        }
    }

    /**
     * Draft a link after N consecutive autoscan failures (opt-in).
     *
     * Records the post ID in an option so the admin notice can offer restore;
     * the transition_post_status hook flushes the redirect cache.
     *
     * @param int $post_id Affiliate link post ID.
     * @param int $streak  Current consecutive failure count.
     */
    private function maybe_auto_disable($post_id, $streak) {
        if ('1' !== \get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_LINKSCANNER_AUTODISABLE, '0')) {
            return;
        }

        $threshold = max(2, (int) \get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_LINKSCANNER_AUTODISABLE_THRESHOLD, 3));
        if ($streak < $threshold) {
            return;
        }

        if ('publish' !== \get_post_status($post_id)) {
            return;
        }

        \wp_update_post(array('ID' => $post_id, 'post_status' => 'draft'));

        $disabled = \get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS, array());
        if (!is_array($disabled)) {
            $disabled = array();
        }
        $disabled[$post_id] = array(
            'disabled_at' => \current_time('mysql'),
            'streak'      => $streak,
        );
        \update_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS, $disabled, false);
    }

    /**
     * Admin notice listing auto-disabled links with per-link Restore buttons.
     */
    public function render_autodisabled_notice() {
        if (!\current_user_can('manage_options')) {
            return;
        }

        $disabled = \get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS, array());
        if (!is_array($disabled) || empty($disabled)) {
            return;
        }

        // Prune entries whose post was deleted or re-published outside the
        // notice (Quick Edit, direct publish) — the registry must not grow
        // forever and the notice must not list already-restored links.
        $pruned = false;
        foreach ($disabled as $post_id => $info) {
            $post_status = \get_post_status($post_id);
            if (false === $post_status || 'publish' === $post_status) {
                unset($disabled[$post_id]);
                $pruned = true;
            }
        }
        if ($pruned) {
            if (empty($disabled)) {
                \delete_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS);
                return;
            }
            \update_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS, $disabled, false);
        }

        // Cap the rendered list — a mass event must not turn every admin
        // page into hundreds of title lookups.
        $total   = count($disabled);
        $entries = array_slice($disabled, 0, 20, true);
        $nonce   = \wp_create_nonce('frumbik_linkscanner');
        ?>
        <div class="notice notice-warning" id="frumbik-autodisabled-notice">
            <p>
                <strong><?php \esc_html_e('Frumbik Affiliate Hub:', 'frumbik-affiliate-hub'); ?></strong>
                <?php \esc_html_e('the Link Scanner disabled the following links after repeated failed checks (they no longer redirect):', 'frumbik-affiliate-hub'); ?>
            </p>
            <ul style="list-style:disc;margin-left:20px;">
                <?php foreach ($entries as $post_id => $info) : ?>
                    <li>
                        <a href="<?php echo \esc_url(\get_edit_post_link($post_id)); ?>"><?php echo \esc_html(\get_the_title($post_id) ?: ('#' . (int) $post_id)); ?></a>
                        <?php
                        printf(
                            /* translators: 1: number of consecutive failed checks, 2: date */
                            \esc_html__('— %1$d failed checks, disabled %2$s', 'frumbik-affiliate-hub'),
                            (int) ($info['streak'] ?? 0),
                            \esc_html($info['disabled_at'] ?? '')
                        );
                        ?>
                        <button type="button" class="button button-small frumbik-restore-link" data-post-id="<?php echo (int) $post_id; ?>" style="margin-left:8px;">
                            <?php \esc_html_e('Restore', 'frumbik-affiliate-hub'); ?>
                        </button>
                    </li>
                <?php endforeach; ?>
            </ul>
            <?php if ($total > count($entries)) : ?>
                <p>
                    <?php
                    printf(
                        /* translators: %d: number of additional auto-disabled links not listed */
                        \esc_html__('…and %d more. Restore them from the affiliate links list (filter by Draft).', 'frumbik-affiliate-hub'),
                        (int) ($total - count($entries))
                    );
                    ?>
                </p>
            <?php endif; ?>
            <p>
                <button type="button" class="button" id="frumbik-dismiss-autodisabled"><?php \esc_html_e('Dismiss (keep links disabled)', 'frumbik-affiliate-hub'); ?></button>
            </p>
        </div>
        <script>
        (function() {
            /* Vanilla JS on purpose: admin_notices output must not depend on
               jQuery load order. */
            var notice = document.getElementById('frumbik-autodisabled-notice');
            if (!notice) { return; }
            var nonce = <?php echo \wp_json_encode($nonce); ?>;
            var ajaxUrl = <?php echo \wp_json_encode(\admin_url('admin-ajax.php')); ?>;

            function post(action, extra, done) {
                var body = 'action=' + encodeURIComponent(action) + '&nonce=' + encodeURIComponent(nonce) + (extra || '');
                var xhr = new XMLHttpRequest();
                xhr.open('POST', ajaxUrl, true);
                xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                xhr.onload = function() {
                    var resp = null;
                    try { resp = JSON.parse(xhr.responseText); } catch (e) {}
                    done(resp);
                };
                xhr.send(body);
            }

            notice.addEventListener('click', function(e) {
                var btn = e.target;
                if (btn.classList && btn.classList.contains('frumbik-restore-link')) {
                    btn.disabled = true;
                    post('frumbik_restore_disabled_link', '&post_id=' + encodeURIComponent(btn.getAttribute('data-post-id')), function(resp) {
                        if (resp && resp.success) {
                            var li = btn.closest('li');
                            if (li) { li.parentNode.removeChild(li); }
                            if (!notice.querySelector('li')) { notice.parentNode.removeChild(notice); }
                        } else {
                            btn.disabled = false;
                        }
                    });
                }
                if (btn.id === 'frumbik-dismiss-autodisabled') {
                    post('frumbik_dismiss_autodisabled', '', function() {
                        notice.parentNode.removeChild(notice);
                    });
                }
            });
        })();
        </script>
        <?php
    }

    /**
     * AJAX: re-publish an auto-disabled link and clear its failure streak.
     */
    public function ajax_restore_disabled_link() {
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Forbidden'), 403);
        }
        if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
            \wp_send_json_error(array('message' => 'Invalid nonce'), 403);
        }

        $post_id = isset($_POST['post_id']) ? intval($_POST['post_id']) : 0;
        if (!$post_id || \get_post_type($post_id) !== \Frumbik\AffiliateHub\Core\Constants::POST_TYPE_AFFILIATE_LINK) {
            \wp_send_json_error(array('message' => 'Invalid link'), 400);
        }

        \wp_update_post(array('ID' => $post_id, 'post_status' => 'publish'));
        \delete_post_meta($post_id, \Frumbik\AffiliateHub\Core\Constants::META_SCAN_FAIL_STREAK);

        $disabled = \get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS, array());
        if (is_array($disabled) && isset($disabled[$post_id])) {
            unset($disabled[$post_id]);
            \update_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS, $disabled, false);
        }

        \wp_send_json_success(array('post_id' => $post_id));
    }

    /**
     * AJAX: dismiss the auto-disabled notice without restoring anything.
     */
    public function ajax_dismiss_autodisabled() {
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Forbidden'), 403);
        }
        if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
            \wp_send_json_error(array('message' => 'Invalid nonce'), 403);
        }

        \delete_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_AUTODISABLED_LINKS);
        \wp_send_json_success();
    }

    public function ajax_export_scan() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            $scan_id = isset($_GET['scan_id']) ? intval($_GET['scan_id']) : 0;
            $db = new LinkScanner\DB();
            $links = $db->get_links_for_scan($scan_id, 0, 0); // 0 => no limit

            // Build CSV
            $csv = "url,post_id,anchor_text,status,status_code,final_url,note\n";
            foreach ($links as $l) {
                $csv .= '"' . str_replace('"','""',$l->url) . '",' . intval($l->post_id) . ',"' . str_replace('"','""',isset($l->anchor_text) ? $l->anchor_text : '') . '",' . (isset($l->status) ? $l->status : '') . ',' . intval(isset($l->status_code) ? $l->status_code : 0) . ',"' . str_replace('"','""',isset($l->final_url) ? $l->final_url : '') . '",' . '"' . str_replace('"','""', isset($l->note) ? $l->note : '') . '"' . "\n";
            }

            header('Content-Type: text/csv');
            header('Content-Disposition: attachment; filename="affiliatehub_scan_' . $scan_id . '.csv"');
            // CSV data is already properly escaped with double-quote escaping (RFC 4180 compliant)
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file content with proper RFC 4180 escaping
            echo $csv;
            exit;
        } catch (\Throwable $e) {
            // If headers already sent this will still fail; forward a small JSON error as fallback
            if (!headers_sent()) {
                header('Content-Type: application/json', true, 500);
                echo wp_json_encode(array('success' => false, 'message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )));
            }
            exit;
        }
    }

    /**
     * AJAX: toggle animations setting (temporary control from admin page)
     */
    public function ajax_toggle_animations() {
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
        }
        if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
            \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
        }
        $val = isset($_POST['disable']) && ($_POST['disable'] == '1' || $_POST['disable'] === 'true');
        update_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_LINK_SCANNER_DISABLE_ANIMATIONS, $val);
        \wp_send_json_success(array('disabled' => $val));
    }

    /**
     * Process a batch of pending links for a given scan.
     * WP-Cron passes the scan_id as first arg.
     */
    public function process_batch($scan_id = 0) {
        $db = new LinkScanner\DB();
        $checker = new LinkScanner\HttpChecker();
        
        // Check scan state first
        $scan = $db->get_scan($scan_id);
        if ($scan && isset($scan->canceled) && $scan->canceled) {
            return;
        }
        if ($scan && isset($scan->paused) && $scan->paused) {
            return;
        }

        // Fail-streak tracking (2.4.0) applies only to affiliate autoscans:
        // manual scans should not count towards auto-disabling, and content
        // scan rows carry content-post IDs, not link IDs.
        $is_affiliate_autoscan = false;
        if ($scan && 'affiliate' === ($scan->scan_type ?? '')) {
            $scan_options          = \maybe_unserialize($scan->options ?? '');
            $is_affiliate_autoscan = is_array($scan_options)
                && 'autoscan' === ($scan_options['triggered_by'] ?? '');
        }

        $batch = $db->get_pending_links(50, $scan_id); // OPTIMIZED: Increased from 20 to 50

        if (empty($batch)) {
            // Clear any remaining cron jobs and mark scan finished
            wp_clear_scheduled_hook(self::CRON_HOOK, array($scan_id));
            if ($db->finish_scan_if_complete($scan_id)) {
                \delete_transient('frumbik_scan_lock');
                $this->maybe_send_autoscan_email($scan_id);
            }
            return;
        }

        $processed_count = 0;
        $streak_updates  = array();
        $batch_ok_seen   = false;
        foreach ($batch as $link) {
            try {
                $attempts = $link->attempts + 1;
                $res = $checker->check($link->url);
                $status = $this->map_http_code_to_status($res['code'], $res['note']);

                // Special handling for DNS errors - set custom response code
                $response_code = $res['code'];
                if ($response_code == 0 && strpos($res['note'], 'dns_error') !== false) {
                    $response_code = 'DNS_ERROR'; // Custom response code for DNS errors
                }

                // Jeśli po 3 próbach nadal nie działa, oznacz jako failed
                if ($attempts >= 3 && $status !== 'active') {
                    $status = 'failed';
                }

                $update = array(
                    'status_code' => $response_code,
                    'status' => $status,
                    'final_url' => $res['final_url'],
                    'last_checked' => \current_time('mysql'),
                    'attempts' => $attempts
                );
                if (!empty($res['note'])) {
                    $update['note'] = $res['note'];
                }
                $db->update_link($link->id, $update);

                if ($is_affiliate_autoscan && !empty($link->post_id)) {
                    // Deferred: failure streaks are applied after the loop,
                    // and only when the batch itself proves outbound
                    // connectivity worked (at least one healthy result).
                    // 429 is a rate limit, not breakage — count it as neither.
                    if (429 !== (int) $res['code']) {
                        $streak_updates[] = array((int) $link->post_id, $status);
                    }
                    if ('active' === $status) {
                        $batch_ok_seen = true;
                    }
                }
            } catch (\Throwable $e) {
                // Jeśli wystąpi błąd, oznacz link jako failed i przejdź dalej
                $db->update_link($link->id, array(
                    'status' => 'failed',
                    'note' => 'fatal_error: ' . \sanitize_text_field( $e->getMessage() ),
                    'last_checked' => \current_time('mysql'),
                    'attempts' => $link->attempts + 1
                ));
            }
            // Wymuś inkrementację processed nawet jeśli link nie był pending
            $db->increment_processed($scan_id, 1);
            $processed_count++;
        }

        // Apply fail streaks. When EVERY link in a meaningful batch failed,
        // the scanner host's own network is the far likelier culprit (DNS
        // outage, egress block, UA ban) — skip the increments entirely so a
        // local failure can never mass-draft the affiliate inventory.
        // Healthy results always reset streaks regardless.
        if (!empty($streak_updates)) {
            $egress_suspect = !$batch_ok_seen && count($streak_updates) >= 3;
            foreach ($streak_updates as $streak_update) {
                if ('active' === $streak_update[1] || !$egress_suspect) {
                    $this->update_fail_streak($streak_update[0], $streak_update[1]);
                }
            }
        }

        // OPTIMIZED: Schedule next batch with minimal delay for faster processing
        $rate = intval(\get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_LINK_SCANNER_RATE, 20)); // Increased from 5 to 20
        if ($rate <= 0) $rate = 20;
        // OPTIMIZED: Use smaller, fixed delay instead of calculated delay
        $delay = 1; // Fixed 1 second delay instead of calculated
        
        // Check if scan should finish before scheduling next batch
        if ($db->finish_scan_if_complete($scan_id)) {
            // Scan completed, don't schedule another batch
            wp_clear_scheduled_hook(self::CRON_HOOK, array($scan_id));
            // Clear scan lock so next autoscan can proceed
            \delete_transient('frumbik_scan_lock');
            // Send email notification if this was an autoscan
            $this->maybe_send_autoscan_email($scan_id);
            return;
        }
        
        \wp_schedule_single_event(time() + $delay, self::CRON_HOOK, array($scan_id));
    }

    /**
     * OPTIMIZED: Map HTTP response code to status efficiently
     * @param int $code HTTP status code
     * @param string $note Additional context note
     * @return string Status string
     */
    public function map_http_code_to_status($code, $note = '') {
        // Handle network/WP errors first (code = 0)
        if ($code == 0) {
            // More specific error handling based on note
            if (strpos($note, 'dns_error') !== false) {
                return 'domain_not_found';
            }
            if (strpos($note, 'timeout') !== false) {
                return 'timeout';
            }
            if (strpos($note, 'ssl') !== false) {
                return 'ssl_error';
            }
            return 'network_error';
        }
        
        // Success range (2xx)
        if ($code >= 200 && $code < 300) {
            return 'active';
        }
        
        // Client errors (4xx)
        if ($code >= 400 && $code < 500) {
            switch ($code) {
                case 403:
                    return 'forbidden';
                case 404:
                    return 'not_found';
                case 405:
                    // Method Not Allowed - usually HEAD blocked but GET might work
                    // If we have a note indicating GET was successful, treat as active
                    if (strpos($note, 'head_not_allowed_used_get') !== false) {
                        return 'active';
                    }
                    return 'broken'; // If GET also failed with 405
                default:
                    return 'broken'; // 401, 408, 429, etc.
            }
        }
        
        // Server errors (5xx)
        if ($code >= 500 && $code < 600) {
            // Special handling for challenge pages
            if ($code == 503 && strpos($note, 'challenge') !== false) {
                return 'forbidden'; // Treat challenges as access restriction
            }
            return 'server_error';
        }
        
        // Redirects that shouldn't happen (3xx) - consider as issues
        if ($code >= 300 && $code < 400) {
            return 'broken'; // Shouldn't reach here due to redirection handling
        }
        
        // Unknown codes
        return 'broken';
    }
    
    /**
     * AJAX handler: Get affiliate scan statistics
     */
    public function ajax_get_affiliate_stats() {
        // Security checks
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Insufficient permissions'), 403);
        }
        
        if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
            \wp_send_json_error(array('message' => 'Invalid nonce'), 403);
        }
        
        try {
            $db = new LinkScanner\DB();
            
            // Get affiliate links statistics - expanded to include all possible statuses
            $stats = array(
                'total' => 0,
                'active' => 0,
                'broken' => 0,
                'forbidden' => 0,
                'ignored' => 0,
                'pending' => 0,
                'not_found' => 0,
                'server_error' => 0,
                'network_error' => 0,
                'domain_not_found' => 0,
                'timeout' => 0,
                'ssl_error' => 0,
                'failed' => 0,
                'skipped' => 0,
                'last_scan' => 'Never',
                'scan_status' => 'Idle',
                'total_change' => '',
                'active_change' => '',
                'broken_change' => '',
                'forbidden_change' => ''
            );
            
            // Get affiliate links count from posts
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Real-time count of affiliate links for scanner dashboard.
            $affiliate_links_count = $wpdb->get_var(
                $wpdb->prepare("SELECT COUNT(*) FROM %i WHERE post_type = 'affiliate_hub_link' AND post_status = 'publish'", $wpdb->posts)
            );
            
            $stats['total'] = intval($affiliate_links_count);
            
            // Get ignored links count separately (they might not be in latest scan)
            $scanned_links_table = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Count ignored links from custom scanned links table.
            $ignored_count = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(DISTINCT p.ID)
                    FROM %i p
                    LEFT JOIN %i sl ON p.ID = sl.post_id
                        AND sl.scan_id = (SELECT MAX(scan_id) FROM %i WHERE post_id = p.ID AND scan_type = 'affiliate')
                    WHERE p.post_type = 'affiliate_hub_link'
                        AND p.post_status = 'publish'
                        AND sl.ignored = 1",
                    $wpdb->posts, $scanned_links_table, $scanned_links_table
                )
            );
            $stats['ignored'] = intval($ignored_count);
            
        // Get latest scan for affiliate links  
        $latest_scan = $db->get_latest_scan_by_type('affiliate');
        if ($latest_scan) {
            if (isset($latest_scan->finished_at) && $latest_scan->finished_at) {
                // Use finished_at for completed scans, show the actual completion time
                // Convert from UTC to local timezone for display
                $stats['last_scan'] = \get_date_from_gmt($latest_scan->finished_at, 'Y-m-d H:i:s');
                $stats['scan_status'] = ucfirst($latest_scan->status);
            } elseif (isset($latest_scan->created_at)) {
                // Fallback to created_at if scan is not finished yet
                // Convert from UTC to local timezone for display  
                $stats['last_scan'] = \get_date_from_gmt($latest_scan->created_at, 'Y-m-d H:i:s');
                $stats['scan_status'] = ucfirst($latest_scan->status);
            }
            
            // Get status counts from scan results - always get this data if scan exists (with scan_type filter)
            $status_counts = $db->get_scan_status_counts($latest_scan->id, 'affiliate');
            if ($status_counts) {
                foreach ($status_counts as $status_data) {
                    $status = $status_data->status;
                    $count = intval($status_data->count);
                    
                    // Map all status types directly without grouping.
                    // For 'broken': accumulate error-type counts instead of direct assignment
                    // to avoid double-counting (set + +=).
                    if ( 'broken' === $status ) {
                        $stats['broken'] += $count;
                    } elseif ( array_key_exists( $status, $stats ) ) {
                        $stats[ $status ] = $count;
                    }

                    // Aggregate non-'broken' error types into the 'broken' summary card.
                    if ( in_array( $status, array( 'not_found', 'server_error', 'network_error', 'domain_not_found', 'timeout', 'ssl_error' ), true ) ) {
                        $stats['broken'] += $count;
                    }
                }
            }
        } else {
            // No scans found - use default values
        }
        
            \wp_send_json_success($stats);
            
        } catch (\Exception $e) {
            \wp_send_json_error(array('message' => 'Failed to get affiliate stats: ' . \sanitize_text_field( $e->getMessage() )));
        }
    }
    
    /**
     * AJAX handler: Get content scan statistics
     */
    public function ajax_get_content_stats() {
        // Security checks
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Insufficient permissions'), 403);
        }
        
        if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
            \wp_send_json_error(array('message' => 'Invalid nonce'), 403);
        }
        
        try {
            $db = new LinkScanner\DB();
            
            // Get content links statistics - SAME as Affiliate Scanner with all detailed statuses  
            $stats = array(
                'total' => 0,
                'active' => 0,
                'broken' => 0,
                'forbidden' => 0,
                'pending' => 0,
                'ignored' => 0,
                'not_found' => 0,
                'server_error' => 0,
                'network_error' => 0,
                'domain_not_found' => 0,
                'timeout' => 0,
                'ssl_error' => 0,
                'failed' => 0,
                'skipped' => 0,
                'last_scan' => 'Never',
                'scan_status' => 'Idle',
                'total_change' => '',
                'active_change' => '',
                'broken_change' => ''
            );
            
        // Get latest content scan
        $latest_scan = $db->get_latest_content_scan();
        
        if ($latest_scan && isset($latest_scan->finished_at) && $latest_scan->finished_at) {
            // Use finished_at for completed scans, show the actual completion time
            // Convert from UTC to local timezone for display
            $stats['last_scan'] = \get_date_from_gmt($latest_scan->finished_at, 'Y-m-d H:i:s');
            $stats['scan_status'] = ucfirst($latest_scan->status);
            
            // FIXED: Use SAME METHOD as Affiliate Links Scanner - but count UNIQUE URLs for metaboxes
            global $wpdb;
            $scanned_table = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;

            // Get total count of ALL occurrences (for second line display)
            $total_occurrences = $db->get_scan_total_links($latest_scan->id, 'content');

            // Get unique URLs count (for main display - first line)
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom scanned links table query for scan results.
            $unique_total = $wpdb->get_var($wpdb->prepare("
                SELECT COUNT(DISTINCT url)
                FROM %i
                WHERE scan_id = %d AND scan_type = 'content'
            ", $scanned_table, $latest_scan->id));
            $stats['total'] = intval($unique_total);
            $stats['total_occurrences'] = intval($total_occurrences);

            // Get ignored count (unique URLs)
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom scanned links table query for ignored URLs.
            $ignored_unique = $wpdb->get_var($wpdb->prepare("
                SELECT COUNT(DISTINCT url)
                FROM %i
                WHERE scan_id = %d AND scan_type = 'content' AND ignored = 1
            ", $scanned_table, $latest_scan->id));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom scanned links table query for ignored occurrences.
            $ignored_occurrences = $wpdb->get_var($wpdb->prepare("
                SELECT COUNT(*)
                FROM %i
                WHERE scan_id = %d AND scan_type = 'content' AND ignored = 1
            ", $scanned_table, $latest_scan->id));
            $stats['ignored'] = intval($ignored_unique);
            $stats['ignored_occurrences'] = intval($ignored_occurrences);

            // Get status counts for UNIQUE URLs with detailed breakdown (for chart display)
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom scanned links table aggregation for chart display.
            $unique_detailed_status_counts = $wpdb->get_results($wpdb->prepare("
                SELECT
                    CASE
                        WHEN SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) > 0 THEN 'active'
                        WHEN SUM(CASE WHEN status = 'not_found' THEN 1 ELSE 0 END) > 0 THEN 'not_found'
                        WHEN SUM(CASE WHEN status = 'server_error' THEN 1 ELSE 0 END) > 0 THEN 'server_error'
                        WHEN SUM(CASE WHEN status = 'network_error' THEN 1 ELSE 0 END) > 0 THEN 'network_error'
                        WHEN SUM(CASE WHEN status = 'domain_not_found' THEN 1 ELSE 0 END) > 0 THEN 'domain_not_found'
                        WHEN SUM(CASE WHEN status = 'timeout' THEN 1 ELSE 0 END) > 0 THEN 'timeout'
                        WHEN SUM(CASE WHEN status = 'ssl_error' THEN 1 ELSE 0 END) > 0 THEN 'ssl_error'
                        WHEN SUM(CASE WHEN status = 'forbidden' THEN 1 ELSE 0 END) > 0 THEN 'forbidden'
                        WHEN SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) > 0 THEN 'pending'
                        WHEN SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) > 0 THEN 'failed'
                        WHEN SUM(CASE WHEN status = 'skipped' THEN 1 ELSE 0 END) > 0 THEN 'skipped'
                        ELSE 'unknown'
                    END as final_status,
                    COUNT(*) as occurrences_count
                FROM %i
                WHERE scan_id = %d AND scan_type = 'content'
                AND (ignored IS NULL OR ignored = 0)
                GROUP BY url
            ", $scanned_table, $latest_scan->id));

            // Get status counts for UNIQUE URLs (aggregated for metaboxes)
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom scanned links table aggregation for metabox display.
            $unique_status_counts = $wpdb->get_results($wpdb->prepare("
                SELECT
                    CASE
                        WHEN SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) > 0 THEN 'active'
                        WHEN SUM(CASE WHEN status IN ('broken', 'not_found', 'server_error', 'network_error', 'domain_not_found', 'timeout', 'ssl_error', 'failed') THEN 1 ELSE 0 END) > 0 THEN 'broken'
                        WHEN SUM(CASE WHEN status = 'forbidden' THEN 1 ELSE 0 END) > 0 THEN 'forbidden'
                        WHEN SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) > 0 THEN 'pending'
                        ELSE 'unknown'
                    END as final_status,
                    COUNT(*) as occurrences_count
                FROM %i
                WHERE scan_id = %d AND scan_type = 'content'
                AND (ignored IS NULL OR ignored = 0)
                GROUP BY url
            ", $scanned_table, $latest_scan->id));

            // Get status counts for ALL occurrences (second line display)
            $status_counts_data = $db->get_scan_status_counts($latest_scan->id, 'content');

            // Initialize counters for unique URLs (aggregated for metaboxes)
            $status_counts = array(
                'active' => 0,
                'broken' => 0,
                'forbidden' => 0,
                'pending' => 0
            );
            
            // Initialize counters for unique URLs (detailed for chart)
            $detailed_status_counts = array(
                'active' => 0,
                'broken' => 0,
                'forbidden' => 0,
                'pending' => 0,
                'not_found' => 0,
                'server_error' => 0,
                'network_error' => 0,
                'domain_not_found' => 0,
                'timeout' => 0,
                'ssl_error' => 0,
                'failed' => 0,
                'skipped' => 0
            );
            
            // Initialize counters for all occurrences (second line)
            $status_occurrences = array(
                'active' => 0,
                'broken' => 0,
                'forbidden' => 0,
                'pending' => 0
            );
            
            // Count unique URLs by detailed status (for chart)
            foreach ($unique_detailed_status_counts as $status_data) {
                $final_status = $status_data->final_status;
                if (isset($detailed_status_counts[$final_status])) {
                    $detailed_status_counts[$final_status]++;
                }
            }
            
            // Count unique URLs by aggregated status (for metaboxes)
            foreach ($unique_status_counts as $status_data) {
                $final_status = $status_data->final_status;
                if (isset($status_counts[$final_status])) {
                    $status_counts[$final_status]++;
                }
            }
            
            // Count all occurrences by status
            if ($status_counts_data) {
                foreach ($status_counts_data as $status_data) {
                    $status = $status_data->status;
                    $count = intval($status_data->count);
                    
                    if ($status === 'active') {
                        $status_occurrences['active'] += $count;
                    } elseif (in_array($status, ['broken', 'not_found', 'server_error', 'network_error', 'domain_not_found', 'timeout', 'ssl_error', 'failed'])) {
                        $status_occurrences['broken'] += $count;
                    } elseif ($status === 'forbidden') {
                        $status_occurrences['forbidden'] += $count;
                    } elseif ($status === 'pending') {
                        $status_occurrences['pending'] += $count;
                    }
                }
            }
            
            // Map detailed status types from unique URL counts (for chart display)
            foreach ($detailed_status_counts as $status => $count) {
                // Map all status types directly from unique counts
                if (array_key_exists($status, $stats)) {
                    $stats[$status] = $count;
                }
                
                // Keep legacy grouping for 'broken' as total of error types
                if (in_array($status, ['broken', 'not_found', 'server_error', 'network_error', 'domain_not_found', 'timeout', 'ssl_error'])) {
                    // $stats['broken'] += $count; // This will be set from $status_counts below
                }
            }
            
            // Set main stats (unique URLs - first line)
            $stats['active'] = $status_counts['active'];
            $stats['broken'] = $status_counts['broken'];
            $stats['forbidden'] = $status_counts['forbidden'];
            $stats['pending'] = $status_counts['pending'];
            
            // Set occurrences stats (all occurrences - second line)
            $stats['active_occurrences'] = $status_occurrences['active'];
            $stats['broken_occurrences'] = $status_occurrences['broken'];
            $stats['forbidden_occurrences'] = $status_occurrences['forbidden'];
            $stats['pending_occurrences'] = $status_occurrences['pending'];
        } elseif ($latest_scan && isset($latest_scan->created_at)) {
            // Fallback to created_at if scan is not finished yet
            // Convert from UTC to local timezone for display
            $stats['last_scan'] = \get_date_from_gmt($latest_scan->created_at, 'Y-m-d H:i:s');
            $stats['scan_status'] = ucfirst($latest_scan->status);
            
            // Use SAME LOGIC as content table results for in-progress scans
            global $wpdb;
            $scanned_table = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;

            // Count total unique URLs (same logic as get_content_links_total)
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom scanned links table query for in-progress scan.
            $total_unique_urls = $wpdb->get_var($wpdb->prepare("
                SELECT COUNT(DISTINCT url)
                FROM %i
                WHERE scan_id = %d AND scan_type = 'content'
                AND (ignored IS NULL OR ignored = 0)
            ", $scanned_table, $latest_scan->id));
            $stats['total'] = intval($total_unique_urls);

            // Count unique URLs by granular status (matches chart JS keys).
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom scanned links table status aggregation.
            $status_results = $wpdb->get_results($wpdb->prepare("
                SELECT url,
                    CASE
                        WHEN SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) > 0 THEN 'active'
                        WHEN SUM(CASE WHEN status = 'not_found' THEN 1 ELSE 0 END) > 0 THEN 'not_found'
                        WHEN SUM(CASE WHEN status = 'server_error' THEN 1 ELSE 0 END) > 0 THEN 'server_error'
                        WHEN SUM(CASE WHEN status = 'network_error' THEN 1 ELSE 0 END) > 0 THEN 'network_error'
                        WHEN SUM(CASE WHEN status = 'domain_not_found' THEN 1 ELSE 0 END) > 0 THEN 'domain_not_found'
                        WHEN SUM(CASE WHEN status = 'timeout' THEN 1 ELSE 0 END) > 0 THEN 'timeout'
                        WHEN SUM(CASE WHEN status = 'ssl_error' THEN 1 ELSE 0 END) > 0 THEN 'ssl_error'
                        WHEN SUM(CASE WHEN status = 'forbidden' THEN 1 ELSE 0 END) > 0 THEN 'forbidden'
                        WHEN SUM(CASE WHEN status = 'broken' THEN 1 ELSE 0 END) > 0 THEN 'broken'
                        WHEN SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) > 0 THEN 'failed'
                        WHEN SUM(CASE WHEN status = 'skipped' THEN 1 ELSE 0 END) > 0 THEN 'skipped'
                        WHEN SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) > 0 THEN 'pending'
                        ELSE 'pending'
                    END as final_status
                FROM %i
                WHERE scan_id = %d AND scan_type = 'content'
                AND (ignored IS NULL OR ignored = 0)
                GROUP BY url
            ", $scanned_table, $latest_scan->id));

            // Count by granular status — same keys as the finished branch and chart JS.
            $granular = array(
                'active' => 0, 'broken' => 0, 'forbidden' => 0, 'pending' => 0,
                'not_found' => 0, 'server_error' => 0, 'network_error' => 0,
                'domain_not_found' => 0, 'timeout' => 0, 'ssl_error' => 0,
                'failed' => 0, 'skipped' => 0,
            );

            foreach ($status_results as $result) {
                if (isset($granular[$result->final_status])) {
                    $granular[$result->final_status]++;
                }
            }

            $stats['active']           = $granular['active'];
            $stats['broken']           = $granular['broken'];
            $stats['forbidden']        = $granular['forbidden'];
            $stats['pending']          = $granular['pending'];
            $stats['not_found']        = $granular['not_found'];
            $stats['server_error']     = $granular['server_error'];
            $stats['network_error']    = $granular['network_error'];
            $stats['domain_not_found'] = $granular['domain_not_found'];
            $stats['timeout']          = $granular['timeout'];
            $stats['ssl_error']        = $granular['ssl_error'];
            $stats['failed']           = $granular['failed'];
            $stats['skipped']          = $granular['skipped'];
        }
            
            \wp_send_json_success($stats);
            
        } catch (\Exception $e) {
            \wp_send_json_error(array('message' => 'Failed to get content stats: ' . \sanitize_text_field( $e->getMessage() )));
        }
    }
    
    /**
     * AJAX handler: Get affiliate scan results with pagination and sorting
     */
    public function ajax_get_affiliate_results() {
        // Security checks
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Insufficient permissions'), 403);
        }
        
        if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
            \wp_send_json_error(array('message' => 'Invalid nonce'), 403);
        }
        
        try {
            $db = new LinkScanner\DB();

            // Get parameters with enhanced support for sorting
            $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
            $per_page = isset($_POST['per_page']) ? max(1, min(100, intval($_POST['per_page']))) : 25;
            $status_filter = isset($_POST['status']) ? \sanitize_text_field( \wp_unslash( $_POST['status'] ) ) : '';
            $search = isset($_POST['search']) ? \sanitize_text_field( \wp_unslash( $_POST['search'] ) ) : '';
            $show_ignored = isset($_POST['show_ignored']) ? ($_POST['show_ignored'] === 'true' || $_POST['show_ignored'] === true) : false;
            $sort_by = isset($_POST['sort_by']) ? \sanitize_text_field( \wp_unslash( $_POST['sort_by'] ) ) : 'link_title';
            $sort_order = isset($_POST['sort_order']) && $_POST['sort_order'] === 'desc' ? 'DESC' : 'ASC';

            $offset = ($page - 1) * $per_page;

            // Get all affiliate links with their current status from last scan
            $results = $this->get_affiliate_links_with_status($offset, $per_page, $status_filter, $search, $sort_by, $sort_order, $show_ignored);
            $total = $this->get_affiliate_links_total_count($status_filter, $search, $show_ignored);

            \wp_send_json_success(array(
                'results' => $results,
                'total' => $total,
                'page' => $page,
                'per_page' => $per_page,
                'total_pages' => ceil($total / $per_page),
                'sort_by' => $sort_by,
                'sort_order' => $sort_order
            ));
            
        } catch (\Exception $e) {
            \wp_send_json_error(array('message' => 'Failed to get affiliate results: ' . \sanitize_text_field( $e->getMessage() )));
        }
    }
    
    /**
     * Get affiliate links with their current status from last scan
     */
    private function get_affiliate_links_with_status($offset, $per_page, $status_filter, $search, $sort_by, $sort_order, $show_ignored = false) {
        global $wpdb;
        $db = new LinkScanner\DB();

        // Get the latest scan ID
        $latest_scan = $db->get_latest_scan_by_type( 'affiliate' );
        $latest_scan_id = $latest_scan ? $latest_scan->id : null;

        // Build the query to get all affiliate links with their LATEST status only
        $where_conditions = array("p.post_type = 'affiliate_hub_link'", "p.post_status = 'publish'");
        
        // Add status filter
        if (!empty($status_filter)) {
            if ($status_filter === 'pending') {
                $where_conditions[] = "(sl.status IS NULL OR sl.status = 'pending')";
            } else {
                $where_conditions[] = "sl.status = %s";
            }
        }
        
        // Add search filter
        if (!empty($search)) {
            $where_conditions[] = "(p.post_title LIKE %s OR pm.meta_value LIKE %s)";
        }
        
        // Map sort fields
        $sort_field_map = array(
            'link_title' => 'p.post_title',
            'destination_url' => 'pm.meta_value',
            'status' => $latest_scan_id ? 'COALESCE(sl.status, "pending")' : '"pending"',
            'response_code' => $latest_scan_id ? 'sl.status_code' : '0',
            'last_checked' => $latest_scan_id ? 'sl.last_checked' : 'p.post_date'
        );
        
        $order_by = isset($sort_field_map[$sort_by]) ? $sort_field_map[$sort_by] : $sort_field_map['link_title'];

        $sort_order = in_array( strtoupper( $sort_order ), array( 'ASC', 'DESC' ), true )
            ? strtoupper( $sort_order )
            : 'ASC';

        // Add ignored filter if specifically requested
        if ($show_ignored === 'true' || $show_ignored === true) {
            // Checkbox zaznaczony = pokazuj TYLKO ignorowane linki
            $where_conditions[] = "sl.ignored = 1";
        }
        // Gdy checkbox NIE jest zaznaczony = pokazuj WSZYSTKIE linki (ignorowane + nieignorowane)
        // Nie dodajemy żadnego filtra na sl.ignored

        // Build the complete query - show all affiliate links with their latest scan status if available
        $where_sql = implode( ' AND ', $where_conditions );
        $scanned_links_table = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $order_by mapped from allow-list array; $sort_order validated via in_array(['ASC','DESC']); table names via %i
        $sql = "
            SELECT p.ID, p.post_title, pm.meta_value as destination_url,
                   COALESCE(sl.status, 'pending') as status,
                   COALESCE(sl.status_code, '0') as response_code,
                   sl.last_checked as last_checked,
                   sl.scan_id as scan_id,
                   COALESCE(sl.ignored, 0) as ignored
            FROM %i p
            LEFT JOIN %i pm ON p.ID = pm.post_id AND pm.meta_key = %s
            LEFT JOIN %i sl ON p.ID = sl.post_id AND sl.scan_id = (
                SELECT MAX(scan_id) FROM %i WHERE post_id = p.ID AND scan_type = 'affiliate'
            )
            WHERE " . $where_sql . "
            ORDER BY {$order_by} {$sort_order}
            LIMIT %d OFFSET %d
        ";

        // Prepare parameters - table names first, then meta_key, then WHERE params
        $params = array($wpdb->posts, $wpdb->postmeta, Constants::META_DESTINATION_URL, $scanned_links_table, $scanned_links_table);
        if (!empty($status_filter) && $status_filter !== 'pending') {
            $params[] = $status_filter;
        }
        if (!empty($search)) {
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $params[] = $search_term;
            $params[] = $search_term;
        }
        $params[] = $per_page;
        $params[] = $offset;

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL fragments with %s/%d/%i placeholders for dynamic WHERE/ORDER BY; all user values passed through $wpdb->prepare().
        $sql = $wpdb->prepare($sql, $params);

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- $sql is the return value of $wpdb->prepare(); stored in variable because prepare() is called separately above.
        $results = $wpdb->get_results($sql);

        // Format results
        $formatted_results = array();
        foreach ($results as $result) {
            $formatted_results[] = array(
                'ID' => $result->ID, // Changed from 'id' to 'ID'
                'id' => $result->ID, // Keep both for compatibility
                'title' => $result->post_title,
                'destination_url' => $result->destination_url ?: '',
                'status' => $result->status,
                'response_code' => $result->response_code, // Keep original value (string or int)
                'last_checked' => $result->last_checked ? \mysql2date('Y-m-d H:i:s', $result->last_checked) : 'Never',
                'scan_id' => isset($result->scan_id) ? $result->scan_id : null, // Handle missing scan_id
                'ignored' => isset($result->ignored) ? $result->ignored : '0', // Add ignored field
                'edit_url' => \admin_url('post.php?post=' . $result->ID . '&action=edit')
            );
        }
        
        return $formatted_results;
    }
    
    /**
     * Get total count of affiliate links matching filters
     */
    private function get_affiliate_links_total_count($status_filter, $search, $show_ignored = false) {
        global $wpdb;
        $db = new LinkScanner\DB();
        
        // Build count query
        $where_conditions = array("p.post_type = 'affiliate_hub_link'", "p.post_status = 'publish'");
        
        // Add ignored filter if specifically requested
        if ($show_ignored === 'true' || $show_ignored === true) {
            // Checkbox zaznaczony = pokazuj TYLKO ignorowane linki
            $where_conditions[] = "sl.ignored = 1";
        }
        // Gdy checkbox NIE jest zaznaczony = pokazuj WSZYSTKIE linki (ignorowane + nieignorowane)
        // Nie dodajemy żadnego filtra na sl.ignored
        
        // Add status filter
        if (!empty($status_filter)) {
            if ($status_filter === 'pending') {
                $where_conditions[] = "(sl.status IS NULL OR sl.status = 'pending')";
            } else {
                $where_conditions[] = $wpdb->prepare("sl.status = %s", $status_filter);
            }
        }
        
        // Add search filter
        if (!empty($search)) {
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $where_conditions[] = $wpdb->prepare("(p.post_title LIKE %s OR pm.meta_value LIKE %s)", $search_term, $search_term);
        }
        
        $where_sql = implode( ' AND ', $where_conditions );
        $scanned_links_table = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $sql = $wpdb->prepare("
            SELECT COUNT(DISTINCT p.ID)
            FROM %i p
            LEFT JOIN %i pm ON p.ID = pm.post_id AND pm.meta_key = %s
            LEFT JOIN %i sl ON p.ID = sl.post_id AND sl.scan_id = (
                SELECT MAX(scan_id) FROM %i WHERE post_id = p.ID AND scan_type = 'affiliate'
            )
            WHERE " . $where_sql,
            $wpdb->posts, $wpdb->postmeta, Constants::META_DESTINATION_URL, $scanned_links_table, $scanned_links_table
        );

        $result = intval($wpdb->get_var($sql));
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        return $result;
    }

    /**
     * AJAX handler: Get content scan results
     */
    public function ajax_get_content_results() {
        // Security checks
        if (!\current_user_can('manage_options')) {
            \wp_send_json_error(array('message' => 'Insufficient permissions'), 403);
        }
        
        if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
            \wp_send_json_error(array('message' => 'Invalid nonce'), 403);
        }
        
        try {
            $db = new LinkScanner\DB();

            // Get parameters with sorting support (same as Affiliate Links)
            $page = isset($_POST['page']) ? max(1, intval($_POST['page'])) : 1;
            $per_page = isset($_POST['per_page']) ? max(1, min(100, intval($_POST['per_page']))) : 20;
            $status_filter = isset($_POST['status']) ? \sanitize_text_field( \wp_unslash( $_POST['status'] ) ) : '';
            $post_type_filter = isset($_POST['post_type']) ? \sanitize_text_field( \wp_unslash( $_POST['post_type'] ) ) : '';
            $search = isset($_POST['search']) ? \sanitize_text_field( \wp_unslash( $_POST['search'] ) ) : '';
            $show_ignored = isset($_POST['show_ignored']) && ($_POST['show_ignored'] === 'true' || $_POST['show_ignored'] === '1' || $_POST['show_ignored'] === true);
            $sort_by = isset($_POST['sort_by']) ? \sanitize_text_field( \wp_unslash( $_POST['sort_by'] ) ) : 'url';
            $sort_order = isset($_POST['sort_order']) && $_POST['sort_order'] === 'desc' ? 'DESC' : 'ASC';

            $offset = ($page - 1) * $per_page;

            // FIX: Filter by latest scan_id to match stats cards count
            $latest_scan = $db->get_latest_content_scan();
            $scan_id = $latest_scan ? (int) $latest_scan->id : 0;

            // Get content links with scan results
            $results = $this->get_content_links_with_results($offset, $per_page, $status_filter, $post_type_filter, $search, $show_ignored, $sort_by, $sort_order, $scan_id);
            $total = $this->get_content_links_total($status_filter, $post_type_filter, $search, $show_ignored, $scan_id);

            \wp_send_json_success(array(
                'results' => $results,
                'total' => $total,
                'page' => $page,
                'per_page' => $per_page,
                'total_pages' => ceil($total / $per_page),
                'sort_by' => $sort_by,
                'sort_order' => $sort_order
            ));
            
        } catch (\Exception $e) {
            \wp_send_json_error(array('message' => 'Failed to get content results: ' . \sanitize_text_field( $e->getMessage() )));
        }
    }
    
    /**
     * Get content links with their scan results
     */
    private function get_content_links_with_results($offset, $per_page, $status_filter, $post_type_filter, $search, $show_ignored, $sort_by = 'url', $sort_order = 'ASC', $scan_id = 0) {
        global $wpdb;

        $scanned_table = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;
        $posts_table = $wpdb->posts;

        // Build WHERE conditions
        $where_conditions = array("p.post_status = 'publish'");
        $params = array();
        
        // Post type filter
        if (!empty($post_type_filter)) {
            if ($post_type_filter === 'custom') {
                $where_conditions[] = "p.post_type NOT IN ('post', 'page', 'attachment', 'revision', 'nav_menu_item')";
            } else {
                $where_conditions[] = "p.post_type = %s";
                $params[] = $post_type_filter;
            }
        } else {
            // Default: exclude some system post types
            $where_conditions[] = "p.post_type NOT IN ('attachment', 'revision', 'nav_menu_item')";
        }
        
        // Status filter
        if (!empty($status_filter)) {
            $where_conditions[] = "sl.status = %s";
            $params[] = $status_filter;
        }
        
        // Search filter
        if (!empty($search)) {
            $where_conditions[] = "(p.post_title LIKE %s OR sl.url LIKE %s OR sl.anchor_text LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $params[] = $search_term;
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        // Ignored filter - matches affiliate tab behavior
        // show_ignored=false → no filter (show ALL links, same as affiliate tab)
        // show_ignored=true → show ONLY ignored links
        if ($show_ignored) {
            $where_conditions[] = "sl.ignored = 1";
        }

        // Step 1: Get unique URLs with their latest scan details - ONLY current URLs
        $unique_urls_sql = "SELECT
                                sl.url,
                                MAX(sl.last_checked) as latest_check,
                                MAX(sl.id) as latest_scan_id
                            FROM %i sl
                            INNER JOIN %i p ON p.ID = sl.post_id
                            WHERE sl.scan_type = 'content'
                            AND p.post_status = 'publish'
                            AND (
                                -- For regular posts: URL must exist in current post_content
                                (p.post_type IN ('post', 'page') AND p.post_content LIKE CONCAT('%%', sl.url, '%%'))
                                OR
                                -- For affiliate links: URL must match current destination_url meta
                                (p.post_type = 'affiliate_hub_link' AND EXISTS (
                                    SELECT 1 FROM %i pm
                                    WHERE pm.post_id = p.ID
                                    AND pm.meta_key = 'destination_url'
                                    AND pm.meta_value = sl.url
                                ))
                            )";

        // Table name params come first
        $unique_params = array($scanned_table, $posts_table, $wpdb->postmeta);

        // FIX: Filter by scan_id to match stats cards (latest scan only)
        if ($scan_id > 0) {
            $unique_urls_sql .= " AND sl.scan_id = %d";
            $unique_params[] = $scan_id;
        }

        // Add filters for unique URLs query
        if (!empty($status_filter)) {
            $unique_urls_sql .= " AND sl.status = %s";
            $unique_params[] = $status_filter;
        }

        // Ignored filter for unique URLs query - matches affiliate tab behavior
        // show_ignored=false → no filter (show ALL links)
        // show_ignored=true → show ONLY ignored links
        if ($show_ignored) {
            $unique_urls_sql .= " AND sl.ignored = 1";
        }

        if (!empty($search)) {
            $unique_urls_sql .= " AND (sl.url LIKE %s OR sl.anchor_text LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $unique_params[] = $search_term;
            $unique_params[] = $search_term;
        }
        
        // Map sort fields for content links
        $sort_field_map = array(
            'url' => 'sl.url',
            'link_title' => 'sl.url', // URLs don't have titles, sort by URL
            'status' => 'sl.status',
            'last_checked' => 'latest_check'
        );
        
        $order_by = isset($sort_field_map[$sort_by]) ? $sort_field_map[$sort_by] : $sort_field_map['url'];

        $sort_order = in_array( strtoupper( $sort_order ), array( 'ASC', 'DESC' ), true )
            ? strtoupper( $sort_order )
            : 'ASC';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $order_by mapped from allow-list array; $sort_order validated via in_array(['ASC','DESC']); table names via %i
        $unique_urls_sql .= " GROUP BY sl.url ORDER BY {$order_by} {$sort_order} LIMIT %d OFFSET %d";
        $unique_params[] = $per_page;
        $unique_params[] = $offset;
        
        if (!empty($unique_params)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL fragments with %s/%d/%i placeholders for dynamic WHERE/ORDER BY; all user values passed through $wpdb->prepare().
            $unique_urls_sql = $wpdb->prepare($unique_urls_sql, $unique_params);
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- $unique_urls_sql is the return value of $wpdb->prepare(); stored in variable because prepare() is called separately above.
        $unique_urls = $wpdb->get_results($unique_urls_sql, \ARRAY_A);

        if (empty($unique_urls)) {
            return array();
        }
        
        // Step 2: For each unique URL, get the latest scan record + all posts where it appears
        $formatted_results = array();
        
        foreach ($unique_urls as $unique_url) {
            $url = $unique_url['url'];
            $latest_scan_id = $unique_url['latest_scan_id'];
            
            // Get the latest scan record for this URL (main data)
            $latest_record_sql = "SELECT
                                    sl.id,
                                    sl.url,
                                    sl.anchor_text,
                                    sl.status,
                                    sl.status_code,
                                    sl.final_url,
                                    sl.last_checked,
                                    sl.ignored,
                                    sl.note
                                  FROM %i sl
                                  WHERE sl.id = %d";

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- SQL template with %i/%d; prepared on this line.
            $latest_record = $wpdb->get_row($wpdb->prepare($latest_record_sql, $scanned_table, $latest_scan_id), \ARRAY_A);

            if (!$latest_record) {
                continue;
            }
            
            // FIXED: Validate that URL still exists in current post content
            // Get all posts where this URL appears - but only if URL exists in CURRENT content
            $posts_sql = "SELECT DISTINCT
                            p.ID as post_id,
                            p.post_title,
                            p.post_type,
                            p.post_date,
                            p.post_status
                          FROM %i sl
                          INNER JOIN %i p ON p.ID = sl.post_id
                          WHERE sl.url = %s
                          AND (
                            -- For regular posts: URL must exist in current post_content
                            (p.post_type IN ('post', 'page') AND p.post_content LIKE %s)
                            OR
                            -- For affiliate links: URL must match current destination_url meta
                            (p.post_type = 'affiliate_hub_link' AND EXISTS (
                                SELECT 1 FROM %i pm
                                WHERE pm.post_id = p.ID
                                AND pm.meta_key = 'destination_url'
                                AND pm.meta_value = %s
                            ))
                          )";

            $url_like_pattern = '%' . $wpdb->esc_like($url) . '%';
            $posts_params = array($scanned_table, $posts_table, $url, $url_like_pattern, $wpdb->postmeta, $url);
            
            // Add post type filter for posts query
            if (!empty($post_type_filter)) {
                if ($post_type_filter === 'custom') {
                    $posts_sql .= " AND p.post_type NOT IN ('post', 'page', 'attachment', 'revision', 'nav_menu_item')";
                } else {
                    $posts_sql .= " AND p.post_type = %s";
                    $posts_params[] = $post_type_filter;
                }
            } else {
                $posts_sql .= " AND p.post_type NOT IN ('attachment', 'revision', 'nav_menu_item')";
            }
            
            // Add search filter for post titles if needed
            if (!empty($search)) {
                $posts_sql .= " AND p.post_title LIKE %s";
                $search_term = '%' . $wpdb->esc_like($search) . '%';
                $posts_params[] = $search_term;
            }
            
            $posts_sql .= " ORDER BY p.post_date DESC";

            if (!empty($posts_params)) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL fragments with %s/%d/%i placeholders for dynamic WHERE/ORDER BY; all user values passed through $wpdb->prepare().
                $posts_sql = $wpdb->prepare($posts_sql, $posts_params);
            }

            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Query prepared above; custom table.
            $all_posts = $wpdb->get_results($posts_sql, \ARRAY_A);

            // Filter only published posts for display, but log all for debugging
            $posts = array();
            foreach ($all_posts as $post) {
                if ($post['post_status'] === 'publish') {
                    $posts[] = $post;
                }
            }

            // Explain empty results (the old code referenced an undefined
            // $debug_info variable here, triggering a PHP warning).
            $debug_info = array();
            if (empty($posts) && !empty($all_posts)) {
                $debug_info['non_published_matches'] = count($all_posts);
            }

            // Build result with latest scan data + all posts
            $result = array(
                'id' => $latest_record['id'],
                'url' => $latest_record['url'],
                'status' => $latest_record['status'] ?: 'pending',
                'status_code' => $latest_record['status_code'] ?: 0,
                'final_url' => $latest_record['final_url'],
                'last_checked' => $latest_record['last_checked'],
                'ignored' => (bool)$latest_record['ignored'],
                'note' => $latest_record['note'],
                'anchor_text' => $latest_record['anchor_text'],
                'posts' => array(),
                'debug_info' => $debug_info
            );
            
            // Add posts info
            foreach ($posts as $post) {
                $result['posts'][] = array(
                    'post_id' => $post['post_id'],
                    'post_title' => $post['post_title'],
                    'post_type' => $post['post_type'],
                    'post_edit_url' => \get_edit_post_link($post['post_id'])
                );
            }
            
            $formatted_results[] = $result;
        }
        
        return $formatted_results;
    }
    
    /**
     * Get total count of content links matching filters (unique URLs)
     */
    private function get_content_links_total($status_filter, $post_type_filter, $search, $show_ignored, $scan_id = 0) {
        global $wpdb;

        $scanned_table = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;

        // Build WHERE conditions for counting unique URLs
        $where_conditions = array("sl.scan_type = 'content'");
        $params = array();

        // FIX: Filter by scan_id to match stats cards (latest scan only)
        if ($scan_id > 0) {
            $where_conditions[] = "sl.scan_id = %d";
            $params[] = $scan_id;
        }
        
        // Status filter
        if (!empty($status_filter)) {
            $where_conditions[] = "sl.status = %s";
            $params[] = $status_filter;
        }
        
        // Search filter (only URL and anchor_text since we're counting URLs)
        if (!empty($search)) {
            $where_conditions[] = "(sl.url LIKE %s OR sl.anchor_text LIKE %s)";
            $search_term = '%' . $wpdb->esc_like($search) . '%';
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        // Ignored filter - matches affiliate tab behavior
        // show_ignored=false → no filter (show ALL links, same as affiliate tab)
        // show_ignored=true → show ONLY ignored links
        if ($show_ignored) {
            $where_conditions[] = "sl.ignored = 1";
        }

        // We need to count unique URLs that have posts matching our post_type filter
        // FIXED: Only count URLs that still exist in current content
        if (!empty($post_type_filter) || !empty($search)) {
            $posts_table = $wpdb->posts;
            $where_sql = implode( ' AND ', $where_conditions );

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL fragments with %s/%d/%i placeholders for dynamic WHERE; all user values passed through $wpdb->prepare().
            $sql = "SELECT COUNT(DISTINCT sl.url)
                    FROM %i sl
                    INNER JOIN %i p ON p.ID = sl.post_id
                    WHERE " . $where_sql . "
                    AND p.post_status = 'publish'
                    AND (
                        -- For regular posts: URL must exist in current post_content
                        (p.post_type IN ('post', 'page') AND p.post_content LIKE CONCAT('%%', sl.url, '%%'))
                        OR
                        -- For affiliate links: URL must match current destination_url meta
                        (p.post_type = 'affiliate_hub_link' AND EXISTS (
                            SELECT 1 FROM %i pm
                            WHERE pm.post_id = p.ID
                            AND pm.meta_key = 'destination_url'
                            AND pm.meta_value = sl.url
                        ))
                    )";

            // Build params in SQL placeholder order: %i(sl), %i(p), [WHERE params], %i(pm)
            // The postmeta %i placeholder comes AFTER WHERE conditions in the SQL,
            // so it must come after $params (which contain WHERE %d/%s values).
            $params = array_merge(array($scanned_table, $posts_table), $params, array($wpdb->postmeta));

            // Add post type filter
            if (!empty($post_type_filter)) {
                if ($post_type_filter === 'custom') {
                    $sql .= " AND p.post_type NOT IN ('post', 'page', 'attachment', 'revision', 'nav_menu_item')";
                } else {
                    $sql .= " AND p.post_type = %s";
                    $params[] = $post_type_filter;
                }
            } else {
                $sql .= " AND p.post_type NOT IN ('attachment', 'revision', 'nav_menu_item')";
            }

            // Add search filter for post title if we have search
            if (!empty($search)) {
                $sql .= " AND p.post_title LIKE %s";
                $search_term = '%' . $wpdb->esc_like($search) . '%';
                $params[] = $search_term;
            }
        } else {
            // Simple case - count unique URLs but ONLY those still in current content
            $posts_table = $wpdb->posts;
            $where_sql = implode( ' AND ', $where_conditions );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL fragments with %s/%d/%i placeholders for dynamic WHERE; all user values passed through $wpdb->prepare().
            $sql = "SELECT COUNT(DISTINCT sl.url)
                    FROM %i sl
                    INNER JOIN %i p ON p.ID = sl.post_id
                    WHERE " . $where_sql . "
                    AND p.post_status = 'publish'
                    AND (
                        -- For regular posts: URL must exist in current post_content
                        (p.post_type IN ('post', 'page') AND p.post_content LIKE CONCAT('%%', sl.url, '%%'))
                        OR
                        -- For affiliate links: URL must match current destination_url meta
                        (p.post_type = 'affiliate_hub_link' AND EXISTS (
                            SELECT 1 FROM %i pm
                            WHERE pm.post_id = p.ID
                            AND pm.meta_key = 'destination_url'
                            AND pm.meta_value = sl.url
                        ))
                    )";

            // Build params in SQL placeholder order: %i(sl), %i(p), [WHERE params], %i(pm)
            // The postmeta %i placeholder comes AFTER WHERE conditions in the SQL,
            // so it must come after $params (which contain WHERE %d/%s values).
            $params = array_merge(array($scanned_table, $posts_table), $params, array($wpdb->postmeta));
        }

        if (!empty($params)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL fragments with %s/%d/%i placeholders for dynamic WHERE/ORDER BY; all user values passed through $wpdb->prepare().
            $sql = $wpdb->prepare($sql, $params);
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Query prepared above; custom table.
        return (int)$wpdb->get_var($sql);
    }

    /**
     * AJAX handler: Export affiliate links CSV
     */
    public function ajax_export_affiliate_csv() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden'), 403);
            }

            // Get current filters from request
            $status_filter = \sanitize_text_field( \wp_unslash( $_POST['status_filter'] ?? '' ) );
            $search = \sanitize_text_field( \wp_unslash( $_POST['search'] ?? '' ) );
            $show_ignored = isset($_POST['show_ignored']) ? ($_POST['show_ignored'] === 'true' || $_POST['show_ignored'] === true) : false;
            
            // Use the same SQL logic as get_affiliate_links_with_status
            global $wpdb;
            $db = new LinkScanner\DB();
            
            // Get the latest scan ID  
            $latest_scan = $db->get_latest_scan();
            $latest_scan_id = $latest_scan ? $latest_scan->id : null;
            
            // Build WHERE conditions
            $where_conditions = array("p.post_type = 'affiliate_hub_link'", "p.post_status = 'publish'");
            $params = array();
            
            // Add status filter
            if (!empty($status_filter)) {
                if ($status_filter === 'pending') {
                    $where_conditions[] = "(sl.status IS NULL OR sl.status = 'pending')";
                } else {
                    $where_conditions[] = "sl.status = %s";
                    $params[] = $status_filter;
                }
            }
            
            // Add search filter
            if (!empty($search)) {
                $search_term = '%' . $wpdb->esc_like($search) . '%';
                $where_conditions[] = "(p.post_title LIKE %s OR pm.meta_value LIKE %s)";
                $params[] = $search_term;
                $params[] = $search_term;
            }
            
            // Add ignored filter if specifically requested
            if ($show_ignored === 'true' || $show_ignored === true) {
                // Checkbox checked = show ONLY ignored links
                $where_conditions[] = "sl.ignored = 1";
            }
            // When checkbox NOT checked = show ALL links (ignored + non-ignored)
            // No filter added on sl.ignored
            
            // Build the complete SQL query - same as get_affiliate_links_with_status
            $where_sql = implode( ' AND ', $where_conditions );
            $scanned_links_table = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL fragments with %s/%d/%i placeholders for dynamic WHERE; all user values passed through $wpdb->prepare().
            $sql = "
                SELECT p.ID, p.post_title, pm.meta_value as destination_url,
                       COALESCE(sl.status, 'pending') as status,
                       COALESCE(sl.status_code, '0') as response_code,
                       sl.last_checked as last_checked,
                       sl.scan_id as scan_id,
                       COALESCE(sl.ignored, 0) as ignored
                FROM %i p
                LEFT JOIN %i pm ON p.ID = pm.post_id AND pm.meta_key = %s
                LEFT JOIN %i sl ON p.ID = sl.post_id AND sl.scan_id = (
                    SELECT MAX(scan_id) FROM %i WHERE post_id = p.ID
                )
                WHERE " . $where_sql;

            if (!empty($params)) {
                $sql .= " ORDER BY p.post_title ASC";
                array_unshift($params, $wpdb->posts, $wpdb->postmeta, Constants::META_DESTINATION_URL, $scanned_links_table, $scanned_links_table);
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL fragments with %s/%d/%i placeholders for dynamic WHERE/ORDER BY; all user values passed through $wpdb->prepare().
                $prepared_sql = $wpdb->prepare($sql, $params);
            } else {
                $sql .= " ORDER BY p.post_title ASC";
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL with %i/%s placeholders for table names and constants; all values passed through $wpdb->prepare().
                $prepared_sql = $wpdb->prepare($sql, $wpdb->posts, $wpdb->postmeta, Constants::META_DESTINATION_URL, $scanned_links_table, $scanned_links_table);
            }

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- $prepared_sql is the return value of $wpdb->prepare() with %i/%s placeholders; stored in variable because prepare() is called conditionally above.
            $links = $wpdb->get_results($prepared_sql);

            // Generate filename with timestamp
            $filename = 'affiliate-links-' . gmdate('Y-m-d-H-i-s') . '.csv';
            
            // Set headers for CSV download
            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: no-cache, must-revalidate');
            header('Pragma: no-cache');
            
            // Add UTF-8 BOM for proper encoding in Excel
            echo "\xEF\xBB\xBF";
            
            // Create CSV headers
            $headers = [
                'Link Title',
                'Destination URL', 
                'Status',
                'Response Code',
                'Last Checked',
                'Post ID',
                'Scan ID',
                'Ignored'
            ];
            
            // Output headers - CSV data is properly escaped using RFC 4180 double-quote escaping
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV headers are static, safe strings
            echo '"' . implode('","', $headers) . '"' . "\n";

            // Output data rows
            foreach ($links as $link) {
                $row = [
                    str_replace('"', '""', $link->post_title ?? 'No Title'),
                    str_replace('"', '""', $link->destination_url ?? 'No URL'),
                    str_replace('"', '""', ucfirst($link->status ?? 'pending')),
                    $link->response_code ?? '',
                    $link->last_checked ? gmdate('Y-m-d H:i:s', strtotime($link->last_checked)) : '',
                    $link->ID ?? '',
                    $link->scan_id ?? '',
                    isset($link->ignored) && $link->ignored ? 'Yes' : 'No'
                ];
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV data with proper RFC 4180 escaping
                echo '"' . implode('","', $row) . '"' . "\n";
            }
            
            exit;
            
        } catch (\Throwable $e) {
            if (!headers_sent()) {
                header('Content-Type: application/json', true, 500);
                echo wp_json_encode(array('success' => false, 'message' => 'Export failed: ' . \sanitize_text_field( $e->getMessage() )));
            }
            exit;
        }
    }

    /**
     * AJAX handler: Export content links CSV
     */
    public function ajax_export_content_csv() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden'), 403);
            }

            $status_filter = \sanitize_text_field( \wp_unslash( $_POST['status'] ?? '' ) );
            $search = \sanitize_text_field( \wp_unslash( $_POST['search'] ?? '' ) );
            $show_ignored = isset($_POST['show_ignored']) && ($_POST['show_ignored'] === 'true' || $_POST['show_ignored'] === '1' || $_POST['show_ignored'] === true);

            $db = new LinkScanner\DB();
            $latest_scan = $db->get_latest_content_scan();

            if (!$latest_scan) {
                if (!headers_sent()) {
                    header('Content-Type: application/json', true, 404);
                    echo wp_json_encode(array('success' => false, 'message' => 'No content scan found'));
                }
                exit;
            }

            global $wpdb;
            $scanned_table = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;
            $posts_table = $wpdb->posts;

            $where_conditions = array("sl.scan_type = 'content'", "sl.scan_id = %d");
            $params = array($latest_scan->id);

            if (!empty($status_filter)) {
                $where_conditions[] = "sl.status = %s";
                $params[] = $status_filter;
            }

            if (!empty($search)) {
                $where_conditions[] = "(sl.url LIKE %s OR sl.anchor_text LIKE %s OR p.post_title LIKE %s)";
                $search_term = '%' . $wpdb->esc_like($search) . '%';
                $params[] = $search_term;
                $params[] = $search_term;
                $params[] = $search_term;
            }

            // Ignored filter - matches affiliate tab behavior
            // show_ignored=false → no filter (show ALL links, same as affiliate tab)
            // show_ignored=true → show ONLY ignored links
            if ($show_ignored) {
                $where_conditions[] = "sl.ignored = 1";
            }

            $where_sql = implode(' AND ', $where_conditions);

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built from hardcoded SQL fragments with %i/%s/%d placeholders; all user values passed through $wpdb->prepare().
            $sql = "SELECT sl.url, sl.anchor_text, sl.status, sl.status_code, sl.last_checked,
                           sl.final_url, COALESCE(sl.ignored, 0) as ignored,
                           p.post_title, p.post_type, p.ID as post_id
                    FROM %i sl
                    LEFT JOIN %i p ON p.ID = sl.post_id
                    WHERE " . $where_sql . "
                    ORDER BY sl.url ASC";

            array_unshift($params, $scanned_table, $posts_table);

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql built with %i/%s/%d placeholders; all dynamic values via $wpdb->prepare().
            $prepared_sql = $wpdb->prepare($sql, $params);

            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Prepared above; custom table.
            $links = $wpdb->get_results($prepared_sql);

            $filename = 'content-links-' . gmdate('Y-m-d-H-i-s') . '.csv';

            header('Content-Type: text/csv; charset=utf-8');
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: no-cache, must-revalidate');
            header('Pragma: no-cache');

            // UTF-8 BOM for Excel
            echo "\xEF\xBB\xBF";

            $headers = [
                'URL',
                'Anchor Text',
                'Status',
                'Response Code',
                'Final URL',
                'Last Checked',
                'Page Title',
                'Post Type',
                'Post ID',
                'Ignored'
            ];

            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV headers are static safe strings
            echo '"' . implode('","', $headers) . '"' . "\n";

            foreach ($links as $link) {
                $row = [
                    str_replace('"', '""', $link->url ?? ''),
                    str_replace('"', '""', $link->anchor_text ?? ''),
                    str_replace('"', '""', ucfirst($link->status ?? 'pending')),
                    $link->status_code ?? '',
                    str_replace('"', '""', $link->final_url ?? ''),
                    $link->last_checked ? gmdate('Y-m-d H:i:s', strtotime($link->last_checked)) : '',
                    str_replace('"', '""', $link->post_title ?? ''),
                    str_replace('"', '""', $link->post_type ?? ''),
                    $link->post_id ?? '',
                    isset($link->ignored) && $link->ignored ? 'Yes' : 'No'
                ];
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV data with RFC 4180 escaping
                echo '"' . implode('","', $row) . '"' . "\n";
            }

            exit;

        } catch (\Throwable $e) {
            if (!headers_sent()) {
                header('Content-Type: application/json', true, 500);
                echo wp_json_encode(array('success' => false, 'message' => 'Export failed: ' . \sanitize_text_field( $e->getMessage() )));
            }
            exit;
        }
    }

    /**
     * AJAX handler to ignore/unignore content link
     */
    public function ajax_ignore_content_link() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            
            $link_id = isset($_POST['link_id']) ? intval($_POST['link_id']) : 0;
            $ignore = sanitize_text_field( wp_unslash( $_POST['ignore'] ?? '' ) ) === 'true';

            if (!$link_id) {
                \wp_send_json_error(array('message' => 'Invalid link ID'), 400);
            }

            $db = new LinkScanner\DB();

            // SIMPLIFIED: Update the specific record by ID directly (like affiliate links)
            $result = $db->set_content_link_ignored_by_id($link_id, $ignore);
            
            \wp_send_json_success(array(
                'message' => $ignore ? 'Content link ignored successfully' : 'Content link unignored successfully',
                'ignored' => $ignore,
                'link_id' => $link_id,
                'rows_affected' => $result
            ));
            
        } catch (\Exception $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    /**
     * AJAX handler to recheck content link
     */
    public function ajax_recheck_content_link() {
        try {
            if (!\current_user_can('manage_options')) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'insufficient_capabilities'), 403);
            }
            if (!\check_ajax_referer('frumbik_linkscanner', 'nonce', false)) {
                \wp_send_json_error(array('message' => 'Forbidden', 'reason' => 'invalid_nonce'), 403);
            }
            
            $link_id = isset($_POST['link_id']) ? intval($_POST['link_id']) : 0;
            
            if (!$link_id) {
                \wp_send_json_error(array('message' => 'Invalid link ID'), 400);
            }
            
            $db = new LinkScanner\DB();
            
            // Get the scanned link from scanned_links table
            $link = $db->get_scanned_link_by_id($link_id);
            if (!$link) {
                \wp_send_json_error(array('message' => 'Link not found'), 404);
            }
            
            // Perform the HTTP check
            $checker = new LinkScanner\HttpChecker();
            $res = $checker->check($link->url);
            $status = $this->map_http_code_to_status($res['code'], $res['note']);

            // Special handling for DNS errors - set custom response code
            $response_code = $res['code'];
            if ($response_code == 0 && strpos($res['note'], 'dns_error') !== false) {
                $response_code = 'DNS_ERROR'; // Custom response code for DNS errors
            }
            
            // Update the scanned_links table
            $update_data = array(
                'status_code' => $response_code,
                'status' => $status,
                'final_url' => $res['final_url'],
                'last_checked' => \current_time('mysql'),
                'attempts' => intval($link->attempts) + 1
            );
            
            if (!empty($res['note'])) {
                $update_data['note'] = $res['note'];
            }
            
            $result = $db->update_scanned_link($link_id, $update_data);
            
            \wp_send_json_success(array(
                'message' => 'Content link rechecked successfully',
                'status' => $status,
                'status_code' => $response_code,
                'final_url' => $res['final_url']
            ));

        } catch (\Throwable $e) {
            \wp_send_json_error(array('message' => 'Server error', 'exception' => \sanitize_text_field( $e->getMessage() )), 500);
        }
    }

    // ──────────────────────────────────────────────────────────────
    // Auto-scan: cron schedules, handler, lock, email notification
    // ──────────────────────────────────────────────────────────────

    /**
     * Register custom cron schedules for auto-scan.
     *
     * NOTE: 'frumbik_biweekly' is already registered by GeoLocation module
     * with the same 14-day interval, so we only add 'frumbik_monthly'.
     *
     * @param array $schedules Existing cron schedules.
     * @return array Modified schedules.
     */
    public function register_autoscan_schedules($schedules) {
        if (!isset($schedules['frumbik_biweekly'])) {
            $schedules['frumbik_biweekly'] = array(
                'interval' => 14 * DAY_IN_SECONDS,
                'display'  => \__('Every Two Weeks', 'frumbik-affiliate-hub'),
            );
        }
        if (!isset($schedules['frumbik_monthly'])) {
            $schedules['frumbik_monthly'] = array(
                'interval' => 30 * DAY_IN_SECONDS,
                'display'  => \__('Monthly', 'frumbik-affiliate-hub'),
            );
        }
        return $schedules;
    }

    /**
     * Cron callback: run the scheduled auto-scan.
     */
    public function handle_autoscan() {
        // Module must be enabled
        if (!$this->is_enabled()) {
            return;
        }

        // Check at least one auto-scan type is enabled
        $affiliate_on = \get_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_AFFILIATE, '0') === '1';
        $content_on   = \get_option(Constants::OPTION_LINKSCANNER_AUTOSCAN_CONTENT, '0') === '1';
        if ( ! $affiliate_on && ! $content_on ) {
            return;
        }

        // Scan lock: prevent overlapping scans
        $lock = \get_transient('frumbik_scan_lock');
        if (false !== $lock) {
            $lock_age = time() - (int) $lock;
            if ($lock_age < HOUR_IN_SECONDS) {
                // Lock is fresh — another scan is still running, skip
                return;
            }
            // Stale lock (>1 hour) — force-clear it
            \delete_transient('frumbik_scan_lock');
        }

        // Set lock (30 minutes TTL as safety net)
        \set_transient('frumbik_scan_lock', time(), 30 * MINUTE_IN_SECONDS);

        // Run affiliate scan if enabled
        if ($affiliate_on) {
            $this->start_scan_programmatic('affiliate', array(
                'include_ignored' => false,
                'force_rescan'    => false,
                'triggered_by'    => 'autoscan',
            ));
        }

        // Run content scan if enabled
        if ($content_on) {
            $this->start_scan_programmatic('content', array(
                'include_ignored' => false,
                'force_rescan'    => false,
                'triggered_by'    => 'autoscan',
            ));
        }

        // Record last run time
        \update_option(Constants::OPTION_LINKSCANNER_LAST_AUTOSCAN, time(), false);
    }

    /**
     * Conditionally send an email after an auto-scan finishes.
     *
     * @param int $scan_id The completed scan ID.
     */
    public function maybe_send_autoscan_email($scan_id) {
        $db   = new LinkScanner\DB();
        $scan = $db->get_scan($scan_id);

        if (!$scan) {
            return;
        }

        // Only send for autoscan-triggered scans
        $scan_options = isset($scan->options) ? \maybe_unserialize($scan->options) : array();
        if (!is_array($scan_options) || !isset($scan_options['triggered_by']) || $scan_options['triggered_by'] !== 'autoscan') {
            return;
        }

        // Check if email notifications are enabled
        if (!\get_option(Constants::OPTION_LINKSCANNER_EMAIL_ENABLED, '0')) {
            return;
        }

        $notify_setting = \get_option(Constants::OPTION_LINKSCANNER_EMAIL_NOTIFY, 'broken_only');

        // Count broken links for this scan.
        // The count MUST come from the same query shape as the table in the
        // e-mail (DB::BROKEN_STATUSES + ignored = 0). The old inline list here
        // had 7 statuses and counted ignored links, while the listing has 9
        // and skips them — so the header, the table and the "…and N more"
        // line could all disagree.
        $broken_count = $db->count_broken_links($scan_id);

        $status_counts = $db->get_scan_status_counts($scan_id);
        $total_count   = 0;
        if (is_array($status_counts)) {
            foreach ($status_counts as $row) {
                $total_count += (int) $row->count;
            }
        }

        // Determine whether to send
        if ($notify_setting === 'never') {
            return;
        }
        if ($notify_setting === 'broken_only' && $broken_count === 0) {
            return;
        }
        // 'always' — always send

        $this->send_scan_notification_email($scan, $broken_count, $total_count);
    }

    /**
     * Send the scan notification email.
     *
     * Generate a signed email redirect URL for a given target key.
     *
     * @param string $target_key Key from $email_redirect_targets allowlist.
     * @return string Full URL to admin-ajax.php redirect handler.
     */
    private function get_email_redirect_url( $target_key ) {
        $token = \hash_hmac( 'sha256', $target_key, \wp_salt() );

        return \admin_url( 'admin-ajax.php' ) . '?' . \http_build_query( array(
            'action' => 'frumbik_email_redirect',
            'target' => $target_key,
            'token'  => $token,
        ) );
    }

    /**
     * Handle email redirect: route to admin page or login based on auth state.
     *
     * @return void
     */
    public function handle_email_redirect() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- HMAC token used instead of nonce (emails may be opened days later).
        $target_key = isset( $_GET['target'] ) ? \sanitize_key( $_GET['target'] ) : '';
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- HMAC token used instead of nonce.
        $token      = isset( $_GET['token'] ) ? \sanitize_text_field( \wp_unslash( $_GET['token'] ) ) : '';

        if ( ! isset( self::$email_redirect_targets[ $target_key ] ) ) {
            \wp_die( \esc_html( \__( 'Invalid redirect target.', 'frumbik-affiliate-hub' ) ), 403 );
        }

        $expected = \hash_hmac( 'sha256', $target_key, \wp_salt() );

        if ( ! \hash_equals( $expected, $token ) ) {
            \wp_die( \esc_html( \__( 'Invalid or expired link.', 'frumbik-affiliate-hub' ) ), 403 );
        }

        $admin_url = \admin_url( self::$email_redirect_targets[ $target_key ] );

        if ( \is_user_logged_in() ) {
            \wp_safe_redirect( $admin_url );
        } else {
            \wp_safe_redirect( \wp_login_url( $admin_url ) );
        }
        exit;
    }

    /**
     * Send scan notification email with broken link report.
     *
     * @param object $scan         Scan row object.
     * @param int    $broken_count Number of broken links.
     * @param int    $total_count  Total links scanned.
     */
    public function send_scan_notification_email($scan, $broken_count, $total_count) {
        $recipient = \get_option(Constants::OPTION_LINKSCANNER_EMAIL_RECIPIENT, '');

        // Fall back to admin email
        if (empty($recipient)) {
            $recipient = \get_option('admin_email');
        }

        if (!\is_email($recipient)) {
            return;
        }

        // Raw for the subject (a mail header is plain text — an HTML-escaped
        // site name would ship literal &amp;/&#039; to the inbox), escaped
        // separately for the HTML body below.
        $site_name_raw  = \get_bloginfo('name');
        $site_name_html = \esc_html($site_name_raw);
        $scan_type      = isset($scan->scan_type) ? \sanitize_text_field($scan->scan_type) : 'unknown';

        $subject = $broken_count > 0
            /* translators: 1: site name, 2: number of broken links, 3: scan type */
            ? sprintf(\__('[%1$s] Auto-Scan: %2$d broken links found (%3$s scan)', 'frumbik-affiliate-hub'), $site_name_raw, $broken_count, $scan_type)
            /* translators: 1: site name, 2: scan type */
            : sprintf(\__('[%1$s] Auto-Scan complete: all links OK (%2$s scan)', 'frumbik-affiliate-hub'), $site_name_raw, $scan_type);

        // Build broken links table. get_broken_links_for_email() filters by
        // status in SQL (DB::BROKEN_STATUSES, ignored excluded) — the same set
        // $broken_count is computed from, so "…and N more" is consistent.
        $broken_rows_html = '';
        $listed_count     = 0;
        if ($broken_count > 0) {
            $db    = new LinkScanner\DB();
            $links = $db->get_broken_links_for_email($scan->id, 50);
            foreach ($links as $link) {
                $listed_count++;
                $broken_rows_html .= '<tr>'
                    // esc_html, not esc_url: this is text content in a cell,
                    // and esc_url would silently drop a malformed URL entirely.
                    . '<td style="padding:8px 12px;border-bottom:1px solid #e5e5e5;">' . \esc_html($link->url) . '</td>'
                    . '<td style="padding:8px 12px;border-bottom:1px solid #e5e5e5;">' . \esc_html($link->status_code) . '</td>'
                    . '<td style="padding:8px 12px;border-bottom:1px solid #e5e5e5;">' . \esc_html(\ucfirst(\str_replace('_', ' ', $link->status))) . '</td>'
                    . '</tr>';
            }
        }

        $finished_at = isset($scan->finished_at) ? \esc_html($scan->finished_at) : \esc_html(\current_time('mysql'));

        // Build inner content (shared chrome comes from EmailTemplate).
        $body = '<table style="width:100%;border-collapse:collapse;margin-bottom:20px;">'
            . \Frumbik\AffiliateHub\Core\EmailTemplate::row(\esc_html(\__('Site', 'frumbik-affiliate-hub')), $site_name_html)
            . \Frumbik\AffiliateHub\Core\EmailTemplate::row(\esc_html(\__('Scan Type', 'frumbik-affiliate-hub')), \esc_html(\ucfirst($scan_type)))
            . \Frumbik\AffiliateHub\Core\EmailTemplate::row(\esc_html(\__('Completed', 'frumbik-affiliate-hub')), $finished_at)
            . \Frumbik\AffiliateHub\Core\EmailTemplate::row(\esc_html(\__('Total Links', 'frumbik-affiliate-hub')), \esc_html($total_count))
            . \Frumbik\AffiliateHub\Core\EmailTemplate::row(
                \esc_html(\__('Broken Links', 'frumbik-affiliate-hub')),
                '<span style="color:' . ($broken_count > 0 ? '#d63638' : '#00a32a') . ';font-weight:bold;">' . \esc_html($broken_count) . '</span>'
            )
            . '</table>';

        if ($broken_count > 0 && !empty($broken_rows_html)) {
            $body .= '<h3 style="margin:20px 0 10px;font-size:14px;color:#1d2327;">' . \esc_html(\__('Broken Links', 'frumbik-affiliate-hub')) . '</h3>'
                . '<table style="width:100%;border-collapse:collapse;font-size:13px;">'
                . '<thead><tr style="background:#f6f7f7;">'
                . '<th style="padding:8px 12px;text-align:left;border-bottom:2px solid #c3c4c7;">URL</th>'
                . '<th style="padding:8px 12px;text-align:left;border-bottom:2px solid #c3c4c7;">' . \esc_html(\__('Code', 'frumbik-affiliate-hub')) . '</th>'
                . '<th style="padding:8px 12px;text-align:left;border-bottom:2px solid #c3c4c7;">' . \esc_html(\__('Status', 'frumbik-affiliate-hub')) . '</th>'
                . '</tr></thead><tbody>'
                . $broken_rows_html
                . '</tbody></table>';

            if ($broken_count > $listed_count) {
                $body .= '<p style="color:#50575e;font-size:13px;margin-top:10px;">'
                    /* translators: %d: number of additional broken links not shown */
                    . \esc_html(sprintf(\__('...and %d more broken links. View all in the dashboard.', 'frumbik-affiliate-hub'), $broken_count - $listed_count))
                    . '</p>';
            }
        }

        $body .= \Frumbik\AffiliateHub\Core\EmailTemplate::button(
            $this->get_email_redirect_url('scanner'),
            \esc_html(\__('View Full Report', 'frumbik-affiliate-hub'))
        );

        $footer_link = '<a href="' . \esc_url($this->get_email_redirect_url('settings')) . '" style="color:#2271b1;">'
            . \esc_html(\__('Disable these notifications in Link Scanner Settings', 'frumbik-affiliate-hub'))
            . '</a>';

        \Frumbik\AffiliateHub\Core\EmailTemplate::send(
            $recipient,
            $subject,
            \Frumbik\AffiliateHub\Core\EmailTemplate::wrap(
                \esc_html(\__('Link Scanner Auto-Scan Report', 'frumbik-affiliate-hub')),
                $body,
                $footer_link
            )
        );
    }

}


