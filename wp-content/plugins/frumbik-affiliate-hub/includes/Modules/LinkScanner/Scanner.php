<?php
namespace Frumbik\AffiliateHub\Modules\LinkScanner;

if ( ! defined( 'ABSPATH' ) ) { exit; }

class Scanner {
    /**
     * Scan all affiliate links destinations
     * Returns number of affiliate links queued
     */
    public function queue_affiliate_links($scan_id, $include_ignored = false, $force_rescan = false) {
        global $wpdb;
        
        // Check if scan has been canceled before queuing
        $db = new DB();
        $scan = $db->get_scan($scan_id);
        if ($scan && isset($scan->canceled) && $scan->canceled) {
            return 0;
        }

        $total = 0;

        // Get all published affiliate links with their destination URLs
        $affiliate_links = get_posts(array(
            'post_type' => \Frumbik\AffiliateHub\Core\Constants::POST_TYPE_AFFILIATE_LINK,
            'post_status' => 'publish',
            'posts_per_page' => 500,
            'fields' => 'ids'
        ));

        // Pre-fetch all previously scanned link data for these post IDs in a single query
        // to avoid calling get_link_by_post_id() per affiliate link (N+1 problem)
        $prefetched_links = array();
        if ( ! empty( $affiliate_links ) ) {
            global $wpdb;
            $table_links = $wpdb->prefix . \Frumbik\AffiliateHub\Core\Constants::TABLE_SCANNED_LINKS;
            $ids_placeholders = implode( ',', array_fill( 0, count( $affiliate_links ), '%d' ) );
            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Placeholders dynamically generated from array input.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batch prefetch from custom scanned links table to avoid N+1 queries.
            $rows = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT t1.* FROM %i t1
                     INNER JOIN (
                         SELECT post_id, MAX(scan_id) as max_scan_id
                         FROM %i
                         WHERE post_id IN ({$ids_placeholders})
                         GROUP BY post_id
                     ) t2 ON t1.post_id = t2.post_id AND t1.scan_id = t2.max_scan_id",
                    $table_links,
                    $table_links,
                    ...$affiliate_links
                )
            );
            // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            if ( $rows ) {
                foreach ( $rows as $row ) {
                    $prefetched_links[ $row->post_id ] = $row;
                }
            }
        }

        foreach ($affiliate_links as $post_id) {
            // Note: ignored links are no longer skipped. They are inserted with
            // ignored=1 and filtered by get_pending_links() (WHERE ignored=0),
            // so they won't be HTTP-checked but remain visible via "Show ignored".

            // Get the destination URL from meta
            $destination_url = get_post_meta($post_id, \Frumbik\AffiliateHub\Core\Constants::META_DESTINATION_URL, true);

            if (empty($destination_url) || !filter_var($destination_url, FILTER_VALIDATE_URL)) {
                // Skip invalid or empty URLs
                $db->insert_link($scan_id, $post_id, $destination_url ?: 'N/A', get_the_title($post_id), '', 'Invalid or empty destination URL', 'skipped', 1, 'affiliate');
                continue;
            }

            // Check if this URL should be excluded
            if ($this->is_excluded($destination_url)) {
                $db->insert_link($scan_id, $post_id, $destination_url, get_the_title($post_id), '', 'URL excluded by whitelist/blacklist settings', 'skipped', 1, 'affiliate');
                continue;
            }

            // Check if this link was previously ignored to preserve the ignored status
            $previous_ignored = 0;
            $previous_link = isset( $prefetched_links[ $post_id ] ) ? $prefetched_links[ $post_id ] : null;
            if ($previous_link && isset($previous_link->ignored)) {
                $previous_ignored = intval($previous_link->ignored);
            }
            
            // Insert as pending for scan
            $affiliate_link_title = get_the_title($post_id);
            // translators: %1$s is affiliate link title, %2$s is destination URL
            $snippet = sprintf(__('Affiliate Link: %1$s → %2$s', 'frumbik-affiliate-hub'), $affiliate_link_title, $destination_url);
            
            $db->insert_link($scan_id, $post_id, $destination_url, $affiliate_link_title, $snippet, '', 'pending', $previous_ignored, 'affiliate');
            if ( ! $previous_ignored ) {
                $total++;
            }
            
            // Check if scan has been canceled during processing
            if ($total % 10 === 0) {
                $scan = $db->get_scan($scan_id);
                if ($scan && isset($scan->canceled) && $scan->canceled) {
                    break;
                }
            }
        }

        return $total;
    }

    /**
     * Scan all public posts and queue links into DB for a scan
     * Returns number of links queued
     */
    public function queue_all_posts($scan_id, $post_types = array(), $include_ignored = false, $force_rescan = false) {
        global $wpdb;
        // If no post_types provided, default to 'post' and 'page'
        if (empty($post_types) || !is_array($post_types)) {
            $post_types = array('post', 'page');
        }
        $per_page = 100;
        $page = 1;
        $total = 0;

        // Check if scan has been canceled before queuing
        $db = new DB();
        $scan = $db->get_scan($scan_id);
        if ($scan && isset($scan->canceled) && $scan->canceled) {
            return 0;
        }

        // Batch prefetch all content links from the previous scan to avoid N+1 queries.
        // Returns an associative array keyed by "url|post_id" for O(1) lookups.
        // Returns empty array on fresh install (no previous scan).
        $prefetched_content_links = $db->get_all_content_links_for_latest_scan();

        while (true) {
            $args = array(
                'post_type' => $post_types,
                'post_status' => 'publish',
                'posts_per_page' => $per_page,
                'paged' => $page,
                'fields' => 'ids',
            );

            $query = new \WP_Query($args);
            if (empty($query->posts)) {
                break;
            }

            foreach ($query->posts as $post_id) {
                $content = \get_post_field('post_content', $post_id);
                $links = $this->extract_links($content);
                foreach ($links as $link) {
                    // If excluded, record with a note explaining why and mark ignored
                    if (!empty($link['excluded']) && !empty($link['reason'])) {
                        $db->insert_link($scan_id, $post_id, $link['url'], $link['text'], $link['snippet'], $link['reason'], 'skipped', 1, 'content');
                    } else {
                        // Check if this content link was previously ignored — carry forward the flag.
                        // Uses prefetched lookup array instead of per-link DB query (N+1 fix).
                        $lookup_key = $link['url'] . '|' . $post_id;
                        $ignored_status = 0;
                        if ( isset( $prefetched_content_links[ $lookup_key ] ) ) {
                            $ignored_status = intval( $prefetched_content_links[ $lookup_key ]->ignored );
                        }

                        // Always insert — ignored links get ignored=1 and are filtered by
                        // get_pending_links() (WHERE ignored=0), so they won't be HTTP-checked.
                        // Removing the old `continue` ensures ignored links stay visible via
                        // "Show only ignored links" after re-scan.
                        $db->insert_link($scan_id, $post_id, $link['url'], $link['text'], $link['snippet'], '', 'pending', $ignored_status, 'content');
                        if ( ! $ignored_status ) {
                            $total++;
                        }
                    }
                }
            }

            $page++;
            \wp_reset_postdata();
        }

    // Update scan total count
    $db->update_scan($scan_id, array('total_urls' => $total));
    return $total;
    }

    public function extract_links($html) {
        $results = array();
        if (empty($html)) {
            return $results;
        }

    libxml_use_internal_errors(true);
        $doc = new \DOMDocument();
        $doc->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        $tags = $doc->getElementsByTagName('a');
        foreach ($tags as $tag) {
            $href = $tag->getAttribute('href');
            if (empty($href)) continue;
            $text = trim($tag->textContent);
            $snippet = substr(\wp_strip_all_tags($tag->C14N()), 0, 200);
            $url = $this->normalize_url($href);
            $excluded = false;
            $reason = '';
            // is_excluded can return a string reason or boolean
            $ex = $this->is_excluded($url);
            if ($ex === true) {
                $excluded = true;
                $reason = 'excluded';
            } elseif (is_string($ex) && !empty($ex)) {
                $excluded = true;
                $reason = $ex;
            }

            $row = array('url' => $url, 'text' => $text, 'snippet' => $snippet);
            if ($excluded) {
                $row['excluded'] = true;
                $row['reason'] = $reason;
            }
            $results[] = $row;
        }

        return $results;
    }

    private function normalize_url($url) {
        // Basic normalization: remove fragments, trim
        $url = trim($url);
        $parts = \wp_parse_url($url);
        if ($parts === false) return $url;
        $scheme = isset($parts['scheme']) ? $parts['scheme'] : '';
        if (empty($scheme)) {
            // relative URL, make absolute against site_url
            $url = \site_url($url);
        }
        $url = preg_replace('/#.*$/', '', $url);
        return $url;
    }

    private function is_excluded($url) {
        // Check blacklist and private IPs; return reason string or false
        $blacklist = \get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_LINK_SCANNER_BLACKLIST, '');
        $whitelist = \get_option(\Frumbik\AffiliateHub\Core\Constants::OPTION_LINK_SCANNER_WHITELIST, '');

        $host = \wp_parse_url($url, PHP_URL_HOST);
        if (empty($host)) return 'no_host';

        // Normalize lists
        $bl = array_map('trim', explode(',', $blacklist));
        $wl = array_filter(array_map('trim', explode(',', $whitelist)));

        // If whitelist provided and host not in it => exclude
        if (!empty($wl) && !in_array($host, $wl, true)) {
            return 'not_in_whitelist';
        }

        // Exact host match blacklist
        foreach ($bl as $b) {
            if (empty($b)) continue;
            if (stripos($host, $b) !== false) return 'blacklist';
        }

        // Private IP detection
        $ip = gethostbyname($host);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            if ($this->is_private_ip($ip)) return 'private_ip';
        }

        // Skip own-domain affiliate redirect URLs — scanning them triggers phantom click tracking.
        // The affiliate scan mode already checks destination URLs directly.
        if ( $this->is_own_affiliate_link( $url, $host ) ) {
            return 'own_affiliate_link';
        }

        return false;
    }

    private function is_private_ip($ip) {
        // CIDR ranges for private networks
        $private_ranges = array(
            '10.0.0.0/8',
            '172.16.0.0/12',
            '192.168.0.0/16',
            '127.0.0.0/8',
            '::1/128'
        );

        foreach ($private_ranges as $range) {
            list($subnet, $bits) = explode('/', $range);
            if (strpos($subnet, ':') !== false) {
                // IPv6 - simple ::1 check
                if ($ip === '::1' && $subnet === '::1') return true;
                continue;
            }
            $mask = ~((1 << (32 - $bits)) - 1);
            if ((ip2long($ip) & $mask) === (ip2long($subnet) & $mask)) return true;
        }
        return false;
    }

    /**
     * Check if a URL points to one of our own affiliate redirect links.
     *
     * Compares the URL's host against the site host, then checks whether the
     * path resolves to an affiliate_hub_link CPT post via _frumbik_full_slug.
     * Works for both prefixed (go/slug) and non-prefixed (slug) affiliate links.
     *
     * @param string $url  The full URL to check.
     * @param string $host The already-parsed host from the URL.
     * @return bool True if this URL is an own-domain affiliate redirect link.
     */
    private function is_own_affiliate_link( $url, $host ) {
        $site_host = \wp_parse_url( \home_url(), PHP_URL_HOST );

        // Not our domain.
        if ( empty( $host ) || 0 !== strcasecmp( $host, $site_host ) ) {
            return false;
        }

        // Extract path and strip leading/trailing slashes.
        $path = trim( (string) \wp_parse_url( $url, PHP_URL_PATH ), '/' );

        // Remove WP subdirectory from path if present.
        $home_path = trim( (string) \wp_parse_url( \home_url( '/' ), PHP_URL_PATH ), '/' );
        if ( ! empty( $home_path ) && 0 === strpos( $path, $home_path ) ) {
            $path = trim( substr( $path, strlen( $home_path ) ), '/' );
        }

        if ( empty( $path ) ) {
            return false;
        }

        global $wpdb;

        // Check _frumbik_full_slug meta — covers both prefixed and non-prefixed links.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time check per URL during scan.
        $found = $wpdb->get_var( $wpdb->prepare(
            "SELECT p.ID FROM %i p
             INNER JOIN %i pm ON p.ID = pm.post_id
             WHERE p.post_type = %s
             AND p.post_status = 'publish'
             AND pm.meta_key = '_frumbik_full_slug'
             AND pm.meta_value = %s
             LIMIT 1",
            $wpdb->posts,
            $wpdb->postmeta,
            \Frumbik\AffiliateHub\Core\Constants::POST_TYPE_AFFILIATE_LINK,
            $path
        ) );

        return ! empty( $found );
    }
}
