/**
 * Amazon Bestseller Block — Editor UI
 *
 * Registers the frumbik-affiliate-hub/amazon-bestseller Gutenberg block.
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
	var PanelBody         = wp.components.PanelBody;
	var RangeControl      = wp.components.RangeControl;
	var Placeholder       = wp.components.Placeholder;
	var __                = wp.i18n.__;

	var data = (typeof afhAmazonBlock !== 'undefined') ? afhAmazonBlock : {};
	var i18n = data.i18n || {};

	/**
	 * Check if we have a valid search source (keyword or browse node).
	 */
	function hasValidSource( attributes ) {
		if ( attributes.keyword && attributes.keyword.trim().length > 0 ) {
			return true;
		}
		if ( attributes.node && attributes.node.trim().length > 0 ) {
			return true;
		}
		return false;
	}

	registerBlock( 'frumbik-affiliate-hub/amazon-bestseller', {
		title:       i18n.bestsellerTitle || 'Amazon Bestsellers',
		description: __( 'Display a grid or list of Amazon bestseller products.', 'frumbik-affiliate-hub' ),
		icon:        'star-filled',
		category:    'widgets',
		keywords:    [
			__( 'amazon', 'frumbik-affiliate-hub' ),
			__( 'bestseller', 'frumbik-affiliate-hub' ),
			__( 'top', 'frumbik-affiliate-hub' ),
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

			// Inspector sidebar controls.
			var inspectorControls = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Search Source', 'frumbik-affiliate-hub' ), initialOpen: true },
					el( TextControl, {
						label:    i18n.keywordLabel || 'Search Keyword',
						value:    attributes.keyword,
						onChange: function ( value ) {
							setAttributes( { keyword: value } );
						},
					} ),
					el( TextControl, {
						label:    i18n.nodeLabel || 'Browse Node ID',
						value:    attributes.node,
						onChange: function ( value ) {
							setAttributes( { node: value.replace( /[^0-9]/g, '' ) } );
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
					el( TextControl, {
						label:    i18n.titleLabel || 'Title',
						value:    attributes.title,
						onChange: function ( value ) {
							setAttributes( { title: value } );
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
					el( RangeControl, {
						label:    i18n.limitLabel || 'Number of Products',
						value:    attributes.limit,
						onChange: function ( value ) {
							setAttributes( { limit: value } );
						},
						min: 1,
						max: 10,
					} ),
					el( RangeControl, {
						label:    i18n.columnsLabel || 'Columns',
						value:    attributes.columns,
						onChange: function ( value ) {
							setAttributes( { columns: value } );
						},
						min: 2,
						max: 4,
					} ),
					el( ToggleControl, {
						label:    i18n.showRank || 'Show Rank Numbers',
						checked:  attributes.showRank,
						onChange: function ( value ) {
							setAttributes( { showRank: value } );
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
						label:    i18n.showRating || 'Show Rating',
						checked:  attributes.showRating,
						onChange: function ( value ) {
							setAttributes( { showRating: value } );
						},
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
							icon:         'star-filled',
							label:        i18n.bestsellerTitle || 'Amazon Bestsellers',
							instructions: i18n.enterKeyword || 'Enter a keyword or browse node to display bestsellers.',
							className:    'afh-amazon-block-placeholder',
						},
						el(
							'div',
							{ className: 'afh-amazon-bestsellers-setup' },
							el( TextControl, {
								label:       i18n.keywordLabel || 'Search Keyword',
								value:       attributes.keyword,
								placeholder: __( 'e.g. wireless headphones', 'frumbik-affiliate-hub' ),
								onChange:     function ( value ) {
									setAttributes( { keyword: value } );
								},
							} ),
							el( TextControl, {
								label:       i18n.nodeLabel || 'Browse Node ID',
								value:       attributes.node,
								placeholder: __( 'e.g. 12345', 'frumbik-affiliate-hub' ),
								onChange:     function ( value ) {
									setAttributes( { node: value.replace( /[^0-9]/g, '' ) } );
								},
							} )
						)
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
					{ className: 'afh-block-preview afh-block-preview--bestseller' },
					el( ServerSideRender, {
						block:      'frumbik-affiliate-hub/amazon-bestseller',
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
