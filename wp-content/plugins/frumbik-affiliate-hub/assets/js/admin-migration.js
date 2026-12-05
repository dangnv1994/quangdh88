/**
 * Affiliate Hub - Migration Wizard
 *
 * Handles Step 3 AJAX preview, Step 4 batch import loop,
 * progress bar updates, live log, and rollback confirmation.
 *
 * @package AffiliateHub
 * @since   2.1.0
 */

/* global jQuery, frumbikMigration */
( function ( $ ) {
	'use strict';

	/**
	 * Stored migration configuration (set after preview completes).
	 *
	 * @type {Object|null}
	 */
	var migrationConfig = null;

	/**
	 * Cumulative import counters across all batches.
	 */
	var totals = {
		imported: 0,
		skipped: 0,
		errors: 0,
		categories: 0
	};

	// -------------------------------------------------------------------------
	// Step 2 → 3: Submit configure form via AJAX and render preview.
	// -------------------------------------------------------------------------

	$( document ).on( 'submit', '#frumbik-migration-configure-form', function ( e ) {
		e.preventDefault();

		var $form  = $( this );
		var source = $form.find( 'input[name="source"]' ).val();

		// Block preview when CSV source has no uploaded file.
		if ( 'csv-file' === source ) {
			var $uploadStatus = $( '#frumbik-csv-upload-status' );
			var hasSuccess    = $uploadStatus.find( '.notice-success' ).length > 0;

			if ( ! hasSuccess ) {
				$uploadStatus.html(
					'<div class="notice notice-error inline frumbik-migration-conversion-notice"><p>' +
					escHtml( frumbikMigration.i18n.csv_upload_required || 'Please upload a CSV file before previewing.' ) +
					'</p></div>'
				);
				return;
			}
		}

		var data  = {
			action:              'frumbik_migration_preview',
			nonce:               frumbikMigration.nonce,
			source:              source,
			conflict_resolution: $form.find( 'input[name="conflict_resolution"]:checked' ).val(),
			slug_prefix:         $form.find( '#frumbik-migration-slug-prefix' ).val(),
			import_categories:   $form.find( 'input[name="import_categories"]' ).is( ':checked' ) ? 1 : 0,
			import_clicks:       $form.find( 'input[name="import_clicks"]' ).is( ':checked' ) ? 1 : 0
		};

		// Navigate to step 3 page, then trigger preview.
		var step3Url = frumbikMigration.ajax_url.replace( 'admin-ajax.php', 'admin.php' )
			+ '?page=' + frumbikMigration.page_slug + '&step=3';

		// Store config in sessionStorage so step 3 can pick it up.
		try {
			sessionStorage.setItem( 'frumbikMigrationConfig', JSON.stringify( data ) );
		} catch ( ex ) {
			// sessionStorage unavailable — fall through to inline approach.
		}

		window.location.href = step3Url;
	} );

	// -------------------------------------------------------------------------
	// Step 3: On page load, fire the preview AJAX.
	// -------------------------------------------------------------------------

	$( function () {
		var $step3 = $( '#frumbik-migration-step-3' );
		if ( ! $step3.length ) {
			return;
		}

		var stored = null;
		try {
			stored = JSON.parse( sessionStorage.getItem( 'frumbikMigrationConfig' ) );
		} catch ( ex ) {
			// noop
		}

		if ( ! stored || ! stored.source ) {
			$( '#frumbik-migration-loading' ).html(
				'<p class="frumbik-migration-error">' + frumbikMigration.i18n.import_error + '</p>'
			);
			return;
		}

		migrationConfig = stored;

		// Update Step 3 Back button href to include the source parameter.
		var $backBtn = $( '#frumbik-migration-step3-back' );
		if ( $backBtn.length && stored.source ) {
			$backBtn.attr( 'href', $backBtn.attr( 'href' ) + '&source=' + encodeURIComponent( stored.source ) );
		}

		$.post( frumbikMigration.ajax_url, stored, function ( response ) {
			$( '#frumbik-migration-loading' ).hide();

			if ( ! response.success ) {
				$( '#frumbik-migration-loading' ).show().html(
					'<p class="frumbik-migration-error">' + ( response.data.message || frumbikMigration.i18n.import_error ) + '</p>'
				);
				return;
			}

			var d = response.data;

			// Store config returned from server.
			migrationConfig = $.extend( migrationConfig, d.config );
			migrationConfig.total = d.total;

			// Fill summary cards.
			$( '#frumbik-preview-new' ).text( d['new'] );
			$( '#frumbik-preview-duplicates' ).text( d.duplicates );
			$( '#frumbik-preview-errors' ).text( d.errors );

			// Fill preview table.
			var $tbody = $( '#frumbik-migration-preview-tbody' );
			$tbody.empty();

			$.each( d.preview, function ( i, row ) {
				var statusClass = 'frumbik-status--' + row.status.replace(/[^a-z0-9-]/gi, '');
				var statusLabel = row.status.charAt( 0 ).toUpperCase() + row.status.slice( 1 );
				$tbody.append(
					'<tr>' +
					'<td>' + escHtml( row.original_slug ) + '</td>' +
					'<td>' + escHtml( row.new_slug ) + '</td>' +
					'<td><code>' + escHtml( row.destination ) + '</code></td>' +
					'<td><span class="frumbik-migration-status ' + statusClass + '">' + escHtml( statusLabel ) + '</span></td>' +
					'</tr>'
				);
			} );

			$( '#frumbik-migration-preview-wrap' ).show();
			$( '#frumbik-migration-step3-nav' ).show();
		} ).fail( function () {
			$( '#frumbik-migration-loading' ).html(
				'<p class="frumbik-migration-error">' + frumbikMigration.i18n.import_error + '</p>'
			);
		} );
	} );

	// -------------------------------------------------------------------------
	// Step 3 → 4: Start import button.
	// -------------------------------------------------------------------------

	$( document ).on( 'click', '#frumbik-migration-start-import', function () {
		if ( ! migrationConfig ) {
			return;
		}

		if ( ! window.confirm( frumbikMigration.i18n.confirm_import ) ) {
			return;
		}

		// Navigate to step 4.
		var step4Url = frumbikMigration.ajax_url.replace( 'admin-ajax.php', 'admin.php' )
			+ '?page=' + frumbikMigration.page_slug + '&step=4';

		try {
			sessionStorage.setItem( 'frumbikMigrationConfig', JSON.stringify( migrationConfig ) );
		} catch ( ex ) {
			// noop
		}

		window.location.href = step4Url;
	} );

	// -------------------------------------------------------------------------
	// Step 4: On page load, start the batch import loop.
	// -------------------------------------------------------------------------

	$( function () {
		var $step4 = $( '#frumbik-migration-step-4' );
		if ( ! $step4.length ) {
			return;
		}

		var config = null;
		try {
			config = JSON.parse( sessionStorage.getItem( 'frumbikMigrationConfig' ) );
		} catch ( ex ) {
			// noop
		}

		if ( ! config || ! config.source ) {
			appendLog( frumbikMigration.i18n.import_error, 'error' );
			return;
		}

		migrationConfig = config;

		// Reset counters.
		totals = { imported: 0, skipped: 0, errors: 0, categories: 0 };

		appendLog( frumbikMigration.i18n.importing, 'info' );
		runBatch( 0 );
	} );

	/**
	 * Run one import batch via AJAX, then recurse for the next.
	 *
	 * @param {number} offset Current offset into the link list.
	 */
	function runBatch( offset ) {
		var total      = migrationConfig.total || 0;
		var batchSize  = frumbikMigration.batch_size || 50;
		var batchNum   = Math.floor( offset / batchSize ) + 1;
		var totalBatch = Math.ceil( total / batchSize );

		updateProgress( offset, total );

		var msg = frumbikMigration.i18n.batch_progress
			.replace( '%1$d', batchNum )
			.replace( '%2$d', totalBatch );
		appendLog( msg, 'info' );

		var data = {
			action:              'frumbik_migration_import_batch',
			nonce:               frumbikMigration.nonce,
			source:              migrationConfig.source,
			conflict_resolution: migrationConfig.conflict_resolution,
			slug_prefix:         migrationConfig.slug_prefix || '',
			import_categories:   migrationConfig.import_categories ? 1 : 0,
			import_clicks:       migrationConfig.import_clicks ? 1 : 0,
			offset:              offset
		};

		$.post( frumbikMigration.ajax_url, data, function ( response ) {
			if ( ! response.success ) {
				appendLog( response.data.message || frumbikMigration.i18n.import_error, 'error' );
				showResults();
				return;
			}

			var d = response.data;

			// Accumulate totals.
			totals.imported  += d.imported;
			totals.skipped   += d.skipped;
			totals.errors    += d.errors;
			totals.categories += d.categories || 0;

			// Append batch log entries.
			if ( d.log && d.log.length ) {
				$.each( d.log, function ( i, entry ) {
					appendLog( entry, 'detail' );
				} );
			}

			if ( d.done ) {
				updateProgress( total, total );
				appendLog( frumbikMigration.i18n.import_complete, 'success' );
				showResults();
			} else {
				runBatch( d.offset );
			}
		} ).fail( function ( jqXHR ) {
			appendLog( frumbikMigration.i18n.import_error + ' (HTTP ' + jqXHR.status + ')', 'error' );
			showResults();
		} );
	}

	// -------------------------------------------------------------------------
	// Rollback handler.
	// -------------------------------------------------------------------------

	$( document ).on( 'click', '#frumbik-migration-rollback', function () {
		if ( ! window.confirm( frumbikMigration.i18n.confirm_rollback ) ) {
			return;
		}

		var $btn = $( this );
		$btn.prop( 'disabled', true ).text( frumbikMigration.i18n.rolling_back );

		$.post( frumbikMigration.ajax_url, {
			action: 'frumbik_migration_rollback',
			nonce:  frumbikMigration.nonce
		}, function ( response ) {
			if ( response.success ) {
				appendLog( response.data.message || frumbikMigration.i18n.rollback_complete, 'success' );
				$btn.text( frumbikMigration.i18n.rollback_complete );

				// Append "Start Over" link after successful rollback.
				var step1Url = frumbikMigration.ajax_url.replace( 'admin-ajax.php', 'admin.php' )
					+ '?page=' + frumbikMigration.page_slug + '&step=1';
				$btn.after(
					' <a href="' + step1Url + '" class="button">'
					+ escHtml( frumbikMigration.i18n.start_over || 'Start Over' )
					+ '</a>'
				);
			} else {
				appendLog( response.data.message || frumbikMigration.i18n.rollback_error, 'error' );
				$btn.prop( 'disabled', false ).text( frumbikMigration.i18n.rollback_error );
			}
		} ).fail( function () {
			appendLog( frumbikMigration.i18n.rollback_error, 'error' );
			$btn.prop( 'disabled', false ).text( frumbikMigration.i18n.rollback_error );
		} );

		// Clean up sessionStorage.
		try {
			sessionStorage.removeItem( 'frumbikMigrationConfig' );
		} catch ( ex ) {
			// noop
		}
	} );

	// -------------------------------------------------------------------------
	// UI helpers.
	// -------------------------------------------------------------------------

	/**
	 * Update the progress bar and text.
	 *
	 * @param {number} current Current offset / processed count.
	 * @param {number} total   Total links to process.
	 */
	function updateProgress( current, total ) {
		var pct = total > 0 ? Math.min( 100, Math.round( ( current / total ) * 100 ) ) : 0;
		$( '#frumbik-migration-progress-fill' )
			.css( 'width', pct + '%' )
			.attr( 'aria-valuenow', pct );
		$( '#frumbik-migration-progress-text' ).text( pct + '% (' + current + ' / ' + total + ')' );
	}

	/**
	 * Append a message to the live log.
	 *
	 * @param {string} message Log message text.
	 * @param {string} type    One of 'info', 'success', 'error', 'detail'.
	 */
	function appendLog( message, type ) {
		var $log = $( '#frumbik-migration-log' );
		var cls  = 'frumbik-migration-log-entry frumbik-migration-log--' + ( type || 'info' );

		$log.append( '<div class="' + cls + '">' + escHtml( message ) + '</div>' );

		// Auto-scroll to bottom.
		$log.scrollTop( $log[0].scrollHeight );
	}

	/**
	 * Show the final results summary.
	 */
	function showResults() {
		var summary = frumbikMigration.i18n.results_summary
			.replace( '%1$d', totals.imported )
			.replace( '%2$d', totals.skipped )
			.replace( '%3$d', totals.errors );

		$( '#frumbik-migration-results-summary' ).html(
			'<p>' + escHtml( summary ) + '</p>'
		);

		var $results = $( '#frumbik-migration-results' );
		if ( totals.errors > 0 ) {
			$results.addClass( 'frumbik-migration-results--warning' );
		}
		$results.show();

		// Clean up sessionStorage.
		try {
			sessionStorage.removeItem( 'frumbikMigrationConfig' );
		} catch ( ex ) {
			// noop
		}
	}

	/**
	 * Escape HTML entities to prevent XSS in dynamic content.
	 *
	 * @param {string} str Raw string.
	 * @return {string} Escaped string.
	 */
	function escHtml( str ) {
		if ( ! str ) {
			return '';
		}
		var div = document.createElement( 'div' );
		div.appendChild( document.createTextNode( str ) );
		return div.innerHTML;
	}

	// -------------------------------------------------------------------------
	// Step 2: CSV file upload handler.
	// -------------------------------------------------------------------------

	$( document ).on( 'click', '#frumbik-csv-upload-btn', function () {
		var fileInput = document.getElementById( 'frumbik-csv-file-input' );

		if ( ! fileInput || ! fileInput.files || ! fileInput.files.length ) {
			$( '#frumbik-csv-upload-status' ).html(
				'<div class="notice notice-error inline frumbik-migration-conversion-notice"><p>' +
				escHtml( frumbikMigration.i18n.csv_no_file || 'Please select a CSV file.' ) +
				'</p></div>'
			);
			return;
		}

		var formData = new FormData();
		formData.append( 'action', 'frumbik_migration_csv_upload' );
		formData.append( 'nonce', frumbikMigration.nonce );
		formData.append( 'csv_file', fileInput.files[0] );

		var $btn     = $( this );
		var $spinner = $( '#frumbik-csv-upload-spinner' );
		var $status  = $( '#frumbik-csv-upload-status' );

		$btn.prop( 'disabled', true );
		$spinner.addClass( 'is-active' );

		$.ajax( {
			url: frumbikMigration.ajax_url,
			type: 'POST',
			data: formData,
			processData: false,
			contentType: false,
			success: function ( response ) {
				$btn.prop( 'disabled', false );
				$spinner.removeClass( 'is-active' );

				if ( response.success ) {
					$status.html(
						'<div class="notice notice-success inline frumbik-migration-conversion-notice"><p>' +
						'<span class="dashicons dashicons-yes-alt"></span> ' +
						escHtml( response.data.message ) +
						' — <strong>' + escHtml( String( response.data.links ) ) + '</strong> ' +
						escHtml( frumbikMigration.i18n.links_detected || 'links detected' ) +
						'</p></div>'
					);
				} else {
					$status.html(
						'<div class="notice notice-error inline frumbik-migration-conversion-notice"><p>' +
						escHtml( response.data.message || 'Upload failed.' ) +
						'</p></div>'
					);
				}
			},
			error: function () {
				$btn.prop( 'disabled', false );
				$spinner.removeClass( 'is-active' );
				$status.html(
					'<div class="notice notice-error inline frumbik-migration-conversion-notice"><p>' +
					escHtml( frumbikMigration.i18n.import_error || 'An error occurred.' ) +
					'</p></div>'
				);
			}
		} );
	} );

} )( jQuery );
