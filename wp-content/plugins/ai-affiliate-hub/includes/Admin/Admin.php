<?php
/**
 * WordPress admin screens.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Admin;

use AiAffiliateHub\Modules\Analytics\Reports;
use AiAffiliateHub\Modules\Tracking\ConversionImporter;
use AiAffiliateHub\Integrations\Shopee\AdminPage as ShopeeAdminPage;

defined( 'ABSPATH' ) || exit;

class Admin {
	/**
	 * Register admin hooks.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'admin_post_aah_import_conversions', array( $this, 'import_conversions' ) );
		add_action( 'admin_notices', array( $this, 'database_notice' ) );
		( new ShopeeAdminPage() )->init();
	}

	/**
	 * Explain when required tracking tables could not be installed.
	 *
	 * @return void
	 */
	public function database_notice() {
		if ( current_user_can( 'manage_options' ) && \AiAffiliateHub\Core\Database::SCHEMA_VERSION !== get_option( 'aah_schema_version' ) ) {
			echo '<div class="notice notice-error"><p>' .
				esc_html__( 'AI Affiliate Hub could not prepare its tracking database. Check database permissions and the PHP error log; tracking and conversion imports are unavailable until this is resolved.', 'ai-affiliate-hub' ) .
				'</p></div>';
		}
	}

	/**
	 * Load dashboard styles only on this plugin's page.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'toplevel_page_ai-affiliate-hub' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_style( 'aah-admin', AAH_URL . 'assets/css/admin.css', array(), AAH_VERSION );
	}

	/**
	 * Add the plugin dashboard page.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_menu_page(
			__( 'AI Affiliate Hub', 'ai-affiliate-hub' ),
			__( 'AI Affiliate Hub', 'ai-affiliate-hub' ),
			'manage_options',
			'ai-affiliate-hub',
			array( $this, 'render_dashboard' ),
			'dashicons-chart-line',
			58
		);
	}

	/**
	 * Render the starter dashboard.
	 *
	 * @return void
	 */
	public function render_dashboard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ai-affiliate-hub' ) );
		}

		$reports = new Reports();
		$start   = isset( $_GET['aah_start'] ) && is_string( $_GET['aah_start'] ) ? sanitize_text_field( wp_unslash( $_GET['aah_start'] ) ) : '';
		$end     = isset( $_GET['aah_end'] ) && is_string( $_GET['aah_end'] ) ? sanitize_text_field( wp_unslash( $_GET['aah_end'] ) ) : '';
		$range   = $reports->date_range( $start, $end );
		$summary = $reports->summary( $range );

		$report_tables = array(
			array(
				'title'   => __( 'Clicks by product', 'ai-affiliate-hub' ),
				'headers' => array( __( 'Product', 'ai-affiliate-hub' ), __( 'Clicks', 'ai-affiliate-hub' ) ),
				'rows'    => $this->format_rows( $reports->clicks_by_product( $range ), array( 'product_title', 'product_id', 'clicks' ), array( 0, 2 ) ),
			),
			array(
				'title'   => __( 'Clicks by article', 'ai-affiliate-hub' ),
				'headers' => array( __( 'Article', 'ai-affiliate-hub' ), __( 'Clicks', 'ai-affiliate-hub' ) ),
				'rows'    => $this->format_rows( $reports->clicks_by_post( $range ), array( 'post_title', 'post_id', 'clicks' ), array( 0, 2 ) ),
			),
			array(
				'title'   => __( 'Clicks by traffic source', 'ai-affiliate-hub' ),
				'headers' => array( __( 'Source', 'ai-affiliate-hub' ), __( 'Clicks', 'ai-affiliate-hub' ) ),
				'rows'    => $this->format_rows( $reports->clicks_by_source( $range ), array( 'traffic_source', 'clicks' ), array( 0, 1 ) ),
			),
			array(
				'title'   => __( 'Conversions by affiliate network', 'ai-affiliate-hub' ),
				'headers' => array( __( 'Network', 'ai-affiliate-hub' ), __( 'Conversions', 'ai-affiliate-hub' ), __( 'Commission', 'ai-affiliate-hub' ) ),
				'rows'    => $this->format_rows( $reports->conversions_by_network( $range ), array( 'network', 'conversions', 'commission', 'currency' ), array( 0, 1, 2 ) ),
			),
			array(
				'title'   => __( 'Commission by country', 'ai-affiliate-hub' ),
				'headers' => array( __( 'Country', 'ai-affiliate-hub' ), __( 'Conversions', 'ai-affiliate-hub' ), __( 'Commission', 'ai-affiliate-hub' ) ),
				'rows'    => $this->format_rows( $reports->commission_by_country( $range ), array( 'country', 'conversions', 'commission', 'currency' ), array( 0, 1, 2 ) ),
			),
			array(
				'title'   => __( 'Monthly sales and commission', 'ai-affiliate-hub' ),
				'headers' => array( __( 'Month', 'ai-affiliate-hub' ), __( 'Conversions', 'ai-affiliate-hub' ), __( 'Sales', 'ai-affiliate-hub' ), __( 'Commission', 'ai-affiliate-hub' ) ),
				'rows'    => $this->format_rows( $reports->monthly_revenue( $range ), array( 'month', 'conversions', 'sales', 'commission', 'currency' ), array( 0, 1, 2, 3 ) ),
			),
			array(
				'title'   => __( 'Top converting articles', 'ai-affiliate-hub' ),
				'headers' => array( __( 'Article', 'ai-affiliate-hub' ), __( 'Conversions', 'ai-affiliate-hub' ), __( 'Commission', 'ai-affiliate-hub' ) ),
				'rows'    => $this->format_rows( $reports->top_converting_posts( $range ), array( 'post_title', 'post_id', 'conversions', 'commission', 'currency' ), array( 0, 2, 3 ) ),
			),
		);
		$import_result = get_transient( $this->import_result_key() );
		if ( false !== $import_result ) {
			delete_transient( $this->import_result_key() );
		}

		require AAH_PATH . 'templates/admin/dashboard.php';
	}

	/**
	 * Import confirmed conversion rows from an affiliate-network CSV report.
	 *
	 * @return void
	 */
	public function import_conversions() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to import conversion reports.', 'ai-affiliate-hub' ) );
		}

		check_admin_referer( 'aah_import_conversions', 'aah_import_nonce' );
		$result = new \WP_Error( 'aah_csv_upload_error', __( 'Select a CSV report to import.', 'ai-affiliate-hub' ) );

		if ( isset( $_FILES['aah_conversions_csv'] ) && is_array( $_FILES['aah_conversions_csv'] ) ) {
			$file = $_FILES['aah_conversions_csv'];
			if ( isset( $file['error'], $file['tmp_name'], $file['name'] ) && is_string( $file['tmp_name'] ) && is_string( $file['name'] ) && UPLOAD_ERR_OK === (int) $file['error'] ) {
				$filename = sanitize_file_name( wp_unslash( $file['name'] ) );
				if ( 'csv' === strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) && is_uploaded_file( $file['tmp_name'] ) ) {
					$result = ( new ConversionImporter() )->import_file( $file['tmp_name'] );
				} else {
					$result = new \WP_Error( 'aah_csv_extension_invalid', __( 'Upload a CSV file from an affiliate-network conversion report.', 'ai-affiliate-hub' ) );
				}
			} elseif ( isset( $file['error'] ) && UPLOAD_ERR_INI_SIZE === (int) $file['error'] ) {
				$result = new \WP_Error( 'aah_csv_too_large', __( 'The CSV file exceeds the server upload-size limit.', 'ai-affiliate-hub' ) );
			} elseif ( isset( $file['error'] ) && UPLOAD_ERR_NO_FILE !== (int) $file['error'] ) {
				$result = new \WP_Error( 'aah_csv_upload_failed', __( 'The CSV upload failed. Try again.', 'ai-affiliate-hub' ) );
			}
		}

		if ( is_wp_error( $result ) ) {
			$notice = array(
				'success' => false,
				'message' => $result->get_error_message(),
			);
		} else {
			$notice = array(
				'success' => true,
				'message' => sprintf(
					/* translators: %d: number of imported conversion rows */
					__( 'Imported or updated %d confirmed conversion rows.', 'ai-affiliate-hub' ),
					$result
				),
			);
		}

		set_transient( $this->import_result_key(), $notice, MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'admin.php?page=ai-affiliate-hub' ) );
		exit;
	}

	/**
	 * Get a per-user transient key for import notices.
	 *
	 * @return string
	 */
	private function import_result_key() {
		return 'aah_import_result_' . get_current_user_id();
	}

	/**
	 * Convert report rows to display-safe cells.
	 *
	 * @param array $rows    Raw report rows.
	 * @param array $columns  Selected column names.
	 * @param array $display Indexes of columns to display.
	 * @return array[]
	 */
	private function format_rows( $rows, $columns, $display ) {
		$formatted = array();

		foreach ( $rows as $row ) {
			$values = array();
			foreach ( $columns as $column ) {
				$value = isset( $row[ $column ] ) ? $row[ $column ] : '';

				if ( in_array( $column, array( 'product_title', 'post_title' ), true ) && '' === $value ) {
					$id_column = 'product_title' === $column ? 'product_id' : 'post_id';
					$value     = ! empty( $row[ $id_column ] )
						? sprintf( __( 'Deleted or unavailable (#%d)', 'ai-affiliate-hub' ), absint( $row[ $id_column ] ) )
						: __( 'Not associated', 'ai-affiliate-hub' );
				} elseif ( 'traffic_source' === $column && '' === $value ) {
					$value = __( 'Direct or unknown', 'ai-affiliate-hub' );
				} elseif ( 'commission' === $column || 'sales' === $column ) {
					$currency = isset( $row['currency'] ) ? $row['currency'] : '';
					$value    = number_format_i18n( (float) $value, 2 ) . ( $currency ? ' ' . $currency : '' );
				}

				if ( in_array( array_search( $column, $columns, true ), $display, true ) ) {
					$values[] = $value;
				}
			}
			$formatted[] = $values;
		}

		return $formatted;
	}
}
