<?php
/**
 * CMS settings for the AffiliateHub homepage.
 *
 * @package AffiliateHubHomepage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the homepage settings option.
 */
function affiliatehub_homepage_register_option() {
	register_setting(
		'affiliatehub_homepage_group',
		'affiliatehub_homepage_options',
		array(
			'type'              => 'array',
			'sanitize_callback' => 'affiliatehub_homepage_sanitize_settings',
			'default'           => affiliatehub_homepage_defaults(),
		)
	);
}
add_action( 'admin_init', 'affiliatehub_homepage_register_option' );

/**
 * Register the homepage settings screen.
 */
function affiliatehub_homepage_register_settings() {
	$hook = add_theme_page(
		__( 'AffiliateHub Trang chủ', 'affiliatehub-homepage' ),
		__( 'AffiliateHub Trang chủ', 'affiliatehub-homepage' ),
		'edit_theme_options',
		'affiliatehub-homepage',
		'affiliatehub_homepage_render_settings_page'
	);

	add_action(
		'admin_enqueue_scripts',
		function ( $current_hook ) use ( $hook ) {
			if ( $hook !== $current_hook ) {
				return;
			}

			$script_path = __DIR__ . '/../assets/homepage-admin.js';
			$version     = file_exists( $script_path ) ? (string) filemtime( $script_path ) : '1.0.0';

			wp_enqueue_media();
			wp_enqueue_style( 'wp-color-picker' );
			$admin_style_path = __DIR__ . '/../assets/homepage-admin.css';
			wp_enqueue_style(
				'affiliatehub-homepage-admin',
				plugins_url( '../assets/homepage-admin.css', __FILE__ ),
				array( 'wp-color-picker' ),
				file_exists( $admin_style_path ) ? (string) filemtime( $admin_style_path ) : '1.0.0'
			);
			wp_enqueue_script( 'wp-color-picker' );
			wp_enqueue_script(
				'affiliatehub-homepage-admin',
				plugins_url( '../assets/homepage-admin.js', __FILE__ ),
				array( 'jquery', 'wp-color-picker' ),
				$version,
				true
			);
			wp_add_inline_script(
				'affiliatehub-homepage-admin',
				'window.affiliateHubHomepageMedia = ' . wp_json_encode(
					array(
						'title'  => __( 'Chọn ảnh', 'affiliatehub-homepage' ),
						'button' => __( 'Dùng ảnh này', 'affiliatehub-homepage' ),
					)
				) . ';',
				'before'
			);
		}
	);
}
add_action( 'admin_menu', 'affiliatehub_homepage_register_settings' );

/**
 * Sanitize values submitted from the homepage settings screen.
 *
 * @param mixed $input Submitted settings.
 * @return array
 */
