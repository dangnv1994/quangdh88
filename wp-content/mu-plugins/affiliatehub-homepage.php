<?php
/**
 * Homepage design for AffiliateHub.
 *
 * @package AffiliateHubHomepage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get homepage settings with defaults for newly added fields.
 *
 * @return array
 */
function affiliatehub_homepage_defaults() {
	return array(
		'brand_name'             => 'AffiliateHub',
		'brand_tagline'          => 'Review · So sánh · Chọn mua',
		'logo_id'                => 0,
		'seo_title'              => '{site} | Đánh giá & so sánh sản phẩm',
		'seo_description'        => 'Đọc đánh giá, so sánh sản phẩm và khám phá gợi ý mua sắm hữu ích. Tham khảo thông tin rõ ràng để lựa chọn phù hợp.',
		'seo_social_image_id'    => 0,
		'search_placeholder'     => 'Tìm bài đánh giá...',
		'nav_home_label'         => 'Trang chủ',
		'nav_reviews_url'        => '#reviews',
		'nav_reviews_label'      => 'Reviews',
		'nav_best_url'           => '#best-lists',
		'nav_best_label'         => 'Gợi ý mua',
		'nav_categories_url'     => '#categories',
		'nav_categories_label'   => 'Danh mục',
		'nav_about_url'          => '#about',
		'nav_about_label'        => 'Giới thiệu',
		'extra_nav_items'        => array(),
		'hero_eyebrow'           => 'Review thông minh · Lựa chọn tự tin',
		'hero_title'             => 'Khám phá, so sánh và chọn sản phẩm tốt nhất!',
		'hero_description'       => 'Những bài đánh giá khách quan, chi tiết và cập nhật để bạn mua sắm thông minh hơn mỗi ngày.',
		'hero_cta_label'         => 'Khám phá reviews',
		'hero_cta_url'           => '#reviews',
		'hero_secondary_label'   => 'Tiêu chí đánh giá',
		'hero_secondary_url'     => '#about',
		'hero_image_id'          => 0,
		'ad_banners'             => array(),
		'ad_banner_image_id'     => 0,
		'ad_banner_url'          => '',
		'ad_banner_alt'          => 'Banner quảng cáo',
		'proof_one_title'        => 'Review thực tế',
		'proof_one_text'         => 'Thông tin dễ hiểu',
		'proof_two_title'        => 'So sánh rõ ràng',
		'proof_two_text'         => 'Ưu và nhược điểm',
		'proof_three_title'      => 'Cập nhật liên tục',
		'proof_three_text'       => 'Chọn mua an tâm',
		'categories_title'       => 'Danh mục nổi bật',
		'categories_subtitle'    => 'Khám phá các chủ đề được quan tâm trên AffiliateHub',
		'category_ids'           => array(),
		'category_icons'         => array(),
		'reviews_title'          => 'Review mới nhất',
		'reviews_subtitle'       => 'Bài đánh giá mới được đăng trên website',
		'reviews_count'          => 4,
		'best_title'             => 'Gợi ý chọn mua',
		'best_subtitle'          => 'Bắt đầu khám phá theo chủ đề bạn quan tâm',
		'recommendation_ids'     => array(),
		'newsletter_title'       => 'Nhận gợi ý mua sắm hữu ích',
		'newsletter_text'        => 'Theo dõi các bài review và cập nhật mới từ AffiliateHub.',
		'newsletter_button'      => 'Xem bài viết mới',
		'newsletter_url'         => '#reviews',
		'about_title'            => 'Mua sắm sáng suốt hơn',
		'about_text'             => 'AffiliateHub tổng hợp đánh giá, so sánh và thông tin sản phẩm để giúp bạn có thêm cơ sở trước khi lựa chọn.',
		'footer_description'     => 'Đồng hành cùng bạn trên hành trình mua sắm thông minh hơn.',
		'footer_discovery_title' => 'Khám phá',
		'footer_link_one_label'  => 'Bài review mới',
		'footer_link_one_url'    => '#reviews',
		'footer_link_two_label'  => 'Gợi ý chọn mua',
		'footer_link_two_url'    => '#best-lists',
		'footer_link_three_label'=> 'Danh mục',
		'footer_link_three_url'  => '#categories',
		'footer_info_title'      => 'Thông tin',
		'footer_about_label'     => 'Giới thiệu',
		'footer_about_url'       => '#about',
		'footer_contact_label'   => 'Liên hệ',
		'footer_contact_url'     => '',
		'footer_privacy_label'   => 'Chính sách bảo mật',
		'footer_privacy_url'     => '',
		'footer_social_title'    => 'Theo dõi chúng tôi',
		'footer_social_text'     => 'Cập nhật các bài đánh giá mới nhất trên website.',
		'footer_social_one_url'  => '',
		'footer_social_one_label'=> 'Facebook',
		'footer_social_two_url'  => '',
		'footer_social_two_label'=> 'YouTube',
		'footer_copyright'       => 'Nội dung thuộc về website.',
		'footer_tagline'         => 'Đánh giá hữu ích · Lựa chọn tự tin',
		'primary_color'          => '#642ff0',
		'enabled_sections'       => array( 'categories', 'reviews', 'best', 'newsletter', 'about' ),
	);
}

