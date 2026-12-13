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
?>
<footer class="ah-footer" role="contentinfo">
	<div class="ah-footer-grid">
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
			<p><?php echo esc_html( $settings['brand_tagline'] ); ?></p>
		</div>

		<?php for ( $widget_area = 1; $widget_area <= 5; $widget_area++ ) : ?>
			<?php if ( is_active_sidebar( 'footer-' . $widget_area ) ) : ?>
				<div class="ah-footer-widget ah-footer-widget-<?php echo esc_attr( (string) $widget_area ); ?>">
					<?php dynamic_sidebar( 'footer-' . $widget_area ); ?>
				</div>
			<?php endif; ?>
		<?php endfor; ?>
	</div>
	<div class="ah-footer-bottom">
		<small>© <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php echo esc_html( $settings['brand_name'] ); ?>.</small>
		<a href="<?php echo esc_url( home_url( '/' ) ); ?>"><?php echo esc_html( $settings['brand_tagline'] ); ?></a>
	</div>
</footer>
