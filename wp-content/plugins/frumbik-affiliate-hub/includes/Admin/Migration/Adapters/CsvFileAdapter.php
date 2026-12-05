<?php
/**
 * CSV File Migration Adapter
 *
 * Imports affiliate links from a user-uploaded CSV file. Unlike database-based
 * adapters, this one is always available and requires file upload in Step 2.
 *
 * Supports two CSV formats:
 * 1. Affiliate Hub export (Title, Slug, Destination URL, Redirect Type, Nofollow, New Window, Categories)
 * 2. Header-mapped: any CSV with a header row — recognized column names are auto-mapped.
 *
 * Recognized headers (case-insensitive, flexible matching):
 *   title/name/link_title → title
 *   slug/link_slug/short_url → slug
 *   url/destination_url/target_url/destination/link_url → destination_url
 *   redirect_type/redirect/type → redirect_type
 *   nofollow/no_follow → nofollow (Yes/No/1/0/true/false)
 *   sponsored/rel_sponsored → sponsored
 *   new_window/target_blank/new_tab → new_window
 *   categories/category/cat/group → categories (comma-separated)
 *   status/link_status → status
 *
 * @package    AffiliateHub
 * @subpackage Admin\Migration\Adapters
 * @since      2.1.1
 */

namespace Frumbik\AffiliateHub\Admin\Migration\Adapters;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class CsvFileAdapter
 *
 * Migration adapter for CSV file imports.
 *
 * @since 2.1.1
 */
class CsvFileAdapter implements AdapterInterface {

	/**
	 * Transient key prefix storing the uploaded CSV file path.
	 *
	 * @var string
	 */
	private const TRANSIENT_PREFIX = 'frumbik_migration_csv_';

	/**
	 * Transient TTL: 1 hour (enough for a full migration wizard session).
	 *
	 * @var int
	 */
	private const TRANSIENT_TTL = HOUR_IN_SECONDS;

	/**
	 * Maximum CSV file size in bytes (5 MB).
	 *
	 * @var int
	 */
	private const MAX_FILE_SIZE = 5 * 1024 * 1024;

	/**
	 * Mapping of recognized CSV headers to normalized field names.
	 *
	 * Keys are lowercase. Values are the normalized field names used by MigrationEngine.
	 *
	 * @var array<string, string>
	 */
	private const HEADER_MAP = array(
		// Title.
		'title'           => 'title',
		'name'            => 'title',
		'link_title'      => 'title',
		'link_name'       => 'title',
		// Slug.
		'slug'            => 'slug',
		'link_slug'       => 'slug',
		'short_url'       => 'slug',
		// Destination URL.
		'url'             => 'destination_url',
		'destination_url' => 'destination_url',
		'target_url'      => 'destination_url',
		'destination'     => 'destination_url',
		'link_url'        => 'destination_url',
		'target'          => 'destination_url',
		// Redirect type.
		'redirect_type'   => 'redirect_type',
		'redirect'        => 'redirect_type',
		'type'            => 'redirect_type',
		// Nofollow.
		'nofollow'        => 'nofollow',
		'no_follow'       => 'nofollow',
		// Sponsored.
		'sponsored'       => 'sponsored',
		'rel_sponsored'   => 'sponsored',
		// New window.
		'new_window'      => 'new_window',
		'target_blank'    => 'new_window',
		'new_tab'         => 'new_window',
		// Forward params.
		'forward_params'  => 'forward_params',
		'param_forwarding' => 'forward_params',
		// Categories.
		'categories'      => 'categories',
		'category'        => 'categories',
		'cat'             => 'categories',
		'group'           => 'categories',
		// Status.
		'status'          => 'status',
		'link_status'     => 'status',
	);

	/**
	 * Cached category name → synthetic ID map.
	 *
	 * @var array<string, int>|null
	 */
	private ?array $category_id_map = null;

	/**
	 * Cached parsed rows from the CSV file.
	 *
	 * Loaded once via load_csv_data(), then reused by fetch_links/count_links.
	 *
	 * @var array|null
	 */
	private ?array $parsed_rows = null;

	/**
	 * Cached column-to-field mapping for the current CSV file.
	 *
	 * @var array|null
	 */
	private ?array $column_map = null;

	/**
	 * Get the user-scoped transient key for the CSV file path.
	 *
	 * @since 2.1.1
	 * @return string
	 */
	private static function transient_key(): string {
		return self::TRANSIENT_PREFIX . \get_current_user_id();
	}

	/**
	 * Get the human-readable name of the source.
	 *
	 * @since 2.1.1
	 * @return string
	 */
	public function get_source_name(): string {
		return 'CSV File';
	}