/**
 * Return the saved homepage settings.
 *
 * @return array
 */
function affiliatehub_homepage_get_settings() {
	$saved = get_option( 'affiliatehub_homepage_options', array() );

	if ( ! is_array( $saved ) ) {
		$saved = array();
	}

	$settings = wp_parse_args( $saved, affiliatehub_homepage_defaults() );

	if ( ! array_key_exists( 'ad_banners', $saved ) && ! empty( $settings['ad_banner_image_id'] ) && ! empty( $settings['ad_banner_url'] ) ) {
		$settings['ad_banners'] = array(
			array(
				'image_id' => absint( $settings['ad_banner_image_id'] ),
				'url'      => $settings['ad_banner_url'],
				'alt'      => $settings['ad_banner_alt'],
			),
		);
	}

	return $settings;
}

/**
 * Use the AffiliateHub layout only on the front page.
 *
 * @param string $template Current template path.
 * @return string
 */
function affiliatehub_homepage_template( $template ) {
	if ( is_front_page() ) {
		return __DIR__ . '/templates/front-page.php';
	}

	return $template;
}
add_filter( 'template_include', 'affiliatehub_homepage_template', 99 );

/**
 * Resolve a shared site navigation URL from a saved relative anchor or URL.
 *
 * @param string $url Configured URL.
 * @return string
 */
function affiliatehub_site_chrome_url( $url ) {
	$url = trim( (string) $url );

	if ( '' === $url ) {
		return '';
	}

	if ( '#' === substr( $url, 0, 1 ) ) {
		$section_ids = array(
			'#reviews'    => 'reviews',
			'#best-lists' => 'best',
			'#categories' => 'categories',
			'#about'      => 'about',
		);
		$settings    = affiliatehub_homepage_get_settings();

		if ( isset( $section_ids[ $url ] ) && ! in_array( $section_ids[ $url ], $settings['enabled_sections'], true ) ) {
			return home_url( '/' );
		}

		return ( is_front_page() ? '' : home_url( '/' ) ) . $url;
	}

	return $url;
}

/**
 * Replace GeneratePress header and footer with the shared AffiliateHub layout.
 */
