<?php
/**
 * Read-only affiliate tracking reports.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules\Analytics;

use AiAffiliateHub\Core\Database;

defined( 'ABSPATH' ) || exit;

class Reports {
	/**
	 * Normalize a report date range.
	 *
	 * @param string $start Start date.
	 * @param string $end   End date.
	 * @return array
	 */
	public function date_range( $start, $end ) {
		$today = current_time( 'Y-m-d' );
		$start = $this->valid_date( $start ) ? $start : current_datetime()->modify( '-29 days' )->format( 'Y-m-d' );
		$end   = $this->valid_date( $end ) ? $end : $today;

		if ( $start > $end ) {
			$start = $end;
		}

		return array(
			'start' => $start,
			'end'   => $end,
		);
	}

	/**
	 * Get click, view, and conversion totals for a date range.
	 *
	 * Currency amounts remain separated by currency.
	 *
	 * @param array $range Date range with start and end keys.
	 * @return array
	 */
	public function summary( $range ) {
		global $wpdb;

		$clicks_table     = Database::table_name( 'clicks' );
		$views_table      = Database::table_name( 'views' );
		$conversions_table = Database::table_name( 'conversions' );
		$start_time       = $range['start'] . ' 00:00:00';
		$end_time         = $range['end'] . ' 23:59:59';
		$click_count      = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$clicks_table} WHERE clicked_at BETWEEN %s AND %s", $start_time, $end_time )
		);
		$attributed_clicks = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$clicks_table} WHERE source_post_id > 0 AND clicked_at BETWEEN %s AND %s", $start_time, $end_time )
		);
		$page_views = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COALESCE(SUM(views), 0) FROM {$views_table} WHERE view_date BETWEEN %s AND %s",
				$range['start'],
				$range['end']
			)
		);
		$conversions = (int) $wpdb->get_var(
			$wpdb->prepare( "SELECT COUNT(*) FROM {$conversions_table} WHERE converted_at BETWEEN %s AND %s", $start_time, $end_time )
		);
		$currency_totals = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT currency, SUM(amount) AS sales, SUM(commission) AS commission
				FROM {$conversions_table}
				WHERE converted_at BETWEEN %s AND %s
				GROUP BY currency
				ORDER BY currency ASC",
				$start_time,
				$end_time
			),
			ARRAY_A
		);

		return array(
			'clicks'            => $click_count,
			'attributed_clicks' => $attributed_clicks,
			'page_views'        => $page_views,
			'click_rate'        => $page_views ? ( 100 * $attributed_clicks / $page_views ) : null,
			'conversions'       => $conversions,
			'conversion_rate'   => $click_count ? ( 100 * $conversions / $click_count ) : null,
			'currency_totals'   => is_array( $currency_totals ) ? $currency_totals : array(),
		);
	}

	/**
	 * Get click counts for associated WooCommerce products.
	 *
	 * @param array $range Date range.
	 * @return array
	 */
	public function clicks_by_product( $range ) {
		global $wpdb;

		$table = Database::table_name( 'clicks' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.product_id, p.post_title AS product_title, COUNT(*) AS clicks
				FROM {$table} c
				LEFT JOIN {$wpdb->posts} p ON p.ID = c.product_id
				WHERE c.clicked_at BETWEEN %s AND %s
				GROUP BY c.product_id, p.post_title
				ORDER BY clicks DESC
				LIMIT 20",
				$range['start'] . ' 00:00:00',
				$range['end'] . ' 23:59:59'
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get click counts for source articles.
	 *
	 * @param array $range Date range.
	 * @return array
	 */
	public function clicks_by_post( $range ) {
		global $wpdb;

		$table = Database::table_name( 'clicks' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.source_post_id AS post_id, p.post_title, COUNT(*) AS clicks
				FROM {$table} c
				LEFT JOIN {$wpdb->posts} p ON p.ID = c.source_post_id
				WHERE c.source_post_id > 0 AND c.clicked_at BETWEEN %s AND %s
				GROUP BY c.source_post_id, p.post_title
				ORDER BY clicks DESC
				LIMIT 20",
				$range['start'] . ' 00:00:00',
				$range['end'] . ' 23:59:59'
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get click counts by referring host.
	 *
	 * @param array $range Date range.
	 * @return array
	 */
	public function clicks_by_source( $range ) {
		global $wpdb;

		$table = Database::table_name( 'clicks' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT traffic_source, COUNT(*) AS clicks
				FROM {$table}
				WHERE clicked_at BETWEEN %s AND %s
				GROUP BY traffic_source
				ORDER BY clicks DESC
				LIMIT 20",
				$range['start'] . ' 00:00:00',
				$range['end'] . ' 23:59:59'
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get conversion and commission totals by network and currency.
	 *
	 * @param array $range Date range.
	 * @return array
	 */
	public function conversions_by_network( $range ) {
		global $wpdb;

		$table = Database::table_name( 'conversions' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT network, currency, COUNT(*) AS conversions, SUM(commission) AS commission
				FROM {$table}
				WHERE converted_at BETWEEN %s AND %s
				GROUP BY network, currency
				ORDER BY conversions DESC",
				$range['start'] . ' 00:00:00',
				$range['end'] . ' 23:59:59'
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get commission totals by country and currency.
	 *
	 * @param array $range Date range.
	 * @return array
	 */
	public function commission_by_country( $range ) {
		global $wpdb;

		$table = Database::table_name( 'conversions' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT country, currency, SUM(commission) AS commission, COUNT(*) AS conversions
				FROM {$table}
				WHERE converted_at BETWEEN %s AND %s
				GROUP BY country, currency
				ORDER BY commission DESC
				LIMIT 50",
				$range['start'] . ' 00:00:00',
				$range['end'] . ' 23:59:59'
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get monthly sales and commission totals grouped by currency.
	 *
	 * @param array $range Date range.
	 * @return array
	 */
	public function monthly_revenue( $range ) {
		global $wpdb;

		$table = Database::table_name( 'conversions' );
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT DATE_FORMAT(converted_at, '%%Y-%%m') AS month, currency,
				SUM(amount) AS sales, SUM(commission) AS commission, COUNT(*) AS conversions
				FROM {$table}
				WHERE converted_at BETWEEN %s AND %s
				GROUP BY month, currency
				ORDER BY month ASC, currency ASC",
				$range['start'] . ' 00:00:00',
				$range['end'] . ' 23:59:59'
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Get top source posts by conversions attributed through click IDs.
	 *
	 * @param array $range Date range.
	 * @return array
	 */
	public function top_converting_posts( $range ) {
		global $wpdb;

		$clicks_table      = Database::table_name( 'clicks' );
		$conversions_table = Database::table_name( 'conversions' );
		$rows               = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT c.source_post_id AS post_id, p.post_title, v.currency,
				COUNT(v.id) AS conversions, SUM(v.commission) AS commission
				FROM {$conversions_table} v
				INNER JOIN {$clicks_table} c ON c.click_id = v.click_id
				LEFT JOIN {$wpdb->posts} p ON p.ID = c.source_post_id
				WHERE c.source_post_id > 0 AND v.converted_at BETWEEN %s AND %s
				GROUP BY c.source_post_id, p.post_title, v.currency
				ORDER BY conversions DESC
				LIMIT 20",
				$range['start'] . ' 00:00:00',
				$range['end'] . ' 23:59:59'
			),
			ARRAY_A
		);

		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Check a date in YYYY-MM-DD format.
	 *
	 * @param string $date Candidate date.
	 * @return bool
	 */
	private function valid_date( $date ) {
		if ( ! is_string( $date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return false;
		}

		$parsed = \DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
		return $parsed && $parsed->format( 'Y-m-d' ) === $date;
	}
}