	/**
	 * Get the unique machine-readable identifier.
	 *
	 * @since 2.1.1
	 * @return string
	 */
	public function get_source_id(): string {
		return 'csv-file';
	}

	/**
	 * Detect whether a CSV file has been uploaded for migration.
	 *
	 * Always returns true — CSV import is always available as an option.
	 * The actual file is uploaded in Step 2 of the wizard.
	 *
	 * @since 2.1.1
	 * @return bool Always true.
	 */
	public function detect(): bool {
		return true;
	}

	/**
	 * Get a summary of available data from the uploaded CSV.
	 *
	 * @since 2.1.1
	 * @return array{links: int, categories: int, clicks: int}
	 */
	public function get_summary(): array {
		$rows = $this->load_csv_data();

		// Extract unique categories from all rows.
		$all_categories = array();
		foreach ( $rows as $row ) {
			if ( ! empty( $row['categories'] ) && \is_array( $row['categories'] ) ) {
				foreach ( $row['categories'] as $cat ) {
					$all_categories[ $cat ] = true;
				}
			}
		}

		return array(
			'links'      => \count( $rows ),
			'categories' => \count( $all_categories ),
			'clicks'     => 0, // CSV does not include click history.
		);
	}

	/**
	 * Count total links in the uploaded CSV.
	 *
	 * @since 2.1.1
	 * @return int
	 */
	public function count_links(): int {
		return \count( $this->load_csv_data() );
	}

	/**
	 * Count total click records (always 0 for CSV).
	 *
	 * @since 2.1.1
	 * @return int
	 */
	public function count_clicks(): int {
		return 0;
	}

	/**
	 * Fetch a batch of links from the uploaded CSV in normalized format.
	 *
	 * @since 2.1.1
	 *
	 * @param int $offset Number of links to skip.
	 * @param int $limit  Maximum number of links to return.
	 * @return array<int, array> Array of normalized link data arrays.
	 */
	public function fetch_links( int $offset, int $limit ): array {
		$rows = $this->load_csv_data();

		return \array_slice( $rows, $offset, $limit );
	}

	/**
	 * Fetch categories extracted from the CSV.
	 *
	 * Categories are extracted from the 'categories' column across all rows.
	 * Each unique category name becomes a flat category entry.
	 *
	 * @since 2.1.1
	 * @return array<int, array> Array of normalized category arrays.
	 */
	public function fetch_categories(): array {
		$cat_id_map     = $this->get_category_id_map();
		$all_categories = array();

		foreach ( $cat_id_map as $cat_name => $synthetic_id ) {
			$all_categories[] = array(
				'source_term_id' => $synthetic_id,
				'name'           => $cat_name,
				'slug'           => \sanitize_title( $cat_name ),
				'description'    => '',
				'parent_id'      => 0,
			);
		}

		return $all_categories;
	}

	/**
	 * Fetch click records (not supported for CSV).
	 *
	 * @since 2.1.1
	 *
	 * @param int $source_link_id Source link ID.
	 * @param int $offset         Offset.
	 * @param int $limit          Limit.
	 * @return array Always empty.
	 */
	public function fetch_clicks( int $source_link_id, int $offset, int $limit ): array {
		return array();
	}

	// -------------------------------------------------------------------------
	// File upload handling (called from MigrationPage AJAX)
	// -------------------------------------------------------------------------

