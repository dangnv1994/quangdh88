<?php
/**
 * Amazon TOS Compliance Engine
 *
 * Orchestrates all compliance sub-components: price freshness, disclaimer insertion,
 * and link transparency. Runs daily audits via WP-Cron and handles automated data cleanup.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Compliance
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;
use Frumbik\AffiliateHub\Modules\AmazonProducts\DB;

class TosComplianceEngine {

	/**
	 * Cron hook for the daily compliance audit.
	 *
	 * @var string
	 */
	const CRON_HOOK_COMPLIANCE_AUDIT = 'frumbik_amazon_compliance_audit';

	/**
	 * Cron hook for the daily data cleanup.
	 *
	 * @var string
	 */
	const CRON_HOOK_DATA_CLEANUP = 'frumbik_amazon_data_cleanup';

	/**
	 * Transient key for the compliance audit lock (prevents overlapping runs).
	 *
	 * @var string
	 */
	private const LOCK_TRANSIENT = 'frumbik_compliance_audit_lock';

	/**
	 * Lock duration in seconds (30 minutes).
	 *
	 * @var int
	 */
	private const LOCK_DURATION = 1800;

	/**
	 * Transient key for storing violations found during audit.
	 *
	 * @var string
	 */
	private const VIOLATIONS_TRANSIENT = 'frumbik_compliance_violations';

	/**
	 * Option key for storing the last audit timestamp.
	 *
	 * @var string
	 */
	private const OPTION_LAST_AUDIT = 'frumbik_amazon_last_compliance_audit';

	/**
	 * Number of posts to process per cron run.
	 *
	 * @var int
	 */
	private const BATCH_SIZE = 50;

	/**
	 * Days of inactivity before a product is deactivated.
	 *
	 * @var int
	 */
	private const INACTIVE_DAYS = 90;

	/**
	 * Price freshness guard sub-component.
	 *
	 * @var PriceFreshnessGuard
	 */
	private PriceFreshnessGuard $freshness_guard;

	/**
	 * Disclaimer manager sub-component.
	 *
	 * @var DisclaimerManager
	 */
	private DisclaimerManager $disclaimer_manager;

	/**
	 * Link transparency sub-component.
	 *
	 * @var LinkTransparency
	 */
	private LinkTransparency $link_transparency;

	/**
	 * Constructor.
	 *
	 * @param PriceFreshnessGuard $freshness_guard    Price freshness guard.
	 * @param DisclaimerManager   $disclaimer_manager Disclaimer manager.
	 * @param LinkTransparency    $link_transparency  Link transparency checker.
	 */
	public function __construct(
		PriceFreshnessGuard $freshness_guard,
		DisclaimerManager $disclaimer_manager,
		LinkTransparency $link_transparency
	) {
		$this->freshness_guard    = $freshness_guard;
		$this->disclaimer_manager = $disclaimer_manager;
		$this->link_transparency  = $link_transparency;
	}

	/**
	 * Initialize all compliance sub-components and register cron hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		// Initialize sub-components (they register their own content filters).
		$this->freshness_guard->init();
		$this->disclaimer_manager->init();
		$this->link_transparency->init();

		// Register cron callbacks.
		\add_action( self::CRON_HOOK_COMPLIANCE_AUDIT, array( $this, 'run_compliance_audit' ) );
		\add_action( self::CRON_HOOK_DATA_CLEANUP, array( $this, 'run_data_cleanup' ) );

		// Schedule crons if not already scheduled.
		$this->schedule_crons();
	}

	/**
	 * Schedule daily cron events for audit and cleanup.
	 *
	 * @return void
	 */
	public function schedule_crons(): void {
		if ( ! \wp_next_scheduled( self::CRON_HOOK_COMPLIANCE_AUDIT ) ) {
			\wp_schedule_event( time(), 'daily', self::CRON_HOOK_COMPLIANCE_AUDIT );
		}

		if ( ! \wp_next_scheduled( self::CRON_HOOK_DATA_CLEANUP ) ) {
			\wp_schedule_event( time(), 'daily', self::CRON_HOOK_DATA_CLEANUP );
		}
	}

	/**
	 * Unschedule all compliance cron events.
	 *
	 * Called during plugin deactivation.
	 *
	 * @return void
	 */
	public function unschedule_crons(): void {
		\wp_clear_scheduled_hook( self::CRON_HOOK_COMPLIANCE_AUDIT );
		\wp_clear_scheduled_hook( self::CRON_HOOK_DATA_CLEANUP );
	}

	/**
	 * Run the compliance audit (cron callback).
	 *
	 * Scans posts containing Amazon products for TOS violations:
	 * - Stale/expired prices
	 * - Cloaked Amazon links
	 * - Missing affiliate disclaimers
	 *
	 * Uses a transient lock to prevent overlapping runs.
	 *
	 * @return void
	 */
	public function run_compliance_audit(): void {
		// Acquire lock atomically to prevent overlapping runs.
		$lock_value = \gmdate( 'Y-m-d H:i:s' ) . '_' . \wp_rand();
		$acquired   = \wp_cache_add( self::LOCK_TRANSIENT, $lock_value, '', self::LOCK_DURATION );
		if ( ! $acquired && false !== \get_transient( self::LOCK_TRANSIENT ) ) {
			return;
		}
		\set_transient( self::LOCK_TRANSIENT, $lock_value, self::LOCK_DURATION );

		try {
			$post_ids = $this->get_posts_with_amazon_products();

			if ( empty( $post_ids ) ) {
				$this->store_audit_results( array() );
				\delete_option( 'frumbik_amazon_audit_cursor' );
				return;
			}

			// Batch process posts with a persistent cursor: the old
			// array_slice(..., 0, BATCH_SIZE) audited the SAME first 50 posts
			// on every run — sites with more posts were never fully audited.
			$cursor = (int) \get_option( 'frumbik_amazon_audit_cursor', 0 );
			if ( $cursor >= count( $post_ids ) ) {
				$cursor = 0; // Full pass finished — start over.
			}

			$batch      = array_slice( $post_ids, $cursor, self::BATCH_SIZE );
			$violations = array();

			foreach ( $batch as $post_id ) {
				$post_violations = $this->audit_post( (int) $post_id );

				if ( ! empty( $post_violations ) ) {
					$violations[ $post_id ] = $post_violations;
				}
			}

			// Merge with results of previous batches of the same pass so the
			// report keeps violations found across the whole site; a fresh
			// pass (cursor 0) starts a clean slate.
			$this->store_audit_results( $violations, 0 !== $cursor );

			\update_option( 'frumbik_amazon_audit_cursor', $cursor + count( $batch ), false );
		} finally {
			// Always release the lock.
			\wp_cache_delete( self::LOCK_TRANSIENT );
			\delete_transient( self::LOCK_TRANSIENT );
		}
	}

	/**
	 * Audit a single post for TOS compliance violations.
	 *
	 * @param int $post_id WordPress post ID.
	 * @return array Array of violation descriptions (empty if compliant).
	 */
	public function audit_post( int $post_id ): array {
		$post = \get_post( $post_id );

		if ( ! $post || empty( $post->post_content ) ) {
			return array();
		}

		$violations = array();
		$content    = $post->post_content;

		// 1. Check for stale prices.
		$stale_products = $this->check_stale_prices( $post_id );
		if ( ! empty( $stale_products ) ) {
			$violations[] = array(
				'type'    => 'stale_price',
				'message' => sprintf(
					/* translators: %d: number of products with stale prices */
					\__( '%d product(s) with stale or expired prices.', 'frumbik-affiliate-hub' ),
					count( $stale_products )
				),
				'details' => $stale_products,
			);
		}

		// 2. Check for cloaked Amazon links.
		$link_scan = $this->link_transparency->scan_content( $content );
		if ( ! empty( $link_scan['cloaked'] ) ) {
			$violations[] = array(
				'type'    => 'cloaked_link',
				'message' => sprintf(
					/* translators: %d: number of cloaked links */
					\__( '%d cloaked Amazon link(s) detected (TOS violation).', 'frumbik-affiliate-hub' ),
					count( $link_scan['cloaked'] )
				),
				'details' => $link_scan['cloaked'],
			);
		}

		// 3. Check for Amazon links missing partner tag.
		if ( ! empty( $link_scan['missing_tag'] ) ) {
			$violations[] = array(
				'type'    => 'missing_tag',
				'message' => sprintf(
					/* translators: %d: number of links missing partner tag */
					\__( '%d Amazon link(s) missing partner tag.', 'frumbik-affiliate-hub' ),
					count( $link_scan['missing_tag'] )
				),
				'details' => $link_scan['missing_tag'],
			);
		}

		// 4. Check for missing disclaimer. Skip entirely when the automatic
		// disclaimer is enabled — it is injected on render via the_content,
		// so the raw post_content legitimately has none (the old check
		// produced false "missing disclaimer" violations for every post).
		$auto_disclaimer = ( '1' === \get_option( Constants::OPTION_AMAZON_AUTO_DISCLAIMER, '1' ) );

		if ( ! $auto_disclaimer && ! $this->disclaimer_manager->has_disclaimer( $content ) ) {
			// Only flag if the post actually has Amazon content.
			$has_amazon_content = $this->post_has_amazon_content( $content );

			if ( $has_amazon_content ) {
				$violations[] = array(
					'type'    => 'missing_disclaimer',
					'message' => \__( 'Amazon affiliate disclaimer is missing.', 'frumbik-affiliate-hub' ),
					'details' => array(),
				);
			}
		}

		return $violations;
	}

	/**
	 * Run the data cleanup (cron callback).
	 *
	 * Performs scheduled maintenance:
	 * - API log cleanup (30 days)
	 * - Price history cleanup (90 days)
	 * - Click data cleanup (90 days)
	 * - Deactivate products not displayed in 90 days
	 * - Delete inactive products older than 90 days
	 *
	 * @return void
	 */
	public function run_data_cleanup(): void {
		// 1. Cleanup API log (30-day retention).
		DB::cleanup_api_log();

		// 2. Cleanup price history (90-day retention).
		DB::cleanup_price_history();

		// 3. Cleanup clicks (90-day retention).
		if ( method_exists( DB::class, 'cleanup_clicks' ) ) {
			DB::cleanup_clicks();
		}

		// 4. Deactivate products not displayed in 90 days.
		$this->deactivate_unused_products();

		// 5. Delete inactive products older than 90 days.
		$this->delete_old_inactive_products();
	}

	/**
	 * Get the compliance report from the last audit.
	 *
	 * @return array{
	 *     last_audit: string|null,
	 *     total_posts_scanned: int,
	 *     total_violations: int,
	 *     violations_by_type: array<string, int>,
	 *     posts_with_violations: array<int, array>
	 * }
	 */
	public function get_compliance_report(): array {
		$violations = \get_transient( self::VIOLATIONS_TRANSIENT );
		$last_audit = \get_option( self::OPTION_LAST_AUDIT, null );

		if ( ! is_array( $violations ) ) {
			$violations = array();
		}

		// Count violations by type.
		$by_type         = array();
		$total_violations = 0;

		foreach ( $violations as $post_violations ) {
			if ( ! is_array( $post_violations ) ) {
				continue;
			}
			foreach ( $post_violations as $violation ) {
				$type = $violation['type'] ?? 'unknown';

				if ( ! isset( $by_type[ $type ] ) ) {
					$by_type[ $type ] = 0;
				}

				++$by_type[ $type ];
				++$total_violations;
			}
		}

		return array(
			'last_audit'            => $last_audit,
			'total_posts_scanned'   => $this->count_posts_with_amazon_products(),
			'total_violations'      => $total_violations,
			'violations_by_type'    => $by_type,
			'posts_with_violations' => $violations,
		);
	}

	/**
	 * Get distinct post IDs from the amazon_post_products table.
	 *
	 * @return int[] Array of post IDs.
	 */
	private function get_posts_with_amazon_products(): array {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compliance audit: one-off scan of all posts with Amazon products.
		$results = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM %i ORDER BY post_id ASC",
				$table
			)
		);

		return is_array( $results ) ? array_map( 'intval', $results ) : array();
	}

	/**
	 * Count distinct posts with Amazon products.
	 *
	 * @return int
	 */
	private function count_posts_with_amazon_products(): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compliance report: count query.
		$count = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(DISTINCT post_id) FROM %i",
				$table
			)
		);

		return (int) $count;
	}

	/**
	 * Check for stale prices in products linked to a specific post.
	 *
	 * @param int $post_id WordPress post ID.
	 * @return array Array of ASINs with stale prices.
	 */
	private function check_stale_prices( int $post_id ): array {
		global $wpdb;

		$post_products_table = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;
		$products_table      = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// Find products linked to this post that have stale data (> 24 hours old).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compliance audit: stale price check.
		$stale = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT p.asin, p.marketplace, p.last_api_fetch, p.is_manual
				FROM %i AS pp
				INNER JOIN %i AS p ON pp.product_id = p.id
				WHERE pp.post_id = %d
					AND p.is_active = 1
					AND p.is_manual = 0
					AND (
						p.last_api_fetch IS NULL
						OR p.last_api_fetch < DATE_SUB(%s, INTERVAL 1 DAY)
					)",
				$post_products_table,
				$products_table,
				$post_id,
				\gmdate( 'Y-m-d H:i:s' )
			)
		);

		if ( ! is_array( $stale ) ) {
			return array();
		}

		$result = array();
		foreach ( $stale as $row ) {
			$result[] = $row->asin . ' (' . $row->marketplace . ')';
		}

		return $result;
	}

	/**
	 * Check if post content contains Amazon-related shortcodes or blocks.
	 *
	 * @param string $content Post content.
	 * @return bool True if Amazon content is detected.
	 */
	private function post_has_amazon_content( string $content ): bool {
		// Check for Amazon shortcodes.
		$shortcodes = array( 'afh_product', 'afh_product_link', 'afh_comparison', 'afh_bestsellers' );
		foreach ( $shortcodes as $shortcode ) {
			if ( \has_shortcode( $content, $shortcode ) ) {
				return true;
			}
		}

		// Check for Amazon blocks.
		if ( strpos( $content, 'frumbik-affiliate-hub/amazon-' ) !== false ) {
			return true;
		}

		// Check for Amazon domain mentions in link hrefs.
		foreach ( LinkTransparency::AMAZON_DOMAINS as $domain ) {
			if ( strpos( $content, $domain ) !== false ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Store audit results in a transient and update the last-audit timestamp.
	 *
	 * @param array $violations Violations keyed by post ID.
	 * @return void
	 */
	private function store_audit_results( array $violations, bool $merge = false ): void {
		// Cursor-based batches of the same pass accumulate into one report;
		// a fresh pass ($merge = false) starts over.
		if ( $merge ) {
			$existing = \get_transient( self::VIOLATIONS_TRANSIENT );
			if ( is_array( $existing ) ) {
				// New results win for posts audited again.
				$violations = $violations + $existing;
			}
		}

		// Store violations for 48 hours (until next audit replaces them).
		\set_transient( self::VIOLATIONS_TRANSIENT, $violations, 2 * DAY_IN_SECONDS );

		// Record audit timestamp.
		\update_option( self::OPTION_LAST_AUDIT, \gmdate( 'Y-m-d H:i:s' ), false );
	}

	/**
	 * Deactivate products that haven't been displayed in 90 days.
	 *
	 * Sets is_active = 0 for products with a last_displayed older than 90 days
	 * or products that have never been displayed.
	 *
	 * @return int Number of products deactivated.
	 */
	private function deactivate_unused_products(): int {
		global $wpdb;

		$table = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup: deactivate unused products.
		$updated = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i
				SET is_active = 0, updated_at = %s
				WHERE is_active = 1
					AND display_count = 0
					AND created_at < DATE_SUB(%s, INTERVAL %d DAY)",
				$table,
				\gmdate( 'Y-m-d H:i:s' ),
				\gmdate( 'Y-m-d H:i:s' ),
				self::INACTIVE_DAYS
			)
		);

		// Also deactivate products that were displayed but not recently.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup: deactivate stale displayed products.
		$updated2 = $wpdb->query(
			$wpdb->prepare(
				"UPDATE %i
				SET is_active = 0, updated_at = %s
				WHERE is_active = 1
					AND last_displayed IS NOT NULL
					AND last_displayed < DATE_SUB(%s, INTERVAL %d DAY)",
				$table,
				\gmdate( 'Y-m-d H:i:s' ),
				\gmdate( 'Y-m-d H:i:s' ),
				self::INACTIVE_DAYS
			)
		);

		return (int) $updated + (int) $updated2;
	}

	/**
	 * Delete inactive products that have been inactive for more than 90 days.
	 *
	 * Only deletes products that were deactivated (is_active = 0) and whose
	 * updated_at is older than 90 days.
	 *
	 * @return int Number of products deleted.
	 */
	private function delete_old_inactive_products(): int {
		global $wpdb;

		$table               = $wpdb->prefix . Constants::TABLE_AMAZON_PRODUCTS;
		$table_price_history = $wpdb->prefix . Constants::TABLE_AMAZON_PRICE_HISTORY;
		$table_post_products = $wpdb->prefix . Constants::TABLE_AMAZON_POST_PRODUCTS;
		$table_comp_items    = $wpdb->prefix . Constants::TABLE_AMAZON_COMPARISON_ITEMS;
		$table_clicks        = $wpdb->prefix . Constants::TABLE_AMAZON_CLICKS;
		$now                 = \gmdate( 'Y-m-d H:i:s' );

		// Get IDs of products to be deleted.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup: find old inactive products.
		$product_ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT id FROM %i
				WHERE is_active = 0
					AND updated_at < DATE_SUB(%s, INTERVAL %d DAY)",
				$table,
				$now,
				self::INACTIVE_DAYS
			)
		);

		if ( empty( $product_ids ) ) {
			return 0;
		}

		// W3: Use proper parameterized placeholders instead of interpolated intval'd IDs.
		$product_ids     = \array_map( 'intval', $product_ids );
		$ids_placeholder = \implode( ', ', \array_fill( 0, \count( $product_ids ), '%d' ) );

		// Clean up child table: price_history.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cascade cleanup before product deletion.
		$wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN clause, count matches array.
			$wpdb->prepare(
				"DELETE FROM %i WHERE product_id IN ($ids_placeholder)",
				$table_price_history,
				...$product_ids
			)
		);

		// Clean up child table: post_products.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cascade cleanup before product deletion.
		$wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN clause, count matches array.
			$wpdb->prepare(
				"DELETE FROM %i WHERE product_id IN ($ids_placeholder)",
				$table_post_products,
				...$product_ids
			)
		);

		// Clean up child table: comparison_items.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cascade cleanup before product deletion.
		$wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN clause, count matches array.
			$wpdb->prepare(
				"DELETE FROM %i WHERE product_id IN ($ids_placeholder)",
				$table_comp_items,
				...$product_ids
			)
		);

		// Clean up child table: clicks.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cascade cleanup before product deletion.
		$wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN clause, count matches array.
			$wpdb->prepare(
				"DELETE FROM %i WHERE product_id IN ($ids_placeholder)",
				$table_clicks,
				...$product_ids
			)
		);

		// Delete the products themselves.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled cleanup: delete old inactive products.
		$deleted = $wpdb->query(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Dynamic IN clause, count matches array.
			$wpdb->prepare(
				"DELETE FROM %i WHERE id IN ($ids_placeholder)",
				$table,
				...$product_ids
			)
		);

		return (int) $deleted;
	}
}
