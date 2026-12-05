<?php
/**
 * Weekly analytics e-mail report (2.5.0)
 *
 * A WP-Cron driven digest: clicks last 7 days vs the previous 7 days,
 * top 10 links, bot share and broken links from the latest scan. Opt-in
 * via the Analytics settings tab; scheduling follows the Link Scanner
 * autoscan day/hour idiom.
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.5.0
 */

namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Builds, schedules and sends the weekly report.
 */
class WeeklyReport {

	const CRON_HOOK = 'frumbik_weekly_report';

	/**
	 * (Re)schedule the weekly cron from the saved options.
	 *
	 * Clears first, so a settings change always moves the event. Mirrors
	 * the autoscan scheduling idiom (site timezone, ISO day 1-7).
	 */
	public static function reschedule() {
		\wp_clear_scheduled_hook( self::CRON_HOOK );

		if ( '1' !== \get_option( Constants::OPTION_WEEKLY_REPORT_ENABLED, '0' ) ) {
			return;
		}

		$report_day  = \max( 1, \min( 7, (int) \get_option( Constants::OPTION_WEEKLY_REPORT_DAY, 1 ) ) );
		$report_hour = \max( 0, \min( 23, (int) \get_option( Constants::OPTION_WEEKLY_REPORT_HOUR, 8 ) ) );

		$tz        = \wp_timezone();
		$now       = new \DateTimeImmutable( 'now', $tz );
		$candidate = $now->setTime( $report_hour, 0, 0 );

		$current_day = (int) $candidate->format( 'N' );
		$diff        = $report_day - $current_day;
		if ( $diff < 0 ) {
			$diff += 7;
		}
		$candidate = $candidate->modify( "+{$diff} days" );

		if ( $candidate <= $now ) {
			$candidate = $candidate->modify( '+7 days' );
		}

		\wp_schedule_event( $candidate->getTimestamp(), 'weekly', self::CRON_HOOK );
	}

	/**
	 * Self-heal: make sure the cron exists when the report is enabled.
	 * Cheap (one cron-array lookup) — called from Plugin::init on 'init'.
	 */
	public static function maybe_schedule() {
		if ( '1' === \get_option( Constants::OPTION_WEEKLY_REPORT_ENABLED, '0' )
			&& ! \wp_next_scheduled( self::CRON_HOOK ) ) {
			self::reschedule();
		}
	}