	/**
	 * Handle CSV file upload from the migration wizard.
	 *
	 * Validates the file, moves it to a safe temporary location, and stores
	 * the path in a transient for access across AJAX requests.
	 *
	 * @since 2.1.1
	 *
	 * @param array $file The $_FILES entry for the uploaded CSV.
	 * @return array{success: bool, message: string, file_name: string}
	 */
	public function handle_upload( array $file ): array {
		// Validate upload error code.
		if ( ! isset( $file['error'] ) || UPLOAD_ERR_OK !== $file['error'] ) {
			return array(
				'success'   => false,
				'message'   => \__( 'File upload failed. Please try again.', 'frumbik-affiliate-hub' ),
				'file_name' => '',
			);
		}

		// Validate file size (header-reported).
		if ( $file['size'] > self::MAX_FILE_SIZE ) {
			return array(
				'success'   => false,
				'message'   => \sprintf(
					/* translators: %s: maximum file size */
					\__( 'File is too large. Maximum size is %s.', 'frumbik-affiliate-hub' ),
					\size_format( self::MAX_FILE_SIZE )
				),
				'file_name' => '',
			);
		}

		// Cross-check file size with actual disk size.
		if ( \filesize( $file['tmp_name'] ) > self::MAX_FILE_SIZE ) {
			return array(
				'success'   => false,
				'message'   => \sprintf(
					/* translators: %s: maximum file size */
					\__( 'File is too large. Maximum size is %s.', 'frumbik-affiliate-hub' ),
					\size_format( self::MAX_FILE_SIZE )
				),
				'file_name' => '',
			);
		}

		// Validate MIME type (CSV or plain text).
		$finfo    = \finfo_open( FILEINFO_MIME_TYPE );
		$mime     = \finfo_file( $finfo, $file['tmp_name'] );
		\finfo_close( $finfo );

		$allowed_mimes = array( 'text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel' );
		if ( ! \in_array( $mime, $allowed_mimes, true ) ) {
			return array(
				'success'   => false,
				'message'   => \__( 'Invalid file type. Please upload a CSV file.', 'frumbik-affiliate-hub' ),
				'file_name' => '',
			);
		}

		// Validate file extension.
		$extension = \strtolower( \pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( 'csv' !== $extension && 'txt' !== $extension ) {
			return array(
				'success'   => false,
				'message'   => \__( 'Invalid file extension. Please upload a .csv file.', 'frumbik-affiliate-hub' ),
				'file_name' => '',
			);
		}

		// Validate content: try to parse header row.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- CSV parsing requires fopen/fgetcsv.
		$handle = \fopen( $file['tmp_name'], 'rb' );
		if ( false === $handle ) {
			return array(
				'success'   => false,
				'message'   => \__( 'Could not read the uploaded file.', 'frumbik-affiliate-hub' ),
				'file_name' => '',
			);
		}

		$header = \fgetcsv( $handle );
		\fclose( $handle );

		if ( ! \is_array( $header ) || \count( $header ) < 2 ) {
			return array(
				'success'   => false,
				'message'   => \__( 'CSV file must have a header row with at least 2 columns.', 'frumbik-affiliate-hub' ),
				'file_name' => '',
			);
		}

		// Check that at least one recognized header maps to destination_url or slug.
		$mapped = $this->build_column_map( $header );
		if ( ! isset( $mapped['destination_url'] ) && ! isset( $mapped['slug'] ) ) {
			return array(
				'success'   => false,
				'message'   => \__( 'CSV must contain at least a "URL" or "Slug" column. Recognized headers: title, slug, url, destination_url, target_url, redirect_type, nofollow, sponsored, new_window, categories, status.', 'frumbik-affiliate-hub' ),
				'file_name' => '',
			);
		}

		// Move to safe temporary location in uploads directory.
		$upload_dir = \wp_upload_dir();
		$dest_dir   = $upload_dir['basedir'] . '/frumbik-migration';

		if ( ! \wp_mkdir_p( $dest_dir ) ) {
			return array(
				'success'   => false,
				'message'   => \__( 'Could not create temporary upload directory.', 'frumbik-affiliate-hub' ),
				'file_name' => '',
			);
		}

		// Protect directory from direct access (Apache).
		$htaccess = $dest_dir . '/.htaccess';
		if ( ! \file_exists( $htaccess ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			\file_put_contents( $htaccess, "Deny from all\n" );
		}

		// Protect directory from direct access (Nginx — empty index.php).
		$index_php = $dest_dir . '/index.php';
		if ( ! \file_exists( $index_php ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			\file_put_contents( $index_php, "<?php\n// Silence is golden.\n" );
		}

		// Clean up any existing file from a previous upload (Arch W1: re-upload orphan).
		$this->cleanup();

		$safe_name = 'migration-' . \wp_generate_password( 12, false ) . '.csv';
		$dest_path = $dest_dir . '/' . $safe_name;

		if ( ! \move_uploaded_file( $file['tmp_name'], $dest_path ) ) {
			return array(
				'success'   => false,
				'message'   => \__( 'Could not save the uploaded file.', 'frumbik-affiliate-hub' ),
				'file_name' => '',
			);
		}

		// Store path in transient for access across AJAX requests.
		\set_transient( self::transient_key(), $dest_path, self::TRANSIENT_TTL );

		// Clear cached data.
		$this->parsed_rows     = null;
		$this->column_map      = null;
		$this->category_id_map = null;

		return array(
			'success'   => true,
			'message'   => \sprintf(
				/* translators: %s: original file name */
				\__( 'File "%s" uploaded successfully.', 'frumbik-affiliate-hub' ),
				\sanitize_file_name( $file['name'] )
			),
			'file_name' => \sanitize_file_name( $file['name'] ),
		);
	}

	/**
	 * Check if a CSV file has been uploaded and is ready for import.
	 *
	 * @since 2.1.1
	 * @return bool
	 */
	public function has_file(): bool {
		$path = \get_transient( self::transient_key() );

		return ! empty( $path ) && \file_exists( $path );
	}

	/**
	 * Clean up the uploaded CSV file and transient.
	 *
	 * Called after import completes or on explicit cleanup.
	 *
	 * @since 2.1.1
	 * @return void
	 */
	public function cleanup(): void {
		$path = \get_transient( self::transient_key() );

		if ( ! empty( $path ) && \file_exists( $path ) ) {
			\wp_delete_file( $path );
		}

		\delete_transient( self::transient_key() );
		$this->parsed_rows      = null;
		$this->column_map       = null;
		$this->category_id_map  = null;
	}

	// -------------------------------------------------------------------------
	// Private helpers
	// -------------------------------------------------------------------------

	/**
	 * Build a category name → synthetic ID map.
	 *
	 * Uses the same logic as fetch_categories() so that the IDs returned
	 * in link['categories'] match the source_term_id values used by
	 * MigrationEngine::import_categories().
	 *
	 * @since 2.1.1
	 * @return array<string, int> Category name → synthetic ID.
	 */
	private function get_category_id_map(): array {
		if ( null !== $this->category_id_map ) {
			return $this->category_id_map;
		}

		$this->category_id_map = array();

		$path = \get_transient( self::transient_key() );
		if ( empty( $path ) || ! \file_exists( $path ) ) {
			return $this->category_id_map;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = \fopen( $path, 'rb' );
		if ( false === $handle ) {
			return $this->category_id_map;
		}

		$header = \fgetcsv( $handle );
		if ( ! \is_array( $header ) ) {
			\fclose( $handle );
			return $this->category_id_map;
		}

		$column_map = $this->build_column_map( $header );
		$id_counter = 1;

		// Only proceed if there is a categories column.
		if ( ! isset( $column_map['categories'] ) ) {
			\fclose( $handle );
			return $this->category_id_map;
		}

		$cat_col = $column_map['categories'];

		while ( ( $data = \fgetcsv( $handle ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			if ( ! isset( $data[ $cat_col ] ) ) {
				continue;
			}
			$cat_names = \array_map( 'trim', \explode( ',', $data[ $cat_col ] ) );
			foreach ( $cat_names as $cat_name ) {
				$cat_name = \trim( $cat_name );
				if ( '' !== $cat_name && ! isset( $this->category_id_map[ $cat_name ] ) ) {
					$this->category_id_map[ $cat_name ] = $id_counter;
					++$id_counter;
				}
			}
		}

		\fclose( $handle );

		return $this->category_id_map;
	}

	/**
	 * Load and parse the CSV file into normalized row arrays.
	 *
	 * Results are cached per-request. Returns empty array if no file uploaded.
	 *
	 * @return array<int, array> Normalized link data arrays.
	 */
	private function load_csv_data(): array {
		if ( null !== $this->parsed_rows ) {
			return $this->parsed_rows;
		}

		$this->parsed_rows = array();

		$path = \get_transient( self::transient_key() );
		if ( empty( $path ) || ! \file_exists( $path ) ) {
			return $this->parsed_rows;
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		$handle = \fopen( $path, 'rb' );
		if ( false === $handle ) {
			return $this->parsed_rows;
		}

		// Read and map header row.
		$header = \fgetcsv( $handle );
		if ( ! \is_array( $header ) ) {
			\fclose( $handle );
			return $this->parsed_rows;
		}

		$column_map = $this->build_column_map( $header );
		$row_id     = 1;

		while ( ( $data = \fgetcsv( $handle ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			if ( \count( $data ) < 2 ) {
				continue; // Skip malformed rows.
			}

			$row = $this->map_row_to_normalized( $data, $column_map, $row_id );
			if ( null !== $row ) {
				$this->parsed_rows[] = $row;
				++$row_id;
			}
		}

		\fclose( $handle );

		return $this->parsed_rows;
	}

	/**
	 * Build a mapping from CSV column index to normalized field name.
	 *
	 * @param array $header The CSV header row.
	 * @return array<string, int> Map of field_name => column_index.
	 */
	private function build_column_map( array $header ): array {
		if ( null !== $this->column_map ) {
			return $this->column_map;
		}

		$map = array();

		foreach ( $header as $index => $col_name ) {
			$normalized = \strtolower( \trim( $col_name ) );
			// Strip BOM from first column if present.
			$normalized = \ltrim( $normalized, "\xEF\xBB\xBF" );
			// Normalize separators.
			$normalized = \str_replace( array( ' ', '-' ), '_', $normalized );

			if ( isset( self::HEADER_MAP[ $normalized ] ) ) {
				$field_name = self::HEADER_MAP[ $normalized ];
				// First match wins (don't overwrite if already mapped).
				if ( ! isset( $map[ $field_name ] ) ) {
					$map[ $field_name ] = $index;
				}
			}
		}

		// Detect Affiliate Hub export format: if no header matches,
		// try positional mapping (Title, Slug, Destination URL, Redirect Type, Nofollow, New Window, Categories).
		if ( empty( $map ) && \count( $header ) >= 3 ) {
			$map = array(
				'title'           => 0,
				'slug'            => 1,
				'destination_url' => 2,
			);
			if ( isset( $header[3] ) ) {
				$map['redirect_type'] = 3;
			}
			if ( isset( $header[4] ) ) {
				$map['nofollow'] = 4;
			}
			if ( isset( $header[5] ) ) {
				$map['new_window'] = 5;
			}
			if ( isset( $header[6] ) ) {
				$map['categories'] = 6;
			}
		}

		$this->column_map = $map;

		return $map;
	}

	/**
	 * Map a single CSV data row to normalized link format.
	 *
	 * @param array              $data       The CSV data row.
	 * @param array<string, int> $column_map Field name => column index mapping.
	 * @param int                $row_id     Sequential row number (used as source_id).
	 * @return array|null Normalized link data array, or null if row is invalid.
	 */
	private function map_row_to_normalized( array $data, array $column_map, int $row_id ): ?array {
		$get = function ( string $field ) use ( $data, $column_map ): string {
			if ( ! isset( $column_map[ $field ] ) || ! isset( $data[ $column_map[ $field ] ] ) ) {
				return '';
			}
			return \trim( $data[ $column_map[ $field ] ] );
		};

		$destination_url = $get( 'destination_url' );
		$slug            = $get( 'slug' );
		$title           = $get( 'title' );

		// Must have at least a destination URL or slug.
		if ( '' === $destination_url && '' === $slug ) {
			return null;
		}

		// Auto-generate slug from title if missing.
		if ( '' === $slug && '' !== $title ) {
			$slug = \sanitize_title( $title );
		}

		// Auto-generate title from slug if missing.
		if ( '' === $title && '' !== $slug ) {
			$title = \ucfirst( \str_replace( '-', ' ', $slug ) );
		}

		// Parse categories (comma-separated string → array of synthetic term IDs).
		$categories_raw = $get( 'categories' );
		$categories     = array();
		if ( '' !== $categories_raw ) {
			$cat_names  = \array_map( 'trim', \explode( ',', $categories_raw ) );
			$cat_id_map = $this->get_category_id_map();
			foreach ( $cat_names as $cat_name ) {
				if ( '' !== $cat_name && isset( $cat_id_map[ $cat_name ] ) ) {
					$categories[] = $cat_id_map[ $cat_name ];
				}
			}
		}

		// Parse redirect type.
		$redirect_type = $get( 'redirect_type' );
		if ( ! \in_array( $redirect_type, array( '301', '302', '307' ), true ) ) {
			$redirect_type = '301';
		}

		// Parse status.
		$status = \strtolower( $get( 'status' ) );
		if ( ! \in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ) {
			$status = 'publish';
		}

		return array(
			'source_id'       => $row_id,
			'title'           => $title,
			'slug'            => $slug,
			'destination_url' => $destination_url,
			'redirect_type'   => $redirect_type,
			'nofollow'        => $this->parse_boolean( $get( 'nofollow' ) ),
			'sponsored'       => $this->parse_boolean( $get( 'sponsored' ) ),
			'new_window'      => $this->parse_boolean( $get( 'new_window' ) ),
			'forward_params'  => $this->parse_boolean( $get( 'forward_params' ) ),
			'css_classes'     => '',
			'rel_tags'        => '',
			'uncloak'         => false,
			'categories'      => $categories,
			'created_at'      => \current_time( 'mysql' ),
			'updated_at'      => \current_time( 'mysql' ),
			'status'          => $status,
		);
	}

	/**
	 * Parse a boolean value from CSV (Yes/No/1/0/true/false/y/n).
	 *
	 * @param string $value The raw CSV value.
	 * @return bool
	 */
	private function parse_boolean( string $value ): bool {
		$lower = \strtolower( \trim( $value ) );

		return \in_array( $lower, array( 'yes', '1', 'true', 'y' ), true );
	}
}
