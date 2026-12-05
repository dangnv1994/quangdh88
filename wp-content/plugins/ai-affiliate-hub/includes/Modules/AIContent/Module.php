<?php
/**
 * AI content generation module.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules\AIContent;

use AiAffiliateHub\Integrations\OpenAI\AdminPage as OpenAIAdminPage;
use AiAffiliateHub\Integrations\OpenAI\OpenAI;
use AiAffiliateHub\Modules\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

class Module extends BaseModule {
	protected function get_id() {
		return 'ai_content';
	}

	public function init() {
		parent::init();
		add_action( 'add_meta_boxes_aah_affiliate_link', array( $this, 'register_meta_box' ) );
		add_action( 'save_post_aah_affiliate_link', array( $this, 'save_product_content' ), 10, 2 );
		add_action( 'wp_ajax_aah_generate_product_content', array( $this, 'generate_product_content' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		if ( is_admin() ) {
			( new OpenAIAdminPage() )->init();
		}
	}

	/**
	 * Register editable AI-generated product and social content fields.
	 *
	 * @return void
	 */
	public function register_meta_box() {
		add_meta_box(
			'aah-ai-product-content',
			__( 'AI product and social content', 'ai-affiliate-hub' ),
			array( $this, 'render_meta_box' ),
			'aah_affiliate_link',
			'normal',
			'default'
		);
	}

	/**
	 * Render the content fields and generation control.
	 *
	 * @param \WP_Post $post Affiliate link post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'aah_save_product_content', 'aah_product_content_nonce' );
		$fields = array(
			'product_description' => __( 'Product description', 'ai-affiliate-hub' ),
			'facebook_caption'    => __( 'Facebook caption', 'ai-affiliate-hub' ),
			'tiktok_caption'      => __( 'TikTok caption', 'ai-affiliate-hub' ),
			'tiktok_script'       => __( 'TikTok video script', 'ai-affiliate-hub' ),
		);
		?>
		<p><?php esc_html_e( 'Generate Vietnamese copy based only on the product title. Review and edit the result before sharing; this does not publish to social networks.', 'ai-affiliate-hub' ); ?></p>
		<p>
			<button
				type="button"
				class="button button-secondary"
				id="aah-generate-product-content"
				data-post-id="<?php echo esc_attr( $post->ID ); ?>"
				data-nonce="<?php echo esc_attr( wp_create_nonce( 'aah_generate_product_content_' . $post->ID ) ); ?>"
			><?php esc_html_e( 'Generate content with AI', 'ai-affiliate-hub' ); ?></button>
			<span class="spinner" id="aah-generate-product-content-spinner"></span>
			<span id="aah-generate-product-content-status" role="status" aria-live="polite"></span>
		</p>
		<?php foreach ( $fields as $key => $label ) : ?>
			<p>
				<label for="aah_<?php echo esc_attr( $key ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label><br>
				<textarea class="large-text" rows="5" id="aah_<?php echo esc_attr( $key ); ?>" name="aah_product_content[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( get_post_meta( $post->ID, '_aah_' . $key, true ) ); ?></textarea>
			</p>
		<?php endforeach; ?>
		<?php
	}

	/**
	 * Save edited content fields from the affiliate-link editor.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function save_product_content( $post_id, $post ) {
		if ( ! isset( $_POST['aah_product_content_nonce'] ) || ! is_string( $_POST['aah_product_content_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aah_product_content_nonce'] ) ), 'aah_save_product_content' ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) || ! $post instanceof \WP_Post ) {
			return;
		}

		$fields = array( 'product_description', 'facebook_caption', 'tiktok_caption', 'tiktok_script' );
		$input  = isset( $_POST['aah_product_content'] ) && is_array( $_POST['aah_product_content'] ) ? wp_unslash( $_POST['aah_product_content'] ) : array();
		foreach ( $fields as $field ) {
			if ( isset( $input[ $field ] ) && is_string( $input[ $field ] ) ) {
				update_post_meta( $post_id, '_aah_' . $field, sanitize_textarea_field( $input[ $field ] ) );
			}
		}
	}

	/**
	 * Generate and store content for an affiliate product.
	 *
	 * @return void
	 */
	public function generate_product_content() {
		$post_id = isset( $_POST['post_id'] ) && is_scalar( $_POST['post_id'] ) ? absint( wp_unslash( $_POST['post_id'] ) ) : 0;
		if ( ! $post_id || ! check_ajax_referer( 'aah_generate_product_content_' . $post_id, 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'The request expired. Reload the product editor and try again.', 'ai-affiliate-hub' ) ), 403 );
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to edit this product.', 'ai-affiliate-hub' ) ), 403 );
		}

		$post = get_post( $post_id );
		if ( ! $post instanceof \WP_Post || 'aah_affiliate_link' !== $post->post_type ) {
			wp_send_json_error( array( 'message' => __( 'The affiliate product could not be found.', 'ai-affiliate-hub' ) ), 404 );
		}

		$content = ( new OpenAI() )->generate_product_content( $post->post_title );
		if ( is_wp_error( $content ) ) {
			wp_send_json_error( array( 'message' => $content->get_error_message() ), 400 );
		}

		foreach ( $content as $field => $value ) {
			update_post_meta( $post_id, '_aah_' . $field, $value );
		}

		wp_send_json_success( array( 'content' => $content ) );
	}

	/**
	 * Load the generation script only on affiliate-link edit screens.
	 *
	 * @param string $hook_suffix Current admin page hook.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		$screen = get_current_screen();
		if ( ! $screen || 'aah_affiliate_link' !== $screen->post_type ) {
			return;
		}

		wp_enqueue_script( 'aah-ai-content', AAH_URL . 'assets/js/ai-content.js', array(), AAH_VERSION, true );
		wp_localize_script(
			'aah-ai-content',
			'AAHAIContent',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'strings'  => array(
					'working' => __( 'Generating content...', 'ai-affiliate-hub' ),
					'success' => __( 'Content generated. Review it and click Update to save your edits.', 'ai-affiliate-hub' ),
					'failure' => __( 'Could not generate content. Try again.', 'ai-affiliate-hub' ),
				),
			)
		);
	}
}
