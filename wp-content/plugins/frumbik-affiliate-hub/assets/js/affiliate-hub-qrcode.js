/**
 * Affiliate Hub - QR Code Modal
 *
 * Provides a modal dialog for generating and downloading QR codes
 * for affiliate link cloaked URLs. Requires the QRCode library
 * (qrcode-generator.min.js) and jQuery.
 *
 * @package AffiliateHub
 * @since   1.5.0
 */
(function( $ ) {
	'use strict';

	var AffHubQR = {

		/** Element that opened the modal — restored on close. */
		_trigger: null,

		/**
		 * Initialize the QR code feature.
		 */
		init: function() {
			this.createModal();
			this.bindEvents();
		},

		/**
		 * Create the modal HTML and append it to the body.
		 */
		createModal: function() {
			var downloadLabel = ( typeof frumbikQR !== 'undefined' && frumbikQR.downloadLabel )
				? frumbikQR.downloadLabel
				: 'Download PNG';

			var closeLabel = ( typeof frumbikQR !== 'undefined' && frumbikQR.closeLabel )
				? frumbikQR.closeLabel
				: 'Close';

			var html = '<div id="affhub-qr-overlay" style="display:none;">' +
				'<div id="affhub-qr-modal" role="dialog" aria-modal="true" aria-labelledby="affhub-qr-title">' +
					'<button type="button" id="affhub-qr-close" aria-label="' + closeLabel + '">&times;</button>' +
					'<h3 id="affhub-qr-title"></h3>' +
					'<div id="affhub-qr-container"></div>' +
					'<p id="affhub-qr-url"></p>' +
					'<div class="affhub-qr-actions">' +
						'<button type="button" class="button button-primary" id="affhub-qr-download">' +
							downloadLabel +
						'</button>' +
					'</div>' +
				'</div>' +
			'</div>';

			$( 'body' ).append( html );
		},

		/**
		 * Bind all event handlers.
		 */
		bindEvents: function() {
			var self = this;

			// Open modal when QR button is clicked.
			$( document ).on( 'click', '.affiliate-hub-qr-btn', function( e ) {
				e.preventDefault();
				self._trigger = this;
				var url   = $( this ).data( 'url' );
				var title = $( this ).data( 'title' ) || '';
				if ( url ) {
					self.showQR( url, title );
				}
			});

			// Close modal via close button.
			$( document ).on( 'click', '#affhub-qr-close', function() {
				AffHubQR.closeModal();
			});

			// Close modal when clicking directly on the overlay (not on the inner dialog).
			$( document ).on( 'click', '#affhub-qr-overlay', function( e ) {
				if ( e.target === this ) {
					AffHubQR.closeModal();
				}
			});

			// Close modal with Escape key.
			$( document ).on( 'keydown', function( e ) {
				if ( 'Escape' === e.key && $( '#affhub-qr-overlay' ).is( ':visible' ) ) {
					AffHubQR.closeModal();
				}
			});

			// Download button.
			$( document ).on( 'click', '#affhub-qr-download', function( e ) {
				e.preventDefault();
				self.downloadQR();
			});
		},

		/**
		 * Generate and display a QR code in the modal.
		 *
		 * @param {string} url   The URL to encode.
		 * @param {string} title The link title to display.
		 */
		showQR: function( url, title ) {
			var container = document.getElementById( 'affhub-qr-container' );
			container.innerHTML = '';

			// Generate QR code using the QRCode library.
			new QRCode( container, {
				text:         url,
				width:        300,
				height:       300,
				colorDark:    '#000000',
				colorLight:   '#ffffff',
				correctLevel: QRCode.CorrectLevel.M
			});

			// qrcodejs renders both <canvas> and <img> (makeImage is async).
			// Remove the duplicate <img> after the library finishes rendering.
			setTimeout( function() {
				var dupImg = container.querySelector( 'img' );
				if ( dupImg ) {
					dupImg.parentNode.removeChild( dupImg );
				}
			}, 200 );

			$( '#affhub-qr-title' ).text( title || 'QR Code' );
			$( '#affhub-qr-url' ).text( url );
			$( '#affhub-qr-overlay' ).fadeIn( 200, function() {
				// Move focus into the dialog for keyboard/screen-reader users.
				$( '#affhub-qr-close' ).trigger( 'focus' );
			});
		},

		/**
		 * Download the QR code as a PNG file.
		 */
		downloadQR: function() {
			var canvas = document.querySelector( '#affhub-qr-container canvas' );
			var dataUrl;

			if ( canvas ) {
				dataUrl = canvas.toDataURL( 'image/png' );
			}

			if ( dataUrl ) {
				var urlText = $( '#affhub-qr-url' ).text();
				var slug    = urlText.replace( /\/+$/, '' ).split( '/' ).pop() || 'affiliate-link';
				var a       = document.createElement( 'a' );
				a.href      = dataUrl;
				a.download  = 'qr-' + slug + '.png';
				document.body.appendChild( a );
				a.click();
				document.body.removeChild( a );
			}
		},

		/**
		 * Close and hide the modal, returning focus to the triggering element.
		 */
		closeModal: function() {
			$( '#affhub-qr-overlay' ).fadeOut( 200, function() {
				// Return focus to the element that opened the modal.
				if ( AffHubQR._trigger ) {
					$( AffHubQR._trigger ).trigger( 'focus' );
					AffHubQR._trigger = null;
				}
			});
		}
	};

	$( document ).ready( function() {
		if ( typeof QRCode !== 'undefined' ) {
			AffHubQR.init();
		}
	});

})( jQuery );
