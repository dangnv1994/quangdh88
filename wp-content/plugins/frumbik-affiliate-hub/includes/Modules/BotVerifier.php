<?php

namespace Frumbik\AffiliateHub\Modules;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Core\IpHelper;

/**
 * Asynchronous bot IP verification.
 *
 * A User-Agent string is trivial to fake — anyone can claim to be Googlebot.
 * This service verifies (in the background, never on the click hot path)
 * whether a flagged bot click really originates from the crawler's published
 * IP ranges, and conversely flags "browser" clicks coming from known bot IPs.
 *
 * Two layers:
 * 1. Static CIDR ranges of major crawlers (no external calls — WP.org safe),
 *    extendable via the frumbik_bot_ip_ranges filter.
 * 2. Optional forward-confirmed rDNS (gethostbyaddr -> owner domain suffix ->
 *    gethostbyname must return the same IP). DNS lookups can block for
 *    seconds, so this runs only in wp-cron and only when the
 *    frumbik_bot_ip_verify option is enabled ('0' by default).
 *
 * Results are written back to the click rows: bot_name gets a " (verified)"
 * or " (unverified)" suffix shown in Recent Activity.
 *
 * @package AffiliateHub
 * @subpackage Modules
 * @since 2.3.0
 */
class BotVerifier {

	/**
	 * Cron hook name (single events).
	 */
	const CRON_HOOK = 'frumbik_verify_bot';

	/**
	 * Max background verifications per day (safety valve).
	 */
	const DAILY_LIMIT = 50;

	/**
	 * Static IP ranges of major crawlers.
	 *
	 * Sources: published JSON range files (googlebot.json, bingbot.json,
	 * applebot.json, duckduckbot.json) and provider documentation. A static
	 * copy avoids external HTTP calls; extend/refresh via the filter below.
	 *
	 * @return array<string,string[]> Bot name => CIDR list.
	 */
	public static function get_bot_ip_ranges() {
		$ranges = array(
			'Googlebot'   => array( '66.249.64.0/19', '192.178.4.0/22', '34.100.182.96/28', '34.126.244.72/29' ),
			'Bingbot'     => array( '157.55.39.0/24', '207.46.13.0/24', '40.77.167.0/24', '13.66.139.0/24', '52.167.144.0/24', '157.55.32.0/22' ),
			'Baiduspider' => array( '220.181.108.0/24', '116.179.32.0/24', '123.125.71.0/24' ),
			'SeznamBot'   => array( '77.75.72.0/21' ),
			'SemrushBot'  => array( '85.208.96.0/22' ),
			'Applebot'    => array( '17.0.0.0/8' ),
			'DuckDuckBot' => array( '57.152.72.128/32', '20.191.45.212/32', '40.88.21.235/32' ),
			'AhrefsBot'   => array( '54.36.148.0/23', '195.154.122.0/24' ),
			'YandexBot'   => array( '5.45.192.0/18', '5.255.192.0/18', '37.9.64.0/18', '213.180.192.0/19' ),
		);

		/**
		 * Filter the static bot IP ranges used for verification.
		 *
		 * @since 2.3.0
		 *
		 * @param array<string,string[]> $ranges Bot name => CIDR list.
		 */
		return \apply_filters( 'frumbik_bot_ip_ranges', $ranges );
	}

	/**
	 * Bot names that can be verified via forward-confirmed rDNS and the
	 * owner domain suffixes their PTR records must end with.
	 *
	 * @return array<string,string[]>
	 */
	private static function get_rdns_suffixes() {
		return array(
			'Googlebot'   => array( '.googlebot.com', '.google.com', '.googleusercontent.com' ),
			'Bingbot'     => array( '.search.msn.com' ),
			'Baiduspider' => array( '.crawl.baidu.com', '.crawl.baidu.jp' ),
			'SeznamBot'   => array( '.seznam.cz' ),
			'Applebot'    => array( '.applebot.apple.com' ),
			'YandexBot'   => array( '.yandex.ru', '.yandex.net', '.yandex.com' ),
		);
	}

	/**
	 * Schedule a background verification for an IP (deduplicated, capped).
	 *
	 * Called from the click tracker after the row is stored. Cheap: one
	 * transient read in the common (already verified) case.
	 *
	 * @param string $ip     Client IP address.
	 * @param bool   $is_bot Whether the UA was classified as a bot.
	 */
	public static function schedule( $ip, $is_bot ) {
		// Requires the is_bot/bot_name columns (2.6.0 migration marker is set
		// only after the columns are created).
		if ( ! \get_option( 'frumbik_migration_260_done' ) ) {
			return;
		}

		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return;
		}

