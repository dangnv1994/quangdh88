<?php
/**
 * Social publishing module.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules\Social;

use AiAffiliateHub\Modules\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

class Module extends BaseModule {
	protected function get_id() {
		return 'social';
	}
}
