<?php
/**
 * Daily Shopee affiliate offer synchronization.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Integrations\Shopee;

defined( 'ABSPATH' ) || exit;

class Sync {
	const DAILY_HOOK = 'aah_shopee_daily_sync';
	const BATCH_HOOK = 'aah_shopee_daily_sync_batch';
	const STATE_KEY  = 'aah_shopee_sync_state';

	/**
	 * Register cron callbacks and ensure the daily event exists.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( $this, 'ensure_schedule' ), 2 );
		add_action( self::DAILY_HOOK, array( $this, 'start_sync' ) );
		add_action( self::BATCH_HOOK, array( $this, 'process_batch' ) );
	}

	/**
	 * Schedule the next 23:00 run using the WordPress site timezone.
	 *
	 * @return void
	 */
	public function ensure_schedule() {
		if ( ! $this->has_api_credentials() ) {
			wp_clear_scheduled_hook( self::DAILY_HOOK );
			wp_clear_scheduled_hook( self::BATCH_HOOK );
			return;
		}

		if ( wp_next_scheduled( self::DAILY_HOOK ) ) {
			return;
		}

		$this->schedule_next_daily_run();
	}

	/**
	 * Begin a new sync or resume a previous unfinished run.
	 *
	 * @return void
	 */
	public function start_sync() {
		if ( ! $this->has_api_credentials() ) {
			$this->save_failure( __( 'Shopee Affiliate Open API credentials are not configured.', 'ai-affiliate-hub' ) );
			return;
		}

		$this->schedule_next_daily_run();
		$state = get_option( self::STATE_KEY, array() );

		if ( is_array( $state ) && isset( $state['status'] ) && 'running' === $state['status'] ) {
			if ( ! wp_next_scheduled( self::BATCH_HOOK ) ) {
				$this->schedule_batch();
			}
			return;
		}

		update_option(
			self::STATE_KEY,
			array(
				'status'       => 'running',
				'offset'       => 0,
				'processed'    => 0,
				'created'      => 0,
				'updated'      => 0,
				'started_at'   => time(),
				'completed_at' => 0,
				'error'        => '',
			),
			false
		);
		$this->schedule_batch();
	}

	/**
	 * Import one page and schedule the next page if needed.
	 *
	 * @return void
	 */
	public function process_batch() {
		$state = get_option( self::STATE_KEY, array() );
		if ( ! is_array( $state ) || ! isset( $state['status'] ) || 'running' !== $state['status'] ) {
			return;
		}

		$offset = isset( $state['offset'] ) ? absint( $state['offset'] ) : 0;
		$result = ( new Importer() )->import_page( $offset );
		if ( is_wp_error( $result ) ) {
			$this->save_failure( $result->get_error_message(), $state );
			return;
		}

		$state['processed'] = ( isset( $state['processed'] ) ? absint( $state['processed'] ) : 0 ) + absint( $result['processed'] );
		$state['created']   = ( isset( $state['created'] ) ? absint( $state['created'] ) : 0 ) + absint( $result['created'] );
		$state['updated']   = ( isset( $state['updated'] ) ? absint( $state['updated'] ) : 0 ) + absint( $result['updated'] );

		if ( ! empty( $result['has_more'] ) ) {
			$state['offset'] = absint( $result['next_offset'] );
			update_option( self::STATE_KEY, $state, false );
			$this->schedule_batch();
			return;
		}

		$state['status']       = 'completed';
		$state['completed_at'] = time();
		$state['error']        = '';
		update_option( self::STATE_KEY, $state, false );
	}

	/**
	 * Schedule the next local 23:00 timestamp.
	 *
	 * @return void
	 */
	private function schedule_next_daily_run() {
		if ( wp_next_scheduled( self::DAILY_HOOK ) ) {
			return;
		}

		$now  = current_datetime();
		$next = $now->setTime( 23, 0, 0 );
		if ( $next <= $now ) {
			$next = $next->modify( '+1 day' );
		}

		$scheduled = wp_schedule_single_event( $next->getTimestamp(), self::DAILY_HOOK );
		if ( ! $scheduled ) {
			error_log( 'AI Affiliate Hub: Could not schedule the daily Shopee sync.' );
		}
	}

	/**
	 * Schedule the next page in the current synchronization.
	 *
	 * @return void
	 */
	private function schedule_batch() {
		if ( ! wp_next_scheduled( self::BATCH_HOOK ) ) {
			$scheduled = wp_schedule_single_event( time() + 5, self::BATCH_HOOK );
			if ( ! $scheduled ) {
				error_log( 'AI Affiliate Hub: Could not schedule the next Shopee sync page.' );
			}
		}
	}

	/**
	 * Mark the current synchronization as failed.
	 *
	 * @param string $message Error message.
	 * @param array  $state   Existing sync state.
	 * @return void
	 */
	private function save_failure( $message, $state = array() ) {
		$state['status']       = 'failed';
		$state['completed_at'] = time();
		$state['error']        = sanitize_text_field( $message );
		update_option( self::STATE_KEY, $state, false );
		error_log( 'AI Affiliate Hub: Daily Shopee sync failed. ' . $state['error'] );
	}

	/**
	 * Check whether Shopee Open API credentials are configured.
	 *
	 * @return bool
	 */
	private function has_api_credentials() {
		$settings = get_option( 'aah_shopee_settings', array() );
		return is_array( $settings )
			&& ! empty( $settings['app_id'] )
			&& ! empty( $settings['secret'] )
			&& is_string( $settings['app_id'] )
			&& is_string( $settings['secret'] )
			&& '' !== trim( $settings['app_id'] )
			&& '' !== trim( $settings['secret'] );
	}
}
