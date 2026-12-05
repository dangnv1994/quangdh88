<?php
/**
 * Amazon Product Box Template
 *
 * Variables available:
 *   $product       — Product model instance
 *   $options       — Render options (layout, cta_text, cta_color, show_rating, show_prime, show_disclaimer)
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

$layout        = $options['layout'] ?? 'horizontal';
$cta_text      = $options['cta_text'] ?? \__( 'Check Price on Amazon', 'frumbik-affiliate-hub' );
$cta_color     = $options['cta_color'] ?? '#FF9900';
$show_rating   = $options['show_rating'] ?? true;
$show_prime    = $options['show_prime'] ?? true;
$show_disclaimer = $options['show_disclaimer'] ?? true;
$nofollow      = $options['nofollow'] ?? true;

// C5 fix: Apply geo-targeting to affiliate URL when a geo_marketplace is set.
$geo_marketplace = $options['geo_marketplace'] ?? null;
$affiliate_url   = \Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer::resolve_affiliate_url( $product, $geo_marketplace );
$rel_attr      = $nofollow ? 'nofollow sponsored noopener' : 'sponsored noopener';
$has_image     = ! empty( $product->image_url );
$has_price     = ! empty( $price_display['price'] );
$tier          = $price_display['tier'] ?? 'manual';
$notice        = $price_display['notice'] ?? null;
$has_discount  = $product->has_discount() && $tier !== 'expired' && $tier !== 'manual';
$discount_pct  = $has_discount ? $product->get_discount_percent() : 0;

$is_stub     = $product->is_stub();
$box_classes = 'afh-product-box afh-product-box--' . \esc_attr( $layout );

// W1: Ensure accessible title even when product title is empty.
$accessible_title = $product->title ?: $product->asin;
?>
<div class="<?php echo \esc_attr( $box_classes ); ?>" data-afh-asin="<?php echo \esc_attr( $product->asin ); ?>" data-afh-marketplace="<?php echo \esc_attr( $product->marketplace ); ?>" data-afh-block-type="product-box">

	<?php // --- Image --- ?>
	<div class="afh-product-box__image-wrap">
		<?php if ( $has_image ) : ?>
			<a href="<?php echo \esc_url( $affiliate_url ); ?>"
			   rel="<?php echo \esc_attr( $rel_attr ); ?>"
			   target="_blank"
			   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>"
			   aria-label="<?php echo \esc_attr( $accessible_title ); ?>">
				<img class="afh-product-box__image"
				     src="<?php echo \esc_url( $product->image_url ); ?>"
				     alt="<?php echo \esc_attr( $accessible_title ); ?>"
				     width="180"
				     height="180"
				     loading="lazy"
				     decoding="async" />
			</a>
		<?php else : ?>
			<div class="afh-product-box__image-placeholder" aria-hidden="true">
				<span class="afh-product-box__placeholder-icon"></span>
			</div>
		<?php endif; ?>

		<?php if ( $has_discount && $discount_pct > 0 ) : ?>
			<span class="afh-product-box__discount-badge">
				<?php
				/* translators: %d: discount percentage */
				printf( \esc_html__( '-%d%%', 'frumbik-affiliate-hub' ), $discount_pct );
				?>
			</span>
		<?php endif; ?>
	</div>

	<?php // --- Content --- ?>
	<div class="afh-product-box__content">

		<?php if ( ! empty( $product->brand ) ) : ?>
			<span class="afh-product-box__brand"><?php echo \esc_html( $product->brand ); ?></span>
		<?php endif; ?>

		<?php if ( $is_stub ) : ?>
			<h3 class="afh-product-box__title afh-product-box__title--stub">
				<a href="<?php echo \esc_url( $affiliate_url ); ?>"
				   rel="<?php echo \esc_attr( $rel_attr ); ?>"
				   target="_blank"
				   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>">
					<?php echo \esc_html__( 'View Product on Amazon', 'frumbik-affiliate-hub' ); ?>
				</a>
			</h3>
		<?php else : ?>
			<h3 class="afh-product-box__title">
				<a href="<?php echo \esc_url( $affiliate_url ); ?>"
				   rel="<?php echo \esc_attr( $rel_attr ); ?>"
				   target="_blank"
				   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>">
					<?php echo \esc_html( $product->title ); ?>
				</a>
			</h3>
		<?php endif; ?>

		<?php if ( ! empty( $product->description ) ) : ?>
			<p class="afh-product-box__description"><?php echo \esc_html( $product->description ); ?></p>
		<?php endif; ?>

		<?php // --- Meta: Rating + Prime --- ?>
		<div class="afh-product-box__meta">
			<?php if ( $show_rating && $product->rating > 0 ) : ?>
				<span class="afh-product-box__rating"
				      role="img"
				      aria-label="<?php
				      /* translators: 1: star rating, 2: number of ratings */
				      printf( \esc_attr__( '%1$s out of 5 stars, %2$s ratings', 'frumbik-affiliate-hub' ), number_format( $product->rating, 1 ), number_format_i18n( $product->rating_count ) );
				      ?>">
					<span class="afh-product-box__stars" style="--rating: <?php echo \esc_attr( $product->rating ); ?>"></span>
					<?php if ( $product->rating_count > 0 ) : ?>
						<span class="afh-product-box__rating-count">(<?php echo \esc_html( number_format_i18n( $product->rating_count ) ); ?>)</span>
					<?php endif; ?>
				</span>
			<?php elseif ( $show_rating && $is_stub ) : ?>
				<span class="afh-product-box__rating-na"><?php \esc_html_e( 'No data', 'frumbik-affiliate-hub' ); ?></span>
			<?php endif; ?>

			<?php if ( $show_prime && $product->is_prime ) : ?>
				<span class="afh-product-box__prime">
					<span class="afh-product-box__prime-icon" aria-hidden="true"></span>
					<?php echo \esc_html__( 'Prime', 'frumbik-affiliate-hub' ); ?>
				</span>
			<?php endif; ?>
		</div>

		<?php // --- Pricing --- ?>
		<?php if ( $has_price ) : ?>
			<div class="afh-product-box__pricing">
				<?php if ( $tier === 'stale' ) : ?>
					<span class="afh-product-box__tier-indicator afh-product-box__tier-indicator--stale" aria-hidden="true"></span>
				<?php elseif ( $tier === 'fresh' ) : ?>
					<span class="afh-product-box__tier-indicator afh-product-box__tier-indicator--fresh" aria-hidden="true"></span>
				<?php endif; ?>

				<span class="afh-product-box__price<?php echo $tier === 'stale' ? ' afh-product-box__price--stale' : ''; ?>">
					<?php echo \esc_html( $price_display['price'] ); ?>
				</span>

				<?php if ( $has_discount && ! empty( $price_display['original_price'] ) ) : ?>
					<span class="afh-product-box__original-price"><?php echo \esc_html( $price_display['original_price'] ); ?></span>
				<?php endif; ?>

				<?php if ( ! empty( $notice ) ) : ?>
					<span class="afh-product-box__price-notice"><?php echo \esc_html( $notice ); ?></span>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<div class="afh-product-box__pricing">
				<a href="<?php echo \esc_url( $affiliate_url ); ?>"
				   class="afh-product-box__price-na"
				   rel="<?php echo \esc_attr( $rel_attr ); ?>"
				   target="_blank"
				   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>">
					<?php \esc_html_e( 'Check Amazon', 'frumbik-affiliate-hub' ); ?>
				</a>
			</div>
		<?php endif; ?>

		<?php // --- CTA Button --- ?>
		<a class="afh-product-box__cta"
		   href="<?php echo \esc_url( $affiliate_url ); ?>"
		   rel="<?php echo \esc_attr( $rel_attr ); ?>"
		   target="_blank"
		   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>"
		   <?php if ( $cta_color !== '#FF9900' ) : ?>
		   style="background-color: <?php echo \esc_attr( $cta_color ); ?>"
		   <?php endif; ?>>
			<?php echo \esc_html( $cta_text ); ?>
		</a>

		<?php // --- Disclaimer --- ?>
		<?php if ( $show_disclaimer ) : ?>
			<div class="afh-product-box__disclaimer">
				<?php echo \esc_html__( 'As an Amazon Associate we earn from qualifying purchases. Prices and availability are subject to change.', 'frumbik-affiliate-hub' ); ?>
				<?php if ( ! empty( $product->last_api_fetch ) ) : ?>
					<?php
					/* translators: %s: date/time of last price update */
					printf( \esc_html__( 'Last updated: %s.', 'frumbik-affiliate-hub' ), \esc_html( \date_i18n( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), strtotime( $product->last_api_fetch ) ) ) );
					?>
				<?php endif; ?>
			</div>
		<?php endif; ?>

	</div>
</div>
