<?php
/**
 * AI review generation module.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Modules\AIReview;

use AiAffiliateHub\Modules\Module as BaseModule;

defined( 'ABSPATH' ) || exit;

class Module extends BaseModule {
	protected function get_id() {
		return 'ai_review';
	}
}