function affiliatehub_homepage_sanitize_settings( $input ) {
	$defaults = affiliatehub_homepage_defaults();
	$input    = is_array( $input ) ? $input : array();
	$clean    = $defaults;

	$text_fields = array(
		'brand_name',
		'brand_tagline',
		'seo_title',
		'search_placeholder',
		'nav_home_label',
		'nav_reviews_label',
		'nav_best_label',
		'nav_categories_label',
		'nav_about_label',
		'footer_discovery_title',
		'footer_link_one_label',
		'footer_link_two_label',
		'footer_link_three_label',
		'footer_info_title',
		'footer_about_label',
		'footer_contact_label',
		'footer_privacy_label',
		'footer_social_title',
		'footer_social_one_label',
		'footer_social_two_label',
		'footer_copyright',
		'footer_tagline',
		'hero_eyebrow',
		'hero_title',
		'hero_cta_label',
		'hero_secondary_label',
		'ad_banner_alt',
		'proof_one_title',
		'proof_one_text',
		'proof_two_title',
		'proof_two_text',
		'proof_three_title',
		'proof_three_text',
		'categories_title',
		'reviews_title',
		'best_title',
		'newsletter_title',
		'newsletter_button',
		'about_title',
	);

	foreach ( $text_fields as $field ) {
		if ( isset( $input[ $field ] ) ) {
			$clean[ $field ] = is_scalar( $input[ $field ] ) ? sanitize_text_field( (string) $input[ $field ] ) : '';
		}
	}

	$textarea_fields = array(
		'hero_description',
		'seo_description',
		'categories_subtitle',
		'reviews_subtitle',
		'best_subtitle',
		'newsletter_text',
		'about_text',
		'footer_description',
		'footer_social_text',
	);

	foreach ( $textarea_fields as $field ) {
		if ( isset( $input[ $field ] ) ) {
			$clean[ $field ] = is_scalar( $input[ $field ] ) ? sanitize_textarea_field( (string) $input[ $field ] ) : '';
		}
	}

	$url_fields = array(
		'nav_reviews_url',
		'nav_best_url',
		'nav_categories_url',
		'nav_about_url',
		'hero_cta_url',
		'hero_secondary_url',
		'ad_banner_url',
		'newsletter_url',
		'footer_link_one_url',
		'footer_link_two_url',
		'footer_link_three_url',
		'footer_about_url',
		'footer_contact_url',
		'footer_privacy_url',
		'footer_social_one_url',
		'footer_social_two_url',
	);

	foreach ( $url_fields as $field ) {
		if ( isset( $input[ $field ] ) ) {
			$clean[ $field ] = is_scalar( $input[ $field ] ) ? esc_url_raw( trim( (string) $input[ $field ] ) ) : '';
		}
	}

	$clean['extra_nav_items'] = array();
	$submitted_nav_items      = isset( $input['extra_nav_items'] ) && is_array( $input['extra_nav_items'] ) ? array_slice( $input['extra_nav_items'], 0, 10 ) : array();
	foreach ( $submitted_nav_items as $nav_item ) {
		if ( ! is_array( $nav_item ) ) {
			continue;
		}

		$label = isset( $nav_item['label'] ) && is_scalar( $nav_item['label'] ) ? sanitize_text_field( (string) $nav_item['label'] ) : '';
		$url   = isset( $nav_item['url'] ) && is_scalar( $nav_item['url'] ) ? esc_url_raw( trim( (string) $nav_item['url'] ) ) : '';

		if ( '' !== $label && '' !== $url ) {
			$clean['extra_nav_items'][] = array(
				'label' => $label,
				'url'   => $url,
			);
		}
	}

	$clean['logo_id']       = isset( $input['logo_id'] ) && is_scalar( $input['logo_id'] ) ? absint( $input['logo_id'] ) : 0;
	$clean['hero_image_id'] = isset( $input['hero_image_id'] ) && is_scalar( $input['hero_image_id'] ) ? absint( $input['hero_image_id'] ) : 0;
	$clean['ad_banner_image_id'] = isset( $input['ad_banner_image_id'] ) && is_scalar( $input['ad_banner_image_id'] ) ? absint( $input['ad_banner_image_id'] ) : 0;
	$clean['seo_social_image_id'] = isset( $input['seo_social_image_id'] ) && is_scalar( $input['seo_social_image_id'] ) ? absint( $input['seo_social_image_id'] ) : 0;
	if ( $clean['ad_banner_image_id'] && ! wp_attachment_is_image( $clean['ad_banner_image_id'] ) ) {
		$clean['ad_banner_image_id'] = 0;
	}
	if ( $clean['seo_social_image_id'] && ! wp_attachment_is_image( $clean['seo_social_image_id'] ) ) {
		$clean['seo_social_image_id'] = 0;
	}
	$clean['ad_banners'] = array();
	$submitted_banners   = isset( $input['ad_banners'] ) && is_array( $input['ad_banners'] ) ? array_slice( $input['ad_banners'], 0, 10 ) : array();
	foreach ( $submitted_banners as $banner ) {
		if ( ! is_array( $banner ) ) {
			continue;
		}

		$image_id = isset( $banner['image_id'] ) && is_scalar( $banner['image_id'] ) ? absint( $banner['image_id'] ) : 0;
		if ( $image_id && ! wp_attachment_is_image( $image_id ) ) {
			$image_id = 0;
		}
		$url = isset( $banner['url'] ) && is_scalar( $banner['url'] ) ? esc_url_raw( trim( (string) $banner['url'] ), array( 'http', 'https' ) ) : '';
		$alt = isset( $banner['alt'] ) && is_scalar( $banner['alt'] ) ? sanitize_text_field( (string) $banner['alt'] ) : '';

		if ( $image_id || '' !== $url || '' !== $alt ) {
			$clean['ad_banners'][] = array(
				'image_id' => $image_id,
				'url'      => $url,
				'alt'      => $alt,
			);
		}
	}
	$clean['ad_banner_image_id'] = 0;
	$clean['ad_banner_url']      = '';
	$clean['ad_banner_alt']      = 'Banner quảng cáo';
	$clean['reviews_count'] = isset( $input['reviews_count'] ) && is_scalar( $input['reviews_count'] ) ? min( 12, max( 1, absint( $input['reviews_count'] ) ) ) : $defaults['reviews_count'];

	$category_ids = isset( $input['category_ids'] ) && is_array( $input['category_ids'] ) ? array_map( 'absint', array_filter( $input['category_ids'], 'is_scalar' ) ) : array();
	$clean['category_ids'] = array_values(
		array_filter(
			array_unique( $category_ids ),
			static function ( $term_id ) {
				return $term_id && term_exists( $term_id, 'category' );
			}
		)
	);

	$recommendation_ids = isset( $input['recommendation_ids'] ) && is_array( $input['recommendation_ids'] ) ? array_map( 'absint', array_filter( $input['recommendation_ids'], 'is_scalar' ) ) : array();
	$recommendation_ids = array_slice( array_values( array_unique( $recommendation_ids ) ), 0, 3 );
	$clean['recommendation_ids'] = array_values(
		array_filter(
			$recommendation_ids,
			static function ( $term_id ) {
				return $term_id && term_exists( $term_id, 'category' );
			}
		)
	);

	$category_icons       = isset( $input['category_icons'] ) && is_array( $input['category_icons'] ) ? $input['category_icons'] : array();
	$clean['category_icons'] = array();

	foreach ( $category_icons as $term_id => $icon ) {
		$term_id = absint( $term_id );

		if ( $term_id && term_exists( $term_id, 'category' ) && is_scalar( $icon ) ) {
			$clean['category_icons'][ $term_id ] = wp_html_excerpt( sanitize_text_field( (string) $icon ), 8, '' );
		}
	}

	$allowed_sections       = array( 'categories', 'reviews', 'best', 'newsletter', 'about' );
	$submitted_sections     = isset( $input['enabled_sections'] ) && is_array( $input['enabled_sections'] ) ? array_map( 'sanitize_key', array_filter( $input['enabled_sections'], 'is_scalar' ) ) : array();
	$clean['enabled_sections'] = array_values( array_intersect( $allowed_sections, $submitted_sections ) );

	$primary_color = isset( $input['primary_color'] ) && is_scalar( $input['primary_color'] ) ? sanitize_hex_color( (string) $input['primary_color'] ) : false;
	$clean['primary_color'] = $primary_color ? $primary_color : $defaults['primary_color'];

	return $clean;
}

