/**
 * Amazon Product Grid Block — Editor UI
 *
 * Registers the frumbik-affiliate-hub/amazon-product-grid Gutenberg block.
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
	var ToggleControl     = wp.components.ToggleControl;
	var RangeControl      = wp.components.RangeControl;
	var PanelBody         = wp.components.PanelBody;
	var Placeholder       = wp.components.Placeholder;
	var Button            = wp.components.Button;
	var __                = wp.i18n.__;

	var data = ( typeof afhAmazonBlock !== 'undefined' ) ? afhAmazonBlock : {};
	var i18n = data.i18n || {};

	/**
	 * Check if the ASINs field contains at least one non-empty entry.
	 *
	 * @param {string} asins Raw ASINs string (comma or newline separated).
	 * @return {boolean} True if at least one entry exists.
	 */
	function hasAsins( asins ) {
		if ( ! asins || typeof asins !== 'string' ) {
			return false;
		}
		return asins.replace( /[\s,]+/g, '' ).length > 0;
	}

	registerBlock( 'frumbik-affiliate-hub/amazon-product-grid', {
		title:       i18n.productGridTitle || 'Amazon Product Grid',
		description: __( 'Display a grid or list of specific Amazon products by ASIN.', 'frumbik-affiliate-hub' ),
		icon:        'grid-view',
		category:    'widgets',
		keywords:    [
			__( 'amazon', 'frumbik-affiliate-hub' ),
			__( 'product', 'frumbik-affiliate-hub' ),
			__( 'grid', 'frumbik-affiliate-hub' ),
		],
		supports: {
			html:     false,
			reusable: true,
		},

		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;

			var layoutOptions = [
				{ label: i18n.gridLayout || 'Grid', value: 'grid' },
				{ label: i18n.listLayout || 'List', value: 'list' },
			];

			var marketplaceOptions = [
				{ label: __( 'Default', 'frumbik-affiliate-hub' ), value: '' },
			].concat( data.marketplaceOptions || [] );

			// Inspector sidebar controls (shown when ASINs are set).
			var inspectorControls = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Product Source', 'frumbik-affiliate-hub' ), initialOpen: true },
					el( TextControl, {
						label:    i18n.asinsLabel || 'ASINs (comma-separated)',
						help:     i18n.productGridAsinsHelp || 'Enter ASINs or Amazon URLs, separated by commas or newlines.',
						value:    attributes.asins,
						onChange: function ( value ) {
							setAttributes( { asins: value } );
						},
					} ),
					el( SelectControl, {
						label:    i18n.marketplaceLabel || 'Marketplace',
						value:    attributes.marketplace,
						options:  marketplaceOptions,
						onChange: function ( value ) {
							setAttributes( { marketplace: value } );
						},
					} )
				),
				el(
					PanelBody,
					{ title: __( 'Display Options', 'frumbik-affiliate-hub' ), initialOpen: false },
					el( SelectControl, {
						label:    i18n.layoutLabel || 'Layout',
						value:    attributes.layout,
						options:  layoutOptions,
						onChange: function ( value ) {
							setAttributes( { layout: value } );
						},
					} ),
					el( RangeControl, {
						label:    i18n.columnsLabel || 'Columns',
						value:    attributes.columns,
						onChange: function ( value ) {
							setAttributes( { columns: value } );
						},
						min: 1,
						max: 6,
					} ),
					el( ToggleControl, {
						label:    i18n.showRating || 'Show Rating',
						checked:  attributes.showRating,
						onChange: function ( value ) {
							setAttributes( { showRating: value } );
						},
					} ),
					el( ToggleControl, {
						label:    i18n.showPrice || 'Show Price',
						checked:  attributes.showPrice,
						onChange: function ( value ) {
							setAttributes( { showPrice: value } );
						},
					} ),
					el( ToggleControl, {
						label:    i18n.showPrime || 'Show Prime Badge',
						checked:  attributes.showPrime,
						onChange: function ( value ) {
							setAttributes( { showPrime: value } );
						},
					} ),
					el( TextControl, {
						label:       i18n.ctaTextLabel || 'CTA Button Text',
						value:       attributes.ctaText,
						placeholder: data.defaultCtaText || 'Check Price on Amazon',
						onChange:     function ( value ) {
							setAttributes( { ctaText: value } );
						},
					} )
				)
			);

			// No ASINs set — show placeholder with input controls.
			if ( ! hasAsins( attributes.asins ) ) {
				return el(
					Fragment,
					null,
					inspectorControls,
					el(
						Placeholder,
						{
							icon:         'grid-view',
							label:        i18n.productGridTitle || 'Amazon Product Grid',
							instructions: i18n.enterProductGridAsins || 'Enter ASINs or Amazon URLs to display a product grid.',
							className:    'afh-amazon-block-placeholder',
						},
						el(
							'div',
							{ className: 'afh-amazon-product-grid-setup' },
							el( TextControl, {
								label:       i18n.asinsLabel || 'ASINs (comma-separated)',
								help:        i18n.productGridAsinsHelp || 'Enter ASINs or Amazon URLs, separated by commas or newlines.',
								value:       attributes.asins,
								placeholder: __( 'e.g. B08N5WRWNW, B09V3KXJPB', 'frumbik-affiliate-hub' ),
								onChange:     function ( value ) {
									setAttributes( { asins: value } );
								},
							} ),
							el( SelectControl, {
								label:    i18n.marketplaceLabel || 'Marketplace',
								value:    attributes.marketplace,
								options:  marketplaceOptions,
								onChange: function ( value ) {
									setAttributes( { marketplace: value } );
								},
							} )
						)
					)
				);
			}

			// ASINs set — show server-side render preview.
			return el(
				Fragment,
				null,
				inspectorControls,
				el(
					'div',
					{ className: 'afh-block-preview afh-block-preview--product-grid' },
					el( ServerSideRender, {
						block:      'frumbik-affiliate-hub/amazon-product-grid',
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
