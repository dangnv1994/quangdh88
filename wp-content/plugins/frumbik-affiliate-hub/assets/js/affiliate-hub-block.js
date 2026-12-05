/**
 * Affiliate Hub - Gutenberg Block for Link Insertion
 *
 * Registers the frumbik-affiliate-hub/link block using vanilla JS (no build tools).
 *
 * @package AffiliateHub
 * @since 1.1.0
 */

/* global wp, jQuery, frumbikBlock */
( function () {
	'use strict';

	var el            = wp.element.createElement;
	var Fragment      = wp.element.Fragment;
	var useState      = wp.element.useState;
	var useEffect     = wp.element.useEffect;
	var useRef        = wp.element.useRef;
	var registerBlock = wp.blocks.registerBlockType;
	var RichText      = wp.blockEditor.RichText;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var TextControl   = wp.components.TextControl;
	var ToggleControl = wp.components.ToggleControl;
	var Button        = wp.components.Button;
	var Spinner       = wp.components.Spinner;
	var PanelBody     = wp.components.PanelBody;
	var __            = wp.i18n.__;

	/**
	 * Search interface component — shown when no link is selected.
	 */
	function LinkSearch( props ) {
		var onSelect      = props.onSelect;
		var searchTerm    = useState( '' );
		var query         = searchTerm[0];
		var setQuery      = searchTerm[1];
		var resultsState  = useState( [] );
		var results       = resultsState[0];
		var setResults    = resultsState[1];
		var loadingState  = useState( false );
		var isLoading     = loadingState[0];
		var setIsLoading  = loadingState[1];
		var timerRef      = useRef( null );

		// Debounced search.
		useEffect(
			function () {
				if ( timerRef.current ) {
					clearTimeout( timerRef.current );
				}

				if ( query.length < 1 ) {
					setResults( [] );
					return;
				}

				timerRef.current = setTimeout(
					function () {
						setIsLoading( true );
						jQuery.post(
							frumbikBlock.ajax_url,
							{
								action: 'frumbik_get_affiliate_links_list',
								nonce:  frumbikBlock.nonce,
								search: query,
							},
							function ( response ) {
								setIsLoading( false );
								if ( response && response.success && response.data && response.data.links ) {
									setResults( response.data.links );
								} else {
									setResults( [] );
								}
							}
						).fail( function () {
							setIsLoading( false );
							setResults( [] );
						} );
					},
					300
				);

				return function () {
					if ( timerRef.current ) {
						clearTimeout( timerRef.current );
					}
				};
			},
			[ query ]
		);

		// Initial load — fetch first links.
		useEffect(
			function () {
				setIsLoading( true );
				jQuery.post(
					frumbikBlock.ajax_url,
					{
						action: 'frumbik_get_affiliate_links_list',
						nonce:  frumbikBlock.nonce,
						search: '',
					},
					function ( response ) {
						setIsLoading( false );
						if ( response && response.success && response.data && response.data.links ) {
							setResults( response.data.links );
						}
					}
				).fail( function () {
					setIsLoading( false );
				} );
			},
			[]
		);

		return el(
			'div',
			{ className: 'affiliate-hub-block-search' },
			el(
				'div',
				{ className: 'affiliate-hub-block-search-header' },
				el( 'span', { className: 'dashicons dashicons-admin-links affiliate-hub-block-icon' } ),
				el( 'span', { className: 'affiliate-hub-block-title' }, __( 'Affiliate Hub Link', 'frumbik-affiliate-hub' ) )
			),
			el( TextControl, {
				label:       __( 'Search affiliate links...', 'frumbik-affiliate-hub' ),
				value:       query,
				onChange:    setQuery,
				placeholder: __( 'Start typing to search...', 'frumbik-affiliate-hub' ),
				autoFocus:   true,
			} ),
			isLoading && el(
				'div',
				{ className: 'affiliate-hub-block-loading' },
				el( Spinner, null ),
				el( 'span', null, __( 'Searching...', 'frumbik-affiliate-hub' ) )
			),
			! isLoading && results.length > 0 && el(
				'ul',
				{ className: 'affiliate-hub-block-results' },
				results.map( function ( link ) {
					return el(
						'li',
						{
							key:       link.id,
							className: 'affiliate-hub-block-result-item',
							onClick:   function () {
								onSelect( link );
							},
							onKeyDown: function ( e ) {
								if ( e.key === 'Enter' || e.key === ' ' ) {
									e.preventDefault();
									onSelect( link );
								}
							},
							tabIndex:  0,
							role:      'button',
						},
						el(
							'div',
							{ className: 'affiliate-hub-block-result-title' },
							link.title
						),
						el(
							'div',
							{ className: 'affiliate-hub-block-result-url' },
							link.url
						),
						el(
							'div',
							{ className: 'affiliate-hub-block-result-meta' },
							el( 'span', { className: 'affiliate-hub-block-result-clicks' },
								/* translators: %d: number of clicks */
								link.clicks + ' ' + __( 'clicks', 'frumbik-affiliate-hub' )
							)
						)
					);
				} )
			),
			! isLoading && query.length > 0 && results.length === 0 && el(
				'p',
				{ className: 'affiliate-hub-block-no-results' },
				__( 'No affiliate links found.', 'frumbik-affiliate-hub' )
			)
		);
	}

	/**
	 * Preview component — shown when a link is selected.
	 */
	function LinkPreview( props ) {
		var linkTitle = props.linkTitle;
		var linkUrl   = props.linkUrl;
		var onReset   = props.onReset;

		return el(
			'div',
			{ className: 'affiliate-hub-block-preview' },
			el( 'span', { className: 'dashicons dashicons-admin-links affiliate-hub-block-preview-icon' } ),
			el(
				'div',
				{ className: 'affiliate-hub-block-preview-details' },
				el( 'strong', { className: 'affiliate-hub-block-preview-title' }, linkTitle ),
				el( 'span', { className: 'affiliate-hub-block-preview-url' }, linkUrl )
			),
			el( Button, {
				variant:   'secondary',
				isSmall:   true,
				onClick:   onReset,
				className: 'affiliate-hub-block-change-btn',
			}, __( 'Change Link', 'frumbik-affiliate-hub' ) )
		);
	}

	/**
	 * Register the Gutenberg block.
	 */
	registerBlock( 'frumbik-affiliate-hub/link', {
		title:    __( 'Affiliate Link', 'frumbik-affiliate-hub' ),
		description: __( 'Insert an affiliate link from Affiliate Hub.', 'frumbik-affiliate-hub' ),
		icon:     'admin-links',
		category: 'widgets',
		keywords: [
			__( 'affiliate', 'frumbik-affiliate-hub' ),
			__( 'link', 'frumbik-affiliate-hub' ),
			__( 'cloaked', 'frumbik-affiliate-hub' ),
		],
		attributes: {
			linkId: {
				type:    'number',
				default: 0,
			},
			linkText: {
				type:    'string',
				default: '',
			},
			linkUrl: {
				type:    'string',
				default: '',
			},
			linkTitle: {
				type:    'string',
				default: '',
			},
			openInNewTab: {
				type:    'boolean',
				default: false,
			},
		},
		example: {
			attributes: {
				linkId:   1,
				linkText: 'Example Affiliate Link',
				linkUrl:  '/go/example/',
				linkTitle: 'Example Product',
			},
		},

		edit: function ( props ) {
			var attributes    = props.attributes;
			var setAttributes = props.setAttributes;
			var linkId        = attributes.linkId;
			var linkText      = attributes.linkText;
			var linkUrl       = attributes.linkUrl;
			var linkTitle     = attributes.linkTitle;
			var openInNewTab  = attributes.openInNewTab;

			function handleSelect( link ) {
				setAttributes( {
					linkId:    link.id,
					linkText:  linkText || link.title,
					linkUrl:   link.url,
					linkTitle: link.title,
				} );
			}

			function handleReset() {
				setAttributes( {
					linkId:    0,
					linkText:  '',
					linkUrl:   '',
					linkTitle: '',
				} );
			}

			// Sidebar inspector controls.
			var inspectorControls = el(
				InspectorControls,
				null,
				el(
					PanelBody,
					{ title: __( 'Link Settings', 'frumbik-affiliate-hub' ), initialOpen: true },
					el( ToggleControl, {
						label:    __( 'Open in new tab', 'frumbik-affiliate-hub' ),
						checked:  openInNewTab,
						onChange: function ( value ) {
							setAttributes( { openInNewTab: value } );
						},
					} ),
					linkId > 0 && el(
						'div',
						{ className: 'affiliate-hub-block-inspector-info' },
						el( 'p', null,
							el( 'strong', null, __( 'Link ID: ', 'frumbik-affiliate-hub' ) ),
							String( linkId )
						),
						el( 'p', null,
							el( 'strong', null, __( 'URL: ', 'frumbik-affiliate-hub' ) ),
							el( 'code', null, linkUrl )
						)
					)
				)
			);

			// No link selected — show search.
			if ( ! linkId || linkId === 0 ) {
				return el(
					Fragment,
					null,
					inspectorControls,
					el( LinkSearch, { onSelect: handleSelect } )
				);
			}

			// Link selected — show preview and editable text.
			return el(
				Fragment,
				null,
				inspectorControls,
				el(
					'div',
					{ className: 'affiliate-hub-block-wrapper' },
					el( LinkPreview, {
						linkTitle: linkTitle,
						linkUrl:   linkUrl,
						onReset:   handleReset,
					} ),
					el(
						'div',
						{ className: 'affiliate-hub-block-text-editor' },
						el( RichText, {
							tagName:     'span',
							className:   'affiliate-hub-link',
							value:       linkText,
							onChange:     function ( value ) {
								setAttributes( { linkText: value } );
							},
							placeholder: __( 'Enter link text...', 'frumbik-affiliate-hub' ),
							allowedFormats: [ 'core/bold', 'core/italic' ],
						} )
					)
				)
			);
		},

		save: function () {
			// Dynamic block — rendered via PHP callback.
			return null;
		},
	} );
} )();
