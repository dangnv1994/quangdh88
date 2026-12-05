<?php
/**
 * OpenAI settings screen.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\OpenAI;

defined( 'ABSPATH' ) || exit;

class AdminPage {
	/**
	 * Register the AI settings screen and form handler.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 11 );
		add_action( 'admin_post_aah_openai_save_settings', array( $this, 'save_settings' ) );
	}

	/**
	 * Add an AI content submenu below the plugin dashboard.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'ai-affiliate-hub',
			__( 'AI Content Settings', 'ai-affiliate-hub' ),
			__( 'AI Content', 'ai-affiliate-hub' ),
			'manage_options',
			'ai-affiliate-hub-ai-content',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the API key settings page.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ai-affiliate-hub' ) );
		}

		$settings = get_option( 'aah_openai_settings', array() );
		$notice   = get_transient( $this->notice_key() );
		if ( false !== $notice ) {
			delete_transient( $this->notice_key() );
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'AI Content Settings', 'ai-affiliate-hub' ); ?></h1>
			<p><?php esc_html_e( 'The product title is sent to OpenAI to generate Vietnamese product and social content. The plugin does not publish to Facebook or TikTok.', 'ai-affiliate-hub' ); ?></p>

			<?php if ( is_array( $notice ) && isset( $notice['message'] ) ) : ?>
				<div class="notice <?php echo ! empty( $notice['success'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="aah_openai_save_settings">
				<?php wp_nonce_field( 'aah_openai_save_settings', 'aah_openai_settings_nonce' ); ?>
				<table class="form-table">
					<tr>
						<th scope="row"><label for="aah_openai_api_key"><?php esc_html_e( 'OpenAI API key', 'ai-affiliate-hub' ); ?></label></th>
						<td>
							<input type="password" class="regular-text" id="aah_openai_api_key" name="aah_openai_api_key" value="" autocomplete="new-password" placeholder="<?php echo ! empty( $settings['api_key'] ) ? esc_attr__( 'Saved; leave blank to keep it', 'ai-affiliate-hub' ) : ''; ?>">
							<?php if ( ! empty( $settings['api_key'] ) ) : ?>
								<p><label><input type="checkbox" name="aah_openai_clear_api_key" value="1"> <?php esc_html_e( 'Clear the saved API key', 'ai-affiliate-hub' ); ?></label></p>
							<?php endif; ?>
							<p class="description"><?php esc_html_e( 'The key is stored in this WordPress site and is never displayed after saving. OpenAI usage may incur charges on your account.', 'ai-affiliate-hub' ); ?></p>
						</td>
					</tr>
				</table>
				<?php submit_button( __( 'Save API key', 'ai-affiliate-hub' ) ); ?>
			</form>
		</div>
		<?php
	}

	/**
	 * Save the API key without exposing the saved value.
	 *
	 * @return void
	 */
	public function save_settings() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage AI settings.', 'ai-affiliate-hub' ) );
		}
		check_admin_referer( 'aah_openai_save_settings', 'aah_openai_settings_nonce' );

		$current = get_option( 'aah_openai_settings', array() );
		$api_key = isset( $current['api_key'] ) ? (string) $current['api_key'] : '';
		if ( isset( $_POST['aah_openai_clear_api_key'] ) ) {
			$api_key = '';
		} elseif ( isset( $_POST['aah_openai_api_key'] ) && is_string( $_POST['aah_openai_api_key'] ) && '' !== trim( $_POST['aah_openai_api_key'] ) ) {
			$api_key = substr( sanitize_text_field( wp_unslash( $_POST['aah_openai_api_key'] ) ), 0, 256 );
		}

		update_option( 'aah_openai_settings', array( 'api_key' => $api_key ), false );
		set_transient(
			$this->notice_key(),
			array(
				'success' => true,
				'message' => __( 'OpenAI API settings saved.', 'ai-affiliate-hub' ),
			),
			MINUTE_IN_SECONDS
		);

		wp_safe_redirect( admin_url( 'admin.php?page=ai-affiliate-hub-ai-content' ) );
		exit;
	}

	/**
	 * Get a per-user notice key.
	 *
	 * @return string
	 */
	private function notice_key() {
		return 'aah_openai_notice_' . get_current_user_id();
	}
}
