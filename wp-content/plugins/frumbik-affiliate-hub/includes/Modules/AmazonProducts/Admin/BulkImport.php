<?php
/**
 * Bulk ASIN Import Admin Page
 *
 * Admin interface for importing multiple Amazon products at once by
 * pasting ASINs or Amazon URLs, one per line. Creates stubs in the
 * products table and optionally enriches them via the Amazon API.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Admin
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Marketplace;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Models\Product;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Util\AsinExtractor;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Api\ApiClientFactory;
use Frumbik\AffiliateHub\Modules\AmazonProducts\Cache\ProductCache;

class BulkImport {

	/**
	 * Maximum number of ASINs per import.
	 *
	 * @var int
	 */
	private const MAX_IMPORT_SIZE = 200;

	/**
	 * Admin page hook suffix (set after add_submenu_page).
	 *
	 * @var string
	 */
	private string $hook_suffix = '';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		\add_action( 'admin_menu', array( $this, 'add_menu_page' ), 12 );
		\add_action( 'admin_init', array( $this, 'handle_import' ) );
		\add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * Register the submenu page under Affiliate Hub.
	 *
	 * @return void
	 */
	public function add_menu_page(): void {
		$this->hook_suffix = \add_submenu_page(
			'frumbik-affiliate-hub',
			\__( 'Amazon Bulk Import', 'frumbik-affiliate-hub' ),
			\__( 'Amazon Bulk Import', 'frumbik-affiliate-hub' ),
			'manage_options',
			'frumbik-amazon-bulk-import',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the bulk import admin page.
	 *
	 * Displays the import form and, after a successful import, the results table.
	 *
	 * @return void
	 */
	public function render_page(): void {
		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to view this page.', 'frumbik-affiliate-hub' ) );
		}

		$marketplaces         = Marketplace::get_all();
		$default_marketplace  = \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
		$api_mode             = ApiClientFactory::detect_mode();
		$api_available        = ( 'zero' !== $api_mode );

		echo '<div class="wrap">';
		echo '<h1>' . \esc_html__( 'Bulk ASIN Import', 'frumbik-affiliate-hub' ) . '</h1>';

		// Display result notices from redirect.
		$this->render_result_notices();

		echo '<form method="post" action="' . \esc_url( \admin_url( 'admin.php?page=frumbik-amazon-bulk-import' ) ) . '">';
		\wp_nonce_field( 'frumbik_amazon_bulk_import', 'frumbik_bulk_import_nonce' );
		echo '<input type="hidden" name="action" value="frumbik_bulk_import" />';

		echo '<table class="form-table" role="presentation">';

		// Textarea for ASINs/URLs.
		echo '<tr>';
		echo '<th scope="row"><label for="bulk_asins">' . \esc_html__( 'ASINs / Amazon URLs', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td>';
		echo '<textarea name="bulk_asins" id="bulk_asins" class="large-text" rows="15" placeholder="'
			. \esc_attr__( "Enter one ASIN or Amazon URL per line, e.g.:\nB08N5WRWNW\nhttps://www.amazon.com/dp/B09V3KXJPB\nB07XJ8C8F5", 'frumbik-affiliate-hub' )
			. '"></textarea>';
		echo '<p class="description">';
		printf(
			/* translators: %d: maximum number of ASINs per import */
			\esc_html__( 'One ASIN or full Amazon product URL per line. Maximum %d items per import.', 'frumbik-affiliate-hub' ),
			self::MAX_IMPORT_SIZE
		);
		echo '</p>';
		echo '</td>';
		echo '</tr>';

		// Marketplace dropdown.
		echo '<tr>';
		echo '<th scope="row"><label for="bulk_marketplace">' . \esc_html__( 'Marketplace', 'frumbik-affiliate-hub' ) . '</label></th>';
		echo '<td>';
		echo '<select name="bulk_marketplace" id="bulk_marketplace">';
		foreach ( $marketplaces as $code => $label ) {
			echo '<option value="' . \esc_attr( $code ) . '"' . \selected( $code, $default_marketplace, false ) . '>'
				. \esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">'
			. \esc_html__( 'Default marketplace for bare ASINs. URLs with a recognized Amazon domain will auto-detect their marketplace.', 'frumbik-affiliate-hub' )
			. '</p>';
		echo '</td>';
		echo '</tr>';

		// Auto-enrich checkbox.
		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'API Enrichment', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>';
		echo '<label for="bulk_enrich">';
		echo '<input type="checkbox" name="bulk_enrich" id="bulk_enrich" value="1"'
			. \checked( $api_available, true, false )
			. \disabled( ! $api_available, true, false )
			. ' />';
		echo ' ' . \esc_html__( 'Auto-enrich via API (fetch title, price, images)', 'frumbik-affiliate-hub' );
		echo '</label>';
		if ( ! $api_available ) {
			echo '<p class="description">'
				. \esc_html__( 'No API credentials configured. Products will be imported as stubs. Configure API credentials in Settings to enable enrichment.', 'frumbik-affiliate-hub' )
				. '</p>';
		}
		echo '</td>';
		echo '</tr>';

		echo '</table>';

		\submit_button( \__( 'Import Products', 'frumbik-affiliate-hub' ), 'primary', 'submit_bulk_import' );

		echo '</form>';
		echo '</div>';
	}

	/**
	 * Handle the bulk import form submission.
	 *
	 * Verifies nonce and capability, parses the input, creates product stubs,
	 * optionally enriches via API, and redirects with result counts.
	 *
	 * @return void
	 */
	public function handle_import(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- We verify nonce immediately below.
		if ( ! isset( $_POST['action'] ) || 'frumbik_bulk_import' !== $_POST['action'] ) {
			return;
		}

		if ( ! isset( $_POST['frumbik_bulk_import_nonce'] )
			|| ! \wp_verify_nonce( \sanitize_text_field( \wp_unslash( $_POST['frumbik_bulk_import_nonce'] ) ), 'frumbik_amazon_bulk_import' )
		) {
			\wp_die( \esc_html__( 'Security check failed.', 'frumbik-affiliate-hub' ) );
		}

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_die( \esc_html__( 'You do not have permission to perform this action.', 'frumbik-affiliate-hub' ) );
		}

		$raw_input   = isset( $_POST['bulk_asins'] ) ? \sanitize_textarea_field( \wp_unslash( $_POST['bulk_asins'] ) ) : '';
		$marketplace = isset( $_POST['bulk_marketplace'] )
			? \strtoupper( \sanitize_text_field( \wp_unslash( $_POST['bulk_marketplace'] ) ) )
			: 'US';
		$do_enrich   = ! empty( $_POST['bulk_enrich'] );

		if ( ! Marketplace::is_valid( $marketplace ) ) {
			$marketplace = 'US';
		}

		// Parse input into validated, deduplicated ASIN entries.
		$entries = $this->parse_input( $raw_input, $marketplace );

		$counts = array(
			'created'  => 0,
			'enriched' => 0,
			'skipped'  => 0,
			'invalid'  => 0,
		);

		if ( empty( $entries ) ) {
			$redirect_url = \add_query_arg(
				array(
					'page'      => 'frumbik-amazon-bulk-import',
					'imported'  => '1',
					'created'   => 0,
					'enriched'  => 0,
					'skipped'   => 0,
					'invalid'   => 0,
				),
				\admin_url( 'admin.php' )
			);
			\wp_safe_redirect( $redirect_url );
			exit;
		}

		// Create product stubs and track which are new (for enrichment).
		$stub_asins = array(); // marketplace => [asin, asin, ...]

		foreach ( $entries as $entry ) {
			$asin        = $entry['asin'];
			$entry_mp    = $entry['marketplace'];
			$product_id  = $this->resolve_product_id( $asin, $entry_mp );

			if ( 0 === $product_id ) {
				// resolve_product_id returned 0 means it was already existing.
				// This shouldn't happen — 0 indicates failure. Count as skip.
				++$counts['skipped'];
				continue;
			}

			if ( $entry['is_new'] ) {
				++$counts['created'];

				if ( ! isset( $stub_asins[ $entry_mp ] ) ) {
					$stub_asins[ $entry_mp ] = array();
				}
				$stub_asins[ $entry_mp ][] = $asin;
			} else {
				++$counts['skipped'];
			}
		}

		// Attempt API enrichment for newly created stubs.
		if ( $do_enrich && ! empty( $stub_asins ) ) {
			$enrichment = $this->enrich_stubs( $stub_asins );
			$counts['enriched'] = $enrichment['enriched'];
		}

		// Count invalid lines from the raw input.
		$total_lines = \count( \array_filter( \explode( "\n", $raw_input ), function ( string $line ): bool {
			return '' !== \trim( $line );
		} ) );
		$counts['invalid'] = \max( 0, $total_lines - $counts['created'] - $counts['skipped'] );

		$redirect_url = \add_query_arg(
			array(
				'page'     => 'frumbik-amazon-bulk-import',
				'imported' => '1',
				'created'  => $counts['created'],
				'enriched' => $counts['enriched'],
				'skipped'  => $counts['skipped'],
				'invalid'  => $counts['invalid'],
			),
			\admin_url( 'admin.php' )
		);

		\wp_safe_redirect( $redirect_url );
		exit;
	}

	/**
	 * Parse raw textarea input into an array of validated ASIN entries.
	 *
	 * Splits input by newlines, extracts ASINs from bare codes or full URLs,
	 * deduplicates by ASIN+marketplace, and caps at the maximum import size.
	 *
	 * @param string $raw         Raw textarea content.
	 * @param string $marketplace Default marketplace code for bare ASINs.
	 * @return array<int, array{ asin: string, marketplace: string, is_new: bool }>
	 */
	public function parse_input( string $raw, string $marketplace ): array {
		$lines   = \explode( "\n", $raw );
		$seen    = array(); // "ASIN|marketplace" => true
		$entries = array();
		$cache   = new ProductCache();

		$default_marketplace = \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );

		foreach ( $lines as $line ) {
			$line = \trim( $line );

			if ( '' === $line ) {
				continue;
			}

			$parsed = AsinExtractor::parse( $line );
			$asin   = $parsed['asin'];

			if ( null === $asin ) {
				continue;
			}

			// Determine marketplace: URL-detected takes priority over form dropdown.
			$entry_mp = $marketplace;
			if ( null !== $parsed['marketplace'] && $marketplace === $default_marketplace ) {
				$entry_mp = $parsed['marketplace'];
			}

			if ( ! Marketplace::is_valid( $entry_mp ) ) {
				$entry_mp = 'US';
			}

			// Deduplicate within this import batch.
			$dedup_key = $asin . '|' . $entry_mp;
			if ( isset( $seen[ $dedup_key ] ) ) {
				continue;
			}
			$seen[ $dedup_key ] = true;

			// Check if product already exists in DB.
			$existing = $cache->get( $asin, $entry_mp );
			$is_new   = ( null === $existing );

			$entries[] = array(
				'asin'        => $asin,
				'marketplace' => $entry_mp,
				'is_new'      => $is_new,
			);

			// Cap at maximum import size.
			if ( \count( $entries ) >= self::MAX_IMPORT_SIZE ) {
				break;
			}
		}

		return $entries;
	}

	/**
	 * Resolve a product's database ID from its ASIN and marketplace.
	 *
	 * If no product row exists, creates a minimal stub row (is_manual = 1,
	 * api_source = 'manual'). Uses INSERT IGNORE to handle concurrent
	 * operations safely.
	 *
	 * @param string $asin        ASIN code.
	 * @param string $marketplace Marketplace code.
	 * @return int Product ID or 0 on failure.
	 */
	private function resolve_product_id( string $asin, string $marketplace ): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- ASIN lookup for bulk import.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, is_active FROM %i WHERE asin = %s AND marketplace = %s LIMIT 1',
				$table,
				$asin,
				$marketplace
			)
		);

		if ( $row ) {
			$product_id = \absint( $row->id );

			// Re-activate soft-deleted products when re-imported.
			if ( 0 === (int) $row->is_active ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Re-activate soft-deleted product on bulk import.
				$wpdb->update(
					$table,
					array(
						'is_active'  => 1,
						'updated_at' => \gmdate( 'Y-m-d H:i:s' ),
					),
					array( 'id' => $product_id ),
					array( '%d', '%s' ),
					array( '%d' )
				);
			}

			return $product_id;
		}

		// Product does not exist — create a minimal stub.
		$now           = \gmdate( 'Y-m-d H:i:s' );
		$partner_tag   = $this->get_partner_tag( $marketplace );
		$domain        = Marketplace::get_domain( $marketplace );
		$affiliate_url = '';

		if ( '' !== $domain ) {
			$affiliate_url = 'https://' . $domain . '/dp/' . $asin;
			if ( '' !== $partner_tag ) {
				$affiliate_url .= '?tag=' . $partner_tag;
			}
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Auto-creating placeholder product row for bulk import.
		$wpdb->query(
			$wpdb->prepare(
				"INSERT IGNORE INTO %i
					(asin, marketplace, title, affiliate_url, partner_tag, api_source, is_manual, is_active, created_at, updated_at)
				VALUES (%s, %s, %s, %s, %s, %s, %d, %d, %s, %s)",
				$table,
				$asin,
				$marketplace,
				$asin, // Temporary title = ASIN; replaced on first API fetch.
				$affiliate_url,
				$partner_tag,
				'manual',
				1,
				1,
				$now,
				$now
			)
		);

		if ( $wpdb->insert_id > 0 ) {
			return (int) $wpdb->insert_id;
		}

		// Duplicate existed (INSERT IGNORE silently skipped) — re-SELECT.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Re-SELECT after INSERT IGNORE for race-condition safety.
		$existing_id = $wpdb->get_var(
			$wpdb->prepare(
				'SELECT id FROM %i WHERE asin = %s AND marketplace = %s LIMIT 1',
				$table,
				$asin,
				$marketplace
			)
		);

		return $existing_id ? \absint( $existing_id ) : 0;
	}

	/**
	 * Attempt immediate API enrichment for newly created stub products.
	 *
	 * Groups ASINs by marketplace, calls the API get_items() for each group
	 * (max 10 per call), and upserts enriched data via ProductCache::set().
	 *
	 * @param array<string, string[]> $stub_asins Marketplace => array of ASINs.
	 * @return array{ attempted: int, enriched: int, failed: int }
	 */
	private function enrich_stubs( array $stub_asins ): array {
		$result = array(
			'attempted' => 0,
			'enriched'  => 0,
			'failed'    => 0,
		);

		// Check if a real API is available (not zero-API mode).
		try {
			$client = ApiClientFactory::create();
		} catch ( \Throwable $e ) {
			return $result;
		}

		if ( null === $client || 'zero' === $client->get_type() ) {
			return $result;
		}

		$cache = new ProductCache();

		foreach ( $stub_asins as $mp => $asins ) {
			$asins   = \array_unique( $asins );
			$batches = \array_chunk( $asins, 10 );

			foreach ( $batches as $batch ) {
				$result['attempted'] += \count( $batch );

				try {
					$api_results = $client->get_items( $batch, $mp );
				} catch ( \Throwable $e ) {
					$result['failed'] += \count( $batch );
					continue;
				}

				if ( empty( $api_results ) || ! \is_array( $api_results ) ) {
					$result['failed'] += \count( $batch );
					continue;
				}

				foreach ( $batch as $asin ) {
					if ( isset( $api_results[ $asin ] ) && $api_results[ $asin ] instanceof Product ) {
						$cache->set( $api_results[ $asin ] );
						++$result['enriched'];
					} else {
						++$result['failed'];
					}
				}
			}
		}

		return $result;
	}

	/**
	 * Get the partner tag for a marketplace.
	 *
	 * Reads from the JSON-encoded per-marketplace tags option,
	 * falling back to the default PA-API partner tag.
	 *
	 * @param string $marketplace Marketplace code.
	 * @return string Partner tag or empty string.
	 */
	private function get_partner_tag( string $marketplace ): string {
		$tags_json = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );

		if ( '' !== $tags_json ) {
			$tags = \json_decode( $tags_json, true );
			if ( \is_array( $tags ) && ! empty( $tags[ $marketplace ] ) ) {
				return $tags[ $marketplace ];
			}
		}

		return \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );
	}

	/**
	 * Render result notices after an import redirect.
	 *
	 * @return void
	 */
	private function render_result_notices(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display of import result counts.
		if ( ! isset( $_GET['imported'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display.
		$created  = isset( $_GET['created'] ) ? \absint( $_GET['created'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display.
		$enriched = isset( $_GET['enriched'] ) ? \absint( $_GET['enriched'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display.
		$skipped  = isset( $_GET['skipped'] ) ? \absint( $_GET['skipped'] ) : 0;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display.
		$invalid  = isset( $_GET['invalid'] ) ? \absint( $_GET['invalid'] ) : 0;

		$total = $created + $skipped + $invalid;

		if ( 0 === $total ) {
			echo '<div class="notice notice-warning is-dismissible"><p>';
			echo \esc_html__( 'No valid ASINs or URLs found in the input.', 'frumbik-affiliate-hub' );
			echo '</p></div>';
			return;
		}

		// Success notice.
		if ( $created > 0 ) {
			echo '<div class="notice notice-success is-dismissible"><p>';
			echo \esc_html(
				sprintf(
					/* translators: %d: number of products created */
					\_n(
						'%d product imported successfully.',
						'%d products imported successfully.',
						$created,
						'frumbik-affiliate-hub'
					),
					$created
				)
			);

			if ( $enriched > 0 ) {
				echo ' ';
				echo \esc_html(
					sprintf(
						/* translators: %d: number of products enriched via API */
						\_n(
							'%d was enriched with API data.',
							'%d were enriched with API data.',
							$enriched,
							'frumbik-affiliate-hub'
						),
						$enriched
					)
				);
			}

			echo '</p></div>';
		}

		// Skipped notice.
		if ( $skipped > 0 ) {
			echo '<div class="notice notice-info is-dismissible"><p>';
			echo \esc_html(
				sprintf(
					/* translators: %d: number of products skipped (already exist) */
					\_n(
						'%d product was skipped (already exists).',
						'%d products were skipped (already exist).',
						$skipped,
						'frumbik-affiliate-hub'
					),
					$skipped
				)
			);
			echo '</p></div>';
		}

		// Invalid notice.
		if ( $invalid > 0 ) {
			echo '<div class="notice notice-warning is-dismissible"><p>';
			echo \esc_html(
				sprintf(
					/* translators: %d: number of invalid lines */
					\_n(
						'%d line could not be parsed as a valid ASIN or Amazon URL.',
						'%d lines could not be parsed as valid ASINs or Amazon URLs.',
						$invalid,
						'frumbik-affiliate-hub'
					),
					$invalid
				)
			);
			echo '</p></div>';
		}
	}

	/**
	 * Enqueue inline CSS for the bulk import page.
	 *
	 * @param string $hook The current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook ): void {
		if ( '' === $this->hook_suffix || $hook !== $this->hook_suffix ) {
			return;
		}

		$css = '
			#bulk_asins {
				font-family: monospace;
				font-size: 13px;
				line-height: 1.6;
			}
			.afh-bulk-import-results .notice {
				margin-left: 0;
			}
		';

		\wp_add_inline_style( 'wp-admin', $css );
	}
}