function affiliatehub_register_shared_site_chrome() {
	if ( function_exists( 'generate_construct_header' ) ) {
		remove_action( 'generate_header', 'generate_construct_header', 10 );
	}

	if ( function_exists( 'generate_add_navigation_before_header' ) ) {
		remove_action( 'generate_before_header', 'generate_add_navigation_before_header', 5 );
	}

	if ( function_exists( 'generate_add_navigation_after_header' ) ) {
		remove_action( 'generate_after_header', 'generate_add_navigation_after_header', 5 );
	}

	if ( function_exists( 'generate_top_bar' ) ) {
		remove_action( 'generate_before_header', 'generate_top_bar', 5 );
	}

	add_action( 'generate_header', 'affiliatehub_render_shared_header', 10 );

	if ( function_exists( 'generate_construct_footer_widgets' ) ) {
		remove_action( 'generate_footer', 'generate_construct_footer_widgets', 5 );
	}

	if ( function_exists( 'generate_construct_footer' ) ) {
		remove_action( 'generate_footer', 'generate_construct_footer', 10 );
	}

	add_action( 'generate_footer', 'affiliatehub_render_shared_footer', 10 );
}
add_action( 'after_setup_theme', 'affiliatehub_register_shared_site_chrome', 100 );

/**
 * Get the configured homepage SEO title, resolving the site-name token.
 *
 * @return string
 */
function affiliatehub_homepage_get_seo_title() {
	$settings = affiliatehub_homepage_get_settings();
	$title    = trim( (string) $settings['seo_title'] );

	if ( '' === $title ) {
		return '';
	}

	return str_replace( '{site}', $settings['brand_name'], $title );
}

/**
 * Override Rank Math metadata only on the front page.
 *
 * @param string $title Current SEO title.
 * @return string
 */
function affiliatehub_homepage_rank_math_title( $title ) {
	if ( ! is_front_page() ) {
		return $title;
	}

	$homepage_title = affiliatehub_homepage_get_seo_title();
	return '' !== $homepage_title ? $homepage_title : $title;
}
add_filter( 'rank_math/frontend/title', 'affiliatehub_homepage_rank_math_title', 20 );

/**
 * Provide the configured homepage search description to Rank Math.
 *
 * @param string $description Current meta description.
 * @return string
 */
function affiliatehub_homepage_rank_math_description( $description ) {
	if ( ! is_front_page() ) {
		return $description;
	}

	$settings = affiliatehub_homepage_get_settings();
	$homepage_description = trim( (string) $settings['seo_description'] );
	return '' !== $homepage_description ? $homepage_description : $description;
}
add_filter( 'rank_math/frontend/description', 'affiliatehub_homepage_rank_math_description', 20 );

/**
 * Keep the homepage social title and description consistent with its SEO metadata.
 *
 * @param string $content Current social metadata content.
 * @return string
 */
function affiliatehub_homepage_rank_math_social_title( $content ) {
	if ( ! is_front_page() ) {
		return $content;
	}

	$homepage_title = affiliatehub_homepage_get_seo_title();
	return '' !== $homepage_title ? $homepage_title : $content;
}
add_filter( 'rank_math/opengraph/facebook/og_title', 'affiliatehub_homepage_rank_math_social_title', 20 );
add_filter( 'rank_math/opengraph/twitter/twitter_title', 'affiliatehub_homepage_rank_math_social_title', 20 );

/**
 * Keep the homepage social description consistent with its meta description.
 *
 * @param string $content Current social metadata content.
 * @return string
 */
function affiliatehub_homepage_rank_math_social_description( $content ) {
	if ( ! is_front_page() ) {
		return $content;
	}

	$settings = affiliatehub_homepage_get_settings();
	$homepage_description = trim( (string) $settings['seo_description'] );
	return '' !== $homepage_description ? $homepage_description : $content;
}
add_filter( 'rank_math/opengraph/facebook/og_description', 'affiliatehub_homepage_rank_math_social_description', 20 );
add_filter( 'rank_math/opengraph/twitter/twitter_description', 'affiliatehub_homepage_rank_math_social_description', 20 );

/**
 * Use the CMS-selected image for the homepage social preview.
 *
 * @param string $image Current social image URL.
 * @return string
 */
