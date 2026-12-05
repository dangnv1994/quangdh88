<?php
/**
 * Amazon Link Transparency
 *
 * Ensures Amazon affiliate links are direct (no cloaking through /go/ redirects).
 * Amazon Associates TOS requires direct links to Amazon domains with visible partner tags.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Compliance
 */

namespace Frumbik\AffiliateHub\Modules\AmazonProducts\Compliance;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

class LinkTransparency {

	/**
	 * Instance-level cache for resolved cloaked link destinations.
	 * Prevents N+1 queries when the same cloaked URL appears multiple times.
	 *
	 * @var array<string, string>
	 */
	private array $destination_cache = array();

	/**
	 * All Amazon domains across marketplaces.
	 *
	 * @var string[]
	 */
	const AMAZON_DOMAINS = array(
		'www.amazon.com',
		'www.amazon.co.uk',
		'www.amazon.de',
		'www.amazon.fr',
		'www.amazon.it',
		'www.amazon.es',
		'www.amazon.ca',
		'www.amazon.co.jp',
		'www.amazon.in',
		'www.amazon.com.au',
		'www.amazon.com.br',
		'www.amazon.com.mx',
		'www.amazon.sg',
		'www.amazon.nl',
		'www.amazon.sa',
		'www.amazon.ae',
		'www.amazon.se',
		'www.amazon.pl',
		'www.amazon.com.be',
		'www.amazon.com.tr',
		'www.amazon.eg',
		'www.amazon.co.za',
	);

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public function init(): void {
		\add_filter( 'the_content', array( $this, 'enforce_direct_links' ), 98 );
	}

	/**
	 * Replace cloaked /go/ links that point to Amazon with direct Amazon URLs.
	 *
	 * Runs at priority 98, before DisclaimerManager at 99.
	 * Only processes singular frontend content.
	 *
	 * @param string $content Post content HTML.
	 * @return string Modified content with direct Amazon links.
	 */
	public function enforce_direct_links( string $content ): string {
		if ( \is_admin() || ! \is_singular() ) {
			return $content;
		}

		if ( empty( $content ) ) {
			return $content;
		}

		$link_prefix = \get_option( Constants::OPTION_LINK_PREFIX, 'go' );
		$site_url    = \home_url();

		// Match all <a> tags with href attributes.
		$pattern = '/<a\s[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>/i';

		if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
			return $content;
		}

		foreach ( $matches as $match ) {
			$full_tag = $match[0];
			$href     = $match[1];

			// Check if this is a cloaked link using the site's link prefix.
			if ( ! $this->is_cloaked_amazon_link( $href, $site_url, $link_prefix ) ) {
				continue;
			}

			// Extract ASIN from the destination URL if stored in post meta.
			$direct_url = $this->resolve_cloaked_to_direct( $href, $site_url, $link_prefix );

			if ( empty( $direct_url ) ) {
				continue;
			}

			// Replace the href in the tag.
			$new_tag = str_replace(
				'href="' . $href . '"',
				'href="' . \esc_url( $direct_url ) . '"',
				$full_tag
			);
			// Also handle single-quoted hrefs.
			$new_tag = str_replace(
				"href='" . $href . "'",
				'href="' . \esc_url( $direct_url ) . '"',
				$new_tag
			);

			// Ensure rel attributes include nofollow sponsored.
			if ( strpos( $new_tag, 'rel=' ) === false ) {
				$new_tag = str_replace( '<a ', '<a rel="nofollow sponsored noopener" ', $new_tag );
			}

			$content = str_replace( $full_tag, $new_tag, $content );
		}

