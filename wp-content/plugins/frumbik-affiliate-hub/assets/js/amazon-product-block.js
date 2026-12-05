/**
 * Amazon Product Block — Editor UI
 *
 * Registers the frumbik-affiliate-hub/amazon-product Gutenberg block.
 * Server-side rendered via PHP; editor shows controls + ServerSideRender preview.
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts\Blocks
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
	var ToggleControl     = wp.components.ToggleControl;
	var PanelBody         = wp.components.PanelBody;
	var Placeholder       = wp.components.Placeholder;
	var ColorPalette      = wp.components.ColorPalette;
	var BaseControl       = wp.components.BaseControl;
	var __                = wp.i18n.__;

	var data = (typeof afhAmazonBlock !== 'undefined') ? afhAmazonBlock : {};
	var i18n = data.i18n || {};

	/**
	 * Validate ASIN format (10 uppercase alphanumeric characters).
	 */
	function isValidAsin( asin ) {
		return /^[A-Z0-9]{10}$/.test( ( asin || '' ).toUpperCase() );
	}

	/**
	 * Try to extract an ASIN from the given value using the shared helper.
	 * Falls back to null if the helper is not loaded yet.
	 *
	 * @param {string} value Raw input value.
	 * @return {?{asin: string, marketplace: ?string}} Parsed result or null.
	 */
	function tryExtractAsin( value ) {
		if ( typeof window.afhAmazonSearch !== 'undefined' && window.afhAmazonSearch.extractAsinFromInput ) {
			return window.afhAmazonSearch.extractAsinFromInput( value );
		}
		return null;
	}

	registerBlock( 'frumbik-affiliate-hub/amazon-product', {
		title:       i18n.productTitle || 'Amazon Product',
		description: __( 'Display an Amazon product box with price, rating, and buy button.', 'frumbik-affiliate-hub' ),
		icon:        'cart',
		category:    'widgets',
		keywords:    [
			__( 'amazon', 'frumbik-affiliate-hub' ),
			__( 'product', 'frumbik-affiliate-hub' ),
			__( 'affiliate', 'frumbik-affiliate-hub' ),
		],
		supports: {
			html:     false,
			reusable: true,
		},

		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;
			var asin          = attributes.asin;
			var marketplace   = attributes.marketplace;
			var layout        = attributes.layout;
			var showRating    = attributes.showRating;
			var showPrime     = attributes.showPrime;
			var ctaText       = attributes.ctaText;
			var ctaColor      = attributes.ctaColor;

			var layoutOptions = [
				{ label: __( 'Default', 'frumbik-affiliate-hub' ), value: '' },
				{ label: i18n.horizontalLayout || 'Horizontal', value: 'horizontal' },
				{ label: i18n.verticalLayout || 'Vertical', value: 'vertical' },
				{ label: i18n.compactLayout || 'Compact', value: 'compact' },
				{ label: i18n.miniLayout || 'Mini', value: 'mini' },
			];

			var marketplaceOptions = [
				{ label: __( 'Default', 'frumbik-affiliate-hub' ), value: '' },
			].concat( data.marketplaceOptions || [] );

			/**
			 * Handle ASIN input change — supports bare ASINs and Amazon URLs.
			 *
			 * @param {string} value Raw input from TextControl.
			 */
			function handleAsinChange( value ) {
				var extract = tryExtractAsin( value );
				if ( extract ) {
					var attrs = { asin: extract.asin };
					// Auto-set marketplace from URL only if not explicitly set.
					if ( extract.marketplace && ! marketplace ) {
						attrs.marketplace = extract.marketplace;
					}
					setAttributes( attrs );
				} else {
					// Fallback: clean to uppercase alphanumeric, max 10 chars.
					setAttributes( { asin: value.toUpperCase().replace( /[^A-Z0-9]/g, '' ).substring( 0, 10 ) } );
				}
			}

			// Inspector sidebar controls.
			var inspectorControls = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Product Settings', 'frumbik-affiliate-hub' ), initialOpen: true },
					el( TextControl, {
						label:       i18n.asinLabel || 'ASIN',
						help:        i18n.asinHelp || 'Enter an ASIN or paste an Amazon product URL.',
						value:       asin,
						placeholder: 'ASIN or Amazon URL',
						onChange:     handleAsinChange,
					} ),
					el( SelectControl, {
						label:    i18n.marketplaceLabel || 'Marketplace',
						value:    marketplace,
						options:  marketplaceOptions,
						onChange: function ( value ) {
							setAttributes( { marketplace: value } );
						},
					} ),
					el( SelectControl, {
						label:    i18n.layoutLabel || 'Layout',
						value:    layout,
						options:  layoutOptions,
						onChange: function ( value ) {
							setAttributes( { layout: value } );
						},
					} )
				),
				el(
					PanelBody,
					{ title: __( 'Display Options', 'frumbik-affiliate-hub' ), initialOpen: false },
					el( ToggleControl, {
						label:    i18n.showRating || 'Show Rating',
						checked:  showRating,
						onChange: function ( value ) {
							setAttributes( { showRating: value } );
						},
					} ),
					el( ToggleControl, {
						label:    i18n.showPrime || 'Show Prime Badge',
						checked:  showPrime,
						onChange: function ( value ) {
							setAttributes( { showPrime: value } );
						},
					} ),
					el( TextControl, {
						label:       i18n.ctaTextLabel || 'CTA Button Text',
						value:       ctaText,
						placeholder: data.defaultCtaText || 'Check Price on Amazon',
						onChange:     function ( value ) {
							setAttributes( { ctaText: value } );
						},
					} ),
					el( BaseControl, {
						label: i18n.ctaColorLabel || 'CTA Button Color',
					},
						el( ColorPalette, {
							value:    ctaColor || data.defaultCtaColor || '#FF9900',
							onChange: function ( value ) {
								setAttributes( { ctaColor: value || '' } );
							},
							clearable: true,
						} )
					)
				)
			);

			// No ASIN set — show placeholder.
			if ( ! asin || ! isValidAsin( asin ) ) {
				return el(
					Fragment,
					null,
					inspectorControls,
					el(
						Placeholder,
						{
							icon:        'cart',
							label:       i18n.productTitle || 'Amazon Product',
							instructions: i18n.enterAsin || 'Enter an Amazon ASIN or paste a product URL.',
						},
						el( TextControl, {
							label:       i18n.asinLabel || 'ASIN',
							value:       asin,
							placeholder: 'ASIN or Amazon URL',
							onChange:     handleAsinChange,
						} )
					)
				);
			}

			// ASIN set — show server-side render preview.
			return el(
				Fragment,
				null,
				inspectorControls,
				el(
					'div',
					{ className: 'afh-block-preview afh-block-preview--product' },
					el( ServerSideRender, {
						block:      'frumbik-affiliate-hub/amazon-product',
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
