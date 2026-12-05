<?php
/**
 * GA4 Measurement Protocol sender
 *
 * Server-side delivery of affiliate click events to Google Analytics 4.
 * Covers the clicks that client-side gtag can architecturally never see:
 * visitors entering /go/... links directly (e-mail, social media, QR codes,
 * messengers) never load a page of the site, so no JavaScript runs. The
 * redirect request itself is the only place these clicks are observable —
 * and PHP is already in that path.
 *
 * Design (hybrid split, no double counting — GA4 does not deduplicate
 * custom events):
 * - on-site clicks (traffic_source = internal) -> client-side gtag/dataLayer,
 * - off-site clicks                            -> this class, fired after the
 *   redirect response has been flushed (zero visitor-facing cost).
 *
 * @package AffiliateHub
 * @subpackage Modules\GoogleAnalytics
 * @since 2.3.0
 */

namespace Frumbik\AffiliateHub\Modules\GoogleAnalytics;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use Frumbik\AffiliateHub\Core\Constants;

/**
 * Sends affiliate click events via the GA4 Measurement Protocol.
 */
class MeasurementProtocol {

	/**
	 * Production Measurement Protocol endpoint.
	 */
	private const ENDPOINT = 'https://www.google-analytics.com/mp/collect';

	/**
	 * GA4 limit for event parameter values (standard properties).
	 */
	private const MAX_PARAM_VALUE_LENGTH = 100;

	/**
	 * Whether server-side sending is configured.
	 *
	 * @return bool
	 */
	public static function is_enabled(): bool {
		return '1' === \get_option( Constants::OPTION_GA_ENABLED, '0' )
			&& '' !== (string) \get_option( Constants::OPTION_GA_MEASUREMENT_ID, '' )
			&& '' !== (string) \get_option( Constants::OPTION_GA_API_SECRET, '' );
	}

	/**
	 * Capture the visitor's GA identifiers from request cookies.
	 *
	 * MUST be called in the redirect request context (cookies are live there;
	 * a wp-cron context has none). Without a real client_id GA4 would record
	 * the event as a brand-new user with "Unassigned" attribution, so by
	 * default no cookie means no event (see frumbik_ga_mp_send_without_cookie).
	 *
	 * Cookie formats:
	 * - `_ga`              : "GA1.1.1234567890.1234567890" -> client_id = last two segments.
	 * - `_ga_<STREAM-ID>`  : "GS1.1.<session_id>.<session_number>.<...>" (dot-separated, pre-05/2025)
	 *                        or "GS2.1.s<session_id>$o<session_number>$g..." ($-separated,
	 *                        letter-prefixed fields). Both formats must be supported —
	 *                        old cookies live for up to 2 years.
	 *
	 * @return array{client_id:string,session_id:string,session_number:int}|null
	 */
	public static function capture_context(): ?array {
		$ga_cookie = isset( $_COOKIE['_ga'] )
			? \sanitize_text_field( \wp_unslash( $_COOKIE['_ga'] ) )
			: '';

		if ( '' === $ga_cookie ) {
			return null;
		}

		$parts = explode( '.', $ga_cookie );
		if ( count( $parts ) < 4 ) {
			return null;
		}

		$client_id = $parts[ count( $parts ) - 2 ] . '.' . $parts[ count( $parts ) - 1 ];
		if ( ! preg_match( '/^\d+\.\d+$/', $client_id ) ) {
			return null;
		}

		$context = array(
			'client_id'      => $client_id,
			'session_id'     => '',
			'session_number' => 0,
		);

		$measurement_id = (string) \get_option( Constants::OPTION_GA_MEASUREMENT_ID, '' );
		$stream_id      = strtoupper( str_replace( 'G-', '', $measurement_id ) );
		$session_cookie = '_ga_' . $stream_id;

		if ( '' !== $stream_id && isset( $_COOKIE[ $session_cookie ] ) ) {
			$raw = \sanitize_text_field( \wp_unslash( $_COOKIE[ $session_cookie ] ) );

			// Strip the "GS<version>.<domain-depth>." prefix.
			if ( preg_match( '/^GS\d+\.\d+\.(.+)$/', $raw, $m ) ) {
				$body = $m[1];

				if ( false !== strpos( $body, '$' ) ) {
					// GS2.1 format: "$"-separated, letter-prefixed fields
					// (s = session id, o = session number).
					foreach ( explode( '$', $body ) as $field ) {
						if ( strlen( $field ) < 2 ) {
							continue;
						}
						$key   = $field[0];
						$value = substr( $field, 1 );
						if ( 's' === $key && ctype_digit( $value ) ) {
							$context['session_id'] = $value;
						} elseif ( 'o' === $key && ctype_digit( $value ) ) {
							$context['session_number'] = (int) $value;
						}
					}
				} else {
					// GS1.1 format: dot-separated "<session_id>.<session_number>.<...>".
					$segments = explode( '.', $body );
					if ( isset( $segments[0] ) && ctype_digit( $segments[0] ) ) {
						$context['session_id'] = $segments[0];
					}
					if ( isset( $segments[1] ) && ctype_digit( $segments[1] ) ) {
						$context['session_number'] = (int) $segments[1];
					}
				}
			}
		}

		return $context;
	}