function affiliatehub_homepage_rank_math_social_image( $image ) {
	if ( ! is_front_page() ) {
		return $image;
	}

	$settings     = affiliatehub_homepage_get_settings();
	$attachment_id = absint( $settings['seo_social_image_id'] );

	if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
		return $image;
	}

	$homepage_image = wp_get_attachment_image_url( $attachment_id, 'full' );
	return $homepage_image ? $homepage_image : $image;
}
add_filter( 'rank_math/opengraph/facebook/image', 'affiliatehub_homepage_rank_math_social_image', 20 );
add_filter( 'rank_math/opengraph/twitter/image', 'affiliatehub_homepage_rank_math_social_image', 20 );

/**
 * Render the shared site header.
 */
function affiliatehub_render_shared_header() {
	include __DIR__ . '/templates/site-header.php';
}

/**
 * Render the shared site footer.
 */
function affiliatehub_render_shared_footer() {
	include __DIR__ . '/templates/site-footer.php';
}

/**
 * Load shared chrome styles across the public site and homepage styles on front page.
 */
function affiliatehub_homepage_enqueue_styles() {
	$shared_style_path = __DIR__ . '/assets/site-chrome.css';
	wp_enqueue_style(
		'affiliatehub-site-chrome',
		plugins_url( 'assets/site-chrome.css', __FILE__ ),
		array(),
		file_exists( $shared_style_path ) ? (string) filemtime( $shared_style_path ) : '1.0.0'
	);

	if ( is_front_page() ) {
		$stylesheet_path = __DIR__ . '/assets/homepage.css';
		$version         = file_exists( $stylesheet_path ) ? (string) filemtime( $stylesheet_path ) : '1.0.0';

		wp_enqueue_style(
			'affiliatehub-homepage',
			plugins_url( 'assets/homepage.css', __FILE__ ),
			array( 'affiliatehub-site-chrome' ),
			$version
		);

		$slider_script_path = __DIR__ . '/assets/homepage-slider.js';
		wp_enqueue_script(
			'affiliatehub-homepage-slider',
			plugins_url( 'assets/homepage-slider.js', __FILE__ ),
			array(),
			file_exists( $slider_script_path ) ? (string) filemtime( $slider_script_path ) : '1.0.0',
			true
		);
	}

	if ( is_category() || ( function_exists( 'is_product_category' ) && is_product_category() ) ) {
		$archive_style_path = __DIR__ . '/assets/category-archives.css';
		wp_enqueue_style(
			'affiliatehub-category-archives',
			plugins_url( 'assets/category-archives.css', __FILE__ ),
			array( 'affiliatehub-site-chrome' ),
			file_exists( $archive_style_path ) ? (string) filemtime( $archive_style_path ) : '1.0.0'
		);
	}

	if ( is_singular( 'post' ) || ( function_exists( 'is_product' ) && is_product() ) ) {
		$detail_style_path = __DIR__ . '/assets/detail-pages.css';
		wp_enqueue_style(
			'affiliatehub-detail-pages',
			plugins_url( 'assets/detail-pages.css', __FILE__ ),
			array( 'affiliatehub-site-chrome' ),
			file_exists( $detail_style_path ) ? (string) filemtime( $detail_style_path ) : '1.0.0'
		);
	}

	$settings    = affiliatehub_homepage_get_settings();
	$primary     = sanitize_hex_color( $settings['primary_color'] );
	$dynamic_css = '';

	if ( $primary ) {
		$dynamic_css .= 'body .ah-header,body .ah-footer,body.category,body.tax-product_cat{--ah-purple:' . $primary . ';}';
	}

	$hero_image = is_front_page() && absint( $settings['hero_image_id'] ) ? wp_get_attachment_image_url( absint( $settings['hero_image_id'] ), 'full' ) : '';

	if ( $hero_image ) {
		$dynamic_css .= 'body.home .ah-hero-art{background-image:linear-gradient(90deg,rgba(246,243,255,.55),transparent 31%),linear-gradient(0deg,rgba(38,27,73,.08),transparent 40%),url(' . wp_json_encode( esc_url_raw( $hero_image ) ) . ');}';
	}

	if ( $dynamic_css ) {
		wp_add_inline_style( 'affiliatehub-site-chrome', $dynamic_css );
	}
}
add_action( 'wp_enqueue_scripts', 'affiliatehub_homepage_enqueue_styles', 30 );

