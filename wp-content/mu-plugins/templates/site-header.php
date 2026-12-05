<?php
/**
 * Shared AffiliateHub site header.
 *
 * @package AffiliateHubHomepage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings       = affiliatehub_homepage_get_settings();
$logo_url       = absint( $settings['logo_id'] ) ? wp_get_attachment_image_url( absint( $settings['logo_id'] ), 'full' ) : '';
$home_url       = home_url( '/' );
$is_home        = is_front_page();
$enabled_sections = $settings['enabled_sections'];
$nav_items      = array(
	array( 'label' => $settings['nav_reviews_label'], 'url' => $settings['nav_reviews_url'], 'enabled' => 'reviews' ),
	array( 'label' => $settings['nav_best_label'], 'url' => $settings['nav_best_url'], 'enabled' => 'best' ),
	array( 'label' => $settings['nav_categories_label'], 'url' => $settings['nav_categories_url'], 'enabled' => 'categories' ),
	array( 'label' => $settings['nav_about_label'], 'url' => $settings['nav_about_url'], 'enabled' => 'about' ),
);
$extra_nav_items = is_array( $settings['extra_nav_items'] ) ? array_slice( $settings['extra_nav_items'], 0, 10 ) : array();
?>
<header class="ah-header" role="banner">
	<div class="ah-header-inner">
		<a class="ah-brand" href="<?php echo esc_url( $home_url ); ?>" aria-label="<?php echo esc_attr( $settings['brand_name'] . ' - ' . $settings['nav_home_label'] ); ?>">
			<?php if ( $logo_url ) : ?>
				<img class="ah-brand-logo" src="<?php echo esc_url( $logo_url ); ?>" alt="">
			<?php else : ?>
				<span class="ah-brand-mark" aria-hidden="true">
					<svg viewBox="0 0 42 42" role="presentation" focusable="false">
						<path d="M5 33h6V22H5v11Zm10 0h6V15h-6v18Zm10 0h6V9h-6v24Zm10 0h6V4h-6v29Z" fill="currentColor"/>
						<path d="m6 18 10-7 8 4 12-10" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="3"/>
						<path d="M30 5h6v6" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="3"/>
					</svg>
				</span>
			<?php endif; ?>
			<span class="ah-brand-copy">
				<strong><?php echo esc_html( $settings['brand_name'] ); ?></strong>
				<small><?php echo esc_html( $settings['brand_tagline'] ); ?></small>
			</span>
		</a>

		<nav class="ah-nav" aria-label="<?php esc_attr_e( 'Điều hướng chính', 'affiliatehub-homepage' ); ?>">
			<a class="<?php echo $is_home ? 'is-current' : ''; ?>" href="<?php echo esc_url( $home_url ); ?>" <?php echo $is_home ? 'aria-current="page"' : ''; ?>><?php echo esc_html( $settings['nav_home_label'] ); ?></a>
			<?php foreach ( $nav_items as $nav_item ) : ?>
				<?php
				if ( isset( $nav_item['enabled'] ) && ! in_array( $nav_item['enabled'], $enabled_sections, true ) ) {
					continue;
				}

				?>
				<a href="<?php echo esc_url( affiliatehub_site_chrome_url( $nav_item['url'] ) ); ?>"><?php echo esc_html( $nav_item['label'] ); ?></a>
			<?php endforeach; ?>
			<?php foreach ( $extra_nav_items as $nav_item ) : ?>
				<?php
				$label = isset( $nav_item['label'] ) && is_string( $nav_item['label'] ) ? trim( $nav_item['label'] ) : '';
				$url   = isset( $nav_item['url'] ) && is_string( $nav_item['url'] ) ? affiliatehub_site_chrome_url( $nav_item['url'] ) : '';
				if ( '' === $label || '' === $url ) {
					continue;
				}
				?>
				<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
			<?php endforeach; ?>
		</nav>

		<form class="ah-search" role="search" method="get" action="<?php echo esc_url( $home_url ); ?>">
			<label class="screen-reader-text" for="ah-search-input"><?php esc_html_e( 'Tìm bài đánh giá', 'affiliatehub-homepage' ); ?></label>
			<input id="ah-search-input" type="search" name="s" placeholder="<?php echo esc_attr( $settings['search_placeholder'] ); ?>" value="<?php echo esc_attr( get_search_query() ); ?>">
			<button type="submit" aria-label="<?php esc_attr_e( 'Tìm kiếm', 'affiliatehub-homepage' ); ?>">
				<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
			</button>
		</form>
	</div>
</header>
