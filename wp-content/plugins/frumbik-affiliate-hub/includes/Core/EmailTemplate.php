<?php
/**
 * Shared HTML e-mail template
 *
 * Extracted from LinkScanner::send_scan_notification_email (2.5.0) so the
 * scanner report, the Amazon price-drop alerts and the weekly analytics
 * report all share one visual wrapper and one sending path.
 *
 * @package AffiliateHub
 * @subpackage Core
 * @since 2.5.0
 */

namespace Frumbik\AffiliateHub\Core;

if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Builds and sends the plugin's HTML e-mails.
 */
class EmailTemplate {

	/**
	 * Wrap pre-escaped body HTML in the plugin's e-mail chrome.
	 *
	 * IMPORTANT: $title and $body_html must already be escaped by the caller
	 * ($body_html is raw HTML by design — passing it through esc_html here
	 * would destroy the markup, and double-escaping titles was a latent bug
	 * in the original scanner e-mail).
	 *
	 * @param string $title       Header bar title (pre-escaped plain text).
	 * @param string $body_html   Inner content HTML (pre-escaped by caller).
	 * @param string $footer_html Optional extra footer line HTML (pre-escaped),
	 *                            e.g. an unsubscribe/settings link.
	 * @return string Full HTML document.
	 */
	public static function wrap( $title, $body_html, $footer_html = '' ) {
		$footer = \esc_html( \__( 'This email was sent by the Frumbik Affiliate Hub plugin.', 'frumbik-affiliate-hub' ) );
		if ( '' !== $footer_html ) {
			$footer .= '<br>' . $footer_html;
		}

		return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="margin:0;padding:0;font-family:-apple-system,BlinkMacSystemFont,\'Segoe UI\',Roboto,sans-serif;background:#f0f0f1;">'
			. '<div style="max-width:600px;margin:20px auto;background:#fff;border:1px solid #c3c4c7;border-radius:4px;">'
			. '<div style="background:#2271b1;padding:20px 24px;border-radius:4px 4px 0 0;">'
			. '<h1 style="margin:0;color:#fff;font-size:18px;">' . $title . '</h1>'
			. '</div>'
			. '<div style="padding:24px;">'
			. $body_html
			. '</div>'
			. '<div style="padding:16px 24px;background:#f6f7f7;border-top:1px solid #c3c4c7;font-size:12px;color:#50575e;border-radius:0 0 4px 4px;">'
			. $footer
			. '</div>'
			. '</div></body></html>';
	}

	/**
	 * A key/value summary table row (matches the scanner e-mail style).
	 *
	 * @param string $label      Pre-escaped label.
	 * @param string $value_html Pre-escaped value HTML (may carry inline styles).
	 * @return string
	 */
	public static function row( $label, $value_html ) {
		return '<tr><td style="padding:6px 0;color:#50575e;"><strong>' . $label . ':</strong></td>'
			. '<td style="padding:6px 0;">' . $value_html . '</td></tr>';
	}

	/**
	 * A primary call-to-action button.
	 *
	 * @param string $url   Target URL (will be esc_url'd here).
	 * @param string $label Pre-escaped button label.
	 * @return string
	 */
	public static function button( $url, $label ) {
		return '<p style="margin-top:24px;"><a href="' . \esc_url( $url ) . '" style="display:inline-block;padding:8px 16px;background:#2271b1;color:#fff;text-decoration:none;border-radius:3px;font-size:13px;">'
			. $label
			. '</a></p>';
	}

	/**
	 * Send an HTML e-mail with the plugin's content-type/from-name filters.
	 *
	 * The add_filter/remove_filter sandwich uses the same closure instances
	 * so parallel wp_mail calls elsewhere are unaffected.
	 *
	 * @param string $recipient Recipient e-mail (validated here).
	 * @param string $subject   Subject line (plain text).
	 * @param string $body_html Full HTML document (use wrap()).
	 * @return bool Whether wp_mail reported success.
	 */
	public static function send( $recipient, $subject, $body_html ) {
		if ( ! \is_email( $recipient ) ) {
			return false;
		}

		$set_html = function () {
			return 'text/html';
		};
		$set_from_name = function () {
			return 'Frumbik Affiliate Hub';
		};

		\add_filter( 'wp_mail_content_type', $set_html );
		\add_filter( 'wp_mail_from_name', $set_from_name );

		try {
			$sent = \wp_mail( $recipient, $subject, $body_html );
		} finally {
			// try/finally, not a plain sequence: wp_mail() only catches
			// PHPMailer exceptions, so a throwing SMTP plugin or a fatal in
			// another wp_mail filter would leave these attached and force
			// every later mail in the process to text/html from our name.
			\remove_filter( 'wp_mail_content_type', $set_html );
			\remove_filter( 'wp_mail_from_name', $set_from_name );
		}

		return (bool) $sent;
	}
}
