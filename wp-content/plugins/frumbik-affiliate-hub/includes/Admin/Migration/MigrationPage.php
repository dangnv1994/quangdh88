<?php
/**
 * Migration Wizard Admin Page
 *
 * 4-step wizard for importing affiliate links from competing plugins:
 * Step 1 — Detect installed sources, Step 2 — Configure import options,
 * Step 3 — Preview dry-run results, Step 4 — Batch import with progress.
 *
 * @package    AffiliateHub
 * @subpackage Admin\Migration
 * @since      2.1.0
 */

namespace Frumbik\AffiliateHub\Admin\Migration;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Admin\Migration\Adapters\AdapterInterface;
use Frumbik\AffiliateHub\Core\Constants;

/**
 * Migration wizard page.
 *
 * @since 2.1.0
 */
class MigrationPage {

	/**
	 * Page slug.
	 *
	 * @var string
	 */
	const PAGE_SLUG = 'frumbik-migration';

	/**
	 * Nonce action for all AJAX calls.
	 *
	 * @var string
	 */
	const NONCE_ACTION = 'frumbik_migration_wizard';

	/**
	 * Number of links per import batch.
	 *
	 * @var int
	 */
	const BATCH_SIZE = 50;

	/**
	 * Maximum links to show in the preview table.
	 *
	 * @var int
	 */
	const PREVIEW_LIMIT = 20;

	/**
	 * Option key for storing migration log (for rollback).
	 *
	 * @var string
	 */
	const OPTION_MIGRATION_LOG = 'frumbik_migration_log';

	/**
	 * Admin page hook suffix.
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Registered adapter instances.
	 *
	 * @var AdapterInterface[]
	 */
	private array $adapters = [];

	/**
	 * Register hooks for admin menu, AJAX handlers, and asset enqueueing.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function register(): void {
		\add_action( 'admin_menu', array( $this, 'add_menu_page' ), 15 );
		\add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		// AJAX handlers.
		\add_action( 'wp_ajax_frumbik_migration_preview', array( $this, 'ajax_preview' ) );
		\add_action( 'wp_ajax_frumbik_migration_import_batch', array( $this, 'ajax_import_batch' ) );
		\add_action( 'wp_ajax_frumbik_migration_rollback', array( $this, 'ajax_rollback' ) );
		\add_action( 'wp_ajax_frumbik_migration_csv_upload', array( $this, 'ajax_csv_upload' ) );
	}

	/**
	 * Add an adapter instance.
	 *
	 * @since 2.1.0
	 *
	 * @param AdapterInterface $adapter Adapter to register.
	 * @return void
	 */
	public function add_adapter( AdapterInterface $adapter ): void {
		$this->adapters[] = $adapter;
	}

	/**
	 * Register the submenu page under Affiliate Hub.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function add_menu_page(): void {
		$this->hook_suffix = \add_submenu_page(
			'frumbik-affiliate-hub',
			\__( 'Migration Tool', 'frumbik-affiliate-hub' ),
			\__( 'Migration Tool', 'frumbik-affiliate-hub' ),
			'manage_options',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the wizard page, dispatching to the active step.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function render_page(): void {
		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to view this page.', 'frumbik-affiliate-hub' ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only step navigation.
		$step = isset( $_GET['step'] ) ? \absint( $_GET['step'] ) : 1;
		$step = max( 1, min( 4, $step ) );

		echo '<div class="wrap frumbik-migration-wrap">';
		echo '<h1>' . \esc_html__( 'Migration Tool', 'frumbik-affiliate-hub' ) . '</h1>';

		$this->render_step_indicator( $step );

		switch ( $step ) {
			case 1:
				$this->render_step_1_detect();
				break;
			case 2:
				$this->render_step_2_configure();
				break;
			case 3:
				$this->render_step_3_preview();
				break;
			case 4:
				$this->render_step_4_import();
				break;
		}

		echo '</div>';
	}

	/**
	 * Render the step progress indicator (1-2-3-4).
	 *
	 * @since 2.1.0
	 *
	 * @param int $current_step Current active step (1-4).
	 * @return void
	 */
	private function render_step_indicator( int $current_step ): void {
		$steps = array(
			1 => \__( 'Detect', 'frumbik-affiliate-hub' ),
			2 => \__( 'Configure', 'frumbik-affiliate-hub' ),
			3 => \__( 'Preview', 'frumbik-affiliate-hub' ),
			4 => \__( 'Import', 'frumbik-affiliate-hub' ),
		);

		echo '<ol class="frumbik-migration-steps" aria-label="' . \esc_attr__( 'Migration progress', 'frumbik-affiliate-hub' ) . '">';
		foreach ( $steps as $num => $label ) {
			$class = 'frumbik-migration-step';
			$aria  = '';
			if ( $num === $current_step ) {
				$class .= ' active';
				$aria = ' aria-current="step"';
			} elseif ( $num < $current_step ) {
				$class .= ' completed';
			}
			echo '<li class="' . \esc_attr( $class ) . '"' . $aria . '>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $aria is hardcoded safe string.
			echo '<span class="frumbik-migration-step-number">' . \esc_html( (string) $num ) . '</span>';
			echo '<span class="frumbik-migration-step-label">' . \esc_html( $label ) . '</span>';
			echo '</li>';
		}
		echo '</ol>';
	}

