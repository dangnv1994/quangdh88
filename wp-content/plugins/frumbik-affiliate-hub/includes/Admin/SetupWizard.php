<?php
/**
 * Setup Wizard
 *
 * Provides a first-run setup experience for Affiliate Hub.
 *
 * @package    AffiliateHub
 * @subpackage Admin
 * @since      1.1.0
 */

namespace Frumbik\AffiliateHub\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Setup Wizard class.
 */
class SetupWizard {

	/**
	 * Wizard page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'frumbik-setup-wizard';

	/**
	 * AJAX action name.
	 *
	 * @var string
	 */
	const AJAX_ACTION = 'frumbik_setup_wizard_save';

	/**
	 * Nonce action name.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'frumbik_setup_wizard';

	/**
	 * Constructor — register hooks.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_page' ) );
		add_action( 'admin_init', array( $this, 'maybe_redirect' ) );
		add_action( 'wp_ajax_' . self::AJAX_ACTION, array( $this, 'ajax_save_step' ) );
	}

	/**
	 * Check transient and redirect to wizard on first activation.
	 *
	 * @return void
	 */
	public function maybe_redirect() {
		if ( ! get_transient( 'frumbik_activation_redirect' ) ) {
			return;
		}

		delete_transient( 'frumbik_activation_redirect' );

		if ( get_option( 'frumbik_setup_wizard_completed' ) ) {
			return;
		}

		// Do not redirect during AJAX, bulk-activation, or network admin.
		if ( wp_doing_ajax() || is_network_admin() || isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect guard.
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE_SLUG ) );
		exit;
	}

	/**
	 * Register a hidden admin page (no menu item).
	 *
	 * @return void
	 */
	public function register_page() {
		add_submenu_page(
			'', // null parent — hidden page.
			__( 'Affiliate Hub Setup', 'frumbik-affiliate-hub' ),
			__( 'Setup Wizard', 'frumbik-affiliate-hub' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_wizard' )
		);
	}

	/**
	 * Render the full setup wizard page.
	 *
	 * @return void
	 */
	public function render_wizard() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'frumbik-affiliate-hub' ) );
		}

		// Enqueue wizard assets.
		wp_enqueue_style(
			'frumbik-setup-wizard',
			FRUMBIK_URL . 'assets/css/setup-wizard.css',
			array(),
			FRUMBIK_VERSION
		);

		wp_enqueue_script(
			'frumbik-setup-wizard',
			FRUMBIK_URL . 'assets/js/setup-wizard.js',
			array( 'jquery' ),
			FRUMBIK_VERSION,
			true
		);

		$wizard_chrome_css = '
			#adminmenumain,
			#wpadminbar,
			#wpfooter {
				display: none !important;
			}
			#wpcontent,
			#wpbody-content {
				margin-left: 0 !important;
				padding-left: 0 !important;
			}
			html.wp-toolbar {
				padding-top: 0 !important;
			}
		';
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Static CSS string, no user-controlled data.
	wp_add_inline_style( 'frumbik-setup-wizard', $wizard_chrome_css );

		wp_localize_script(
			'frumbik-setup-wizard',
			'frumbikWizard',
			array(
				'ajax_url'      => admin_url( 'admin-ajax.php' ),
				'nonce'         => wp_create_nonce( self::NONCE_ACTION ),
				'site_url'      => site_url( '/' ),
				'links_url'     => admin_url( 'edit.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK ),
				'new_link_url'  => admin_url( 'post-new.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK ),
				'settings_url'  => admin_url( 'admin.php?page=frumbik-unified-settings' ),
			)
		);

		$link_prefix  = get_option( Constants::OPTION_LINK_PREFIX, 'go' );
		$site_url     = site_url( '/' );
		?>
		<div class="affiliate-hub-wizard-wrap">
			<div class="affiliate-hub-wizard">

				<!-- Header -->
				<div class="affiliate-hub-wizard-header">
					<h1 class="affiliate-hub-wizard-logo">
						<span class="dashicons dashicons-admin-links"></span>
						<?php echo esc_html__( 'Affiliate Hub', 'frumbik-affiliate-hub' ); ?>
					</h1>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK ) ); ?>" class="affiliate-hub-wizard-skip">
						<?php echo esc_html__( 'Skip Setup', 'frumbik-affiliate-hub' ); ?>
					</a>
				</div>

				<!-- Progress Bar -->
				<div class="affiliate-hub-wizard-progress">
					<div class="affiliate-hub-wizard-steps">
						<?php
						$steps = array(
							1 => __( 'Welcome', 'frumbik-affiliate-hub' ),
							2 => __( 'Defaults', 'frumbik-affiliate-hub' ),
							3 => __( 'Modules', 'frumbik-affiliate-hub' ),
							4 => __( 'Done', 'frumbik-affiliate-hub' ),
						);
						foreach ( $steps as $num => $label ) :
							?>
							<div class="affiliate-hub-wizard-step<?php echo 1 === $num ? ' active' : ''; ?>" data-step="<?php echo absint( $num ); ?>">
								<span class="affiliate-hub-wizard-step-number"><?php echo absint( $num ); ?></span>
								<span class="affiliate-hub-wizard-step-label"><?php echo esc_html( $label ); ?></span>
							</div>
						<?php endforeach; ?>
					</div>
					<div class="affiliate-hub-wizard-progress-bar">
						<div class="affiliate-hub-wizard-progress-fill" style="width: 25%;"></div>
					</div>
				</div>

				<!-- Step 1: Welcome -->
				<div class="affiliate-hub-wizard-step-content active" data-step="1">
					<div class="affiliate-hub-wizard-step-inner">
						<h2><?php echo esc_html__( 'Welcome to Affiliate Hub!', 'frumbik-affiliate-hub' ); ?></h2>
						<p class="affiliate-hub-wizard-description">
							<?php echo esc_html__( 'Let\'s get your affiliate link management set up in just a few steps. You can always change these settings later.', 'frumbik-affiliate-hub' ); ?>
						</p>

						<div class="affiliate-hub-wizard-field">
							<label for="affiliate-hub-link-prefix"><?php echo esc_html__( 'Link Prefix', 'frumbik-affiliate-hub' ); ?></label>
							<p class="affiliate-hub-wizard-field-desc">
								<?php echo esc_html__( 'This prefix appears in your cloaked affiliate URLs.', 'frumbik-affiliate-hub' ); ?>
							</p>
							<input
								type="text"
								id="affiliate-hub-link-prefix"
								name="link_prefix"
								value="<?php echo esc_attr( $link_prefix ); ?>"
								class="affiliate-hub-wizard-input"
								placeholder="go"
								pattern="[a-zA-Z0-9\-]+"
							/>
							<p class="affiliate-hub-wizard-preview">
								<?php echo esc_html__( 'Preview:', 'frumbik-affiliate-hub' ); ?>
								<code>
									<span class="affiliate-hub-wizard-preview-domain"><?php echo esc_html( $site_url ); ?></span><span class="affiliate-hub-wizard-preview-prefix"><?php echo esc_html( $link_prefix ); ?></span>/your-link
								</code>
							</p>
						</div>
					</div>

					<div class="affiliate-hub-wizard-actions">
						<div></div>
						<button type="button" class="button button-primary affiliate-hub-wizard-next" data-step="1">
							<?php echo esc_html__( 'Next', 'frumbik-affiliate-hub' ); ?>
							<span class="dashicons dashicons-arrow-right-alt2"></span>
						</button>
					</div>
				</div>

				<!-- Step 2: Link Defaults -->
				<div class="affiliate-hub-wizard-step-content" data-step="2">
					<div class="affiliate-hub-wizard-step-inner">
						<h2><?php echo esc_html__( 'Link Defaults', 'frumbik-affiliate-hub' ); ?></h2>
						<p class="affiliate-hub-wizard-description">
							<?php echo esc_html__( 'Configure default settings for your affiliate links.', 'frumbik-affiliate-hub' ); ?>
						</p>

						<div class="affiliate-hub-wizard-field">
							<label><?php echo esc_html__( 'Redirect Type', 'frumbik-affiliate-hub' ); ?></label>
							<p class="affiliate-hub-wizard-field-desc">
								<?php echo esc_html__( 'Choose how affiliate link redirects work.', 'frumbik-affiliate-hub' ); ?>
							</p>
							<div class="affiliate-hub-wizard-radio-group">
								<label class="affiliate-hub-wizard-radio">
									<input type="radio" name="redirect_type" value="301" checked />
									<span class="affiliate-hub-wizard-radio-label">
										<strong><?php echo esc_html__( '301 Permanent', 'frumbik-affiliate-hub' ); ?></strong>
										<span><?php echo esc_html__( 'Best for SEO. Tells search engines the redirect is permanent.', 'frumbik-affiliate-hub' ); ?></span>
									</span>
								</label>
								<label class="affiliate-hub-wizard-radio">
									<input type="radio" name="redirect_type" value="302" />
									<span class="affiliate-hub-wizard-radio-label">
										<strong><?php echo esc_html__( '302 Temporary', 'frumbik-affiliate-hub' ); ?></strong>
										<span><?php echo esc_html__( 'For links you may change later. Search engines preserve the original URL.', 'frumbik-affiliate-hub' ); ?></span>
									</span>
								</label>
							</div>
						</div>

						<div class="affiliate-hub-wizard-field">
							<label><?php echo esc_html__( 'Link Attributes', 'frumbik-affiliate-hub' ); ?></label>
							<div class="affiliate-hub-wizard-checkbox-group">
								<label class="affiliate-hub-wizard-checkbox">
									<input type="checkbox" name="nofollow" value="1" checked />
									<span><?php echo esc_html__( 'Add nofollow to all links', 'frumbik-affiliate-hub' ); ?></span>
								</label>
								<label class="affiliate-hub-wizard-checkbox">
									<input type="checkbox" name="sponsored" value="1" />
									<span><?php echo esc_html__( 'Mark all links as sponsored', 'frumbik-affiliate-hub' ); ?></span>
								</label>
							</div>
						</div>
					</div>

					<div class="affiliate-hub-wizard-actions">
						<button type="button" class="button affiliate-hub-wizard-prev" data-step="2">
							<span class="dashicons dashicons-arrow-left-alt2"></span>
							<?php echo esc_html__( 'Back', 'frumbik-affiliate-hub' ); ?>
						</button>
						<button type="button" class="button button-primary affiliate-hub-wizard-next" data-step="2">
							<?php echo esc_html__( 'Next', 'frumbik-affiliate-hub' ); ?>
							<span class="dashicons dashicons-arrow-right-alt2"></span>
						</button>
					</div>
				</div>

				<!-- Step 3: Modules -->
				<div class="affiliate-hub-wizard-step-content" data-step="3">
					<div class="affiliate-hub-wizard-step-inner">
						<h2><?php echo esc_html__( 'Modules', 'frumbik-affiliate-hub' ); ?></h2>
						<p class="affiliate-hub-wizard-description">
							<?php echo esc_html__( 'Enable the features you need. You can change these anytime in Settings.', 'frumbik-affiliate-hub' ); ?>
						</p>

						<div class="affiliate-hub-wizard-modules">
							<div class="affiliate-hub-wizard-module">
								<div class="affiliate-hub-wizard-module-info">
									<strong><?php echo esc_html__( 'Enhanced Analytics', 'frumbik-affiliate-hub' ); ?></strong>
									<p><?php echo esc_html__( 'Detailed click tracking with browser, device, and traffic source data.', 'frumbik-affiliate-hub' ); ?></p>
								</div>
								<label class="affiliate-hub-wizard-toggle">
									<input type="checkbox" name="module_analytics" value="1" checked />
									<span class="affiliate-hub-wizard-toggle-slider"></span>
								</label>
							</div>

							<div class="affiliate-hub-wizard-module">
								<div class="affiliate-hub-wizard-module-info">
									<strong><?php echo esc_html__( 'GeoLocation Tracking', 'frumbik-affiliate-hub' ); ?></strong>
									<p><?php echo esc_html__( 'Track visitor locations for geographic performance insights.', 'frumbik-affiliate-hub' ); ?></p>
								</div>
								<label class="affiliate-hub-wizard-toggle">
									<input type="checkbox" name="module_geolocation" value="1" checked />
									<span class="affiliate-hub-wizard-toggle-slider"></span>
								</label>
							</div>

							<div class="affiliate-hub-wizard-module">
								<div class="affiliate-hub-wizard-module-info">
									<strong><?php echo esc_html__( 'Keywords Autolinker', 'frumbik-affiliate-hub' ); ?></strong>
									<p><?php echo esc_html__( 'Automatically convert keywords in your content to affiliate links.', 'frumbik-affiliate-hub' ); ?></p>
								</div>
								<label class="affiliate-hub-wizard-toggle">
									<input type="checkbox" name="module_autolinker" value="1" />
									<span class="affiliate-hub-wizard-toggle-slider"></span>
								</label>
							</div>

							<div class="affiliate-hub-wizard-module">
								<div class="affiliate-hub-wizard-module-info">
									<strong><?php echo esc_html__( 'Link Scanner', 'frumbik-affiliate-hub' ); ?></strong>
									<p><?php echo esc_html__( 'Scan your site for broken or outdated affiliate links.', 'frumbik-affiliate-hub' ); ?></p>
								</div>
								<label class="affiliate-hub-wizard-toggle">
									<input type="checkbox" name="module_linkscanner" value="1" />
									<span class="affiliate-hub-wizard-toggle-slider"></span>
								</label>
							</div>
						</div>
					</div>

					<div class="affiliate-hub-wizard-actions">
						<button type="button" class="button affiliate-hub-wizard-prev" data-step="3">
							<span class="dashicons dashicons-arrow-left-alt2"></span>
							<?php echo esc_html__( 'Back', 'frumbik-affiliate-hub' ); ?>
						</button>
						<button type="button" class="button button-primary affiliate-hub-wizard-next" data-step="3">
							<?php echo esc_html__( 'Next', 'frumbik-affiliate-hub' ); ?>
							<span class="dashicons dashicons-arrow-right-alt2"></span>
						</button>
					</div>
				</div>

				<!-- Step 4: Success -->
				<div class="affiliate-hub-wizard-step-content" data-step="4">
					<div class="affiliate-hub-wizard-step-inner affiliate-hub-wizard-success">
						<div class="affiliate-hub-wizard-success-icon">
							<span class="dashicons dashicons-yes-alt"></span>
						</div>
						<h2><?php echo esc_html__( 'You\'re all set!', 'frumbik-affiliate-hub' ); ?></h2>
						<p class="affiliate-hub-wizard-description">
							<?php echo esc_html__( 'Affiliate Hub is configured and ready to use. Start managing your affiliate links now.', 'frumbik-affiliate-hub' ); ?>
						</p>

						<div class="affiliate-hub-wizard-success-actions">
							<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK ) ); ?>" class="button button-primary button-hero">
								<?php echo esc_html__( 'Create Your First Link', 'frumbik-affiliate-hub' ); ?>
							</a>
							<a href="<?php echo esc_url( admin_url( 'admin.php?page=frumbik-unified-settings' ) ); ?>" class="button button-secondary">
								<?php echo esc_html__( 'Go to Settings', 'frumbik-affiliate-hub' ); ?>
							</a>
						</div>
					</div>
				</div>

			</div><!-- .affiliate-hub-wizard -->
		</div><!-- .affiliate-hub-wizard-wrap -->

		<?php
	}

	/**
	 * AJAX handler for saving wizard step data.
	 *
	 * @return void
	 */
	public function ajax_save_step() {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Permission denied.', 'frumbik-affiliate-hub' ) ), 403 );
		}

		$step = isset( $_POST['step'] ) ? absint( $_POST['step'] ) : 0;

		if ( $step < 1 || $step > 4 ) {
			wp_send_json_error( array( 'message' => __( 'Invalid step.', 'frumbik-affiliate-hub' ) ) );
		}

		switch ( $step ) {
			case 1:
				$prefix = isset( $_POST['link_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['link_prefix'] ) ) : 'go';
				// Validate: alphanumeric and hyphens only.
				$prefix = preg_replace( '/[^a-zA-Z0-9\-]/', '', $prefix );
				if ( empty( $prefix ) ) {
					$prefix = 'go';
				}
				$old_prefix = get_option( Constants::OPTION_LINK_PREFIX, 'go' );
				update_option( Constants::OPTION_LINK_PREFIX, $prefix );

				// New prefix = stale rewrite rules; schedule the deferred flush
				// (consumed on the next admin_init) and drop the cached prefix
				// whitelist used by FastRedirect.
				if ( $old_prefix !== $prefix ) {
					set_transient( 'frumbik_flush_rewrite_rules', true, HOUR_IN_SECONDS );
					wp_cache_delete( 'frumbik_enabled_prefixes', 'frumbik_fast' );
				}
				break;

			case 2:
				$redirect_type = isset( $_POST['redirect_type'] ) ? sanitize_text_field( wp_unslash( $_POST['redirect_type'] ) ) : Constants::REDIRECT_301;
				if ( ! in_array( $redirect_type, array( Constants::REDIRECT_301, Constants::REDIRECT_302 ), true ) ) {
					$redirect_type = Constants::REDIRECT_301;
				}
				update_option( Constants::OPTION_REDIRECT_TYPE, $redirect_type );

				$nofollow  = isset( $_POST['nofollow'] ) ? true : false;
				$sponsored = isset( $_POST['sponsored'] ) ? true : false;
				update_option( Constants::OPTION_NOFOLLOW_LINKS, $nofollow );
				update_option( Constants::OPTION_SPONSORED_LINKS, $sponsored );
				break;

			case 3:
				$analytics    = isset( $_POST['module_analytics'] ) ? '1' : '0';
				$geolocation  = isset( $_POST['module_geolocation'] ) ? '1' : '0';
				$autolinker   = isset( $_POST['module_autolinker'] ) ? '1' : '0';
				$linkscanner  = isset( $_POST['module_linkscanner'] ) ? '1' : '0';

				update_option( Constants::OPTION_ENHANCED_ANALYTICS_ENABLED, $analytics );
				update_option( Constants::OPTION_ENABLE_GEOLOCATION, $geolocation );
				update_option( Constants::OPTION_AUTOLINKER_ENABLED, $autolinker );
				update_option( Constants::OPTION_LINKSCANNER_ENABLED, $linkscanner );
				break;

			case 4:
				// Mark wizard as complete.
				update_option( 'frumbik_setup_wizard_completed', true );
				break;
		}

		wp_send_json_success( array(
			'step'    => $step,
			'message' => __( 'Settings saved.', 'frumbik-affiliate-hub' ),
		) );
	}
}
