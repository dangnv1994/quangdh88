<?php
/**
 * Price history chart template (2.5.0)
 *
 * Override by copying to: {theme}/affiliate-hub/amazon/price-history.php
 *
 * Available variables:
 *
 * @var \Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product $product       Product model (may be an unenriched stub).
 * @var array                                                       $history       Price rows ['price' => float, 'currency' => string, 'recorded_at' => string(UTC)], oldest first.
 * @var array                                                       $price_display ['price' => ?string, 'original_price' => ?string, 'notice' => ?string, 'tier' => string].
 * @var array                                                       $options       Display options ('title' override).
 *
 * @package AffiliateHub
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance\PriceFreshnessGuard;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Rendering\ProductRenderer;

// A stub carries title === asin, so both ternary branches would be the ASIN;
// prefer an explicit title attribute, then a real product title.
$afh_title = '';
if ( ! empty( $options['title'] ) ) {
	$afh_title = $options['title'];
} elseif ( '' !== $product->title && $product->title !== $product->asin ) {
	$afh_title = $product->title;
}

$afh_affiliate_url = ProductRenderer::resolve_affiliate_url( $product, $options['geo_marketplace'] ?? null );

// Honour the global nofollow setting like every other Amazon template.
$afh_rel = ( '1' === get_option( \Frumbik\AffiliateHub\Core\Constants::OPTION_AMAZON_NOFOLLOW, '1' ) )
	? 'nofollow sponsored noopener'
	: 'sponsored noopener';

// Rows with a non-positive price are availability artefacts (an out-of-stock
// refresh records 0.00), not real prices — charting them would draw the line
// to zero and claim the product was free.
$history = array_values( array_filter(
	$history,
	static function ( $afh_row ) {
		return isset( $afh_row['price'] ) && (float) $afh_row['price'] > 0;
	}
) );

// --- Build the SVG step chart ------------------------------------------------
$afh_svg = '';
if ( count( $history ) >= 2 ) {
	$afh_w      = 600;
	$afh_h      = 180;
	$afh_pad    = 14;
	// Left gutter reserved for the price labels so they never sit on top of
	// the plotted line (the first data point lands in that corner whenever
	// the series starts at its maximum).
	$afh_gutter = 62;

	$afh_prices = array_column( $history, 'price' );
	$afh_min    = min( $afh_prices );
	$afh_max    = max( $afh_prices );
	$afh_span   = ( $afh_max - $afh_min ) > 0 ? ( $afh_max - $afh_min ) : $afh_max * 0.1;
	$afh_span   = $afh_span > 0 ? $afh_span : 1;

	// Only extend the line to "today" while the current price is one we are
	// allowed to show. When the freshness guard has expired it, drawing the
	// plateau would assert a price we simultaneously refuse to display.
	$afh_price_is_current = ! empty( $price_display['price'] );
	$afh_last_ts          = strtotime( end( $history )['recorded_at'] );
	$afh_t0               = strtotime( $history[0]['recorded_at'] );
	$afh_tn               = $afh_price_is_current
		? max( time(), $afh_last_ts, $afh_t0 + 1 )
		: max( $afh_last_ts, $afh_t0 + 1 );

	$afh_x = static function ( $ts ) use ( $afh_t0, $afh_tn, $afh_w, $afh_pad, $afh_gutter ) {
		return round( $afh_gutter + ( $ts - $afh_t0 ) / ( $afh_tn - $afh_t0 ) * ( $afh_w - $afh_gutter - $afh_pad ), 1 );
	};
	$afh_y = static function ( $price ) use ( $afh_min, $afh_span, $afh_h, $afh_pad ) {
		return round( $afh_h - $afh_pad - ( $price - $afh_min ) / $afh_span * ( $afh_h - 2 * $afh_pad ), 1 );
	};

	$afh_path = '';
	$afh_dots = '';
	$afh_prev_y = null;
	foreach ( $history as $afh_row ) {
		$afh_px = $afh_x( strtotime( $afh_row['recorded_at'] ) );
		$afh_py = $afh_y( $afh_row['price'] );
		if ( null === $afh_prev_y ) {
			$afh_path = 'M' . $afh_px . ' ' . $afh_py;
		} else {
			// Step: price holds until the next recorded change.
			$afh_path .= ' H' . $afh_px . ' V' . $afh_py;
		}
		$afh_dots  .= '<circle cx="' . $afh_px . '" cy="' . $afh_py . '" r="3" />';
		$afh_prev_y = $afh_py;
	}
	// The last known price holds until the right edge (today, or the last
	// recorded change when the current price is stale — see above).
	$afh_path .= ' H' . ( $afh_w - $afh_pad );

	$afh_currency  = $history[0]['currency'];
	$afh_min_label = PriceFreshnessGuard::format_price( $afh_min, $afh_currency );
	$afh_max_label = PriceFreshnessGuard::format_price( $afh_max, $afh_currency );

	$afh_svg = '<svg class="afh-price-history__chart" viewBox="0 0 ' . $afh_w . ' ' . $afh_h . '" role="img" aria-label="'
		. esc_attr(
			sprintf(
				/* translators: 1: lowest price, 2: highest price */
				__( 'Price history chart, range %1$s to %2$s', 'frumbik-affiliate-hub' ),
				$afh_min_label,
				$afh_max_label
			)
		) . '">'
		. '<path class="afh-price-history__line" d="' . esc_attr( $afh_path ) . '" />'
		. '<g class="afh-price-history__dots">' . $afh_dots . '</g>'
		. '<text class="afh-price-history__label" x="4" y="' . ( $afh_pad + 4 ) . '">' . esc_html( $afh_max_label ) . '</text>'
		. '<text class="afh-price-history__label" x="4" y="' . ( $afh_h - $afh_pad + 4 ) . '">' . esc_html( $afh_min_label ) . '</text>'
		. '</svg>';
}
?>
<div class="afh-price-history" data-afh-asin="<?php echo esc_attr( $product->asin ); ?>" data-afh-marketplace="<?php echo esc_attr( $product->marketplace ); ?>" data-afh-block-type="price-history">
	<h4 class="afh-price-history__title">
		<?php
		if ( '' !== $afh_title ) {
			printf(
				/* translators: %s: product title */
				esc_html__( 'Price history: %s', 'frumbik-affiliate-hub' ),
				esc_html( $afh_title )
			);
		} else {
			esc_html_e( 'Price history', 'frumbik-affiliate-hub' );
		}
		?>
	</h4>

	<?php if ( '' !== $afh_svg ) : ?>
		<?php
		// Safe: SVG built above exclusively from esc_attr/esc_html-escaped
		// values and numeric coordinates.
		echo $afh_svg; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		?>
		<p class="afh-price-history__range">
			<?php
			// recorded_at is stored in UTC (gmdate at write time) — convert to
			// site time, otherwise every date here is off by the site offset.
			printf(
				/* translators: 1: first date, 2: last date */
				esc_html__( 'Recorded price changes from %1$s to %2$s (last 90 days).', 'frumbik-affiliate-hub' ),
				esc_html( get_date_from_gmt( $history[0]['recorded_at'], get_option( 'date_format' ) ) ),
				esc_html( get_date_from_gmt( end( $history )['recorded_at'], get_option( 'date_format' ) ) )
			);
			?>
		</p>
	<?php else : ?>
		<p class="afh-price-history__empty">
			<?php esc_html_e( 'No price changes recorded yet — the chart will appear once the price moves.', 'frumbik-affiliate-hub' ); ?>
		</p>
	<?php endif; ?>

	<?php if ( ! empty( $price_display['price'] ) ) : ?>
		<p class="afh-price-history__current">
			<?php esc_html_e( 'Current price:', 'frumbik-affiliate-hub' ); ?>
			<strong><?php echo esc_html( $price_display['price'] ); ?></strong>
			<?php if ( ! empty( $product->last_api_fetch ) ) : ?>
				<span class="afh-price-history__checked">
					<?php
					printf(
						/* translators: %s: date and time of the last price check */
						esc_html__( '(checked %s)', 'frumbik-affiliate-hub' ),
						esc_html( get_date_from_gmt( $product->last_api_fetch, get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) )
					);
					?>
				</span>
			<?php endif; ?>
		</p>
	<?php elseif ( ! empty( $price_display['notice'] ) ) : ?>
		<p class="afh-price-history__notice"><?php echo esc_html( $price_display['notice'] ); ?></p>
	<?php endif; ?>

	<p class="afh-price-history__disclaimer">
		<?php esc_html_e( 'Product prices and availability are accurate as of the date/time indicated and are subject to change. Any price and availability information displayed on Amazon at the time of purchase will apply.', 'frumbik-affiliate-hub' ); ?>
	</p>

	<?php if ( '' !== $afh_affiliate_url ) : ?>
		<p class="afh-price-history__cta">
			<a href="<?php echo esc_url( $afh_affiliate_url ); ?>" rel="<?php echo esc_attr( $afh_rel ); ?>" target="_blank" data-afh-amazon-track="<?php echo esc_attr( $product->asin ); ?>">
				<?php esc_html_e( 'Check current price on Amazon', 'frumbik-affiliate-hub' ); ?>
			</a>
		</p>
	<?php endif; ?>
</div>
