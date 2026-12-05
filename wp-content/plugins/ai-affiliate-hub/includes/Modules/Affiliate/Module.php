<?php
/**
 * Affiliate program module.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules\Affiliate;

use AiAffiliateHub\Modules\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

class Module extends BaseModule {
	protected function get_id() {
		return 'affiliate';
	}
}