	/**
	 * Cron callback: build and send the digest.
	 */
	public static function handle() {
		try {
			if ( '1' !== \get_option( Constants::OPTION_WEEKLY_REPORT_ENABLED, '0' ) ) {
				return;
			}

			$recipient = \get_option( Constants::OPTION_WEEKLY_REPORT_RECIPIENT, '' );
			if ( empty( $recipient ) ) {
				$recipient = \get_option( 'admin_email' );
			}

			$stats = new \Frumbik\AffiliateHub\Controllers\StatsController();

			// Both windows END YESTERDAY: today is still in progress, and
			// including its partial hours against a complete previous week
			// would bias every trend downward (at the 08:00 default by ~9.5%,
			// at midnight by ~14%) even on perfectly flat traffic.
			// The pipe format gives inclusive whole-day ranges in site time.
			$today      = new \DateTimeImmutable( 'now', \wp_timezone() );
			$cur_range  = $today->modify( '-7 days' )->format( 'Y-m-d' ) . '|' . $today->modify( '-1 day' )->format( 'Y-m-d' );
			$prev_range = $today->modify( '-14 days' )->format( 'Y-m-d' ) . '|' . $today->modify( '-8 days' )->format( 'Y-m-d' );

			$current  = $stats->get_dashboard_stats( $cur_range );
			$previous = $stats->get_dashboard_stats( $prev_range );
			$top      = $stats->get_top_links( $cur_range, 10 );

			$cur_clicks  = (int) ( $current['total_clicks'] ?? 0 );
			$prev_clicks = (int) ( $previous['total_clicks'] ?? 0 );

			$trend_html = '';
			if ( $prev_clicks > 0 ) {
				$trend    = round( ( $cur_clicks - $prev_clicks ) / $prev_clicks * 100, 1 );
				$trend_up = $trend >= 0;
				$trend_html = ' <span style="color:' . ( $trend_up ? '#00a32a' : '#d63638' ) . ';font-weight:bold;">('
					. ( $trend_up ? '+' : '' ) . \esc_html( $trend ) . '%)</span>';
			}

			list( $cur_start, $cur_end ) = explode( '|', $cur_range );
			$bot_share_html              = self::bot_share_html( $cur_start, $cur_end );

			// --- Compose body ------------------------------------------------
			$date_fmt   = \get_option( 'date_format' );
			$period_txt = \date_i18n( $date_fmt, strtotime( $cur_start ) ) . ' – ' . \date_i18n( $date_fmt, strtotime( $cur_end ) );

			$body = '<table style="width:100%;border-collapse:collapse;margin-bottom:20px;">'
				. EmailTemplate::row(
					\esc_html( \__( 'Period', 'frumbik-affiliate-hub' ) ),
					\esc_html( $period_txt )
				)
				. EmailTemplate::row(
					\esc_html( \__( 'Clicks', 'frumbik-affiliate-hub' ) ),
					'<strong>' . \esc_html( \number_format_i18n( $cur_clicks ) ) . '</strong>' . $trend_html
					. ' <span style="color:#646970;font-size:12px;">' . \esc_html( \__( 'vs previous week', 'frumbik-affiliate-hub' ) ) . '</span>'
				)
				. EmailTemplate::row(
					\esc_html( \__( 'Unique clicks', 'frumbik-affiliate-hub' ) ),
					\esc_html( \number_format_i18n( (int) ( $current['unique_clicks'] ?? 0 ) ) )
				)
				. EmailTemplate::row(
					\esc_html( \__( 'Active links', 'frumbik-affiliate-hub' ) ),
					\esc_html( \number_format_i18n( (int) ( $current['active_links'] ?? 0 ) ) )
				);

			if ( '' !== $bot_share_html ) {
				$body .= EmailTemplate::row( \esc_html( \__( 'Bot traffic share', 'frumbik-affiliate-hub' ) ), $bot_share_html );
			}

			$broken = self::broken_links_summary();
			if ( null !== $broken ) {
				$body .= EmailTemplate::row(
					\esc_html( \__( 'Broken links (last scan)', 'frumbik-affiliate-hub' ) ),
					'<span style="color:' . ( $broken > 0 ? '#d63638' : '#00a32a' ) . ';font-weight:bold;">' . \esc_html( $broken ) . '</span>'
				);
			}

			$body .= '</table>';

			if ( ! empty( $top ) ) {
				$body .= '<h3 style="margin:20px 0 10px;font-size:14px;color:#1d2327;">' . \esc_html( \__( 'Top links this week', 'frumbik-affiliate-hub' ) ) . '</h3>'
					. '<table style="width:100%;border-collapse:collapse;font-size:13px;">'
					. '<thead><tr style="background:#f6f7f7;">'
					. '<th style="padding:8px 12px;text-align:left;border-bottom:2px solid #c3c4c7;">' . \esc_html( \__( 'Link', 'frumbik-affiliate-hub' ) ) . '</th>'
					. '<th style="padding:8px 12px;text-align:right;border-bottom:2px solid #c3c4c7;">' . \esc_html( \__( 'Clicks', 'frumbik-affiliate-hub' ) ) . '</th>'
					. '<th style="padding:8px 12px;text-align:right;border-bottom:2px solid #c3c4c7;">' . \esc_html( \__( 'Unique', 'frumbik-affiliate-hub' ) ) . '</th>'
					. '</tr></thead><tbody>';

				foreach ( $top as $link ) {
					$body .= '<tr>'
						. '<td style="padding:8px 12px;border-bottom:1px solid #e5e5e5;">' . \esc_html( $link['post_title'] ?? '' ) . '</td>'
						. '<td style="padding:8px 12px;border-bottom:1px solid #e5e5e5;text-align:right;">' . \esc_html( \number_format_i18n( (int) ( $link['total_clicks'] ?? 0 ) ) ) . '</td>'
						. '<td style="padding:8px 12px;border-bottom:1px solid #e5e5e5;text-align:right;">' . \esc_html( \number_format_i18n( (int) ( $link['unique_clicks'] ?? 0 ) ) ) . '</td>'
						. '</tr>';
				}

				$body .= '</tbody></table>';
			}

			$body .= EmailTemplate::button(
				\admin_url( 'admin.php?page=frumbik-analytics' ),
				\esc_html( \__( 'Open Analytics Dashboard', 'frumbik-affiliate-hub' ) )
			);

			/* translators: %s: site name */
			$subject = sprintf( \__( '[%s] Weekly affiliate report', 'frumbik-affiliate-hub' ), \get_bloginfo( 'name' ) );

			EmailTemplate::send(
				$recipient,
				$subject,
				EmailTemplate::wrap( \esc_html( \__( 'Weekly Affiliate Report', 'frumbik-affiliate-hub' ) ), $body )
			);
		} catch ( \Throwable $e ) {
			// The report must never take down wp-cron.
		}
	}

