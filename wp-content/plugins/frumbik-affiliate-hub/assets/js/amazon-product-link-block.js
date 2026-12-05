/**
 * Amazon Product Link Block — Editor UI
 *
 * Registers the frumbik-affiliate-hub/amazon-product-link Gutenberg block.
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
	var __                = wp.i18n.__;

	var data = ( typeof afhAmazonBlock !== 'undefined' ) ? afhAmazonBlock : {};
	var i18n = data.i18n || {};

	/**
	 * Validate ASIN format (10 uppercase alphanumeric characters).
	 */
	function isValidAsin( asin ) {
		return /^[A-Z0-9]{10}$/.test( ( asin || '' ).toUpperCase() );
	}

	var marketplaceOptions = [
		{ label: __( 'Default', 'frumbik-affiliate-hub' ), value: '' },
	].concat( data.marketplaceOptions || [] );

	registerBlock( 'frumbik-affiliate-hub/amazon-product-link', {
		title:       __( 'Amazon Product Link', 'frumbik-affiliate-hub' ),
		description: __( 'Display an inline Amazon affiliate link with optional tooltip.', 'frumbik-affiliate-hub' ),
		icon:        'admin-links',
		category:    'widgets',
		keywords:    [
			__( 'amazon', 'frumbik-affiliate-hub' ),
			__( 'link', 'frumbik-affiliate-hub' ),
			__( 'inline', 'frumbik-affiliate-hub' ),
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
			var text          = attributes.text;
			var showTooltip   = attributes.showTooltip;

			/**
			 * Handle product selection from AsinSearchControl.
			 *
			 * @param {Object} product Selected product data.
			 */
			function handleProductSelect( product ) {
				if ( ! product || product._manual ) {
					return;
				}
				var attrs = { asin: product.asin || '' };
				if ( product.marketplace && ! marketplace ) {
					attrs.marketplace = product.marketplace;
				}
				// Auto-fill anchor text from product title when empty.
				if ( ! text && product.title ) {
					attrs.text = product.title;
				}
				setAttributes( attrs );
			}

			/**
			 * Handle marketplace change from the ASIN search component (URL detection).
			 *
			 * @param {string} detected Detected marketplace code.
			 */
			function handleSearchMarketplace( detected ) {
				if ( detected && ! marketplace ) {
					setAttributes( { marketplace: detected } );
				}
			}

			// Inspector sidebar controls (shown when ASIN is set).
			var inspectorControls = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Link Settings', 'frumbik-affiliate-hub' ), initialOpen: true },
					el( 'div', { className: 'afh-amazon-block-inspector-info' },
						el( 'p', null,
							el( 'strong', null, i18n.asinLabel || 'ASIN' ),
							': ',
							el( 'code', null, asin || '—' )
						)
					),
					el( SelectControl, {
						label:    i18n.marketplaceLabel || 'Marketplace',
						value:    marketplace,
						options:  marketplaceOptions,
						onChange: function ( value ) {
							setAttributes( { marketplace: value } );
						},
					} ),
					el( TextControl, {
						label:       __( 'Anchor Text', 'frumbik-affiliate-hub' ),
						help:        __( 'Text displayed as the link. Falls back to product title if empty.', 'frumbik-affiliate-hub' ),
						value:       text,
						placeholder: __( 'e.g. this headset', 'frumbik-affiliate-hub' ),
						onChange:     function ( value ) {
							setAttributes( { text: value } );
						},
					} ),
					el( ToggleControl, {
						label:    __( 'Show Tooltip', 'frumbik-affiliate-hub' ),
						help:     __( 'Display product details on hover (image, price, rating).', 'frumbik-affiliate-hub' ),
						checked:  showTooltip,
						onChange: function ( value ) {
							setAttributes( { showTooltip: value } );
						},
					} )
				)
			);

			// No ASIN set — show placeholder with search.
			if ( ! asin || ! isValidAsin( asin ) ) {
				var searchComponent = null;

				if ( typeof window.afhAmazonSearch !== 'undefined' && window.afhAmazonSearch.AsinSearchControl ) {
					searchComponent = el( window.afhAmazonSearch.AsinSearchControl, {
						onSelect:            handleProductSelect,
						onMarketplaceChange: handleSearchMarketplace,
						marketplace:         marketplace || data.defaultMarketplace || 'US',
						allowManual:         false,
						label:               __( 'Search by name, ASIN, or Amazon URL...', 'frumbik-affiliate-hub' ),
					} );
				}

				return el(
					Fragment,
					null,
					inspectorControls,
					el(
						Placeholder,
						{
							icon:         'admin-links',
							label:        __( 'Amazon Product Link', 'frumbik-affiliate-hub' ),
							instructions: __( 'Search for a product or enter an ASIN to create an inline affiliate link.', 'frumbik-affiliate-hub' ),
							className:    'afh-amazon-block-placeholder afh-amazon-block-placeholder--link',
						},
						searchComponent,
						el( TextControl, {
							label:       __( 'Anchor Text', 'frumbik-affiliate-hub' ),
							value:       text,
							placeholder: __( 'e.g. this headset', 'frumbik-affiliate-hub' ),
							onChange:     function ( value ) {
								setAttributes( { text: value } );
							},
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
					{ className: 'afh-block-preview afh-block-preview--product-link' },
					el( ServerSideRender, {
						block:      'frumbik-affiliate-hub/amazon-product-link',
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
