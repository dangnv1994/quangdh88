<?php
/**
 * Amazon Product Card Template (compact card for grids / lists)
 *
 * Variables available:
 *   $product       — Product model instance
 *   $options       — Render options (cta_text, cta_color, nofollow, show_rating, show_prime)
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

$cta_text    = $options['cta_text'] ?? \__( 'Check Price on Amazon', 'frumbik-affiliate-hub' );
$cta_color   = $options['cta_color'] ?? '#FF9900';
$show_rating = $options['show_rating'] ?? true;
$show_prime  = $options['show_prime'] ?? true;
$nofollow    = $options['nofollow'] ?? true;
$rel_attr    = $nofollow ? 'nofollow sponsored noopener' : 'sponsored noopener';

// C5 fix: Apply geo-targeting to affiliate URL when a geo_marketplace is set.
$geo_marketplace = $options['geo_marketplace'] ?? null;
$affiliate_url   = \Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer::resolve_affiliate_url( $product, $geo_marketplace );
$has_image     = ! empty( $product->image_url );
$show_price    = $options['show_price'] ?? true;
$has_price     = $show_price && ! empty( $price_display['price'] );
$tier          = $price_display['tier'] ?? 'manual';
$has_discount  = $product->has_discount() && $tier !== 'expired' && $tier !== 'manual';
$discount_pct  = $has_discount ? $product->get_discount_percent() : 0;

$is_stub = $product->is_stub();

// W1: Ensure accessible title even when product title is empty.
$accessible_title = $product->title ?: $product->asin;
?>
<article class="afh-product-card" data-afh-asin="<?php echo \esc_attr( $product->asin ); ?>" data-afh-marketplace="<?php echo \esc_attr( $product->marketplace ); ?>" data-afh-block-type="product-card">

	<div class="afh-product-card__image">
		<?php if ( $has_image ) : ?>
			<a href="<?php echo \esc_url( $affiliate_url ); ?>"
			   rel="<?php echo \esc_attr( $rel_attr ); ?>"
			   target="_blank"
			   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>"
			   aria-label="<?php echo \esc_attr( $accessible_title ); ?>">
				<img src="<?php echo \esc_url( $product->image_url ); ?>"
				     alt="<?php echo \esc_attr( $accessible_title ); ?>"
				     width="150"
				     height="150"
				     loading="lazy"
				     decoding="async" />
			</a>
		<?php else : ?>
			<div class="afh-product-card__image-placeholder" aria-hidden="true">
				<span class="afh-product-card__placeholder-icon"></span>
			</div>
		<?php endif; ?>
		<?php if ( $has_discount && $discount_pct > 0 ) : ?>
			<span class="afh-product-card__badge">
				<?php
				/* translators: %d: discount percentage */
				printf( \esc_html__( '-%d%%', 'frumbik-affiliate-hub' ), $discount_pct );
				?>
			</span>
		<?php endif; ?>
	</div>

	<div class="afh-product-card__body">
		<?php if ( $is_stub ) : ?>
			<h4 class="afh-product-card__title afh-product-card__title--stub">
				<a href="<?php echo \esc_url( $affiliate_url ); ?>"
				   rel="<?php echo \esc_attr( $rel_attr ); ?>"
				   target="_blank"
				   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>">
					<?php echo \esc_html__( 'View Product on Amazon', 'frumbik-affiliate-hub' ); ?>
				</a>
			</h4>
		<?php else : ?>
			<h4 class="afh-product-card__title">
				<a href="<?php echo \esc_url( $affiliate_url ); ?>"
				   rel="<?php echo \esc_attr( $rel_attr ); ?>"
				   target="_blank"
				   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>">
					<?php echo \esc_html( $product->title ); ?>
				</a>
			</h4>
		<?php endif; ?>

		<?php if ( $has_price ) : ?>
			<div class="afh-product-card__price">
				<span class="<?php echo \esc_attr( 'afh-product-card__current-price' . ( $tier === 'stale' ? ' afh-product-card__current-price--stale' : '' ) ); ?>">
					<?php echo \esc_html( $price_display['price'] ); ?>
				</span>
				<?php if ( $has_discount && ! empty( $price_display['original_price'] ) ) : ?>
					<span class="afh-product-card__original-price"><?php echo \esc_html( $price_display['original_price'] ); ?></span>
				<?php endif; ?>
			</div>
		<?php else : ?>
			<div class="afh-product-card__price">
				<a href="<?php echo \esc_url( $affiliate_url ); ?>"
				   class="afh-product-card__price-na"
				   rel="<?php echo \esc_attr( $rel_attr ); ?>"
				   target="_blank"
				   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>">
					<?php \esc_html_e( 'Check Amazon', 'frumbik-affiliate-hub' ); ?>
				</a>
			</div>
		<?php endif; ?>

		<?php if ( $show_rating && $product->rating > 0 ) : ?>
			<div class="afh-product-card__rating"
			     role="img"
			     aria-label="<?php
			     /* translators: 1: star rating, 2: number of ratings */
			     printf( \esc_attr__( '%1$s out of 5 stars, %2$s ratings', 'frumbik-affiliate-hub' ), number_format( $product->rating, 1 ), number_format_i18n( $product->rating_count ) );
			     ?>">
				<span class="afh-product-card__stars" style="--rating: <?php echo \esc_attr( (string) $product->rating ); ?>"></span>
				<?php if ( $product->rating_count > 0 ) : ?>
					<span class="afh-product-card__rating-count">(<?php echo \esc_html( number_format_i18n( $product->rating_count ) ); ?>)</span>
				<?php endif; ?>
			</div>
		<?php elseif ( $show_rating && $is_stub ) : ?>
			<div class="afh-product-card__rating-na"><?php \esc_html_e( 'No data', 'frumbik-affiliate-hub' ); ?></div>
		<?php endif; ?>

		<?php if ( $show_prime && $product->is_prime ) : ?>
			<span class="afh-product-card__prime">
				<span class="afh-product-card__prime-icon" aria-hidden="true"></span>
				<?php \esc_html_e( 'Prime', 'frumbik-affiliate-hub' ); ?>
			</span>
		<?php endif; ?>
	</div>

	<div class="afh-product-card__cta">
		<a class="afh-product-card__button"
		   href="<?php echo \esc_url( $affiliate_url ); ?>"
		   rel="<?php echo \esc_attr( $rel_attr ); ?>"
		   target="_blank"
		   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>"
		   <?php if ( $cta_color !== '#FF9900' ) : ?>
		   style="background-color: <?php echo \esc_attr( $cta_color ); ?>"
		   <?php endif; ?>>
			<?php echo \esc_html( $cta_text ); ?>
		</a>
	</div>

</article>