	/**
	 * Bot share of clicks in the last N days, as pre-escaped HTML.
	 *
	 * StatsController bakes bot exclusion into every aggregate, so this is
	 * the one number needing a direct query. Gated on the 2.6.0 marker
	 * (guarantees the is_bot column exists).
	 *
	 * @param string $start_date Window start, 'Y-m-d' in site time.
	 * @param string $end_date   Window end (inclusive), 'Y-m-d' in site time.
	 * @return string '' when unavailable.
	 */
	private static function bot_share_html( $start_date, $end_date ) {
		if ( ! \get_option( 'frumbik_migration_260_done' ) ) {
			return '';
		}

		global $wpdb;
		$table = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

		// Explicit site-local bounds, not DATE_SUB(NOW()): clicked_at is
		// written with current_time('mysql') (site timezone) while MySQL's
		// NOW() is server time — on any site not running UTC the two disagree
		// and this number would cover a different week than the rest of the
		// digest. Bounded range also lets the clicked_at index work.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Weekly cron aggregate, one query per week.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COUNT(*) AS total, SUM(is_bot = 1) AS bots FROM %i WHERE clicked_at BETWEEN %s AND %s',
				$table,
				$start_date . ' 00:00:00',
				$end_date . ' 23:59:59'
			),
			ARRAY_A
		);

		if ( empty( $row ) || (int) $row['total'] === 0 ) {
			return '';
		}

		$share = round( 100 * (int) $row['bots'] / (int) $row['total'], 1 );
		return \esc_html( $share ) . '%';
	}

	/**
	 * Broken-link count from the latest scan, or null when unavailable.
	 *
	 * @return int|null
	 */
	private static function broken_links_summary() {
		try {
			if ( ! \class_exists( '\Frumbik\AffiliateHub\Modules\LinkScanner\DB' ) ) {
				return null;
			}
			$db = new \Frumbik\AffiliateHub\Modules\LinkScanner\DB();

			// Latest FINISHED AFFILIATE scan: get_latest_scan() would happily
			// return a queued/running scan (0 broken links reads as "all
			// clear") or a content scan, which is a different subject than
			// the affiliate digest around it.
			$scan = $db->get_latest_finished_scan( 'affiliate' );
			if ( ! $scan || empty( $scan->id ) ) {
				return null;
			}

			// COUNT(*) on the same status set + ignored filter the e-mail list
			// uses — no row materialisation, no silent cap.
			return $db->count_broken_links( (int) $scan->id );
		} catch ( \Throwable $e ) {
			return null;
		}
	}
}