/**
 * Add custom category archive presentation without replacing theme templates.
 */
function affiliatehub_category_archive_setup() {
	if ( is_category() ) {
		add_action( 'generate_before_archive_title', 'affiliatehub_render_blog_category_breadcrumb', 5 );
		add_action( 'generate_after_archive_description', 'affiliatehub_render_blog_category_details', 10 );
	}

	if ( is_singular( 'post' ) ) {
		add_action( 'generate_before_entry_title', 'affiliatehub_render_single_post_breadcrumb', 5 );
	}

	if ( function_exists( 'is_product_category' ) && is_product_category() ) {
		remove_action( 'woocommerce_shop_loop_header', 'woocommerce_product_taxonomy_archive_header', 10 );
		add_action( 'woocommerce_shop_loop_header', 'affiliatehub_render_product_category_header', 10 );
	}
}
add_action( 'wp', 'affiliatehub_category_archive_setup' );

/**
 * Render a breadcrumb above a single post title.
 */
function affiliatehub_render_single_post_breadcrumb() {
	$categories = get_the_category();
	$category   = $categories ? $categories[0] : null;
	?>
	<nav class="ah-category-breadcrumb ah-single-breadcrumb" aria-label="<?php esc_attr_e( 'Đường dẫn', 'affiliatehub-homepage' ); ?>">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Trang chủ', 'affiliatehub-homepage' ); ?></a>
		<span aria-hidden="true">/</span>
		<?php if ( $category instanceof WP_Term ) : ?>
			<a href="<?php echo esc_url( get_category_link( $category->term_id ) ); ?>"><?php echo esc_html( $category->name ); ?></a>
			<span aria-hidden="true">/</span>
		<?php endif; ?>
		<span aria-current="page"><?php echo esc_html( get_the_title() ); ?></span>
	</nav>
	<?php
}

/**
 * Render the breadcrumb above a blog category title.
 */
function affiliatehub_render_blog_category_breadcrumb() {
	$term = get_queried_object();
	if ( ! $term instanceof WP_Term || 'category' !== $term->taxonomy ) {
		return;
	}

	$ancestors = array_reverse( get_ancestors( $term->term_id, 'category', 'taxonomy' ) );
	?>
	<nav class="ah-category-breadcrumb" aria-label="<?php esc_attr_e( 'Đường dẫn', 'affiliatehub-homepage' ); ?>">
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php esc_html_e( 'Trang chủ', 'affiliatehub-homepage' ); ?></a>
		<span aria-hidden="true">/</span>
		<?php foreach ( $ancestors as $ancestor_id ) : ?>
			<?php
			$ancestor = get_term( $ancestor_id, 'category' );
			if ( ! $ancestor instanceof WP_Term ) {
				continue;
			}
			$ancestor_link = get_term_link( $ancestor );
			if ( is_wp_error( $ancestor_link ) ) {
				continue;
			}
			?>
			<a href="<?php echo esc_url( $ancestor_link ); ?>"><?php echo esc_html( $ancestor->name ); ?></a>
			<span aria-hidden="true">/</span>
		<?php endforeach; ?>
		<span aria-current="page"><?php echo esc_html( $term->name ); ?></span>
	</nav>
	<p class="ah-category-eyebrow"><?php esc_html_e( 'KHÁM PHÁ CHỦ ĐỀ', 'affiliatehub-homepage' ); ?></p>
	<?php
}

/**
 * Render a category article count and links to non-empty child categories.
 */
