/**
 * Analytics Dashboard JavaScript - Production Version
 */

// Wait for jQuery and ensure everything is available
jQuery(document).ready(function($) {
    // Verify dependencies
    if (typeof frumbikAnalytics === 'undefined') {
        return;
    }
    
    if (typeof ApexCharts === 'undefined') {
        return;
    }
    
    // Initialize Analytics Dashboard
    window.analyticsDashboard = new AnalyticsDashboard();
});

/**
 * Escape HTML entities to prevent XSS.
 */
function escapeHtml(text) {
    if (!text) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

/**
 * Escape a URL for safe use in HTML attributes.
 */
function escapeUrl(url) {
    if (!url) return '';
    return url.replace(/"/g, '&quot;').replace(/'/g, '&#x27;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
}

class AnalyticsDashboard {
    constructor() {
        this.isLoading = false;
        this.isLoadingActivity = false;
        this.charts = {};
        this.currentActivityPage = 1;
        this.currentActivitySort = { column: 'clicked_at', order: 'DESC' };
        this.initDashboard();
    }
    
    initDashboard() {
        // Hide loading message and show content
        const loadingEl = document.getElementById('analytics-loading');
        const contentEl = document.getElementById('analytics-content');
        
        if (loadingEl) {
            loadingEl.style.display = 'none';
        }
        
        if (contentEl) {
            contentEl.style.display = 'block';
        }
        
        // Check for preselected link ID and set it in the filter
        if (frumbikAnalytics.preselected_link_id && frumbikAnalytics.preselected_link_id > 0) {
            const linkFilter = document.getElementById('link-filter');
            if (linkFilter) {
                linkFilter.value = frumbikAnalytics.preselected_link_id;
                
                // Trigger change event to update the dashboard
                linkFilter.dispatchEvent(new Event('change'));
            }
        }
        
        // Initialize activity controls
        this.initActivityControls();
        
        // Load dashboard data
        this.loadDashboardData();
    }
    
    loadDashboardData() {
        if (this.isLoading) {
            return;
        }
        
        this.isLoading = true;
        this.showLoadingState();
        
        const filterData = this.getFilters();
        
        // Check if filters are valid (getFilters returns null for invalid custom range)
        if (filterData === null) {
            this.isLoading = false;
            this.hideLoadingState();
            return;
        }
        
        const ajaxData = {
            action: 'frumbik_analytics_data',
            nonce: frumbikAnalytics.nonce,
            ...filterData
        };
        
        jQuery.ajax({
            url: frumbikAnalytics.ajax_url,
            type: 'POST',
            data: ajaxData,
            success: (response) => {
                
                if (response.success) {
                    this.renderDashboard(response.data);
                } else {
                    this.showError('Failed to load dashboard data: ' + (response.data || 'Unknown error'));
                }
                
                this.isLoading = false;
                this.hideLoadingState();
            },
            error: (xhr, status, error) => {
                this.showError('Network error loading dashboard data');
                this.isLoading = false;
                this.hideLoadingState();
            }
        });
    }
    
    renderDashboard(data) {
        
        try {
            // Render summary stats first
            this.renderSummaryStats(data.summary || {});
            
            // Render charts
            this.renderClicksChart(data.trends || []);
            this.renderTopLinksChart(data.top_links || []);

            // Render breakdown charts
            if (data.top_referrers) this.renderTopReferrers(data.top_referrers);
            if (data.browser_stats) this.renderBrowsersBreakdown(data.browser_stats);
            if (data.geo_stats) this.renderCountriesBreakdown(data.geo_stats);
            this.renderAbVariants(data.ab_variants || []);

            // Render tables
            this.renderTopLinksTable(data.top_links || []);
            this.renderRecentActivityTable(data.recent_activity || []);
            
        } catch (error) {
            this.showError('Error rendering dashboard: ' + error.message);
        }
    }
    
    renderSummaryStats(summary) {
        
        // Update summary cards using ID selectors
        const stats = [
            { id: 'total-clicks', value: summary.total_clicks || 0 },
            { id: 'unique-clicks', value: summary.unique_clicks || 0 },
            { id: 'unique-sessions', value: summary.unique_sessions || 0 },
            { id: 'avg-processing-time', value: Math.round(summary.avg_processing_time || 0) },
            { id: 'geo-cache-rate', value: Math.round(summary.geo_cache_hit_rate || 0) }
        ];
        
        stats.forEach(stat => {
            const element = document.getElementById(stat.id);
            if (element) {
                element.textContent = stat.value;
            } else {
            }
        });
        
    }
    
    renderClicksChart(data) {
        
        const chartElement = document.getElementById('clicks-chart');
        if (!chartElement) {
            return;
        }
        
        const options = {
            series: [{
                name: 'Total Clicks',
                data: data.map(item => ({
                    x: item.date,
                    y: parseInt(item.total_clicks) || 0
                }))
            }, {
                name: 'Unique Clicks',
                data: data.map(item => ({
                    x: item.date,
                    y: parseInt(item.unique_clicks) || 0
                }))
            }],
            chart: {
                type: 'area',
                height: 350,
                toolbar: { show: false }
            },
            colors: ['#007cba', '#00a0d2'],
            dataLabels: { enabled: false },
            stroke: { curve: 'smooth', width: 2 },
            xaxis: {
                type: 'datetime',
                labels: { format: 'MMM dd' }
            },
            yaxis: {
                title: { text: 'Clicks' }
            }
        };
        
        if (this.charts.clicks) {
            this.charts.clicks.destroy();
        }
        
        this.charts.clicks = new ApexCharts(chartElement, options);
        this.charts.clicks.render();
    }
    
    renderTopLinksChart(data) {
        
        const chartElement = document.getElementById('top-links-chart');
        if (!chartElement) {
            return;
        }
        
        const options = {
            series: data.map(item => parseInt(item.total_clicks) || 0),
            chart: {
                type: 'donut',
                height: 350
            },
            labels: data.map(item => item.link_title || 'Unknown'),
            colors: ['#007cba', '#00a0d2', '#0073aa', '#005177', '#003f5c']
        };
        
        if (this.charts.topLinks) {
            this.charts.topLinks.destroy();
        }
        
        this.charts.topLinks = new ApexCharts(chartElement, options);
        this.charts.topLinks.render();
    }
    
    renderTopLinksTable(data) {
        
        const tableBody = document.querySelector('#top-links-table tbody');
        if (!tableBody) {
            return;
        }
        
        tableBody.innerHTML = '';
        
        if (data.length === 0) {
            tableBody.innerHTML = '<tr><td colspan="6">No data available</td></tr>';
            return;
        }
        
        data.forEach(link => {
            const row = document.createElement('tr');
            const editUrl = `${window.location.origin}/wp-admin/post.php?post=${parseInt(link.link_id) || 0}&action=edit`;
            const destinationUrl = link.destination_url || 'Not set';
            const lastClick = link.last_click ? new Date(link.last_click).toLocaleString() : 'Never';

            row.innerHTML = `
                <td class="link-title"><a href="${escapeUrl(editUrl)}" target="_blank" title="Edit link">${escapeHtml(link.link_title || 'Unknown')}</a></td>
                <td class="url-cell"><span title="${escapeHtml(destinationUrl)}">${escapeHtml(destinationUrl.length > 50 ? destinationUrl.substring(0, 50) + '...' : destinationUrl)}</span></td>
                <td class="number">${parseInt(link.total_clicks) || 0}</td>
                <td class="number">${parseInt(link.unique_clicks) || 0}</td>
                <td class="number">${parseFloat(link.ctr_rate) || 0}%</td>
                <td class="date-cell"><span title="${escapeHtml(link.last_click || 'Never')}">${escapeHtml(lastClick)}</span></td>
            `;
            tableBody.appendChild(row);
        });
        
    }
    
    renderRecentActivityTable(data) {

        // For initial load, trigger the new paginated table load
        this.loadRecentActivity();
    }

    /**
     * Clean a referrer domain label for display.
     *
     * Converts traffic_source identifiers like "search_google" to
     * human-readable names like "Google Search".
     *
     * @param {string} raw The raw domain or traffic_source value.
     * @return {string} A cleaned, human-readable label.
     */
    cleanReferrerLabel(raw) {
        if (!raw) return 'Direct';

        const labelMap = {
            'direct':              'Direct',
            'search_google':       'Google Search',
            'search_bing':         'Bing Search',
            'search_yahoo':        'Yahoo Search',
            'search_duckduckgo':   'DuckDuckGo',
            'search_baidu':        'Baidu',
            'social_facebook':     'Facebook',
            'social_facebook_app': 'Facebook (App)',
            'social_twitter':      'Twitter',
            'social_twitter_app':  'Twitter (App)',
            'social_reddit':       'Reddit',
            'social_reddit_app':   'Reddit (App)',
            'social_instagram':    'Instagram',
            'social_instagram_app':'Instagram (App)',
            'social_linkedin':     'LinkedIn',
            'social_linkedin_app': 'LinkedIn (App)',
            'social_youtube':      'YouTube',
            'social_tiktok':       'TikTok',
            'social_mobile_webview':'Social Media (Mobile)',
            'mobile_direct':       'Mobile Browser',
            'referral':            'External Website',
            'internal':            'Internal',
            'bot':                 'Bot / Crawler',
            'utm_email':           'Email Campaign',
            'utm_newsletter':      'Newsletter',
            'utm_campaign':        'Campaign'
        };

        const key = raw.toLowerCase();
        if (labelMap[key]) return labelMap[key];

        // Handle generic utm_ prefixed values.
        if (key.startsWith('utm_')) {
            return raw.substring(4).charAt(0).toUpperCase() + raw.substring(5) + ' (UTM)';
        }

        return raw;
    }

    /**
     * Render Top Referrers donut chart and table.
     *
     * @param {Array} data Array of {domain, count} objects.
     */
    renderTopReferrers(data) {
        const chartEl = document.getElementById('top-referrers-chart');
        const tableBody = document.querySelector('#top-referrers-table tbody');

        if (!data || data.length === 0) {
            if (chartEl) chartEl.innerHTML = '<p style="text-align:center;color:#666;padding:20px;">No referrer data available</p>';
            if (tableBody) tableBody.innerHTML = '<tr><td colspan="2" style="text-align:center;">No data</td></tr>';
            return;
        }

        // Chart: top 10 entries.
        const chartData = data.slice(0, 10);
        const labels = chartData.map(item => this.cleanReferrerLabel(item.domain));
        const series = chartData.map(item => parseInt(item.count, 10) || 0);

        if (chartEl) {
            if (this.charts.topReferrers) {
                this.charts.topReferrers.destroy();
            }

            const options = {
                series: series,
                chart: {
                    type: 'donut',
                    height: 280,
                    toolbar: { show: false }
                },
                labels: labels,
                colors: ['#007cba', '#00a0d2', '#0073aa', '#005177', '#003f5c', '#2f4b7c', '#665191', '#a05195', '#d45087', '#f95d6a'],
                dataLabels: { enabled: false },
                legend: {
                    position: 'bottom',
                    fontSize: '12px'
                }
            };

            this.charts.topReferrers = new ApexCharts(chartEl, options);
            this.charts.topReferrers.render();
        }

        // Table: all 15 entries.
        if (tableBody) {
            tableBody.innerHTML = '';
            data.forEach(item => {
                const row = document.createElement('tr');
                const label = this.cleanReferrerLabel(item.domain);
                const count = parseInt(item.count, 10) || 0;
                row.innerHTML = '<td>' + escapeHtml(label) + '</td><td>' + count.toLocaleString() + '</td>';
                tableBody.appendChild(row);
            });
        }
    }

    /**
     * Render the A/B Test Variants card (2.4.0).
     *
     * The card is hidden until at least one variant row exists — most sites
     * have no A/B tests configured and an empty card would just be noise.
     *
     * @param {Array} data Array of {link_id, link_title, variant, clicks, share} objects.
     */
    renderAbVariants(data) {
        const card = document.getElementById('ab-variants-card');
        const tableBody = document.querySelector('#ab-variants-table tbody');

        if (!card || !tableBody) return;

        if (!data || data.length === 0) {
            card.style.display = 'none';
            return;
        }

        card.style.display = '';
        tableBody.innerHTML = '';

        let previousLinkId = null;
        data.forEach(item => {
            const row = document.createElement('tr');
            // Only print the link title on its first row — visual grouping.
            const title = (item.link_id === previousLinkId) ? '' : (item.link_title || ('#' + item.link_id));
            previousLinkId = item.link_id;
            const clicks = parseInt(item.clicks, 10) || 0;
            const share = parseFloat(item.share) || 0;
            row.innerHTML = '<td>' + escapeHtml(title) + '</td>'
                + '<td><strong>' + escapeHtml(String(item.variant)) + '</strong></td>'
                + '<td>' + clicks.toLocaleString() + '</td>'
                + '<td>' + share + '%</td>';
            tableBody.appendChild(row);
        });
    }

    /**
     * Render Browsers breakdown donut chart.
     *
     * @param {Array} data Array of {browser, count} objects.
     */
    renderBrowsersBreakdown(data) {
        const chartEl = document.getElementById('browsers-breakdown-chart');
        if (!chartEl) return;

        if (!data || data.length === 0) {
            chartEl.innerHTML = '<p style="text-align:center;color:#666;padding:20px;">No browser data available</p>';
            return;
        }

        // Top 8 browsers.
        const chartData = data.slice(0, 8);
        const labels = chartData.map(item => item.browser || 'Unknown');
        const series = chartData.map(item => parseInt(item.count, 10) || 0);

        if (this.charts.browsersBreakdown) {
            this.charts.browsersBreakdown.destroy();
        }

        const options = {
            series: series,
            chart: {
                type: 'donut',
                height: 280,
                toolbar: { show: false }
            },
            labels: labels,
            colors: ['#007cba', '#00a0d2', '#0073aa', '#005177', '#003f5c', '#2f4b7c', '#665191', '#a05195'],
            dataLabels: { enabled: false },
            legend: {
                position: 'bottom',
                fontSize: '12px'
            }
        };

        this.charts.browsersBreakdown = new ApexCharts(chartEl, options);
        this.charts.browsersBreakdown.render();
    }

    /**
     * Render Countries breakdown donut chart.
     *
     * @param {Array} data Array of {country, count} objects.
     */
    renderCountriesBreakdown(data) {
        const chartEl = document.getElementById('countries-breakdown-chart');
        if (!chartEl) return;

        if (!data || data.length === 0) {
            chartEl.innerHTML = '<p style="text-align:center;color:#666;padding:20px;">No country data available</p>';
            return;
        }

        // Top 10 countries.
        const chartData = data.slice(0, 10);
        const labels = chartData.map(item => item.country || 'Unknown');
        const series = chartData.map(item => parseInt(item.count, 10) || 0);

        if (this.charts.countriesBreakdown) {
            this.charts.countriesBreakdown.destroy();
        }

        const options = {
            series: series,
            chart: {
                type: 'donut',
                height: 280,
                toolbar: { show: false }
            },
            labels: labels,
            colors: ['#007cba', '#00a0d2', '#0073aa', '#005177', '#003f5c', '#2f4b7c', '#665191', '#a05195', '#d45087', '#f95d6a'],
            dataLabels: { enabled: false },
            legend: {
                position: 'bottom',
                fontSize: '12px'
            }
        };

        this.charts.countriesBreakdown = new ApexCharts(chartEl, options);
        this.charts.countriesBreakdown.render();
    }

    getDateRange() {
        const select = document.getElementById('date-range');
        // Always return a default value if nothing is selected
        return select && select.value ? select.value : '30';
    }
    
    getFilters() {
        
        const filters = {
            date_range: this.getDateRange()
        };
        
        // Add link filter
        const linkFilter = document.getElementById('link-filter');
        if (linkFilter) {
            if (linkFilter.value) {
                filters.link_id = linkFilter.value;
            }
        } else {
        }
        
        // Add category filter (multi-select)
        if (window.categoryMultiSelect && window.categoryMultiSelect.isInitialized) {
            const selectedCategoryIds = window.categoryMultiSelect.getSelectedIds();
            if (selectedCategoryIds.length > 0) {
                filters.category_ids = selectedCategoryIds;
            }
        } else {
            // Check if there's a simple category select fallback
            const categorySelect = document.getElementById('category-filter');
            if (categorySelect && categorySelect.value) {
                filters.category_ids = [categorySelect.value];
            }
        }
        
        // Add tag filter (multi-select)
        if (window.tagMultiSelect && window.tagMultiSelect.isInitialized) {
            const selectedTagIds = window.tagMultiSelect.getSelectedIds();
            if (selectedTagIds.length > 0) {
                filters.tag_ids = selectedTagIds;
            }
        } else {
            // Check if there's a simple tag select fallback
            const tagSelect = document.getElementById('tag-filter');
            if (tagSelect && tagSelect.value) {
                filters.tag_ids = [tagSelect.value];
            }
        }
        
        // Add unique only filter
        const uniqueOnly = document.getElementById('unique-only');
        if (uniqueOnly) {
            if (uniqueOnly.checked) {
                filters.unique_only = '1';
            }
        } else {
        }

        // Include bot traffic (excluded from statistics by default)
        const includeBots = document.getElementById('include-bots');
        if (includeBots && includeBots.checked) {
            filters.include_bots = '1';
        }

        // Add custom date range if selected
        if (filters.date_range === 'custom') {
            const dateFrom = document.getElementById('date-from');
            const dateTo = document.getElementById('date-to');
            
            if (dateFrom && dateFrom.value) {
                filters.date_from = dateFrom.value;
            } else {
            }
            
            if (dateTo && dateTo.value) {
                filters.date_to = dateTo.value;
            } else {
            }
            
            // If custom is selected but dates are missing, don't proceed
            if (!filters.date_from || !filters.date_to) {
                return null; // Signal that we shouldn't proceed with the request
            }
        }
        
        return filters;
    }
    
    showLoadingState() {
        const charts = document.querySelectorAll('.chart-container');
        const tables = document.querySelectorAll('.table-container');
        const summaryCards = document.querySelectorAll('.summary-card');
        
        [...charts, ...tables, ...summaryCards].forEach(container => {
            container.style.opacity = '0.5';
        });
        
        // Show loading indicator on Apply button
        const applyBtn = document.getElementById('apply-filters');
        if (applyBtn) {
            applyBtn.textContent = 'Loading...';
            applyBtn.disabled = true;
        }
    }
    
    hideLoadingState() {
        const charts = document.querySelectorAll('.chart-container');
        const tables = document.querySelectorAll('.table-container');
        const summaryCards = document.querySelectorAll('.summary-card');
        
        [...charts, ...tables, ...summaryCards].forEach(container => {
            container.style.opacity = '1';
        });
        
        // Restore Apply button
        const applyBtn = document.getElementById('apply-filters');
        if (applyBtn) {
            applyBtn.textContent = 'Apply Filters';
            applyBtn.disabled = false;
        }
    }
    
    showError(message) {
        
        const errorContainer = document.createElement('div');
        errorContainer.className = 'notice notice-error';
        errorContainer.innerHTML = `<p><strong>Analytics Error:</strong> ${escapeHtml(message)}</p>`;
        
        const contentEl = document.getElementById('analytics-content');
        if (contentEl) {
            contentEl.insertBefore(errorContainer, contentEl.firstChild);
        }
    }
}

// Setup event handlers
jQuery(document).ready(function($) {
    
    // Apply Filters button
    $('#apply-filters').on('click', function() {
        if (window.analyticsDashboard) {
            try {
                window.analyticsDashboard.loadDashboardData();
            } catch (error) {
            }
        } else {
        }
    });
    
    // Date range change handler
    $('#date-range').on('change', function() {
        const value = this.value;
        
        try {
            // Show/hide custom date range inputs
            const customRange = $('.custom-date-range');
            if (value === 'custom') {
                customRange.show();
                // Don't auto-reload for custom, wait for dates to be set
            } else {
                customRange.hide();
                // Auto-reload when not custom
                if (window.analyticsDashboard) {
                    window.analyticsDashboard.loadDashboardData();
                }
            }
        } catch (error) {
        }
    });
    
    // Link filter change
    $('#link-filter').on('change', function() {
        try {
            if (window.analyticsDashboard) {
                window.analyticsDashboard.loadDashboardData();
            }
        } catch (error) {
        }
    });
    
    // Unique only checkbox
    $('#unique-only').on('change', function() {
        try {
            if (window.analyticsDashboard) {
                window.analyticsDashboard.loadDashboardData();
            }
        } catch (error) {
        }
    });

    // Include bot traffic checkbox — reloads immediately, like Unique only.
    // Without this it only took effect after clicking "Apply Filters", which
    // read as "the filter is broken".
    $('#include-bots').on('change', function() {
        try {
            if (window.analyticsDashboard) {
                window.analyticsDashboard.loadDashboardData();
            }
        } catch (error) {
        }
    });


    // Custom date inputs
    $('#date-from, #date-to').on('change', function() {
        try {
            // Only auto-reload if both dates are set
            const dateFrom = $('#date-from').val();
            const dateTo = $('#date-to').val();
            
            if (dateFrom && dateTo && window.analyticsDashboard) {
                window.analyticsDashboard.loadDashboardData();
            } else {
            }
        } catch (error) {
        }
    });
    
    // Export CSV button
    $('#export-data').on('click', function(e) {
        e.preventDefault();

        try {
            if (!window.analyticsDashboard) {
                alert('Analytics dashboard not initialized');
                return;
            }

            // Show loading state
            const button = $(this);
            const originalText = button.text();
            button.text('Exporting...').prop('disabled', true);

            // Get current filters
            const filters = window.analyticsDashboard.getFilters();

            // Check if filters are valid
            if (!filters) {
                alert('Please set valid date range before exporting');
                button.text(originalText).prop('disabled', false);
                return;
            }

            // Check if we have the necessary AJAX data
            if (typeof frumbikAnalytics === 'undefined') {
                alert('Analytics configuration not loaded');
                button.text(originalText).prop('disabled', false);
                return;
            }

            // Check total clicks from summary card to decide export strategy
            const totalClicksEl = document.getElementById('total-clicks');
            const totalClicks = totalClicksEl ? parseInt(totalClicksEl.textContent, 10) || 0 : 0;

            if (totalClicks > 5000 && frumbikAnalytics.stream_nonce && frumbikAnalytics.admin_url) {
                // Use streaming export for large datasets
                let streamUrl = frumbikAnalytics.admin_url + 'admin-post.php?action=frumbik_stream_export&_wpnonce=' + encodeURIComponent(frumbikAnalytics.stream_nonce);

                if (filters.date_range) {
                    streamUrl += '&date_range=' + encodeURIComponent(filters.date_range);
                }
                if (filters.date_from) {
                    streamUrl += '&date_from=' + encodeURIComponent(filters.date_from);
                }
                if (filters.date_to) {
                    streamUrl += '&date_to=' + encodeURIComponent(filters.date_to);
                }
                if (filters.link_id) {
                    streamUrl += '&link_id=' + encodeURIComponent(filters.link_id);
                }
                if (filters.unique_only) {
                    streamUrl += '&unique_only=1';
                }
                if (filters.include_bots) {
                    streamUrl += '&include_bots=1';
                }

                window.location.href = streamUrl;
                button.text(originalText).prop('disabled', false);
                return;
            }

            // Prepare export data (AJAX+Blob approach for smaller datasets)
            const exportData = {
                action: 'frumbik_export_analytics',
                nonce: frumbikAnalytics?.nonce || wp.ajax.settings.nonce || jQuery('#_wpnonce').val() || '',
                ...filters
            };

            // Make AJAX request for export
            jQuery.ajax({
                url: frumbikAnalytics?.ajax_url || '',
                type: 'POST',
                data: exportData,
                success: function(response) {
                    if (response.success && response.data && response.data.csv_data) {
                        // Create and trigger download
                        const blob = new Blob([response.data.csv_data], { type: 'text/csv;charset=utf-8;' });
                        const link = document.createElement('a');
                        const url = URL.createObjectURL(blob);

                        link.setAttribute('href', url);
                        link.setAttribute('download', response.data.filename || 'affiliate-hub-analytics.csv');
                        link.style.visibility = 'hidden';

                        document.body.appendChild(link);
                        link.click();
                        document.body.removeChild(link);

                        // Show success message
                        if (typeof wp !== 'undefined' && wp.data && wp.data.dispatch) {
                            wp.data.dispatch('core/notices').createSuccessNotice('CSV exported successfully!');
                        } else {
                            alert('CSV exported successfully! (' + (response.data.record_count || 0) + ' records)');
                        }
                    } else {
                        alert('Export failed: ' + (response.data?.message || 'Invalid response format'));
                    }
                },
                error: function(xhr, status, error) {
                    alert('Export failed: Network error - ' + error);
                },
                complete: function() {
                    // Restore button state
                    button.text(originalText).prop('disabled', false);
                }
            });

        } catch (error) {
            alert('Export failed: ' + error.message);
            $('#export-data').text('Export CSV').prop('disabled', false);
        }
    });
    
    // Initialize activity controls when dashboard is ready
    if (window.analyticsDashboard) {
        window.analyticsDashboard.initActivityControls();
    }
});

// Recent Activity Pagination Methods
AnalyticsDashboard.prototype.loadRecentActivity = function(page = 1, perPage = null, sortBy = 'click_time', sortOrder = 'DESC') {
    
    if (this.isLoadingActivity) {
        return;
    }
    
    this.isLoadingActivity = true;
    
    const currentPerPage = perPage || document.getElementById('activity-per-page')?.value || 25;
    
        
        if (typeof frumbikAnalytics === 'undefined') {
            
            // Fallback - try to get from WordPress
            if (typeof wp !== 'undefined' && wp.ajax && wp.ajax.settings) {
                var fallbackData = {
                    action: 'frumbik_recent_activity',
                    nonce: wp.ajax.settings.nonce || jQuery('#_wpnonce').val() || '',
                    page: page,
                    per_page: parseInt(currentPerPage),
                    sort_by: sortBy,
                    sort_order: sortOrder,
                    ...this.getFilters()
                };
                
                
                jQuery.ajax({
                    url: wp.ajax.settings.url || '',
                    type: 'POST',
                    data: fallbackData,
                    success: (response) => {
                        
                        if (response.success) {
                            this.renderPaginatedActivity(response.data);
                            this.currentActivityPage = page;
                            this.currentActivitySort = { column: sortBy, order: sortOrder };
                        } else {
                            this.showError('Failed to load recent activity: ' + (response.data?.message || 'Unknown error'));
                        }
                        
                        this.isLoadingActivity = false;
                    },
                    error: (xhr, status, error) => {
                        this.showError('Network error loading recent activity');
                        this.isLoadingActivity = false;
                    }
                });
                
                return;
            } else {
                this.isLoadingActivity = false;
                this.showError('Analytics configuration not loaded and no WordPress AJAX available');
                return;
            }
        }
        
        // Main AJAX request for normal operation
        const filters = this.getFilters();
        
        // Check if filters are valid (getFilters returns null for invalid custom range)
        if (filters === null) {
            this.isLoadingActivity = false;
            return;
        }
        
        const activityData = {
            action: 'frumbik_recent_activity',
            nonce: frumbikAnalytics.nonce,
            page: page,
            per_page: parseInt(currentPerPage),
            sort_by: sortBy,
            sort_order: sortOrder,
            ...filters
        };
        
        
        jQuery.ajax({
            url: frumbikAnalytics.ajax_url,
            type: 'POST',
            data: activityData,
            success: (response) => {
                
                if (response.success) {
                    
                    this.renderPaginatedActivity(response.data);
                    this.currentActivityPage = page;
                    this.currentActivitySort = { column: sortBy, order: sortOrder };
                } else {
                    this.showError('Failed to load recent activity: ' + (response.data?.message || 'Unknown error'));
                }
                
                this.isLoadingActivity = false;
            },
            error: (xhr, status, error) => {
                this.showError('Network error loading recent activity');
                this.isLoadingActivity = false;
            }
        });
};

AnalyticsDashboard.prototype.renderPaginatedActivity = function(data) {
    
    const tableBody = document.querySelector('#recent-activity-table tbody');
    
    if (!tableBody) {
        return;
    }
    
    // Clear existing content
    tableBody.innerHTML = '';
    
    if (!data.items || data.items.length === 0) {
        tableBody.innerHTML = '<tr><td colspan="8" style="text-align: center; padding: 20px;">No recent activity found</td></tr>';
        this.updateActivityPagination(data.pagination || {});
        return;
    }
    
    
    // Render rows
    data.items.forEach((activity, index) => {
        
        const row = document.createElement('tr');
        
        // Format referrer
        let referrerHtml = '';
        if (activity.referrer_url && activity.referrer_url !== 'Direct') {
            referrerHtml = `<a href="${escapeUrl(activity.referrer_url)}" target="_blank" class="referrer-link" title="${escapeHtml(activity.referrer_url)}">${escapeHtml(activity.referrer_display)}</a>`;
        } else {
            referrerHtml = `<span class="referrer-direct">${escapeHtml(activity.referrer_display || 'Direct')}</span>`;
        }

        row.innerHTML = `
            <td class="date-cell">${escapeHtml(activity.formatted_date)}</td>
            <td class="link-title">
                <a href="${escapeUrl(activity.edit_url)}" target="_blank" title="Edit link">
                    ${escapeHtml(activity.link_title || 'Unknown')}
                </a>
            </td>
            <td class="referrer-cell">
                ${referrerHtml}
                ${activity.utm_info ? `<br><small style="color: #666;">${escapeHtml(activity.utm_info)}</small>` : ''}
                ${activity.debug_info ? `<br><small style="color: #999; font-style: italic;">${escapeHtml(activity.debug_info)}</small>` : ''}
            </td>
            <td class="ip-cell">${escapeHtml(activity.ip_address || 'Unknown')}</td>
            <td class="browser-cell">${escapeHtml(activity.browser_display || activity.browser || 'Unknown')}</td>
            <td class="os-device-cell">${escapeHtml(activity.os_display || activity.os || 'Unknown')}</td>
            <td class="os-device-cell">
                ${escapeHtml(activity.device_icon)} ${escapeHtml(activity.device_display || activity.device_type || 'Unknown')}
            </td>
            <td class="country-cell">${escapeHtml(activity.location_display || activity.country_display || activity.country || 'Unknown')}</td>
        `;
        
        tableBody.appendChild(row);
    });
    
    // Update pagination
    this.updateActivityPagination(data.pagination);
    
    // Update sort indicators
    this.updateSortIndicators(data.sort);
    
};

AnalyticsDashboard.prototype.updateActivityPagination = function(pagination) {
    
    // Update info text
    const infoElement = document.getElementById('activity-showing');
    if (infoElement && pagination.total_items) {
        infoElement.textContent = `Showing ${pagination.showing_from}-${pagination.showing_to} of ${pagination.total_items} entries`;
    }
    
    // Update page buttons
    const pagesContainer = document.getElementById('activity-pages');
    if (pagesContainer) {
        pagesContainer.innerHTML = '';
        
        if (pagination.total_pages > 1) {
            this.generatePageButtons(pagesContainer, pagination.current_page, pagination.total_pages);
        }
    }
    
    // Update prev/next buttons
    const prevBtn = document.getElementById('activity-prev');
    const nextBtn = document.getElementById('activity-next');
    
    if (prevBtn) {
        prevBtn.disabled = pagination.current_page <= 1;
    }
    
    if (nextBtn) {
        nextBtn.disabled = pagination.current_page >= pagination.total_pages;
    }
};

AnalyticsDashboard.prototype.generatePageButtons = function(container, currentPage, totalPages) {
    const maxVisible = 7;
    let startPage = Math.max(1, currentPage - 3);
    let endPage = Math.min(totalPages, startPage + maxVisible - 1);
    
    if (endPage - startPage < maxVisible - 1) {
        startPage = Math.max(1, endPage - maxVisible + 1);
    }
    
    // First page
    if (startPage > 1) {
        this.createPageButton(container, 1, currentPage);
        if (startPage > 2) {
            const ellipsis = document.createElement('span');
            ellipsis.className = 'pagination-ellipsis';
            ellipsis.textContent = '...';
            container.appendChild(ellipsis);
        }
    }
    
    // Page numbers
    for (let i = startPage; i <= endPage; i++) {
        this.createPageButton(container, i, currentPage);
    }
    
    // Last page
    if (endPage < totalPages) {
        if (endPage < totalPages - 1) {
            const ellipsis = document.createElement('span');
            ellipsis.className = 'pagination-ellipsis';
            ellipsis.textContent = '...';
            container.appendChild(ellipsis);
        }
        this.createPageButton(container, totalPages, currentPage);
    }
};

AnalyticsDashboard.prototype.createPageButton = function(container, pageNum, currentPage) {
    const button = document.createElement('button');
    button.className = `pagination-page ${pageNum === currentPage ? 'active' : ''}`;
    button.textContent = pageNum;
    button.addEventListener('click', () => {
        if (pageNum !== currentPage) {
            this.loadRecentActivity(pageNum, null, this.currentActivitySort?.column, this.currentActivitySort?.order);
        }
    });
    container.appendChild(button);
};

AnalyticsDashboard.prototype.updateSortIndicators = function(sortData) {
    // Remove all existing sort classes
    document.querySelectorAll('#recent-activity-table th.sortable').forEach(th => {
        th.classList.remove('sorted-asc', 'sorted-desc');
    });
    
    // Add current sort class
    if (sortData && sortData.column) {
        const sortHeader = document.querySelector(`#recent-activity-table th[data-sort="${sortData.column}"]`);
        if (sortHeader) {
            sortHeader.classList.add(sortData.order === 'ASC' ? 'sorted-asc' : 'sorted-desc');
        }
    }
};

AnalyticsDashboard.prototype.initActivityControls = function() {
    // Per page selector
    const perPageSelect = document.getElementById('activity-per-page');
    if (perPageSelect) {
        perPageSelect.addEventListener('change', () => {
            this.loadRecentActivity(1, perPageSelect.value, this.currentActivitySort?.column, this.currentActivitySort?.order);
        });
    }
    
    // Previous/Next buttons
    const prevBtn = document.getElementById('activity-prev');
    if (prevBtn) {
        prevBtn.addEventListener('click', () => {
            if (this.currentActivityPage > 1) {
                this.loadRecentActivity(this.currentActivityPage - 1, null, this.currentActivitySort?.column, this.currentActivitySort?.order);
            }
        });
    }
    
    const nextBtn = document.getElementById('activity-next');
    if (nextBtn) {
        nextBtn.addEventListener('click', () => {
            this.loadRecentActivity(this.currentActivityPage + 1, null, this.currentActivitySort?.column, this.currentActivitySort?.order);
        });
    }
    
    // Sort headers
    document.querySelectorAll('#recent-activity-table th.sortable').forEach(th => {
        th.addEventListener('click', () => {
            const column = th.dataset.sort;
            let order = 'DESC';
            
            // Toggle order if clicking same column
            if (this.currentActivitySort?.column === column) {
                order = this.currentActivitySort.order === 'DESC' ? 'ASC' : 'DESC';
            }
            
            this.loadRecentActivity(1, null, column, order);
        });
    });
    
};

