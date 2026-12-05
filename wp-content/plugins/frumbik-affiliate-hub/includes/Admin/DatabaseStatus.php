<?php
/**
 * Database Status Checker for Admin Dashboard
 * 
 * @package AffiliateHub
 * @since 1.0.0
 */

namespace Frumbik\AffiliateHub\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class DatabaseStatus {

    /**
     * Initialize admin scripts
     */
    public static function init() {
        add_action('admin_enqueue_scripts', array(__CLASS__, 'enqueue_scripts'));
    }

    /**
     * Enqueue admin scripts
     */
    public static function enqueue_scripts( $hook ) {
        // Only load on plugin admin pages
        if ( strpos( $hook, 'frumbik' ) === false ) {
            return;
        }

        // Escape nonce for JavaScript context
        $nonce = esc_js(wp_create_nonce('frumbik_dismiss'));

        $script = '
            jQuery(document).ready(function($) {
                $(".affiliate-hub-dismiss-notice").on("click", function(e) {
                    e.preventDefault();
                    $.post(ajaxurl, {
                        action: "frumbik_dismiss_db_notice",
                        nonce: "' . $nonce . '"
                    });
                    $(this).closest(".notice").fadeOut();
                });
            });
        ';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
        wp_add_inline_script('jquery', $script);
    }

    /**
     * Add admin notice if database needs repair
     */
    public static function check_and_show_notice() {
        // Only show to admins
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Don't check on every page load - only periodically
        $last_check = get_option('frumbik_db_last_check', 0);
        if (time() - $last_check < 3600) { // Check once per hour
            return;
        }
        
        $issues = self::get_database_issues();
        
        if (!empty($issues)) {
            add_action('admin_notices', function() use ($issues) {
                echo '<div class="notice notice-warning is-dismissible">';
                echo '<h3>' . esc_html__('Affiliate Hub: Database Issues Detected', 'frumbik-affiliate-hub') . '</h3>';
                echo '<p>' . esc_html__('The following database issues were found:', 'frumbik-affiliate-hub') . '</p>';
                echo '<ul>';
                foreach ($issues as $issue) {
                    echo '<li>' . esc_html($issue) . '</li>';
                }
                echo '</ul>';
                echo '<p>';
                echo '<a href="' . esc_url(plugin_dir_url(FRUMBIK_FILE) . 'tools/repair-linkscanner.php') . '" class="button button-primary">';
                echo esc_html__('Auto-Repair Database', 'frumbik-affiliate-hub');
                echo '</a>';
                echo ' ';
                echo '<a href="#" class="button affiliate-hub-dismiss-notice">';
                echo esc_html__('Dismiss', 'frumbik-affiliate-hub');
                echo '</a>';
                echo '</p>';
                echo '</div>';
            });
        }
        
        update_option('frumbik_db_last_check', time());
    }
    
    /**
     * Get list of database issues
     */
    private static function get_database_issues() {
        global $wpdb;
        $issues = [];
        
        // Check required tables
        $required_tables = [
            'affiliate_hub_link_scans',
            'affiliate_hub_scanned_links'
        ];
        
        foreach ($required_tables as $table) {
            $full_name = $wpdb->prefix . $table;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table existence check.
            $exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $full_name));
            
            if (!$exists) {
                /* translators: %s: Database table name */
                $issues[] = sprintf(__('Missing table: %s', 'frumbik-affiliate-hub'), $full_name);
            }
        }
        
        // Check required columns
        $required_columns = [
            'affiliate_hub_link_scans' => ['created_at', 'paused', 'canceled'],
            'affiliate_hub_scanned_links' => ['ignored', 'note']
        ];
        
        foreach ($required_columns as $table => $columns) {
            $full_name = $wpdb->prefix . $table;
            
            // Only check if table exists
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table existence check.
            $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $full_name));
            if (!$table_exists) continue;
            
            foreach ($columns as $column) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Column existence check on custom table.
                $exists = $wpdb->get_results($wpdb->prepare(
                    "SHOW COLUMNS FROM %i LIKE %s",
                    $full_name,
                    $column
                ));
                
                if (empty($exists)) {
                    /* translators: 1: Database table name, 2: Column name */
                    $issues[] = sprintf(__('Missing column: %1$s.%2$s', 'frumbik-affiliate-hub'), $full_name, $column);
                }
            }
        }
        
        return $issues;
    }
    
    /**
     * Handle dismiss notice AJAX
     */
    public static function handle_dismiss_notice() {
        // Verify nonce with proper sanitization
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'frumbik_dismiss')) {
            wp_die(esc_html__('Invalid nonce', 'frumbik-affiliate-hub'));
        }

        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'frumbik-affiliate-hub'));
        }
        
        // Dismiss for 24 hours
        update_option('frumbik_db_last_check', time() + (24 * 3600));
        
        wp_send_json_success();
    }
}

// Initialize if in admin
if (is_admin()) {
    \Frumbik\AffiliateHub\Admin\DatabaseStatus::init();
    add_action('admin_init', ['Frumbik\\AffiliateHub\\Admin\\DatabaseStatus', 'check_and_show_notice']);
    add_action('wp_ajax_frumbik_dismiss_db_notice', ['Frumbik\\AffiliateHub\\Admin\\DatabaseStatus', 'handle_dismiss_notice']);
}
?>
