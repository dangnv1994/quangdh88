<?php
/**
 * AffiliateHub footer product widget.
 *
 * @package AffiliateHubHomepage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the footer product widget.
 */
function affiliatehub_register_footer_product_widget() {
	if ( ! function_exists( 'wc_get_products' ) ) {
		return;
	}

	register_widget( 'AffiliateHub_Footer_Product_Widget' );
}
add_action( 'widgets_init', 'affiliatehub_register_footer_product_widget' );

/**
 * Display products in a footer widget.
 */
class AffiliateHub_Footer_Product_Widget extends WP_Widget {

	/**
	 * Constructor.
	 */
	public function __construct() {
		parent::__construct(
			'affiliatehub_footer_products',
			__( 'AffiliateHub - Sản phẩm footer', 'affiliatehub-homepage' ),
			array(
				'description' => __( 'Hiển thị sản phẩm theo danh mục, mới nhất hoặc bán chạy nhất.', 'affiliatehub-homepage' ),
			)
		);
	}

	/**
	 * Render the widget.
	 *
	 * @param array $args     Widget arguments.
	 * @param array $instance Saved settings.
	 */
	public function widget( $args, $instance ) {
		$title       = isset( $instance['title'] ) ? sanitize_text_field( $instance['title'] ) : '';
		$source      = isset( $instance['source'] ) ? sanitize_key( $instance['source'] ) : 'newest';
		$category_id = isset( $instance['category_id'] ) ? absint( $instance['category_id'] ) : 0;
		$number      = isset( $instance['number'] ) ? min( 12, max( 1, absint( $instance['number'] ) ) ) : 4;

		if ( ! in_array( $source, array( 'category', 'newest', 'best_sellers' ), true ) ) {
			$source = 'newest';
		}

		$query_args = array(
			'status' => 'publish',
			'limit'  => $number,
			'return' => 'ids',
		);

		if ( 'category' === $source ) {
			if ( ! $category_id ) {
				return;
			}

			$query_args['product_category_id'] = array( $category_id );
			$query_args['orderby']  = 'date';
			$query_args['order']    = 'DESC';
		} elseif ( 'best_sellers' === $source ) {
			$query_args['meta_key'] = 'total_sales';
			$query_args['orderby']  = 'meta_value_num';
			$query_args['order']    = 'DESC';
		} else {
			$query_args['orderby'] = 'date';
			$query_args['order']   = 'DESC';
		}

		$product_ids = wc_get_products( $query_args );
		if ( ! $product_ids ) {
			return;
		}

		echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped

		if ( $title ) {
			echo $args['before_title'] . esc_html( $title ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		?>
		<ul class="ah-footer-product-list">
			<?php foreach ( $product_ids as $product_id ) : ?>
				<?php
				$product = wc_get_product( $product_id );
				if ( ! $product ) {
					continue;
				}
				?>
				<li>
					<a href="<?php echo esc_url( get_permalink( $product_id ) ); ?>">
						<?php if ( has_post_thumbnail( $product_id ) ) : ?>
							<?php echo wp_get_attachment_image( get_post_thumbnail_id( $product_id ), 'thumbnail', false, array( 'loading' => 'lazy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
						<?php endif; ?>
						<span>
							<strong><?php echo esc_html( $product->get_name() ); ?></strong>
							<small><?php echo wp_kses_post( $product->get_price_html() ); ?></small>
						</span>
					</a>
				</li>
			<?php endforeach; ?>
		</ul>
		<?php
		echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/**
	 * Render the widget form.
	 *
	 * @param array $instance Saved settings.
	 * @return void
	 */
	public function form( $instance ) {
		$title       = isset( $instance['title'] ) ? sanitize_text_field( $instance['title'] ) : '';
		$source      = isset( $instance['source'] ) ? sanitize_key( $instance['source'] ) : 'newest';
		$category_id = isset( $instance['category_id'] ) ? absint( $instance['category_id'] ) : 0;
		$number      = isset( $instance['number'] ) ? min( 12, max( 1, absint( $instance['number'] ) ) ) : 4;
		$categories  = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
				'order'      => 'ASC',
			)
		);

		if ( ! in_array( $source, array( 'category', 'newest', 'best_sellers' ), true ) ) {
			$source = 'newest';
		}
		?>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Tiêu đề', 'affiliatehub-homepage' ); ?></label>
			<input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>">
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'source' ) ); ?>"><?php esc_html_e( 'Nguồn sản phẩm', 'affiliatehub-homepage' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'source' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'source' ) ); ?>">
				<option value="category" <?php selected( $source, 'category' ); ?>><?php esc_html_e( 'Theo danh mục', 'affiliatehub-homepage' ); ?></option>
				<option value="newest" <?php selected( $source, 'newest' ); ?>><?php esc_html_e( 'Sản phẩm mới nhất', 'affiliatehub-homepage' ); ?></option>
				<option value="best_sellers" <?php selected( $source, 'best_sellers' ); ?>><?php esc_html_e( 'Sản phẩm bán chạy nhất', 'affiliatehub-homepage' ); ?></option>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'category_id' ) ); ?>"><?php esc_html_e( 'Danh mục sản phẩm', 'affiliatehub-homepage' ); ?></label>
			<select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'category_id' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'category_id' ) ); ?>">
				<option value="0"><?php esc_html_e( 'Chọn danh mục', 'affiliatehub-homepage' ); ?></option>
				<?php if ( ! is_wp_error( $categories ) ) : ?>
					<?php foreach ( $categories as $category ) : ?>
						<option value="<?php echo esc_attr( (string) $category->term_id ); ?>" <?php selected( $category_id, (int) $category->term_id ); ?>><?php echo esc_html( $category->name ); ?></option>
					<?php endforeach; ?>
				<?php endif; ?>
			</select>
		</p>
		<p>
			<label for="<?php echo esc_attr( $this->get_field_id( 'number' ) ); ?>"><?php esc_html_e( 'Số sản phẩm', 'affiliatehub-homepage' ); ?></label>
			<input class="tiny-text" id="<?php echo esc_attr( $this->get_field_id( 'number' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'number' ) ); ?>" type="number" min="1" max="12" value="<?php echo esc_attr( (string) $number ); ?>">
		</p>
		<?php
	}

	/**
	 * Update widget settings.
	 *
	 * @param array $new_instance New settings.
	 * @param array $old_instance Old settings.
	 * @return array
	 */
	public function update( $new_instance, $old_instance ) {
		$instance = array();

		$instance['title']       = isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '';
		$instance['source']      = isset( $new_instance['source'] ) ? sanitize_key( $new_instance['source'] ) : 'newest';
		$instance['category_id'] = isset( $new_instance['category_id'] ) ? absint( $new_instance['category_id'] ) : 0;
		$instance['number']      = isset( $new_instance['number'] ) ? min( 12, max( 1, absint( $new_instance['number'] ) ) ) : 4;

		if ( ! in_array( $instance['source'], array( 'category', 'newest', 'best_sellers' ), true ) ) {
			$instance['source'] = 'newest';
		}

		return $instance;
	}
}
