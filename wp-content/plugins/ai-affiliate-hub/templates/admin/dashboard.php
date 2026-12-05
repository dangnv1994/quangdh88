<?php
/**
 * Affiliate tracking dashboard.
 *
 * @package AiAffiliateHub
 */

defined( 'ABSPATH' ) || exit;

$aah_render_report_table = static function ( $table ) {
	?>
	<section class="aah-report">
		<h2><?php echo esc_html( $table['title'] ); ?></h2>
		<?php if ( empty( $table['rows'] ) ) : ?>
			<p><?php esc_html_e( 'No report data for this period.', 'ai-affiliate-hub' ); ?></p>
		<?php else : ?>
			<table class="widefat striped">
				<thead>
					<tr>
						<?php foreach ( $table['headers'] as $header ) : ?>
							<th scope="col"><?php echo esc_html( $header ); ?></th>
						<?php endforeach; ?>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( $table['rows'] as $row ) : ?>
						<tr>
							<?php foreach ( $row as $cell ) : ?>
								<td><?php echo esc_html( $cell ); ?></td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</section>
	<?php
};
?>
<div class="wrap aah-dashboard">
	<h1><?php esc_html_e( 'AI Affiliate Hub', 'ai-affiliate-hub' ); ?></h1>
	<p><?php esc_html_e( 'Clicks are recorded when a published affiliate link redirects. A click is not a conversion; conversion and commission figures come only from imported affiliate-network reports.', 'ai-affiliate-hub' ); ?></p>

	<?php if ( is_array( $import_result ) ) : ?>
		<div class="notice <?php echo ! empty( $import_result['success'] ) ? 'notice-success' : 'notice-error'; ?> is-dismissible">
			<p><?php echo esc_html( $import_result['message'] ); ?></p>
		</div>
	<?php endif; ?>

	<form method="get" class="aah-date-filter">
		<input type="hidden" name="page" value="ai-affiliate-hub">
		<label>
			<?php esc_html_e( 'From', 'ai-affiliate-hub' ); ?>
			<input type="date" name="aah_start" value="<?php echo esc_attr( $range['start'] ); ?>">
		</label>
		<label>
			<?php esc_html_e( 'To', 'ai-affiliate-hub' ); ?>
			<input type="date" name="aah_end" value="<?php echo esc_attr( $range['end'] ); ?>">
		</label>
		<button class="button button-primary"><?php esc_html_e( 'Apply', 'ai-affiliate-hub' ); ?></button>
	</form>

	<div class="aah-metrics">
		<div class="aah-metric">
			<span><?php esc_html_e( 'Total clicks', 'ai-affiliate-hub' ); ?></span>
			<strong><?php echo esc_html( number_format_i18n( $summary['clicks'] ) ); ?></strong>
		</div>
		<div class="aah-metric">
			<span><?php esc_html_e( 'Confirmed conversions', 'ai-affiliate-hub' ); ?></span>
			<strong><?php echo esc_html( number_format_i18n( $summary['conversions'] ) ); ?></strong>
		</div>
		<div class="aah-metric">
			<span><?php esc_html_e( 'Conversion rate', 'ai-affiliate-hub' ); ?></span>
			<strong>
				<?php
				echo null === $summary['conversion_rate']
					? '&mdash;'
					: esc_html( number_format_i18n( $summary['conversion_rate'], 2 ) . '%' );
				?>
			</strong>
			<small><?php esc_html_e( 'Confirmed conversions / clicks', 'ai-affiliate-hub' ); ?></small>
		</div>
		<div class="aah-metric">
			<span><?php esc_html_e( 'CTA click rate', 'ai-affiliate-hub' ); ?></span>
			<strong>
				<?php
				echo null === $summary['click_rate']
					? '&mdash;'
					: esc_html( number_format_i18n( $summary['click_rate'], 2 ) . '%' );
				?>
			</strong>
			<small>
				<?php
				printf(
					/* translators: 1: clicks attributed to a source article, 2: singular page views */
					esc_html__( '%1$s attributed clicks / %2$s page views', 'ai-affiliate-hub' ),
					esc_html( number_format_i18n( $summary['attributed_clicks'] ) ),
					esc_html( number_format_i18n( $summary['page_views'] ) )
				);
				?>
			</small>
		</div>
		<div class="aah-metric">
			<span><?php esc_html_e( 'Commission', 'ai-affiliate-hub' ); ?></span>
			<strong>
				<?php if ( empty( $summary['currency_totals'] ) ) : ?>
					<?php esc_html_e( 'No imported reports', 'ai-affiliate-hub' ); ?>
				<?php else : ?>
					<?php foreach ( $summary['currency_totals'] as $index => $total ) : ?>
						<?php if ( $index > 0 ) : ?><br><?php endif; ?>
						<?php echo esc_html( number_format_i18n( (float) $total['commission'], 2 ) . ' ' . $total['currency'] ); ?>
					<?php endforeach; ?>
				<?php endif; ?>
			</strong>
		</div>
	</div>

	<p class="description">
		<?php esc_html_e( 'Click rate is article-attributed CTA redirects divided by all tracked singular-page loads; visits are not deduplicated. Currency totals are kept separate.', 'ai-affiliate-hub' ); ?>
	</p>

	<div class="aah-report-grid">
		<?php foreach ( $report_tables as $aah_table ) : ?>
			<?php $aah_render_report_table( $aah_table ); ?>
		<?php endforeach; ?>
	</div>

	<section class="aah-import">
		<h2><?php esc_html_e( 'Import confirmed conversions', 'ai-affiliate-hub' ); ?></h2>
		<p><?php esc_html_e( 'Import a conversion report exported from your affiliate network. This does not call an API. A repeated network and order_id updates the existing report row.', 'ai-affiliate-hub' ); ?></p>
		<p><code>network,order_id,amount,commission,currency,click_id,country,converted_at</code></p>
		<p><?php esc_html_e( 'Required columns: network, order_id, amount, commission, currency. Optional: click_id, country (ISO 3166-1 alpha-2), converted_at (YYYY-MM-DD HH:MM:SS in the WordPress site timezone). Maximum 5,000 rows and 2 MB per file.', 'ai-affiliate-hub' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="aah_import_conversions">
			<?php wp_nonce_field( 'aah_import_conversions', 'aah_import_nonce' ); ?>
			<label for="aah_conversions_csv"><?php esc_html_e( 'Affiliate report CSV', 'ai-affiliate-hub' ); ?></label>
			<input type="file" id="aah_conversions_csv" name="aah_conversions_csv" accept=".csv,text/csv" required>
			<button class="button button-primary"><?php esc_html_e( 'Validate and import', 'ai-affiliate-hub' ); ?></button>
		</form>
	</section>

	<p class="description"><?php esc_html_e( 'Top converting articles are attributed only when an imported conversion includes a click_id matching a recorded internal click ID. No conversion is inferred from a redirect.', 'ai-affiliate-hub' ); ?></p>
</div>
