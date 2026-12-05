/**
 * Affiliate Hub - Setup Wizard
 *
 * Handles step navigation, AJAX saving, and form validation.
 *
 * @package AffiliateHub
 * @since 1.1.0
 */

/* global jQuery, frumbikWizard */
( function ( $ ) {
	'use strict';

	var currentStep = 1;
	var totalSteps  = 4;
	var isSaving    = false;

	/**
	 * Show a specific step, hiding all others.
	 *
	 * @param {number} step Step number (1-4).
	 */
	function showStep( step ) {
		$( '.affiliate-hub-wizard-step-content' ).removeClass( 'active' );
		$( '.affiliate-hub-wizard-step-content[data-step="' + step + '"]' ).addClass( 'active' );

		// Update progress indicators.
		$( '.affiliate-hub-wizard-step' ).each( function () {
			var stepNum = parseInt( $( this ).data( 'step' ), 10 );
			$( this ).removeClass( 'active completed' );
			if ( stepNum === step ) {
				$( this ).addClass( 'active' );
			} else if ( stepNum < step ) {
				$( this ).addClass( 'completed' );
			}
		} );

		// Update progress bar.
		var progress = ( step / totalSteps ) * 100;
		$( '.affiliate-hub-wizard-progress-fill' ).css( 'width', progress + '%' );

		currentStep = step;
	}

	/**
	 * Collect form data for the current step.
	 *
	 * @param {number} step Step number.
	 * @return {Object} Key-value pairs of form data.
	 */
	function collectStepData( step ) {
		var data = {};
		var $content = $( '.affiliate-hub-wizard-step-content[data-step="' + step + '"]' );

		switch ( step ) {
			case 1:
				data.link_prefix = $content.find( '#affiliate-hub-link-prefix' ).val();
				break;

			case 2:
				data.redirect_type = $content.find( 'input[name="redirect_type"]:checked' ).val();
				if ( $content.find( 'input[name="nofollow"]' ).is( ':checked' ) ) {
					data.nofollow = '1';
				}
				if ( $content.find( 'input[name="sponsored"]' ).is( ':checked' ) ) {
					data.sponsored = '1';
				}
				break;

			case 3:
				if ( $content.find( 'input[name="module_analytics"]' ).is( ':checked' ) ) {
					data.module_analytics = '1';
				}
				if ( $content.find( 'input[name="module_geolocation"]' ).is( ':checked' ) ) {
					data.module_geolocation = '1';
				}
				if ( $content.find( 'input[name="module_autolinker"]' ).is( ':checked' ) ) {
					data.module_autolinker = '1';
				}
				if ( $content.find( 'input[name="module_linkscanner"]' ).is( ':checked' ) ) {
					data.module_linkscanner = '1';
				}
				break;

			case 4:
				// No extra data — just marks completion.
				break;
		}

		return data;
	}

	/**
	 * Validate the current step before saving.
	 *
	 * @param {number} step Step number.
	 * @return {boolean} True if valid.
	 */
	function validateStep( step ) {
		if ( step !== 1 ) {
			return true;
		}

		var prefix = $( '#affiliate-hub-link-prefix' ).val().trim();

		// Must be non-empty.
		if ( ! prefix ) {
			$( '#affiliate-hub-link-prefix' )
				.addClass( 'affiliate-hub-wizard-input-error' )
				.focus();
			showError( 'Link prefix cannot be empty.' );
			return false;
		}

		// Must be alphanumeric with hyphens.
		if ( ! /^[a-zA-Z0-9\-]+$/.test( prefix ) ) {
			$( '#affiliate-hub-link-prefix' )
				.addClass( 'affiliate-hub-wizard-input-error' )
				.focus();
			showError( 'Link prefix can only contain letters, numbers, and hyphens.' );
			return false;
		}

		$( '#affiliate-hub-link-prefix' ).removeClass( 'affiliate-hub-wizard-input-error' );
		hideError();
		return true;
	}

	/**
	 * Show an error message within the current step.
	 *
	 * @param {string} message Error message.
	 */
	function showError( message ) {
		var $step = $( '.affiliate-hub-wizard-step-content.active' );
		$step.find( '.affiliate-hub-wizard-error' ).remove();
		$step.find( '.affiliate-hub-wizard-step-inner' ).append(
			'<div class="affiliate-hub-wizard-error">' +
			'<span class="dashicons dashicons-warning"></span> ' +
			$( '<span>' ).text( message ).html() +
			'</div>'
		);
	}

	/**
	 * Hide any visible error messages.
	 */
	function hideError() {
		$( '.affiliate-hub-wizard-error' ).remove();
	}

	/**
	 * Save the current step via AJAX and advance.
	 *
	 * @param {number} step Step number to save.
	 * @param {Function} callback Called on success.
	 */
	function saveStep( step, callback ) {
		if ( isSaving ) {
			return;
		}

		isSaving = true;

		var $btn = $( '.affiliate-hub-wizard-next[data-step="' + step + '"]' );
		$btn.prop( 'disabled', true ).addClass( 'affiliate-hub-wizard-saving' );

		var postData = $.extend(
			{
				action: 'frumbik_setup_wizard_save',
				nonce:  frumbikWizard.nonce,
				step:   step,
			},
			collectStepData( step )
		);

		$.post( frumbikWizard.ajax_url, postData )
			.done( function ( response ) {
				if ( response && response.success ) {
					hideError();
					if ( typeof callback === 'function' ) {
						callback();
					}
				} else {
					var msg = ( response && response.data && response.data.message )
						? response.data.message
						: 'An error occurred. Please try again.';
					showError( msg );
				}
			} )
			.fail( function () {
				showError( 'Could not connect to the server. Please try again.' );
			} )
			.always( function () {
				isSaving = false;
				$btn.prop( 'disabled', false ).removeClass( 'affiliate-hub-wizard-saving' );
			} );
	}

	/**
	 * Initialize wizard interactions.
	 */
	function init() {
		// "Next" button clicks.
		$( document ).on( 'click', '.affiliate-hub-wizard-next', function () {
			var step = parseInt( $( this ).data( 'step' ), 10 );

			if ( ! validateStep( step ) ) {
				return;
			}

			saveStep( step, function () {
				if ( step < totalSteps ) {
					showStep( step + 1 );
				}

				// On the last step before success (step 3 -> 4), also mark completion.
				if ( step === 3 ) {
					saveStep( 4, function () {} );
				}
			} );
		} );

		// "Back" button clicks.
		$( document ).on( 'click', '.affiliate-hub-wizard-prev', function () {
			var step = parseInt( $( this ).data( 'step' ), 10 );
			if ( step > 1 ) {
				showStep( step - 1 );
			}
		} );

		// "Skip Setup" link.
		$( document ).on( 'click', '.affiliate-hub-wizard-skip', function ( e ) {
			e.preventDefault();
			var skipUrl = $( this ).attr( 'href' );

			// Mark wizard as completed so it does not show again.
			$.post( frumbikWizard.ajax_url, {
				action: 'frumbik_setup_wizard_save',
				nonce:  frumbikWizard.nonce,
				step:   4,
			} ).always( function () {
				window.location.href = skipUrl;
			} );
		} );

		// Live preview for link prefix.
		$( '#affiliate-hub-link-prefix' ).on( 'input', function () {
			var val = $( this ).val().replace( /[^a-zA-Z0-9\-]/g, '' );
			$( this ).val( val );
			$( '.affiliate-hub-wizard-preview-prefix' ).text( val || 'go' );
		} );
	}

	$( document ).ready( init );

} )( jQuery );
