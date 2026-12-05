<?php
/**
 * Compliance Audit Admin Page
 *
 * Admin interface for reviewing Amazon TOS compliance status,
 * viewing violations, and triggering manual compliance audits.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Admin
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Admin;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Compliance Audit dashboard page in WP Admin.
 */
class ComplianceAuditPage {

	/**
	 * Admin page hook suffix.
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
		\add_action( 'wp_ajax_frumbik_amazon_run_audit', array( $this, 'ajax_run_audit' ) );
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
			\__( 'Amazon Compliance', 'frumbik-affiliate-hub' ),
			\__( 'Amazon Compliance', 'frumbik-affiliate-hub' ),
			'manage_options',
			'frumbik-amazon-compliance',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Render the compliance audit dashboard.
	 *
	 * @return void
	 */
	public function render_page(): void {
		$audit_data = $this->get_audit_data();

		echo '<div class="wrap">';
		echo '<h1>' . \esc_html__( 'Amazon Compliance Audit', 'frumbik-affiliate-hub' ) . '</h1>';

		// --- Summary Card ---
		$this->render_summary_card( $audit_data );

		// --- Refresh Stats Card ---
		$this->render_refresh_stats_card( $audit_data );

		// --- Violations Table ---
		$this->render_violations_table( $audit_data['violations'] );

		// --- Actions ---
		$this->render_actions();

		echo '</div>';
	}

	/**
	 * Render the summary statistics card.
	 *
	 * @param array $audit_data Audit data array.
	 * @return void
	 */
	private function render_summary_card( array $audit_data ): void {
		$total_posts     = $audit_data['total_posts_with_products'];
		$violations      = \count( $audit_data['violations'] );
		$compliant_posts = \max( 0, $total_posts - $violations );
		$score           = $total_posts > 0 ? \round( ( $compliant_posts / $total_posts ) * 100, 1 ) : 100.0;
		$last_audit      = $audit_data['last_audit'];

		echo '<div class="card" style="max-width: 800px; margin-bottom: 20px;">';
		echo '<h2>' . \esc_html__( 'Compliance Summary', 'frumbik-affiliate-hub' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';

		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Last Audit', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>';
		if ( $last_audit ) {
			echo \esc_html( \mysql2date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), $last_audit ) );
		} else {
			echo '<em>' . \esc_html__( 'Never', 'frumbik-affiliate-hub' ) . '</em>';
		}
		echo '</td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Posts with Amazon Products', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>' . \esc_html( (string) $total_posts ) . '</td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Violations', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>';
		if ( $violations > 0 ) {
			echo '<span style="color: #d63638; font-weight: 600;">' . \esc_html( (string) $violations ) . '</span>';
		} else {
			echo '<span style="color: #00a32a; font-weight: 600;">' . \esc_html__( '0', 'frumbik-affiliate-hub' ) . '</span>';
		}
		echo '</td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Compliance Score', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>';
		$score_color = $score >= 90.0 ? '#00a32a' : ( $score >= 70.0 ? '#dba617' : '#d63638' );
		echo '<strong style="color: ' . \esc_attr( $score_color ) . '; font-size: 1.2em;">' . \esc_html( $score . '%' ) . '</strong>';
		echo '</td>';
		echo '</tr>';

