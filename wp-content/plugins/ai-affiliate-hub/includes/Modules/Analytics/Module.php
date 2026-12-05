<?php
/**
 * Affiliate analytics module.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules\Analytics;

use AiAffiliateHub\Modules\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

class Module extends BaseModule {
	protected function get_id() {
		return 'analytics';
	}

	/**
	 * Create the report query service.
	 *
	 * @return Reports
	 */
	public function reports() {
		return new Reports();
	}
}
