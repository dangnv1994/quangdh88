<?php
/**
 * Shopee product search and import screen.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\Shopee;

defined( 'ABSPATH' ) || exit;

class AdminPage {
	/**
	 * Register the admin screen and form handlers.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'admin_menu', array( $this, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_ajax_aah_shopee_import_all', array( $this, 'import_all_batch' ) );
		add_action( 'admin_post_aah_shopee_save_settings', array( $this, 'save_settings' ) );
		add_action( 'admin_post_aah_shopee_import_product', array( $this, 'import_product' ) );
	}

	/**
	 * Load the bulk-import script on the Shopee products screen.
	 *
	 * @param string $hook_suffix Current admin screen.
	 * @return void
	 */
	public function enqueue_assets( $hook_suffix ) {
		if ( 'ai-affiliate-hub_page_ai-affiliate-hub-shopee' !== $hook_suffix ) {
			return;
		}

		wp_enqueue_script( 'aah-shopee-import', AAH_URL . 'assets/js/shopee-import.js', array(), AAH_VERSION, true );
		wp_localize_script(
			'aah-shopee-import',
			'AAHShopeeImport',
			array(
				'ajaxUrl'  => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'aah_shopee_import_all' ),
				'confirm'  => __( 'Import all Shopee offers as draft Affiliate Links? This also generates descriptions using your configured OpenAI account.', 'ai-affiliate-hub' ),
				'working'  => __( 'Importing products and generating descriptions...', 'ai-affiliate-hub' ),
				'complete' => __( 'Import complete.', 'ai-affiliate-hub' ),
				'limit'    => __( 'Daily limit of 100 new products reached. Remaining new products were skipped.', 'ai-affiliate-hub' ),
				'failed'   => __( 'Import stopped. Review the error below and try again.', 'ai-affiliate-hub' ),
			)
		);
	}

	/**
	 * Add the Shopee screen below the plugin dashboard.
	 *
	 * @return void
	 */
	public function register_menu() {
		add_submenu_page(
			'ai-affiliate-hub',
			__( 'Shopee Products', 'ai-affiliate-hub' ),
			__( 'Shopee Products', 'ai-affiliate-hub' ),
			'manage_options',
			'ai-affiliate-hub-shopee',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render Shopee API settings and product search results.
	 *
	 * @return void
	 */
	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to access this page.', 'ai-affiliate-hub' ) );
		}

		$page_offset = isset( $_GET['aah_offset'] ) ? absint( $_GET['aah_offset'] ) : 0;
		$products    = array();
		$has_more    = false;
		$search_error = null;
		$settings    = get_option( 'aah_shopee_settings', array() );
		$settings    = is_array( $settings ) ? $settings : array();
		$configured  = ! empty( $settings['app_id'] ) && ! empty( $settings['secret'] );
		$sync_state  = get_option( Sync::STATE_KEY, array() );
		$next_sync   = wp_next_scheduled( Sync::DAILY_HOOK );
		$notice      = get_transient( $this->notice_key() );

		if ( false !== $notice ) {
			delete_transient( $this->notice_key() );
		}

		if ( isset( $_GET['aah_shopee_load'] ) && '1' === $_GET['aah_shopee_load'] ) {
			$result = ( new Shopee() )->list_products( $page_offset );
			if ( is_wp_error( $result ) ) {
				$search_error = $result->get_error_message();
			} else {
				$products = isset( $result['products'] ) && is_array( $result['products'] ) ? $result['products'] : array();
				$has_more = ! empty( $result['has_more'] );
			}
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Shopee Affiliate Products', 'ai-affiliate-hub' ); ?></h1>
			<p><?php esc_html_e( 'Connect the official Shopee Affiliate Open API to load and synchronize product offers.', 'ai-affiliate-hub' ); ?></p>

			<?php if ( is_array( $notice ) && isset( $notice['message'] ) ) : ?>
				<div class="notice <?php echo ! empty( $notice['success'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible">
					<p><?php echo esc_html( $notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<section class="aah-shopee-settings">
				<h2><?php esc_html_e( 'Shopee Affiliate Open API settings', 'ai-affiliate-hub' ); ?></h2>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="aah_shopee_save_settings">
					<?php wp_nonce_field( 'aah_shopee_save_settings', 'aah_shopee_settings_nonce' ); ?>
					<table class="form-table">
						<tr>
							<th scope="row"><label for="aah_shopee_app_id"><?php esc_html_e( 'App ID', 'ai-affiliate-hub' ); ?></label></th>
							<td><input type="text" class="regular-text" id="aah_shopee_app_id" name="aah_shopee_app_id" value="<?php echo isset( $settings['app_id'] ) ? esc_attr( $settings['app_id'] ) : ''; ?>" autocomplete="off" required></td>
						</tr>
						<tr>
							<th scope="row"><label for="aah_shopee_secret"><?php esc_html_e( 'App Secret', 'ai-affiliate-hub' ); ?></label></th>
							<td>
								<input type="password" class="regular-text" id="aah_shopee_secret" name="aah_shopee_secret" value="" autocomplete="new-password" placeholder="<?php echo $configured ? esc_attr__( 'Saved; leave blank to keep it', 'ai-affiliate-hub' ) : ''; ?>">
								<?php if ( $configured ) : ?>
									<p><label><input type="checkbox" name="aah_shopee_clear_secret" value="1"> <?php esc_html_e( 'Clear the saved secret', 'ai-affiliate-hub' ); ?></label></p>
								<?php endif; ?>
								<p class="description"><?php esc_html_e( 'Shopee API credentials are stored in this WordPress site. The saved secret is never displayed; do not share it.', 'ai-affiliate-hub' ); ?></p>
							</td>
						</tr>
					</table>
					<?php submit_button( __( 'Save API settings', 'ai-affiliate-hub' ) ); ?>
				</form>
			</section>

			<section class="aah-shopee-search">
				<h2><?php esc_html_e( 'Product offers', 'ai-affiliate-hub' ); ?></h2>
				<p><?php esc_html_e( 'Product offer requests use Shopee Affiliate Open API credentials and do not require a Shopee login session or browser cookie.', 'ai-affiliate-hub' ); ?></p>
				<p><?php esc_html_e( 'New offers are saved as drafts and are never published automatically. Up to 100 new products can be imported per site-local day; existing products may still be updated. Vietnamese descriptions use your configured OpenAI account and may incur charges. The public catalog is available with the [aah_shopee_products] shortcode.', 'ai-affiliate-hub' ); ?></p>
				<p><?php esc_html_e( 'Daily sync runs at 23:00 in the WordPress site timezone. WP-Cron may run it later if the site receives no request at the scheduled time; use a server cron for an exact start time.', 'ai-affiliate-hub' ); ?></p>
				<?php if ( $next_sync ) : ?>
					<p><?php echo esc_html( sprintf( __( 'Next scheduled sync: %s', 'ai-affiliate-hub' ), wp_date( 'Y-m-d H:i:s', $next_sync ) ) ); ?></p>
				<?php else : ?>
					<p><?php echo esc_html( $configured ? __( 'Daily sync is not scheduled yet; it will be scheduled on the next site request.', 'ai-affiliate-hub' ) : __( 'Daily sync is not scheduled. Save your Shopee Affiliate Open API credentials above.', 'ai-affiliate-hub' ) ); ?></p>
				<?php endif; ?>
				<?php if ( is_array( $sync_state ) && isset( $sync_state['status'] ) ) : ?>
					<?php if ( 'running' === $sync_state['status'] ) : ?>
						<p><?php echo esc_html( sprintf( __( 'Daily sync is running: %d products processed so far.', 'ai-affiliate-hub' ), isset( $sync_state['processed'] ) ? absint( $sync_state['processed'] ) : 0 ) ); ?></p>
					<?php elseif ( 'completed' === $sync_state['status'] ) : ?>
						<p><?php echo esc_html( sprintf( __( 'Last sync completed at %1$s. Added %2$d new products and updated %3$d existing products.', 'ai-affiliate-hub' ), isset( $sync_state['completed_at'] ) ? wp_date( 'Y-m-d H:i:s', absint( $sync_state['completed_at'] ) ) : '', isset( $sync_state['created'] ) ? absint( $sync_state['created'] ) : 0, isset( $sync_state['updated'] ) ? absint( $sync_state['updated'] ) : 0 ) ); ?></p>
					<?php elseif ( 'failed' === $sync_state['status'] && ! empty( $sync_state['error'] ) ) : ?>
						<div class="notice notice-error inline"><p><?php echo esc_html( sprintf( __( 'Last sync failed: %s', 'ai-affiliate-hub' ), $sync_state['error'] ) ); ?></p></div>
					<?php endif; ?>
				<?php endif; ?>
				<p>
					<button type="button" class="button button-primary" id="aah-shopee-import-all"><?php esc_html_e( 'Import all as drafts', 'ai-affiliate-hub' ); ?></button>
					<span id="aah-shopee-import-status" role="status" aria-live="polite"></span>
				</p>
				<form method="get">
					<input type="hidden" name="page" value="ai-affiliate-hub-shopee">
					<input type="hidden" name="aah_shopee_load" value="1">
					<input type="hidden" name="aah_offset" value="0">
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Load Shopee offers', 'ai-affiliate-hub' ); ?></button>
				</form>

				<?php if ( is_string( $search_error ) ) : ?>
					<div class="notice notice-error inline"><p><?php echo esc_html( $search_error ); ?></p></div>
				<?php elseif ( isset( $_GET['aah_shopee_load'] ) && '1' === $_GET['aah_shopee_load'] && empty( $products ) ) : ?>
					<p><?php esc_html_e( 'No eligible product offers were returned for this page.', 'ai-affiliate-hub' ); ?></p>
				<?php endif; ?>

				<?php if ( ! empty( $products ) ) : ?>
					<table class="widefat striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Product', 'ai-affiliate-hub' ); ?></th>
								<th><?php esc_html_e( 'Price range', 'ai-affiliate-hub' ); ?></th>
								<th><?php esc_html_e( 'Commission rate', 'ai-affiliate-hub' ); ?></th>
								<th><?php esc_html_e( 'Action', 'ai-affiliate-hub' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $products as $product ) : ?>
								<tr>
									<td>
										<?php if ( ! empty( $product['image_url'] ) ) : ?>
											<img src="<?php echo esc_url( $product['image_url'] ); ?>" alt="" width="56" height="56" style="object-fit:contain;vertical-align:middle;margin-right:8px">
										<?php endif; ?>
										<strong><?php echo esc_html( $product['name'] ); ?></strong><br>
										<small><?php echo esc_html( sprintf( __( 'Item ID: %s', 'ai-affiliate-hub' ), $product['item_id'] ) ); ?></small>
									</td>
									<td><?php echo esc_html( $this->format_price_range( $product['price_min'], $product['price_max'] ) ); ?></td>
									<td><?php echo esc_html( $product['commission_rate'] ); ?></td>
									<td>
										<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
											<input type="hidden" name="action" value="aah_shopee_import_product">
											<?php wp_nonce_field( 'aah_shopee_import_product', 'aah_shopee_import_nonce' ); ?>
											<input type="hidden" name="aah_offset" value="<?php echo esc_attr( $page_offset ); ?>">
											<input type="hidden" name="aah_product[item_id]" value="<?php echo esc_attr( $product['item_id'] ); ?>">
											<input type="hidden" name="aah_product[shop_id]" value="<?php echo esc_attr( $product['shop_id'] ); ?>">
											<input type="hidden" name="aah_product[name]" value="<?php echo esc_attr( $product['name'] ); ?>">
											<input type="hidden" name="aah_product[image_url]" value="<?php echo esc_attr( $product['image_url'] ); ?>">
											<input type="hidden" name="aah_product[video_url]" value="<?php echo esc_attr( $product['video_url'] ); ?>">
											<input type="hidden" name="aah_product[video_thumb]" value="<?php echo esc_attr( $product['video_thumb'] ); ?>">
											<input type="hidden" name="aah_product[price_min]" value="<?php echo esc_attr( $product['price_min'] ); ?>">
											<input type="hidden" name="aah_product[price_max]" value="<?php echo esc_attr( $product['price_max'] ); ?>">
											<input type="hidden" name="aah_product[commission_rate]" value="<?php echo esc_attr( $product['commission_rate'] ); ?>">
											<input type="hidden" name="aah_product[offer_url]" value="<?php echo esc_attr( $product['offer_url'] ); ?>">
											<button type="submit" class="button"><?php esc_html_e( 'Save as draft', 'ai-affiliate-hub' ); ?></button>
										</form>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
				<?php if ( isset( $_GET['aah_shopee_load'] ) && '1' === $_GET['aah_shopee_load'] ) : ?>
					<div class="tablenav">
						<div class="tablenav-pages">
							<?php if ( $page_offset > 0 ) : ?>
								<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ai-affiliate-hub-shopee', 'aah_shopee_load' => '1', 'aah_offset' => max( 0, $page_offset - 20 ) ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Previous page', 'ai-affiliate-hub' ); ?></a>
							<?php endif; ?>
							<?php if ( $has_more ) : ?>
								<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => 'ai-affiliate-hub-shopee', 'aah_shopee_load' => '1', 'aah_offset' => $page_offset + 20 ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Next page', 'ai-affiliate-hub' ); ?></a>
							<?php endif; ?>
						</div>
					</div>
				<?php endif; ?>
			</section>
		</div>
		<?php
	}

	/**
	 * Save Shopee Open API credentials without exposing the saved secret.
	 *
	 * @return void
	 */
	public function save_settings() {
		$this->check_access();
		check_admin_referer( 'aah_shopee_save_settings', 'aah_shopee_settings_nonce' );

		$current = get_option( 'aah_shopee_settings', array() );
		$current = is_array( $current ) ? $current : array();
		$app_id  = isset( $_POST['aah_shopee_app_id'] ) && is_string( $_POST['aah_shopee_app_id'] )
			? substr( sanitize_text_field( wp_unslash( $_POST['aah_shopee_app_id'] ) ), 0, 64 )
			: '';
		$secret  = isset( $current['secret'] ) ? (string) $current['secret'] : '';

		if ( isset( $_POST['aah_shopee_clear_secret'] ) ) {
			$secret = '';
		} elseif ( isset( $_POST['aah_shopee_secret'] ) && is_string( $_POST['aah_shopee_secret'] ) && '' !== trim( $_POST['aah_shopee_secret'] ) ) {
			$secret = substr( sanitize_text_field( wp_unslash( $_POST['aah_shopee_secret'] ) ), 0, 128 );
		}

		update_option(
			'aah_shopee_settings',
			array(
				'app_id' => $app_id,
				'secret' => $secret,
			),
			false
		);

		$this->set_notice( true, __( 'Shopee Open API settings saved.', 'ai-affiliate-hub' ) );
		wp_safe_redirect( admin_url( 'admin.php?page=ai-affiliate-hub-shopee' ) );
		exit;
	}

	/**
	 * Save a selected Shopee offer as a draft affiliate link.
	 *
	 * @return void
	 */
	public function import_product() {
		$this->check_access();
		check_admin_referer( 'aah_shopee_import_product', 'aah_shopee_import_nonce' );

		$product = isset( $_POST['aah_product'] ) && is_array( $_POST['aah_product'] )
			? wp_unslash( $_POST['aah_product'] )
			: array();
		$item_id = isset( $product['item_id'] ) && is_scalar( $product['item_id'] ) ? sanitize_text_field( (string) $product['item_id'] ) : '';
		$name    = isset( $product['name'] ) && is_string( $product['name'] ) ? sanitize_text_field( $product['name'] ) : '';
		$url     = isset( $product['offer_url'] ) && is_string( $product['offer_url'] ) ? esc_url_raw( $product['offer_url'], array( 'https' ) ) : '';
		$api      = new Shopee();
		$importer = new Importer();

		if ( '' === $item_id || '' === $name || ! $api->is_shopee_url( $url ) ) {
			$this->set_notice( false, __( 'The product data or affiliate URL is invalid. Load the offers again and retry.', 'ai-affiliate-hub' ) );
		} else {
			$existing = get_posts(
				array(
					'post_type'      => 'aah_affiliate_link',
					'post_status'    => array( 'draft', 'pending', 'publish', 'private', 'trash' ),
					'posts_per_page' => 1,
					'fields'         => 'ids',
					'meta_key'       => '_aah_shopee_item_id',
					'meta_value'     => $item_id,
				)
			);

			if ( ! empty( $existing ) ) {
				$this->set_notice( false, __( 'This Shopee item is already saved as an Affiliate Link.', 'ai-affiliate-hub' ) );
			} else {
				$reserved = $importer->reserve_daily_import_slot();
				if ( is_wp_error( $reserved ) ) {
					$this->set_notice( false, $reserved->get_error_message() );
				} else {
					$post_id = wp_insert_post(
						array(
							'post_type'   => 'aah_affiliate_link',
							'post_status' => 'draft',
							'post_title'  => $name,
						),
						true
					);

					if ( is_wp_error( $post_id ) || ! $post_id ) {
						$importer->release_daily_import_slot();
						$message = is_wp_error( $post_id ) ? $post_id->get_error_message() : __( 'WordPress could not create the Affiliate Link.', 'ai-affiliate-hub' );
						$this->set_notice( false, sprintf( __( 'Could not save this product: %s', 'ai-affiliate-hub' ), $message ) );
					} else {
						update_post_meta( $post_id, '_aah_destination_url', $url );
						update_post_meta( $post_id, '_aah_product_id', 0 );
						update_post_meta( $post_id, '_aah_shopee_item_id', $item_id );
						update_post_meta( $post_id, '_aah_shopee_shop_id', isset( $product['shop_id'] ) && is_scalar( $product['shop_id'] ) ? sanitize_text_field( (string) $product['shop_id'] ) : '' );
						update_post_meta( $post_id, '_aah_shopee_image_url', isset( $product['image_url'] ) && is_string( $product['image_url'] ) ? esc_url_raw( $product['image_url'], array( 'https' ) ) : '' );
						update_post_meta( $post_id, '_aah_shopee_video_url', isset( $product['video_url'] ) && is_string( $product['video_url'] ) ? esc_url_raw( $product['video_url'], array( 'https' ) ) : '' );
						update_post_meta( $post_id, '_aah_shopee_video_thumb', isset( $product['video_thumb'] ) && is_string( $product['video_thumb'] ) ? esc_url_raw( $product['video_thumb'], array( 'https' ) ) : '' );
						update_post_meta( $post_id, '_aah_shopee_price_min', isset( $product['price_min'] ) && is_scalar( $product['price_min'] ) ? sanitize_text_field( (string) $product['price_min'] ) : '' );
						update_post_meta( $post_id, '_aah_shopee_price_max', isset( $product['price_max'] ) && is_scalar( $product['price_max'] ) ? sanitize_text_field( (string) $product['price_max'] ) : '' );
						update_post_meta( $post_id, '_aah_shopee_commission_rate', isset( $product['commission_rate'] ) && is_scalar( $product['commission_rate'] ) ? sanitize_text_field( (string) $product['commission_rate'] ) : '' );
						$this->set_notice( true, __( 'Shopee product saved as a draft Affiliate Link.', 'ai-affiliate-hub' ) );
					}
				}
			}
		}

		$page_offset = isset( $_POST['aah_offset'] ) ? absint( $_POST['aah_offset'] ) : 0;
		$redirect = add_query_arg(
			array(
				'page'            => 'ai-affiliate-hub-shopee',
				'aah_shopee_load' => '1',
				'aah_offset'      => $page_offset,
			),
			admin_url( 'admin.php' )
		);
		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Import one Shopee API page; the browser requests subsequent pages in turn.
	 *
	 * @return void
	 */
	public function import_all_batch() {
		check_ajax_referer( 'aah_shopee_import_all', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to import Shopee products.', 'ai-affiliate-hub' ) ), 403 );
		}

		$page_offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$result = ( new Importer() )->import_page( $page_offset );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ), 502 );
		}

		wp_send_json_success( $result );
	}

	/**
	 * Stop requests from users without access to plugin settings.
	 *
	 * @return void
	 */
	private function check_access() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage Shopee products.', 'ai-affiliate-hub' ) );
		}
	}

	/**
	 * Save a one-time notice for the current administrator.
	 *
	 * @param bool   $success Whether the operation succeeded.
	 * @param string $message Notice text.
	 * @return void
	 */
	private function set_notice( $success, $message ) {
		set_transient(
			$this->notice_key(),
			array(
				'success' => (bool) $success,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
	}

	/**
	 * Get the current administrator's transient key.
	 *
	 * @return string
	 */
	private function notice_key() {
		return 'aah_shopee_notice_' . get_current_user_id();
	}

	/**
	 * Format a returned product price range.
	 *
	 * @param string $minimum Minimum price.
	 * @param string $maximum Maximum price.
	 * @return string
	 */
	private function format_price_range( $minimum, $maximum ) {
		if ( '' === $minimum && '' === $maximum ) {
			return '-';
		}

		if ( '' === $maximum || $minimum === $maximum ) {
			return $minimum;
		}

		if ( '' === $minimum ) {
			return $maximum;
		}

		return $minimum . ' - ' . $maximum;
	}
}
