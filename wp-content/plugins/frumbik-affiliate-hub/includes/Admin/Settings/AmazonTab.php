<?php
/**
 * Amazon Products Settings Tab
 *
 * Settings tab for the Amazon Products module with 7 sections:
 * Module Enable, API Configuration, Marketplace, Cache, Display, Compliance, Advanced.
 *
 * @package AffiliateHub
 * @subpackage Admin\Settings
 */

namespace Frumbik\AffiliateHub\Admin\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\CredentialEncryptor;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;

class AmazonTab {

	/**
	 * CredentialEncryptor instance.
	 *
	 * @var CredentialEncryptor
	 */
	private $encryptor;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->encryptor = new CredentialEncryptor();
		\add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
	}

	/**
	 * Enqueue admin scripts for the Amazon tab.
	 */
	public function enqueue_scripts() {
		$screen = \get_current_screen();
		if ( ! $screen || strpos( $screen->id, 'frumbik-unified-settings' ) === false ) {
			return;
		}

		// Enqueue WordPress color picker for CTA color field.
		\wp_enqueue_style( 'wp-color-picker' );
		\wp_enqueue_script( 'wp-color-picker' );

		$script = '
		function toggleAmazonSettings(checkbox) {
			var settingsDiv = document.querySelector(".amazon-main-settings");
			var warningDiv = document.querySelector(".amazon-disabled-notice");

			if (checkbox.checked) {
				settingsDiv.style.opacity = "1";
				settingsDiv.style.pointerEvents = "auto";
				settingsDiv.removeAttribute("aria-disabled");
				if (warningDiv) warningDiv.style.display = "none";
			} else {
				settingsDiv.style.opacity = "0.5";
				settingsDiv.style.pointerEvents = "none";
				settingsDiv.setAttribute("aria-disabled", "true");
				if (warningDiv) warningDiv.style.display = "block";
			}
		}

		function updateAmazonApiVisibility() {
			var modeSelect = document.getElementById("' . \esc_js( Constants::OPTION_AMAZON_API_MODE ) . '");
			if (!modeSelect) return;

			var mode = modeSelect.value;
			var creatorsRows = document.querySelectorAll(".amazon-creators-row");
			var paapiRows = document.querySelectorAll(".amazon-paapi-row");

			for (var i = 0; i < creatorsRows.length; i++) {
				creatorsRows[i].style.display = (mode === "creators" || mode === "auto") ? "" : "none";
			}
			for (var j = 0; j < paapiRows.length; j++) {
				paapiRows[j].style.display = (mode === "paapi5" || mode === "auto") ? "" : "none";
			}
		}

		function afhTestConnection() {
			var btn = document.getElementById("afh-test-connection");
			var spinner = document.getElementById("afh-test-spinner");
			var result = document.getElementById("afh-test-result");

			if (!btn) return;

			// Zero-API mode does not use an API connection — show info message instead.
			var modeSelect = document.getElementById("' . \esc_js( Constants::OPTION_AMAZON_API_MODE ) . '");
			if (modeSelect && modeSelect.value === "zero") {
				if (result) {
					result.textContent = "Zero-API mode does not use an API connection. Products are entered manually.";
					result.className = "afh-test-result afh-test-info";
				}
				return;
			}

			btn.disabled = true;
			if (spinner) spinner.style.display = "inline-block";
			if (result) { result.textContent = ""; result.className = "afh-test-result"; }

			var data = new FormData();
			data.append("action", "frumbik_amazon_test_connection");
			data.append("nonce", afhAmazonSettings.nonce);

			fetch(afhAmazonSettings.ajaxUrl, {
				method: "POST",
				credentials: "same-origin",
				body: data
			})
			.then(function(response) { return response.json(); })
			.then(function(json) {
				btn.disabled = false;
				if (spinner) spinner.style.display = "none";
				if (!result) return;

				if (json.success) {
					result.className = "afh-test-result afh-test-success";
					result.textContent = json.data && json.data.message ? json.data.message : afhAmazonSettings.i18n.success;
				} else {
					result.className = "afh-test-result afh-test-error";
					result.textContent = json.data && json.data.message ? json.data.message : afhAmazonSettings.i18n.error;
				}
			})
			.catch(function() {
				btn.disabled = false;
				if (spinner) spinner.style.display = "none";
				if (result) {
					result.className = "afh-test-result afh-test-error";
					result.textContent = afhAmazonSettings.i18n.error;
				}
			});
		}

		document.addEventListener("DOMContentLoaded", function() {
			updateAmazonApiVisibility();

			var modeSelect = document.getElementById("' . \esc_js( Constants::OPTION_AMAZON_API_MODE ) . '");
			if (modeSelect) {
				modeSelect.addEventListener("change", updateAmazonApiVisibility);
			}

			// Initialize WordPress color picker on CTA color field.
			if (typeof jQuery !== "undefined" && jQuery.fn.wpColorPicker) {
				jQuery("#' . \esc_js( Constants::OPTION_AMAZON_CTA_COLOR ) . '").wpColorPicker();
			}

			// Bind Test Connection button.
			var testBtn = document.getElementById("afh-test-connection");
			if (testBtn) {
				testBtn.addEventListener("click", afhTestConnection);
			}
		});';

		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static JS string, no user-controlled data.
		\wp_add_inline_script( 'frumbik-unified-settings-inline', $script );

		// Localize Amazon-specific AJAX data for the Test Connection button.
		\wp_localize_script( 'frumbik-unified-settings-inline', 'afhAmazonSettings', array(
			'ajaxUrl' => \admin_url( 'admin-ajax.php' ),
			'nonce'   => \wp_create_nonce( 'frumbik_amazon_nonce' ),
			'i18n'    => array(
				'success' => \__( 'Connection successful!', 'frumbik-affiliate-hub' ),
				'error'   => \__( 'Connection failed. Please check your credentials.', 'frumbik-affiliate-hub' ),
			),
		) );

		// Inline styles for the Test Connection result area.
		$test_css = '
		.afh-test-result { display: inline-block; margin-left: 8px; font-weight: 600; }
		.afh-test-success { color: #00a32a; }
		.afh-test-error { color: #d63638; }
		.afh-test-info { color: #2271b1; }
		#afh-test-spinner { display: none; vertical-align: middle; margin-left: 4px; }';

		\wp_add_inline_style( 'frumbik-unified-settings-inline', $test_css );
	}

	/**
	 * Get masked credential value for display.
	 *
	 * @param string $option_name The option key.
	 * @return string Masked value or empty string.
	 */
	private function get_masked_credential( string $option_name ): string {
		$encrypted = \get_option( $option_name, '' );
		if ( empty( $encrypted ) ) {
			return '';
		}

		$decrypted = $this->encryptor->decrypt( $encrypted );
		if ( false === $decrypted || '' === $decrypted ) {
			return '';
		}

		$len = \strlen( $decrypted );
		if ( $len <= 4 ) {
			return \str_repeat( "\xE2\x80\xA2", $len );
		}

		return \str_repeat( "\xE2\x80\xA2", $len - 4 ) . \substr( $decrypted, -4 );
	}

	/**
	 * Get the list of Amazon marketplaces.
	 *
	 * @return array<string, string> Marketplace code => label pairs.
	 */
	private function get_marketplaces(): array {
		return Marketplace::get_all();
	}

	/**
	 * Render the Amazon Products settings tab.
	 */
	public function render() {
		$amazon_enabled = \get_option( Constants::OPTION_AMAZON_PRODUCTS_ENABLED, '0' );
		?>
		<div class="amazon-settings">
			<!-- Section 1: Module Enable/Disable -->
			<div class="module-toggle-section">
				<h3><?php \esc_html_e( 'Amazon Products Module', 'frumbik-affiliate-hub' ); ?></h3>
				<table class="form-table" role="presentation">
					<tbody>
						<tr>
							<th scope="row">
								<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRODUCTS_ENABLED ); ?>">
									<?php \esc_html_e( 'Enable Amazon Products', 'frumbik-affiliate-hub' ); ?>
								</label>
							</th>
							<td>
								<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRODUCTS_ENABLED ); ?>">
									<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRODUCTS_ENABLED ); ?>"
										   type="checkbox"
										   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRODUCTS_ENABLED ); ?>"
										   value="1"
										   <?php \checked( $amazon_enabled, '1' ); ?>
										   onchange="toggleAmazonSettings(this)" />
									<?php \esc_html_e( 'Enable Amazon Products module for product boxes, comparisons and affiliate links', 'frumbik-affiliate-hub' ); ?>
								</label>
								<p class="description">
									<?php \esc_html_e( 'When enabled, you can display Amazon product boxes, comparison tables, and track Amazon affiliate clicks.', 'frumbik-affiliate-hub' ); ?>
								</p>
							</td>
						</tr>
					</tbody>
				</table>
			</div>

			<?php if ( ! $amazon_enabled ) : ?>
				<div class="notice notice-warning amazon-disabled-notice">
					<p><strong><?php \esc_html_e( 'Amazon Products Module is Disabled', 'frumbik-affiliate-hub' ); ?></strong></p>
					<p><?php \esc_html_e( 'Enable the Amazon Products module above to access these settings and functionality.', 'frumbik-affiliate-hub' ); ?></p>
					<p><em><?php \esc_html_e( 'Note: You can use Zero-API mode to manually enter products without Amazon API credentials.', 'frumbik-affiliate-hub' ); ?></em></p>
				</div>
			<?php endif; ?>

			<div class="amazon-main-settings" <?php if ( ! $amazon_enabled ) { // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static HTML attribute string.
				echo 'style="opacity: 0.5; pointer-events: none;" aria-disabled="true"'; } ?>>

				<?php
				$this->render_api_configuration();
				$this->render_marketplace_settings();
				$this->render_cache_settings();
				$this->render_price_alerts();
				$this->render_display_settings();
				$this->render_compliance_settings();
				$this->render_advanced_settings();
				?>

			</div>
		</div>
		<?php
	}

	/**
	 * Section 2: API Configuration.
	 */
	private function render_api_configuration() {
		$api_mode        = \get_option( Constants::OPTION_AMAZON_API_MODE, 'zero' );
		$creators_region = \get_option( Constants::OPTION_AMAZON_CREATORS_REGION, 'NA' );

		$creators_client_id_masked     = $this->get_masked_credential( Constants::OPTION_AMAZON_CREATORS_CLIENT_ID );
		$creators_client_secret_masked = $this->get_masked_credential( Constants::OPTION_AMAZON_CREATORS_CLIENT_SECRET );
		$paapi_access_key_masked       = $this->get_masked_credential( Constants::OPTION_AMAZON_PAAPI_ACCESS_KEY );
		$paapi_secret_key_masked       = $this->get_masked_credential( Constants::OPTION_AMAZON_PAAPI_SECRET_KEY );
		$paapi_partner_tag             = \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );

		// Credential health check: detect corrupted credentials (e.g. after salt rotation).
		$credentials_corrupted = false;
		$credential_options    = array(
			Constants::OPTION_AMAZON_CREATORS_CLIENT_ID,
			Constants::OPTION_AMAZON_CREATORS_CLIENT_SECRET,
			Constants::OPTION_AMAZON_PAAPI_ACCESS_KEY,
			Constants::OPTION_AMAZON_PAAPI_SECRET_KEY,
		);
		foreach ( $credential_options as $option_name ) {
			$stored_value = \get_option( $option_name, '' );
			if ( '' !== $stored_value && false === $this->encryptor->decrypt( $stored_value ) ) {
				$credentials_corrupted = true;
				break;
			}
		}
		?>
		<h3><?php \esc_html_e( 'API Configuration', 'frumbik-affiliate-hub' ); ?></h3>
		<?php if ( $credentials_corrupted ) : ?>
		<div class="notice notice-error inline">
			<p>
				<strong><?php \esc_html_e( 'Warning: Stored API credentials could not be decrypted.', 'frumbik-affiliate-hub' ); ?></strong><br>
				<?php \esc_html_e( 'This usually happens when WordPress security salts have been changed. Please re-enter your API credentials below.', 'frumbik-affiliate-hub' ); ?>
			</p>
		</div>
		<?php endif; ?>
		<p class="description">
			<?php \esc_html_e( 'Configure your Amazon API credentials. Credentials are encrypted at rest.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tbody>
				<!-- API Mode -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_API_MODE ); ?>">
							<?php \esc_html_e( 'API Mode', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<select name="<?php echo \esc_attr( Constants::OPTION_AMAZON_API_MODE ); ?>"
								id="<?php echo \esc_attr( Constants::OPTION_AMAZON_API_MODE ); ?>">
							<option value="creators" <?php \selected( $api_mode, 'creators' ); ?>><?php \esc_html_e( 'Amazon Creators API (recommended)', 'frumbik-affiliate-hub' ); ?></option>
							<option value="paapi5" <?php \selected( $api_mode, 'paapi5' ); ?>><?php \esc_html_e( 'PA-API 5.0 (legacy)', 'frumbik-affiliate-hub' ); ?></option>
							<option value="zero" <?php \selected( $api_mode, 'zero' ); ?>><?php \esc_html_e( 'Zero-API (manual entry only)', 'frumbik-affiliate-hub' ); ?></option>
							<option value="auto" <?php \selected( $api_mode, 'auto' ); ?>><?php \esc_html_e( 'Auto (Creators with PA-API fallback)', 'frumbik-affiliate-hub' ); ?></option>
						</select>
						<p class="description">
							<?php \esc_html_e( 'Creators API is the recommended option. Zero-API mode lets you add products manually without any API credentials.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Creators API: Client ID -->
				<tr class="amazon-creators-row">
					<th scope="row">
						<label for="amazon_creators_client_id">
							<?php \esc_html_e( 'Creators Client ID', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="amazon_creators_client_id"
							   type="text"
							   id="amazon_creators_client_id"
							   value=""
							   class="regular-text"
							   autocomplete="off"
							   placeholder="<?php echo \esc_attr( $creators_client_id_masked ?: __( 'Enter Client ID', 'frumbik-affiliate-hub' ) ); ?>" />
						<?php if ( $creators_client_id_masked ) : ?>
							<p class="description">
								<?php
								printf(
									/* translators: %s: masked credential value */
									\esc_html__( 'Current: %s (leave blank to keep existing)', 'frumbik-affiliate-hub' ),
									\esc_html( $creators_client_id_masked )
								);
								?>
							</p>
						<?php else : ?>
							<p class="description"><?php \esc_html_e( 'Your Amazon Creators API Client ID.', 'frumbik-affiliate-hub' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>

				<!-- Creators API: Client Secret -->
				<tr class="amazon-creators-row">
					<th scope="row">
						<label for="amazon_creators_client_secret">
							<?php \esc_html_e( 'Creators Client Secret', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="amazon_creators_client_secret"
							   type="password"
							   id="amazon_creators_client_secret"
							   value=""
							   class="regular-text"
							   autocomplete="new-password"
							   placeholder="<?php echo \esc_attr( $creators_client_secret_masked ?: __( 'Enter Client Secret', 'frumbik-affiliate-hub' ) ); ?>" />
						<?php if ( $creators_client_secret_masked ) : ?>
							<p class="description">
								<?php
								printf(
									/* translators: %s: masked credential value */
									\esc_html__( 'Current: %s (leave blank to keep existing)', 'frumbik-affiliate-hub' ),
									\esc_html( $creators_client_secret_masked )
								);
								?>
							</p>
						<?php else : ?>
							<p class="description"><?php \esc_html_e( 'Your Amazon Creators API Client Secret.', 'frumbik-affiliate-hub' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>

				<!-- Creators API: Region -->
				<tr class="amazon-creators-row">
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_CREATORS_REGION ); ?>">
							<?php \esc_html_e( 'Creators API Region', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<select name="<?php echo \esc_attr( Constants::OPTION_AMAZON_CREATORS_REGION ); ?>"
								id="<?php echo \esc_attr( Constants::OPTION_AMAZON_CREATORS_REGION ); ?>">
							<option value="NA" <?php \selected( $creators_region, 'NA' ); ?>><?php \esc_html_e( 'North America — US, CA, MX, BR', 'frumbik-affiliate-hub' ); ?></option>
							<option value="EU" <?php \selected( $creators_region, 'EU' ); ?>><?php \esc_html_e( 'Europe — UK, DE, FR, ES, IT, NL, PL, SE, TR, BE', 'frumbik-affiliate-hub' ); ?></option>
							<option value="FE" <?php \selected( $creators_region, 'FE' ); ?>><?php \esc_html_e( 'Far East — JP, AU, SG, IN', 'frumbik-affiliate-hub' ); ?></option>
						</select>
						<p class="description">
							<?php \esc_html_e( 'Select the region matching your Amazon Associates account.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- PA-API: Access Key -->
				<tr class="amazon-paapi-row">
					<th scope="row">
						<label for="amazon_paapi_access_key">
							<?php \esc_html_e( 'PA-API Access Key', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="amazon_paapi_access_key"
							   type="text"
							   id="amazon_paapi_access_key"
							   value=""
							   class="regular-text"
							   autocomplete="off"
							   placeholder="<?php echo \esc_attr( $paapi_access_key_masked ?: __( 'Enter Access Key', 'frumbik-affiliate-hub' ) ); ?>" />
						<?php if ( $paapi_access_key_masked ) : ?>
							<p class="description">
								<?php
								printf(
									/* translators: %s: masked credential value */
									\esc_html__( 'Current: %s (leave blank to keep existing)', 'frumbik-affiliate-hub' ),
									\esc_html( $paapi_access_key_masked )
								);
								?>
							</p>
						<?php else : ?>
							<p class="description"><?php \esc_html_e( 'Your PA-API 5.0 Access Key ID.', 'frumbik-affiliate-hub' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>

				<!-- PA-API: Secret Key -->
				<tr class="amazon-paapi-row">
					<th scope="row">
						<label for="amazon_paapi_secret_key">
							<?php \esc_html_e( 'PA-API Secret Key', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="amazon_paapi_secret_key"
							   type="password"
							   id="amazon_paapi_secret_key"
							   value=""
							   class="regular-text"
							   autocomplete="new-password"
							   placeholder="<?php echo \esc_attr( $paapi_secret_key_masked ?: __( 'Enter Secret Key', 'frumbik-affiliate-hub' ) ); ?>" />
						<?php if ( $paapi_secret_key_masked ) : ?>
							<p class="description">
								<?php
								printf(
									/* translators: %s: masked credential value */
									\esc_html__( 'Current: %s (leave blank to keep existing)', 'frumbik-affiliate-hub' ),
									\esc_html( $paapi_secret_key_masked )
								);
								?>
							</p>
						<?php else : ?>
							<p class="description"><?php \esc_html_e( 'Your PA-API 5.0 Secret Key.', 'frumbik-affiliate-hub' ); ?></p>
						<?php endif; ?>
					</td>
				</tr>

				<!-- Partner Tag (required for all API modes) -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG ); ?>">
							<?php \esc_html_e( 'Partner Tag', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG ); ?>"
							   type="text"
							   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG ); ?>"
							   value="<?php echo \esc_attr( $paapi_partner_tag ); ?>"
							   class="regular-text"
							   placeholder="yoursite-20" />
						<p class="description">
							<?php \esc_html_e( 'Your Amazon Associates partner tag (e.g., yoursite-20). Required for affiliate links to earn commission.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Test Connection -->
				<tr>
					<th scope="row">
						<?php \esc_html_e( 'Test Connection', 'frumbik-affiliate-hub' ); ?>
					</th>
					<td>
						<button type="button" class="button" id="afh-test-connection">
							<?php \esc_html_e( 'Test Connection', 'frumbik-affiliate-hub' ); ?>
						</button>
						<span id="afh-test-spinner" class="spinner"></span>
						<span id="afh-test-result" class="afh-test-result" role="status" aria-live="polite"></span>
						<p class="description">
							<?php \esc_html_e( 'Verify your API credentials by making a test request to Amazon.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Section 3: Marketplace Settings.
	 */
	private function render_marketplace_settings() {
		$default_marketplace = \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
		$partner_tags_json   = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );
		$geo_targeting       = \get_option( Constants::OPTION_AMAZON_GEO_TARGETING, '0' );
		$marketplaces        = $this->get_marketplaces();
		?>
		<h3><?php \esc_html_e( 'Marketplace Settings', 'frumbik-affiliate-hub' ); ?></h3>
		<p class="description">
			<?php \esc_html_e( 'Configure your default Amazon marketplace and partner tags per marketplace for geo-targeting.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tbody>
				<!-- Default Marketplace -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE ); ?>">
							<?php \esc_html_e( 'Default Marketplace', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<select name="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE ); ?>"
								id="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE ); ?>">
							<?php foreach ( $marketplaces as $domain => $label ) : ?>
								<option value="<?php echo \esc_attr( $domain ); ?>" <?php \selected( $default_marketplace, $domain ); ?>>
									<?php echo \esc_html( $label ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<p class="description">
							<?php \esc_html_e( 'The marketplace used when geo-targeting is disabled or the visitor location cannot be determined.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Partner Tags per Marketplace -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_PARTNER_TAGS ); ?>">
							<?php \esc_html_e( 'Partner Tags per Marketplace', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<textarea name="<?php echo \esc_attr( Constants::OPTION_AMAZON_PARTNER_TAGS ); ?>"
								  id="<?php echo \esc_attr( Constants::OPTION_AMAZON_PARTNER_TAGS ); ?>"
								  rows="6"
								  cols="50"
								  class="large-text code"><?php echo \esc_textarea( $partner_tags_json ); ?></textarea>
						<p class="description">
							<?php \esc_html_e( 'JSON map of marketplace code to partner tag. Example:', 'frumbik-affiliate-hub' ); ?>
							<code>{"US": "yoursite-20", "UK": "yoursite-21", "DE": "yoursite-22"}</code>
						</p>
					</td>
				</tr>

				<!-- Geo-Targeting -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_GEO_TARGETING ); ?>">
							<?php \esc_html_e( 'Geo-Targeting', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_GEO_TARGETING ); ?>">
							<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_GEO_TARGETING ); ?>"
								   type="checkbox"
								   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_GEO_TARGETING ); ?>"
								   value="1"
								   <?php \checked( $geo_targeting, '1' ); ?> />
							<?php \esc_html_e( 'Automatically redirect visitors to their local Amazon marketplace', 'frumbik-affiliate-hub' ); ?>
						</label>
						<p class="description">
							<?php \esc_html_e( 'Requires the GeoLocation module to be enabled. Falls back to default marketplace if location cannot be determined.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Section 4: Cache Settings.
	 */
	/**
	 * Price-drop alert settings (2.5.0).
	 *
	 * Detection piggybacks on the Background Refresh cron — alerts fire from
	 * the frumbik_amazon_price_changed action, so they only work while
	 * background refresh is enabled and API credentials are configured.
	 */
	private function render_price_alerts() {
		$alerts_enabled  = \get_option( Constants::OPTION_AMAZON_PRICE_ALERTS, '0' );
		$alert_threshold = (int) \get_option( Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD, 5 );
		$alert_recipient = \get_option( Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT, '' );
		?>
		<h3><?php \esc_html_e( 'Price Drop Alerts', 'frumbik-affiliate-hub' ); ?></h3>
		<p class="description">
			<?php \esc_html_e( 'Get an e-mail when a tracked product\'s price drops — a good moment to feature the product. Requires Background Refresh (above) and API credentials; at most one alert per product per day.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tbody>
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERTS ); ?>">
							<?php \esc_html_e( 'Enable Alerts', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERTS ); ?>">
							<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERTS ); ?>"
								   type="checkbox"
								   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERTS ); ?>"
								   value="1"
								   <?php \checked( $alerts_enabled, '1' ); ?> />
							<?php \esc_html_e( 'E-mail me when a price drops', 'frumbik-affiliate-hub' ); ?>
						</label>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD ); ?>">
							<?php \esc_html_e( 'Minimum Drop (%)', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD ); ?>"
							   type="number"
							   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD ); ?>"
							   value="<?php echo \esc_attr( $alert_threshold ); ?>"
							   min="1"
							   max="90"
							   step="1" />
						<p class="description">
							<?php \esc_html_e( 'Only alert when the price dropped by at least this percentage (1-90).', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT ); ?>">
							<?php \esc_html_e( 'Recipient', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT ); ?>"
							   type="email"
							   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT ); ?>"
							   value="<?php echo \esc_attr( $alert_recipient ); ?>"
							   class="regular-text"
							   placeholder="<?php echo \esc_attr( \get_option( 'admin_email' ) ); ?>" />
						<p class="description">
							<?php \esc_html_e( 'Leave empty to use the site admin e-mail.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	private function render_cache_settings() {
		$cache_ttl        = \get_option( Constants::OPTION_AMAZON_CACHE_TTL, 43200 );
		$cache_ttl_hours  = (int) \round( (int) $cache_ttl / 3600 );
		$bg_refresh       = \get_option( Constants::OPTION_AMAZON_CACHE_REFRESH_CRON, '1' );
		$refresh_interval = \get_option( Constants::OPTION_AMAZON_REFRESH_INTERVAL, 900 );
		?>
		<h3><?php \esc_html_e( 'Cache Settings', 'frumbik-affiliate-hub' ); ?></h3>
		<p class="description">
			<?php \esc_html_e( 'Configure how long product data is cached and how often it is refreshed in the background.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tbody>
				<!-- Cache TTL -->
				<tr>
					<th scope="row">
						<label for="amazon_cache_ttl_hours">
							<?php \esc_html_e( 'Cache Duration (hours)', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="amazon_cache_ttl_hours"
							   type="number"
							   id="amazon_cache_ttl_hours"
							   value="<?php echo \esc_attr( $cache_ttl_hours ); ?>"
							   min="1"
							   max="168"
							   step="1" />
						<p class="description">
							<?php \esc_html_e( 'How long product data is considered fresh (1-168 hours). Amazon TOS requires prices to be updated within 24 hours.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Background Refresh -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_CACHE_REFRESH_CRON ); ?>">
							<?php \esc_html_e( 'Background Refresh', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_CACHE_REFRESH_CRON ); ?>">
							<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_CACHE_REFRESH_CRON ); ?>"
								   type="checkbox"
								   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_CACHE_REFRESH_CRON ); ?>"
								   value="1"
								   <?php \checked( $bg_refresh, '1' ); ?> />
							<?php \esc_html_e( 'Automatically refresh product data in the background via WP-Cron', 'frumbik-affiliate-hub' ); ?>
						</label>
					</td>
				</tr>

				<!-- Refresh Interval -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_REFRESH_INTERVAL ); ?>">
							<?php \esc_html_e( 'Refresh Interval', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<select name="<?php echo \esc_attr( Constants::OPTION_AMAZON_REFRESH_INTERVAL ); ?>"
								id="<?php echo \esc_attr( Constants::OPTION_AMAZON_REFRESH_INTERVAL ); ?>">
							<option value="300" <?php \selected( $refresh_interval, '300' ); ?>><?php \esc_html_e( 'Every 5 minutes', 'frumbik-affiliate-hub' ); ?></option>
							<option value="900" <?php \selected( $refresh_interval, '900' ); ?>><?php \esc_html_e( 'Every 15 minutes', 'frumbik-affiliate-hub' ); ?></option>
							<option value="1800" <?php \selected( $refresh_interval, '1800' ); ?>><?php \esc_html_e( 'Every 30 minutes', 'frumbik-affiliate-hub' ); ?></option>
							<option value="3600" <?php \selected( $refresh_interval, '3600' ); ?>><?php \esc_html_e( 'Every hour', 'frumbik-affiliate-hub' ); ?></option>
						</select>
						<p class="description">
							<?php \esc_html_e( 'How often the background cron checks for stale product data.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Section 5: Display Settings.
	 */
	private function render_display_settings() {
		$default_template = \get_option( Constants::OPTION_AMAZON_DEFAULT_TEMPLATE, 'horizontal' );
		$show_rating      = \get_option( Constants::OPTION_AMAZON_SHOW_RATING, '1' );
		$show_prime_badge  = \get_option( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE, '1' );
		$cta_text         = \get_option( Constants::OPTION_AMAZON_CTA_TEXT, 'Check Price on Amazon' );
		$cta_color        = \get_option( Constants::OPTION_AMAZON_CTA_COLOR, '#FF9900' );
		?>
		<h3><?php \esc_html_e( 'Display Settings', 'frumbik-affiliate-hub' ); ?></h3>
		<p class="description">
			<?php \esc_html_e( 'Configure the default appearance of product boxes and cards.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tbody>
				<!-- Default Template -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEFAULT_TEMPLATE ); ?>">
							<?php \esc_html_e( 'Default Template', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<select name="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEFAULT_TEMPLATE ); ?>"
								id="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEFAULT_TEMPLATE ); ?>">
							<option value="horizontal" <?php \selected( $default_template, 'horizontal' ); ?>><?php \esc_html_e( 'Horizontal (full-width)', 'frumbik-affiliate-hub' ); ?></option>
							<option value="vertical" <?php \selected( $default_template, 'vertical' ); ?>><?php \esc_html_e( 'Vertical (card)', 'frumbik-affiliate-hub' ); ?></option>
							<option value="compact" <?php \selected( $default_template, 'compact' ); ?>><?php \esc_html_e( 'Compact (sidebar)', 'frumbik-affiliate-hub' ); ?></option>
							<option value="mini" <?php \selected( $default_template, 'mini' ); ?>><?php \esc_html_e( 'Mini (inline)', 'frumbik-affiliate-hub' ); ?></option>
						</select>
						<p class="description">
							<?php \esc_html_e( 'The default layout for product boxes. Can be overridden per shortcode/block.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Show Rating -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_SHOW_RATING ); ?>">
							<?php \esc_html_e( 'Show Rating', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_SHOW_RATING ); ?>">
							<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_SHOW_RATING ); ?>"
								   type="checkbox"
								   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_SHOW_RATING ); ?>"
								   value="1"
								   <?php \checked( $show_rating, '1' ); ?> />
							<?php \esc_html_e( 'Display star rating on product boxes', 'frumbik-affiliate-hub' ); ?>
						</label>
					</td>
				</tr>

				<!-- Show Prime Badge -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE ); ?>">
							<?php \esc_html_e( 'Show Prime Badge', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE ); ?>">
							<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE ); ?>"
								   type="checkbox"
								   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE ); ?>"
								   value="1"
								   <?php \checked( $show_prime_badge, '1' ); ?> />
							<?php \esc_html_e( 'Display Amazon Prime badge when product is Prime eligible', 'frumbik-affiliate-hub' ); ?>
						</label>
					</td>
				</tr>

				<!-- CTA Text -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_CTA_TEXT ); ?>">
							<?php \esc_html_e( 'CTA Button Text', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_CTA_TEXT ); ?>"
							   type="text"
							   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_CTA_TEXT ); ?>"
							   value="<?php echo \esc_attr( $cta_text ); ?>"
							   class="regular-text" />
						<p class="description">
							<?php \esc_html_e( 'Text displayed on the call-to-action button.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- CTA Color -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_CTA_COLOR ); ?>">
							<?php \esc_html_e( 'CTA Button Color', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_CTA_COLOR ); ?>"
							   type="text"
							   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_CTA_COLOR ); ?>"
							   value="<?php echo \esc_attr( $cta_color ); ?>"
							   class="frumbik-color-field"
							   data-default-color="#FF9900" />
						<p class="description">
							<?php \esc_html_e( 'Hex color code for the CTA button (e.g., #FF9900).', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Section 6: Compliance Settings.
	 */
	private function render_compliance_settings() {
		$nofollow            = \get_option( Constants::OPTION_AMAZON_NOFOLLOW, '1' );
		$disclosure_text     = \get_option( Constants::OPTION_AMAZON_DISCLOSURE_TEXT, 'As an Amazon Associate I earn from qualifying purchases.' );
		$ftc_text            = \get_option( Constants::OPTION_AMAZON_FTC_TEXT, 'This post contains affiliate links. If you use these links to buy something we may earn a commission.' );
		$auto_disclaimer     = \get_option( Constants::OPTION_AMAZON_AUTO_DISCLAIMER, '1' );
		$disclaimer_position = \get_option( Constants::OPTION_AMAZON_DISCLAIMER_POSITION, 'after' );
		?>
		<h3><?php \esc_html_e( 'Compliance', 'frumbik-affiliate-hub' ); ?></h3>
		<p class="description">
			<?php \esc_html_e( 'Configure Amazon Associates and FTC disclosure texts for regulatory compliance.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tbody>
				<!-- Nofollow -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_NOFOLLOW ); ?>">
							<?php \esc_html_e( 'Nofollow Links', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_NOFOLLOW ); ?>">
							<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_NOFOLLOW ); ?>"
								   type="checkbox"
								   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_NOFOLLOW ); ?>"
								   value="1"
								   <?php \checked( $nofollow, '1' ); ?> />
							<?php \esc_html_e( 'Add rel="nofollow sponsored" to Amazon affiliate links', 'frumbik-affiliate-hub' ); ?>
						</label>
						<p class="description">
							<?php \esc_html_e( 'Recommended for SEO compliance and Google guidelines.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Amazon Disclosure Text -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_DISCLOSURE_TEXT ); ?>">
							<?php \esc_html_e( 'Amazon Disclosure Text', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<textarea name="<?php echo \esc_attr( Constants::OPTION_AMAZON_DISCLOSURE_TEXT ); ?>"
								  id="<?php echo \esc_attr( Constants::OPTION_AMAZON_DISCLOSURE_TEXT ); ?>"
								  rows="3"
								  cols="50"
								  class="large-text"><?php echo \esc_textarea( $disclosure_text ); ?></textarea>
						<p class="description">
							<?php \esc_html_e( 'Required by the Amazon Associates Program Operating Agreement.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- FTC Disclosure Text -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_FTC_TEXT ); ?>">
							<?php \esc_html_e( 'FTC Disclosure Text', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<textarea name="<?php echo \esc_attr( Constants::OPTION_AMAZON_FTC_TEXT ); ?>"
								  id="<?php echo \esc_attr( Constants::OPTION_AMAZON_FTC_TEXT ); ?>"
								  rows="3"
								  cols="50"
								  class="large-text"><?php echo \esc_textarea( $ftc_text ); ?></textarea>
						<p class="description">
							<?php \esc_html_e( 'FTC-compliant disclosure text shown alongside Amazon affiliate content.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Auto-Disclaimer -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_AUTO_DISCLAIMER ); ?>">
							<?php \esc_html_e( 'Auto-Insert Disclaimer', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_AUTO_DISCLAIMER ); ?>">
							<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_AUTO_DISCLAIMER ); ?>"
								   type="checkbox"
								   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_AUTO_DISCLAIMER ); ?>"
								   value="1"
								   <?php \checked( $auto_disclaimer, '1' ); ?> />
							<?php \esc_html_e( 'Automatically insert disclosure text on posts containing Amazon product links', 'frumbik-affiliate-hub' ); ?>
						</label>
					</td>
				</tr>

				<!-- Disclaimer Position -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_DISCLAIMER_POSITION ); ?>">
							<?php \esc_html_e( 'Disclaimer Position', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<select name="<?php echo \esc_attr( Constants::OPTION_AMAZON_DISCLAIMER_POSITION ); ?>"
								id="<?php echo \esc_attr( Constants::OPTION_AMAZON_DISCLAIMER_POSITION ); ?>">
							<option value="before" <?php \selected( $disclaimer_position, 'before' ); ?>><?php \esc_html_e( 'Before content', 'frumbik-affiliate-hub' ); ?></option>
							<option value="after" <?php \selected( $disclaimer_position, 'after' ); ?>><?php \esc_html_e( 'After content', 'frumbik-affiliate-hub' ); ?></option>
						</select>
						<p class="description">
							<?php \esc_html_e( 'Where to insert the auto-disclaimer relative to post content.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Section 7: Advanced Settings.
	 */
	private function render_advanced_settings() {
		$api_timeout   = \get_option( Constants::OPTION_AMAZON_API_TIMEOUT, 10 );
		$api_retries   = \get_option( Constants::OPTION_AMAZON_API_RETRIES, 2 );
		$debug_logging = \get_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, '0' );
		?>
		<h3><?php \esc_html_e( 'Advanced', 'frumbik-affiliate-hub' ); ?></h3>
		<p class="description">
			<?php \esc_html_e( 'Advanced API and debugging settings. Change these only if you know what you are doing.', 'frumbik-affiliate-hub' ); ?>
		</p>
		<table class="form-table" role="presentation">
			<tbody>
				<!-- API Timeout -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_API_TIMEOUT ); ?>">
							<?php \esc_html_e( 'API Timeout (seconds)', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_API_TIMEOUT ); ?>"
							   type="number"
							   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_API_TIMEOUT ); ?>"
							   value="<?php echo \esc_attr( $api_timeout ); ?>"
							   min="1"
							   max="30"
							   step="1" />
						<p class="description">
							<?php \esc_html_e( 'Maximum time to wait for an API response (1-30 seconds).', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- API Retries -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_API_RETRIES ); ?>">
							<?php \esc_html_e( 'API Retries', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_API_RETRIES ); ?>"
							   type="number"
							   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_API_RETRIES ); ?>"
							   value="<?php echo \esc_attr( $api_retries ); ?>"
							   min="0"
							   max="5"
							   step="1" />
						<p class="description">
							<?php \esc_html_e( 'Number of retry attempts on API failure (0-5).', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>

				<!-- Debug Logging -->
				<tr>
					<th scope="row">
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEBUG_LOGGING ); ?>">
							<?php \esc_html_e( 'Debug Logging', 'frumbik-affiliate-hub' ); ?>
						</label>
					</th>
					<td>
						<label for="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEBUG_LOGGING ); ?>">
							<input name="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEBUG_LOGGING ); ?>"
								   type="checkbox"
								   id="<?php echo \esc_attr( Constants::OPTION_AMAZON_DEBUG_LOGGING ); ?>"
								   value="1"
								   <?php \checked( $debug_logging, '1' ); ?> />
							<?php \esc_html_e( 'Enable verbose logging of API requests and responses (for troubleshooting only)', 'frumbik-affiliate-hub' ); ?>
						</label>
						<p class="description">
							<?php \esc_html_e( 'Warning: Debug logging may contain sensitive data. Disable in production.', 'frumbik-affiliate-hub' ); ?>
						</p>
					</td>
				</tr>
			</tbody>
		</table>
		<?php
	}

	/**
	 * Handle form submission (called by UnifiedSettings).
	 *
	 * @param array|null $post_data Optional pre-sanitized data.
	 * @return bool True on success.
	 */
	public function save( $post_data = null ) {
		// Verify user permissions.
		if ( ! \current_user_can( 'manage_options' ) ) {
			return false;
		}

		// Use provided post data or extract from $_POST.
		if ( $post_data ) {
			$data = $post_data;
		} else {
			// Defensive nonce check (UnifiedSettings also verifies).
			if ( ! isset( $_POST['frumbik_settings_nonce'] ) ||
				! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_settings_nonce'] ) ), 'frumbik_settings_amazon' ) ) {
				return false;
			}

			$data = array(
				// Module enable.
				Constants::OPTION_AMAZON_PRODUCTS_ENABLED    => isset( $_POST[ Constants::OPTION_AMAZON_PRODUCTS_ENABLED ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_PRODUCTS_ENABLED ] ) ) : null,
				// API mode.
				Constants::OPTION_AMAZON_API_MODE            => isset( $_POST[ Constants::OPTION_AMAZON_API_MODE ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_API_MODE ] ) ) : null,
				// Creators credentials (raw, will be encrypted below).
				'amazon_creators_client_id'                  => isset( $_POST['amazon_creators_client_id'] )
					? \sanitize_text_field( \wp_unslash( $_POST['amazon_creators_client_id'] ) ) : '',
				'amazon_creators_client_secret'              => isset( $_POST['amazon_creators_client_secret'] )
					? \sanitize_text_field( \wp_unslash( $_POST['amazon_creators_client_secret'] ) ) : '',
				// Creators API region.
				Constants::OPTION_AMAZON_CREATORS_REGION     => isset( $_POST[ Constants::OPTION_AMAZON_CREATORS_REGION ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_CREATORS_REGION ] ) ) : null,
				// PA-API credentials (raw, will be encrypted below).
				'amazon_paapi_access_key'                    => isset( $_POST['amazon_paapi_access_key'] )
					? \sanitize_text_field( \wp_unslash( $_POST['amazon_paapi_access_key'] ) ) : '',
				'amazon_paapi_secret_key'                    => isset( $_POST['amazon_paapi_secret_key'] )
					? \sanitize_text_field( \wp_unslash( $_POST['amazon_paapi_secret_key'] ) ) : '',
				// PA-API partner tag (not encrypted).
				Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG   => isset( $_POST[ Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG ] ) ) : null,
				// Marketplace.
				Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE => isset( $_POST[ Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE ] ) ) : null,
				Constants::OPTION_AMAZON_PARTNER_TAGS        => isset( $_POST[ Constants::OPTION_AMAZON_PARTNER_TAGS ] )
					? \sanitize_textarea_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_PARTNER_TAGS ] ) ) : null,
				Constants::OPTION_AMAZON_GEO_TARGETING       => isset( $_POST[ Constants::OPTION_AMAZON_GEO_TARGETING ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_GEO_TARGETING ] ) ) : null,
				// Cache.
				'amazon_cache_ttl_hours'                     => isset( $_POST['amazon_cache_ttl_hours'] )
					? \absint( $_POST['amazon_cache_ttl_hours'] ) : null,
				Constants::OPTION_AMAZON_CACHE_REFRESH_CRON  => isset( $_POST[ Constants::OPTION_AMAZON_CACHE_REFRESH_CRON ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_CACHE_REFRESH_CRON ] ) ) : null,
				Constants::OPTION_AMAZON_REFRESH_INTERVAL    => isset( $_POST[ Constants::OPTION_AMAZON_REFRESH_INTERVAL ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_REFRESH_INTERVAL ] ) ) : null,
				// Price-drop alerts (2.5.0).
				Constants::OPTION_AMAZON_PRICE_ALERTS          => isset( $_POST[ Constants::OPTION_AMAZON_PRICE_ALERTS ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_PRICE_ALERTS ] ) ) : null,
				Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD => isset( $_POST[ Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD ] )
					? \absint( $_POST[ Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD ] ) : null,
				Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT => isset( $_POST[ Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT ] )
					? \sanitize_email( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT ] ) ) : null,
				// Display.
				Constants::OPTION_AMAZON_DEFAULT_TEMPLATE    => isset( $_POST[ Constants::OPTION_AMAZON_DEFAULT_TEMPLATE ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_DEFAULT_TEMPLATE ] ) ) : null,
				Constants::OPTION_AMAZON_SHOW_RATING         => isset( $_POST[ Constants::OPTION_AMAZON_SHOW_RATING ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_SHOW_RATING ] ) ) : null,
				Constants::OPTION_AMAZON_SHOW_PRIME_BADGE    => isset( $_POST[ Constants::OPTION_AMAZON_SHOW_PRIME_BADGE ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_SHOW_PRIME_BADGE ] ) ) : null,
				Constants::OPTION_AMAZON_CTA_TEXT            => isset( $_POST[ Constants::OPTION_AMAZON_CTA_TEXT ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_CTA_TEXT ] ) ) : null,
				Constants::OPTION_AMAZON_CTA_COLOR           => isset( $_POST[ Constants::OPTION_AMAZON_CTA_COLOR ] )
					? \sanitize_hex_color( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_CTA_COLOR ] ) ) : null,
				// Compliance.
				Constants::OPTION_AMAZON_NOFOLLOW            => isset( $_POST[ Constants::OPTION_AMAZON_NOFOLLOW ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_NOFOLLOW ] ) ) : null,
				Constants::OPTION_AMAZON_DISCLOSURE_TEXT      => isset( $_POST[ Constants::OPTION_AMAZON_DISCLOSURE_TEXT ] )
					? \sanitize_textarea_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_DISCLOSURE_TEXT ] ) ) : null,
				Constants::OPTION_AMAZON_FTC_TEXT             => isset( $_POST[ Constants::OPTION_AMAZON_FTC_TEXT ] )
					? \sanitize_textarea_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_FTC_TEXT ] ) ) : null,
				Constants::OPTION_AMAZON_AUTO_DISCLAIMER      => isset( $_POST[ Constants::OPTION_AMAZON_AUTO_DISCLAIMER ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_AUTO_DISCLAIMER ] ) ) : null,
				Constants::OPTION_AMAZON_DISCLAIMER_POSITION => isset( $_POST[ Constants::OPTION_AMAZON_DISCLAIMER_POSITION ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_DISCLAIMER_POSITION ] ) ) : null,
				// Advanced.
				Constants::OPTION_AMAZON_API_TIMEOUT         => isset( $_POST[ Constants::OPTION_AMAZON_API_TIMEOUT ] )
					? \absint( $_POST[ Constants::OPTION_AMAZON_API_TIMEOUT ] ) : null,
				Constants::OPTION_AMAZON_API_RETRIES         => isset( $_POST[ Constants::OPTION_AMAZON_API_RETRIES ] )
					? \absint( $_POST[ Constants::OPTION_AMAZON_API_RETRIES ] ) : null,
				Constants::OPTION_AMAZON_DEBUG_LOGGING       => isset( $_POST[ Constants::OPTION_AMAZON_DEBUG_LOGGING ] )
					? \sanitize_text_field( \wp_unslash( $_POST[ Constants::OPTION_AMAZON_DEBUG_LOGGING ] ) ) : null,
			);
		}

		// --- Save Module Enable ---
		$amazon_enabled = isset( $data[ Constants::OPTION_AMAZON_PRODUCTS_ENABLED ] ) ? '1' : '0';
		\update_option( Constants::OPTION_AMAZON_PRODUCTS_ENABLED, $amazon_enabled );

		// --- Save API Mode (validate against allowed values) ---
		$allowed_modes = array( 'creators', 'paapi5', 'zero', 'auto' );
		if ( isset( $data[ Constants::OPTION_AMAZON_API_MODE ] ) ) {
			$api_mode = $data[ Constants::OPTION_AMAZON_API_MODE ];
			if ( ! \in_array( $api_mode, $allowed_modes, true ) ) {
				$api_mode = 'creators';
			}
			\update_option( Constants::OPTION_AMAZON_API_MODE, $api_mode );
		}

		// --- Save Creators API Region (whitelist validated) ---
		$allowed_regions = array( 'NA', 'EU', 'FE' );
		if ( isset( $data[ Constants::OPTION_AMAZON_CREATORS_REGION ] ) ) {
			$region = $data[ Constants::OPTION_AMAZON_CREATORS_REGION ];
			if ( ! \in_array( $region, $allowed_regions, true ) ) {
				$region = 'NA';
			}
			\update_option( Constants::OPTION_AMAZON_CREATORS_REGION, $region );
		}

		// --- Save encrypted Creators credentials (only if non-empty) ---
		$credential_map = array(
			'amazon_creators_client_id'     => Constants::OPTION_AMAZON_CREATORS_CLIENT_ID,
			'amazon_creators_client_secret' => Constants::OPTION_AMAZON_CREATORS_CLIENT_SECRET,
			'amazon_paapi_access_key'       => Constants::OPTION_AMAZON_PAAPI_ACCESS_KEY,
			'amazon_paapi_secret_key'       => Constants::OPTION_AMAZON_PAAPI_SECRET_KEY,
		);

		foreach ( $credential_map as $form_key => $option_key ) {
			if ( ! empty( $data[ $form_key ] ) ) {
				$encrypted = $this->encryptor->encrypt( $data[ $form_key ] );
				if ( ! empty( $encrypted ) ) {
					\update_option( $option_key, $encrypted, false );
				}
			}
			// If empty, preserve existing value (do nothing).
		}

		// Capture the pre-save tag values — the C4 cleanup below must fire only
		// on a REAL change, not on every settings save.
		$old_partner_tag  = (string) \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
		$old_partner_tags = (string) \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );

		// --- Save PA-API Partner Tag (plain text) ---
		if ( isset( $data[ Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG ] ) ) {
			\update_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, $data[ Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG ] );
		}

		// --- Save Marketplace Settings ---
		if ( isset( $data[ Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE ] ) ) {
			$marketplace = $data[ Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE ];
			if ( ! Marketplace::is_valid( $marketplace ) ) {
				$marketplace = 'US';
			}
			\update_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, $marketplace );
		}

		if ( isset( $data[ Constants::OPTION_AMAZON_PARTNER_TAGS ] ) ) {
			// Validate JSON format.
			$tags_raw = $data[ Constants::OPTION_AMAZON_PARTNER_TAGS ];
			if ( ! empty( $tags_raw ) ) {
				$decoded = \json_decode( $tags_raw, true );
				if ( \json_last_error() !== JSON_ERROR_NONE ) {
					// Keep existing value if invalid JSON.
					$tags_raw = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );
				}
			}
			\update_option( Constants::OPTION_AMAZON_PARTNER_TAGS, $tags_raw );
		}

		// C4 fix: When partner tags CHANGE, clear stored affiliate URLs and partner
		// tags on all active products so they regenerate with fresh settings via the
		// C3 fallback in Product::build_affiliate_url(). Compare against the
		// pre-save values — the form fields are present on EVERY save, so the
		// old isset() check wiped all product URLs on each settings update.
		$new_partner_tag  = (string) \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
		$new_partner_tags = (string) \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );

		if ( $new_partner_tag !== $old_partner_tag || $new_partner_tags !== $old_partner_tags ) {
			global $wpdb;
			$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time settings save, not cacheable.
			$wpdb->query(
				$wpdb->prepare(
					"UPDATE %i SET affiliate_url = '', partner_tag = '' WHERE is_active = 1",
					$table
				)
			);
		}

		// --- Validate Partner Tag presence for non-zero modes ---
		if ( isset( $data[ Constants::OPTION_AMAZON_API_MODE ] ) ) {
			$saved_mode = $data[ Constants::OPTION_AMAZON_API_MODE ];
		} else {
			$saved_mode = \get_option( Constants::OPTION_AMAZON_API_MODE, 'zero' );
		}
		if ( 'zero' !== $saved_mode ) {
			$saved_partner_tag  = \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
			$saved_partner_tags = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );
			if ( '' === $saved_partner_tag && '' === $saved_partner_tags ) {
				\add_settings_error(
					'frumbik_amazon_settings',
					'missing_partner_tag',
					\__( 'Partner tag is required for affiliate links to earn commission.', 'frumbik-affiliate-hub' ),
					'error'
				);
			}
		}

		// Geo-Targeting (checkbox).
		$geo_targeting = isset( $data[ Constants::OPTION_AMAZON_GEO_TARGETING ] ) ? '1' : '0';
		\update_option( Constants::OPTION_AMAZON_GEO_TARGETING, $geo_targeting );

		// --- Save Cache Settings ---
		if ( isset( $data['amazon_cache_ttl_hours'] ) ) {
			$ttl_hours = (int) $data['amazon_cache_ttl_hours'];
			$ttl_hours = \max( 1, \min( 168, $ttl_hours ) );
			\update_option( Constants::OPTION_AMAZON_CACHE_TTL, $ttl_hours * 3600 );
		}

		$bg_refresh = isset( $data[ Constants::OPTION_AMAZON_CACHE_REFRESH_CRON ] ) ? '1' : '0';
		\update_option( Constants::OPTION_AMAZON_CACHE_REFRESH_CRON, $bg_refresh );

		$allowed_intervals = array( '300', '900', '1800', '3600' );
		if ( isset( $data[ Constants::OPTION_AMAZON_REFRESH_INTERVAL ] ) ) {
			$interval = (string) $data[ Constants::OPTION_AMAZON_REFRESH_INTERVAL ];
			if ( ! \in_array( $interval, $allowed_intervals, true ) ) {
				$interval = '900';
			}
			\update_option( Constants::OPTION_AMAZON_REFRESH_INTERVAL, $interval );
		}

		// --- Save Price Drop Alerts (2.5.0) ---
		$alerts_enabled = isset( $data[ Constants::OPTION_AMAZON_PRICE_ALERTS ] ) ? '1' : '0';
		\update_option( Constants::OPTION_AMAZON_PRICE_ALERTS, $alerts_enabled );

		if ( isset( $data[ Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD ] ) ) {
			$threshold = \max( 1, \min( 90, (int) $data[ Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD ] ) );
			\update_option( Constants::OPTION_AMAZON_PRICE_ALERT_THRESHOLD, $threshold );
		}

		if ( isset( $data[ Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT ] ) ) {
			$recipient = $data[ Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT ];
			if ( '' === $recipient || \is_email( $recipient ) ) {
				\update_option( Constants::OPTION_AMAZON_PRICE_ALERT_RECIPIENT, $recipient );
			}
		}

		// --- Save Display Settings ---
		$allowed_templates = array( 'horizontal', 'vertical', 'compact', 'mini' );
		if ( isset( $data[ Constants::OPTION_AMAZON_DEFAULT_TEMPLATE ] ) ) {
			$template = $data[ Constants::OPTION_AMAZON_DEFAULT_TEMPLATE ];
			if ( ! \in_array( $template, $allowed_templates, true ) ) {
				$template = 'horizontal';
			}
			\update_option( Constants::OPTION_AMAZON_DEFAULT_TEMPLATE, $template );
		}

		$show_rating = isset( $data[ Constants::OPTION_AMAZON_SHOW_RATING ] ) ? '1' : '0';
		\update_option( Constants::OPTION_AMAZON_SHOW_RATING, $show_rating );

		$show_prime = isset( $data[ Constants::OPTION_AMAZON_SHOW_PRIME_BADGE ] ) ? '1' : '0';
		\update_option( Constants::OPTION_AMAZON_SHOW_PRIME_BADGE, $show_prime );

		if ( isset( $data[ Constants::OPTION_AMAZON_CTA_TEXT ] ) ) {
			$cta_text = $data[ Constants::OPTION_AMAZON_CTA_TEXT ];
			if ( empty( $cta_text ) ) {
				$cta_text = 'Check Price on Amazon';
			}
			\update_option( Constants::OPTION_AMAZON_CTA_TEXT, $cta_text );
		}

		if ( isset( $data[ Constants::OPTION_AMAZON_CTA_COLOR ] ) ) {
			$cta_color = $data[ Constants::OPTION_AMAZON_CTA_COLOR ];
			if ( empty( $cta_color ) ) {
				$cta_color = '#FF9900';
			}
			\update_option( Constants::OPTION_AMAZON_CTA_COLOR, $cta_color );
		}

		// --- Save Compliance Settings ---
		$nofollow = isset( $data[ Constants::OPTION_AMAZON_NOFOLLOW ] ) ? '1' : '0';
		\update_option( Constants::OPTION_AMAZON_NOFOLLOW, $nofollow );

		if ( isset( $data[ Constants::OPTION_AMAZON_DISCLOSURE_TEXT ] ) ) {
			\update_option( Constants::OPTION_AMAZON_DISCLOSURE_TEXT, $data[ Constants::OPTION_AMAZON_DISCLOSURE_TEXT ] );
		}

		if ( isset( $data[ Constants::OPTION_AMAZON_FTC_TEXT ] ) ) {
			\update_option( Constants::OPTION_AMAZON_FTC_TEXT, $data[ Constants::OPTION_AMAZON_FTC_TEXT ] );
		}

		$auto_disclaimer = isset( $data[ Constants::OPTION_AMAZON_AUTO_DISCLAIMER ] ) ? '1' : '0';
		\update_option( Constants::OPTION_AMAZON_AUTO_DISCLAIMER, $auto_disclaimer );

		$allowed_positions = array( 'before', 'after' );
		if ( isset( $data[ Constants::OPTION_AMAZON_DISCLAIMER_POSITION ] ) ) {
			$position = $data[ Constants::OPTION_AMAZON_DISCLAIMER_POSITION ];
			if ( ! \in_array( $position, $allowed_positions, true ) ) {
				$position = 'after';
			}
			\update_option( Constants::OPTION_AMAZON_DISCLAIMER_POSITION, $position );
		}

		// --- Save Advanced Settings ---
		if ( isset( $data[ Constants::OPTION_AMAZON_API_TIMEOUT ] ) ) {
			$timeout = (int) $data[ Constants::OPTION_AMAZON_API_TIMEOUT ];
			$timeout = \max( 1, \min( 30, $timeout ) );
			\update_option( Constants::OPTION_AMAZON_API_TIMEOUT, $timeout );
		}

		if ( isset( $data[ Constants::OPTION_AMAZON_API_RETRIES ] ) ) {
			$retries = (int) $data[ Constants::OPTION_AMAZON_API_RETRIES ];
			$retries = \max( 0, \min( 5, $retries ) );
			\update_option( Constants::OPTION_AMAZON_API_RETRIES, $retries );
		}

		$debug_logging = isset( $data[ Constants::OPTION_AMAZON_DEBUG_LOGGING ] ) ? '1' : '0';
		\update_option( Constants::OPTION_AMAZON_DEBUG_LOGGING, $debug_logging );

		return true;
	}
}