/**
 * Render a standard text field.
 *
 * @param array  $settings Current settings.
 * @param string $key Setting key.
 * @param string $label Field label.
 * @param string $description Optional help text.
 */
function affiliatehub_homepage_text_field( $settings, $key, $label, $description = '' ) {
	?>
	<label class="ah-admin-field">
		<span class="ah-admin-label"><?php echo esc_html( $label ); ?></span>
		<input class="regular-text" type="text" name="affiliatehub_homepage_options[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( $settings[ $key ] ); ?>">
		<?php if ( $description ) : ?><span class="description"><?php echo esc_html( $description ); ?></span><?php endif; ?>
	</label>
	<?php
}

/**
 * Render a standard textarea field.
 *
 * @param array  $settings Current settings.
 * @param string $key Setting key.
 * @param string $label Field label.
 * @param string $description Optional help text.
 */
function affiliatehub_homepage_textarea_field( $settings, $key, $label, $description = '' ) {
	?>
	<label class="ah-admin-field">
		<span class="ah-admin-label"><?php echo esc_html( $label ); ?></span>
		<textarea class="large-text" rows="3" name="affiliatehub_homepage_options[<?php echo esc_attr( $key ); ?>]"><?php echo esc_textarea( $settings[ $key ] ); ?></textarea>
		<?php if ( $description ) : ?><span class="description"><?php echo esc_html( $description ); ?></span><?php endif; ?>
	</label>
	<?php
}

/**
 * Render an image picker for the media library.
 *
 * @param array  $settings Current settings.
 * @param string $key Setting key.
 * @param string $label Field label.
 * @param string $description Optional help text.
 */
function affiliatehub_homepage_media_field( $settings, $key, $label, $description = '' ) {
	$image_url = absint( $settings[ $key ] ) ? wp_get_attachment_image_url( absint( $settings[ $key ] ), 'medium' ) : '';
	?>
	<div class="ah-admin-field ah-admin-media-field">
		<span class="ah-admin-label"><?php echo esc_html( $label ); ?></span>
		<input type="hidden" name="affiliatehub_homepage_options[<?php echo esc_attr( $key ); ?>]" value="<?php echo esc_attr( (string) absint( $settings[ $key ] ) ); ?>" data-ah-media-id>
		<div class="ah-admin-media-preview" <?php echo $image_url ? '' : 'hidden'; ?>>
			<?php if ( $image_url ) : ?><img src="<?php echo esc_url( $image_url ); ?>" alt=""><?php endif; ?>
		</div>
		<button type="button" class="button" data-ah-media-select><?php esc_html_e( 'Chọn ảnh', 'affiliatehub-homepage' ); ?></button>
		<button type="button" class="button-link-delete" data-ah-media-remove <?php echo $image_url ? '' : 'hidden'; ?>><?php esc_html_e( 'Gỡ ảnh', 'affiliatehub-homepage' ); ?></button>
		<?php if ( $description ) : ?><span class="description"><?php echo esc_html( $description ); ?></span><?php endif; ?>
	</div>
	<?php
}