	/**
	 * Step 1: Auto-detect installed competitor plugins.
	 *
	 * Shows a card for each detected adapter with link/category/click counts.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	private function render_step_1_detect(): void {
		// Separate database adapters (auto-detected) from file-based adapters (always available).
		$detected     = array();
		$file_adapter = null;

		foreach ( $this->get_detected_adapters() as $adapter ) {
			if ( 'csv-file' === $adapter->get_source_id() ) {
				$file_adapter = $adapter;
			} else {
				$detected[] = $adapter;
			}
		}

		echo '<div class="frumbik-migration-step-content">';
		echo '<h2>' . \esc_html__( 'Step 1: Select Import Source', 'frumbik-affiliate-hub' ) . '</h2>';
		echo '<p>' . \esc_html__( 'We scan your database for data from popular affiliate link plugins, or you can import from a CSV file.', 'frumbik-affiliate-hub' ) . '</p>';

		echo '<form method="get" action="' . \esc_url( \admin_url( 'admin.php' ) ) . '">';
		echo '<input type="hidden" name="page" value="' . \esc_attr( self::PAGE_SLUG ) . '" />';
		echo '<input type="hidden" name="step" value="2" />';

		$has_any = ! empty( $detected ) || null !== $file_adapter;

		if ( ! $has_any ) {
			echo '<div class="frumbik-migration-empty-state">';
			echo '<span class="dashicons dashicons-info-outline"></span>';
			echo '<p>' . \esc_html__( 'No compatible plugins found and no CSV adapter registered.', 'frumbik-affiliate-hub' ) . '</p>';
			echo '</div>';
			echo '</form>';
			echo '</div>';
			return;
		}

		echo '<div class="frumbik-migration-cards">';
		$first = true;

		// Render database-based adapter cards.
		foreach ( $detected as $adapter ) {
			$summary = $adapter->get_summary();
			$slug    = $adapter->get_source_id();
			$name    = $adapter->get_source_name();
			$status  = $this->get_plugin_status( $slug );

			echo '<label class="frumbik-migration-card">';
			echo '<input type="radio" name="source" value="' . \esc_attr( $slug ) . '"' . ( $first ? ' checked' : '' ) . ' />';
			echo '<div class="frumbik-migration-card-inner">';
			echo '<h3>' . \esc_html( $name ) . '</h3>';
			echo '<span class="frumbik-migration-badge frumbik-migration-badge--' . \esc_attr( $status['class'] ) . '">'
				. \esc_html( $status['label'] ) . '</span>';

			echo '<ul class="frumbik-migration-card-stats">';
			echo '<li><strong>' . \esc_html( \number_format_i18n( $summary['links'] ) ) . '</strong> '
				. \esc_html__( 'Links', 'frumbik-affiliate-hub' ) . '</li>';
			echo '<li><strong>' . \esc_html( \number_format_i18n( $summary['categories'] ) ) . '</strong> '
				. \esc_html__( 'Categories', 'frumbik-affiliate-hub' ) . '</li>';
			echo '<li><strong>' . \esc_html( \number_format_i18n( $summary['clicks'] ) ) . '</strong> '
				. \esc_html__( 'Clicks', 'frumbik-affiliate-hub' ) . '</li>';
			echo '</ul>';

			echo '</div>';
			echo '</label>';

			$first = false;
		}

		// Render CSV file card (always available).
		if ( null !== $file_adapter ) {
			$csv_has_file = ( $file_adapter instanceof \Frumbik\AffiliateHub\Admin\Migration\Adapters\CsvFileAdapter )
				&& $file_adapter->has_file();

			echo '<label class="frumbik-migration-card">';
			echo '<input type="radio" name="source" value="csv-file"' . ( $first ? ' checked' : '' ) . ' />';
			echo '<div class="frumbik-migration-card-inner">';
			echo '<h3><span class="dashicons dashicons-media-spreadsheet"></span> '
				. \esc_html__( 'CSV File', 'frumbik-affiliate-hub' ) . '</h3>';

			if ( $csv_has_file ) {
				$csv_summary = $file_adapter->get_summary();
				echo '<span class="frumbik-migration-badge frumbik-migration-badge--active">'
					. \esc_html__( 'File Ready', 'frumbik-affiliate-hub' ) . '</span>';
				echo '<ul class="frumbik-migration-card-stats">';
				echo '<li><strong>' . \esc_html( \number_format_i18n( $csv_summary['links'] ) ) . '</strong> '
					. \esc_html__( 'Links', 'frumbik-affiliate-hub' ) . '</li>';
				echo '<li><strong>' . \esc_html( \number_format_i18n( $csv_summary['categories'] ) ) . '</strong> '
					. \esc_html__( 'Categories', 'frumbik-affiliate-hub' ) . '</li>';
				echo '</ul>';
			} else {
				echo '<p class="description">'
					. \esc_html__( 'Import links from a CSV file exported from any affiliate plugin or spreadsheet.', 'frumbik-affiliate-hub' )
					. '</p>';
			}

			echo '</div>';
			echo '</label>';
		}

		echo '</div>'; // .frumbik-migration-cards

		echo '<p class="submit">';
		echo '<button type="submit" class="button button-primary">'
			. \esc_html__( 'Next', 'frumbik-affiliate-hub' ) . ' &rarr;</button>';
		echo '</p>';
		echo '</form>';
		echo '</div>';
	}

	/**
	 * Step 2: Configure what to import and conflict resolution.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	private function render_step_2_configure(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only step parameter.
		$source = isset( $_GET['source'] ) ? \sanitize_key( $_GET['source'] ) : '';
		$adapter = $this->find_adapter( $source );

		if ( null === $adapter ) {
			echo '<div class="notice notice-error"><p>'
				. \esc_html__( 'Invalid source selected. Please go back and select a plugin.', 'frumbik-affiliate-hub' )
				. '</p></div>';
			return;
		}

		$summary = $adapter->get_summary();
		$step3_url = \admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&step=3' );

		echo '<div class="frumbik-migration-step-content">';
		echo '<h2>' . \esc_html__( 'Step 2: Configure Migration', 'frumbik-affiliate-hub' ) . '</h2>';
		echo '<p>' . \esc_html(
			sprintf(
				/* translators: %s: source plugin name */
				\__( 'Choose what to import from %s and how to handle conflicts.', 'frumbik-affiliate-hub' ),
				$adapter->get_source_name()
			)
		) . '</p>';

		echo '<form method="post" id="frumbik-migration-configure-form">';
		\wp_nonce_field( self::NONCE_ACTION, 'frumbik_migration_nonce' );
		echo '<input type="hidden" name="source" value="' . \esc_attr( $source ) . '" />';

		// --- CSV file upload section (only for csv-file source) ---
		if ( 'csv-file' === $source ) {
			$csv_adapter = $adapter instanceof \Frumbik\AffiliateHub\Admin\Migration\Adapters\CsvFileAdapter ? $adapter : null;
			$has_file    = null !== $csv_adapter && $csv_adapter->has_file();

			echo '<div class="frumbik-migration-section" id="frumbik-csv-upload-section">';
			echo '<h3>' . \esc_html__( 'Upload CSV File', 'frumbik-affiliate-hub' ) . '</h3>';

			if ( $has_file ) {
				$csv_summary = $csv_adapter->get_summary();
				echo '<div class="notice notice-success inline frumbik-migration-conversion-notice" id="frumbik-csv-upload-status">';
				echo '<p><span class="dashicons dashicons-yes-alt"></span> '
					. \esc_html(
						\sprintf(
							/* translators: %d: number of links detected */
							\__( 'CSV file loaded — %d links detected.', 'frumbik-affiliate-hub' ),
							$csv_summary['links']
						)
					)
					. '</p>';
				echo '</div>';
			} else {
				echo '<div id="frumbik-csv-upload-status"></div>';
			}

			echo '<p class="description">'
				. \esc_html__( 'Upload a CSV file with a header row. Recognized columns: title, slug, url/destination_url, redirect_type, nofollow, sponsored, new_window, categories, status.', 'frumbik-affiliate-hub' )
				. ' ' . \esc_html__( '(Max 5 MB, .csv format)', 'frumbik-affiliate-hub' )
				. '</p>';
			echo '<p>';
			echo '<label for="frumbik-csv-file-input" class="screen-reader-text">'
				. \esc_html__( 'CSV file', 'frumbik-affiliate-hub' ) . '</label>';
			echo '<input type="file" id="frumbik-csv-file-input" accept=".csv,.txt" />';
			echo ' <button type="button" class="button" id="frumbik-csv-upload-btn">'
				. \esc_html__( 'Upload', 'frumbik-affiliate-hub' ) . '</button>';
			echo ' <span class="spinner" id="frumbik-csv-upload-spinner" role="status" aria-label="'
				. \esc_attr__( 'Uploading', 'frumbik-affiliate-hub' ) . '"></span>';
			echo '</p>';
			echo '</div>'; // .frumbik-migration-section
		}

		// --- Data to import ---
		echo '<div class="frumbik-migration-section">';
		echo '<fieldset>';
		echo '<legend><h3>' . \esc_html__( 'Data to Import', 'frumbik-affiliate-hub' ) . '</h3></legend>';

		echo '<div class="frumbik-migration-checkbox-group">';

		// Links (always required).
		echo '<label class="frumbik-migration-checkbox">';
		echo '<input type="checkbox" name="import_links" value="1" checked disabled />';
		echo '<input type="hidden" name="import_links" value="1" />';
		echo '<span class="frumbik-migration-checkbox-label">'
			. \esc_html__( 'Links', 'frumbik-affiliate-hub' )
			. ' <span class="frumbik-migration-count">(' . \esc_html( \number_format_i18n( $summary['links'] ) ) . ')</span>'
			. ' <em>' . \esc_html__( '(required)', 'frumbik-affiliate-hub' ) . '</em>'
			. '</span>';
		echo '</label>';

		// Categories.
		echo '<label class="frumbik-migration-checkbox">';
		echo '<input type="checkbox" name="import_categories" value="1" checked />';
		echo '<span class="frumbik-migration-checkbox-label">'
			. \esc_html__( 'Categories', 'frumbik-affiliate-hub' )
			. ' <span class="frumbik-migration-count">(' . \esc_html( \number_format_i18n( $summary['categories'] ) ) . ')</span>'
			. '</span>';
		echo '</label>';

		// Click history (with warning) — not applicable to CSV imports.
		if ( 'csv-file' !== $source ) {
			echo '<label class="frumbik-migration-checkbox">';
			echo '<input type="checkbox" name="import_clicks" value="1" />';
			echo '<span class="frumbik-migration-checkbox-label">'
				. \esc_html__( 'Click History', 'frumbik-affiliate-hub' )
				. ' <span class="frumbik-migration-count">(' . \esc_html( \number_format_i18n( $summary['clicks'] ) ) . ')</span>'
				. '</span>';
			echo '<p class="frumbik-migration-warning">';
			echo '<span class="dashicons dashicons-warning"></span> ';
			echo \esc_html__( 'Importing click history can take a long time for large datasets and may increase database size significantly.', 'frumbik-affiliate-hub' );
			echo '</p>';
			echo '</label>';
		}

		echo '</div>'; // .frumbik-migration-checkbox-group
		echo '</fieldset>';
		echo '</div>'; // .frumbik-migration-section

		// --- Source-specific informational notices (shown early so users know about data transformations) ---
		if ( 'pretty-links' === $source ) {
			echo '<div class="notice notice-info inline frumbik-migration-conversion-notice" role="note">';
			echo '<p><strong>' . \esc_html__( 'Pretty Links conversion notes:', 'frumbik-affiliate-hub' ) . '</strong></p>';
			echo '<ul>';
			echo '<li>' . \esc_html__( 'Non-standard redirect types (Prettybar, Cloak, Pixel, Meta Refresh, JavaScript) will be converted to 301 redirects.', 'frumbik-affiliate-hub' ) . '</li>';
			echo '<li>' . \esc_html__( '"Open in new window" setting is not stored per-link in Pretty Links — all links will default to opening in the same window.', 'frumbik-affiliate-hub' ) . '</li>';
			echo '</ul>';
			echo '</div>';
		}

		if ( 'betterlinks' === $source ) {
			echo '<div class="notice notice-info inline frumbik-migration-conversion-notice" role="note">';
			echo '<p><strong>' . \esc_html__( 'BetterLinks conversion notes:', 'frumbik-affiliate-hub' ) . '</strong></p>';
			echo '<ul>';
			echo '<li>' . \esc_html__( 'Cloaked redirect type (Pro) will be converted to a 301 redirect.', 'frumbik-affiliate-hub' ) . '</li>';
			echo '<li>' . \esc_html__( '"Open in new window" is not stored per-link in BetterLinks — all links will default to opening in the same window.', 'frumbik-affiliate-hub' ) . '</li>';
			echo '<li>' . \esc_html__( 'Click history contains browser family names (e.g. "Chrome") instead of full user agent strings.', 'frumbik-affiliate-hub' ) . '</li>';
			echo '</ul>';
			echo '</div>';
		}

		// --- Conflict resolution ---
		echo '<div class="frumbik-migration-section">';
		echo '<fieldset>';
		echo '<legend><h3>' . \esc_html__( 'Conflict Resolution', 'frumbik-affiliate-hub' ) . '</h3></legend>';
		echo '<p class="description">'
			. \esc_html__( 'Choose what happens when an imported link slug already exists in Affiliate Hub.', 'frumbik-affiliate-hub' )
			. '</p>';

		echo '<div class="frumbik-migration-radio-cards">';

		// Skip.
		echo '<label class="frumbik-migration-radio-card">';
		echo '<input type="radio" name="conflict_resolution" value="skip" checked />';
		echo '<div class="frumbik-migration-radio-card-inner">';
		echo '<strong>' . \esc_html__( 'Skip', 'frumbik-affiliate-hub' ) . '</strong>';
		echo '<p>' . \esc_html__( 'Skip links whose slug already exists. Safest option.', 'frumbik-affiliate-hub' ) . '</p>';
		echo '</div>';
		echo '</label>';

		// Rename.
		echo '<label class="frumbik-migration-radio-card">';
		echo '<input type="radio" name="conflict_resolution" value="rename" />';
		echo '<div class="frumbik-migration-radio-card-inner">';
		echo '<strong>' . \esc_html__( 'Rename', 'frumbik-affiliate-hub' ) . '</strong>';
		echo '<p>' . \esc_html__( 'Append a numeric suffix (e.g., my-link-2) to resolve conflicts.', 'frumbik-affiliate-hub' ) . '</p>';
		echo '</div>';
		echo '</label>';

		// Overwrite.
		echo '<label class="frumbik-migration-radio-card">';
		echo '<input type="radio" name="conflict_resolution" value="overwrite" />';
		echo '<div class="frumbik-migration-radio-card-inner">';
		echo '<strong>' . \esc_html__( 'Overwrite', 'frumbik-affiliate-hub' ) . '</strong>';
		echo '<p>' . \esc_html__( 'Replace existing links with imported data. Use with caution.', 'frumbik-affiliate-hub' ) . '</p>';
		echo '</div>';
		echo '</label>';

		echo '</div>'; // .frumbik-migration-radio-cards
		echo '</fieldset>';
		echo '</div>'; // .frumbik-migration-section

		// --- Slug prefix ---
		echo '<div class="frumbik-migration-section">';
		echo '<h3>' . \esc_html__( 'Slug Prefix', 'frumbik-affiliate-hub' ) . '</h3>';
		echo '<p class="description" id="frumbik-slug-prefix-desc">'
			. \esc_html__( 'Optionally add a prefix to all imported link slugs to avoid conflicts. A dash separator is added automatically.', 'frumbik-affiliate-hub' )
			. '</p>';
		echo '<label for="frumbik-migration-slug-prefix" class="screen-reader-text">'
			. \esc_html__( 'Slug prefix', 'frumbik-affiliate-hub' ) . '</label>';
		echo '<input type="text" name="slug_prefix" id="frumbik-migration-slug-prefix" value="" class="regular-text" placeholder="'
			. \esc_attr__( 'e.g., imported', 'frumbik-affiliate-hub' ) . '" aria-describedby="frumbik-slug-prefix-desc" />';
		echo '</div>';

		// --- Navigation ---
		echo '<p class="submit">';
		echo '<a href="' . \esc_url( \admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&step=1' ) ) . '" class="button">'
			. '&larr; ' . \esc_html__( 'Back', 'frumbik-affiliate-hub' ) . '</a> ';
		echo '<button type="submit" class="button button-primary" id="frumbik-migration-preview-btn">'
			. \esc_html__( 'Preview Migration', 'frumbik-affiliate-hub' ) . ' &rarr;</button>';
		echo '</p>';

		echo '</form>';
		echo '</div>';
	}

	/**
	 * Step 3: Show dry-run preview results.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	private function render_step_3_preview(): void {
		echo '<div class="frumbik-migration-step-content" id="frumbik-migration-step-3">';
		echo '<h2>' . \esc_html__( 'Step 3: Preview Migration', 'frumbik-affiliate-hub' ) . '</h2>';
		echo '<p>' . \esc_html__( 'Review what will be imported before proceeding. This is a dry run — no data has been changed yet.', 'frumbik-affiliate-hub' ) . '</p>';

		// Summary cards (populated via AJAX).
		echo '<div class="frumbik-migration-summary-cards" id="frumbik-migration-summary">';
		echo '<div class="frumbik-migration-summary-card frumbik-migration-summary--new">';
		echo '<span class="frumbik-migration-summary-number" id="frumbik-preview-new">--</span>';
		echo '<span class="frumbik-migration-summary-label">' . \esc_html__( 'New Links', 'frumbik-affiliate-hub' ) . '</span>';
		echo '</div>';
		echo '<div class="frumbik-migration-summary-card frumbik-migration-summary--duplicates">';
		echo '<span class="frumbik-migration-summary-number" id="frumbik-preview-duplicates">--</span>';
		echo '<span class="frumbik-migration-summary-label">' . \esc_html__( 'Duplicates', 'frumbik-affiliate-hub' ) . '</span>';
		echo '</div>';
		echo '<div class="frumbik-migration-summary-card frumbik-migration-summary--errors">';
		echo '<span class="frumbik-migration-summary-number" id="frumbik-preview-errors">--</span>';
		echo '<span class="frumbik-migration-summary-label">' . \esc_html__( 'Errors', 'frumbik-affiliate-hub' ) . '</span>';
		echo '</div>';
		echo '</div>';

		// Loading spinner (shown while AJAX runs).
		echo '<div class="frumbik-migration-loading" id="frumbik-migration-loading" role="status" aria-busy="true">';
		echo '<span class="spinner is-active"></span>';
		echo '<p>' . \esc_html__( 'Running dry-run preview...', 'frumbik-affiliate-hub' ) . '</p>';
		echo '</div>';

		// Preview table (hidden until AJAX populates it).
		echo '<div class="frumbik-migration-preview-table-wrap" id="frumbik-migration-preview-wrap" style="display:none;">';
		echo '<table class="widefat striped" id="frumbik-migration-preview-table">';
		echo '<thead><tr>';
		echo '<th scope="col">' . \esc_html__( 'Original Slug', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col">' . \esc_html__( 'New Slug', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col">' . \esc_html__( 'Destination URL', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col">' . \esc_html__( 'Status', 'frumbik-affiliate-hub' ) . '</th>';
		echo '</tr></thead>';
		echo '<tbody id="frumbik-migration-preview-tbody"></tbody>';
		echo '</table>';
		echo '</div>';

		// Navigation buttons (hidden until preview loads).
		echo '<p class="submit" id="frumbik-migration-step3-nav" style="display:none;">';
		echo '<a href="' . \esc_url( \admin_url( 'admin.php?page=' . self::PAGE_SLUG . '&step=2' ) ) . '" class="button" id="frumbik-migration-step3-back">'
			. '&larr; ' . \esc_html__( 'Back', 'frumbik-affiliate-hub' ) . '</a> ';
		echo '<button type="button" class="button button-primary" id="frumbik-migration-start-import">'
			. \esc_html__( 'Start Import', 'frumbik-affiliate-hub' ) . ' &rarr;</button>';
		echo '</p>';

		echo '</div>';
	}

	/**
	 * Step 4: Batch import with AJAX progress bar.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	private function render_step_4_import(): void {
		echo '<div class="frumbik-migration-step-content" id="frumbik-migration-step-4">';
		echo '<h2>' . \esc_html__( 'Step 4: Import', 'frumbik-affiliate-hub' ) . '</h2>';

		// Progress bar.
		echo '<div class="frumbik-migration-progress-wrap">';
		echo '<div class="frumbik-migration-progress-bar">';
		echo '<div class="frumbik-migration-progress-fill" id="frumbik-migration-progress-fill" style="width: 0%;" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" aria-describedby="frumbik-migration-progress-text"></div>';
		echo '</div>';
		echo '<p class="frumbik-migration-progress-text" id="frumbik-migration-progress-text">'
			. \esc_html__( 'Preparing import...', 'frumbik-affiliate-hub' ) . '</p>';
		echo '</div>';

		// Live log.
		echo '<div class="frumbik-migration-log-wrap">';
		echo '<h3>' . \esc_html__( 'Import Log', 'frumbik-affiliate-hub' ) . '</h3>';
		echo '<div class="frumbik-migration-log" id="frumbik-migration-log" role="log" aria-live="polite"></div>';
		echo '</div>';

		// Results summary (hidden until import completes).
		echo '<div class="frumbik-migration-results" id="frumbik-migration-results" role="alert" style="display:none;">';
		echo '<h3>' . \esc_html__( 'Results', 'frumbik-affiliate-hub' ) . '</h3>';
		echo '<div class="frumbik-migration-results-summary" id="frumbik-migration-results-summary"></div>';
		echo '<p class="submit">';
		echo '<a href="' . \esc_url( \admin_url( 'edit.php?post_type=' . Constants::POST_TYPE_AFFILIATE_LINK ) ) . '" class="button button-primary">'
			. \esc_html__( 'View Imported Links', 'frumbik-affiliate-hub' ) . '</a> ';
		echo '<button type="button" class="button frumbik-migration-rollback-btn" id="frumbik-migration-rollback">'
			. \esc_html__( 'Undo Migration', 'frumbik-affiliate-hub' ) . '</button>';
		echo '</p>';
		echo '</div>';

		echo '</div>';
	}

	/**
	 * AJAX handler: dry-run preview.
	 *
	 * Validates nonce + capability, reads config from POST, delegates
	 * to MigrationEngine::preview() for the actual dry-run, and returns JSON.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function ajax_preview(): void {
		\check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error( array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ), 403 );
			return;
		}

		$source              = isset( $_POST['source'] ) ? \sanitize_key( $_POST['source'] ) : '';
		$conflict_resolution = isset( $_POST['conflict_resolution'] ) ? \sanitize_key( $_POST['conflict_resolution'] ) : 'skip';
		$slug_prefix_raw     = isset( $_POST['slug_prefix'] ) ? \sanitize_title( \wp_unslash( $_POST['slug_prefix'] ) ) : '';
		// Strip trailing dashes/underscores, then auto-append dash separator.
		$slug_prefix_raw     = \rtrim( $slug_prefix_raw, '-_' );
		$slug_prefix         = '' !== $slug_prefix_raw ? $slug_prefix_raw . '-' : '';
		$import_categories   = ! empty( $_POST['import_categories'] );
		$import_clicks       = ! empty( $_POST['import_clicks'] );

		$adapter = $this->find_adapter( $source );

		if ( null === $adapter ) {
			\wp_send_json_error( array( 'message' => \__( 'Invalid source.', 'frumbik-affiliate-hub' ) ) );
			return;
		}

		// Block preview when CSV source has no uploaded file.
		if ( 'csv-file' === $source
			&& $adapter instanceof \Frumbik\AffiliateHub\Admin\Migration\Adapters\CsvFileAdapter
			&& ! $adapter->has_file()
		) {
			\wp_send_json_error( array( 'message' => \__( 'Please upload a CSV file first.', 'frumbik-affiliate-hub' ) ) );
			return;
		}

		$engine  = new MigrationEngine( $adapter );
		$result  = $engine->preview( self::PREVIEW_LIMIT, $slug_prefix );

		$total_links = $adapter->count_links();
		$preview     = array();
		$new_count   = 0;
		$dup_count   = 0;
		$err_count   = 0;

		foreach ( $result['preview_links'] as $link ) {
			$original_slug = $link['slug'];
			$new_slug      = $slug_prefix . $original_slug;
			$dest_url      = $link['destination_url'];

			// Map engine statuses to UI statuses.
			switch ( $link['status'] ) {
				case 'will_create':
					$status = 'new';
					++$new_count;
					break;

				case 'conflict':
					if ( 'skip' === $conflict_resolution ) {
						$status = 'skip';
						++$dup_count;
					} elseif ( 'rename' === $conflict_resolution ) {
						$status = 'rename';
						++$new_count;
					} else {
						$status = 'overwrite';
						++$new_count;
					}
					break;

				case 'already_migrated':
					$status = 'skip';
					++$dup_count;
					break;

				default:
					$status = 'new';
					++$new_count;
					break;
			}

			if ( empty( $dest_url ) ) {
				// Only decrement new_count if the status was actually counted as new.
				if ( 'new' === $status || 'rename' === $status || 'overwrite' === $status ) {
					--$new_count;
				}
				$status = 'error';
				++$err_count;
			}

			$preview[] = array(
				'original_slug' => $original_slug,
				'new_slug'      => $new_slug,
				'destination'   => $dest_url,
				'status'        => $status,
			);
		}

		// Estimate totals based on the full link count and preview ratios.
		$preview_count = count( $result['preview_links'] );
		$ratio         = ( $preview_count > 0 ) ? $total_links / $preview_count : 1;
		$est_new       = (int) round( $new_count * $ratio );
		$est_dup       = (int) round( $dup_count * $ratio );
		$est_err       = (int) round( $err_count * $ratio );

		// If we fetched all links (total <= PREVIEW_LIMIT), use exact counts.
		if ( $total_links <= self::PREVIEW_LIMIT ) {
			$est_new = $new_count;
			$est_dup = $dup_count;
			$est_err = $err_count;
		}

		\wp_send_json_success( array(
			'preview'    => $preview,
			'total'      => $total_links,
			'new'        => $est_new,
			'duplicates' => $est_dup,
			'errors'     => $est_err,
			'config'     => array(
				'source'              => $source,
				'conflict_resolution' => $conflict_resolution,
				'slug_prefix'         => $slug_prefix,
				'import_categories'   => $import_categories,
				'import_clicks'       => $import_clicks,
			),
		) );
	}

	/**
	 * AJAX handler: import one batch of links.
	 *
	 * Delegates to MigrationEngine for the actual import. Called repeatedly
	 * from the JS import loop until all batches are done.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function ajax_import_batch(): void {
		\check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error( array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ), 403 );
			return;
		}

		$source            = isset( $_POST['source'] ) ? \sanitize_key( $_POST['source'] ) : '';
		$conflict          = isset( $_POST['conflict_resolution'] ) ? \sanitize_key( $_POST['conflict_resolution'] ) : 'skip';
		$slug_prefix_raw   = isset( $_POST['slug_prefix'] ) ? \sanitize_title( \wp_unslash( $_POST['slug_prefix'] ) ) : '';
		$slug_prefix_raw   = \rtrim( $slug_prefix_raw, '-_' );
		$slug_prefix       = '' !== $slug_prefix_raw ? $slug_prefix_raw . '-' : '';
		$import_categories = ! empty( $_POST['import_categories'] );
		$import_clicks     = ! empty( $_POST['import_clicks'] );
		$offset            = isset( $_POST['offset'] ) ? \absint( $_POST['offset'] ) : 0;

		$adapter = $this->find_adapter( $source );

		if ( null === $adapter ) {
			\wp_send_json_error( array( 'message' => \__( 'Invalid source.', 'frumbik-affiliate-hub' ) ) );
			return;
		}

		$engine = new MigrationEngine( $adapter );

		// User-scoped transient key for term_map persistence across batches.
		$term_map_key = 'frumbik_migration_term_map_' . \get_current_user_id();

		// Import categories once (on the first batch only).
		$categories_imported = 0;
		if ( 0 === $offset && $import_categories ) {
			$cat_result          = $engine->import_categories();
			$categories_imported = $cat_result['created'];
			\set_transient( $term_map_key, $cat_result['term_map'], HOUR_IN_SECONDS );
		}

		// Retrieve term_map from transient for category assignment.
		$term_map = \get_transient( $term_map_key );
		if ( ! \is_array( $term_map ) ) {
			$term_map = array();
		}

		// Import one batch of links via the engine.
		$batch_result = $engine->import_links_batch( $offset, self::BATCH_SIZE, $conflict, $term_map, $slug_prefix );

		// Import click history for each newly created link.
		// Use a high limit (50 links/batch * ~1000 clicks/link = 50000 safe upper bound).
		// The dedup check inside import_single_click prevents duplicates on re-runs.
		if ( $import_clicks && ! empty( $batch_result['id_map'] ) ) {
			$engine->set_id_map( $batch_result['id_map'] );
			$engine->import_clicks_batch( 0, 50000 );
		}

		$total    = $adapter->count_links();
		$next_off = $offset + self::BATCH_SIZE;
		$done     = ! $batch_result['has_more'];

		// On import completion, clean up transients and CSV file.
		if ( $done ) {
			\delete_transient( $term_map_key );

			// Clean up CSV file if source is csv-file.
			if ( 'csv-file' === $source && $adapter instanceof \Frumbik\AffiliateHub\Admin\Migration\Adapters\CsvFileAdapter ) {
				$adapter->cleanup();
			}
		}

		// Build log messages from error details.
		$log = array();
		if ( ! empty( $batch_result['error_details'] ) ) {
			foreach ( $batch_result['error_details'] as $err ) {
				$log[] = sprintf(
					/* translators: 1: link title, 2: error message */
					\__( 'Error importing "%1$s": %2$s', 'frumbik-affiliate-hub' ),
					$err['title'] ?? '',
					$err['message'] ?? ''
				);
			}
		}

		\wp_send_json_success( array(
			'imported'   => $batch_result['created'],
			'skipped'    => $batch_result['skipped'],
			'errors'     => $batch_result['errors'],
			'categories' => $categories_imported,
			'log'        => $log,
			'offset'     => $next_off,
			'total'      => $total,
			'done'       => $done,
			'batch_size' => self::BATCH_SIZE,
		) );
	}

	/**
	 * AJAX handler: rollback (undo) the last migration.
	 *
	 * Delegates to MigrationEngine::rollback() which finds all posts
	 * tagged with the source's migration meta and permanently deletes them.
	 *
	 * @since 2.1.0
	 * @return void
	 */
	public function ajax_rollback(): void {
		\check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error( array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ), 403 );
			return;
		}

		// Try each detected adapter — rollback whichever has migrated data.
		$total_deleted = 0;
		$sources_found = false;

		foreach ( $this->adapters as $adapter ) {
			$engine  = new MigrationEngine( $adapter );
			$deleted = $engine->rollback();

			if ( $deleted > 0 ) {
				$total_deleted += $deleted;
				$sources_found  = true;
			}
		}

		if ( ! $sources_found ) {
			\wp_send_json_error( array( 'message' => \__( 'No migration to undo.', 'frumbik-affiliate-hub' ) ) );
			return;
		}

		// Clean up legacy migration log option if it exists.
		\delete_option( self::OPTION_MIGRATION_LOG );

		// Clean up CSV file if it exists.
		$csv_adapter = $this->find_adapter( 'csv-file' );
		if ( $csv_adapter instanceof \Frumbik\AffiliateHub\Admin\Migration\Adapters\CsvFileAdapter && $csv_adapter->has_file() ) {
			$csv_adapter->cleanup();
		}

		// Clean up term_map transient.
		\delete_transient( 'frumbik_migration_term_map_' . \get_current_user_id() );

		\wp_send_json_success( array(
			'deleted' => $total_deleted,
			'failed'  => 0,
			'message' => sprintf(
				/* translators: %d: number of deleted links */
				\__( 'Rollback complete: %d links deleted.', 'frumbik-affiliate-hub' ),
				$total_deleted
			),
		) );
	}

	/**
	 * AJAX handler: upload a CSV file for migration.
	 *
	 * @since 2.1.1
	 * @return void
	 */
	public function ajax_csv_upload(): void {
		\check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error( array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ), 403 );
			return;
		}

		if ( empty( $_FILES['csv_file'] ) ) {
			\wp_send_json_error( array( 'message' => \__( 'No file uploaded.', 'frumbik-affiliate-hub' ) ) );
			return;
		}

		$csv_adapter = $this->find_adapter( 'csv-file' );
		if ( ! $csv_adapter instanceof \Frumbik\AffiliateHub\Admin\Migration\Adapters\CsvFileAdapter ) {
			\wp_send_json_error( array( 'message' => \__( 'CSV adapter not available.', 'frumbik-affiliate-hub' ) ) );
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- File upload handled by CsvFileAdapter::handle_upload() with full validation.
		$result = $csv_adapter->handle_upload( $_FILES['csv_file'] );

		if ( $result['success'] ) {
			$summary = $csv_adapter->get_summary();
			\wp_send_json_success( array(
				'message'    => $result['message'],
				'file_name'  => $result['file_name'],
				'links'      => $summary['links'],
				'categories' => $summary['categories'],
			) );
		} else {
			\wp_send_json_error( array( 'message' => $result['message'] ) );
		}
	}

	/**
	 * Enqueue JavaScript and CSS only on the migration page.
	 *
	 * @since 2.1.0
	 *
	 * @param string $hook The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		if ( '' === $this->hook_suffix || $hook !== $this->hook_suffix ) {
			return;
		}

		\wp_enqueue_style(
			'frumbik-admin-migration',
			FRUMBIK_URL . 'assets/css/admin-migration.css',
			array(),
			FRUMBIK_VERSION
		);

		\wp_enqueue_script(
			'frumbik-admin-migration',
			FRUMBIK_URL . 'assets/js/admin-migration.js',
			array( 'jquery' ),
			FRUMBIK_VERSION,
			true
		);

		\wp_localize_script(
			'frumbik-admin-migration',
			'frumbikMigration',
			array(
				'ajax_url'   => \admin_url( 'admin-ajax.php' ),
				'nonce'      => \wp_create_nonce( self::NONCE_ACTION ),
				'page_slug'  => self::PAGE_SLUG,
				'batch_size' => self::BATCH_SIZE,
				'i18n'       => array(
					'confirm_rollback'  => \__( 'Are you sure you want to undo this migration? All imported links will be permanently deleted.', 'frumbik-affiliate-hub' ),
					'confirm_import'    => \__( 'Start importing links? This will create new affiliate links in your database.', 'frumbik-affiliate-hub' ),
					'importing'         => \__( 'Importing...', 'frumbik-affiliate-hub' ),
					'import_complete'   => \__( 'Import complete!', 'frumbik-affiliate-hub' ),
					'import_error'      => \__( 'An error occurred during import.', 'frumbik-affiliate-hub' ),
					'rolling_back'      => \__( 'Rolling back...', 'frumbik-affiliate-hub' ),
					'rollback_complete' => \__( 'Rollback complete.', 'frumbik-affiliate-hub' ),
					'rollback_error'    => \__( 'An error occurred during rollback.', 'frumbik-affiliate-hub' ),
					'batch_progress'    => \__( 'Processing batch %1$d of %2$d...', 'frumbik-affiliate-hub' ),
					'results_summary'   => \__( 'Imported: %1$d | Skipped: %2$d | Errors: %3$d', 'frumbik-affiliate-hub' ),
					'csv_no_file'       => \__( 'Please select a CSV file first.', 'frumbik-affiliate-hub' ),
					'csv_upload_required' => \__( 'Please upload a CSV file before previewing.', 'frumbik-affiliate-hub' ),
					'links_detected'    => \__( 'links detected', 'frumbik-affiliate-hub' ),
					'start_over'        => \__( 'Start Over', 'frumbik-affiliate-hub' ),
				),
			)
		);
	}

	// -------------------------------------------------------------------------
	// Helper methods
	// -------------------------------------------------------------------------

	/**
	 * Get detected adapters (those whose detect() returns true).
	 *
	 * @since 2.1.0
	 * @return AdapterInterface[]
	 */
	private function get_detected_adapters(): array {
		$detected = array();

		foreach ( $this->adapters as $adapter ) {
			if ( $adapter->detect() ) {
				$detected[] = $adapter;
			}
		}

		return $detected;
	}

	/**
	 * Find an adapter by its source ID.
	 *
	 * @since 2.1.0
	 *
	 * @param string $source_id Source identifier.
	 * @return AdapterInterface|null
	 */
	private function find_adapter( string $source_id ): ?AdapterInterface {
		foreach ( $this->adapters as $adapter ) {
			if ( $adapter->get_source_id() === $source_id ) {
				return $adapter;
			}
		}

		return null;
	}

	/**
	 * Determine the status of a source plugin (Active / Inactive / Data Only).
	 *
	 * @since 2.1.0
	 *
	 * @param string $slug Source adapter slug.
	 * @return array{label: string, class: string}
	 */
	private function get_plugin_status( string $slug ): array {
		// Map adapter slugs to plugin basenames for is_plugin_active() check.
		// Entries with multiple basenames (free + pro) use arrays.
		$plugin_map = array(
			'thirstyaffiliates' => array( 'thirstyaffiliates/thirstyaffiliates.php' ),
			'pretty-links'      => array( 'pretty-link/pretty-link.php', 'pretty-link-pro/pretty-link-pro.php' ),
			'betterlinks'       => array( 'betterlinks/betterlinks.php' ),
			'easy-affiliate'    => array( 'easy-affiliate-links/developer-starter.php' ),
			'simple301'         => array( 'simple-301-redirects/wp-simple-301-redirects.php' ),
		);

		if ( ! \function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		if ( isset( $plugin_map[ $slug ] ) ) {
			foreach ( $plugin_map[ $slug ] as $basename ) {
				if ( \is_plugin_active( $basename ) ) {
					return array(
						'label' => \__( 'Active', 'frumbik-affiliate-hub' ),
						'class' => 'active',
					);
				}
			}
		}

		// Plugin file exists but is deactivated.
		if ( isset( $plugin_map[ $slug ] ) ) {
			foreach ( $plugin_map[ $slug ] as $basename ) {
				$plugin_file = WP_PLUGIN_DIR . '/' . $basename;
				if ( \file_exists( $plugin_file ) ) {
					return array(
						'label' => \__( 'Inactive', 'frumbik-affiliate-hub' ),
						'class' => 'inactive',
					);
				}
			}
		}

		// Plugin files removed but data remains in DB.
		return array(
			'label' => \__( 'Data Only', 'frumbik-affiliate-hub' ),
			'class' => 'data-only',
		);
	}

}
