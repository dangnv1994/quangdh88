<?php
/**
 * Main plugin bootstrap.
 *
 * @package AiAffiliateHub
 */

namespace AiAffiliateHub\Core;

use AiAffiliateHub\Admin\Admin;
use AiAffiliateHub\Frontend\Frontend;
use AiAffiliateHub\Integrations\Shopee\Sync as ShopeeSync;
use AiAffiliateHub\Modules\Affiliate\Module as AffiliateModule;
use AiAffiliateHub\Modules\AIContent\Module as AIContentModule;
use AiAffiliateHub\Modules\AIReview\Module as AIReviewModule;
use AiAffiliateHub\Modules\Analytics\Module as AnalyticsModule;
use AiAffiliateHub\Modules\Products\Module as ProductsModule;
use AiAffiliateHub\Modules\Social\Module as SocialModule;
use AiAffiliateHub\Modules\Tracking\Module as TrackingModule;
use AiAffiliateHub\REST\Rest;

defined( 'ABSPATH' ) || exit;

class Plugin {
	/**
	 * Start the plugin components.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( Installer::class, 'maybe_upgrade' ), 1 );

		$modules = array(
			new ProductsModule(),
			new AffiliateModule(),
			new AIContentModule(),
			new AIReviewModule(),
			new SocialModule(),
			new TrackingModule(),
			new AnalyticsModule(),
		);

		foreach ( $modules as $module ) {
			$module->init();
		}

		( new Rest() )->init();
		( new Frontend() )->init();
		( new ShopeeSync() )->init();

		if ( is_admin() ) {
			( new Admin() )->init();
		}

		do_action( 'aah_loaded', $this );
	}
}
