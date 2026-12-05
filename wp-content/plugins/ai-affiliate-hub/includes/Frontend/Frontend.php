<?php
/**
 * Frontend initialization.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Frontend;

defined( 'ABSPATH' ) || exit;

class Frontend {
	/**
	 * Register the frontend extension point.
	 *
	 * @return void
	 */
	public function init() {
		do_action( 'aah_frontend_init', $this );
	}
}
