<?php
/**
 * Amazon Comparison Cards Template
 *
 * A card-based layout alternative to the comparison table.
 * Reuses the product-card.php template for each product.
 *
 * Variables available:
 *   $products        — Product[] array of Product model instances
 *   $fields          — string[] array of field keys (unused in cards, kept for API compat)
 *   $highlight_asin  — ASIN to highlight (or empty)
 *   $options         — Render options (title, cta_text, cta_color, nofollow, show_disclaimer)
 *   $field_labels    — Associative array mapping field keys to human-readable labels
 *   $price_displays  — Associative array ASIN => price_display array
 *   $this_renderer   — ProductRenderer instance (for locate_template)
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
/** @var \Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer $this_renderer */

$title           = $options['title'] ?? '';
$cta_text        = $options['cta_text'] ?? \__( 'Check Price on Amazon', 'frumbik-affiliate-hub' );
$cta_color       = $options['cta_color'] ?? '#FF9900';
$nofollow        = $options['nofollow'] ?? true;
$show_rating     = $options['show_rating'] ?? true;
$show_prime      = $options['show_prime'] ?? true;
$show_disclaimer = $options['show_disclaimer'] ?? true;
$product_count   = count( $products );
$first_marketplace = ! empty( $products ) ? reset( $products )->marketplace : 'US';
?>
<div class="afh-comparison afh-comparison--cards"
     data-layout="cards"
     data-products="<?php echo \esc_attr( (string) $product_count ); ?>"
     data-afh-marketplace="<?php echo \esc_attr( $first_marketplace ); ?>"
     data-afh-block-type="comparison">

	<?php if ( ! empty( $title ) ) : ?>
		<h3 class="afh-comparison__title"><?php echo \esc_html( $title ); ?></h3>
	<?php endif; ?>

	<div class="afh-comparison-cards__grid"
	     role="list"
	     aria-label="<?php echo \esc_attr( ! empty( $title ) ? $title : \__( 'Product comparison', 'frumbik-affiliate-hub' ) ); ?>">
		<?php foreach ( $products as $product ) :
			$is_highlighted = ( ! empty( $highlight_asin ) && $product->asin === $highlight_asin );

			$item_classes = 'afh-comparison-cards__item';
			if ( $is_highlighted ) {
				$item_classes .= ' afh-comparison-cards__item--highlight';
			}

			// Prepare product-card template variables.
			$price_display = $price_displays[ $product->asin ] ?? array(
				'price'          => null,
				'original_price' => null,
				'notice'         => null,
				'tier'           => 'manual',
			);
		?>
			<div class="<?php echo \esc_attr( $item_classes ); ?>" role="listitem">
				<?php if ( $is_highlighted ) : ?>
					<span class="afh-comparison-cards__badge">
						<?php \esc_html_e( 'Best Choice', 'frumbik-affiliate-hub' ); ?>
					</span>
				<?php endif; ?>
				<?php
				// Include the shared product-card template.
				$card_template = $this_renderer->locate_template( 'product-card' );
				include $card_template;
				?>
			</div>
		<?php endforeach; ?>
	</div>

	<?php if ( $show_disclaimer ) : ?>
		<div class="afh-comparison__disclosure">
			<?php echo \esc_html__( 'As an Amazon Associate we earn from qualifying purchases. Prices and availability are subject to change.', 'frumbik-affiliate-hub' ); ?>
		</div>
	<?php endif; ?>

</div>
