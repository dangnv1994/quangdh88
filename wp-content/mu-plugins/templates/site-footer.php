<?php
/**
 * Shared AffiliateHub site footer.
 *
 * @package AffiliateHubHomepage
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$settings      = affiliatehub_homepage_get_settings();
$logo_url      = absint( $settings['logo_id'] ) ? wp_get_attachment_image_url( absint( $settings['logo_id'] ), 'full' ) : '';
$home_url      = home_url( '/' );
$contact_page  = get_page_by_path( 'lien-he' );
$privacy_page  = get_page_by_path( 'chinh-sach-bao-mat' );
$contact_url   = $settings['footer_contact_url'] ? $settings['footer_contact_url'] : ( $contact_page ? get_permalink( $contact_page ) : '' );
$privacy_url   = $settings['footer_privacy_url'] ? $settings['footer_privacy_url'] : ( $privacy_page ? get_permalink( $privacy_page ) : '' );
$footer_links  = array(
	array( 'label' => $settings['footer_link_one_label'], 'url' => $settings['footer_link_one_url'] ),
	array( 'label' => $settings['footer_link_two_label'], 'url' => $settings['footer_link_two_url'] ),
	array( 'label' => $settings['footer_link_three_label'], 'url' => $settings['footer_link_three_url'] ),
);
$info_links    = array(
	array( 'label' => $settings['footer_about_label'], 'url' => $settings['footer_about_url'] ),
	array( 'label' => $settings['footer_contact_label'], 'url' => $contact_url ),
	array( 'label' => $settings['footer_privacy_label'], 'url' => $privacy_url ),
);
$social_links  = array(
	array( 'label' => $settings['footer_social_one_label'], 'url' => $settings['footer_social_one_url'] ),
	array( 'label' => $settings['footer_social_two_label'], 'url' => $settings['footer_social_two_url'] ),
);
$social_links  = array_values(
	array_filter(
		$social_links,
		static function ( $social_link ) {
			return $social_link['label'] && $social_link['url'];
		}
	)
);
?>
<footer class="ah-footer" role="contentinfo">
	<div class="ah-footer-grid <?php echo $social_links ? 'has-social-links' : 'without-social-links'; ?>">
		<div class="ah-footer-brand">
			<a class="ah-brand ah-brand-inverse" href="<?php echo esc_url( $home_url ); ?>">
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
			<p><?php echo esc_html( $settings['footer_description'] ); ?></p>
		</div>

		<nav class="ah-footer-column" aria-label="<?php echo esc_attr( $settings['footer_discovery_title'] ); ?>">
			<h2><?php echo esc_html( $settings['footer_discovery_title'] ); ?></h2>
			<ul class="ah-footer-links">
				<?php foreach ( $footer_links as $footer_link ) : ?>
					<?php if ( $footer_link['label'] && $footer_link['url'] ) : ?>
						<li><a href="<?php echo esc_url( affiliatehub_site_chrome_url( $footer_link['url'] ) ); ?>"><?php echo esc_html( $footer_link['label'] ); ?></a></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		</nav>

		<nav class="ah-footer-column" aria-label="<?php echo esc_attr( $settings['footer_info_title'] ); ?>">
			<h2><?php echo esc_html( $settings['footer_info_title'] ); ?></h2>
			<ul class="ah-footer-links">
				<?php foreach ( $info_links as $info_link ) : ?>
					<?php if ( $info_link['label'] && $info_link['url'] ) : ?>
						<li><a href="<?php echo esc_url( affiliatehub_site_chrome_url( $info_link['url'] ) ); ?>"><?php echo esc_html( $info_link['label'] ); ?></a></li>
					<?php endif; ?>
				<?php endforeach; ?>
			</ul>
		</nav>

		<?php if ( $social_links ) : ?>
			<div>
				<h2><?php echo esc_html( $settings['footer_social_title'] ); ?></h2>
				<p><?php echo esc_html( $settings['footer_social_text'] ); ?></p>
				<nav aria-label="<?php echo esc_attr( $settings['footer_social_title'] ); ?>">
					<ul class="ah-footer-links ah-footer-social-links">
						<?php foreach ( $social_links as $social_link ) : ?>
							<li><a class="ah-footer-social" href="<?php echo esc_url( $social_link['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $social_link['label'] ); ?></a></li>
						<?php endforeach; ?>
					</ul>
				</nav>
			</div>
		<?php endif; ?>
	</div>
	<div class="ah-footer-bottom">
		<small>© <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php echo esc_html( $settings['brand_name'] ); ?>. <?php echo esc_html( $settings['footer_copyright'] ); ?></small>
		<a href="<?php echo esc_url( affiliatehub_site_chrome_url( '#about' ) ); ?>"><?php echo esc_html( $settings['footer_tagline'] ); ?></a>
	</div>
</footer>
