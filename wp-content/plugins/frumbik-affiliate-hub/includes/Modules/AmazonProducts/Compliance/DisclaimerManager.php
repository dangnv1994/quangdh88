<?php
/**
 * Disclaimer Manager
 *
 * Auto-inserts Amazon Associates and FTC affiliate disclosure on posts
 * that contain Amazon product content (shortcodes, blocks, or rendered HTML).
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Compliance
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Manages automatic disclaimer insertion on front-end content.
 */
class DisclaimerManager {

	/**
	 * Default Amazon Associates disclosure text.
	 *
	 * @var string
	 */
	const DEFAULT_AMAZON_DISCLOSURE = 'As an Amazon Associate, I earn from qualifying purchases.';

	/**
	 * Default FTC affiliate disclosure text.
	 *
	 * @var string
	 */
	const DEFAULT_FTC_DISCLOSURE = 'This post contains affiliate links.';

	/**
	 * Register the content filter.
	 *
	 * @return void
	 */
	public function init(): void {
		\add_filter( 'the_content', array( $this, 'maybe_insert_disclaimer' ), 99 );
	}

	/**
	 * Conditionally insert a disclaimer into post content.
	 *
	 * Checks:
	 * 1. Must be singular, front-end, non-AJAX context.
	 * 2. Auto-disclaimer must be enabled in settings.
	 * 3. Content must contain Amazon product output.
	 * 4. Disclaimer must not already be present.
	 *
	 * @param string $content The post content.
	 * @return string Modified content with disclaimer appended/prepended, or original content.
	 */
	public function maybe_insert_disclaimer( string $content ): string {
		// Only on singular front-end pages, not in admin or AJAX.
		if ( ! \is_singular() || \is_admin() || \wp_doing_ajax() ) {
			return $content;
		}

		// Check if auto-disclaimer is enabled.
		$settings = $this->get_settings();

		if ( ! $settings['auto_disclaimer'] ) {
			return $content;
		}

		// Check if content contains Amazon product output.
		if ( ! $this->has_amazon_content( $content ) ) {
			return $content;
		}

		// Avoid double-insertion.
		if ( $this->has_disclaimer( $content ) ) {
			return $content;
		}

		$disclaimer_html = $this->build_disclaimer_html( $settings );

		if ( 'before' === $settings['position'] ) {
			return $disclaimer_html . $content;
		}

		return $content . $disclaimer_html;
	}

	/**
	 * Check if the content already contains a disclaimer.
	 *
	 * Looks for the disclaimer wrapper class or the exact disclosure text.
	 *
	 * @param string $content The post content.
	 * @return bool True if a disclaimer is already present.
	 */
	public function has_disclaimer( string $content ): bool {
		// Check for our wrapper element.
		if ( false !== \strpos( $content, 'afh-amazon-disclaimer' ) ) {
			return true;
		}

		// Also check for the raw disclosure text in case it was manually added.
		$settings = $this->get_settings();
		$amazon_text = $settings['amazon_disclosure'];

		if ( '' !== $amazon_text && false !== \strpos( $content, $amazon_text ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Detect Amazon product content in a post.
	 *
	 * Checks for:
	 * - AFH Amazon shortcodes: [afh_product], [afh_comparison], [afh_bestsellers]
	 * - Gutenberg blocks: <!-- wp:frumbik-affiliate-hub/amazon-* -->
	 * - Rendered product HTML: data-afh-amazon-track or afh-product-box class
	 *
	 * @param string $content The post content (may contain raw shortcodes or rendered HTML).
	 * @return bool True if Amazon content is detected.
	 */
	public function has_amazon_content( string $content ): bool {
		// Shortcode patterns.
		if ( \preg_match( '/\[afh_(product|product_link|comparison|bestsellers)[\s\]\/]/', $content ) ) {
			return true;
		}

		// Gutenberg block patterns.
		if ( \preg_match( '/<!-- wp:frumbik-affiliate-hub\/amazon-/', $content ) ) {
			return true;
		}

		// Rendered output patterns (after shortcode/block processing).
		if ( false !== \strpos( $content, 'data-afh-amazon-track' ) ) {
			return true;
		}

		if ( false !== \strpos( $content, 'afh-product-box' ) ) {
			return true;
		}

		return false;
	}

	/**
	 * Build the disclaimer HTML block.
	 *
	 * @param array|null $settings Optional pre-fetched settings. Fetched if null.
	 * @return string Escaped HTML disclaimer block.
	 */
	public function build_disclaimer_html( ?array $settings = null ): string {
		if ( null === $settings ) {
			$settings = $this->get_settings();
		}

		$amazon_text = $settings['amazon_disclosure'];
		$ftc_text    = $settings['ftc_text'];

		$html = '<div class="afh-amazon-disclaimer" role="note" aria-label="' . \esc_attr__( 'Affiliate disclosure', 'frumbik-affiliate-hub' ) . '">';

		if ( '' !== $amazon_text ) {
			$html .= '<p class="afh-amazon-disclaimer__text">' . \esc_html( $amazon_text ) . '</p>';
		}

		if ( '' !== $ftc_text ) {
			$html .= '<p class="afh-amazon-disclaimer__ftc">' . \esc_html( $ftc_text ) . '</p>';
		}

		$html .= '</div>';

		return $html;
	}

	/**
	 * Read all disclaimer-related settings with defaults.
	 *
	 * @return array{
	 *     auto_disclaimer: bool,
	 *     position: string,
	 *     amazon_disclosure: string,
	 *     ftc_text: string
	 * }
	 */
	public function get_settings(): array {
		return array(
			'auto_disclaimer'  => '1' === \get_option( Constants::OPTION_AMAZON_AUTO_DISCLAIMER, '1' ),
			'position'         => \get_option( Constants::OPTION_AMAZON_DISCLAIMER_POSITION, 'after' ),
			'amazon_disclosure' => \get_option( Constants::OPTION_AMAZON_DISCLOSURE_TEXT, self::DEFAULT_AMAZON_DISCLOSURE ),
			'ftc_text'         => \get_option( Constants::OPTION_AMAZON_FTC_TEXT, self::DEFAULT_FTC_DISCLOSURE ),
		);
	}
}
