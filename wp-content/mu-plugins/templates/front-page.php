<?php
/**
 * AffiliateHub front page.
 *
 * @package AffiliateHubHomepage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings          = affiliatehub_homepage_get_settings();
$enabled_sections  = $settings['enabled_sections'];
$selected_category_ids = array_map( 'absint', $settings['category_ids'] );
$category_query     = array(
	'taxonomy'   => 'category',
	'hide_empty' => true,
	'number'     => 8,
	'orderby'    => 'count',
	'order'      => 'DESC',
);

if ( $selected_category_ids ) {
	$category_query['hide_empty'] = false;
	$category_query['include'] = $selected_category_ids;
	$category_query['number']  = count( $selected_category_ids );
	$category_query['orderby'] = 'include';
}

$categories = get_categories( $category_query );

if ( is_wp_error( $categories ) ) {
	$categories = array();
}

$category_icons = array(
	'laptop'      => '💻',
	'computer'    => '💻',
	'pc'          => '💻',
	'điện-thoại'  => '📱',
	'dien-thoai'  => '📱',
	'phone'       => '📱',
	'tai-nghe'    => '🎧',
	'audio'       => '🎧',
	'đồ-gia-dụng' => '🍳',
	'do-gia-dung' => '🍳',
	'gia-dung'    => '🍳',
	'thời-trang'  => '👕',
	'thoi-trang'  => '👕',
	'du-lich'     => '⚽',
	'nhà-cửa'     => '🏡',
	'nha-cua'     => '🏡',
	'cong-nghe'   => '✨',
);

$default_categories = array(
	array(
		'name' => 'Laptop & PC',
		'url'  => add_query_arg( 's', 'Laptop PC', home_url( '/' ) ),
		'icon' => '💻',
	),
	array(
		'name' => 'Điện thoại',
		'url'  => add_query_arg( 's', 'Điện thoại', home_url( '/' ) ),
		'icon' => '📱',
	),
	array(
		'name' => 'Tai nghe & âm thanh',
		'url'  => add_query_arg( 's', 'Tai nghe', home_url( '/' ) ),
		'icon' => '🎧',
	),
	array(
		'name' => 'Đồ gia dụng',
		'url'  => add_query_arg( 's', 'Đồ gia dụng', home_url( '/' ) ),
		'icon' => '🍳',
	),
	array(
		'name' => 'Thời trang',
		'url'  => add_query_arg( 's', 'Thời trang', home_url( '/' ) ),
		'icon' => '👕',
	),
	array(
		'name' => 'Thể thao & du lịch',
		'url'  => add_query_arg( 's', 'Thể thao du lịch', home_url( '/' ) ),
		'icon' => '⚽',
	),
	array(
		'name' => 'Nhà cửa & đời sống',
		'url'  => add_query_arg( 's', 'Nhà cửa đời sống', home_url( '/' ) ),
		'icon' => '🏡',
	),
	array(
		'name' => 'Công nghệ',
		'url'  => add_query_arg( 's', 'Công nghệ', home_url( '/' ) ),
		'icon' => '✨',
	),
);

$category_cards = array();
$get_category_icon = static function ( $category ) use ( $category_icons, $settings ) {
	$icon = '✨';

	foreach ( $category_icons as $needle => $category_icon ) {
		if ( false !== strpos( remove_accents( strtolower( $category->slug . '-' . $category->name ) ), remove_accents( strtolower( $needle ) ) ) ) {
			$icon = $category_icon;
			break;
		}
	}

	if ( isset( $settings['category_icons'][ $category->term_id ] ) && $settings['category_icons'][ $category->term_id ] ) {
		$icon = $settings['category_icons'][ $category->term_id ];
	}

	return $icon;
};

if ( $categories ) {
	foreach ( $categories as $category ) {
		$category_cards[] = array(
			'name' => $category->name,
			'url'  => get_category_link( $category->term_id ),
			'icon' => $get_category_icon( $category ),
		);
	}
} else {
	$category_cards = $default_categories;
}

$recommendation_cards = array();
$recommendation_ids   = array_filter( array_map( 'absint', $settings['recommendation_ids'] ) );

if ( $recommendation_ids ) {
	$recommendation_categories = get_categories(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'include'    => $recommendation_ids,
			'orderby'    => 'include',
			'number'     => 3,
		)
	);

	foreach ( $recommendation_categories as $recommendation_category ) {
		$recommendation_cards[] = array(
			'name' => $recommendation_category->name,
			'url'  => get_category_link( $recommendation_category->term_id ),
			'icon' => $get_category_icon( $recommendation_category ),
		);
	}
}

if ( ! $recommendation_cards ) {
	$recommendation_cards = array_slice( $category_cards, 0, 3 );
}

$reviews = get_posts(
	array(
		'post_type'           => 'post',
		'post_status'         => 'publish',
		'posts_per_page'      => absint( $settings['reviews_count'] ),
		'ignore_sticky_posts' => true,
	)
);

$featured_products = array();
$new_products      = array();
$shop_url          = function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' );
$get_affiliate_url = static function ( $product ) {
	if ( ! is_object( $product ) ) {
		return '';
	}

	if ( method_exists( $product, 'get_product_url' ) ) {
		$affiliate_url = $product->get_product_url();
		if ( $affiliate_url ) {
			return $affiliate_url;
		}
	}

	if ( method_exists( $product, 'get_meta' ) ) {
		return $product->get_meta( '_aah_at_affiliate_url', true );
	}

	return '';
};

if ( function_exists( 'wc_get_products' ) ) {
	$featured_products = wc_get_products(
		array(
			'status'   => 'publish',
			'featured' => true,
			'visibility' => 'visible',
			'limit'    => 8,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'return'   => 'objects',
		)
	);

	$new_products = wc_get_products(
		array(
			'status'  => 'publish',
			'visibility' => 'visible',
			'limit'   => 8,
			'orderby' => 'date',
			'order'   => 'DESC',
			'return'  => 'objects',
		)
	);
}

$posts_page_id    = (int) get_option( 'page_for_posts' );
$reviews_page_url = $posts_page_id ? get_permalink( $posts_page_id ) : add_query_arg( 'post_type', 'post', home_url( '/' ) );

get_header();
?>

<div class="ah-home">
	<main id="main" class="ah-main">
		<section class="ah-hero" aria-labelledby="ah-hero-title">
			<div class="ah-hero-copy">
				<span class="ah-eyebrow"><?php echo esc_html( $settings['hero_eyebrow'] ); ?></span>
				<h1 id="ah-hero-title"><?php echo nl2br( esc_html( $settings['hero_title'] ) ); ?></h1>
				<p><?php echo esc_html( $settings['hero_description'] ); ?></p>
				<div class="ah-hero-actions">
					<a class="ah-button ah-button-primary" href="<?php echo esc_url( $settings['hero_cta_url'] ); ?>"><?php echo esc_html( $settings['hero_cta_label'] ); ?> <span aria-hidden="true">→</span></a>
					<a class="ah-button ah-button-quiet" href="<?php echo esc_url( $settings['hero_secondary_url'] ); ?>"><span class="ah-play-icon" aria-hidden="true">▶</span> <?php echo esc_html( $settings['hero_secondary_label'] ); ?></a>
				</div>
				<div class="ah-proof-points" aria-label="Điểm nổi bật">
					<div><span aria-hidden="true">◎</span><strong><?php echo esc_html( $settings['proof_one_title'] ); ?></strong><small><?php echo esc_html( $settings['proof_one_text'] ); ?></small></div>
					<div><span aria-hidden="true">☆</span><strong><?php echo esc_html( $settings['proof_two_title'] ); ?></strong><small><?php echo esc_html( $settings['proof_two_text'] ); ?></small></div>
					<div><span aria-hidden="true">♡</span><strong><?php echo esc_html( $settings['proof_three_title'] ); ?></strong><small><?php echo esc_html( $settings['proof_three_text'] ); ?></small></div>
				</div>
			</div>
			<div class="ah-hero-art" role="img" aria-label="Laptop hiển thị giỏ hàng trực tuyến">
				<div class="ah-orb ah-orb-one"></div>
				<div class="ah-orb ah-orb-two"></div>
				<div class="ah-desk"></div>
				<div class="ah-laptop">
					<div class="ah-laptop-screen">
						<div class="ah-cart-icon" aria-hidden="true">
							<svg viewBox="0 0 96 96"><path d="M12 17h12l9 48h43l12-35H29M39 36v22m18-22v22m18-22v22M37 76a5 5 0 1 0 0 .1m34-.1a5 5 0 1 0 0 .1"/></svg>
						</div>
						<span class="ah-screen-tag">Chọn<br>thông minh</span>
					</div>
					<div class="ah-laptop-base"></div>
				</div>
				<div class="ah-rating-float"><span aria-hidden="true">★★★★★</span><strong>Đánh giá chi tiết</strong><small>Trước khi bạn quyết định</small></div>
				<div class="ah-plant" aria-hidden="true">🌿</div>
			</div>
		</section>

		<?php
		$ad_banner_slides = array();
		if ( is_array( $settings['ad_banners'] ) ) {
			foreach ( $settings['ad_banners'] as $banner ) {
				if ( ! is_array( $banner ) ) {
					continue;
				}

				$image_id = isset( $banner['image_id'] ) ? absint( $banner['image_id'] ) : 0;
				$url      = isset( $banner['url'] ) && is_string( $banner['url'] ) ? esc_url( $banner['url'], array( 'http', 'https' ) ) : '';
				if ( ! $image_id || ! wp_attachment_is_image( $image_id ) || '' === $url ) {
					continue;
				}

				$alt = isset( $banner['alt'] ) && is_string( $banner['alt'] ) ? trim( $banner['alt'] ) : '';
				$ad_banner_slides[] = array(
					'image_id' => $image_id,
					'url'      => $url,
					'alt'      => '' !== $alt ? $alt : __( 'Banner quảng cáo', 'affiliatehub-homepage' ),
				);
			}
		}
		?>
		<?php if ( $ad_banner_slides ) : ?>
			<section class="ah-ad-slider" data-ah-ad-slider role="region" aria-roledescription="<?php esc_attr_e( 'băng chuyền', 'affiliatehub-homepage' ); ?>" aria-label="<?php esc_attr_e( 'Banner quảng cáo', 'affiliatehub-homepage' ); ?>">
				<div class="ah-ad-slides">
					<?php foreach ( $ad_banner_slides as $index => $banner ) : ?>
						<article class="ah-ad-slide" data-ah-ad-slide role="group" aria-roledescription="<?php esc_attr_e( 'slide', 'affiliatehub-homepage' ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Banner %1$d trên %2$d', 'affiliatehub-homepage' ), $index + 1, count( $ad_banner_slides ) ) ); ?>" <?php echo 0 === $index ? '' : 'hidden'; ?>>
							<span class="ah-ad-banner-label"><?php esc_html_e( 'Quảng cáo', 'affiliatehub-homepage' ); ?></span>
							<a href="<?php echo esc_url( $banner['url'] ); ?>" target="_blank" rel="sponsored nofollow noopener">
								<?php
								echo wp_get_attachment_image(
									$banner['image_id'],
									'full',
									false,
									array(
										'class'   => 'ah-ad-banner-image',
										'alt'     => $banner['alt'],
										'loading' => 0 === $index ? 'eager' : 'lazy',
									)
								);
								?>
							</a>
						</article>
					<?php endforeach; ?>
				</div>
				<?php if ( count( $ad_banner_slides ) > 1 ) : ?>
					<button class="ah-ad-control ah-ad-prev" type="button" data-ah-ad-prev aria-label="<?php esc_attr_e( 'Banner trước', 'affiliatehub-homepage' ); ?>">‹</button>
					<button class="ah-ad-control ah-ad-next" type="button" data-ah-ad-next aria-label="<?php esc_attr_e( 'Banner tiếp theo', 'affiliatehub-homepage' ); ?>">›</button>
					<button class="ah-ad-pause" type="button" data-ah-ad-toggle data-pause-label="<?php esc_attr_e( 'Tạm dừng tự chuyển banner', 'affiliatehub-homepage' ); ?>" data-play-label="<?php esc_attr_e( 'Tiếp tục tự chuyển banner', 'affiliatehub-homepage' ); ?>" aria-label="<?php esc_attr_e( 'Tạm dừng tự chuyển banner', 'affiliatehub-homepage' ); ?>" aria-pressed="false">Ⅱ</button>
					<div class="ah-ad-dots" role="group" aria-label="<?php esc_attr_e( 'Chọn banner', 'affiliatehub-homepage' ); ?>">
						<?php foreach ( $ad_banner_slides as $index => $banner ) : ?>
							<button type="button" data-ah-ad-dot="<?php echo esc_attr( (string) $index ); ?>" aria-label="<?php echo esc_attr( sprintf( __( 'Hiển thị banner %d', 'affiliatehub-homepage' ), $index + 1 ) ); ?>" <?php echo 0 === $index ? 'aria-current="true"' : ''; ?>></button>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<?php if ( in_array( 'categories', $enabled_sections, true ) ) : ?>
			<section id="categories" class="ah-section ah-categories" aria-labelledby="ah-categories-title">
				<div class="ah-section-heading ah-centered">
					<h2 id="ah-categories-title"><?php echo esc_html( $settings['categories_title'] ); ?></h2>
					<p><?php echo esc_html( $settings['categories_subtitle'] ); ?></p>
				</div>
				<div class="ah-category-grid">
					<?php foreach ( $category_cards as $category_card ) : ?>
						<a class="ah-category-card" href="<?php echo esc_url( $category_card['url'] ); ?>">
							<span class="ah-category-icon" aria-hidden="true"><?php echo esc_html( $category_card['icon'] ); ?></span>
							<span><?php echo esc_html( $category_card['name'] ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( in_array( 'featured_products', $enabled_sections, true ) && $featured_products ) : ?>
			<section id="featured-products" class="ah-section ah-product-section" aria-labelledby="ah-featured-products-title">
				<div class="ah-section-heading">
					<div><h2 id="ah-featured-products-title"><span class="ah-heading-icon" aria-hidden="true">★</span> <?php echo esc_html( $settings['featured_products_title'] ); ?></h2><p><?php echo esc_html( $settings['featured_products_subtitle'] ); ?></p></div>
					<a class="ah-text-link" href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'Xem tất cả', 'affiliatehub-homepage' ); ?> <span aria-hidden="true">→</span></a>
				</div>
				<div class="ah-product-grid">
					<?php foreach ( $featured_products as $product ) : ?>
						<?php
						$product_id = $product->get_id();
						$image      = get_the_post_thumbnail( $product_id, 'medium', array( 'class' => 'ah-product-image', 'loading' => 'lazy', 'alt' => esc_attr( $product->get_name() ) ) );
						$affiliate_url = $get_affiliate_url( $product );
						?>
						<article class="ah-product-card">
							<a class="ah-product-image-wrap" href="<?php echo esc_url( get_permalink( $product_id ) ); ?>">
								<?php if ( $image ) : ?>
									<?php echo wp_kses_post( $image ); ?>
								<?php else : ?>
									<span class="ah-product-placeholder" aria-hidden="true">✦</span>
								<?php endif; ?>
							</a>
							<div class="ah-product-content">
								<h3><a href="<?php echo esc_url( get_permalink( $product_id ) ); ?>" title="<?php echo esc_attr( $product->get_name() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></h3>
								<div class="ah-product-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
								<?php if ( $affiliate_url ) : ?>
									<a class="ah-product-buy" href="<?php echo esc_url( $affiliate_url ); ?>" target="_blank" rel="sponsored nofollow noopener"><?php esc_html_e( 'Mua ngay', 'affiliatehub-homepage' ); ?> <span aria-hidden="true">→</span></a>
								<?php endif; ?>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( in_array( 'new_products', $enabled_sections, true ) && $new_products ) : ?>
			<section id="new-products" class="ah-section ah-product-section" aria-labelledby="ah-new-products-title">
				<div class="ah-section-heading">
					<div><h2 id="ah-new-products-title"><span class="ah-heading-icon" aria-hidden="true">✦</span> <?php echo esc_html( $settings['new_products_title'] ); ?></h2><p><?php echo esc_html( $settings['new_products_subtitle'] ); ?></p></div>
					<a class="ah-text-link" href="<?php echo esc_url( $shop_url ); ?>"><?php esc_html_e( 'Xem tất cả', 'affiliatehub-homepage' ); ?> <span aria-hidden="true">→</span></a>
				</div>
				<div class="ah-product-grid">
					<?php foreach ( $new_products as $product ) : ?>
						<?php
						$product_id = $product->get_id();
						$image      = get_the_post_thumbnail( $product_id, 'medium', array( 'class' => 'ah-product-image', 'loading' => 'lazy', 'alt' => esc_attr( $product->get_name() ) ) );
						$affiliate_url = $get_affiliate_url( $product );
						?>
						<article class="ah-product-card">
							<a class="ah-product-image-wrap" href="<?php echo esc_url( get_permalink( $product_id ) ); ?>">
								<?php if ( $image ) : ?>
									<?php echo wp_kses_post( $image ); ?>
								<?php else : ?>
									<span class="ah-product-placeholder" aria-hidden="true">✦</span>
								<?php endif; ?>
							</a>
							<div class="ah-product-content">
								<h3><a href="<?php echo esc_url( get_permalink( $product_id ) ); ?>" title="<?php echo esc_attr( $product->get_name() ); ?>"><?php echo esc_html( $product->get_name() ); ?></a></h3>
								<div class="ah-product-price"><?php echo wp_kses_post( $product->get_price_html() ); ?></div>
								<?php if ( $affiliate_url ) : ?>
									<a class="ah-product-buy" href="<?php echo esc_url( $affiliate_url ); ?>" target="_blank" rel="sponsored nofollow noopener"><?php esc_html_e( 'Mua ngay', 'affiliatehub-homepage' ); ?> <span aria-hidden="true">→</span></a>
								<?php endif; ?>
							</div>
						</article>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( in_array( 'reviews', $enabled_sections, true ) ) : ?>
			<section id="reviews" class="ah-section" aria-labelledby="ah-reviews-title">
				<div class="ah-section-heading">
					<div><h2 id="ah-reviews-title"><span class="ah-heading-icon" aria-hidden="true">★</span> <?php echo esc_html( $settings['reviews_title'] ); ?></h2><p><?php echo esc_html( $settings['reviews_subtitle'] ); ?></p></div>
					<a class="ah-text-link" href="<?php echo esc_url( $reviews_page_url ); ?>">Xem tất cả <span aria-hidden="true">→</span></a>
				</div>
				<?php if ( $reviews ) : ?>
					<div class="ah-review-grid">
						<?php foreach ( $reviews as $review ) : ?>
							<?php
							$review_categories = get_the_category( $review->ID );
							$review_category   = $review_categories ? $review_categories[0]->name : __( 'Đánh giá', 'affiliatehub-homepage' );
							$review_icon       = $review_categories ? $get_category_icon( $review_categories[0] ) : '✨';
							$thumbnail         = get_the_post_thumbnail( $review->ID, 'large', array( 'class' => 'ah-review-image', 'loading' => 'lazy', 'alt' => esc_attr( get_the_title( $review ) ) ) );
							?>
							<article class="ah-review-card">
								<a class="ah-review-image-wrap" href="<?php echo esc_url( get_permalink( $review ) ); ?>">
									<?php
									if ( $thumbnail ) {
										echo wp_kses_post( $thumbnail );
									} else {
										?>
										<span class="ah-review-placeholder" aria-hidden="true"><?php echo esc_html( $review_icon ); ?></span>
										<?php
									}
									?>
									<span class="ah-review-badge"><?php echo esc_html( $review_category ); ?></span>
								</a>
								<div class="ah-review-content">
									<h3><a href="<?php echo esc_url( get_permalink( $review ) ); ?>"><?php echo esc_html( get_the_title( $review ) ); ?></a></h3>
									<p><?php echo esc_html( wp_trim_words( get_the_excerpt( $review ), 16 ) ); ?></p>
									<time datetime="<?php echo esc_attr( get_the_date( DATE_W3C, $review ) ); ?>"><?php echo esc_html( get_the_date( 'j M, Y', $review ) ); ?></time>
								</div>
							</article>
						<?php endforeach; ?>
					</div>
				<?php else : ?>
					<div class="ah-empty-state">
						<span aria-hidden="true">✦</span>
						<p>Những bài review đầu tiên sẽ xuất hiện tại đây sau khi được xuất bản.</p>
					</div>
				<?php endif; ?>
			</section>
		<?php endif; ?>

		<?php if ( in_array( 'best', $enabled_sections, true ) ) : ?>
			<section id="best-lists" class="ah-section ah-best-lists" aria-labelledby="ah-best-title">
				<div class="ah-section-heading">
					<div><h2 id="ah-best-title"><span class="ah-heading-icon ah-trophy" aria-hidden="true">♜</span> <?php echo esc_html( $settings['best_title'] ); ?></h2><p><?php echo esc_html( $settings['best_subtitle'] ); ?></p></div>
					<a class="ah-text-link" href="#categories">Xem danh mục <span aria-hidden="true">→</span></a>
				</div>
				<div class="ah-guide-grid">
					<?php foreach ( $recommendation_cards as $index => $category_card ) : ?>
						<a class="ah-guide-card ah-guide-card-<?php echo esc_attr( (string) ( $index + 1 ) ); ?>" href="<?php echo esc_url( $category_card['url'] ); ?>">
							<span class="ah-guide-copy"><strong>Khám phá <?php echo esc_html( $category_card['name'] ); ?></strong><small>Reviews, so sánh và gợi ý hữu ích</small><span class="ah-guide-link">Xem bài viết <span aria-hidden="true">→</span></span></span>
							<span class="ah-guide-visual" aria-hidden="true"><?php echo esc_html( $category_card['icon'] ); ?></span>
						</a>
					<?php endforeach; ?>
				</div>
			</section>
		<?php endif; ?>

		<?php if ( in_array( 'newsletter', $enabled_sections, true ) ) : ?>
			<section class="ah-newsletter" aria-labelledby="ah-newsletter-title">
				<div class="ah-newsletter-icon" aria-hidden="true">✉</div>
				<div class="ah-newsletter-copy"><h2 id="ah-newsletter-title"><?php echo esc_html( $settings['newsletter_title'] ); ?></h2><p><?php echo esc_html( $settings['newsletter_text'] ); ?></p></div>
				<a class="ah-button ah-button-light" href="<?php echo esc_url( $settings['newsletter_url'] ); ?>"><?php echo esc_html( $settings['newsletter_button'] ); ?> <span aria-hidden="true">→</span></a>
			</section>
		<?php endif; ?>

		<?php if ( in_array( 'about', $enabled_sections, true ) ) : ?>
			<section id="about" class="ah-about" aria-labelledby="ah-about-title">
				<h2 id="ah-about-title"><?php echo esc_html( $settings['about_title'] ); ?></h2>
				<p><?php echo esc_html( $settings['about_text'] ); ?></p>
			</section>
		<?php endif; ?>
	</main>
</div>

<?php
get_footer();