	/**
	 * Send an affiliate click event to GA4.
	 *
	 * @param array      $click_data Click row data (link_id, traffic_source, ...).
	 * @param array|null $ga_context Result of capture_context() taken in the
	 *                               redirect request, or null when unavailable.
	 * @return bool Whether a request was dispatched.
	 */
	public static function send_click_event( array $click_data, ?array $ga_context ) {
		if ( ! self::is_enabled() ) {
			return false;
		}

		if ( null === $ga_context || empty( $ga_context['client_id'] ) ) {
			/**
			 * Allow sending events for visitors without a GA cookie.
			 *
			 * Disabled by default: such events appear in GA4 as artificial new
			 * users with "Unassigned" attribution. Enable only if raw counting
			 * matters more than attribution quality.
			 *
			 * @since 2.3.0
			 *
			 * @param bool  $send       Whether to send without a cookie.
			 * @param array $click_data Click row data.
			 */
			if ( ! \apply_filters( 'frumbik_ga_mp_send_without_cookie', false, $click_data ) ) {
				return false;
			}

			$ga_context = array(
				'client_id'      => \wp_rand( 1000000000, 2147483647 ) . '.' . time(),
				'session_id'     => '',
				'session_number' => 0,
			);
		}

		$event_prefix = (string) \get_option( Constants::OPTION_GA_EVENT_PREFIX, 'afh_' );
		$event_name   = EventMapper::validate_event_name( $event_prefix . 'affiliate_click' );

		$link_id = (int) ( $click_data['link_id'] ?? 0 );

		$params = EventMapper::affiliate_event(
			array(
				'link_id'     => $link_id,
				'slug'        => $link_id ? (string) \get_post_field( 'post_name', $link_id ) : '',
				'destination' => $link_id ? (string) \get_post_meta( $link_id, Constants::META_DESTINATION_URL, true ) : '',
				'title'       => $link_id ? (string) \get_the_title( $link_id ) : '',
				'category'    => '',
			)
		);

		$params['traffic_source'] = (string) ( $click_data['traffic_source'] ?? '' );
		// Marks the delivery channel and enables auditing/deduplication in
		// BigQuery exports (GA4 itself does not deduplicate custom events).
		$params['event_id']             = \wp_generate_uuid4();
		$params['delivery']             = 'measurement_protocol';
		$params['engagement_time_msec'] = 1;

		if ( '' !== ( $ga_context['session_id'] ?? '' ) ) {
			$params['session_id'] = $ga_context['session_id'];
			if ( ! empty( $ga_context['session_number'] ) ) {
				$params['ga_session_number'] = (int) $ga_context['session_number'];
			}
		}

		// GA4 limits: parameter values <= 100 characters; drop empty strings.
		foreach ( $params as $key => $value ) {
			if ( is_string( $value ) ) {
				$value = substr( $value, 0, self::MAX_PARAM_VALUE_LENGTH );
			}
			if ( '' === $value || null === $value ) {
				unset( $params[ $key ] );
				continue;
			}
			$params[ $key ] = $value;
		}

		$payload = array(
			'client_id' => $ga_context['client_id'],
			'events'    => array(
				array(
					'name'   => $event_name,
					'params' => $params,
				),
			),
		);

		/**
		 * Filter the Measurement Protocol payload before sending.
		 * Return an empty value to abort the send.
		 *
		 * @since 2.3.0
		 *
		 * @param array $payload    MP payload (client_id + events).
		 * @param array $click_data Click row data.
		 */
		$payload = \apply_filters( 'frumbik_ga_mp_payload', $payload, $click_data );
		if ( empty( $payload ) ) {
			return false;
		}

		/**
		 * Filter the Measurement Protocol endpoint.
		 *
		 * Useful for testing (point at /debug/mp/collect to receive
		 * validationMessages — the production endpoint always returns 2xx
		 * and stays silent about errors).
		 *
		 * @since 2.3.0
		 *
		 * @param string $endpoint Endpoint URL without query args.
		 */
		$endpoint = \apply_filters( 'frumbik_ga_mp_endpoint', self::ENDPOINT );

		$url = \add_query_arg(
			array(
				'measurement_id' => (string) \get_option( Constants::OPTION_GA_MEASUREMENT_ID, '' ),
				'api_secret'     => (string) \get_option( Constants::OPTION_GA_API_SECRET, '' ),
			),
			$endpoint
		);

		/**
		 * Filter whether the MP request should block. Non-blocking by default;
		 * tests flip this to read the (debug endpoint) response.
		 *
		 * @since 2.3.0
		 *
		 * @param bool $blocking Whether to wait for the response.
		 */
		$blocking = (bool) \apply_filters( 'frumbik_ga_mp_blocking', false );

		$response = \wp_remote_post(
			$url,
			array(
				'timeout'  => $blocking ? 5 : 2,
				'blocking' => $blocking,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => \wp_json_encode( $payload ),
			)
		);

		/**
		 * Fires after a Measurement Protocol send attempt (diagnostics).
		 *
		 * @since 2.3.0
		 *
		 * @param array|\WP_Error $response wp_remote_post() result.
		 * @param array           $payload  Sent payload.
		 */
		\do_action( 'frumbik_ga_mp_sent', $response, $payload );

		return ! \is_wp_error( $response );
	}
}
