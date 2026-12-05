<?php
/**
 * Base class for feature modules.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules;

defined( 'ABSPATH' ) || exit;

abstract class Module {
	/**
	 * Return the module identifier used for its initialization hook.
	 *
	 * @return string
	 */
	abstract protected function get_id();

	/**
	 * Initialize the module extension point.
	 *
	 * @return void
	 */
	public function init() {
		do_action( 'aah_module_' . sanitize_key( $this->get_id() ) . '_init', $this );
	}
}