		return $content;
	}

	/**
	 * Scan content for Amazon link transparency issues.
	 *
	 * Returns categorized arrays of Amazon URLs found in the content.
	 *
	 * @param string $content Post content HTML.
	 * @return array{direct: string[], cloaked: string[], missing_tag: string[]}
	 */
	public function scan_content( string $content ): array {
		$result = array(
			'direct'      => array(),
			'cloaked'     => array(),
			'missing_tag' => array(),
		);

		if ( empty( $content ) ) {
			return $result;
		}

		$link_prefix = \get_option( Constants::OPTION_LINK_PREFIX, 'go' );
		$site_url    = \home_url();

		// Match all <a> tags with href attributes.
		$pattern = '/<a\s[^>]*href\s*=\s*["\']([^"\']+)["\'][^>]*>/i';

		if ( ! preg_match_all( $pattern, $content, $matches, PREG_SET_ORDER ) ) {
			return $result;
		}

		foreach ( $matches as $match ) {
			$href = $match[1];

			// Check for cloaked links (/go/ prefix pointing to Amazon).
			if ( $this->is_cloaked_amazon_link( $href, $site_url, $link_prefix ) ) {
				$result['cloaked'][] = $href;
				continue;
			}

			// Check for direct Amazon links.
			if ( $this->is_amazon_url( $href ) ) {
				// Check if partner tag is present.
				$parsed = wp_parse_url( $href );
				$query  = array();

				if ( ! empty( $parsed['query'] ) ) {
					parse_str( $parsed['query'], $query );
				}

				if ( empty( $query['tag'] ) ) {
					$result['missing_tag'][] = $href;
				} else {
					$result['direct'][] = $href;
				}
			}
		}

		return $result;
	}

	/**
	 * Check if a URL is an Amazon domain.
	 *
	 * @param string $url URL to check.
	 * @return bool True if the URL host matches an Amazon domain.
	 */
	public function is_amazon_url( string $url ): bool {
		$parsed = wp_parse_url( $url );

		if ( empty( $parsed['host'] ) ) {
			return false;
		}

		$host = strtolower( $parsed['host'] );

		return in_array( $host, self::AMAZON_DOMAINS, true );
	}

	/**
	 * Ensure a partner tag is present in an Amazon URL.
	 *
	 * Adds or replaces the `tag` query parameter.
	 *
	 * @param string $url Amazon URL.
	 * @param string $tag Partner tag to set.
	 * @return string URL with partner tag.
	 */
	public function ensure_partner_tag( string $url, string $tag ): string {
		if ( empty( $tag ) || empty( $url ) ) {
			return $url;
		}

		return \add_query_arg( 'tag', $tag, $url );
	}

	/**
	 * Check if a URL is a cloaked affiliate link that resolves to Amazon.
	 *
	 * Detects links using the site's /go/ prefix that have an Amazon destination
	 * stored in the affiliate link's post meta.
	 *
	 * @param string $href       The URL to check.
	 * @param string $site_url   The site's home URL.
	 * @param string $link_prefix The affiliate link prefix (e.g. 'go').
	 * @return bool True if the link is a cloaked Amazon redirect.
	 */
	private function is_cloaked_amazon_link( string $href, string $site_url, string $link_prefix ): bool {
		// Must start with our site URL.
		if ( stripos( $href, $site_url ) !== 0 ) {
			return false;
		}

		// Must contain the link prefix pattern (e.g., /go/).
		$prefix_pattern = '/' . preg_quote( $link_prefix, '/' ) . '/';
		if ( ! preg_match( '#' . $prefix_pattern . '#', $href ) ) {
			return false;
		}

		// Try to find the affiliate link post and check its destination.
		$destination = $this->get_cloaked_destination( $href, $site_url, $link_prefix );

		return ! empty( $destination ) && $this->is_amazon_url( $destination );
	}

	/**
	 * Resolve a cloaked /go/ link to its direct Amazon URL with partner tag.
	 *
	 * @param string $href       The cloaked URL.
	 * @param string $site_url   The site's home URL.
	 * @param string $link_prefix The affiliate link prefix.
	 * @return string Direct Amazon URL, or empty string on failure.
	 */
	private function resolve_cloaked_to_direct( string $href, string $site_url, string $link_prefix ): string {
		$destination = $this->get_cloaked_destination( $href, $site_url, $link_prefix );

		if ( empty( $destination ) || ! $this->is_amazon_url( $destination ) ) {
			return '';
		}

		// Get the default partner tag.
		$tag = \get_option( Constants::OPTION_AMAZON_PAAPI_PARTNER_TAG, '' );

		if ( empty( $tag ) ) {
			// Try partner tags map for the default marketplace.
			$marketplace  = \get_option( Constants::OPTION_AMAZON_DEFAULT_MARKETPLACE, 'US' );
			$partner_tags = \get_option( Constants::OPTION_AMAZON_PARTNER_TAGS, '' );

			if ( ! empty( $partner_tags ) ) {
				$tags_map = json_decode( $partner_tags, true );

				if ( is_array( $tags_map ) && ! empty( $tags_map[ $marketplace ] ) ) {
					$tag = $tags_map[ $marketplace ];
				}
			}
		}

		if ( ! empty( $tag ) ) {
			$destination = $this->ensure_partner_tag( $destination, $tag );
		}

		return $destination;
	}

	/**
	 * Get the destination URL of a cloaked affiliate link.
	 *
	 * Extracts the slug from the /go/ URL and looks up the destination
	 * from the affiliate link's post meta.
	 *
	 * @param string $href       The cloaked URL.
	 * @param string $site_url   The site's home URL.
	 * @param string $link_prefix The affiliate link prefix.
	 * @return string Destination URL, or empty string on failure.
	 */
	private function get_cloaked_destination( string $href, string $site_url, string $link_prefix ): string {
		// Check instance cache first to avoid N+1 queries.
		if ( isset( $this->destination_cache[ $href ] ) ) {
			return $this->destination_cache[ $href ];
		}

		// Extract the slug from the cloaked URL.
		// Pattern: {site_url}/{link_prefix}/{slug}/
		$path = str_ireplace( $site_url, '', $href );
		$path = trim( $path, '/' );

		// Remove the prefix to get the slug.
		$prefix_with_slash = $link_prefix . '/';

		if ( stripos( $path, $prefix_with_slash ) !== 0 ) {
			$this->destination_cache[ $href ] = '';
			return '';
		}

		$slug = substr( $path, strlen( $prefix_with_slash ) );
		$slug = trim( $slug, '/' );

		if ( empty( $slug ) ) {
			$this->destination_cache[ $href ] = '';
			return '';
		}

		// Look up the affiliate link post by slug (stored in meta).
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off lookup to resolve cloaked link at render time.
		$post_id = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT post_id FROM %i WHERE meta_key = %s AND meta_value = %s LIMIT 1",
				$wpdb->postmeta,
				Constants::META_FULL_SLUG,
				$slug
			)
		);

		if ( empty( $post_id ) ) {
			// Try looking up by post_name (WP slug).
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fallback slug lookup.
			$post_id = $wpdb->get_var(
				$wpdb->prepare(
					"SELECT ID FROM %i WHERE post_name = %s AND post_type = %s LIMIT 1",
					$wpdb->posts,
					$slug,
					Constants::POST_TYPE_AFFILIATE_LINK
				)
			);
		}

		if ( empty( $post_id ) ) {
			$this->destination_cache[ $href ] = '';
			return '';
		}

		$destination = \get_post_meta( (int) $post_id, Constants::META_DESTINATION_URL, true );
		$result      = is_string( $destination ) ? $destination : '';

		$this->destination_cache[ $href ] = $result;
		return $result;
	}
}
