<?php
namespace Frumbik\AffiliateHub\Modules\LinkScanner;

if ( ! defined( 'ABSPATH' ) ) { exit; }

use Frumbik\AffiliateHub\Core\Constants;

class DB {
    protected $wpdb;
    protected $table_scans;
    protected $table_links;

    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
        $this->table_scans = $wpdb->prefix . Constants::TABLE_LINK_SCANS;
        $this->table_links = $wpdb->prefix . Constants::TABLE_SCANNED_LINKS;
    }

    /**
     * Ensure database schema updates for scanned links table are applied.
     * Adds the `ignored` column if missing.
     * AUTOMATICALLY called when DB handler is initialized.
     */
    public function ensure_schema() {
        // If the scanned links table doesn't exist, create both scanner tables via dbDelta
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Inline $wpdb->prepare() with %s placeholder; sniff false positive.
        $table_exists = $this->wpdb->get_var($this->wpdb->prepare("SHOW TABLES LIKE %s", $this->table_links));
        if (empty($table_exists)) {
            // Create tables (same schema as Activator)
            $this->create_scanner_tables();
            return;
        }

        // Table exists — add missing columns if needed
        $this->add_missing_columns();
    }
    
    /**
     * Create scanner tables if they don't exist
     */
    private function create_scanner_tables() {
        $charset_collate = $this->wpdb->get_charset_collate();

        $table_scans = $this->wpdb->prefix . Constants::TABLE_LINK_SCANS;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix constant, used by dbDelta which requires interpolated SQL.
        $sql_scans = "CREATE TABLE $table_scans (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            scan_type varchar(20) DEFAULT 'affiliate',
            started_at datetime DEFAULT NULL,
            finished_at datetime DEFAULT NULL,
            status varchar(20) DEFAULT 'pending',
            total_urls int DEFAULT 0,
            processed int DEFAULT 0,
            created_by bigint(20) DEFAULT 0,
            paused tinyint(1) DEFAULT 0,
            canceled tinyint(1) DEFAULT 0,
            options longtext,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY status (status),
            KEY scan_type (scan_type),
            KEY created_at (created_at)
        ) $charset_collate;";

        $table_scanned = $this->table_links;
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from $wpdb->prefix constant, used by dbDelta which requires interpolated SQL.
        $sql_scanned = "CREATE TABLE $table_scanned (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            scan_id bigint(20) NOT NULL,
            scan_type varchar(20) DEFAULT 'affiliate',
            post_id bigint(20) DEFAULT 0,
            url text NOT NULL,
            anchor_text varchar(255) DEFAULT '',
            context_snippet text,
            status_code varchar(20) DEFAULT '0',
            status varchar(20) DEFAULT 'pending',
            ignored tinyint(1) DEFAULT 0,
            note text DEFAULT NULL,
            final_url text,
            attempts int DEFAULT 0,
            last_checked datetime DEFAULT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY scan_id (scan_id),
            KEY scan_type (scan_type),
            KEY status (status),
            KEY post_id (post_id),
            KEY last_checked (last_checked)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- CREATE TABLE DDL for dbDelta(); table name from $wpdb->prefix constant; dbDelta does not accept prepare().
        dbDelta($sql_scans);
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- CREATE TABLE DDL for dbDelta(); table name from $wpdb->prefix constant; dbDelta does not accept prepare().
        dbDelta($sql_scanned);
    }
    
    /**
     * Add missing columns to existing tables
     */
    private function add_missing_columns() {
        // Add missing columns to scanned_links table
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Schema introspection on custom table; $wpdb->prepare() used with %i identifier placeholder.
        $col_ignored = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $this->table_links, 'ignored'));
        if (empty($col_ignored)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL ALTER TABLE on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i ADD COLUMN ignored tinyint(1) DEFAULT 0", $this->table_links));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Schema introspection on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $col_note = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $this->table_links, 'note'));
        if (empty($col_note)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL ALTER TABLE on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i ADD COLUMN note text NULL", $this->table_links));
        }

        // Ensure scans table has paused/canceled columns
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Schema introspection on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $col_paused = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $this->table_scans, 'paused'));
        if (empty($col_paused)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL ALTER TABLE on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i ADD COLUMN paused tinyint(1) DEFAULT 0", $this->table_scans));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Schema introspection on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $col_canceled = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $this->table_scans, 'canceled'));
        if (empty($col_canceled)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL ALTER TABLE on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i ADD COLUMN canceled tinyint(1) DEFAULT 0", $this->table_scans));
        }

        // Add missing created_at column to scans table
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Schema introspection on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $col_created_at = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $this->table_scans, 'created_at'));
        if (empty($col_created_at)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL ALTER TABLE on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i ADD COLUMN created_at datetime DEFAULT CURRENT_TIMESTAMP", $this->table_scans));

            // Update existing records with their started_at or current time
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Backfill created_at for existing rows; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("UPDATE %i SET created_at = COALESCE(started_at, NOW()) WHERE created_at IS NULL", $this->table_scans));
        }

        // Add scan_type column to scans table
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Schema introspection on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $col_scan_type_scans = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $this->table_scans, 'scan_type'));
        if (empty($col_scan_type_scans)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL ALTER TABLE on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i ADD COLUMN scan_type varchar(20) DEFAULT 'affiliate' AFTER id", $this->table_scans));

            // Update existing records to be 'affiliate' type
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Backfill scan_type for existing rows; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("UPDATE %i SET scan_type = 'affiliate' WHERE scan_type IS NULL", $this->table_scans));

            // Add index for scan_type
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL ALTER TABLE on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i ADD INDEX idx_scan_type (scan_type)", $this->table_scans));
        }

        // Add scan_type column to scanned_links table
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Schema introspection on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $col_scan_type_links = $this->wpdb->get_var($this->wpdb->prepare("SHOW COLUMNS FROM %i LIKE %s", $this->table_links, 'scan_type'));
        if (empty($col_scan_type_links)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL ALTER TABLE on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i ADD COLUMN scan_type varchar(20) DEFAULT 'affiliate' AFTER scan_id", $this->table_links));

            // Update existing records to be 'affiliate' type
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Backfill scan_type for existing rows; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("UPDATE %i SET scan_type = 'affiliate' WHERE scan_type IS NULL", $this->table_links));

            // Add index for scan_type
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.NotPrepared -- DDL ALTER TABLE on custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
            $this->wpdb->query($this->wpdb->prepare("ALTER TABLE %i ADD INDEX idx_scan_type (scan_type)", $this->table_links));
        }
    }
    
    public function set_scan_paused($scan_id, $paused = true) {
        $val = $paused ? 1 : 0;
        $this->wpdb->update($this->table_scans, array('paused' => $val, 'status' => $paused ? 'paused' : 'running'), array('id' => $scan_id));
    }

    public function set_scan_canceled($scan_id, $canceled = true) {
        $val = $canceled ? 1 : 0;
        $data = array('canceled' => $val);
        if ($canceled) {
            $data['status'] = 'canceled';
            $data['finished_at'] = \current_time('mysql', 1);
        }
        $this->wpdb->update($this->table_scans, $data, array('id' => $scan_id));
    }

    public function create_scan($data) {
        $this->wpdb->insert($this->table_scans, $data);
        return (int) $this->wpdb->insert_id;
    }

    public function update_scan($id, $data) {
        $this->wpdb->update($this->table_scans, $data, array('id' => $id));
    }

    public function get_scan($id) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch scan row from custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $scan = $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM %i WHERE id = %d", $this->table_scans, $id));
        if (!$scan) return null;

        // Add simple counts for admin UI - OPTIMIZED: Single query instead of 6
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Status counts from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $count_query = $this->wpdb->prepare("SELECT status, COUNT(*) as count FROM %i WHERE scan_id = %d GROUP BY status", $this->table_links, $id);

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $count_query is the return value of $wpdb->prepare() with %i/%d placeholders; stored in variable for readability.
        $status_results = $this->wpdb->get_results($count_query);
        
        // Initialize all counts to 0
        $counts = (object) array(
            'active' => 0,
            'broken' => 0, 
            'forbidden' => 0,
            'not_found' => 0,
            'server_error' => 0,
            'network_error' => 0,
            'domain_not_found' => 0,
            'timeout' => 0,
            'ssl_error' => 0,
            'pending' => 0,
            'failed' => 0,
            'skipped' => 0
        );
        
        // Fill in actual counts
        foreach ($status_results as $row) {
            if (property_exists($counts, $row->status)) {
                $counts->{$row->status} = (int) $row->count;
            }
        }

    $scan->counts = $counts;
    
    // Calculate processed count from actual link statuses instead of relying on processed column
    $processed_count = $counts->active + $counts->broken + $counts->forbidden + $counts->not_found + 
                      $counts->server_error + $counts->network_error + $counts->domain_not_found + 
                      $counts->timeout + $counts->ssl_error + $counts->failed + $counts->skipped;
    
    $scan->processed = $processed_count;
    $scan->total_urls = isset($scan->total_urls) ? intval($scan->total_urls) : 0;
    $scan->paused = isset($scan->paused) ? intval($scan->paused) : 0;
    $scan->canceled = isset($scan->canceled) ? intval($scan->canceled) : 0;
    // options column may be serialized
    if (isset($scan->options) && !empty($scan->options)) {
        $opts = maybe_unserialize($scan->options);
        $scan->options = is_array($opts) ? $opts : $opts;
    }
    return $scan;
    }

    /**
     * Insert a scanned link row. Accepts optional note, status and ignored flag.
     * Backwards-compatible defaults keep behavior unchanged.
     */
    public function insert_link($scan_id, $post_id, $url, $anchor_text = '', $snippet = '', $note = '', $status = 'pending', $ignored = 0, $scan_type = 'affiliate') {
        $data = array(
            'scan_id' => $scan_id,
            'scan_type' => $scan_type,
            'post_id' => $post_id,
            'url' => $url,
            'anchor_text' => $anchor_text,
            'context_snippet' => $snippet,
            'status' => $status,
            'attempts' => 0,
            'ignored' => $ignored,
            'created_at' => \current_time('mysql', 1)
        );

        if (!empty($note)) {
            $data['note'] = $note;
        }

        $this->wpdb->insert($this->table_links, $data);
        return (int) $this->wpdb->insert_id;
    }

    public function get_pending_links($limit = 20, $scan_id = 0) {
        // Check scan options for include_ignored setting
        $include_ignored = false;
        if ($scan_id) {
            $scan = $this->get_scan($scan_id);
            if ($scan && isset($scan->options) && is_array($scan->options) && isset($scan->options['include_ignored'])) {
                $include_ignored = (bool)$scan->options['include_ignored'];
            }
        }
        
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- All queries below use inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        // Build WHERE clause based on include_ignored setting
        if ($include_ignored) {
            // Include ignored links when option is enabled
            if ($scan_id) {
                $sql = $this->wpdb->prepare("SELECT * FROM %i WHERE status = %s AND scan_id = %d LIMIT %d", $this->table_links, 'pending', $scan_id, $limit);
            } else {
                $sql = $this->wpdb->prepare("SELECT * FROM %i WHERE status = %s LIMIT %d", $this->table_links, 'pending', $limit);
            }
        } else {
            // Original behavior: exclude ignored links
            if ($scan_id) {
                $sql = $this->wpdb->prepare("SELECT * FROM %i WHERE status = %s AND ignored = 0 AND scan_id = %d LIMIT %d", $this->table_links, 'pending', $scan_id, $limit);
            } else {
                $sql = $this->wpdb->prepare("SELECT * FROM %i WHERE status = %s AND ignored = 0 LIMIT %d", $this->table_links, 'pending', $limit);
            }
        }

        $results = $this->wpdb->get_results($sql);
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared

        return $results;
    }

    public function update_link($id, $data) {
        $this->wpdb->update($this->table_links, $data, array('id' => $id));
    }

    /**
     * Batch update multiple scanned links in a single transaction.
     *
     * @param array $updates Array of ['id' => int, 'data' => array] entries.
     */
    public function bulk_update_links( $updates ) {
        if ( empty( $updates ) ) {
            return;
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Literal SQL transaction command; no variables or user input.
        $this->wpdb->query( 'START TRANSACTION' );

        foreach ( $updates as $update ) {
            $this->wpdb->update( $this->table_links, $update['data'], array( 'id' => $update['id'] ) );
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Literal SQL transaction command; no variables or user input.
        $this->wpdb->query( 'COMMIT' );
    }

    public function get_link_by_id($id) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch link from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM %i WHERE id = %d", $this->table_links, $id));
    }

    public function get_link_by_post_id($post_id) {
        // Get the latest scan record for this post_id (highest scan_id)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch latest link by post_id from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM %i WHERE post_id = %d ORDER BY scan_id DESC LIMIT 1", $this->table_links, $post_id));
    }

    public function get_link_by_url_and_post_id($url, $post_id) {
        // Get the latest scan record for this URL and post_id combination (for content links)
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch latest link by URL+post_id from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT * FROM %i WHERE url = %s AND post_id = %d ORDER BY scan_id DESC LIMIT 1", $this->table_links, $url, $post_id));
    }

    /**
     * Batch prefetch all content links from the latest content scan.
     * Returns an associative array keyed by "url|post_id" for O(1) lookups.
     * Used to avoid N+1 queries in queue_all_posts().
     *
     * @return array<string, object> Keyed by "url|post_id".
     */
    public function get_all_content_links_for_latest_scan() {
        $latest_scan = $this->get_latest_content_scan();
        if ( ! $latest_scan ) {
            return array();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Batch prefetch from custom scanned links table to avoid N+1 queries; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $rows = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT url, post_id, ignored FROM %i WHERE scan_id = %d AND scan_type = %s",
                $this->table_links,
                $latest_scan->id,
                'content'
            )
        );

        $lookup = array();
        if ( $rows ) {
            foreach ( $rows as $row ) {
                $lookup[ $row->url . '|' . $row->post_id ] = $row;
            }
        }

        return $lookup;
    }

    public function set_content_link_ignored_by_url_and_post($url, $post_id, $ignored = true) {
        $val = $ignored ? 1 : 0;

        // Get the latest scan_id for this URL and post_id combination
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch latest scan_id from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $latest_scan_id = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT MAX(scan_id) FROM %i WHERE url = %s AND post_id = %d",
                $this->table_links, $url, $post_id
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

        if (!$latest_scan_id) {
            return 0;
        }

        // Update all entries for this URL+post_id combination in the latest scan
        $result = $this->wpdb->update(
            $this->table_links,
            array('ignored' => $val),
            array('url' => $url, 'post_id' => $post_id, 'scan_id' => $latest_scan_id)
        );

        return $result;
    }

    public function set_content_link_ignored_by_id($link_id, $ignored = true) {
        $val = $ignored ? 1 : 0;

        // First check if record exists
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch link record from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $existing_record = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT id, url, post_id, ignored FROM %i WHERE id = %d",
                $this->table_links, $link_id
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

        if (!$existing_record) {
            return 0;
        }

        // Simple direct update by ID (like affiliate links)
        $result = $this->wpdb->update(
            $this->table_links,
            array('ignored' => $val),
            array('id' => $link_id)
        );

        return $result;
    }

    public function get_url_and_post_id_by_link_id($link_id) {
        // Get URL and post_id for a specific link_id
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch URL and post_id from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        return $this->wpdb->get_row($this->wpdb->prepare("SELECT url, post_id FROM %i WHERE id = %d", $this->table_links, $link_id));
    }

    public function increment_processed($scan_id, $by = 1) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Increment processed count in custom scans table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $this->wpdb->query($this->wpdb->prepare("UPDATE %i SET processed = processed + %d WHERE id = %d", $this->table_scans, $by, $scan_id));
    }

    /**
     * Fetch links for a scan with optional ignored filter
     * @param int $scan_id
     * @param int $limit
     * @param int $offset
     * @param bool $include_ignored
     * @return array
     */
    public function get_links_for_scan($scan_id, $limit = 100, $offset = 0, $include_ignored = false) {
        // Enforce a default LIMIT to prevent unbounded queries
        if ( empty( $limit ) || $limit <= 0 ) {
            $limit = 5000;
        }

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- All queries below use inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        // Build query with conditional WHERE clause
        if ($include_ignored) {
            // Include ignored links
            if ($limit <= 0) {
                $sql = $this->wpdb->prepare("SELECT * FROM %i WHERE scan_id = %d ORDER BY id ASC", $this->table_links, $scan_id);
            } else {
                $sql = $this->wpdb->prepare("SELECT * FROM %i WHERE scan_id = %d ORDER BY id ASC LIMIT %d OFFSET %d", $this->table_links, $scan_id, $limit, $offset);
            }
        } else {
            // Exclude ignored links
            if ($limit <= 0) {
                $sql = $this->wpdb->prepare("SELECT * FROM %i WHERE scan_id = %d AND ignored = 0 ORDER BY id ASC", $this->table_links, $scan_id);
            } else {
                $sql = $this->wpdb->prepare("SELECT * FROM %i WHERE scan_id = %d AND ignored = 0 ORDER BY id ASC LIMIT %d OFFSET %d", $this->table_links, $scan_id, $limit, $offset);
            }
        }
        return $this->wpdb->get_results($sql);
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * Filtered fetch for admin details: supports search (url, anchor_text, note), status filter, post_type filter
     */
    public function get_links_for_scan_filtered($scan_id, $limit = 100, $offset = 0, $include_ignored = false, $search = '', $status = '', $post_type = '', $since_id = 0, $orderby = 'l.id', $order = 'ASC') {
        $clauses = array();
        $clauses[] = $this->wpdb->prepare('scan_id = %d', $scan_id);
        if (!$include_ignored) {
            $clauses[] = 'ignored = 0';
        }
        if (!empty($since_id) && intval($since_id) > 0) {
            $clauses[] = $this->wpdb->prepare('l.id > %d', intval($since_id));
        }
        if (!empty($status)) {
            $clauses[] = $this->wpdb->prepare('status = %s', $status);
        }
        if (!empty($search)) {
            $like = '%' . $this->wpdb->esc_like($search) . '%';
            $clauses[] = $this->wpdb->prepare('(url LIKE %s OR anchor_text LIKE %s OR note LIKE %s)', $like, $like, $like);
        }
        // Always join post to get post_type for display
        $join_post = true;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Inline $wpdb->prepare() with %i identifier placeholders (WP 6.2+); sniff does not recognize %i.
        $sql = $this->wpdb->prepare('SELECT l.*, p.post_type as post_type FROM %i l LEFT JOIN %i p ON p.ID = l.post_id', $this->table_links, $this->wpdb->posts);
        
        // post_type filtering (if requested)
        if (!empty($post_type)) {
            // support comma-separated list of post types
            $types = array_map('trim', explode(',', $post_type));
            $types = array_filter($types);
            if (count($types) === 1) {
                $clauses[] = $this->wpdb->prepare('p.post_type = %s', $types[0]);
            } elseif (count($types) > 1) {
                // build a prepared IN clause safely
                $placeholders = implode(',', array_fill(0, count($types), '%s'));
                // prepare expects SQL then individual args; use argument unpacking
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- Safe IN clause with proper placeholders
                $in_sql = $this->wpdb->prepare('(' . $placeholders . ')', ...array_values($types));
                $clauses[] = 'p.post_type IN ' . $in_sql;
            }
        }
        // Build WHERE clause from prepared clauses
        // $clauses contains prepared statements from lines 507-538, safe to implode
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $clauses built from wpdb->prepare() calls above, safe to implode
        $where = ' WHERE ' . implode(' AND ', $clauses);

        // Validate ORDER BY column against whitelist to prevent SQL injection
        $allowed_orderby_columns = ['l.id', 'l.url', 'l.status', 'l.http_code', 'l.last_checked', 'l.anchor_text', 'p.post_type'];
        if (!in_array($orderby, $allowed_orderby_columns, true)) {
            $orderby = 'l.id'; // Safe default
        }

        // Validate order direction
        $order_direction = ($order === 'DESC') ? 'DESC' : 'ASC';

        // Build ORDER BY - safe because $orderby validated against whitelist, $order_direction validated to ASC/DESC
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $orderby validated against whitelist above, $order_direction validated to ASC/DESC only
        $order_clause = ' ORDER BY ' . $orderby . ' ' . $order_direction;

        if ($limit <= 0) {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $final built from $wpdb->prepare() results and ORDER BY validated against whitelist; no user input in SQL structure.
            $final = $sql . $where . $order_clause;
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $final built from $wpdb->prepare() results and ORDER BY validated against whitelist; no user input in SQL structure.
            $final = $sql . $where . $order_clause . $this->wpdb->prepare(' LIMIT %d OFFSET %d', $limit, $offset);
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $final built from $wpdb->prepare() results, whitelist-validated ORDER BY, and safe SQL components.
        return $this->wpdb->get_results($final);
    }

    /**
     * Count links matching the same filters as get_links_for_scan_filtered
     */
    public function count_links_for_scan_filtered($scan_id, $include_ignored = false, $search = '', $status = '', $post_type = '', $since_id = 0) {
        $clauses = array();
        $clauses[] = $this->wpdb->prepare('l.scan_id = %d', $scan_id);
        if (!$include_ignored) {
            $clauses[] = 'l.ignored = 0';
        }
        if (!empty($since_id) && intval($since_id) > 0) {
            $clauses[] = $this->wpdb->prepare('l.id > %d', intval($since_id));
        }
        if (!empty($status)) {
            $clauses[] = $this->wpdb->prepare('l.status = %s', $status);
        }
        if (!empty($search)) {
            $like = '%' . $this->wpdb->esc_like($search) . '%';
            $clauses[] = $this->wpdb->prepare('(l.url LIKE %s OR l.anchor_text LIKE %s OR l.note LIKE %s)', $like, $like, $like);
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $from = $this->wpdb->prepare('%i l', $this->table_links);
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $clauses array built from $wpdb->prepare() return values; imploded into WHERE clause.
        $where = ' WHERE ' . implode(' AND ', $clauses);
        if (!empty($post_type)) {
            // join posts table for post_type filtering
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Inline $wpdb->prepare() with %i identifier placeholders (WP 6.2+); sniff does not recognize %i.
            $from = $this->wpdb->prepare('%i l LEFT JOIN %i p ON p.ID = l.post_id', $this->table_links, $this->wpdb->posts);
            // support comma-separated list of post types
            $types = array_map('trim', explode(',', $post_type));
            $types = array_filter($types);
            if (count($types) === 1) {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Inline $wpdb->prepare() with %s placeholder; result concatenated onto prepared $where clause.
                $where .= ' AND ' . $this->wpdb->prepare('p.post_type = %s', $types[0]);
            } elseif (count($types) > 1) {
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.NotPrepared -- Safe IN clause with proper placeholders
                $placeholders = implode(',', array_fill(0, count($types), '%s'));
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders dynamically generated from array input.
                $in_sql = $this->wpdb->prepare('(' . $placeholders . ')', ...array_values($types));
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $in_sql is the return value of $wpdb->prepare(); concatenated onto prepared $where clause.
                $where .= ' AND p.post_type IN ' . $in_sql;
            }
        }
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql assembled from $from and $where, both built via $wpdb->prepare() calls above.
        $sql = 'SELECT COUNT(*) FROM ' . $from . $where;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $sql assembled from $wpdb->prepare() results above; no user input in SQL structure.
        return (int) $this->wpdb->get_var($sql);
    }

    public function get_links_count($scan_id) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Count links from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        return (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT COUNT(*) FROM %i WHERE scan_id = %d", $this->table_links, $scan_id));
    }

    /**
     * Return most recent scan row (or null)
     */
    public function get_latest_scan() {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch latest scan from custom scans table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $row = $this->wpdb->get_row($this->wpdb->prepare("SELECT id FROM %i ORDER BY id DESC LIMIT 1", $this->table_scans));
        if (!$row) return null;
        return $this->get_scan(intval($row->id));
    }

    public function set_link_ignored($link_id, $ignored = true) {
        $val = $ignored ? 1 : 0;
        $this->wpdb->update($this->table_links, array('ignored' => $val), array('id' => $link_id));
    }

    public function set_link_ignored_by_post_id($post_id, $ignored = true) {
        $val = $ignored ? 1 : 0;

        // Get the latest scan_id for this post_id
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch latest scan_id from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $latest_scan_id = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT MAX(scan_id) FROM %i WHERE post_id = %d",
                $this->table_links, $post_id
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared

        if (!$latest_scan_id) {
            return 0;
        }

        // Update only the latest record
        $result = $this->wpdb->update(
            $this->table_links,
            array('ignored' => $val),
            array('post_id' => $post_id, 'scan_id' => $latest_scan_id)
        );

        return $result;
    }

    public function requeue_link($link_id) {
        // Reset attempts and set status to pending
        $this->wpdb->update($this->table_links, array('status' => 'pending', 'attempts' => 0), array('id' => $link_id));
    }

    /**
     * Statuses that count as "broken" for reporting.
     *
     * Single source of truth so the listed rows and every count derived from
     * them describe the same set — they used to diverge (7 vs 9 statuses,
     * and only one side excluded ignored links), which made the e-mail's
     * "…and N more" line disagree with the table above it.
     */
    const BROKEN_STATUSES = array(
        'broken',
        'not_found',
        'server_error',
        'network_error',
        'domain_not_found',
        'timeout',
        'ssl_error',
        'failed',
        'forbidden',
    );

    /**
     * Count non-ignored broken links in a scan, using BROKEN_STATUSES.
     *
     * @param int $scan_id Scan ID.
     * @return int
     */
    public function count_broken_links( $scan_id ) {
        $placeholders = implode( ', ', array_fill( 0, count( self::BROKEN_STATUSES ), '%s' ) );

        $prepare_args = array( $this->table_links, $scan_id );
        $prepare_args = array_merge( $prepare_args, self::BROKEN_STATUSES );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom scanner table count; inline prepare() with %i (WP 6.2+); dynamic IN() from a hardcoded constant.
        return (int) $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE scan_id = %d AND status IN ($placeholders) AND ignored = 0",
                ...$prepare_args
            )
        );
    }

    /**
     * Latest FINISHED scan of a given type.
     *
     * get_latest_scan() returns the newest row of any type and any status —
     * including a queued/running one, whose zero broken links would read as
     * "all clear" in a report.
     *
     * @param string $scan_type 'affiliate' or 'content'.
     * @return object|null
     */
    public function get_latest_finished_scan( $scan_type = 'affiliate' ) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom scanner table lookup; inline prepare() with %i (WP 6.2+).
        return $this->wpdb->get_row(
            $this->wpdb->prepare(
                'SELECT * FROM %i WHERE scan_type = %s AND status = %s ORDER BY id DESC LIMIT 1',
                $this->table_scans,
                $scan_type,
                'finished'
            )
        );
    }

    /**
     * Get broken links for email notification.
     *
     * @param int $scan_id Scan ID.
     * @param int $limit   Max results to return.
     * @return array Array of objects with url, status, status_code, post_title, post_id.
     */
    public function get_broken_links_for_email( $scan_id, $limit = 50 ) {
        $broken_statuses = self::BROKEN_STATUSES;

        $placeholders = implode( ', ', array_fill( 0, count( $broken_statuses ), '%s' ) );

        $prepare_args = array(
            $this->table_links,
            $this->wpdb->posts,
            $scan_id,
        );
        $prepare_args = array_merge( $prepare_args, $broken_statuses );
        $prepare_args[] = $limit;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Custom scanner table query; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); dynamic IN() clause from hardcoded array.
        $results = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT sl.url, sl.status, sl.status_code, sl.scan_type, sl.post_id,
                        COALESCE(p.post_title, '') AS post_title
                 FROM %i AS sl
                 LEFT JOIN %i AS p ON sl.post_id = p.ID
                 WHERE sl.scan_id = %d
                   AND sl.status IN ($placeholders)
                   AND sl.ignored = 0
                 ORDER BY sl.status, sl.url
                 LIMIT %d",
                ...$prepare_args
            )
        );

        return $results ? $results : array();
    }

    public function finish_scan_if_complete($scan_id) {
    // Only count non-ignored pending links — ignored links are inserted with
    // status='pending' but never HTTP-checked (get_pending_links filters ignored=0).
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Check pending count from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
    $remaining = (int) $this->wpdb->get_var($this->wpdb->prepare("SELECT COUNT(*) FROM %i WHERE scan_id = %d AND status = %s AND ignored = 0", $this->table_links, $scan_id, 'pending'));
        if ($remaining == 0) {
            $this->update_scan($scan_id, array('status' => 'finished', 'finished_at' => \current_time('mysql', 1)));
            \do_action('frumbik_linkscanner_scan_finished', $scan_id);
            return true;
        }
        return false;
    }
    
    /**
     * Get scan status counts for a specific scan
     */
    public function get_scan_status_counts($scan_id, $scan_type = null) {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Status counts from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        if ($scan_type) {
            $results = $this->wpdb->get_results(
                $this->wpdb->prepare(
                    "SELECT status, COUNT(*) as count
                     FROM %i
                     WHERE scan_id = %d AND scan_type = %s
                     GROUP BY status",
                    $this->table_links,
                    $scan_id,
                    $scan_type
                )
            );
        } else {
            $results = $this->wpdb->get_results(
                $this->wpdb->prepare(
                    "SELECT status, COUNT(*) as count
                     FROM %i
                     WHERE scan_id = %d
                     GROUP BY status",
                    $this->table_links,
                    $scan_id
                )
            );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        return $results;
    }
    
    /**
     * Get total links count for a scan
     */
    public function get_scan_total_links($scan_id, $scan_type = null) {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Total link count from custom scanned links table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        if ($scan_type) {
            $count = $this->wpdb->get_var(
                $this->wpdb->prepare(
                    "SELECT COUNT(*) FROM %i WHERE scan_id = %d AND scan_type = %s",
                    $this->table_links,
                    $scan_id,
                    $scan_type
                )
            );
        } else {
            $count = $this->wpdb->get_var(
                $this->wpdb->prepare(
                    "SELECT COUNT(*) FROM %i WHERE scan_id = %d",
                    $this->table_links,
                    $scan_id
                )
            );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared
        return intval($count);
    }
    
    /**
     * Update scanned link record by post_id for specific scan_id
     * This updates the affiliate_hub_scanned_links table (historical scan results)
     */
    public function update_scanned_link_by_post_id($post_id, $scan_id, $data) {
        $result = $this->wpdb->update(
            $this->table_links,
            $data,
            array(
                'post_id' => $post_id,
                'scan_id' => $scan_id
            )
        );
        return $result;
    }

    /**
     * Get scanned link record by post_id for specific scan_id
     */
    public function get_scanned_link_by_post_id($post_id, $scan_id) {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch scanned link by post_id and scan_id from custom table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $result = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM %i WHERE post_id = %d AND scan_id = %d",
                $this->table_links, $post_id, $scan_id
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        return $result;
    }

    /**
     * Get table names for public access
     */
    public function get_table_links() {
        return $this->table_links;
    }
    
    public function get_table_scans() {
        return $this->table_scans;
    }

    /**
     * Get latest scan by scan type
     */
    public function get_latest_scan_by_type($scan_type = 'affiliate') {
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Fetch latest scan by type from custom scans table; inline $wpdb->prepare() with %i identifier placeholder (WP 6.2+); sniff does not recognize %i.
        $row = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT id FROM %i WHERE scan_type = %s ORDER BY id DESC LIMIT 1",
                $this->table_scans, $scan_type
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
        if (!$row) return null;
        return $this->get_scan(intval($row->id));
    }

    /**
     * Get latest content scan
     */
    public function get_latest_content_scan() {
        return $this->get_latest_scan_by_type('content');
    }

    /**
     * Get scan statistics by type
     */
    public function get_scan_stats_by_type($scan_type = 'affiliate') {
        $latest_scan = $this->get_latest_scan_by_type($scan_type);
        if (!$latest_scan) {
            return array(
                'total' => 0,
                'active' => 0,
                'broken' => 0,
                'forbidden' => 0,
                'ignored' => 0,
                'pending' => 0
            );
        }

        // Get counts by status
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- $wpdb->prepare() used with %i identifier placeholder; PHPCS cannot statically verify.
        $count_query = $this->wpdb->prepare(
            "SELECT status, COUNT(*) as count FROM %i WHERE scan_id = %d AND scan_type = %s GROUP BY status",
            $this->table_links,
            $latest_scan->id,
            $scan_type
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Status counts from custom scanned links table.
        $status_results = $this->wpdb->get_results($count_query);
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
        
        $stats = array(
            'total' => 0,
            'active' => 0,
            'broken' => 0,
            'forbidden' => 0,
            'ignored' => 0,
            'pending' => 0
        );

        foreach ($status_results as $result) {
            $status = strtolower($result->status);
            $count = intval($result->count);
            $stats['total'] += $count;
            
            if (isset($stats[$status])) {
                $stats[$status] = $count;
            }
        }

        return $stats;
    }

    /**
     * Get content links with pagination and filters
     */
    public function get_content_links($page = 1, $per_page = 25, $filters = array()) {
        $latest_scan = $this->get_latest_content_scan();
        if (!$latest_scan) {
            return array('links' => array(), 'total' => 0);
        }

        $offset = ($page - 1) * $per_page;
        $where_conditions = array("scan_id = %d", "scan_type = %s");
        $where_values = array($latest_scan->id, 'content');

        // Apply filters
        if (!empty($filters['status'])) {
            $where_conditions[] = "status = %s";
            $where_values[] = $filters['status'];
        }

        if (!empty($filters['search'])) {
            $where_conditions[] = "(url LIKE %s OR anchor_text LIKE %s)";
            $search_term = '%' . $this->wpdb->esc_like($filters['search']) . '%';
            $where_values[] = $search_term;
            $where_values[] = $search_term;
        }

        if (!empty($filters['post_type'])) {
            // Join with posts table to filter by post type
            $where_conditions[] = "p.post_type = %s";
            $where_values[] = $filters['post_type'];
        }

        // Handle ignored links
        if (!isset($filters['include_ignored']) || !$filters['include_ignored']) {
            $where_conditions[] = "ignored = 0";
        }

        if (!empty($filters['show_only_ignored'])) {
            $where_conditions[] = "ignored = 1";
        }

        // WHERE clause: implode is safe here because conditions contain placeholders and values are in $where_values
        $where_sql = 'WHERE ' . implode( ' AND ', $where_conditions );

        // Build sorting - validate column and order against whitelists to prevent SQL injection
        $order_sql = 'ORDER BY created_at DESC';
        if (!empty($filters['sort_by'])) {
            // Whitelist of allowed sort columns
            $allowed_sort_columns = array('url', 'anchor_text', 'status', 'status_code', 'last_checked', 'created_at');
            $requested_column = sanitize_text_field($filters['sort_by']);

            // Only use column if it's in whitelist
            if (in_array($requested_column, $allowed_sort_columns, true)) {
                // Whitelist sort order
                $sort_order = (!empty($filters['sort_order']) && strtolower($filters['sort_order']) === 'desc') ? 'DESC' : 'ASC';
                // Safe to use directly as both are validated via whitelists
                $order_sql = 'ORDER BY ' . $requested_column . ' ' . $sort_order;
            }
        }

        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- All queries below use $wpdb->prepare(); table names via %i; WHERE/ORDER BY from safe placeholders and validated whitelists; dynamic placeholder count matches parameter count.

        // Get total count
        $posts_table = $this->wpdb->posts;
        if (!empty($filters['post_type'])) {
            $count_query = $this->wpdb->prepare(
                "SELECT COUNT(*) FROM %i sl
                 LEFT JOIN %i p ON sl.post_id = p.ID
                 " . $where_sql,
                $this->table_links, $posts_table, ...$where_values
            );
        } else {
            $count_query = $this->wpdb->prepare(
                "SELECT COUNT(*) FROM %i " . $where_sql,
                $this->table_links, ...$where_values
            );
        }

        $total = $this->wpdb->get_var($count_query);

        // Get links with post data
        $where_values[] = $per_page;
        $where_values[] = $offset;

        if (!empty($filters['post_type'])) {
            $query = $this->wpdb->prepare(
                "SELECT sl.*, p.post_title, p.post_type, p.guid as post_url
                 FROM %i sl
                 LEFT JOIN %i p ON sl.post_id = p.ID
                 " . $where_sql . ' ' . $order_sql . " LIMIT %d OFFSET %d",
                $this->table_links, $posts_table, ...$where_values
            );
        } else {
            $query = $this->wpdb->prepare(
                "SELECT sl.*, p.post_title, p.post_type, p.guid as post_url
                 FROM %i sl
                 LEFT JOIN %i p ON sl.post_id = p.ID
                 " . $where_sql . ' ' . $order_sql . " LIMIT %d OFFSET %d",
                $this->table_links, $posts_table, ...$where_values
            );
        }

        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $query is the return value of $wpdb->prepare() with %i/%s/%d placeholders; stored in variable for readability.
        $links = $this->wpdb->get_results($query);

        return array(
            'links' => $links,
            'total' => intval($total)
        );
    }

    /**
     * Get unique post types from content links
     */
    public function get_content_post_types() {
        $latest_scan = $this->get_latest_content_scan();
        if (!$latest_scan) {
            return array();
        }

        $posts_table = $this->wpdb->posts;
        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Inline $wpdb->prepare() with %i identifier placeholders (WP 6.2+); sniff does not recognize %i.
        $query = $this->wpdb->prepare(
            "SELECT p.post_type, COUNT(*) as count
             FROM %i sl
             LEFT JOIN %i p ON sl.post_id = p.ID
             WHERE sl.scan_id = %d AND sl.scan_type = %s
             GROUP BY p.post_type
             ORDER BY count DESC",
            $this->table_links,
            $posts_table,
            $latest_scan->id,
            'content'
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $query is the return value of $wpdb->prepare() above; stored in variable for readability.
        return $this->wpdb->get_results($query);
    }

    /**
     * Get scanned link by ID
     */
    public function get_scanned_link_by_id($link_id) {
        // phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->prepare() used with %i identifier placeholder; fetch from custom scanned links table.
        $query = $this->wpdb->prepare(
            "SELECT * FROM %i WHERE id = %d",
            $this->table_links, $link_id
        );

        $result = $this->wpdb->get_row($query);
        // phpcs:enable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $result;
    }

    /**
     * Update scanned link by ID
     */
    public function update_scanned_link($link_id, $data) {
        return $this->wpdb->update(
            $this->table_links, 
            $data, 
            array('id' => $link_id)
        );
    }
}
