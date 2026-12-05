<?php
/**
 * Migration Adapter Interface
 *
 * Defines the contract that all migration source adapters must implement.
 * Each adapter normalizes data from a specific source plugin (e.g., ThirstyAffiliates,
 * Pretty Links) into a common format consumed by the MigrationEngine.
 *
 * @package    AffiliateHub
 * @subpackage Admin\Migration\Adapters
 * @since      2.1.0
 */

namespace Frumbik\AffiliateHub\Admin\Migration\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Interface AdapterInterface
 *
 * Each adapter handles detection, counting, and batch-fetching of data from a
 * single migration source. Returned arrays use a normalized schema so the
 * MigrationEngine can process any source identically.
 *
 * @since 2.1.0
 */
interface AdapterInterface {

	/**
	 * Get the unique machine-readable identifier for this source.
	 *
	 * @since 2.1.0
	 * @return string E.g. 'thirstyaffiliates', 'prettylinks'.
	 */
	public function get_source_id(): string;

	/**
	 * Get the human-readable display name for this source.
	 *
	 * @since 2.1.0
	 * @return string E.g. 'ThirstyAffiliates', 'Pretty Links'.
	 */
	public function get_source_name(): string;

	/**
	 * Detect whether data from this source exists in the current WordPress installation.
	 *
	 * Should check for the source plugin's CPT posts, database tables, or options.
	 * Must be lightweight - called on every Migration admin page load.
	 *
	 * @since 2.1.0
	 * @return bool True if source data is present and can be migrated.
	 */
	public function detect(): bool;

	/**
	 * Get a summary of available data from this source.
	 *
	 * @since 2.1.0
	 * @return array{links: int, categories: int, clicks: int}
	 */
	public function get_summary(): array;

	/**
	 * Fetch a batch of links from the source in normalized format.
	 *
	 * Each element in the returned array MUST contain these keys:
	 * - source_id       (int)    Original post/link ID in source plugin.
	 * - title           (string) Link title.
	 * - slug            (string) URL slug / post_name.
	 * - destination_url (string) Target URL.
	 * - redirect_type   (string) '301', '302', or '307'.
	 * - nofollow        (bool)   Whether rel="nofollow" is set.
	 * - sponsored       (bool)   Whether rel="sponsored" is set.
	 * - new_window      (bool)   Whether target="_blank" is set.
	 * - forward_params  (bool)   Whether query string passthrough is enabled.
	 * - css_classes     (string) CSS classes applied to the link (may be empty).
	 * - rel_tags        (string) Additional rel attribute tags (may be empty).
	 * - uncloak         (bool)   Whether the link is uncloaked / not masked.
	 * - categories      (array)  Array of source category term IDs.
	 * - created_at      (string) MySQL datetime of creation.
	 * - updated_at      (string) MySQL datetime of last modification.
	 * - status          (string) Post status ('publish', 'draft', etc.).
	 *
	 * Optional keys (preserved for future features):
	 * - image_ids       (array)  Attached image IDs.
	 * - inserted_to     (array)  Post IDs where link was inserted.
	 * - expire          (string) Expiration datetime (if supported by source).
	 *
	 * @since 2.1.0
	 *
	 * @param int $offset Number of links to skip.
	 * @param int $limit  Maximum number of links to return.
	 * @return array<int, array> Array of normalized link data arrays.
	 */
	public function fetch_links( int $offset, int $limit ): array;

	/**
	 * Fetch all categories from the source in normalized format.
	 *
	 * Each element MUST contain:
	 * - source_term_id (int)    Original term ID.
	 * - name           (string) Category name.
	 * - slug           (string) Category slug.
	 * - description    (string) Category description.
	 * - parent_id      (int)    Parent source term ID (0 if top-level).
	 *
	 * @since 2.1.0
	 * @return array<int, array> Array of normalized category arrays.
	 */
	public function fetch_categories(): array;

	/**
	 * Fetch a batch of click records for a specific source link.
	 *
	 * Each element MUST contain:
	 * - source_click_id (int)    Original click record ID.
	 * - source_link_id  (int)    Original link ID in source plugin.
	 * - clicked_at      (string) MySQL datetime of the click.
	 * - ip_address      (string) Visitor IP address (may be empty).
	 * - user_agent      (string) Visitor user agent (may be empty).
	 * - referer         (string) HTTP referer (may be empty).
	 *
	 * @since 2.1.0
	 *
	 * @param int $source_link_id The source plugin's link ID.
	 * @param int $offset         Number of click records to skip.
	 * @param int $limit          Maximum number of click records to return.
	 * @return array<int, array> Array of normalized click data arrays.
	 */
	public function fetch_clicks( int $source_link_id, int $offset, int $limit ): array;

	/**
	 * Count total number of links available for migration.
	 *
	 * @since 2.1.0
	 * @return int
	 */
	public function count_links(): int;

	/**
	 * Count total number of click records available for migration.
	 *
	 * @since 2.1.0
	 * @return int
	 */
	public function count_clicks(): int;
}
