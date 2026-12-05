<?php
/**
 * Google Analytics 4 Integration Settings Section
 *
 * Renders GA4 settings within the Analytics tab.
 *
 * @package AffiliateHub
 * @subpackage Admin\Settings
 * @since 2.0.0
 */

namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

/**
 * GoogleAnalyticsSection renders and saves GA4 integration settings.
 */
class GoogleAnalyticsSection {

	/**
	 * Render the GA4 settings section.
	 *
	 * @return void
	 */
	public function render(): void {
		$enabled        = \get_option( Constants::OPTION_GA_ENABLED, '0' );
		$measurement_id = \get_option( Constants::OPTION_GA_MEASUREMENT_ID, '' );
		$load_gtag      = \get_option( Constants::OPTION_GA_LOAD_GTAG, '0' );
		$event_prefix   = \get_option( Constants::OPTION_GA_EVENT_PREFIX, 'afh_' );
		$api_secret     = (string) \get_option( Constants::OPTION_GA_API_SECRET, '' );
		?>

		<h3><?php \esc_html_e( 'Google Analytics 4 Integration', 'frumbik-affiliate-hub' ); ?></h3>

		<div class="notice notice-info inline" style="margin: 10px 0 20px;">
			<p>
				<?php \esc_html_e( 'Send affiliate click events to your existing GA4 installation. This does NOT replace the built-in click tracking above — it sends duplicate events to GA4 so you can analyze affiliate performance alongside your other website analytics.', 'frumbik-affiliate-hub' ); ?>
			</p>
		</div>

		<?php if ( '1' === $enabled && '' === $measurement_id ) : ?>
			<div class="notice notice-warning inline" style="margin: 10px 0 20px;">
				<p>
					<strong><?php \esc_html_e( 'GA4 events will not fire:', 'frumbik-affiliate-hub' ); ?></strong>
					<?php \esc_html_e( 'the integration is enabled but no Measurement ID is configured.', 'frumbik-affiliate-hub' ); ?>
				</p>
			</div>
		<?php endif; ?>

		<?php if ( '1' === $enabled && ! \get_option( Constants::OPTION_ENABLE_STATS, '0' ) ) : ?>
			<div class="notice notice-warning inline" style="margin: 10px 0 20px;">
				<p>
					<strong><?php \esc_html_e( 'Click Tracking is disabled:', 'frumbik-affiliate-hub' ); ?></strong>
					<?php \esc_html_e( 'on-page GA4 click events require the Click Tracking module (it loads the tracking script). Server-side events via the Measurement Protocol API secret below work independently.', 'frumbik-affiliate-hub' ); ?>
				</p>
			</div>
		<?php endif; ?>

		<table class="form-table" role="presentation">
			<tbody>

				<!-- Enable GA4 Integration -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_GA_ENABLED ); ?>">
							<?php \esc_html_e( 'Enable GA4 Integration', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<fieldset>
							<legend class="screen-reader-text">
								<span><?php \esc_html_e( 'Enable GA4 Integration', 'frumbik-affiliate-hub' ); ?></span>
							</legend>
							<label for="<?php echo \esc_attr( Constants::OPTION_GA_ENABLED ); ?>">
								<input name="<?php echo \esc_attr( Constants::OPTION_GA_ENABLED ); ?>"
									   type="checkbox"
									   id="<?php echo \esc_attr( Constants::OPTION_GA_ENABLED ); ?>"
									   value="1"
									   <?php \checked( $enabled, '1' ); ?> />
								<?php \esc_html_e( 'Send affiliate click events to Google Analytics 4', 'frumbik-affiliate-hub' ); ?>
							</label>
							<p class="description">
								<?php \esc_html_e( 'Requires a GA4 property. Events are sent via the gtag() JavaScript API.', 'frumbik-affiliate-hub' ); ?>
							</p>
						</fieldset>
					</td>
				</tr>

				<!-- Measurement ID -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_GA_MEASUREMENT_ID ); ?>">
							<?php \esc_html_e( 'Measurement ID', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_GA_MEASUREMENT_ID ); ?>"
							   type="text"
							   id="<?php echo \esc_attr( Constants::OPTION_GA_MEASUREMENT_ID ); ?>"
							   value="<?php echo \esc_attr( $measurement_id ); ?>"
							   class="regular-text"
							   placeholder="G-XXXXXXXXXX"
							   pattern="G-[A-Z0-9]{6,12}" />
						<p class="description">
							<?php \esc_html_e( 'Your GA4 Measurement ID (e.g. G-XXXXXXXXXX). Find it in GA4 Admin > Data Streams.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Measurement Protocol API Secret (server-side events) -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_GA_API_SECRET ); ?>">
							<?php \esc_html_e( 'Measurement Protocol API Secret', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_GA_API_SECRET ); ?>"
							   type="password"
							   id="<?php echo \esc_attr( Constants::OPTION_GA_API_SECRET ); ?>"
							   value=""
							   class="regular-text"
							   autocomplete="new-password"
							   placeholder="<?php echo '' !== $api_secret ? \esc_attr__( '•••••••• (configured — leave blank to keep)', 'frumbik-affiliate-hub' ) : ''; ?>" />
						<?php if ( '' !== $api_secret ) : ?>
							<label style="display: block; margin-top: 6px;">
								<input type="checkbox" name="<?php echo \esc_attr( Constants::OPTION_GA_API_SECRET ); ?>_clear" value="1" />
								<?php \esc_html_e( 'Remove the stored API secret', 'frumbik-affiliate-hub' ); ?>
							</label>
						<?php endif; ?>
						<p class="description">
							<?php \esc_html_e( 'Enables SERVER-SIDE events for clicks that never pass through your pages (direct entries to your /go/ links from e-mails, social media, QR codes). Without it, those clicks are invisible to GA4. Create the secret in GA4 Admin > Data Streams > your stream > Measurement Protocol API secrets. The secret never leaves the server.', 'frumbik-affiliate-hub' ); ?>
						</p>
						<p class="description">
							<?php \esc_html_e( 'On-page clicks keep using the JavaScript tracker (no double counting: on-site clicks are sent client-side, off-site clicks server-side).', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Load gtag.js -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_GA_LOAD_GTAG ); ?>">
							<?php \esc_html_e( 'Load gtag.js', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<fieldset>
							<legend class="screen-reader-text">
								<span><?php \esc_html_e( 'Load gtag.js', 'frumbik-affiliate-hub' ); ?></span>
							</legend>
							<label for="<?php echo \esc_attr( Constants::OPTION_GA_LOAD_GTAG ); ?>">
								<input name="<?php echo \esc_attr( Constants::OPTION_GA_LOAD_GTAG ); ?>"
									   type="checkbox"
									   id="<?php echo \esc_attr( Constants::OPTION_GA_LOAD_GTAG ); ?>"
									   value="1"
									   <?php \checked( $load_gtag, '1' ); ?> />
								<?php \esc_html_e( 'Let this plugin load the gtag.js script', 'frumbik-affiliate-hub' ); ?>
							</label>
							<p class="description" style="color: #d63638;">
								<strong><?php \esc_html_e( 'Warning:', 'frumbik-affiliate-hub' ); ?></strong>
								<?php \esc_html_e( 'Leave OFF if your theme, another plugin, or Google Tag Manager already loads gtag.js. Enabling this when gtag.js is already present will cause duplicate page views.', 'frumbik-affiliate-hub' ); ?>
							</p>
						</fieldset>
					</td>
				</tr>

				<!-- Event Prefix -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_GA_EVENT_PREFIX ); ?>">
							<?php \esc_html_e( 'Event Prefix', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_GA_EVENT_PREFIX ); ?>"
							   type="text"
							   id="<?php echo \esc_attr( Constants::OPTION_GA_EVENT_PREFIX ); ?>"
							   value="<?php echo \esc_attr( $event_prefix ); ?>"
							   class="regular-text"
							   placeholder="afh_"
							   pattern="[a-z0-9_]+" />
						<p class="description">
							<?php \esc_html_e( 'Prefix for all GA4 event names (lowercase, numbers, underscores only). Default: afh_', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Events Reference (read-only) -->
				<tr>
					<th scope="row">
						<?php \esc_html_e( 'Events Sent', 'frumbik-affiliate-hub' ); ?>
					</th>
					<td>
						<div style="background: #f6f7f7; border: 1px solid #c3c4c7; border-radius: 4px; padding: 12px 16px; max-width: 600px;">
							<p style="margin-top: 0;">
								<strong><code><?php echo \esc_html( $event_prefix ); ?>affiliate_click</code></strong>
								— <?php \esc_html_e( 'Fired when a visitor clicks any affiliate redirect link.', 'frumbik-affiliate-hub' ); ?>
							</p>
							<ul style="margin-left: 16px; list-style: disc;">
								<li><code>event_category</code> — <em>affiliate</em></li>
								<li><code>link_slug</code> — <?php \esc_html_e( 'The link slug (e.g. "my-product")', 'frumbik-affiliate-hub' ); ?></li>
								<li><code>link_url</code> — <?php \esc_html_e( 'Full redirect URL', 'frumbik-affiliate-hub' ); ?></li>
								<li><code>page_url</code> — <?php \esc_html_e( 'Page where the click occurred', 'frumbik-affiliate-hub' ); ?></li>
							</ul>
							<hr style="border: 0; border-top: 1px solid #dcdcde; margin: 12px 0;" />
							<p style="margin-bottom: 0;">
								<strong><code><?php echo \esc_html( $event_prefix ); ?>amazon_click</code></strong>
								— <?php \esc_html_e( 'Fired when a visitor clicks an Amazon product link.', 'frumbik-affiliate-hub' ); ?>
							</p>
							<ul style="margin-left: 16px; list-style: disc; margin-bottom: 0;">
								<li><code>event_category</code> — <em>affiliate</em></li>
								<li><code>asin</code> — <?php \esc_html_e( 'Amazon Standard Identification Number', 'frumbik-affiliate-hub' ); ?></li>
								<li><code>marketplace</code> — <?php \esc_html_e( 'Amazon marketplace (e.g. "US", "DE")', 'frumbik-affiliate-hub' ); ?></li>
								<li><code>display_type</code> — <?php \esc_html_e( 'Product block type', 'frumbik-affiliate-hub' ); ?></li>
								<li><code>page_url</code> — <?php \esc_html_e( 'Page where the click occurred', 'frumbik-affiliate-hub' ); ?></li>
							</ul>
						</div>
					</td>
				</tr>

			</tbody>
		</table>
		<?php
	}

	/**
	 * Save GA4 settings from POST data.
	 *
	 * Called by AnalyticsTab::save().
	 *
	 * @return void
	 */
	public function save(): void {
		// Enable GA4 Integration (checkbox).
		if ( isset( $_POST[ Constants::OPTION_GA_ENABLED ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by AnalyticsTab::save().
			\update_option( Constants::OPTION_GA_ENABLED, '1' );
		} else {
			\update_option( Constants::OPTION_GA_ENABLED, '0' );
		}

		// Measurement ID — validate G-XXXXXXXXXX format.
		if ( isset( $_POST[ Constants::OPTION_GA_MEASUREMENT_ID ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_id = \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_GA_MEASUREMENT_ID ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_id = \strtoupper( \trim( $raw_id ) );

			if ( '' === $raw_id || \preg_match( '/^G-[A-Z0-9]{6,12}$/', $raw_id ) ) {
				\update_option( Constants::OPTION_GA_MEASUREMENT_ID, $raw_id );
			} else {
				\add_settings_error(
					'frumbik_ga_measurement_id',
					'invalid_measurement_id',
					\__( 'Invalid GA4 Measurement ID format. Expected G-XXXXXXXXXX.', 'frumbik-affiliate-hub' ),
					'error'
				);
			}
		}

		// Measurement Protocol API secret — masked field: empty input keeps the
		// stored value, the "clear" checkbox removes it. Never echoed back.
		if ( isset( $_POST[ Constants::OPTION_GA_API_SECRET . '_clear' ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified by AnalyticsTab::save().
			\update_option( Constants::OPTION_GA_API_SECRET, '', false );
		} elseif ( isset( $_POST[ Constants::OPTION_GA_API_SECRET ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_secret = \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_GA_API_SECRET ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			if ( '' !== $raw_secret ) {
				\update_option( Constants::OPTION_GA_API_SECRET, $raw_secret, false );
			}
		}

		// Load gtag.js (checkbox).
		if ( isset( $_POST[ Constants::OPTION_GA_LOAD_GTAG ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			\update_option( Constants::OPTION_GA_LOAD_GTAG, '1' );
		} else {
			\update_option( Constants::OPTION_GA_LOAD_GTAG, '0' );
		}

		// Event Prefix — lowercase alphanumeric + underscore, must end with underscore.
		if ( isset( $_POST[ Constants::OPTION_GA_EVENT_PREFIX ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_prefix = \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_GA_EVENT_PREFIX ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing
			$raw_prefix = \strtolower( \trim( $raw_prefix ) );
			// Strip anything that isn't lowercase, digits, or underscore.
			$raw_prefix = \preg_replace( '/[^a-z0-9_]/', '', $raw_prefix );

			if ( '' === $raw_prefix ) {
				$raw_prefix = 'afh_';
			}
			// Ensure trailing underscore for clean event names.
			if ( '_' !== \substr( $raw_prefix, -1 ) ) {
				$raw_prefix .= '_';
			}
			\update_option( Constants::OPTION_GA_EVENT_PREFIX, $raw_prefix );
		}
	}
}
