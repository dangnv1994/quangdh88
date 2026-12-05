/**
 * Amazon Comparison Block — Editor UI
 *
 * Registers the frumbik-affiliate-hub/amazon-comparison Gutenberg block.
 * Server-side rendered via PHP; editor shows controls + ServerSideRender preview.
 * Vanilla JS, no build tools, no JSX.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Blocks
 * @since 2.0.0
 */

/* global wp, afhAmazonBlock */
( function () {
	'use strict';

	var el                = wp.element.createElement;
	var Fragment          = wp.element.Fragment;
	var registerBlock     = wp.blocks.registerBlockType;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var ServerSideRender  = wp.serverSideRender;
	var TextControl       = wp.components.TextControl;
	var SelectControl     = wp.components.SelectControl;
	var PanelBody         = wp.components.PanelBody;
	var RangeControl      = wp.components.RangeControl;
	var Placeholder       = wp.components.Placeholder;
	var __                = wp.i18n.__;

	var data = (typeof afhAmazonBlock !== 'undefined') ? afhAmazonBlock : {};
	var i18n = data.i18n || {};

	/**
	 * Check if we have a valid data source (ASINs, comparison ID, or slug).
	 */
	function hasValidSource( attributes ) {
		if ( attributes.asins && attributes.asins.trim().length > 0 ) {
			return true;
		}
		if ( attributes.comparisonId && attributes.comparisonId > 0 ) {
			return true;
		}
		if ( attributes.slug && attributes.slug.trim().length > 0 ) {
			return true;
		}
		return false;
	}

	/**
	 * Process a comma-separated ASINs string, extracting ASINs from any
	 * Amazon URLs found among the entries.
	 *
	 * @param {string} value Raw input (ASINs and/or URLs, comma-separated).
	 * @return {string} Cleaned, uppercase, comma-separated ASINs string.
	 */
	function cleanAsinsInput( value ) {
		// If input doesn't contain any Amazon URLs, keep the simple uppercase behavior.
		if ( value.indexOf( 'amazon.' ) === -1 && value.indexOf( 'amzn.' ) === -1 && value.indexOf( 'a.co' ) === -1 ) {
			return value.toUpperCase();
		}

		var extractor = ( typeof window.afhAmazonSearch !== 'undefined' && window.afhAmazonSearch.extractAsinFromInput )
			? window.afhAmazonSearch.extractAsinFromInput
			: null;

		if ( ! extractor ) {
			return value.toUpperCase();
		}

		var parts   = value.split( ',' );
		var cleaned = [];

		for ( var i = 0; i < parts.length; i++ ) {
			var part    = parts[ i ].trim();
			var extract = extractor( part );
			if ( extract ) {
				cleaned.push( extract.asin );
			} else if ( part.length > 0 ) {
				// Not a URL and not a valid ASIN — keep as uppercase for user editing.
				cleaned.push( part.toUpperCase() );
			}
		}

		return cleaned.join( ',' );
	}

	registerBlock( 'frumbik-affiliate-hub/amazon-comparison', {
		title:       i18n.comparisonTitle || 'Amazon Comparison',
		description: __( 'Display an Amazon product comparison table or card grid.', 'frumbik-affiliate-hub' ),
		icon:        'editor-table',
		category:    'widgets',
		keywords:    [
			__( 'amazon', 'frumbik-affiliate-hub' ),
			__( 'comparison', 'frumbik-affiliate-hub' ),
			__( 'table', 'frumbik-affiliate-hub' ),
		],
		supports: {
			html:     false,
			reusable: true,
		},

		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;

			var layoutOptions = [
				{ label: i18n.tableLayout || 'Table', value: 'table' },
				{ label: i18n.cardsLayout || 'Cards', value: 'cards' },
			];

			var marketplaceOptions = [
				{ label: __( 'Default', 'frumbik-affiliate-hub' ), value: '' },
			].concat( data.marketplaceOptions || [] );

			// Inspector sidebar controls.
			var inspectorControls = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Data Source', 'frumbik-affiliate-hub' ), initialOpen: true },
					el( TextControl, {
						label:       i18n.asinsLabel || 'ASINs (comma-separated)',
						help:        i18n.asinsHelp || 'Enter up to 10 ASINs or Amazon URLs, separated by commas.',
						value:       attributes.asins,
						placeholder: 'B001234567, B002345678 or Amazon URLs',
						onChange:     function ( value ) {
							setAttributes( { asins: cleanAsinsInput( value ) } );
						},
					} ),
					el( TextControl, {
						label:    i18n.comparisonIdLabel || 'Saved Comparison ID',
						value:    attributes.comparisonId > 0 ? String( attributes.comparisonId ) : '',
						onChange: function ( value ) {
							var num = parseInt( value, 10 );
							setAttributes( { comparisonId: isNaN( num ) ? 0 : Math.max( 0, num ) } );
						},
					} ),
					el( TextControl, {
						label:    i18n.comparisonSlugLabel || 'Saved Comparison Slug',
						value:    attributes.slug,
						onChange: function ( value ) {
							setAttributes( { slug: value } );
						},
					} )
				),
				el(
					PanelBody,
					{ title: __( 'Display Options', 'frumbik-affiliate-hub' ), initialOpen: false },
					el( TextControl, {
						label:    i18n.titleLabel || 'Title',
						value:    attributes.title,
						onChange: function ( value ) {
							setAttributes( { title: value } );
						},
					} ),
					el( TextControl, {
						label:    i18n.fieldsLabel || 'Comparison Fields',
						help:     i18n.fieldsHelp || 'Comma-separated: price, rating, prime, features, availability, brand, category',
						value:    attributes.fields,
						onChange: function ( value ) {
							setAttributes( { fields: value } );
						},
					} ),
					el( TextControl, {
						label:    i18n.highlightLabel || 'Highlight ASIN',
						help:     i18n.highlightHelp || 'ASIN to highlight as "Best Choice".',
						value:    attributes.highlight,
						onChange: function ( value ) {
							setAttributes( { highlight: value.toUpperCase() } );
						},
					} ),
					el( SelectControl, {
						label:    i18n.layoutLabel || 'Layout',
						value:    attributes.layout,
						options:  layoutOptions,
						onChange: function ( value ) {
							setAttributes( { layout: value } );
						},
					} ),
					el( SelectControl, {
						label:    i18n.marketplaceLabel || 'Marketplace',
						value:    attributes.marketplace,
						options:  marketplaceOptions,
						onChange: function ( value ) {
							setAttributes( { marketplace: value } );
						},
					} ),
					el( RangeControl, {
						label:    i18n.maxLabel || 'Max Products',
						value:    attributes.max,
						onChange: function ( value ) {
							setAttributes( { max: value } );
						},
						min: 2,
						max: 10,
					} )
				)
			);

			// No source configured — show placeholder.
			if ( ! hasValidSource( attributes ) ) {
				return el(
					Fragment,
					null,
					inspectorControls,
					el(
						Placeholder,
						{
							icon:         'editor-table',
							label:        i18n.comparisonTitle || 'Amazon Comparison',
							instructions: i18n.enterAsins || 'Enter ASINs, Amazon URLs, or select a saved comparison.',
							className:    'afh-amazon-block-placeholder',
						},
						el( TextControl, {
							label:       i18n.asinsLabel || 'ASINs (comma-separated)',
							value:       attributes.asins,
							placeholder: 'B001234567, B002345678 or Amazon URLs',
							onChange:     function ( value ) {
								setAttributes( { asins: cleanAsinsInput( value ) } );
							},
						} )
					)
				);
			}

			// Source configured — show server-side render preview.
			return el(
				Fragment,
				null,
				inspectorControls,
				el(
					'div',
					{ className: 'afh-block-preview afh-block-preview--comparison' },
					el( ServerSideRender, {
						block:      'frumbik-affiliate-hub/amazon-comparison',
						attributes: attributes,
					} )
				)
			);
		},

		save: function () {
			// Server-side rendered — no save output.
			return null;
		},
	} );
} )();
