<?php
/**
 * Product management module.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules\Products;

use AiAffiliateHub\Modules\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

class Module extends BaseModule {
	protected function get_id() {
		return 'products';
	}

	public function init() {
		parent::init();
		add_action( 'init', array( $this, 'register_post_type' ), 0 );
		add_action( 'init', array( $this, 'register_redirect_route' ), 0 );
		add_filter( 'query_vars', array( $this, 'register_query_var' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_meta_box' ) );
		add_action( 'save_post_aah_affiliate_link', array( $this, 'save_link' ), 10, 2 );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_shopee_catalog_style' ) );
		add_shortcode( 'aah_shopee_products', array( $this, 'render_shopee_catalog' ) );
	}

	/**
	 * Load catalog styles before the theme renders its document head.
	 *
	 * @return void
	 */
	public function enqueue_shopee_catalog_style() {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_post();
		if ( $post instanceof \WP_Post && has_shortcode( $post->post_content, 'aah_shopee_products' ) ) {
			wp_enqueue_style( 'aah-shopee-catalog', AAH_URL . 'assets/css/shopee-catalog.css', array(), AAH_VERSION );
		}
	}

	/**
	 * Render the public catalog of imported Shopee affiliate offers.
	 *
	 * @param array $attributes Shortcode attributes.
	 * @return string
	 */
	public function render_shopee_catalog( $attributes ) {
		$attributes = shortcode_atts( array( 'per_page' => 24 ), $attributes, 'aah_shopee_products' );
		$per_page   = min( 60, max( 1, absint( $attributes['per_page'] ) ) );
		$page       = isset( $_GET['aah_products_page'] ) ? max( 1, absint( $_GET['aah_products_page'] ) ) : 1;
		$query      = new \WP_Query(
			array(
				'post_type'      => 'aah_affiliate_link',
				'post_status'    => 'publish',
				'posts_per_page' => $per_page,
				'paged'          => $page,
				'meta_key'       => '_aah_shopee_item_id',
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		ob_start();
		?>
		<div class="aah-shopee-catalog">
			<p class="aah-shopee-disclosure"><?php esc_html_e( 'Một số liên kết là liên kết tiếp thị; website có thể nhận hoa hồng khi bạn mua hàng, không làm tăng giá bạn trả.', 'ai-affiliate-hub' ); ?></p>
			<?php if ( $query->have_posts() ) : ?>
				<div class="aah-shopee-grid">
					<?php
					while ( $query->have_posts() ) :
						$query->the_post();
						$post_id    = get_the_ID();
						$click_url  = home_url( '/go/' . rawurlencode( get_post_field( 'post_name', $post_id ) ) . '/' );
						$image_url  = get_post_meta( $post_id, '_aah_shopee_image_url', true );
						$video_url  = get_post_meta( $post_id, '_aah_shopee_video_url', true );
						$video_thumb = get_post_meta( $post_id, '_aah_shopee_video_thumb', true );
						$description = get_post_meta( $post_id, '_aah_product_description', true );
						if ( '' === $description ) {
							$description = get_post_meta( $post_id, '_aah_shopee_description', true );
						}
						$price_min  = get_post_meta( $post_id, '_aah_shopee_price_min', true );
						$price_max  = get_post_meta( $post_id, '_aah_shopee_price_max', true );
						$price      = '';
						if ( '' === $price_min ) {
							$price = $price_max;
						} elseif ( '' === $price_max || $price_min === $price_max ) {
							$price = $price_min;
						} else {
							$price = $price_min . ' - ' . $price_max;
						}
						?>
						<article class="aah-shopee-card">
							<?php if ( $image_url ) : ?>
								<a class="aah-shopee-media" href="<?php echo esc_url( $click_url ); ?>" target="_blank" rel="sponsored nofollow noopener">
									<img src="<?php echo esc_url( $image_url ); ?>" alt="<?php echo esc_attr( get_the_title() ); ?>" loading="lazy">
								</a>
							<?php endif; ?>
							<?php if ( $video_url ) : ?>
								<a class="aah-shopee-video" href="<?php echo esc_url( $click_url ); ?>" target="_blank" rel="sponsored nofollow noopener" aria-label="<?php echo esc_attr( sprintf( __( 'Open %s on Shopee', 'ai-affiliate-hub' ), get_the_title() ) ); ?>">
									<video src="<?php echo esc_url( $video_url ); ?>" <?php echo $video_thumb || $image_url ? 'poster="' . esc_url( $video_thumb ? $video_thumb : $image_url ) . '"' : ''; ?> muted autoplay loop playsinline preload="none"></video>
									<span><?php esc_html_e( 'Xem trên Shopee', 'ai-affiliate-hub' ); ?></span>
								</a>
							<?php endif; ?>
							<h2><a href="<?php echo esc_url( $click_url ); ?>" target="_blank" rel="sponsored nofollow noopener"><?php the_title(); ?></a></h2>
							<?php if ( '' !== $price ) : ?>
								<p class="aah-shopee-price"><?php echo esc_html( number_format_i18n( (float) $price ) . ' ₫' ); ?></p>
							<?php endif; ?>
							<?php if ( is_string( $description ) && '' !== trim( $description ) ) : ?>
								<div class="aah-shopee-description"><?php echo wp_kses_post( wpautop( esc_html( $description ) ) ); ?></div>
							<?php endif; ?>
							<a class="aah-shopee-buy" href="<?php echo esc_url( $click_url ); ?>" target="_blank" rel="sponsored nofollow noopener"><?php esc_html_e( 'Mua trên Shopee', 'ai-affiliate-hub' ); ?></a>
						</article>
					<?php endwhile; ?>
				</div>
				<?php
				$pagination_base = str_replace(
					'999999999',
					'%#%',
					esc_url( add_query_arg( 'aah_products_page', 999999999, get_permalink() ) )
				);
				$pagination      = paginate_links(
					array(
						'base'      => $pagination_base,
						'format'    => '',
						'current'   => $page,
						'total'     => $query->max_num_pages,
						'type'      => 'list',
						'prev_text' => __( 'Previous', 'ai-affiliate-hub' ),
						'next_text' => __( 'Next', 'ai-affiliate-hub' ),
					)
				);
				if ( $pagination ) {
					echo wp_kses_post( $pagination );
				}
				wp_reset_postdata();
				?>
			<?php else : ?>
				<p><?php esc_html_e( 'Chưa có sản phẩm Shopee nào được nhập.', 'ai-affiliate-hub' ); ?></p>
			<?php endif; ?>
		</div>
		<?php

		return (string) ob_get_clean();
	}

	/**
	 * Register affiliate links without using WooCommerce product orders.
	 *
	 * @return void
	 */
	public function register_post_type() {
		register_post_type(
			'aah_affiliate_link',
			array(
				'labels' => array(
					'name'          => __( 'Affiliate Links', 'ai-affiliate-hub' ),
					'singular_name' => __( 'Affiliate Link', 'ai-affiliate-hub' ),
					'add_new_item'  => __( 'Add Affiliate Link', 'ai-affiliate-hub' ),
					'edit_item'     => __( 'Edit Affiliate Link', 'ai-affiliate-hub' ),
				),
				'public'              => false,
				'show_ui'             => true,
				'show_in_menu'        => 'ai-affiliate-hub',
				'show_in_rest'        => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'supports'            => array( 'title' ),
				'capability_type'     => 'post',
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Register the /go/{slug} redirect route.
	 *
	 * @return void
	 */
	public function register_redirect_route() {
		add_rewrite_tag( '%aah_affiliate_slug%', '([^&]+)' );
		add_rewrite_rule( '^go/([^/]+)/?$', 'index.php?aah_affiliate_slug=$matches[1]', 'top' );
	}

	/**
	 * Allow WordPress to expose the redirect query variable.
	 *
	 * @param string[] $query_vars Public query variables.
	 * @return string[]
	 */
	public function register_query_var( $query_vars ) {
		$query_vars[] = 'aah_affiliate_slug';
		return $query_vars;
	}

	/**
	 * Add destination and optional WooCommerce product fields.
	 *
	 * @return void
	 */
	public function register_meta_box() {
		add_meta_box(
			'aah-affiliate-link-details',
			__( 'Affiliate destination', 'ai-affiliate-hub' ),
			array( $this, 'render_meta_box' ),
			'aah_affiliate_link',
			'normal',
			'high'
		);
	}

	/**
	 * Render the link settings.
	 *
	 * @param \WP_Post $post Affiliate link post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'aah_save_affiliate_link', 'aah_affiliate_link_nonce' );
		$url        = get_post_meta( $post->ID, '_aah_destination_url', true );
		$product_id = absint( get_post_meta( $post->ID, '_aah_product_id', true ) );
		$shopee_item_id = get_post_meta( $post->ID, '_aah_shopee_item_id', true );
		?>
		<p>
			<label for="aah_destination_url"><strong><?php esc_html_e( 'Affiliate URL', 'ai-affiliate-hub' ); ?></strong></label><br>
			<input type="url" class="large-text" id="aah_destination_url" name="aah_destination_url" value="<?php echo esc_attr( $url ); ?>" placeholder="https://example.com/affiliate-link" required>
		</p>
		<p>
			<label for="aah_product_id"><strong><?php esc_html_e( 'WooCommerce product ID (optional)', 'ai-affiliate-hub' ); ?></strong></label><br>
			<input type="number" min="0" step="1" id="aah_product_id" name="aah_product_id" value="<?php echo esc_attr( $product_id ); ?>">
		</p>
		<?php if ( $shopee_item_id ) : ?>
			<hr>
			<p><strong><?php esc_html_e( 'Shopee item ID:', 'ai-affiliate-hub' ); ?></strong> <?php echo esc_html( $shopee_item_id ); ?></p>
			<p><strong><?php esc_html_e( 'Shopee shop ID:', 'ai-affiliate-hub' ); ?></strong> <?php echo esc_html( get_post_meta( $post->ID, '_aah_shopee_shop_id', true ) ); ?></p>
			<p><strong><?php esc_html_e( 'Price range:', 'ai-affiliate-hub' ); ?></strong> <?php echo esc_html( get_post_meta( $post->ID, '_aah_shopee_price_min', true ) . ' - ' . get_post_meta( $post->ID, '_aah_shopee_price_max', true ) ); ?></p>
			<p><strong><?php esc_html_e( 'Commission rate:', 'ai-affiliate-hub' ); ?></strong> <?php echo esc_html( get_post_meta( $post->ID, '_aah_shopee_commission_rate', true ) ); ?></p>
			<p><strong><?php esc_html_e( 'Shopee video URL:', 'ai-affiliate-hub' ); ?></strong> <?php echo esc_html( get_post_meta( $post->ID, '_aah_shopee_video_url', true ) ); ?></p>
			<?php $image_url = get_post_meta( $post->ID, '_aah_shopee_image_url', true ); ?>
			<?php if ( $image_url ) : ?>
				<p><img src="<?php echo esc_url( $image_url ); ?>" alt="" style="max-width:160px;height:auto"></p>
			<?php endif; ?>
		<?php endif; ?>
		<p><?php esc_html_e( 'The redirect URL is /go/{link-slug}. Clicks are recorded separately from conversions; a click is never treated as an order.', 'ai-affiliate-hub' ); ?></p>
		<?php
	}

	/**
	 * Save validated link settings.
	 *
	 * @param int     $post_id Post ID.
	 * @param \WP_Post $post   Post object.
	 * @return void
	 */
	public function save_link( $post_id, $post ) {
		if ( ! isset( $_POST['aah_affiliate_link_nonce'] ) || ! is_string( $_POST['aah_affiliate_link_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['aah_affiliate_link_nonce'] ) ), 'aah_save_affiliate_link' ) ) {
			return;
		}

		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$url_input  = isset( $_POST['aah_destination_url'] ) && is_string( $_POST['aah_destination_url'] ) ? trim( wp_unslash( $_POST['aah_destination_url'] ) ) : '';
		$url        = esc_url_raw( $url_input, array( 'http', 'https' ) );
		$url_parts  = wp_parse_url( $url );
		$product_input = isset( $_POST['aah_product_id'] ) && is_scalar( $_POST['aah_product_id'] ) ? wp_unslash( $_POST['aah_product_id'] ) : 0;
		$product_id = absint( $product_input );

		if ( ! is_array( $url_parts ) || empty( $url_parts['host'] ) || empty( $url_parts['scheme'] ) || ! in_array( strtolower( $url_parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			delete_post_meta( $post_id, '_aah_destination_url' );
			if ( 'publish' === $post->post_status ) {
				wp_update_post(
					array(
						'ID'          => $post_id,
						'post_status' => 'draft',
					)
				);
			}
			return;
		}

		update_post_meta( $post_id, '_aah_destination_url', $url );
		update_post_meta( $post_id, '_aah_product_id', $product_id );
	}
}
