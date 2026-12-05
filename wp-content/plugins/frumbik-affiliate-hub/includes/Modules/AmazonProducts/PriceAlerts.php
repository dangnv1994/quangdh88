<?php
/**
 * Amazon price-drop admin alerts (2.5.0)
 *
 * Listens on the frumbik_amazon_price_changed action fired by
 * BackgroundRefresher::record_price_change() and e-mails the admin when a
 * product's price dropped by at least the configured percentage.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts
 * @since 2.5.0
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Core\EmailTemplate;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance\PriceFreshnessGuard;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;

/**
 * Price-drop alert listener.
 */
class PriceAlerts {

	/**
	 * Hook the listener. Called from AmazonProducts::init().
	 */
	public static function init() {
		\add_action( 'frumbik_amazon_price_changed', array( __CLASS__, 'maybe_alert' ), 10, 3 );
	}

	/**
	 * Send an alert when the change is a drop at/above the threshold.
	 *
	 * Runs inside the refresh cron — must never throw.
	 *
	 * @param int     $product_id Database product ID.
	 * @param Product $old        Product state before the refresh.
	 * @param Product $new        Product state after the refresh.
	 */
	public static function maybe_alert( $product_id, $old, $new ) {
		try {
			if ( '1' !== \get_option( Constants::OPTION_AMAZON_PRICE_ALERTS, '0' ) ) {
				return;
			}

			// Only real drops: both prices known and positive. A 0 -> X change
			// is stub enrichment; X -> 0 is availability loss, not a deal.
			$old_price = (float) $old->current_price;
			$new_price = (float) $new->current_price;
			if ( $old_price <= 0 || $new_price <= 0 || $new_price >= $old_price ) {
				return;
			}

			$drop_percent = ( $old_price - $new_price ) / $old_price * 100;
			$threshold    = max( 1, min( 90, (int) \get_option( Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD, 5 ) ) );

			if ( $drop_percent < $threshold ) {
				return;
			}

			// At most one alert per product per day — a volatile product must
			// not turn the refresh cron into a mail cannon. The slot is only
			// consumed once the mail actually went out (see below), so a
			// transient SMTP failure does not silently cost a whole day of
			// alerts for that product.
			$throttle_key = 'frumbik_price_alert_' . (int) $product_id;
			if ( \get_transient( $throttle_key ) ) {
				return;
			}

			$recipient = \get_option( Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT, '' );
			if ( empty( $recipient ) ) {
				$recipient = \get_option( 'admin_email' );
			}

			$title     = $new->title ? $new->title : $new->asin;
			$old_label = PriceFreshnessGuard::format_price( $old_price, $new->currency );
			$new_label = PriceFreshnessGuard::format_price( $new_price, $new->currency );

			/* translators: 1: site name, 2: product title, 3: price drop percentage */
			$subject = sprintf(
				\__( '[%1$s] Price drop: %2$s (-%3$d%%)', 'frumbik-affiliate-hub' ),
				\get_bloginfo( 'name' ),
				$title,
				(int) round( $drop_percent )
			);

			$body = '<table style="width:100%;border-collapse:collapse;margin-bottom:20px;">'
				. EmailTemplate::row( \esc_html( \__( 'Product', 'frumbik-affiliate-hub' ) ), \esc_html( $title ) )
				. EmailTemplate::row( 'ASIN', \esc_html( $new->asin ) . ' (' . \esc_html( $new->marketplace ) . ')' )
				. EmailTemplate::row( \esc_html( \__( 'Previous price', 'frumbik-affiliate-hub' ) ), \esc_html( $old_label ) )
				. EmailTemplate::row(
					\esc_html( \__( 'New price', 'frumbik-affiliate-hub' ) ),
					'<span style="color:#00a32a;font-weight:bold;">' . \esc_html( $new_label ) . '</span> (-' . \esc_html( round( $drop_percent, 1 ) ) . '%)'
				)
				. '</table>'
				. '<p style="color:#50575e;font-size:13px;">'
				. \esc_html( \__( 'A good moment to feature this product or refresh the content that links to it.', 'frumbik-affiliate-hub' ) )
				. '</p>';

			if ( ! empty( $new->affiliate_url ) ) {
				$body .= EmailTemplate::button( $new->affiliate_url, \esc_html( \__( 'View on Amazon', 'frumbik-affiliate-hub' ) ) );
			}

			$sent = EmailTemplate::send(
				$recipient,
				$subject,
				EmailTemplate::wrap( \esc_html( \__( 'Amazon Price Drop Alert', 'frumbik-affiliate-hub' ) ), $body )
			);

			if ( $sent ) {
				\set_transient( $throttle_key, 1, DAY_IN_SECONDS );
			}
		} catch ( \Throwable $e ) {
			// Alerts must never break the refresh cron.
		}
	}
}
