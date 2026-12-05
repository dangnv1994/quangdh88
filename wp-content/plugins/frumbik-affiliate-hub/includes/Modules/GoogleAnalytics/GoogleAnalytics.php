<?php
/**
 * Google Analytics 4 Integration Module
 *
 * Passes GA4 configuration to front-end click trackers via wp_localize_script
 * so affiliate and Amazon product clicks can be sent as GA4 events.
 * Optionally loads gtag.js if the site does not already include it.
 *
 * @package AffiliateHub
 * @subpackage Modules\GoogleAnalytics
 */

namespace Frumbik\AffiliateHub\Modules\GoogleAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\ModuleInterface;

/**
 * Google Analytics 4 integration module.
 */
class GoogleAnalytics implements ModuleInterface {

	/**
	 * Script handle for the core affiliate click tracker.
	 */
	private const HANDLE_AFFILIATE_TRACKER = 'frumbik-tracker';

	/**
	 * Script handle for the Amazon product click tracker.
	 */
	private const HANDLE_AMAZON_TRACKER = 'frumbik-amazon-click-tracker';

	/**
	 * Constructor.
	 */
	public function __construct() {
		// Intentionally empty — hooks registered in init() after is_enabled() check.
	}

	/**
	 * Initialize the module.
	 *
	 * Called by ModuleManager after all modules are instantiated.
	 * Hooks into wp_enqueue_scripts to conditionally inject gtag.js
	 * and pass GA config to both click tracker scripts.
	 *
	 * @return void
	 */
	public function init(): void {
		if ( ! $this->is_enabled() ) {
			return;
		}

		// Optionally load gtag.js if the user does not have GA on the site already.
		\add_action( 'wp_enqueue_scripts', array( $this, 'maybe_inject_gtag' ), 5 );

		// Pass GA config to both click tracker scripts (priority 20 so trackers are already enqueued).
		\add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_ga_config' ), 20 );
	}

	/**
	 * Check if this module is enabled.
	 *
	 * Disabled by default — user must opt-in via settings.
	 *
	 * @return bool
	 */
	public function is_enabled(): bool {
		return '1' === \get_option( Constants::OPTION_GA_ENABLED, '0' );
	}

	/**
	 * Get module information.
	 *
	 * @return array{name: string, slug: string, description: string, version: string, author: string, requires: array<string>}
	 */
	public function get_info(): array {
		return array(
			'name'        => \__( 'Google Analytics 4', 'frumbik-affiliate-hub' ),
			'slug'        => 'google-analytics',
			'description' => \__( 'Send affiliate link and Amazon product click events to Google Analytics 4.', 'frumbik-affiliate-hub' ),
			'version'     => '1.0.0',
			'author'      => 'Frumbik',
			'requires'    => array(),
		);
	}

	/**
	 * Pass GA4 configuration to both click tracker scripts via wp_localize_script.
	 *
	 * The front-end JS reads `frumbikGAConfig` and fires gtag() events
	 * on affiliate / Amazon product link clicks.
	 *
	 * @return void
	 */
	public function enqueue_ga_config(): void {
		$measurement_id = \get_option( Constants::OPTION_GA_MEASUREMENT_ID, '' );

		if ( '' === $measurement_id ) {
			return;
		}

		$event_prefix = \get_option( Constants::OPTION_GA_EVENT_PREFIX, 'afh_' );

		$config = array(
			'enabled'       => true,
			'measurementId' => \sanitize_text_field( $measurement_id ),
			'eventPrefix'   => \sanitize_text_field( $event_prefix ),
		);

		// Attach config to the core affiliate tracker if it is enqueued.
		if ( \wp_script_is( self::HANDLE_AFFILIATE_TRACKER, 'enqueued' ) ||
			 \wp_script_is( self::HANDLE_AFFILIATE_TRACKER, 'registered' ) ) {
			\wp_localize_script( self::HANDLE_AFFILIATE_TRACKER, 'frumbikGAConfig', $config );
		}

		// Attach config to the Amazon click tracker if it is enqueued.
		if ( \wp_script_is( self::HANDLE_AMAZON_TRACKER, 'enqueued' ) ||
			 \wp_script_is( self::HANDLE_AMAZON_TRACKER, 'registered' ) ) {
			\wp_localize_script( self::HANDLE_AMAZON_TRACKER, 'frumbikGAConfig', $config );
		}
	}

	/**
	 * Conditionally inject the gtag.js library and inline config snippet.
	 *
	 * Only loads when the "Load gtag.js" option is enabled AND a valid
	 * Measurement ID is configured. Sites that already load GA via a
	 * theme or another plugin should leave this option disabled.
	 *
	 * @return void
	 */
	public function maybe_inject_gtag(): void {
		if ( '1' !== \get_option( Constants::OPTION_GA_LOAD_GTAG, '0' ) ) {
			return;
		}

		$measurement_id = \get_option( Constants::OPTION_GA_MEASUREMENT_ID, '' );

		if ( '' === $measurement_id ) {
			return;
		}

		$measurement_id = \sanitize_text_field( $measurement_id );

		// Enqueue the gtag.js library from Google (async via native WP strategy param).
		\wp_enqueue_script(
			'frumbik-gtag',
			'https://www.googletagmanager.com/gtag/js?id=' . \rawurlencode( $measurement_id ),
			array(),
			null,
			array(
				'in_footer' => false,
				'strategy'  => 'async',
			)
		);

		// Inline configuration snippet.
		$inline_js = sprintf(
			"window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag('js',new Date());gtag('config',%s);",
			\wp_json_encode( $measurement_id )
		);

		\wp_add_inline_script( 'frumbik-gtag', $inline_js );
	}
}