/**
 * Render one editable banner slide.
 *
 * @param string $index  Banner index or template placeholder.
 * @param array  $banner Banner values.
 */
function affiliatehub_homepage_ad_banner_row( $index, $banner ) {
	$image_id  = isset( $banner['image_id'] ) ? absint( $banner['image_id'] ) : 0;
	$image_url = $image_id && wp_attachment_is_image( $image_id ) ? wp_get_attachment_image_url( $image_id, 'medium' ) : '';
	$url       = isset( $banner['url'] ) && is_string( $banner['url'] ) ? $banner['url'] : '';
	$alt       = isset( $banner['alt'] ) && is_string( $banner['alt'] ) ? $banner['alt'] : '';
	?>
	<div class="ah-admin-subpanel ah-admin-banner-row" data-ah-banner-row data-ah-banner-index="<?php echo esc_attr( $index ); ?>">
		<div class="ah-admin-grid">
			<div class="ah-admin-field ah-admin-media-field">
				<span class="ah-admin-label"><?php esc_html_e( 'Ảnh banner', 'affiliatehub-homepage' ); ?></span>
				<input type="hidden" name="affiliatehub_homepage_options[ad_banners][<?php echo esc_attr( $index ); ?>][image_id]" value="<?php echo esc_attr( (string) $image_id ); ?>" data-ah-media-id>
				<div class="ah-admin-media-preview" <?php echo $image_url ? '' : 'hidden'; ?>>
					<?php if ( $image_url ) : ?><img src="<?php echo esc_url( $image_url ); ?>" alt=""><?php endif; ?>
				</div>
				<button type="button" class="button" data-ah-media-select><?php esc_html_e( 'Chọn ảnh', 'affiliatehub-homepage' ); ?></button>
				<button type="button" class="button-link-delete" data-ah-media-remove <?php echo $image_url ? '' : 'hidden'; ?>><?php esc_html_e( 'Gỡ ảnh', 'affiliatehub-homepage' ); ?></button>
			</div>
			<label class="ah-admin-field">
				<span class="ah-admin-label"><?php esc_html_e( 'Liên kết khi bấm banner', 'affiliatehub-homepage' ); ?></span>
				<input class="regular-text" type="url" name="affiliatehub_homepage_options[ad_banners][<?php echo esc_attr( $index ); ?>][url]" value="<?php echo esc_attr( $url ); ?>" placeholder="https://">
			</label>
			<label class="ah-admin-field">
				<span class="ah-admin-label"><?php esc_html_e( 'Mô tả ảnh (alt)', 'affiliatehub-homepage' ); ?></span>
				<input class="regular-text" type="text" name="affiliatehub_homepage_options[ad_banners][<?php echo esc_attr( $index ); ?>][alt]" value="<?php echo esc_attr( $alt ); ?>">
			</label>
		</div>
		<button type="button" class="button-link-delete" data-ah-banner-remove><?php esc_html_e( 'Xóa banner', 'affiliatehub-homepage' ); ?></button>
	</div>
	<?php
}

/**
 * Render one additional header menu item.
 *
 * @param string $index   Menu index or template placeholder.
 * @param array  $nav_item Menu item values.
 */
function affiliatehub_homepage_nav_item_row( $index, $nav_item ) {
	$label = isset( $nav_item['label'] ) && is_string( $nav_item['label'] ) ? $nav_item['label'] : '';
	$url   = isset( $nav_item['url'] ) && is_string( $nav_item['url'] ) ? $nav_item['url'] : '';
	?>
	<div class="ah-admin-subpanel ah-admin-menu-row" data-ah-menu-row data-ah-menu-index="<?php echo esc_attr( $index ); ?>">
		<div class="ah-admin-grid">
			<label class="ah-admin-field">
				<span class="ah-admin-label"><?php esc_html_e( 'Tên menu', 'affiliatehub-homepage' ); ?></span>
				<input class="regular-text" type="text" name="affiliatehub_homepage_options[extra_nav_items][<?php echo esc_attr( $index ); ?>][label]" value="<?php echo esc_attr( $label ); ?>">
			</label>
			<label class="ah-admin-field">
				<span class="ah-admin-label"><?php esc_html_e( 'Đường dẫn', 'affiliatehub-homepage' ); ?></span>
				<input class="regular-text" type="text" name="affiliatehub_homepage_options[extra_nav_items][<?php echo esc_attr( $index ); ?>][url]" value="<?php echo esc_attr( $url ); ?>" placeholder="https:// hoặc #reviews">
			</label>
		</div>
		<button type="button" class="button-link-delete" data-ah-menu-remove><?php esc_html_e( 'Xóa menu', 'affiliatehub-homepage' ); ?></button>
	</div>
	<?php
}

