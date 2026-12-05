<?php
/**
 * Amazon Bestseller List Template
 *
 * Variables available:
 *   $products       — Product[] array of Product model instances
 *   $options        — Render options (layout, columns, show_rank, title, cta_text, cta_color, nofollow, show_disclaimer)
 *   $price_displays — Associative array ASIN => price_display array
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Rendering
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** @var \Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product[] $products */
/** @var array $options */
/** @var array $price_displays */

$title           = $options['title'] ?? '';
$layout          = $options['layout'] ?? 'grid';
$columns         = max( 1, min( 6, (int) ( $options['columns'] ?? 3 ) ) );
$show_rank       = $options['show_rank'] ?? true;
$show_disclaimer = $options['show_disclaimer'] ?? true;

$is_grid       = ( 'grid' === $layout );
$list_classes  = 'afh-bestsellers';
$inner_classes = $is_grid
	? 'afh-bestsellers__grid afh-bestsellers__grid--cols-' . $columns
	: 'afh-bestsellers__list';
$first_marketplace = ! empty( $products ) ? reset( $products )->marketplace : 'US';
?>
<div class="<?php echo \esc_attr( $list_classes ); ?>" data-layout="<?php echo \esc_attr( $layout ); ?>" data-afh-marketplace="<?php echo \esc_attr( $first_marketplace ); ?>" data-afh-block-type="bestseller">

	<?php if ( ! empty( $title ) ) : ?>
		<h3 class="afh-bestsellers__title"><?php echo \esc_html( $title ); ?></h3>
	<?php endif; ?>

	<div class="<?php echo \esc_attr( $inner_classes ); ?>"
	     role="list"
	     aria-label="<?php echo \esc_attr( ! empty( $title ) ? $title : \__( 'Bestseller products', 'frumbik-affiliate-hub' ) ); ?>">
		<?php
		$rank = 0;
		foreach ( $products as $product ) :
			$rank++;
			$price_display = $price_displays[ $product->asin ] ?? array(
				'price'          => null,
				'original_price' => null,
				'notice'         => null,
				'tier'           => 'manual',
			);
		?>
			<div class="afh-bestsellers__item" role="listitem">
				<?php if ( $show_rank ) : ?>
					<span class="afh-bestsellers__rank" aria-label="<?php
						/* translators: %d: rank number */
						printf( \esc_attr__( 'Rank #%d', 'frumbik-affiliate-hub' ), $rank );
					?>">
						<?php echo \esc_html( '#' . $rank ); ?>
					</span>
				<?php endif; ?>
				<?php
				// Include product card template.
				$card_template = $this_renderer->locate_template( 'product-card' );
				include $card_template;
				?>
			</div>
		<?php endforeach; ?>
	</div>

	<?php if ( $show_disclaimer ) : ?>
		<div class="afh-bestsellers__disclosure">
			<?php echo \esc_html__( 'As an Amazon Associate we earn from qualifying purchases. Prices and availability are subject to change.', 'frumbik-affiliate-hub' ); ?>
		</div>
	<?php endif; ?>

</div>
