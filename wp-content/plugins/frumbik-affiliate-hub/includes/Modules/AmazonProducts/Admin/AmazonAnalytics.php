<?php
/**
 * Amazon Analytics Dashboard Widget
 *
 * Adds a WP Dashboard widget showing Amazon product click stats:
 * top-clicked ASINs, clicks per marketplace, device breakdown, and
 * a 7-day click trend. Works independently (no geo dependency).
 *
 * @package    AffiliateHub
 * @subpackage Modules\AmazonProducts\Admin
 * @since      2.0.0
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

class AmazonAnalytics {

	/**
	 * Dashboard widget ID.
	 *
	 * @var string
	 */
	private const WIDGET_ID = 'frumbik_amazon_analytics';

	/**
	 * Object cache group for analytics queries.
	 *
	 * @var string
	 */
	private const CACHE_GROUP = 'frumbik_amazon_analytics';

	/**
	 * Cache TTL for analytics queries (5 minutes).
	 *
	 * @var int
	 */
	private const CACHE_TTL = 300;

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		\add_action( 'wp_dashboard_setup', array( $this, 'register_widget' ) );
		\add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_styles' ) );
		\add_action( 'wp_ajax_afh_amazon_click_stats', array( $this, 'ajax_get_click_stats' ) );
	}

	/**
	 * Register the dashboard widget.
	 *
	 * @return void
	 */
	public function register_widget(): void {
		if ( ! \current_user_can( 'manage_options' ) ) {
			return;
		}

		\wp_add_dashboard_widget(
			self::WIDGET_ID,
			\__( 'Amazon Products — Click Analytics', 'frumbik-affiliate-hub' ),
			array( $this, 'render_widget' )
		);
	}

	/**
	 * Render the dashboard widget content.
	 *
	 * @return void
	 */
	public function render_widget(): void {
		$total_clicks = $this->get_total_clicks( 30 );
		$top_products = $this->get_top_products( 5, 30 );
		$by_device    = $this->get_clicks_by_device( 30 );
		$by_marketplace = $this->get_clicks_by_marketplace( 30 );
		$trend          = $this->get_daily_trend( 7 );

		echo '<div class="afh-amazon-analytics-widget">';

		// Total clicks summary.
		echo '<div class="afh-amazon-stat-row">';
		echo '<span class="afh-amazon-stat-label">' . \esc_html__( 'Total Clicks (30d)', 'frumbik-affiliate-hub' ) . '</span>';
		echo '<span class="afh-amazon-stat-value">' . \esc_html( \number_format_i18n( $total_clicks ) ) . '</span>';
		echo '</div>';

		// Top products.
		if ( ! empty( $top_products ) ) {
			echo '<h4>' . \esc_html__( 'Top Products', 'frumbik-affiliate-hub' ) . '</h4>';
			echo '<table class="widefat striped afh-amazon-mini-table"><thead><tr>';
			echo '<th scope="col">' . \esc_html__( 'ASIN', 'frumbik-affiliate-hub' ) . '</th>';
			echo '<th scope="col">' . \esc_html__( 'Marketplace', 'frumbik-affiliate-hub' ) . '</th>';
			echo '<th scope="col">' . \esc_html__( 'Clicks', 'frumbik-affiliate-hub' ) . '</th>';
			echo '</tr></thead><tbody>';

			foreach ( $top_products as $row ) {
				echo '<tr>';
				echo '<td><code>' . \esc_html( $row->asin ) . '</code></td>';
				echo '<td>' . \esc_html( $row->marketplace ) . '</td>';
				echo '<td>' . \esc_html( \number_format_i18n( $row->click_count ) ) . '</td>';
				echo '</tr>';
			}

			echo '</tbody></table>';
		} else {
			echo '<p class="afh-amazon-no-data">' . \esc_html__( 'No click data yet. Clicks will appear here once visitors interact with Amazon product links.', 'frumbik-affiliate-hub' ) . '</p>';
		}

		// Device breakdown.
		if ( ! empty( $by_device ) ) {
			echo '<h4>' . \esc_html__( 'By Device', 'frumbik-affiliate-hub' ) . '</h4>';
			echo '<ul class="afh-amazon-breakdown">';
			foreach ( $by_device as $row ) {
				$label = '' !== $row->device_type ? $row->device_type : \__( 'Unknown', 'frumbik-affiliate-hub' );
				echo '<li><span>' . \esc_html( $label ) . '</span> <strong>' . \esc_html( \number_format_i18n( $row->click_count ) ) . '</strong></li>';
			}
			echo '</ul>';
		}

		// Marketplace breakdown.
		if ( ! empty( $by_marketplace ) ) {
			echo '<h4>' . \esc_html__( 'By Marketplace', 'frumbik-affiliate-hub' ) . '</h4>';
			echo '<ul class="afh-amazon-breakdown">';
			foreach ( $by_marketplace as $row ) {
				echo '<li><span>' . \esc_html( $row->marketplace ) . '</span> <strong>' . \esc_html( \number_format_i18n( $row->click_count ) ) . '</strong></li>';
			}
			echo '</ul>';
		}

		// 7-day trend.
		if ( ! empty( $trend ) ) {
			$max_day = max( array_map( static function ( $r ) { return (int) $r->click_count; }, $trend ) );
			echo '<h4>' . \esc_html__( '7-Day Trend', 'frumbik-affiliate-hub' ) . '</h4>';
			echo '<ul class="afh-amazon-trend">';
			foreach ( $trend as $row ) {
				$date_label = \wp_date( \get_option( 'date_format', 'Y-m-d' ), strtotime( $row->click_date ) );
				$bar_width  = $max_day > 0 ? round( ( (int) $row->click_count / $max_day ) * 100 ) : 0;
				echo '<li>';
				echo '<span class="afh-amazon-trend-date">' . \esc_html( $date_label ) . '</span>';
				echo '<span class="afh-amazon-trend-bar" style="width:' . \esc_attr( $bar_width ) . '%" aria-hidden="true"></span>';
				echo '<span class="afh-amazon-trend-count">' . \esc_html( \number_format_i18n( $row->click_count ) ) . '</span>';
				echo '</li>';
			}
			echo '</ul>';
		}

		echo '</div>';
	}

	/**
	 * Enqueue lightweight inline styles for the widget.
	 *
	 * @param string $hook Admin page hook suffix.
	 * @return void
	 */
	public function enqueue_styles( string $hook ): void {
		if ( 'index.php' !== $hook ) {
			return;
		}

		$css = '
			.afh-amazon-analytics-widget { padding: 0; }
			.afh-amazon-stat-row { display: flex; justify-content: space-between; padding: 8px 0; border-bottom: 1px solid #e0e0e0; }
			.afh-amazon-stat-label { color: #555; }
			.afh-amazon-stat-value { font-size: 1.2em; font-weight: 600; color: #FF9900; }
			.afh-amazon-analytics-widget h4 { margin: 12px 0 6px; font-size: 13px; }
			.afh-amazon-mini-table { margin-bottom: 8px; }
			.afh-amazon-mini-table code { font-size: 12px; }
			.afh-amazon-breakdown { margin: 0; padding: 0; list-style: none; }
			.afh-amazon-breakdown li { display: flex; justify-content: space-between; padding: 3px 0; }
			.afh-amazon-no-data { color: #888; font-style: italic; }
			.afh-amazon-trend { margin: 0; padding: 0; list-style: none; }
			.afh-amazon-trend li { display: flex; align-items: center; gap: 8px; padding: 2px 0; }
			.afh-amazon-trend-date { min-width: 80px; font-size: 12px; color: #666; }
			.afh-amazon-trend-bar { height: 12px; background: #FF9900; border-radius: 2px; min-width: 2px; }
			.afh-amazon-trend-count { font-size: 12px; font-weight: 600; }
		';
		\wp_add_inline_style( 'dashboard', $css );
	}

	/**
	 * Get total click count for the past N days.
	 *
	 * @param int $days Number of days to look back.
	 * @return int Total click count.
	 */
	private function get_total_clicks( int $days ): int {
		$cache_key = 'total_' . $days;
		$cached    = \wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return (int) $cached;
		}

		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics aggregate; object-cached above.
		$count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE clicked_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY)',
				$table,
				$days
			)
		);

		\wp_cache_set( $cache_key, $count, self::CACHE_GROUP, self::CACHE_TTL );
		return $count;
	}

	/**
	 * Get the top-clicked products.
	 *
	 * @param int $limit Max products to return.
	 * @param int $days  Lookback period in days.
	 * @return array<object> Array of {asin, marketplace, click_count}.
	 */
	private function get_top_products( int $limit, int $days ): array {
		$cache_key = 'top_' . $limit . '_' . $days;
		$cached    = \wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics aggregate; object-cached above.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT asin, marketplace, COUNT(*) AS click_count FROM %i WHERE clicked_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY) GROUP BY asin, marketplace ORDER BY click_count DESC LIMIT %d',
				$table,
				$days,
				$limit
			)
		);

		$results = is_array( $results ) ? $results : array();
		\wp_cache_set( $cache_key, $results, self::CACHE_GROUP, self::CACHE_TTL );
		return $results;
	}

	/**
	 * Get click counts grouped by device type.
	 *
	 * @param int $days Lookback period in days.
	 * @return array<object> Array of {device_type, click_count}.
	 */
	private function get_clicks_by_device( int $days ): array {
		$cache_key = 'device_' . $days;
		$cached    = \wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics aggregate; object-cached above.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT device_type, COUNT(*) AS click_count FROM %i WHERE clicked_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY) GROUP BY device_type ORDER BY click_count DESC',
				$table,
				$days
			)
		);

		$results = is_array( $results ) ? $results : array();
		\wp_cache_set( $cache_key, $results, self::CACHE_GROUP, self::CACHE_TTL );
		return $results;
	}

	/**
	 * Get click counts grouped by marketplace.
	 *
	 * @param int $days Lookback period in days.
	 * @return array<object> Array of {marketplace, click_count}.
	 */
	private function get_clicks_by_marketplace( int $days ): array {
		$cache_key = 'marketplace_' . $days;
		$cached    = \wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics aggregate; object-cached above.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT marketplace, COUNT(*) AS click_count FROM %i WHERE clicked_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY) GROUP BY marketplace ORDER BY click_count DESC',
				$table,
				$days
			)
		);

		$results = is_array( $results ) ? $results : array();
		\wp_cache_set( $cache_key, $results, self::CACHE_GROUP, self::CACHE_TTL );
		return $results;
	}

	/**
	 * Get daily click counts for the past N days (for trend visualization).
	 *
	 * @param int $days Number of days.
	 * @return array<object> Array of {click_date, click_count}.
	 */
	private function get_daily_trend( int $days ): array {
		$cache_key = 'trend_' . $days;
		$cached    = \wp_cache_get( $cache_key, self::CACHE_GROUP );
		if ( false !== $cached ) {
			return $cached;
		}

		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics aggregate; object-cached above.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DATE(clicked_at) AS click_date, COUNT(*) AS click_count FROM %i WHERE clicked_at >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL %d DAY) GROUP BY DATE(clicked_at) ORDER BY click_date ASC',
				$table,
				$days
			)
		);

		$results = is_array( $results ) ? $results : array();
		\wp_cache_set( $cache_key, $results, self::CACHE_GROUP, self::CACHE_TTL );
		return $results;
	}

	// -------------------------------------------------------------------------
	// AJAX Stats Endpoint — detailed click analytics for the full report page.
	// -------------------------------------------------------------------------

	/**
	 * AJAX handler: return click statistics for a given period and grouping.
	 *
	 * Supports multiple group_by dimensions for the full Amazon Analytics tab
	 * within the main Analytics Dashboard page.
	 *
	 * Expected POST params:
	 *   - nonce    (string) Security nonce (afh_amazon_analytics_nonce)
	 *   - period   (string) '7d'|'30d'|'90d'
	 *   - group_by (string) 'asin'|'marketplace'|'post'|'date'|'country'
	 *
	 * @return void Sends JSON and dies.
	 */
	public function ajax_get_click_stats(): void {
		\check_ajax_referer( 'afh_amazon_analytics_nonce', 'nonce' );

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ),
				403
			);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_ajax_referer.
		$period   = isset( $_POST['period'] ) ? \sanitize_text_field( \wp_unslash( $_POST['period'] ) ) : '7d';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_ajax_referer.
		$group_by = isset( $_POST['group_by'] ) ? \sanitize_text_field( \wp_unslash( $_POST['group_by'] ) ) : 'asin';

		// Resolve date range.
		$days_map = array(
			'7d'  => 7,
			'30d' => 30,
			'90d' => 90,
		);
		$days  = isset( $days_map[ $period ] ) ? $days_map[ $period ] : 7;
		$end   = gmdate( 'Y-m-d 23:59:59' );
		$start = gmdate( 'Y-m-d 00:00:00', strtotime( '-' . $days . ' days' ) );

		$total_clicks = $this->get_total_clicks_range( $start, $end );

		// Grouped breakdown.
		$breakdown = array();
		switch ( $group_by ) {
			case 'asin':
				$breakdown = $this->get_stats_by_asin( $start, $end, 20 );
				break;
			case 'marketplace':
				$breakdown = $this->get_stats_by_marketplace( $start, $end );
				break;
			case 'post':
				$breakdown = $this->get_stats_by_post( $start, $end, 20 );
				break;
			case 'date':
				$breakdown = $this->get_stats_by_date( $start, $end );
				break;
			case 'country':
				$breakdown = $this->get_stats_by_country( $start, $end, 20 );
				break;
		}

		// Format breakdown with percentages.
		$formatted = array();
		foreach ( $breakdown as $row ) {
			$formatted[] = array(
				'label'  => $row->label,
				'clicks' => (int) $row->clicks,
				'pct'    => $total_clicks > 0
					? round( ( (int) $row->clicks / $total_clicks ) * 100, 1 )
					: 0,
			);
		}

		// Daily series for charting — reuse breakdown when already grouped by date.
		$daily_raw = ( 'date' === $group_by ) ? $breakdown : $this->get_stats_by_date( $start, $end );
		$daily     = array();
		foreach ( $daily_raw as $row ) {
			$daily[] = array(
				'date'   => $row->label,
				'clicks' => (int) $row->clicks,
			);
		}

		\wp_send_json_success( array(
			'total_clicks' => $total_clicks,
			'breakdown'    => $formatted,
			'daily'        => $daily,
		) );
	}

	/**
	 * Get total click count for an explicit date range.
	 *
	 * @param string $start Start datetime (Y-m-d H:i:s).
	 * @param string $end   End datetime (Y-m-d H:i:s).
	 * @return int
	 */
	private function get_total_clicks_range( string $start, string $end ): int {
		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics real-time query.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE clicked_at BETWEEN %s AND %s',
				$table,
				$start,
				$end
			)
		);

		return (int) $count;
	}

	/**
	 * Get clicks grouped by ASIN, joined with product titles.
	 *
	 * @param string $start Start datetime.
	 * @param string $end   End datetime.
	 * @param int    $limit Max rows.
	 * @return array<object> Array of {label, clicks}.
	 */
	private function get_stats_by_asin( string $start, string $end, int $limit = 20 ): array {
		global $wpdb;

		$t_clicks   = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;
		$t_products = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics query.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					COALESCE( p.title, c.asin ) AS label,
					COUNT(*) AS clicks
				FROM %i AS c
				LEFT JOIN %i AS p ON p.asin = c.asin AND p.marketplace = c.marketplace
				WHERE c.clicked_at BETWEEN %s AND %s
				GROUP BY c.asin, c.marketplace, p.title
				ORDER BY clicks DESC
				LIMIT %d",
				$t_clicks,
				$t_products,
				$start,
				$end,
				$limit
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Get clicks grouped by marketplace.
	 *
	 * @param string $start Start datetime.
	 * @param string $end   End datetime.
	 * @return array<object> Array of {label, clicks}.
	 */
	private function get_stats_by_marketplace( string $start, string $end ): array {
		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics query.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					marketplace AS label,
					COUNT(*) AS clicks
				FROM %i
				WHERE clicked_at BETWEEN %s AND %s
				GROUP BY marketplace
				ORDER BY clicks DESC",
				$table,
				$start,
				$end
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Get clicks grouped by post, joined with post titles.
	 *
	 * @param string $start Start datetime.
	 * @param string $end   End datetime.
	 * @param int    $limit Max rows.
	 * @return array<object> Array of {label, clicks}.
	 */
	private function get_stats_by_post( string $start, string $end, int $limit = 20 ): array {
		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics query.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					COALESCE( wp.post_title, CONCAT( '#', c.post_id ) ) AS label,
					COUNT(*) AS clicks
				FROM %i AS c
				LEFT JOIN %i AS wp ON wp.ID = c.post_id
				WHERE c.clicked_at BETWEEN %s AND %s
					AND c.post_id > 0
				GROUP BY c.post_id, wp.post_title
				ORDER BY clicks DESC
				LIMIT %d",
				$table,
				$wpdb->posts,
				$start,
				$end,
				$limit
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Get clicks grouped by date.
	 *
	 * @param string $start Start datetime.
	 * @param string $end   End datetime.
	 * @return array<object> Array of {label, clicks}.
	 */
	private function get_stats_by_date( string $start, string $end ): array {
		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics query.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					DATE(clicked_at) AS label,
					COUNT(*) AS clicks
				FROM %i
				WHERE clicked_at BETWEEN %s AND %s
				GROUP BY DATE(clicked_at)
				ORDER BY label ASC",
				$table,
				$start,
				$end
			)
		);

		return is_array( $results ) ? $results : array();
	}

	/**
	 * Get clicks grouped by country code.
	 *
	 * @param string $start Start datetime.
	 * @param string $end   End datetime.
	 * @param int    $limit Max rows.
	 * @return array<object> Array of {label, clicks}.
	 */
	private function get_stats_by_country( string $start, string $end, int $limit = 20 ): array {
		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Analytics query.
		$results = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT
					CASE WHEN country_code = '' THEN %s ELSE country_code END AS label,
					COUNT(*) AS clicks
				FROM %i
				WHERE clicked_at BETWEEN %s AND %s
				GROUP BY country_code
				ORDER BY clicks DESC
				LIMIT %d",
				\__( 'Unknown', 'frumbik-affiliate-hub' ),
				$table,
				$start,
				$end,
				$limit
			)
		);

		return is_array( $results ) ? $results : array();
	}
}
