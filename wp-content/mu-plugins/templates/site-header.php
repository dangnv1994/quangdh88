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
?>
<header class="ah-header" role="banner">
	<div class="ah-header-inner">
		<a class="ah-brand" href="<?php echo esc_url( $home_url ); ?>" aria-label="<?php echo esc_attr( $settings['brand_name'] . ' - ' . __( 'Trang chủ', 'affiliatehub-homepage' ) ); ?>">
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

		<button class="ah-menu-toggle" type="button" aria-controls="ah-primary-menu" aria-expanded="false" aria-label="<?php esc_attr_e( 'Mở menu', 'affiliatehub-homepage' ); ?>">
			<span></span>
			<span></span>
			<span></span>
		</button>

		<?php
		wp_nav_menu(
			array(
				'theme_location' => 'primary',
				'container'      => 'nav',
				'container_class'=> 'ah-nav',
				'container_id'   => 'ah-primary-menu',
				'container_aria_label' => __( 'Điều hướng chính', 'affiliatehub-homepage' ),
				'menu_class'     => 'ah-nav-menu',
				'fallback_cb'    => false,
				'depth'          => 0,
			)
		);
		?>

		<form class="ah-search" role="search" method="get" action="<?php echo esc_url( $home_url ); ?>">
			<label class="screen-reader-text" for="ah-search-input"><?php esc_html_e( 'Tìm bài đánh giá', 'affiliatehub-homepage' ); ?></label>
			<input id="ah-search-input" type="search" name="s" placeholder="<?php echo esc_attr( $settings['search_placeholder'] ); ?>" value="<?php echo esc_attr( get_search_query() ); ?>">
			<button type="submit" aria-label="<?php esc_attr_e( 'Tìm kiếm', 'affiliatehub-homepage' ); ?>">
				<svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="10.8" cy="10.8" r="6.8"/><path d="m16 16 5 5"/></svg>
			</button>
		</form>
	</div>
</header>