/**
 * Render the homepage settings screen.
 */
function affiliatehub_homepage_render_settings_page() {
	if ( ! current_user_can( 'edit_theme_options' ) ) {
		return;
	}

	$settings   = affiliatehub_homepage_get_settings();
	$categories = get_categories(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		)
	);
	$sections   = array(
		'categories' => __( 'Danh mục nổi bật', 'affiliatehub-homepage' ),
		'reviews'    => __( 'Review mới nhất', 'affiliatehub-homepage' ),
		'best'       => __( 'Gợi ý chọn mua', 'affiliatehub-homepage' ),
		'newsletter' => __( 'Banner đăng ký / CTA', 'affiliatehub-homepage' ),
		'about'      => __( 'Giới thiệu ngắn', 'affiliatehub-homepage' ),
	);
	?>
	<div class="wrap ah-admin-wrap">
		<h1><?php esc_html_e( 'Cấu hình trang chủ AffiliateHub', 'affiliatehub-homepage' ); ?></h1>
		<p class="ah-admin-intro"><?php esc_html_e( 'Chỉnh nội dung hiển thị trên trang chủ và header/footer dùng chung. Bài review lấy từ Bài viết; danh mục lấy từ WordPress. SEO title, mô tả tìm kiếm và ảnh chia sẻ của trang chủ được đồng bộ qua Rank Math; schema và SEO cho bài viết/trang khác tiếp tục quản lý trong Rank Math.', 'affiliatehub-homepage' ); ?></p>
		<form method="post" action="options.php">
			<?php settings_fields( 'affiliatehub_homepage_group' ); ?>

			<div class="ah-admin-panel">
				<h2><?php esc_html_e( 'SEO và chia sẻ trang chủ', 'affiliatehub-homepage' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Các trường này chỉ áp dụng cho trang chủ và được đưa qua Rank Math, không tạo thêm thẻ meta hay schema. Có thể dùng {site} trong tiêu đề để tự lấy tên thương hiệu bên dưới.', 'affiliatehub-homepage' ); ?></p>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_text_field( $settings, 'seo_title', __( 'SEO title', 'affiliatehub-homepage' ), __( 'Nên viết ngắn gọn, mô tả đúng nội dung trang chủ.', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_textarea_field( $settings, 'seo_description', __( 'Meta description', 'affiliatehub-homepage' ), __( 'Viết tự nhiên, tóm tắt giá trị trang chủ; không nhồi từ khóa.', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_media_field( $settings, 'seo_social_image_id', __( 'Ảnh chia sẻ mạng xã hội', 'affiliatehub-homepage' ), __( 'Khuyến nghị ảnh ngang 1200 × 630 px. Nếu để trống, Rank Math dùng ảnh mặc định đã cấu hình.', 'affiliatehub-homepage' ) ); ?>
				</div>
			</div>

			<div class="ah-admin-panel">
				<h2><?php esc_html_e( 'Thương hiệu và điều hướng', 'affiliatehub-homepage' ); ?></h2>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_text_field( $settings, 'brand_name', __( 'Tên thương hiệu', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'brand_tagline', __( 'Dòng mô tả dưới logo', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'search_placeholder', __( 'Gợi ý trong ô tìm kiếm', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_media_field( $settings, 'logo_id', __( 'Logo (không bắt buộc)', 'affiliatehub-homepage' ) ); ?>
				</div>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_text_field( $settings, 'nav_reviews_label', __( 'Menu bài review', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'nav_reviews_url', __( 'Liên kết menu bài review', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'nav_best_label', __( 'Menu gợi ý mua', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'nav_best_url', __( 'Liên kết menu gợi ý mua', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'nav_categories_label', __( 'Menu danh mục', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'nav_categories_url', __( 'Liên kết menu danh mục', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'nav_about_label', __( 'Menu giới thiệu', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'nav_about_url', __( 'Liên kết menu giới thiệu', 'affiliatehub-homepage' ) ); ?>
				</div>
				<h3><?php esc_html_e( 'Thêm menu điều hướng', 'affiliatehub-homepage' ); ?></h3>
				<p class="description"><?php esc_html_e( 'Thêm tối đa 10 mục menu mới vào header, bên cạnh các mục mặc định. Đường dẫn có thể là URL đầy đủ hoặc liên kết trong trang như #reviews.', 'affiliatehub-homepage' ); ?></p>
				<div class="ah-admin-menu-list" data-ah-menu-list>
					<?php
					$extra_nav_items = is_array( $settings['extra_nav_items'] ) ? array_slice( $settings['extra_nav_items'], 0, 10 ) : array();
					if ( ! $extra_nav_items ) {
						$extra_nav_items = array( array() );
					}
					foreach ( $extra_nav_items as $index => $nav_item ) :
						affiliatehub_homepage_nav_item_row( (string) $index, is_array( $nav_item ) ? $nav_item : array() );
					endforeach;
					?>
				</div>
				<button type="button" class="button" data-ah-menu-add <?php disabled( count( $extra_nav_items ) >= 10 ); ?>><?php esc_html_e( 'Thêm mục menu', 'affiliatehub-homepage' ); ?></button>
				<template data-ah-menu-template><?php affiliatehub_homepage_nav_item_row( '__INDEX__', array() ); ?></template>
			</div>

			<div class="ah-admin-panel">
				<h2><?php esc_html_e( 'Hero đầu trang', 'affiliatehub-homepage' ); ?></h2>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_text_field( $settings, 'hero_eyebrow', __( 'Nhãn nhỏ', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_textarea_field( $settings, 'hero_title', __( 'Tiêu đề lớn', 'affiliatehub-homepage' ), __( 'Xuống dòng trong ô này sẽ hiển thị thành ngắt dòng.', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_textarea_field( $settings, 'hero_description', __( 'Mô tả', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'hero_cta_label', __( 'Nút chính', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'hero_cta_url', __( 'Liên kết nút chính', 'affiliatehub-homepage' ), __( 'Ví dụ: #reviews hoặc https://example.com', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'hero_secondary_label', __( 'Nút phụ', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'hero_secondary_url', __( 'Liên kết nút phụ', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_media_field( $settings, 'hero_image_id', __( 'Ảnh nền khu vực hero', 'affiliatehub-homepage' ) ); ?>
				</div>
				<h3><?php esc_html_e( 'Ba điểm nổi bật bên dưới nút', 'affiliatehub-homepage' ); ?></h3>
				<div class="ah-admin-grid ah-admin-grid-three">
					<?php for ( $index = 1; $index <= 3; $index++ ) : ?>
						<div class="ah-admin-subpanel">
							<?php affiliatehub_homepage_text_field( $settings, 'proof_' . ( $index === 1 ? 'one' : ( $index === 2 ? 'two' : 'three' ) ) . '_title', sprintf( __( 'Điểm %d - tiêu đề', 'affiliatehub-homepage' ), $index ) ); ?>
							<?php affiliatehub_homepage_text_field( $settings, 'proof_' . ( $index === 1 ? 'one' : ( $index === 2 ? 'two' : 'three' ) ) . '_text', sprintf( __( 'Điểm %d - mô tả', 'affiliatehub-homepage' ), $index ) ); ?>
						</div>
					<?php endfor; ?>
				</div>
			</div>

			<div class="ah-admin-panel">
				<h2><?php esc_html_e( 'Banner quảng cáo trang chủ', 'affiliatehub-homepage' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Banner hiển thị dưới khu vực hero, tự chuyển mỗi 5 giây và có nút điều hướng. Chọn ảnh và nhập liên kết cho từng banner; tối đa 10 banner. Hãy dùng hình ảnh bạn có quyền sử dụng.', 'affiliatehub-homepage' ); ?></p>
				<div class="ah-admin-banner-list" data-ah-banner-list>
					<?php
					$ad_banners = is_array( $settings['ad_banners'] ) ? array_slice( $settings['ad_banners'], 0, 10 ) : array();
					if ( ! $ad_banners ) {
						$ad_banners = array( array() );
					}
					foreach ( $ad_banners as $index => $banner ) :
						affiliatehub_homepage_ad_banner_row( (string) $index, is_array( $banner ) ? $banner : array() );
					endforeach;
					?>
				</div>
				<button type="button" class="button" data-ah-banner-add <?php disabled( count( $ad_banners ) >= 10 ); ?>><?php esc_html_e( 'Thêm banner', 'affiliatehub-homepage' ); ?></button>
				<template data-ah-banner-template><?php affiliatehub_homepage_ad_banner_row( '__INDEX__', array() ); ?></template>
			</div>

			<div class="ah-admin-panel">
				<h2><?php esc_html_e( 'Header và footer dùng chung', 'affiliatehub-homepage' ); ?></h2>
				<p class="description"><?php esc_html_e( 'Header và footer này hiển thị đồng nhất trên trang chủ, bài viết, trang, danh mục và kết quả tìm kiếm. Dùng nhãn liên kết cụ thể, dễ hiểu; tránh lặp từ khóa không tự nhiên.', 'affiliatehub-homepage' ); ?></p>
				<h3><?php esc_html_e( 'Footer: giới thiệu và cột khám phá', 'affiliatehub-homepage' ); ?></h3>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_textarea_field( $settings, 'footer_description', __( 'Mô tả thương hiệu ở footer', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_discovery_title', __( 'Tiêu đề cột khám phá', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_link_one_label', __( 'Liên kết khám phá 1 - nhãn', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_link_one_url', __( 'Liên kết khám phá 1 - URL', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_link_two_label', __( 'Liên kết khám phá 2 - nhãn', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_link_two_url', __( 'Liên kết khám phá 2 - URL', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_link_three_label', __( 'Liên kết khám phá 3 - nhãn', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_link_three_url', __( 'Liên kết khám phá 3 - URL', 'affiliatehub-homepage' ) ); ?>
				</div>
				<h3><?php esc_html_e( 'Footer: thông tin và mạng xã hội', 'affiliatehub-homepage' ); ?></h3>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_text_field( $settings, 'footer_info_title', __( 'Tiêu đề cột thông tin', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_about_label', __( 'Giới thiệu - nhãn', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_about_url', __( 'Giới thiệu - URL', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_contact_label', __( 'Liên hệ - nhãn', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_contact_url', __( 'Liên hệ - URL', 'affiliatehub-homepage' ), __( 'Để trống để tự lấy trang có đường dẫn lien-he.', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_privacy_label', __( 'Chính sách - nhãn', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_privacy_url', __( 'Chính sách - URL', 'affiliatehub-homepage' ), __( 'Để trống để tự lấy trang có đường dẫn chinh-sach-bao-mat.', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_social_title', __( 'Tiêu đề cột mạng xã hội', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_textarea_field( $settings, 'footer_social_text', __( 'Mô tả mạng xã hội', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_social_one_label', __( 'Mạng xã hội 1 - tên', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_social_one_url', __( 'Mạng xã hội 1 - URL', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_social_two_label', __( 'Mạng xã hội 2 - tên', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_social_two_url', __( 'Mạng xã hội 2 - URL', 'affiliatehub-homepage' ) ); ?>
				</div>
				<h3><?php esc_html_e( 'Dòng cuối footer', 'affiliatehub-homepage' ); ?></h3>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_text_field( $settings, 'footer_copyright', __( 'Nội dung sau năm và tên thương hiệu', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'footer_tagline', __( 'Dòng tagline cuối trang', 'affiliatehub-homepage' ) ); ?>
				</div>
			</div>

			<div class="ah-admin-panel">
				<h2><?php esc_html_e( 'Danh mục nổi bật', 'affiliatehub-homepage' ); ?></h2>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_text_field( $settings, 'categories_title', __( 'Tiêu đề khối', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'categories_subtitle', __( 'Mô tả khối', 'affiliatehub-homepage' ) ); ?>
				</div>
				<p class="description"><?php esc_html_e( 'Chọn các danh mục muốn hiển thị (theo thứ tự tên). Nếu không chọn mục nào, website tự lấy tối đa 8 danh mục phổ biến nhất.', 'affiliatehub-homepage' ); ?></p>
				<div class="ah-admin-category-list">
					<?php if ( $categories ) : ?>
						<?php foreach ( $categories as $category ) : ?>
							<label class="ah-admin-category">
								<input type="checkbox" name="affiliatehub_homepage_options[category_ids][]" value="<?php echo esc_attr( (string) $category->term_id ); ?>" <?php checked( in_array( (int) $category->term_id, array_map( 'intval', $settings['category_ids'] ), true ) ); ?>>
								<span><?php echo esc_html( $category->name ); ?> <small>(<?php echo esc_html( (string) $category->count ); ?>)</small></span>
								<input class="ah-admin-icon-input" type="text" maxlength="8" name="affiliatehub_homepage_options[category_icons][<?php echo esc_attr( (string) $category->term_id ); ?>]" value="<?php echo esc_attr( isset( $settings['category_icons'][ $category->term_id ] ) ? $settings['category_icons'][ $category->term_id ] : '' ); ?>" placeholder="✨" aria-label="<?php echo esc_attr( sprintf( __( 'Biểu tượng cho %s', 'affiliatehub-homepage' ), $category->name ) ); ?>">
							</label>
						<?php endforeach; ?>
					<?php else : ?>
						<p><?php esc_html_e( 'Chưa có danh mục. Hãy tạo danh mục trong Bài viết → Chuyên mục.', 'affiliatehub-homepage' ); ?></p>
					<?php endif; ?>
				</div>
			</div>

			<div class="ah-admin-panel">
				<h2><?php esc_html_e( 'Bài review và gợi ý chọn mua', 'affiliatehub-homepage' ); ?></h2>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_text_field( $settings, 'reviews_title', __( 'Tiêu đề khối review', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'reviews_subtitle', __( 'Mô tả khối review', 'affiliatehub-homepage' ) ); ?>
					<label class="ah-admin-field"><span class="ah-admin-label"><?php esc_html_e( 'Số bài review hiển thị', 'affiliatehub-homepage' ); ?></span><input type="number" min="1" max="12" name="affiliatehub_homepage_options[reviews_count]" value="<?php echo esc_attr( (string) $settings['reviews_count'] ); ?>"></label>
					<?php affiliatehub_homepage_text_field( $settings, 'best_title', __( 'Tiêu đề khối gợi ý', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'best_subtitle', __( 'Mô tả khối gợi ý', 'affiliatehub-homepage' ) ); ?>
				</div>
				<p class="description"><?php esc_html_e( 'Chọn tối đa 3 danh mục cho các thẻ gợi ý. Nếu để trống, website dùng 3 danh mục đầu tiên ở danh sách trên.', 'affiliatehub-homepage' ); ?></p>
				<div class="ah-admin-grid ah-admin-grid-three">
					<?php for ( $index = 0; $index < 3; $index++ ) : ?>
						<label class="ah-admin-field">
							<span class="ah-admin-label"><?php echo esc_html( sprintf( __( 'Danh mục gợi ý %d', 'affiliatehub-homepage' ), $index + 1 ) ); ?></span>
							<select name="affiliatehub_homepage_options[recommendation_ids][]">
								<option value="0"><?php esc_html_e( 'Tự động', 'affiliatehub-homepage' ); ?></option>
								<?php foreach ( $categories as $category ) : ?>
									<option value="<?php echo esc_attr( (string) $category->term_id ); ?>" <?php selected( isset( $settings['recommendation_ids'][ $index ] ) ? (int) $settings['recommendation_ids'][ $index ] : 0, (int) $category->term_id ); ?>><?php echo esc_html( $category->name ); ?></option>
								<?php endforeach; ?>
							</select>
						</label>
					<?php endfor; ?>
				</div>
			</div>

			<div class="ah-admin-panel">
				<h2><?php esc_html_e( 'Banner CTA và giới thiệu', 'affiliatehub-homepage' ); ?></h2>
				<div class="ah-admin-grid">
					<?php affiliatehub_homepage_text_field( $settings, 'newsletter_title', __( 'Tiêu đề banner', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'newsletter_button', __( 'Nhãn nút banner', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'newsletter_url', __( 'Liên kết nút banner', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_textarea_field( $settings, 'newsletter_text', __( 'Mô tả banner', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_text_field( $settings, 'about_title', __( 'Tiêu đề giới thiệu', 'affiliatehub-homepage' ) ); ?>
					<?php affiliatehub_homepage_textarea_field( $settings, 'about_text', __( 'Nội dung giới thiệu', 'affiliatehub-homepage' ) ); ?>
					<label class="ah-admin-field"><span class="ah-admin-label"><?php esc_html_e( 'Màu chủ đạo', 'affiliatehub-homepage' ); ?></span><input class="ah-color-field" type="text" name="affiliatehub_homepage_options[primary_color]" value="<?php echo esc_attr( $settings['primary_color'] ); ?>"></label>
				</div>
			</div>

			<div class="ah-admin-panel">
				<h2><?php esc_html_e( 'Hiển thị các khối', 'affiliatehub-homepage' ); ?></h2>
				<p><?php esc_html_e( 'Bỏ chọn để ẩn khối khỏi trang chủ.', 'affiliatehub-homepage' ); ?></p>
				<div class="ah-admin-section-toggles">
					<?php foreach ( $sections as $section_key => $section_label ) : ?>
						<label><input type="checkbox" name="affiliatehub_homepage_options[enabled_sections][]" value="<?php echo esc_attr( $section_key ); ?>" <?php checked( in_array( $section_key, $settings['enabled_sections'], true ) ); ?>> <?php echo esc_html( $section_label ); ?></label>
					<?php endforeach; ?>
				</div>
			</div>

			<?php submit_button( __( 'Lưu thay đổi', 'affiliatehub-homepage' ) ); ?>
		</form>
		<p><a href="<?php echo esc_url( home_url( '/' ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Mở trang chủ để xem thay đổi', 'affiliatehub-homepage' ); ?> ↗</a></p>
	</div>
	<?php
}
