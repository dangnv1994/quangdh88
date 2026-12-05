/**
 * Keywords Autolinker Admin JavaScript
 * Consolidated version: handles both settings page and link edit page contexts
 */
jQuery(document).ready(function($) {
    'use strict';

    // Prevent multiple initializations
    if (window.AffiliateHubAutolinkerInitialized) {
        return;
    }
    window.AffiliateHubAutolinkerInitialized = true;

    function escapeHtml(text) {
        if (!text) return '';
        var div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    function escapeUrl(url) {
        if (!url) return '';
        return url.replace(/"/g, '&quot;').replace(/'/g, '&#x27;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    var AffiliateHubAutolinker = {
        conflictCheckTimeout: null,

        init: function() {
            this.bindEvents();
            this.setupExistingKeywords();
            this.initSortable();
        },

        bindEvents: function() {
            var self = this;

            // Unbind existing events to prevent duplicates
            $(document).off('click', '#add-keyword');
            $(document).off('click', '.remove-keyword');
            $(document).off('click', '.rebuild-cache-btn');
            $(document).off('input', 'input[name="autolink_keywords[]"]');
            $(document).off('focus', 'input[name="autolink_keywords[]"]');
            $(document).off('blur', 'input[name="autolink_keywords[]"]');

            // Add keyword button
            $(document).on('click', '#add-keyword', function(e) {
                e.preventDefault();
                self.addKeyword();
            });

            // Remove keyword button
            $(document).on('click', '.remove-keyword', function(e) {
                e.preventDefault();
                self.removeKeyword($(this));
            });

            // Rebuild cache button (settings page only — gracefully ignored if button absent)
            $(document).on('click', '.rebuild-cache-btn', function(e) {
                e.preventDefault();
                self.rebuildCache($(this));
            });

            // Input validation
            $(document).on('input', 'input[name="autolink_keywords[]"]', function() {
                var $input = $(this);
                // Use setTimeout to ensure the input value is fully updated
                setTimeout(function() {
                    self.validateKeyword($input);
                }, 10);
            });

            // Auto-focus new keywords
            $(document).on('focus', 'input[name="autolink_keywords[]"]', function() {
                $(this).closest('.keyword-tag').addClass('active');
            });

            $(document).on('blur', 'input[name="autolink_keywords[]"]', function() {
                $(this).closest('.keyword-tag').removeClass('active');
            });
        },

        setupExistingKeywords: function() {
            // Ensure all keyword tags have the expected structure
            $('.keyword-tag').each(function() {
                var $tag = $(this);

                // Wrap input + button if not already wrapped
                if ($tag.find('.keyword-input-wrapper').length === 0) {
                    var $input = $tag.find('input[name="autolink_keywords[]"]');
                    var $removeBtn = $tag.find('.remove-keyword');
                    $input.add($removeBtn).wrapAll('<div class="keyword-input-wrapper"></div>');
                }

                // Add status message div if missing
                if ($tag.find('.keyword-status-message').length === 0) {
                    $tag.append('<div class="keyword-status-message" style="display: none;"></div>');
                }
            });
        },

        addKeyword: function() {
            var container = $('#autolink-keywords-container');
            var newKeyword = $(
                '<div class="keyword-tag">' +
                '<div class="keyword-input-wrapper">' +
                '<input type="text" name="autolink_keywords[]" value="" placeholder="Enter keyword" />' +
                '<button type="button" class="button remove-keyword">\u00d7</button>' +
                '</div>' +
                '<div class="keyword-status-message" style="display: none;"></div>' +
                '</div>'
            );

            container.append(newKeyword);
            newKeyword.find('input').focus();

            // Re-initialize sortable if it exists
            if (container.hasClass('ui-sortable')) {
                container.sortable('refresh');
            }
        },

        removeKeyword: function($button) {
            var $tag = $button.closest('.keyword-tag');
            var isLastKeyword = $tag.siblings('.keyword-tag').length === 0;

            if (isLastKeyword) {
                // Clear the input and status message instead
                $tag.find('input').val('').focus();
                $tag.find('.keyword-status-message').hide();
            } else {
                // Remove the entire keyword tag
                $tag.fadeOut(200, function() {
                    $(this).remove();
                });
            }
        },

        validateKeyword: function($input) {
            var value = $input.val().trim();
            var $tag = $input.closest('.keyword-tag');
            var $statusMessage = $tag.find('.keyword-status-message');

            // Hide status message for empty values
            if (value === '') {
                $statusMessage.hide();
                $tag.removeClass('invalid duplicate conflict');
                return;
            }

            // Check for duplicates within current form first
            var duplicate = false;
            var allInputs = $('input[name="autolink_keywords[]"]').not($input);
            var currentValue = value.toLowerCase();

            allInputs.each(function() {
                var otherValue = $(this).val().trim().toLowerCase();
                if (otherValue === currentValue && otherValue !== '') {
                    duplicate = true;
                    return false;
                }
            });

            if (duplicate) {
                $statusMessage.removeClass('available conflict checking')
                              .addClass('conflict')
                              .html('\u274c Duplicate keyword in this form')
                              .show();
                $statusMessage.data('local-duplicate', true);
                return;
            }

            // Clear the local duplicate flag
            $statusMessage.removeData('local-duplicate');

            // Basic validation (no special characters that might break regex).
            // Unicode-aware: accents/diacritics (\u0105, \u00fc, \u00e9...) are valid keyword
            // characters \u2014 the old ASCII-only pattern rejected them.
            if (!/^[\p{L}\p{N}\s\-_]+$/u.test(value)) {
                $statusMessage.removeClass('available conflict checking')
                              .addClass('conflict')
                              .html('\u274c Only letters, numbers, spaces, hyphens and underscores allowed')
                              .show();
                return;
            }

            // Check for conflicts with other affiliate links (real-time)
            this.checkKeywordConflict($input, value);
        },

        checkKeywordConflict: function($input, keyword) {
            var $tag = $input.closest('.keyword-tag');
            var $statusMessage = $tag.find('.keyword-status-message');

            // Don't check AJAX conflicts if we have a local duplicate
            if ($statusMessage.data('local-duplicate')) {
                return;
            }

            // Get post ID — handle both new and existing posts
            var postId = $('#post_ID').val() || $('#ID').val() || 0;

            // Show checking status
            $statusMessage.removeClass('available conflict')
                          .addClass('checking')
                          .html('\u23f3 Checking...')
                          .show();

            // Check if we have AJAX configuration
            if (!window.frumbikAutolinker || !window.frumbikAutolinker.ajaxUrl) {
                $statusMessage.removeClass('checking available')
                              .addClass('conflict')
                              .html('\u274c Configuration error')
                              .show();
                return;
            }

            // Clear previous timeout
            if (this.conflictCheckTimeout) {
                clearTimeout(this.conflictCheckTimeout);
            }

            // Debounce the check
            this.conflictCheckTimeout = setTimeout(function() {
                $.ajax({
                    url: window.frumbikAutolinker.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'frumbik_check_keyword_conflict',
                        keyword: keyword,
                        post_id: postId,
                        nonce: window.frumbikAutolinker.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            if (response.data.conflict) {
                                var conflictHtml = '\ud83d\udea8 CONFLICT! Keyword already in use<br>' +
                                                 '<strong>' + escapeHtml(response.data.existing_link_name) + '</strong> (ID: ' + parseInt(response.data.existing_link_id) + ')';

                                if (response.data.existing_link_edit_url) {
                                    conflictHtml += '<br><a href="' + escapeUrl(response.data.existing_link_edit_url) + '" target="_blank" style="color: #0073aa;">\u279c Edit link</a>';
                                }

                                $statusMessage.removeClass('checking available')
                                              .addClass('conflict')
                                              .html(conflictHtml)
                                              .show();
                            } else {
                                // No conflict — hide status message
                                $statusMessage.hide();
                            }
                        } else {
                            $statusMessage.removeClass('checking available')
                                          .addClass('conflict')
                                          .html('\u274c Error checking keyword')
                                          .show();
                        }
                    },
                    error: function() {
                        $statusMessage.removeClass('checking available')
                                      .addClass('conflict')
                                      .html('\u274c Network error')
                                      .show();
                    }
                });
            }, 300);
        },

        initSortable: function() {
            var container = $('#autolink-keywords-container');

            if (container.length && typeof $.fn.sortable !== 'undefined') {
                container.sortable({
                    items: '.keyword-tag',
                    cursor: 'move',
                    placeholder: 'ui-sortable-placeholder',
                    tolerance: 'pointer',
                    start: function(e, ui) {
                        ui.placeholder.height(ui.item.outerHeight());
                    },
                    stop: function() {
                        container.trigger('sortable-update');
                    }
                });
            }
        },

        /**
         * Rebuild the autolinker keyword cache (settings page context)
         */
        rebuildCache: function($button) {
            if (!window.frumbikAutolinker || !window.frumbikAutolinker.strings) {
                return;
            }

            if (!confirm(window.frumbikAutolinker.strings.confirmRebuildCache)) {
                return;
            }

            var $container = $button.closest('.affiliate-hub-info-box');
            var originalText = $button.text();

            // Show loading state
            $button.text(window.frumbikAutolinker.strings.rebuildingCache).prop('disabled', true);
            $container.addClass('affiliate-hub-loading');

            $.ajax({
                url: window.frumbikAutolinker.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'frumbik_rebuild_autolinker_cache',
                    nonce: window.frumbikAutolinker.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $button.text(window.frumbikAutolinker.strings.cacheRebuilt);

                        $container.prepend(
                            '<div class="notice notice-success is-dismissible inline">' +
                            '<p>' + response.data.message + '</p>' +
                            '</div>'
                        );

                        // Reload page after 2 seconds to show updated stats
                        setTimeout(function() {
                            location.reload();
                        }, 2000);

                    } else {
                        $button.text(window.frumbikAutolinker.strings.errorRebuildingCache);

                        $container.prepend(
                            '<div class="notice notice-error is-dismissible inline">' +
                            '<p>' + (response.data ? response.data.message : 'Unknown error') + '</p>' +
                            '</div>'
                        );
                    }
                },
                error: function() {
                    $button.text(window.frumbikAutolinker.strings.errorRebuildingCache);

                    $container.prepend(
                        '<div class="notice notice-error is-dismissible inline">' +
                        '<p>' + window.frumbikAutolinker.strings.errorRebuildingCache + '</p>' +
                        '</div>'
                    );
                },
                complete: function() {
                    setTimeout(function() {
                        $button.text(originalText).prop('disabled', false);
                        $container.removeClass('affiliate-hub-loading');
                    }, 3000);
                }
            });
        },

        /**
         * Get keyword statistics from the current form
         */
        getKeywordStats: function() {
            var keywords = [];
            $('input[name="autolink_keywords[]"]').each(function() {
                var value = $(this).val().trim();
                if (value !== '') {
                    keywords.push(value);
                }
            });

            var uniqueSet = [];
            keywords.forEach(function(k) {
                var lower = k.toLowerCase();
                if (uniqueSet.indexOf(lower) === -1) {
                    uniqueSet.push(lower);
                }
            });

            return {
                total: keywords.length,
                unique: uniqueSet.length,
                duplicates: keywords.length - uniqueSet.length
            };
        },

        /**
         * Export keywords as JSON string
         */
        exportKeywords: function() {
            var keywords = [];
            $('input[name="autolink_keywords[]"]').each(function() {
                var value = $(this).val().trim();
                if (value !== '') {
                    keywords.push(value);
                }
            });

            return JSON.stringify(keywords);
        },

        /**
         * Import keywords from a JSON string
         */
        importKeywords: function(keywordData) {
            try {
                var keywords = JSON.parse(keywordData);
                var container = $('#autolink-keywords-container');
                var self = this;

                // Clear existing keywords
                container.empty();

                // Add imported keywords
                keywords.forEach(function(keyword) {
                    container.append(
                        '<div class="keyword-tag">' +
                        '<div class="keyword-input-wrapper">' +
                        '<input type="text" name="autolink_keywords[]" value="' + $('<div>').text(keyword).html() + '" placeholder="Enter keyword" />' +
                        '<button type="button" class="button remove-keyword">\u00d7</button>' +
                        '</div>' +
                        '<div class="keyword-status-message" style="display: none;"></div>' +
                        '</div>'
                    );
                });

                // Ensure at least one empty field
                if (keywords.length === 0) {
                    self.addKeyword();
                }

                // Re-initialize sortable
                self.initSortable();

                return true;
            } catch (e) {
                return false;
            }
        }
    };

    // Initialize
    AffiliateHubAutolinker.init();

    // Expose to global scope for potential external use
    window.AffiliateHubAutolinker = AffiliateHubAutolinker;
});
