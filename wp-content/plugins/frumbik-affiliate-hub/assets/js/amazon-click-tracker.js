/**
 * Amazon Product Click Tracker
 *
 * Tracks clicks on Amazon product links via navigator.sendBeacon (non-blocking).
 * Does NOT prevent default navigation — user goes to Amazon immediately.
 *
 * Expects global `afhAmazonTracker` with:
 *   - ajax_url  (string) admin-ajax.php URL
 *   - nonce     (string) AJAX nonce
 *   - post_id   (number) current post/page ID
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts
 * @since 2.0.0
 */
(function() {
	'use strict';

	// Bail early if config is missing.
	if ( typeof window.afhAmazonTracker === 'undefined' ) {
		return;
	}

	var config = window.afhAmazonTracker;

	if ( ! config.ajax_url || ! config.nonce ) {
		return;
	}

	/**
	 * Send tracking data via navigator.sendBeacon (preferred) or XMLHttpRequest (fallback).
	 *
	 * @param {FormData} formData
	 */
	function sendTrackingData( formData ) {
		// Prefer sendBeacon — survives page unload/navigation.
		if ( navigator.sendBeacon ) {
			navigator.sendBeacon( config.ajax_url, formData );
			return;
		}

		// Fallback: async XMLHttpRequest (fire-and-forget).
		try {
			var xhr = new XMLHttpRequest();
			xhr.open( 'POST', config.ajax_url, true );
			xhr.send( formData );
		} catch ( e ) {
			// Silently fail — tracking is non-critical.
		}
	}

	/**
	 * Handle click events on Amazon tracking links.
	 *
	 * @param {Event} event
	 */
	function handleClick( event ) {
		// Walk up from event.target to find the tracked link.
		var link = event.target.closest( 'a[data-afh-amazon-track]' );

		if ( ! link ) {
			return;
		}

		// Extract data attributes from the link and its parent product container.
		var asin        = link.getAttribute( 'data-afh-amazon-track' ) || '';
		var container   = link.closest( '[data-afh-asin]' );
		var marketplace = '';
		var blockType   = '';
		var position    = '';

		if ( container ) {
			marketplace = container.getAttribute( 'data-afh-marketplace' ) || '';
			blockType   = container.getAttribute( 'data-afh-block-type' ) || '';
			position    = container.getAttribute( 'data-afh-position' ) || '';
		}

		// Also check the link itself for overrides.
		if ( ! marketplace && link.getAttribute( 'data-afh-marketplace' ) ) {
			marketplace = link.getAttribute( 'data-afh-marketplace' );
		}

		if ( ! asin ) {
			return;
		}

		// Build FormData payload (works with sendBeacon).
		var formData = new FormData();
		formData.append( 'action',       'frumbik_amazon_track_click' );
		formData.append( 'nonce',        config.nonce );
		formData.append( 'asin',         asin );
		formData.append( 'marketplace',  marketplace );
		formData.append( 'display_type', blockType );
		formData.append( 'position',     position );
		formData.append( 'post_id',      config.post_id || 0 );

		sendTrackingData( formData );

		// Google Analytics 4 event tracking (gtag or dataLayer fallback for
		// GTM setups without a global gtag; send_to routes the event to the
		// property configured in the plugin).
		if ( window.frumbikGAConfig && window.frumbikGAConfig.enabled ) {
			var prefix = window.frumbikGAConfig.eventPrefix || 'afh_';
			var gaParams = {
				event_category: 'affiliate',
				asin: asin,
				marketplace: marketplace,
				display_type: blockType,
				page_url: window.location.href
			};

			if ( typeof window.gtag === 'function' ) {
				if ( window.frumbikGAConfig.measurementId ) {
					gaParams.send_to = window.frumbikGAConfig.measurementId;
				}
				window.gtag( 'event', prefix + 'amazon_click', gaParams );
			} else if ( window.dataLayer && typeof window.dataLayer.push === 'function' ) {
				gaParams.event = prefix + 'amazon_click';
				window.dataLayer.push( gaParams );
			}
		}

		// Do NOT preventDefault — let the browser navigate to Amazon.
	}

	// Use capture phase to intercept before any other handlers.
	document.addEventListener( 'click', handleClick, true );

})();