		echo '</table>';
		echo '</div>';
	}

	/**
	 * Render refresh/cache statistics card.
	 *
	 * @param array $audit_data Audit data array.
	 * @return void
	 */
	private function render_refresh_stats_card( array $audit_data ): void {
		echo '<div class="card" style="max-width: 800px; margin-bottom: 20px;">';
		echo '<h2>' . \esc_html__( 'Refresh Stats', 'frumbik-affiliate-hub' ) . '</h2>';
		echo '<table class="form-table" role="presentation">';

		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Products Refreshed Today', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>' . \esc_html( (string) $audit_data['refreshed_today'] ) . '</td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Stale Products (>24h)', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>' . \esc_html( (string) $audit_data['stale_count'] ) . '</td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Expired Products (>48h)', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>' . \esc_html( (string) $audit_data['expired_count'] ) . '</td>';
		echo '</tr>';

		echo '<tr>';
		echo '<th scope="row">' . \esc_html__( 'Total Active Products', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<td>' . \esc_html( (string) $audit_data['total_products'] ) . '</td>';
		echo '</tr>';

		echo '</table>';
		echo '</div>';
	}

	/**
	 * Render the violations table.
	 *
	 * @param array $violations Array of violation objects.
	 * @return void
	 */
	private function render_violations_table( array $violations ): void {
		echo '<h2>' . \esc_html__( 'Violations', 'frumbik-affiliate-hub' ) . '</h2>';

		if ( empty( $violations ) ) {
			echo '<div class="notice notice-success inline"><p>';
			echo \esc_html__( 'No compliance violations detected. All Amazon product content is compliant.', 'frumbik-affiliate-hub' );
			echo '</p></div>';
			return;
		}

		echo '<table class="wp-list-table widefat fixed striped" style="max-width: 1000px;">';
		echo '<thead><tr>';
		echo '<th scope="col" class="manage-column column-primary">' . \esc_html__( 'Post', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column">' . \esc_html__( 'Violation', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column">' . \esc_html__( 'Severity', 'frumbik-affiliate-hub' ) . '</th>';
		echo '<th scope="col" class="manage-column">' . \esc_html__( 'Details', 'frumbik-affiliate-hub' ) . '</th>';
		echo '</tr></thead>';
		echo '<tbody>';

		foreach ( $violations as $violation ) {
			$severity_class = 'CRITICAL' === $violation['severity'] ? 'color: #d63638; font-weight: 600;' : 'color: #dba617; font-weight: 600;';
			$edit_url       = \get_edit_post_link( $violation['post_id'] );
			$post_title     = $violation['post_title'];

			echo '<tr>';

			// Post title (linked to editor).
			echo '<td class="column-primary">';
			if ( $edit_url ) {
				echo '<a href="' . \esc_url( $edit_url ) . '">' . \esc_html( $post_title ) . '</a>';
			} else {
				echo \esc_html( $post_title );
			}
			echo '</td>';

			// Violation type.
			echo '<td>' . \esc_html( $this->get_violation_label( $violation['type'] ) ) . '</td>';

			// Severity badge.
			echo '<td><span style="' . \esc_attr( $severity_class ) . '">' . \esc_html( $violation['severity'] ) . '</span></td>';

			// Details.
			echo '<td>' . \esc_html( $violation['details'] ) . '</td>';

			echo '</tr>';
		}

		echo '</tbody></table>';
	}

	/**
	 * Render the action buttons.
	 *
	 * @return void
	 */
	private function render_actions(): void {
		echo '<div style="margin-top: 20px;">';

		echo '<button type="button" class="button button-primary" id="afh-run-audit">';
		echo \esc_html__( 'Run Compliance Audit Now', 'frumbik-affiliate-hub' );
		echo '</button> ';

		echo '<button type="button" class="button" id="afh-clear-cache">';
		echo \esc_html__( 'Clear Product Cache', 'frumbik-affiliate-hub' );
		echo '</button>';

		echo '<span id="afh-audit-status" role="status" aria-live="polite" style="margin-left: 15px; display: none;"></span>';

		echo '</div>';
	}

	/**
	 * AJAX handler: run a compliance audit.
	 *
	 * @return void
	 */
	public function ajax_run_audit(): void {
		\check_ajax_referer( 'frumbik_compliance_audit_nonce', 'nonce' );

		if ( ! \current_user_can( 'manage_options' ) ) {
			\wp_send_json_error(
				array( 'message' => \__( 'Permission denied.', 'frumbik-affiliate-hub' ) ),
				403
			);
		}

		// Handle "Clear Cache" request.
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified above via check_ajax_referer.
		$clear_cache = isset( $_POST['clear_cache'] ) ? \sanitize_text_field( \wp_unslash( $_POST['clear_cache'] ) ) : '';
		if ( '1' === $clear_cache ) {
			$product_cache = new \Frumbik\AffiliateHub\Modules\AmazonProducts\Cache\ProductCache();
			$product_cache->flush_all();
		}

		// Run the audit and return fresh results.
		$audit_data = $this->get_audit_data();

		// Record the audit timestamp.
		\update_option( 'frumbik_amazon_last_compliance_audit', \gmdate( 'Y-m-d H:i:s' ), false );

		$violations     = $audit_data['violations'];
		$total_posts    = $audit_data['total_posts_with_products'];
		$compliant_posts = \max( 0, $total_posts - \count( $violations ) );
		$score          = $total_posts > 0 ? \round( ( $compliant_posts / $total_posts ) * 100, 1 ) : 100.0;

		\wp_send_json_success( array(
			'violations_count' => \count( $violations ),
			'total_posts'      => $total_posts,
			'score'            => $score,
			'message'          => \sprintf(
				/* translators: 1: compliance score percentage, 2: number of violations */
				\__( 'Audit complete. Compliance score: %1$s%%. Violations found: %2$d.', 'frumbik-affiliate-hub' ),
				$score,
				\count( $violations )
			),
		) );
	}

	/**
	 * Enqueue admin assets on the compliance audit page only.
	 *
	 * @param string $hook_suffix Current admin page hook suffix.
	 * @return void
	 */
	public function enqueue_assets( string $hook_suffix ): void {
		if ( '' === $this->hook_suffix || $hook_suffix !== $this->hook_suffix ) {
			return;
		}

		// Inline JS for audit and clear cache buttons.
		$js = '
			(function() {
				"use strict";

				document.addEventListener("DOMContentLoaded", function() {
					var auditBtn = document.getElementById("afh-run-audit");
					var clearBtn = document.getElementById("afh-clear-cache");
					var statusEl = document.getElementById("afh-audit-status");

					if (auditBtn) {
						auditBtn.addEventListener("click", function() {
							auditBtn.disabled = true;
							statusEl.style.display = "inline";
							statusEl.textContent = ' . \wp_json_encode( \__( 'Running audit...', 'frumbik-affiliate-hub' ) ) . ';

							var data = new FormData();
							data.append("action", "frumbik_amazon_run_audit");
							data.append("nonce", ' . \wp_json_encode( \wp_create_nonce( 'frumbik_compliance_audit_nonce' ) ) . ');

							fetch(ajaxurl, { method: "POST", body: data, credentials: "same-origin" })
								.then(function(r) { return r.json(); })
								.then(function(resp) {
									if (resp.success) {
										statusEl.textContent = resp.data.message;
										statusEl.style.color = "#00a32a";
										setTimeout(function() { location.reload(); }, 1500);
									} else {
										statusEl.textContent = resp.data && resp.data.message ? resp.data.message : ' . \wp_json_encode( \__( 'Audit failed.', 'frumbik-affiliate-hub' ) ) . ';
										statusEl.style.color = "#d63638";
									}
									auditBtn.disabled = false;
								})
								.catch(function() {
									statusEl.textContent = ' . \wp_json_encode( \__( 'Network error.', 'frumbik-affiliate-hub' ) ) . ';
									statusEl.style.color = "#d63638";
									auditBtn.disabled = false;
								});
						});
					}

					if (clearBtn) {
						clearBtn.addEventListener("click", function() {
							if (!confirm(' . \wp_json_encode( \__( 'Are you sure? This will clear all cached product data and force a re-fetch.', 'frumbik-affiliate-hub' ) ) . ')) {
								return;
							}
							clearBtn.disabled = true;
							statusEl.style.display = "inline";
							statusEl.textContent = ' . \wp_json_encode( \__( 'Clearing cache...', 'frumbik-affiliate-hub' ) ) . ';

							var data = new FormData();
							data.append("action", "frumbik_amazon_run_audit");
							data.append("nonce", ' . \wp_json_encode( \wp_create_nonce( 'frumbik_compliance_audit_nonce' ) ) . ');
							data.append("clear_cache", "1");

							fetch(ajaxurl, { method: "POST", body: data, credentials: "same-origin" })
								.then(function(r) { return r.json(); })
								.then(function(resp) {
									statusEl.textContent = ' . \wp_json_encode( \__( 'Cache cleared.', 'frumbik-affiliate-hub' ) ) . ';
									statusEl.style.color = "#00a32a";
									clearBtn.disabled = false;
								})
								.catch(function() {
									statusEl.textContent = ' . \wp_json_encode( \__( 'Network error.', 'frumbik-affiliate-hub' ) ) . ';
									statusEl.style.color = "#d63638";
									clearBtn.disabled = false;
								});
						});
					}
				});
			})();
		';

		\wp_add_inline_script( 'jquery-core', $js, 'after' );
	}

	/**
	 * Gather all compliance audit data from the database.
	 *
	 * @return array{
	 *     last_audit: string|null,
	 *     total_posts_with_products: int,
	 *     total_products: int,
	 *     stale_count: int,
	 *     expired_count: int,
	 *     refreshed_today: int,
	 *     violations: array
	 * }
	 */
	private function get_audit_data(): array {
		global $wpdb;

		$t_products      = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$t_post_products = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;

		$last_audit = \get_option( 'frumbik_amazon_last_compliance_audit', null );

		// Total distinct posts with Amazon products.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit page, fresh data required.
		$total_posts = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(DISTINCT post_id) FROM %i',
				$t_post_products
			)
		);

		// Total active products.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit page, fresh data required.
		$total_products = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE is_active = 1',
				$t_products
			)
		);

		// Stale products: last_api_fetch between 24h and 48h ago, non-manual.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit page, fresh data required.
		$stale_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE is_active = 1 AND is_manual = 0 AND last_api_fetch IS NOT NULL AND last_api_fetch < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR) AND last_api_fetch >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 48 HOUR)',
				$t_products
			)
		);

		// Expired products: last_api_fetch older than 48h, non-manual.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit page, fresh data required.
		$expired_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE is_active = 1 AND is_manual = 0 AND (last_api_fetch IS NULL OR last_api_fetch < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 48 HOUR))',
				$t_products
			)
		);

		// Products refreshed today.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit page, fresh data required.
		$refreshed_today = (int) $wpdb->get_var(
			$wpdb->prepare(
				'SELECT COUNT(*) FROM %i WHERE last_api_fetch >= UTC_DATE()',
				$t_products
			)
		);

		// Build violations list.
		$violations = $this->detect_violations( $t_products, $t_post_products );

		return array(
			'last_audit'                => $last_audit,
			'total_posts_with_products' => $total_posts,
			'total_products'            => $total_products,
			'stale_count'               => $stale_count,
			'expired_count'             => $expired_count,
			'refreshed_today'           => $refreshed_today,
			'violations'                => $violations,
		);
	}

	/**
	 * Detect all compliance violations across posts and products.
	 *
	 * @param string $t_products      Products table name (prefixed).
	 * @param string $t_post_products Post-products table name (prefixed).
	 * @return array Array of violation arrays with keys: post_id, post_title, type, severity, details.
	 */
	private function detect_violations( string $t_products, string $t_post_products ): array {
		global $wpdb;

		$violations = array();

		// --- Stale Price violations (WARNING) ---
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit, fresh data required.
		$stale_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DISTINCT pp.post_id, p.asin, p.marketplace, p.last_api_fetch
				FROM %i AS pp
				INNER JOIN %i AS p ON pp.product_id = p.id
				WHERE p.is_active = 1
				AND p.is_manual = 0
				AND p.last_api_fetch IS NOT NULL
				AND p.last_api_fetch < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
				AND p.last_api_fetch >= DATE_SUB(UTC_TIMESTAMP(), INTERVAL 48 HOUR)
				LIMIT 100',
				$t_post_products,
				$t_products
			)
		);

		if ( $stale_rows ) {
			foreach ( $stale_rows as $row ) {
				$post_title = \get_the_title( $row->post_id );
				if ( '' === $post_title ) {
					continue;
				}
				$violations[] = array(
					'post_id'    => (int) $row->post_id,
					'post_title' => $post_title,
					'type'       => 'stale_price',
					'severity'   => 'WARNING',
					'details'    => \sprintf(
						/* translators: 1: ASIN, 2: marketplace, 3: last fetch time */
						\__( 'Product %1$s (%2$s) last updated: %3$s', 'frumbik-affiliate-hub' ),
						$row->asin,
						$row->marketplace,
						\mysql2date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), $row->last_api_fetch )
					),
				);
			}
		}

		// --- Expired Price violations (CRITICAL) ---
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit, fresh data required.
		$expired_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DISTINCT pp.post_id, p.asin, p.marketplace, p.last_api_fetch
				FROM %i AS pp
				INNER JOIN %i AS p ON pp.product_id = p.id
				WHERE p.is_active = 1
				AND p.is_manual = 0
				AND (p.last_api_fetch IS NULL OR p.last_api_fetch < DATE_SUB(UTC_TIMESTAMP(), INTERVAL 48 HOUR))
				LIMIT 100',
				$t_post_products,
				$t_products
			)
		);

		if ( $expired_rows ) {
			foreach ( $expired_rows as $row ) {
				$post_title = \get_the_title( $row->post_id );
				if ( '' === $post_title ) {
					continue;
				}
				$last_fetch = $row->last_api_fetch
					? \mysql2date( \get_option( 'date_format' ) . ' ' . \get_option( 'time_format' ), $row->last_api_fetch )
					: \__( 'never', 'frumbik-affiliate-hub' );

				$violations[] = array(
					'post_id'    => (int) $row->post_id,
					'post_title' => $post_title,
					'type'       => 'expired_price',
					'severity'   => 'CRITICAL',
					'details'    => \sprintf(
						/* translators: 1: ASIN, 2: marketplace, 3: last fetch time or 'never' */
						\__( 'Product %1$s (%2$s) price expired. Last updated: %3$s', 'frumbik-affiliate-hub' ),
						$row->asin,
						$row->marketplace,
						$last_fetch
					),
				);
			}
		}

		// --- Missing Disclaimer violations (WARNING) ---
		// Check published posts that have Amazon products but no disclaimer.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit, fresh data required.
		$post_ids_with_products = $wpdb->get_col(
			$wpdb->prepare(
				'SELECT DISTINCT pp.post_id
				FROM %i AS pp
				INNER JOIN %i AS posts ON pp.post_id = posts.ID
				WHERE posts.post_status = %s
				LIMIT 200',
				$t_post_products,
				$wpdb->posts,
				'publish'
			)
		);

		if ( $post_ids_with_products ) {
			$disclaimer_manager = new \Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance\DisclaimerManager();
			$settings = $disclaimer_manager->get_settings();

			foreach ( $post_ids_with_products as $post_id ) {
				$post_id = (int) $post_id;
				$post    = \get_post( $post_id );
				if ( ! $post ) {
					continue;
				}

				// Check the rendered content for existing disclaimer.
				$content = $post->post_content;
				if ( ! $disclaimer_manager->has_disclaimer( $content ) && ! $settings['auto_disclaimer'] ) {
					$violations[] = array(
						'post_id'    => $post_id,
						'post_title' => \get_the_title( $post_id ),
						'type'       => 'missing_disclaimer',
						'severity'   => 'WARNING',
						'details'    => \__( 'Post contains Amazon products but no affiliate disclosure. Auto-disclaimer is disabled.', 'frumbik-affiliate-hub' ),
					);
				}
			}
		}

		// --- Missing Partner Tag violations (WARNING) ---
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit, fresh data required.
		$missing_tag_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DISTINCT pp.post_id, p.asin, p.marketplace, p.affiliate_url
				FROM %i AS pp
				INNER JOIN %i AS p ON pp.product_id = p.id
				WHERE p.is_active = 1
				AND p.affiliate_url IS NOT NULL
				AND p.affiliate_url != %s
				AND p.affiliate_url NOT LIKE %s
				LIMIT 100',
				$t_post_products,
				$t_products,
				'',
				'%tag=%'
			)
		);

		if ( $missing_tag_rows ) {
			foreach ( $missing_tag_rows as $row ) {
				$post_title = \get_the_title( $row->post_id );
				if ( '' === $post_title ) {
					continue;
				}
				$violations[] = array(
					'post_id'    => (int) $row->post_id,
					'post_title' => $post_title,
					'type'       => 'missing_tag',
					'severity'   => 'WARNING',
					'details'    => \sprintf(
						/* translators: 1: ASIN, 2: marketplace */
						\__( 'Product %1$s (%2$s) Amazon link is missing a partner tag.', 'frumbik-affiliate-hub' ),
						$row->asin,
						$row->marketplace
					),
				);
			}
		}

		// --- Cloaked Link violations (CRITICAL) ---
		// Check if any affiliate URLs route through /go/ instead of directly to Amazon.
		$link_prefix = \get_option( Constants::OPTION_LINK_PREFIX, 'go' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Admin audit, fresh data required.
		$cloaked_rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT DISTINCT pp.post_id, p.asin, p.marketplace, p.affiliate_url
				FROM %i AS pp
				INNER JOIN %i AS p ON pp.product_id = p.id
				WHERE p.is_active = 1
				AND p.affiliate_url IS NOT NULL
				AND p.affiliate_url LIKE %s
				LIMIT 100',
				$t_post_products,
				$t_products,
				'%/' . $wpdb->esc_like( $link_prefix ) . '/%'
			)
		);

		if ( $cloaked_rows ) {
			foreach ( $cloaked_rows as $row ) {
				$post_title = \get_the_title( $row->post_id );
				if ( '' === $post_title ) {
					continue;
				}
				$violations[] = array(
					'post_id'    => (int) $row->post_id,
					'post_title' => $post_title,
					'type'       => 'cloaked_link',
					'severity'   => 'CRITICAL',
					'details'    => \sprintf(
						/* translators: 1: ASIN, 2: marketplace */
						\__( 'Product %1$s (%2$s) uses a cloaked redirect instead of a direct Amazon link. This violates Amazon TOS.', 'frumbik-affiliate-hub' ),
						$row->asin,
						$row->marketplace
					),
				);
			}
		}

		return $violations;
	}

	/**
	 * Get a human-readable label for a violation type.
	 *
	 * @param string $type Violation type key.
	 * @return string Translated label.
	 */
	private function get_violation_label( string $type ): string {
		$labels = array(
			'stale_price'        => \__( 'Stale Price', 'frumbik-affiliate-hub' ),
			'expired_price'      => \__( 'Expired Price', 'frumbik-affiliate-hub' ),
			'cloaked_link'       => \__( 'Cloaked Link', 'frumbik-affiliate-hub' ),
			'missing_disclaimer' => \__( 'Missing Disclaimer', 'frumbik-affiliate-hub' ),
			'missing_tag'        => \__( 'Missing Partner Tag', 'frumbik-affiliate-hub' ),
		);

		return $labels[ $type ] ?? $type;
	}
}
