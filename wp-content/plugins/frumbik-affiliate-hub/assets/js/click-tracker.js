/**
 * Click Tracker for Affiliate Hub
 */
(function($) {
    'use strict';

    var AffiliateHubTracker = {
        init: function() {
            // Check if frumbikTracker is available
            if (typeof window.frumbikTracker === 'undefined') {
                return;
            }

            this.bindEvents();
        },

        bindEvents: function() {
            var self = this;

            // Capture phase (like amazon-click-tracker.js): fires before other
            // handlers and is immune to stopPropagation() in bubbling handlers
            // that used to swallow clicks. DON'T prevent default navigation.
            document.addEventListener('click', function(e) {
                var target = e.target;
                var anchor = (target && target.closest) ? target.closest('a') : null;
                if (!anchor || !anchor.href) {
                    return;
                }

                var linkPrefix = (window.frumbikTracker && window.frumbikTracker.linkPrefix) || 'go';

                // Check if this is an affiliate link
                if (anchor.href.indexOf('/' + linkPrefix + '/') !== -1) {
                    // Track click asynchronously without blocking navigation
                    self.trackClick(anchor.href);
                }
            }, true);
        },

        /**
         * Send a GA4 event via gtag when available, otherwise push a plain
         * dataLayer event (GTM setups define dataLayer but no global gtag —
         * the old typeof gtag check silently dropped 100% of events there).
         */
        sendGaEvent: function(name, params) {
            var cfg = window.frumbikGAConfig;
            if (!cfg || !cfg.enabled) {
                return;
            }

            if (typeof window.gtag === 'function') {
                // Route to the property configured in the plugin — without
                // send_to the event goes to whatever property the page's own
                // gtag config points at.
                if (cfg.measurementId) {
                    params.send_to = cfg.measurementId;
                }
                window.gtag('event', name, params);
            } else if (window.dataLayer && typeof window.dataLayer.push === 'function') {
                var dlEvent = { event: name };
                for (var key in params) {
                    if (Object.prototype.hasOwnProperty.call(params, key)) {
                        dlEvent[key] = params[key];
                    }
                }
                window.dataLayer.push(dlEvent);
            }
        },

        /**
         * Collect utm_* parameters from the current page URL (the AJAX request
         * itself goes to admin-ajax.php, which never carries the page's UTMs).
         */
        collectUtmParams: function() {
            var out = {};
            try {
                var qs = new URLSearchParams(window.location.search);
                ['utm_source', 'utm_medium', 'utm_campaign'].forEach(function(key) {
                    var value = qs.get(key);
                    if (value) {
                        out[key] = value.substring(0, 100);
                    }
                });
            } catch (e) {}
            return out;
        },

        trackClick: function(url) {
            // Check if frumbikTracker is available
            if (!window.frumbikTracker) {
                return;
            }

            // Input validation
            if (typeof url !== 'string' || !url || !window.frumbikTracker.ajax_url || !window.frumbikTracker.nonce) {
                return;
            }

            // Extract slug from URL
            var slug = this.extractSlugFromUrl(url);

            if (!slug || typeof slug !== 'string') {
                return;
            }

            // The server-side redirect records the click; this beacon ENRICHES
            // that row with data only the browser knows: the exact source page
            // URL, its UTM parameters and User-Agent Client Hints (real browser
            // version and Windows 11 detection despite the frozen UA string).
            var payload = $.extend({
                action: 'frumbik_track_click',
                url: url,
                page_url: window.location.href,
                slug: slug,
                nonce: window.frumbikTracker.nonce
            }, this.collectUtmParams());

            var sent = false;
            var send = function() {
                if (sent) {
                    return;
                }
                sent = true;
                $.ajax({
                    url: window.frumbikTracker.ajax_url,
                    type: 'POST',
                    data: payload,
                    async: true,
                    success: function(response) {
                    },
                    error: function(xhr, status, error) {
                    }
                });
            };

            if (navigator.userAgentData) {
                payload.ch_mobile = navigator.userAgentData.mobile ? '1' : '0';
                payload.ch_platform = navigator.userAgentData.platform || '';
                try {
                    payload.ch_brands = JSON.stringify(navigator.userAgentData.brands || []);
                } catch (e) {}

                // High-entropy values resolve async — but never delay the
                // beacon by more than 150 ms (the user is navigating away).
                try {
                    navigator.userAgentData
                        .getHighEntropyValues(['platformVersion', 'fullVersionList'])
                        .then(function(hi) {
                            payload.ch_platform_version = hi.platformVersion || '';
                            try {
                                payload.ch_full_version_list = JSON.stringify(hi.fullVersionList || []);
                            } catch (e) {}
                            send();
                        })
                        .catch(send);
                    setTimeout(send, 150);
                } catch (e) {
                    send();
                }
            } else {
                send();
            }

            // Google Analytics 4 event tracking (gtag or dataLayer fallback).
            // Note: transport_type is a Universal Analytics relic — GA4 uses
            // sendBeacon on its own, so it was removed.
            var gaPrefix = (window.frumbikGAConfig && window.frumbikGAConfig.eventPrefix) || 'afh_';
            this.sendGaEvent(gaPrefix + 'affiliate_click', {
                event_category: 'affiliate',
                link_slug: slug,
                link_url: url,
                page_url: window.location.href
            });
        },

        extractSlugFromUrl: function(url) {
            try {
                // Input validation
                if (typeof url !== 'string' || !url) {
                    return null;
                }
                
                var linkPrefix = (window.frumbikTracker && window.frumbikTracker.linkPrefix) || 'go';
                
                // Simple string-based approach
                var searchPattern = '/' + linkPrefix + '/';
                var startIndex = url.indexOf(searchPattern);
                
                if (startIndex === -1) {
                    return null;
                }
                
                var slugStart = startIndex + searchPattern.length;
                var slugPart = url.substring(slugStart);
                
                // Extract slug until first slash, question mark, or hash
                var endChars = ['/', '?', '#'];
                var endIndex = slugPart.length;
                
                for (var i = 0; i < endChars.length; i++) {
                    var charIndex = slugPart.indexOf(endChars[i]);
                    if (charIndex !== -1 && charIndex < endIndex) {
                        endIndex = charIndex;
                    }
                }
                
                return slugPart.substring(0, endIndex) || null;
                
            } catch (e) {
                return null;
            }
        }
    };

    // Initialize when document is ready
    $(document).ready(function() {
        AffiliateHubTracker.init();
    });

})(jQuery);