		// Non-bot UA: only worth verifying when the IP belongs to a known
		// crawler range (a bot pretending to be a browser).
		if ( ! $is_bot && ! self::match_static_ranges( $ip ) ) {
			return;
		}

		// Deduplicate per IP for 7 days.
		if ( \get_transient( 'frumbik_botver_' . md5( $ip ) ) ) {
			return;
		}

		// Daily cap.
		$counter_key = 'frumbik_botver_count_' . gmdate( 'Ymd' );
		$count       = (int) \get_transient( $counter_key );
		if ( $count >= self::DAILY_LIMIT ) {
			return;
		}
		\set_transient( $counter_key, $count + 1, DAY_IN_SECONDS );

		\wp_schedule_single_event( time() + 60, self::CRON_HOOK, array( $ip ) );
	}

	/**
	 * Cron handler: verify one IP and update its click rows.
	 *
	 * @param string $ip IP address to verify.
	 */
	public static function background_verify( $ip ) {
		$ip = (string) $ip;
		if ( '' === $ip || ! filter_var( $ip, FILTER_VALIDATE_IP ) ) {
			return;
		}

		$verified_name = self::match_static_ranges( $ip );

		if ( ! $verified_name && '1' === \get_option( Constants::OPTION_BOT_IP_VERIFY, '0' ) ) {
			$verified_name = self::forward_confirmed_rdns( $ip );
		}

		self::store_result( $ip, $verified_name );

		// Remember the verdict for 7 days (also acts as the dedup marker).
		\set_transient( 'frumbik_botver_' . md5( $ip ), $verified_name ? $verified_name : 'none', 7 * DAY_IN_SECONDS );
	}

	/**
	 * Match the IP against the static crawler ranges.
	 *
	 * @param string $ip IP address.
	 * @return string|false Bot name or false.
	 */
	private static function match_static_ranges( $ip ) {
		foreach ( self::get_bot_ip_ranges() as $name => $ranges ) {
			if ( IpHelper::ip_in_ranges( $ip, $ranges ) ) {
				return $name;
			}
		}

		return false;
	}

	/**
	 * Forward-confirmed reverse DNS verification.
	 *
	 * @param string $ip IP address.
	 * @return string|false Bot name or false.
	 */
	private static function forward_confirmed_rdns( $ip ) {
		$host = @gethostbyaddr( $ip ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS failures are expected and handled.
		if ( ! $host || $host === $ip ) {
			return false;
		}

		$host_lower = strtolower( $host );
		foreach ( self::get_rdns_suffixes() as $name => $suffixes ) {
			foreach ( $suffixes as $suffix ) {
				if ( substr( $host_lower, -strlen( $suffix ) ) === $suffix ) {
					// Forward-confirm: the PTR name must resolve back to the same IP.
					$forward = @gethostbyname( $host ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- DNS failures are expected and handled.
					if ( $forward === $ip ) {
						return $name;
					}

					return false; // Spoofed PTR record.
				}
			}
		}

		return false;
	}

	/**
	 * Write the verification verdict back to recent click rows for this IP.
	 *
	 * @param string       $ip            IP address.
	 * @param string|false $verified_name Verified bot name or false.
	 */
	private static function store_result( $ip, $verified_name ) {
		global $wpdb;

		$table_clicks = $wpdb->prefix . Constants::TABLE_LINK_CLICKS;

		if ( $verified_name ) {
			// Confirmed crawler IP: flag ALL recent rows from it — including
			// ones whose UA pretended to be a normal browser.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Background verification update on custom clicks table.
			$wpdb->query( $wpdb->prepare(
				"UPDATE %i
				 SET is_bot = 1, device_type = 'Bot', bot_name = %s
				 WHERE ip_address = %s
				   AND clicked_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
				   AND bot_name NOT LIKE %s",
				$table_clicks,
				substr( $verified_name . ' (verified)', 0, 50 ),
				$ip,
				'%(verified)%'
			) );
			return;
		}

		// Not confirmed. If the UA claimed to be one of the verifiable
		// crawlers, mark it as a fake.
		$verifiable = array_keys( self::get_rdns_suffixes() );
		$in_list    = implode( ',', array_fill( 0, count( $verifiable ), '%s' ) );

		// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $in_list is a placeholder list built above.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Background verification update on custom clicks table.
		$wpdb->query( $wpdb->prepare(
			"UPDATE %i
			 SET bot_name = CONCAT(bot_name, ' (unverified)')
			 WHERE ip_address = %s
			   AND is_bot = 1
			   AND clicked_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
			   AND bot_name IN ( $in_list )",
			array_merge( array( $table_clicks, $ip ), $verifiable )
		) );
		// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
