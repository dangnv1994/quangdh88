<?php
/**
 * Amazon Comparison Table Template
 *
 * Variables available:
 *   $products       — Product[] array of Product model instances
 *   $fields         — string[] array of field keys to display as rows
 *   $highlight_asin — ASIN to highlight (or empty)
 *   $options        — Render options (title, cta_text, cta_color, nofollow, show_disclaimer)
 *   $field_labels   — Associative array mapping field keys to human-readable labels
 *   $price_displays — Associative array ASIN => price_display array
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Rendering
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var \Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product[] $products */
/** @var string[] $fields */
/** @var string $highlight_asin */
/** @var array $options */
/** @var array $field_labels */
/** @var array $price_displays */

$title           = $options['title'] ?? '';
$cta_text        = $options['cta_text'] ?? \__( 'Check Price on Amazon', 'frumbik-affiliate-hub' );
$cta_color       = $options['cta_color'] ?? '#FF9900';
$nofollow        = $options['nofollow'] ?? true;
$show_disclaimer = $options['show_disclaimer'] ?? true;
$rel_attr        = $nofollow ? 'nofollow sponsored noopener' : 'sponsored noopener';
$product_count   = count( $products );
$first_marketplace = ! empty( $products ) ? reset( $products )->marketplace : 'US';
// C5 fix: Geo-targeted marketplace for affiliate URL rebuilding.
$geo_marketplace = $options['geo_marketplace'] ?? null;
?>
<div class="afh-comparison" data-layout="table" data-products="<?php echo \esc_attr( (string) $product_count ); ?>" data-afh-marketplace="<?php echo \esc_attr( $first_marketplace ); ?>" data-afh-block-type="comparison">

	<?php if ( ! empty( $title ) ) : ?>
		<h3 class="afh-comparison__title"><?php echo \esc_html( $title ); ?></h3>
	<?php endif; ?>

	<div class="afh-comparison__wrapper">
		<table class="afh-comparison__table" role="table">
			<caption class="screen-reader-text">
				<?php
				if ( ! empty( $title ) ) {
					echo \esc_html( $title );
				} else {
					\esc_html_e( 'Product comparison table', 'frumbik-affiliate-hub' );
				}
				?>
			</caption>
			<thead>
				<tr>
					<th class="afh-comparison__corner" scope="col">
						<span class="screen-reader-text"><?php \esc_html_e( 'Feature', 'frumbik-affiliate-hub' ); ?></span>
					</th>
					<?php foreach ( $products as $product ) :
						$is_highlighted = ( ! empty( $highlight_asin ) && $product->asin === $highlight_asin );
						$is_stub        = $product->is_stub();
						$header_classes = 'afh-comparison__product-header';
						if ( $is_highlighted ) {
							$header_classes .= ' afh-comparison__product-header--highlight';
						}
						$affiliate_url = \Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer::resolve_affiliate_url( $product, $geo_marketplace );
						// W1: Ensure accessible title even when product title is empty.
						$accessible_title = $product->title ?: $product->asin;
					?>
						<th class="<?php echo \esc_attr( $header_classes ); ?>" scope="col" data-asin="<?php echo \esc_attr( $product->asin ); ?>">
							<?php if ( $is_highlighted ) : ?>
								<span class="afh-comparison__badge"><?php \esc_html_e( 'Best Choice', 'frumbik-affiliate-hub' ); ?></span>
							<?php endif; ?>
							<?php if ( ! empty( $product->image_url ) ) : ?>
								<a href="<?php echo \esc_url( $affiliate_url ); ?>"
								   rel="<?php echo \esc_attr( $rel_attr ); ?>"
								   target="_blank"
								   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>"
								   aria-label="<?php echo \esc_attr( $accessible_title ); ?>">
									<img class="afh-comparison__product-image"
									     src="<?php echo \esc_url( $product->image_url ); ?>"
									     alt="<?php echo \esc_attr( $accessible_title ); ?>"
									     width="120"
									     height="120"
									     loading="lazy"
									     decoding="async" />
								</a>
							<?php else : ?>
								<div class="afh-comparison__image-placeholder" aria-hidden="true">
									<span class="afh-comparison__placeholder-icon"></span>
								</div>
							<?php endif; ?>
							<?php if ( $is_stub ) : ?>
								<span class="afh-comparison__product-name afh-comparison__product-name--stub"><?php
									echo \esc_html__( 'View Product on Amazon', 'frumbik-affiliate-hub' );
								?></span>
							<?php else : ?>
								<span class="afh-comparison__product-name"><?php echo \esc_html( $product->title ); ?></span>
							<?php endif; ?>
						</th>
					<?php endforeach; ?>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $fields as $field ) :
					$label = $field_labels[ $field ] ?? ucfirst( str_replace( '_', ' ', $field ) );
				?>
					<tr class="afh-comparison__row">
						<th scope="row" class="afh-comparison__label"><?php echo \esc_html( $label ); ?></th>
						<?php foreach ( $products as $product ) :
							$is_highlighted = ( ! empty( $highlight_asin ) && $product->asin === $highlight_asin );
							$cell_classes   = 'afh-comparison__cell';
							if ( $is_highlighted ) {
								$cell_classes .= ' afh-comparison__cell--highlight';
							}
							$price_display = $price_displays[ $product->asin ] ?? array(
								'price'          => null,
								'original_price' => null,
								'notice'         => null,
								'tier'           => 'manual',
							);
						?>
							<td class="<?php echo \esc_attr( $cell_classes ); ?>"
							    data-label="<?php echo \esc_attr( $label ); ?>">
								<?php
								$is_stub        = $product->is_stub();
								$affiliate_url  = \Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer::resolve_affiliate_url( $product, $geo_marketplace );
								switch ( $field ) :
									case 'price':
										$tier = $price_display['tier'] ?? 'manual';
										if ( ! empty( $price_display['price'] ) ) :
											?>
											<span class="<?php echo \esc_attr( 'afh-comparison__price' . ( $tier === 'stale' ? ' afh-comparison__price--stale' : '' ) ); ?>">
												<?php echo \esc_html( $price_display['price'] ); ?>
											</span>
											<?php if ( ! empty( $price_display['original_price'] ) ) : ?>
												<span class="afh-comparison__original-price"><?php echo \esc_html( $price_display['original_price'] ); ?></span>
											<?php endif; ?>
											<?php if ( ! empty( $price_display['notice'] ) ) : ?>
												<span class="afh-comparison__price-notice"><?php echo \esc_html( $price_display['notice'] ); ?></span>
											<?php endif; ?>
											<?php
										else :
											?>
											<a href="<?php echo \esc_url( $affiliate_url ); ?>"
											   class="afh-comparison__price-na"
											   rel="<?php echo \esc_attr( $rel_attr ); ?>"
											   target="_blank"
											   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>">
												<?php \esc_html_e( 'Check Amazon', 'frumbik-affiliate-hub' ); ?>
											</a>
											<?php
										endif;
										break;

									case 'rating':
										if ( $product->rating > 0 ) :
											?>
											<span class="afh-comparison__rating"
											      role="img"
											      aria-label="<?php
											      /* translators: 1: star rating, 2: number of ratings */
											      printf( \esc_attr__( '%1$s out of 5 stars, %2$s ratings', 'frumbik-affiliate-hub' ), number_format( $product->rating, 1 ), number_format_i18n( $product->rating_count ) );
											      ?>">
												<span class="afh-comparison__stars" style="--rating: <?php echo \esc_attr( (string) $product->rating ); ?>"></span>
												<?php if ( $product->rating_count > 0 ) : ?>
													<span class="afh-comparison__rating-count">(<?php echo \esc_html( number_format_i18n( $product->rating_count ) ); ?>)</span>
												<?php endif; ?>
											</span>
											<?php
										elseif ( $is_stub ) :
											echo '<span class="afh-comparison__rating-na">';
											\esc_html_e( 'No data', 'frumbik-affiliate-hub' );
											echo '</span>';
										else :
											echo '<span class="afh-comparison__cell-na">&mdash;</span>';
										endif;
										break;

									case 'prime':
										if ( $product->is_prime ) :
											?>
											<span class="afh-comparison__prime">
												<span class="afh-comparison__prime-icon" aria-hidden="true"></span>
												<?php \esc_html_e( 'Prime', 'frumbik-affiliate-hub' ); ?>
											</span>
											<?php
										else :
											echo '<span class="afh-comparison__cell-na">&mdash;</span>';
										endif;
										break;

									case 'brand':
										echo \esc_html( $product->brand ?: '—' );
										break;

									case 'availability':
										echo \esc_html( $product->availability ?: '—' );
										break;

									case 'description':
									case 'features':
										if ( ! empty( $product->description ) ) :
											echo '<span class="afh-comparison__features">' . \esc_html( $product->description ) . '</span>';
										else :
											echo '<span class="afh-comparison__cell-na">&mdash;</span>';
										endif;
										break;

									case 'category':
										echo \esc_html( $product->category ?: '—' );
										break;

									default:
										// Allow custom field access via property name.
										$value = \property_exists( $product, $field ) ? $product->{$field} : '';
										echo \esc_html( ( (string) $value !== '' ? (string) $value : '—' ) );
										break;
								endswitch;
								?>
							</td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>

				<?php // --- CTA Row (always last) --- ?>
				<tr class="afh-comparison__row afh-comparison__row--cta">
					<th scope="row" class="afh-comparison__label">
						<span class="screen-reader-text"><?php \esc_html_e( 'Action', 'frumbik-affiliate-hub' ); ?></span>
					</th>
					<?php foreach ( $products as $product ) :
						$is_highlighted = ( ! empty( $highlight_asin ) && $product->asin === $highlight_asin );
						$cell_classes   = 'afh-comparison__cell';
						if ( $is_highlighted ) {
							$cell_classes .= ' afh-comparison__cell--highlight';
						}
						$affiliate_url = \Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer::resolve_affiliate_url( $product, $geo_marketplace );
					?>
						<td class="<?php echo \esc_attr( $cell_classes ); ?>">
							<a class="afh-comparison__cta"
							   href="<?php echo \esc_url( $affiliate_url ); ?>"
							   rel="<?php echo \esc_attr( $rel_attr ); ?>"
							   target="_blank"
							   data-afh-amazon-track="<?php echo \esc_attr( $product->asin ); ?>"
							   <?php if ( $cta_color !== '#FF9900' ) : ?>
							   style="background-color: <?php echo \esc_attr( $cta_color ); ?>"
							   <?php endif; ?>>
								<?php echo \esc_html( $cta_text ); ?>
							</a>
						</td>
					<?php endforeach; ?>
				</tr>
			</tbody>
		</table>
	</div>

	<?php if ( $show_disclaimer ) : ?>
		<div class="afh-comparison__disclosure">
			<?php echo \esc_html__( 'As an Amazon Associate we earn from qualifying purchases. Prices and availability are subject to change.', 'frumbik-affiliate-hub' ); ?>
		</div>
	<?php endif; ?>

</div>