function affiliatehub_render_blog_category_details() {
	$term = get_queried_object();
	if ( ! $term instanceof WP_Term || 'category' !== $term->taxonomy ) {
		return;
	}

	$children = get_categories(
		array(
			'taxonomy'   => 'category',
			'parent'     => $term->term_id,
			'hide_empty' => true,
			'orderby'    => 'name',
			'order'      => 'ASC',
			'number'     => 8,
		)
	);
	?>
	<div class="ah-category-details">
		<p class="ah-category-count">
			<span class="ah-category-count-icon" aria-hidden="true">✦</span>
			<strong><?php echo esc_html( number_format_i18n( $term->count ) ); ?></strong>
			<span><?php esc_html_e( 'bài viết trong chủ đề này', 'affiliatehub-homepage' ); ?></span>
		</p>
		<?php if ( ! is_wp_error( $children ) && $children ) : ?>
			<nav class="ah-category-subtopics" aria-label="<?php esc_attr_e( 'Danh mục con', 'affiliatehub-homepage' ); ?>">
				<span class="ah-category-subtopics-label"><?php esc_html_e( 'Khám phá thêm', 'affiliatehub-homepage' ); ?></span>
				<?php foreach ( $children as $child ) : ?>
					<a href="<?php echo esc_url( get_category_link( $child->term_id ) ); ?>">
						<?php echo esc_html( $child->name ); ?>
						<span><?php echo esc_html( number_format_i18n( $child->count ) ); ?></span>
					</a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>
	</div>
	<?php
}

/**
 * Render the title, description, count, and optional image for a product category.
 */
function affiliatehub_render_product_category_header() {
	$term = get_queried_object();
	if ( ! $term instanceof WP_Term || 'product_cat' !== $term->taxonomy ) {
		return;
	}

	$thumbnail_id = absint( get_term_meta( $term->term_id, 'thumbnail_id', true ) );
	$initial      = '';
	if ( preg_match( '/^./us', $term->name, $matches ) ) {
		$initial = $matches[0];
	}
	?>
	<section class="ah-category-hero ah-product-category-hero" aria-labelledby="ah-product-category-title">
		<div class="ah-category-hero-copy">
			<p class="ah-category-eyebrow"><?php esc_html_e( 'DANH MỤC SẢN PHẨM', 'affiliatehub-homepage' ); ?></p>
			<h1 id="ah-product-category-title"><?php echo esc_html( $term->name ); ?></h1>
			<?php if ( '' !== trim( $term->description ) ) : ?>
				<div class="ah-category-description"><?php echo wp_kses_post( wpautop( $term->description ) ); ?></div>
			<?php else : ?>
				<p class="ah-category-description"><?php esc_html_e( 'Khám phá các sản phẩm trong danh mục và chọn lựa phù hợp với nhu cầu của bạn.', 'affiliatehub-homepage' ); ?></p>
			<?php endif; ?>
			<p class="ah-category-product-count">
				<span class="ah-category-count-icon" aria-hidden="true">✦</span>
				<strong><?php echo esc_html( number_format_i18n( $term->count ) ); ?></strong>
				<span><?php esc_html_e( 'sản phẩm', 'affiliatehub-homepage' ); ?></span>
			</p>
		</div>
		<div class="ah-category-hero-art" aria-hidden="<?php echo $thumbnail_id ? 'false' : 'true'; ?>">
			<?php if ( $thumbnail_id ) : ?>
				<?php echo wp_get_attachment_image( $thumbnail_id, 'large', false, array( 'class' => 'ah-category-hero-image', 'loading' => 'eager' ) ); ?>
			<?php else : ?>
				<span class="ah-category-hero-initial"><?php echo esc_html( $initial ); ?></span>
				<span class="ah-category-hero-orb ah-category-hero-orb-one"></span>
				<span class="ah-category-hero-orb ah-category-hero-orb-two"></span>
			<?php endif; ?>
		</div>
	</section>
	<?php
}

if ( is_admin() ) {
	require_once __DIR__ . '/includes/homepage-settings.php';
}
