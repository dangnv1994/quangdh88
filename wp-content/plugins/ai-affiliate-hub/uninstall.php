<?php
/**
 * Remove plugin-owned settings on uninstall.
 *
 * @package AiAffiliateHub
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'aah_version' );
