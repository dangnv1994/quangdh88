<?php
/**
 * Amazon Inline Link Template
 *
 * Renders an inline text link with optional hover tooltip showing
 * product image, title, rating, and price.
 *
 * Variables available:
 *   $product       — Product model instance (or null for fallback)
 *   $options       — Render options (text, show_tooltip, nofollow, marketplace, asin)
 *   $price_display — Array with keys: price, notice, tier, original_price
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Rendering
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var \Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product $product */
/** @var array $options */
/** @var array $price_display */

$anchor_text  = $options['text'] ?? '';
$show_tooltip = $options['show_tooltip'] ?? true;
$nofollow     = $options['nofollow'] ?? true;
$marketplace  = $options['marketplace'] ?? 'US';
$asin         = $options['asin'] ?? $product->asin;

// C5 fix: Apply geo-targeting to affiliate URL when a geo_marketplace is set.
$geo_marketplace = $options['geo_marketplace'] ?? null;
$affiliate_url   = \Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer::resolve_affiliate_url( $product, $geo_marketplace );
$rel_attr      = $nofollow ? 'nofollow sponsored noopener' : 'sponsored noopener';
$is_stub       = $product->is_stub();
$has_image     = ! empty( $product->image_url );
$has_price     = ! empty( $price_display['price'] );

// Stub products: no tooltip, just the link.
$render_tooltip = $show_tooltip && ! $is_stub;

// Accessible title for the tooltip image alt text.
$accessible_title = $product->title ?: $asin;
?>
<span class="afh-inline-link"
	data-afh-asin="<?php echo \esc_attr( $asin ); ?>"
	data-afh-marketplace="<?php echo \esc_attr( $marketplace ); ?>"
	data-afh-block-type="inline-link">

	<a class="afh-inline-link__anchor"
		href="<?php echo \esc_url( $affiliate_url ); ?>"
		rel="<?php echo \esc_attr( $rel_attr ); ?>"
		target="_blank"
		data-afh-amazon-track="<?php echo \esc_attr( $asin ); ?>"><?php
		// Anchor text: restrictive kses — only basic formatting, no links/images/event handlers.
		$allowed_tags = array(
			'strong' => array(),
			'em'     => array(),
			'b'      => array(),
			'i'      => array(),
			'span'   => array( 'class' => array() ),
		);
		echo \wp_kses( $anchor_text, $allowed_tags );
	?></a><?php

	if ( $render_tooltip ) : ?>

	<span class="afh-inline-link__tooltip" role="tooltip" aria-hidden="true">

		<?php if ( $has_image ) : ?>
		<span class="afh-inline-link__tooltip-image">
			<img src="<?php echo \esc_url( $product->image_url ); ?>"
				alt="<?php echo \esc_attr( $accessible_title ); ?>"
				width="80"
				height="80"
				loading="lazy"
				decoding="async" />
		</span>
		<?php endif; ?>

		<span class="afh-inline-link__tooltip-body">
			<span class="afh-inline-link__tooltip-title"><?php echo \esc_html( $accessible_title ); ?></span>

			<?php if ( $product->rating > 0 ) : ?>
			<span class="afh-inline-link__tooltip-rating"
				role="img"
				aria-label="<?php
				/* translators: 1: star rating, 2: number of ratings */
				printf(
					\esc_attr__( '%1$s out of 5 stars, %2$s ratings', 'frumbik-affiliate-hub' ),
					number_format( $product->rating, 1 ),
					number_format_i18n( $product->rating_count )
				);
				?>">
				<span class="afh-inline-link__tooltip-stars" style="--rating: <?php echo \esc_attr( $product->rating ); ?>"></span>
			</span>
			<?php endif; ?>

			<?php if ( $has_price ) : ?>
			<span class="afh-inline-link__tooltip-price"><?php echo \esc_html( $price_display['price'] ); ?></span>
			<?php else : ?>
			<span class="afh-inline-link__tooltip-price afh-inline-link__tooltip-price--na"><?php \esc_html_e( 'Check Amazon', 'frumbik-affiliate-hub' ); ?></span>
			<?php endif; ?>
		</span>

	</span>
	<?php endif; ?>

</span>
