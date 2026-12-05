/**
 * Affiliate Hub - Amazon ASIN Search Component
 *
 * Shared React/wp.element component for searching Amazon products by name or ASIN.
 * Used by all Amazon Gutenberg blocks (Product Box, Comparison Table, Bestseller List).
 *
 * Exposes: window.afhAmazonSearch = { AsinSearchControl, extractAsinFromInput }
 *
 * Requires wp_localize_script with 'afhAmazon' providing:
 *   - ajax_url: admin-ajax.php URL
 *   - nonce: frumbik_amazon_nonce
 *   - default_marketplace: e.g. 'US'
 *   - i18n: { search_placeholder, searching, no_results, add_manually, error }
 *
 * @package AffiliateHub
 * @subpackage Modules\AmazonProducts
 * @since 2.0.0
 */

/* global wp, jQuery, afhAmazon */
( function () {
	'use strict';

	var el          = wp.element.createElement;
	var useState    = wp.element.useState;
	var useEffect   = wp.element.useEffect;
	var useRef      = wp.element.useRef;
	var useCallback = wp.element.useCallback;
	var TextControl = wp.components.TextControl;
	var Spinner     = wp.components.Spinner;
	var Button      = wp.components.Button;
	var __          = wp.i18n.__;

	var ASIN_PATTERN  = /^[A-Z0-9]{10}$/;
	var DEBOUNCE_MS   = 300;
	var MIN_QUERY_LEN = 2;

	/**
	 * Map of Amazon domain hostnames to marketplace codes.
	 *
	 * @type {Object<string,string>}
	 */
	var DOMAIN_MAP = {
		'amazon.com':    'US',
		'amazon.co.uk':  'UK',
		'amazon.de':     'DE',
		'amazon.fr':     'FR',
		'amazon.it':     'IT',
		'amazon.es':     'ES',
		'amazon.ca':     'CA',
		'amazon.co.jp':  'JP',
		'amazon.in':     'IN',
		'amazon.com.au': 'AU',
		'amazon.com.br': 'BR',
		'amazon.com.mx': 'MX',
		'amazon.sg':     'SG',
		'amazon.nl':     'NL',
		'amazon.sa':     'SA',
		'amazon.ae':     'AE',
		'amazon.se':     'SE',
		'amazon.pl':     'PL',
		'amazon.com.be': 'BE',
		'amazon.com.tr': 'TR',
		'amazon.eg':     'EG',
		'amazon.co.za':  'ZA',
	};

	/**
	 * Extract an ASIN (and optionally a marketplace) from user input.
	 *
	 * Accepts:
	 *  - A bare 10-character ASIN (e.g. "B08N5WRWNW")
	 *  - A full Amazon product URL (e.g. "https://amazon.de/dp/B08N5WRWNW")
	 *
	 * Short URLs (amzn.to, amzn.eu, a.co) cannot be parsed client-side
	 * because they require a redirect, so they return null.
	 *
	 * @param {string} input Raw user input (ASIN or URL).
	 * @return {?{asin: string, marketplace: ?string}} Parsed result or null.
	 */
	function extractAsinFromInput( input ) {
		if ( ! input || typeof input !== 'string' ) {
			return null;
		}

		var trimmed = input.trim();
		if ( ! trimmed ) {
			return null;
		}

		// Bare ASIN — 10 alphanumeric characters.
		if ( /^[A-Z0-9]{10}$/i.test( trimmed ) ) {
			return { asin: trimmed.toUpperCase(), marketplace: null };
		}

		// Not an Amazon URL — bail early.
		if ( trimmed.indexOf( 'amazon.' ) === -1 && trimmed.indexOf( 'amzn.' ) === -1 && trimmed.indexOf( 'a.co' ) === -1 ) {
			return null;
		}

		// Short URLs (amzn.to, amzn.eu, a.co) — cannot resolve client-side.
		if ( /\b(amzn\.to|amzn\.eu|a\.co)\b/i.test( trimmed ) ) {
			return null;
		}

		// Try to extract ASIN from known URL path patterns.
		var asinMatch = trimmed.match(
			/\/(?:dp|gp\/product|gp\/aw\/d|ASIN|exec\/obidos\/ASIN)\/([A-Z0-9]{10})/i
		);
		if ( ! asinMatch ) {
			return null;
		}

		var asin = asinMatch[1].toUpperCase();

		// Try to determine marketplace from hostname.
		var marketplace = null;
		try {
			// Ensure the input has a protocol so URL() can parse it.
			var urlStr = trimmed;
			if ( urlStr.indexOf( '://' ) === -1 ) {
				urlStr = 'https://' + urlStr;
			}
			var urlObj   = new URL( urlStr );
			var hostname = urlObj.hostname.replace( /^www\./, '' );

			// Walk DOMAIN_MAP; match from the end of the hostname to handle subdomains.
			var keys = Object.keys( DOMAIN_MAP );
			for ( var i = 0; i < keys.length; i++ ) {
				var domain = keys[ i ];
				// hostname equals or ends with '.'+domain
				if ( hostname === domain || hostname.indexOf( '.' + domain ) === hostname.length - domain.length - 1 ) {
					marketplace = DOMAIN_MAP[ domain ];
					break;
				}
			}
		} catch ( e ) {
			// URL parsing failed — we still have the ASIN, just no marketplace.
		}

		return { asin: asin, marketplace: marketplace };
	}

	/**
	 * Truncate a string to the given length, appending ellipsis if needed.
	 *
	 * @param {string} str    The string to truncate.
	 * @param {number} maxLen Maximum character length.
	 * @return {string} Truncated string.
	 */
	function truncate( str, maxLen ) {
		if ( ! str || str.length <= maxLen ) {
			return str || '';
		}
		return str.substring( 0, maxLen ) + '\u2026';
	}

	/**
	 * Format a price value with currency symbol.
	 *
	 * @param {number} price    Numeric price.
	 * @param {string} currency Currency code (e.g. 'USD', 'EUR').
	 * @return {string} Formatted price string.
	 */
	function formatPrice( price, currency ) {
		if ( ! price || price <= 0 ) {
			return '';
		}

		try {
			return new Intl.NumberFormat( undefined, {
				style:    'currency',
				currency: currency || 'USD',
			} ).format( price );
		} catch ( e ) {
			return currency + ' ' + price.toFixed( 2 );
		}
	}

	/**
	 * Get an i18n string from the afhAmazon global, with fallback.
	 *
	 * @param {string} key      The i18n key.
	 * @param {string} fallback Fallback string if key is missing.
	 * @return {string}
	 */
	function i18n( key, fallback ) {
		if ( typeof afhAmazon !== 'undefined' && afhAmazon.i18n && afhAmazon.i18n[ key ] ) {
			return afhAmazon.i18n[ key ];
		}
		return fallback;
	}

	/**
	 * AsinSearchControl — shared search component for Amazon products.
	 *
	 * @param {Object}   props              Component props.
	 * @param {Function} props.onSelect     Callback receiving the selected product object.
	 * @param {string}   [props.marketplace] Marketplace override (e.g. 'DE', 'US').
	 * @param {boolean}  [props.allowManual] Show "Add product manually" link.
	 * @param {string}   [props.label]       Custom label for the search input.
	 */
	function AsinSearchControl( props ) {
		var onSelect              = props.onSelect;
		var onMarketplaceChange   = props.onMarketplaceChange || null;
		var marketplace = props.marketplace
			|| ( typeof afhAmazon !== 'undefined' && afhAmazon.default_marketplace )
			|| 'US';
		var allowManual = props.allowManual || false;
		var label       = props.label || i18n( 'search_placeholder', __( 'Search by name, ASIN, or Amazon URL...', 'frumbik-affiliate-hub' ) );

		var queryState    = useState( '' );
		var query         = queryState[0];
		var setQuery      = queryState[1];

		var resultsState  = useState( [] );
		var results       = resultsState[0];
		var setResults    = resultsState[1];

		var loadingState  = useState( false );
		var isLoading     = loadingState[0];
		var setIsLoading  = loadingState[1];

		var errorState    = useState( '' );
		var error         = errorState[0];
		var setError      = errorState[1];

		var activeState   = useState( -1 );
		var activeIndex   = activeState[0];
		var setActiveIndex = activeState[1];

		var timerRef      = useRef( null );
		var xhrRef        = useRef( null );
		var resultsRef    = useRef( null );

		/**
		 * Perform an AJAX request to the given action endpoint.
		 *
		 * @param {string} action AJAX action name.
		 * @param {Object} data   POST data (nonce added automatically).
		 * @param {Function} onSuccess Success callback receiving response.data.
		 * @param {Function} onError   Error callback receiving error message.
		 */
		var doAjax = useCallback( function ( action, data, onSuccess, onError ) {
			// Abort any in-flight request.
			if ( xhrRef.current && typeof xhrRef.current.abort === 'function' ) {
				xhrRef.current.abort();
			}

			data.action = action;
			data.nonce  = typeof afhAmazon !== 'undefined' ? afhAmazon.nonce : '';

			var ajaxUrl = ( typeof afhAmazon !== 'undefined' && afhAmazon.ajax_url )
				? afhAmazon.ajax_url
				: ( typeof ajaxurl !== 'undefined' ? ajaxurl : '/wp-admin/admin-ajax.php' );

			xhrRef.current = jQuery.post( ajaxUrl, data, function ( response ) {
				xhrRef.current = null;
				if ( response && response.success ) {
					onSuccess( response.data );
				} else {
					var msg = ( response && response.data && response.data.message )
						? response.data.message
						: i18n( 'error', __( 'Search failed. Please try again.', 'frumbik-affiliate-hub' ) );
					onError( msg );
				}
			} ).fail( function ( jqXHR, textStatus ) {
				xhrRef.current = null;
				if ( textStatus !== 'abort' ) {
					onError( i18n( 'error', __( 'Search failed. Please try again.', 'frumbik-affiliate-hub' ) ) );
				}
			} );
		}, [] );

		/**
		 * Direct ASIN lookup — called when input matches the 10-char ASIN pattern.
		 *
		 * @param {string} asin The ASIN to look up.
		 */
		var lookupAsin = useCallback( function ( asin ) {
			setIsLoading( true );
			setError( '' );
			setResults( [] );
			setActiveIndex( -1 );

			doAjax(
				'frumbik_amazon_get_product',
				{ asin: asin, marketplace: marketplace },
				function ( data ) {
					setIsLoading( false );
					if ( data && data.product ) {
						setResults( [ data.product ] );
					} else {
						setResults( [] );
					}
				},
				function ( msg ) {
					setIsLoading( false );
					setError( msg );
				}
			);
		}, [ marketplace, doAjax ] );

		/**
		 * Keyword search — called after debounce for non-ASIN queries.
		 *
		 * @param {string} keyword The search keyword.
		 */
		var searchProducts = useCallback( function ( keyword ) {
			setIsLoading( true );
			setError( '' );
			setActiveIndex( -1 );

			doAjax(
				'frumbik_amazon_search_products',
				{ keyword: keyword, marketplace: marketplace },
				function ( data ) {
					setIsLoading( false );
					if ( data && data.items && data.items.length > 0 ) {
						setResults( data.items );
					} else {
						setResults( [] );
					}
				},
				function ( msg ) {
					setIsLoading( false );
					setError( msg );
				}
			);
		}, [ marketplace, doAjax ] );

		// Debounced search effect.
		useEffect( function () {
			if ( timerRef.current ) {
				clearTimeout( timerRef.current );
			}

			var trimmed = query.trim();

			if ( trimmed.length < MIN_QUERY_LEN ) {
				setResults( [] );
				setError( '' );
				setActiveIndex( -1 );
				return;
			}

			// Try extracting ASIN from input (handles bare ASINs and Amazon URLs).
			var extracted = extractAsinFromInput( trimmed );
			if ( extracted ) {
				// If URL contained a marketplace, notify the parent.
				if ( extracted.marketplace && typeof onMarketplaceChange === 'function' ) {
					onMarketplaceChange( extracted.marketplace );
				}
				lookupAsin( extracted.asin );
				return;
			}

			// Keyword search with debounce.
			timerRef.current = setTimeout( function () {
				searchProducts( trimmed );
			}, DEBOUNCE_MS );

			return function () {
				if ( timerRef.current ) {
					clearTimeout( timerRef.current );
				}
			};
		}, [ query, lookupAsin, searchProducts, onMarketplaceChange ] );

		// Cleanup in-flight XHR on unmount.
		useEffect( function () {
			return function () {
				if ( xhrRef.current && typeof xhrRef.current.abort === 'function' ) {
					xhrRef.current.abort();
				}
			};
		}, [] );

		/**
		 * Handle selecting a product from results.
		 *
		 * @param {Object} product The product data object.
		 */
		function handleSelect( product ) {
			setQuery( '' );
			setResults( [] );
			setActiveIndex( -1 );
			setError( '' );

			if ( typeof onSelect === 'function' ) {
				onSelect( product );
			}
		}

		/**
		 * Handle keyboard navigation within the results list.
		 *
		 * @param {KeyboardEvent} e The keydown event.
		 */
		function handleKeyDown( e ) {
			if ( results.length === 0 ) {
				return;
			}

			var totalItems = results.length + ( allowManual ? 1 : 0 );

			if ( e.key === 'ArrowDown' ) {
				e.preventDefault();
				setActiveIndex( function ( prev ) {
					return prev < totalItems - 1 ? prev + 1 : 0;
				} );
			} else if ( e.key === 'ArrowUp' ) {
				e.preventDefault();
				setActiveIndex( function ( prev ) {
					return prev > 0 ? prev - 1 : totalItems - 1;
				} );
			} else if ( e.key === 'Enter' && activeIndex >= 0 ) {
				e.preventDefault();
				if ( activeIndex < results.length ) {
					handleSelect( results[ activeIndex ] );
				}
				// If activeIndex === results.length and allowManual, user selected
				// "add manually" but that is handled by the manual link's own onClick.
			} else if ( e.key === 'Escape' ) {
				setResults( [] );
				setActiveIndex( -1 );
			}
		}

		// Scroll active item into view.
		useEffect( function () {
			if ( activeIndex >= 0 && resultsRef.current ) {
				var items = resultsRef.current.querySelectorAll( '.afh-amazon-search__result, .afh-amazon-search__manual' );
				if ( items[ activeIndex ] ) {
					items[ activeIndex ].scrollIntoView( { block: 'nearest' } );
				}
			}
		}, [ activeIndex ] );

		// Build the results list.
		var hasQuery    = query.trim().length >= MIN_QUERY_LEN;
		var showResults = hasQuery && ( results.length > 0 || isLoading || error );

		var resultItems = results.map( function ( product, idx ) {
			var isActive = idx === activeIndex;
			var className = 'afh-amazon-search__result' + ( isActive ? ' is-active' : '' );

			return el(
				'div',
				{
					key:       product.asin || idx,
					className: className,
					role:      'option',
					'aria-selected': isActive ? 'true' : 'false',
					tabIndex:  -1,
					onClick:   function () {
						handleSelect( product );
					},
					onMouseEnter: function () {
						setActiveIndex( idx );
					},
				},
				// Thumbnail.
				product.image_url
					? el( 'img', {
						className: 'afh-amazon-search__result-image',
						src:       product.image_url,
						alt:       product.title || product.asin,
						width:     40,
						height:    40,
						loading:   'lazy',
					} )
					: el( 'span', {
						className: 'afh-amazon-search__result-image afh-amazon-search__result-image--placeholder dashicons dashicons-format-image',
					} ),
				// Info: title + ASIN.
				el(
					'div',
					{ className: 'afh-amazon-search__result-info' },
					el( 'span', { className: 'afh-amazon-search__result-title' }, truncate( product.title, 80 ) ),
					el( 'code',  { className: 'afh-amazon-search__result-asin' }, product.asin )
				),
				// Price.
				product.current_price > 0
					? el( 'span', { className: 'afh-amazon-search__result-price' },
						formatPrice( product.current_price, product.currency )
					)
					: null
			);
		} );

		// Build dropdown content.
		var dropdownContent = null;
		if ( showResults ) {
			var children = [];

			if ( isLoading ) {
				children.push(
					el( 'div', { key: 'loading', className: 'afh-amazon-search__loading' },
						el( Spinner, null ),
						el( 'span', null, i18n( 'searching', __( 'Searching...', 'frumbik-affiliate-hub' ) ) )
					)
				);
			}

			if ( ! isLoading && error ) {
				children.push(
					el( 'div', { key: 'error', className: 'afh-amazon-search__error' }, error )
				);
			}

			if ( ! isLoading && ! error && results.length === 0 && hasQuery ) {
				children.push(
					el( 'div', { key: 'empty', className: 'afh-amazon-search__no-results' },
						i18n( 'no_results', __( 'No products found.', 'frumbik-affiliate-hub' ) )
					)
				);
			}

			if ( ! isLoading && resultItems.length > 0 ) {
				children = children.concat( resultItems );
			}

			if ( ! isLoading && allowManual ) {
				var manualIsActive = activeIndex === results.length;
				children.push(
					el(
						'div',
						{
							key:       'manual',
							className: 'afh-amazon-search__manual' + ( manualIsActive ? ' is-active' : '' ),
							role:      'option',
							'aria-selected': manualIsActive ? 'true' : 'false',
						},
						el( Button, {
							variant: 'link',
							onClick: function () {
								if ( typeof onSelect === 'function' ) {
									onSelect( { _manual: true } );
								}
							},
						}, i18n( 'add_manually', __( 'Add product manually', 'frumbik-affiliate-hub' ) ) )
					)
				);
			}

			dropdownContent = el(
				'div',
				{
					className: 'afh-amazon-search__results',
					role:      'listbox',
					ref:       resultsRef,
				},
				children
			);
		}

		// Main wrapper.
		return el(
			'div',
			{
				className: 'afh-amazon-search',
				onKeyDown: handleKeyDown,
			},
			el( TextControl, {
				label:       label,
				value:       query,
				onChange:     setQuery,
				placeholder: i18n( 'search_placeholder', __( 'Search by name, ASIN, or Amazon URL...', 'frumbik-affiliate-hub' ) ),
				autoComplete: 'off',
			} ),
			dropdownContent
		);
	}

	// Expose globally for other block scripts.
	window.afhAmazonSearch = {
		AsinSearchControl:    AsinSearchControl,
		extractAsinFromInput: extractAsinFromInput,
	};
} )();
