/**
 * Link Scanner Dashboard - Production Ready
 * Version: 2.1 - Optimized performance and clean logging
 * Handles the redesigned Link Scanner with separate tabs for Affiliate Links and Content Links
 */
(function($) {
    'use strict';

    // Performance configuration - adjust these settings for optimal scanning speed
    const PERFORMANCE_MODE = {
        CHART_UPDATES_DURING_SCAN: true, // Set to false to disable chart updates during scanning for max speed
        CHART_UPDATE_INTERVAL: 1000, // Milliseconds between chart updates during scanning
        ENABLE_SCAN_ANIMATIONS: false // Disable chart animations during scanning for better performance
    };

    // Configuration
    const Config = {
        ajax_url: window.ajaxurl || window.FrumbikLinkScanner?.ajax_url || '',
        nonce: window.FrumbikLinkScanner?.nonce || '',
        charts: {
            affiliate: null,
            content: null,
            affiliateRendered: false,
            contentRendered: false,
            centerText: {
                affiliate: 'READY TO SCAN',
                content: 'READY TO SCAN'
            },
            centerSubText: {
                affiliate: '',
                content: ''
            }
        },
        activeTab: 'affiliate-links',
        polling: {
            affiliate: null,
            content: null
        },
        data: {
            affiliate: {
                stats: null,
                results: null,
                pagination: { 
                    page: 1, 
                    total: 0, 
                    per_page: 25,
                    total_pages: 1
                },
                sorting: {
                    sort_by: 'link_title',
                    sort_order: 'asc'
                },
                filters: {
                    status: '',
                    search: ''
                }
            },
            content: {
                stats: null,
                results: null,
                pagination: { 
                    page: 1, 
                    total: 0, 
                    per_page: 25,
                    total_pages: 1
                },
                sorting: {
                    sort_by: 'url',
                    sort_order: 'asc'
                },
                filters: {
                    status: '',
                    search: '',
                    show_ignored: false
                }
            }
        }
    };

    // Initialize Dashboard
    function initDashboard() {
        // Avoid double initialization
        if (window.linkScannerInitialized) {
            return;
        }
        
        markAsInitialized();
        
        // Get active tab from URL or default
        const urlParams = new URLSearchParams(window.location.search);
        const tabFromUrl = urlParams.get('tab');
        
        if (tabFromUrl && (tabFromUrl === 'affiliate-links' || tabFromUrl === 'content-links')) {
            Config.activeTab = tabFromUrl;
        } else {
            Config.activeTab = 'affiliate-links'; // Default to affiliate-links
        }
        
        // Initialize tab switching
        initTabSwitching();
        
        // Show correct tab content (both tabs are now always rendered in HTML)
        // We work with the container divs that wrap the tab content
        const $allContainers = $('#affiliate-links-container, #content-links-container');
        const $activeContainer = $(`#${Config.activeTab}-container`);
        
        // Hide all containers first
        $allContainers.hide();
        
        // Show only the active container
        if ($activeContainer.length > 0) {
            $activeContainer.show();
        } else {
            // Fallback to showing affiliate links container
            $('#affiliate-links-container').show();
            Config.activeTab = 'affiliate-links';
        }
        
        // Update navigation to reflect active tab
        $('.nav-tab').removeClass('nav-tab-active');
        $(`.nav-tab[href*="tab=${Config.activeTab}"]`).addClass('nav-tab-active');
        
        // Initialize based on active tab
        if (Config.activeTab === 'affiliate-links') {
            initAffiliateLinksTab();
        } else if (Config.activeTab === 'content-links') {
            initContentLinksTab();
        }
        
        // Load initial data
        loadInitialData();
    }

    // Tab Switching Logic
    function initTabSwitching() {
        $('.nav-tab').on('click', function(e) {
            e.preventDefault();
            
            const newTab = $(this).attr('href').split('tab=')[1];
            if (newTab && newTab !== Config.activeTab) {
                switchTab(newTab);
            }
        });
    }

    function switchTab(tabName) {
        // Validate tab name
        if (tabName !== 'affiliate-links' && tabName !== 'content-links') {
            return;
        }
        
        // Update active tab
        Config.activeTab = tabName;
        
        // Update navigation
        $('.nav-tab').removeClass('nav-tab-active');
        $(`.nav-tab[href*="tab=${tabName}"]`).addClass('nav-tab-active');
        
        // Hide all tab containers
        $('#affiliate-links-container, #content-links-container').hide();
        
        // Show active tab container
        const $activeContainer = $(`#${tabName}-container`);

        if ($activeContainer.length === 0) {
            return;
        }
        
        $activeContainer.show();
        
        // Clear any existing polling
        if (Config.polling.affiliate) {
            clearInterval(Config.polling.affiliate);
            Config.polling.affiliate = null;
        }
        if (Config.polling.content) {
            clearInterval(Config.polling.content);
            Config.polling.content = null;
        }
        
        // Initialize tab if needed
        if (tabName === 'affiliate-links') {
            initAffiliateLinksTab();
        } else if (tabName === 'content-links') {
            initContentLinksTab();
        }
        
        // Update URL without reload
        const newUrl = new URL(window.location);
        newUrl.searchParams.set('tab', tabName);
        window.history.pushState({}, '', newUrl);
    }

    // Affiliate Links Tab Initialization
    function initAffiliateLinksTab() {
        // Initialize scanner controls
        initAffiliateScannerControls();

        // Initialize chart
        initAffiliateChart();

        // Initialize table
        initAffiliateTable();

        // Load data
        loadAffiliateStats();
        loadAffiliateResults();
    }

    function initAffiliateScannerControls() {
        // Only initialize if elements exist
        const $startBtn = $('#ah-start-affiliate-scan');
        if ($startBtn.length) {
            $startBtn.off('click').on('click', function() {
                startAffiliateScan();
            });
        }
        
        const $pauseBtn = $('#ah-pause-affiliate-scan');
        if ($pauseBtn.length) {
            $pauseBtn.off('click').on('click', function() {
                pauseAffiliateScan();
            });
        }
        
        const $resumeBtn = $('#ah-resume-affiliate-scan');
        if ($resumeBtn.length) {
            $resumeBtn.off('click').on('click', function() {
                resumeAffiliateScan();
            });
        }
        
        const $cancelBtn = $('#ah-cancel-affiliate-scan');
        if ($cancelBtn.length) {
            $cancelBtn.off('click').on('click', function() {
                cancelAffiliateScan();
            });
        }
        
        const $forceBtn = $('#ah-force-finish-affiliate');
        if ($forceBtn.length) {
            $forceBtn.off('click').on('click', function() {
                forceFinishAffiliateScan();
            });
        }
        
        const $exportBtn = $('#ah-export-affiliate-csv');
        if ($exportBtn.length) {
            $exportBtn.off('click').on('click', function() {
                exportAffiliateCSV();
            });
        }
    }

    function initAffiliateChart() {
        // Initialize center text values for affiliate
        Config.charts.centerText.affiliate = 'READY TO SCAN';
        Config.charts.centerSubText.affiliate = '';

        const chartElement = document.getElementById('ah-affiliate-scan-chart');
        if (!chartElement) {
            return;
        }

        // Check if ApexCharts is available
        if (typeof ApexCharts === 'undefined') {
            setTimeout(initAffiliateChart, 500);
            return;
        }

        // Destroy existing chart instance to prevent duplicates
        if (Config.charts.affiliate) {
            try {
                Config.charts.affiliate.destroy();
            } catch (e) {
                // Ignore destroy errors
            }
            Config.charts.affiliate = null;
            Config.charts.affiliateRendered = false;
        }
        
        // Initialize ApexCharts for affiliate links status with detailed categories (no aggregated broken)
        const options = {
            series: [100], // Start with single segment to ensure center labels show
            chart: {
                type: 'donut',
                height: 350, // Increased height for more labels
                animations: {
                    enabled: !window.FrumbikLinkScanner?.chart?.disable_animations
                }
            },
            labels: [
                'Loading...'
            ],
            colors: [
                '#0073aa'  // Blue for loading state
            ],
            plotOptions: {
                pie: {
                    donut: {
                        size: '70%',
                        labels: {
                            show: true,
                            name: {
                                show: true,
                                fontSize: '14px',
                                fontFamily: 'Arial, sans-serif',
                                fontWeight: 400,
                                fontStyle: 'normal',
                                color: '#666',
                                offsetY: 25, // Procent zostaje na miejscu
                                formatter: function (val) {
                                    return Config.charts.centerSubText.affiliate || '';
                                }
                            },
                            value: {
                                show: true,
                                fontSize: '20px', // Zwiększone z 18px
                                fontFamily: 'Arial, sans-serif',
                                fontWeight: 600,
                                fontStyle: 'normal',
                                color: '#333',
                                offsetY: -15, // Główny tekst wyżej (było 0)
                                formatter: function (val) {
                                    return Config.charts.centerText.affiliate || 'READY TO SCAN';
                                }
                            },
                            total: {
                                show: true,
                                showAlways: true,
                                label: '',
                                fontSize: '20px', // Zwiększone z 18px
                                fontFamily: 'Arial, sans-serif',
                                fontWeight: 600,
                                fontStyle: 'normal',
                                color: '#333',
                                formatter: function (w) {
                                    const mainText = Config.charts.centerText.affiliate || 'READY TO SCAN';
                                    const subText = Config.charts.centerSubText.affiliate || '';
                                    // Return main text, sub text will be shown in name
                                    return mainText;
                                }
                            }
                        }
                    }
                }
            },
            legend: {
                position: 'bottom',
                fontSize: '12px',
                itemMargin: {
                    horizontal: 8,
                    vertical: 2
                }
            },
            dataLabels: {
                enabled: true,
                formatter: function(val, opts) {
                    const value = opts.w.config.series[opts.seriesIndex];
                    return value > 0 ? value : '';
                }
            },
            tooltip: {
                y: {
                    formatter: function(val) {
                        return val + ' links';
                    }
                }
            },
            noData: {
                text: 'No data available',
                align: 'center',
                verticalAlign: 'middle',
                offsetX: 0,
                offsetY: 0,
                style: {
                    color: '#666',
                    fontSize: '14px'
                }
            }
        };
        
        try {
            Config.charts.affiliate = new ApexCharts(chartElement, options);
            Config.charts.affiliateRendered = false;

            // Render chart and set ready flag when complete
            const doRender = () => {
                Config.charts.affiliate.render().then(() => {
                    Config.charts.affiliateRendered = true;
                    updateChartCenterText('READY TO SCAN', '', 'affiliate');
                    // Process any queued stats update
                    if (Config.charts._pendingAffiliateStats) {
                        const pending = Config.charts._pendingAffiliateStats;
                        Config.charts._pendingAffiliateStats = null;
                        updateAffiliateStats(pending);
                    }
                }).catch(() => {
                    Config.charts.affiliateRendered = true;
                });
            };

            // Ensure container is visible before rendering
            setTimeout(() => {
                if (chartElement.offsetWidth > 0) {
                    doRender();
                } else {
                    setTimeout(doRender, 100);
                }
            }, 200);

        } catch (error) {
            chartElement.innerHTML = '<div class="chart-error">Chart initialization failed</div>';
        }
    }

    function initContentChart() {
        // Initialize center text values for content
        Config.charts.centerText.content = 'READY TO SCAN';
        Config.charts.centerSubText.content = '';

        const chartElement = document.getElementById('ah-content-scan-chart');
        if (!chartElement) {
            return;
        }

        // Check if ApexCharts is available
        if (typeof ApexCharts === 'undefined') {
            setTimeout(initContentChart, 500);
            return;
        }

        // Destroy existing chart instance to prevent duplicates
        if (Config.charts.content) {
            try {
                Config.charts.content.destroy();
            } catch (e) {
                // Ignore destroy errors
            }
            Config.charts.content = null;
            Config.charts.contentRendered = false;
        }
        
        // Initialize ApexCharts for content links status - EXACT same config as affiliate
        const options = {
            series: [100], // Start with single segment to ensure center labels show
            chart: {
                type: 'donut',
                height: 350, // Increased height for more labels
                animations: {
                    enabled: !window.FrumbikLinkScanner?.chart?.disable_animations
                }
            },
            labels: [
                'Loading...'
            ],
            colors: [
                '#0073aa'  // Blue for loading state
            ],
            plotOptions: {
                pie: {
                    donut: {
                        size: '70%',
                        labels: {
                            show: true,
                            name: {
                                show: true,
                                fontSize: '14px',
                                fontFamily: 'Arial, sans-serif',
                                fontWeight: 400,
                                fontStyle: 'normal',
                                color: '#666',
                                offsetY: 25, // Procent zostaje na miejscu
                                formatter: function (val) {
                                    return Config.charts.centerSubText.content || '';
                                }
                            },
                            value: {
                                show: true,
                                fontSize: '20px', // Zwiększone z 18px
                                fontFamily: 'Arial, sans-serif',
                                fontWeight: 600,
                                fontStyle: 'normal',
                                color: '#333',
                                offsetY: -15, // Główny tekst wyżej (było 0)
                                formatter: function (val) {
                                    return Config.charts.centerText.content || 'READY TO SCAN';
                                }
                            },
                            total: {
                                show: true,
                                showAlways: true,
                                label: '',
                                fontSize: '20px', // Zwiększone z 18px
                                fontFamily: 'Arial, sans-serif',
                                fontWeight: 600,
                                fontStyle: 'normal',
                                color: '#333',
                                formatter: function (w) {
                                    const mainText = Config.charts.centerText.content || 'READY TO SCAN';
                                    const subText = Config.charts.centerSubText.content || '';
                                    // Return main text, sub text will be shown in name
                                    return mainText;
                                }
                            }
                        }
                    }
                }
            },
            legend: {
                position: 'bottom',
                fontSize: '12px',
                itemMargin: {
                    horizontal: 8,
                    vertical: 2
                }
            },
            dataLabels: {
                enabled: true,
                formatter: function(val, opts) {
                    const value = opts.w.config.series[opts.seriesIndex];
                    return value > 0 ? value : '';
                }
            },
            tooltip: {
                y: {
                    formatter: function(val) {
                        return val + ' links';
                    }
                }
            },
            noData: {
                text: 'No data available',
                align: 'center',
                verticalAlign: 'middle',
                offsetX: 0,
                offsetY: 0,
                style: {
                    color: '#666',
                    fontSize: '14px'
                }
            }
        };
        
        try {
            Config.charts.content = new ApexCharts(chartElement, options);
            Config.charts.contentRendered = false;

            // Render chart and set ready flag when complete
            const doRender = () => {
                Config.charts.content.render().then(() => {
                    Config.charts.contentRendered = true;
                    updateChartCenterText('READY TO SCAN', '', 'content');
                    // Process any queued stats update
                    if (Config.charts._pendingContentStats) {
                        const pending = Config.charts._pendingContentStats;
                        Config.charts._pendingContentStats = null;
                        updateContentStats(pending);
                    }
                }).catch(() => {
                    Config.charts.contentRendered = true;
                });
            };

            // Ensure container is visible before rendering
            setTimeout(() => {
                if (chartElement.offsetWidth > 0) {
                    doRender();
                } else {
                    setTimeout(doRender, 100);
                }
            }, 200);

        } catch (error) {
            chartElement.innerHTML = '<div class="chart-error">Chart initialization failed</div>';
        }
    }

    function initAffiliateTable() {
        // Initialize table filters with dynamic search
        $('#affiliate-apply-filters').off('click').on('click', function() {
            applyAffiliateFilters();
        });
        
        $('#affiliate-clear-filters').off('click').on('click', function() {
            clearAffiliateFilters();
        });
        
        // Dynamic filtering - trigger on input change and dropdown change
        $('#affiliate-status-filter').off('change').on('change', function() {
            applyAffiliateFilters();
        });
        
        // Show ignored checkbox
        $('#affiliate-show-ignored').off('change').on('change', function() {
            applyAffiliateFilters();
        });
        
        // Dynamic search with debouncing
        let searchTimeout;
        $('#affiliate-search-filter').off('input').on('input', function() {
            clearTimeout(searchTimeout);
            const searchValue = $(this).val();

            // Debounce search to avoid too many requests
            searchTimeout = setTimeout(() => {
                applyAffiliateFilters();
            }, 300); // Wait 300ms after user stops typing
        });
        
        // Initialize sorting on column headers
        $('#affiliate-links-table th.sortable').off('click').on('click', function() {
            const $this = $(this);
            const sortBy = $this.data('sort');
            
            if (Config.data.affiliate.sorting.sort_by === sortBy) {
                // Toggle sort order
                Config.data.affiliate.sorting.sort_order = Config.data.affiliate.sorting.sort_order === 'asc' ? 'desc' : 'asc';
            } else {
                // New column
                Config.data.affiliate.sorting.sort_by = sortBy;
                Config.data.affiliate.sorting.sort_order = 'asc';
            }
            
            // Update UI
            updateAffiliateSortingUI();
            
            // Reset to first page and reload
            Config.data.affiliate.pagination.page = 1;
            loadAffiliateResults();
        });
        
        // Initialize pagination controls
        $('#affiliate-prev').off('click').on('click', function() {
            if (Config.data.affiliate.pagination.page > 1) {
                Config.data.affiliate.pagination.page--;
                loadAffiliateResults();
            }
        });
        
        $('#affiliate-next').off('click').on('click', function() {
            if (Config.data.affiliate.pagination.page < Config.data.affiliate.pagination.total_pages) {
                Config.data.affiliate.pagination.page++;
                loadAffiliateResults();
            }
        });
        
        // Initialize per-page selector
        $('#affiliate-per-page').off('change').on('change', function() {
            Config.data.affiliate.pagination.per_page = parseInt($(this).val());
            Config.data.affiliate.pagination.page = 1; // Reset to first page
            loadAffiliateResults();
        });
        
        // Event delegation for action icons
        $('#affiliate-links-tbody').off('click', '.recheck-link').on('click', '.recheck-link', function(e) {
            e.preventDefault();
            const linkId = $(this).data('link-id');
            recheckAffiliateLink(linkId);
        });
        
        $('#affiliate-links-tbody').off('click', '.ignore-link').on('click', '.ignore-link', function(e) {
            e.preventDefault();
            const linkId = $(this).data('link-id');
            ignoreAffiliateLink(linkId);
        });

        // Bulk actions (2.4.0)
        $('#affiliate-select-all').off('change').on('change', function() {
            $('#affiliate-links-tbody .affiliate-row-cb').prop('checked', this.checked);
        });

        $('#affiliate-bulk-action').off('change').on('change', function() {
            $('#affiliate-bulk-url').toggle($(this).val() === 'replace_destination');
        });

        $('#affiliate-bulk-apply').off('click').on('click', function(e) {
            e.preventDefault();
            const action = $('#affiliate-bulk-action').val();
            const ids = $('#affiliate-links-tbody .affiliate-row-cb:checked').map(function() {
                return parseInt(this.value, 10);
            }).get().filter(Boolean);
            const $status = $('#affiliate-bulk-status');

            if (!action) {
                $status.text('Select a bulk action first.');
                return;
            }
            if (!ids.length) {
                $status.text('Select at least one link.');
                return;
            }
            if (action === 'disable_draft' && !window.confirm('Disable ' + ids.length + ' link(s)? They will stop redirecting until re-published.')) {
                return;
            }

            const data = {
                action: 'frumbik_linkscanner_bulk_action',
                nonce: FrumbikLinkScanner.nonce,
                bulk_action: action,
                items: ids
            };
            if (action === 'replace_destination') {
                data.new_url = $('#affiliate-bulk-url').val();
            }

            $status.text('Working…');
            $.post(FrumbikLinkScanner.ajax_url, data, function(resp) {
                if (resp && resp.success) {
                    $status.text('Done: ' + resp.data.processed + ' link(s) updated.');
                    $('#affiliate-select-all').prop('checked', false);
                    loadAffiliateResults();
                } else {
                    $status.text((resp && resp.data && resp.data.message) ? resp.data.message : 'Bulk action failed.');
                }
            }).fail(function() {
                $status.text('Bulk action failed.');
            });
        });

        // Initialize sorting UI
        updateAffiliateSortingUI();
    }
    
    function updateAffiliateSortingUI() {
        // Remove all sorting classes
        $('#affiliate-links-table th.sortable').removeClass('sorted-asc sorted-desc');
        
        // Add current sorting class
        const currentHeader = $(`#affiliate-links-table th.sortable[data-sort="${Config.data.affiliate.sorting.sort_by}"]`);
        currentHeader.addClass(`sorted-${Config.data.affiliate.sorting.sort_order}`);
    }

    function updateContentSortingUI() {
        // Remove all sorting classes
        $('#content-links-table th.sortable').removeClass('sorted-asc sorted-desc');
        
        // Add current sorting class
        const currentHeader = $(`#content-links-table th.sortable[data-sort="${Config.data.content.sorting.sort_by}"]`);
        currentHeader.addClass(`sorted-${Config.data.content.sorting.sort_order}`);
    }

    // Content Links Tab Initialization
    function initContentLinksTab() {
        // Initialize scanner controls
        initContentScannerControls();
        
        // Initialize chart
        initContentChart();
        
        // Initialize table
        initContentTable();
        
        // Load data
        loadContentStats();
        loadContentResults();
    }

    function initContentScannerControls() {
        // Only initialize if elements exist
        const $startBtn = $('#ah-start-content-scan');
        if ($startBtn.length) {
            $startBtn.off('click').on('click', function() {
                startContentScan();
            });
        }
        
        const $pauseBtn = $('#ah-pause-content-scan');
        if ($pauseBtn.length) {
            $pauseBtn.off('click').on('click', function() {
                pauseContentScan();
            });
        }
        
        const $resumeBtn = $('#ah-resume-content-scan');
        if ($resumeBtn.length) {
            $resumeBtn.off('click').on('click', function() {
                resumeContentScan();
            });
        }
        
        const $cancelBtn = $('#ah-cancel-content-scan');
        if ($cancelBtn.length) {
            $cancelBtn.off('click').on('click', function() {
                cancelContentScan();
            });
        }
        
        const $forceBtn = $('#ah-force-finish-content');
        if ($forceBtn.length) {
            $forceBtn.off('click').on('click', function() {
                forceFinishContentScan();
            });
        }
        
        const $processPendingBtn = $('#ah-process-pending-content');
        if ($processPendingBtn.length) {
            $processPendingBtn.off('click').on('click', function() {
                processPendingContent();
            });
        }
    }

    function initContentTable() {
        // Initialize status filter with immediate filtering
        $('#content-status-filter').off('change').on('change', function() {
            applyContentFilters();
        });
        
        // Initialize search with debouncing
        let searchTimeout;
        $('#content-search-filter').off('input').on('input', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(() => {
                applyContentFilters();
            }, 300); // Wait 300ms after user stops typing
        });
        
        // Initialize show ignored checkbox with immediate filtering
        $('#content-show-ignored').off('change').on('change', function() {
            applyContentFilters();
        });
        
        // Initialize sorting on column headers
        $('#content-links-table th.sortable').off('click').on('click', function() {
            const $this = $(this);
            const sortBy = $this.data('sort');
            
            if (Config.data.content.sorting.sort_by === sortBy) {
                // Toggle sort order
                Config.data.content.sorting.sort_order = Config.data.content.sorting.sort_order === 'asc' ? 'desc' : 'asc';
            } else {
                // New column
                Config.data.content.sorting.sort_by = sortBy;
                Config.data.content.sorting.sort_order = 'asc';
            }
            
            // Update UI
            updateContentSortingUI();
            
            // Reset to first page and reload
            Config.data.content.pagination.page = 1;
            loadContentResults();
        });
        
        // Initialize pagination controls
        $('#content-prev').off('click').on('click', function() {
            if (Config.data.content.pagination.page > 1) {
                Config.data.content.pagination.page--;
                loadContentResults();
            }
        });
        
        $('#content-next').off('click').on('click', function() {
            if (Config.data.content.pagination.page < Config.data.content.pagination.total_pages) {
                Config.data.content.pagination.page++;
                loadContentResults();
            }
        });
        
        // Initialize per-page selector
        $('#content-per-page').off('change').on('change', function() {
            Config.data.content.pagination.per_page = parseInt($(this).val());
            Config.data.content.pagination.page = 1; // Reset to first page
            loadContentResults();
        });
        
        // Initialize table filters
        $('#content-apply-filters').off('click').on('click', function() {
            applyContentFilters();
        });
        
        $('#content-clear-filters').off('click').on('click', function() {
            clearContentFilters();
        });
        
        $('#content-export-csv').off('click').on('click', function() {
            exportContentCSV();
        });
        
        // Event delegation for action icons
        $('#content-links-tbody').off('click', '.recheck-link').on('click', '.recheck-link', function(e) {
            e.preventDefault();
            const linkId = $(this).data('link-id');
            recheckContentLink(linkId);
        });
        
        $('#content-links-tbody').off('click', '.ignore-link').on('click', '.ignore-link', function(e) {
            e.preventDefault();
            const linkId = $(this).data('link-id');
            ignoreContentLink(linkId);
        });
        
        // Refresh button
        $('#ah-refresh-content-results').off('click').on('click', function() {
            loadContentResults();
        });
        
        // Initialize sorting UI
        updateContentSortingUI();
    }

    // Data Loading Functions
    function loadInitialData() {
        if (Config.activeTab === 'affiliate-links') {
            loadAffiliateStats();
            loadAffiliateResults();
        } else if (Config.activeTab === 'content-links') {
            loadContentStats();
            loadContentResults();
        }
    }

    function loadAffiliateStats() {
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'frumbik_get_affiliate_scan_stats',
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    updateAffiliateStats(response.data);
                }
            },
            error: function(xhr, status, error) {
                // Show "No data" state on chart when AJAX fails
                if (Config.charts.affiliate && Config.charts.affiliateRendered) {
                    updateChartCenterText('NO DATA', 'Connection error', 'affiliate');
                }
                $('#affiliate-scan-status').text('Error loading data');
            }
        });
    }

    function loadContentStats() {
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'frumbik_get_content_scan_stats',
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    updateContentStats(response.data);
                }
            },
            error: function(xhr, status, error) {
                // Show "No data" state on chart when AJAX fails
                if (Config.charts.content && Config.charts.contentRendered) {
                    updateChartCenterText('NO DATA', 'Connection error', 'content');
                }
                $('#content-scan-status').text('Error loading data');
            }
        });
    }

    function loadAffiliateResults() {
        const filters = getAffiliateFilters();

        const requestData = {
            action: 'frumbik_get_affiliate_scan_results',
            nonce: Config.nonce,
            page: Config.data.affiliate.pagination.page,
            per_page: Config.data.affiliate.pagination.per_page,
            sort_by: Config.data.affiliate.sorting.sort_by,
            sort_order: Config.data.affiliate.sorting.sort_order,
            ...filters
        };

        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: requestData,
            success: function(response) {
                if (response.success) {
                    updateAffiliateResults(response.data);
                    updateAffiliatePagination(response.data);
                }
            },
            error: function(xhr, status, error) {
            }
        });
    }

    function loadContentResults() {
        
        const filters = getContentFilters();
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'frumbik_get_content_scan_results',
                nonce: Config.nonce,
                page: Config.data.content.pagination.page,
                per_page: Config.data.content.pagination.per_page,
                sort_by: Config.data.content.sorting.sort_by,
                sort_order: Config.data.content.sorting.sort_order,
                latest_only: true, // Only get latest scan results for each URL
                ...filters
            },
            success: function(response) {
                if (response.success) {
                    updateContentResults(response.data);
                    updateContentPagination(response.data);
                }
            },
            error: function(xhr, status, error) {
            }
        });
    }

    // Update UI Functions
    function updateAffiliateStats(stats) {
        
        // Update main summary cards (standard format)
        $('#affiliate-total-links').text(stats.total || 0);
        $('#affiliate-active-links').text(stats.active || 0);
        $('#affiliate-broken-links').text(stats.broken || 0);
        $('#affiliate-forbidden-links').text(stats.forbidden || 0);
        $('#affiliate-ignored-links').text(stats.ignored || 0);
        $('#affiliate-last-scan').text(stats.last_scan || 'Never');
        
        // Standard change indicators
        $('#affiliate-links-change').text(formatChangeIndicator(stats.total_change));
        $('#affiliate-active-change').text(formatChangeIndicator(stats.active_change));
        $('#affiliate-broken-change').text(formatChangeIndicator(stats.broken_change));
        $('#affiliate-forbidden-change').text(formatChangeIndicator(stats.forbidden_change));
        $('#affiliate-scan-status').text(stats.scan_status || 'Idle');
        
        // Add new status cards for detailed view (add them to a new section)
        updateDetailedStatusCards(stats);
        
        // Update chart with detailed statuses only (NO aggregated "Broken")
        // Guard: if chart exists but hasn't finished rendering, queue this update
        if (Config.charts.affiliate && !Config.charts.affiliateRendered) {
            Config.charts._pendingAffiliateStats = stats;
            return;
        }
        if (Config.charts.affiliate) {
            // Update center text - show "READY TO SCAN" when no active scan
            const total = stats.total || 0;
            const scanStatus = (stats.scan_status || 'Idle').toLowerCase();

            let centerText, centerSubText;
            if (scanStatus === 'idle' || scanStatus === 'finished' || scanStatus === 'completed') {
                centerText = 'READY TO SCAN';
                centerSubText = total + ' links';
            } else {
                // If there's an active scan, keep current progress
                centerText = Config.charts.centerText.affiliate || 'READY TO SCAN';
                centerSubText = Config.charts.centerSubText.affiliate || '';
            }
            
            updateChartCenterText(centerText, centerSubText, 'affiliate');
            
            // Filter out statuses with 0 values for cleaner chart (but always show ignored)
            const allStatuses = [
                { key: 'active', value: stats.active || 0, label: 'Active', color: '#46b450' },
                { key: 'forbidden', value: stats.forbidden || 0, label: 'Forbidden', color: '#ffb900' },
                { key: 'ignored', value: stats.ignored || 0, label: 'Ignored', color: '#666' },
                { key: 'pending', value: stats.pending || 0, label: 'Pending', color: '#0073aa' },
                { key: 'not_found', value: stats.not_found || 0, label: 'Not Found', color: '#dc3232' },
                { key: 'server_error', value: stats.server_error || 0, label: 'Server Error', color: '#dc3232' },
                { key: 'network_error', value: stats.network_error || 0, label: 'Network Error', color: '#dc3232' },
                { key: 'domain_not_found', value: stats.domain_not_found || 0, label: 'Domain Not Found', color: '#dc3232' },
                { key: 'timeout', value: stats.timeout || 0, label: 'Timeout', color: '#ffb900' },
                { key: 'ssl_error', value: stats.ssl_error || 0, label: 'SSL Error', color: '#dc3232' },
                { key: 'failed', value: stats.failed || 0, label: 'Failed', color: '#dc3232' },
                { key: 'skipped', value: stats.skipped || 0, label: 'Skipped', color: '#72777c' }
            ];
            
            // Include only statuses with values > 0 (no forced ignored)
            const activeStatuses = allStatuses.filter(status => status.value > 0);

            if (activeStatuses.length === 0) {
                Config.charts.affiliate.updateOptions({
                    series: [1],
                    labels: ['No Data'],
                    colors: ['#ddd']
                }, false, true);
                return;
            }

            const chartData = activeStatuses.map(status => status.value);
            const chartLabels = activeStatuses.map(status => status.label);
            const chartColors = activeStatuses.map(status => status.color);

            Config.charts.affiliate.updateOptions({
                series: chartData,
                labels: chartLabels,
                colors: chartColors
            }, false, true);
        }
    }

    // Function to create/update detailed status cards
    function updateDetailedStatusCards(stats) {
        // Create detailed status section if it doesn't exist
        let detailedSection = $('#affiliate-detailed-status');
        if (detailedSection.length === 0) {
            // Insert detailed status section after main summary cards
            const detailedHtml = `
                <div id="affiliate-detailed-status" class="analytics-detailed-status" style="margin: 20px 0;">
                    <h3>Detailed Status Breakdown</h3>
                    <div class="detailed-status-grid"></div>
                </div>
            `;
            $('.analytics-summary-grid').after(detailedHtml);
            detailedSection = $('#affiliate-detailed-status');
        }
        
        // Define all status types with their display info (removed 'broken' since it's aggregated)
        const statusTypes = [
            { key: 'active', label: 'Active', color: '#46b450', icon: 'yes' },
            { key: 'forbidden', label: 'Forbidden', color: '#ffb900', icon: 'warning' },
            { key: 'pending', label: 'Pending', color: '#0073aa', icon: 'clock' },
            { key: 'not_found', label: 'Not Found', color: '#dc3232', icon: 'dismiss' },
            { key: 'server_error', label: 'Server Error', color: '#dc3232', icon: 'warning' },
            { key: 'network_error', label: 'Network Error', color: '#dc3232', icon: 'cloud' },
            { key: 'domain_not_found', label: 'Domain Not Found', color: '#dc3232', icon: 'admin-site' },
            { key: 'timeout', label: 'Timeout', color: '#ffb900', icon: 'clock' },
            { key: 'ssl_error', label: 'SSL Error', color: '#dc3232', icon: 'lock' },
            { key: 'failed', label: 'Failed', color: '#dc3232', icon: 'no' },
            { key: 'skipped', label: 'Skipped', color: '#72777c', icon: 'minus' }
        ];
        
        // Generate status cards HTML
        let cardsHtml = '';
        statusTypes.forEach(statusType => {
            const count = stats[statusType.key] || 0;
            if (count > 0) { // Only show cards with actual counts
                cardsHtml += `
                    <div class="detailed-status-card">
                        <div class="status-icon">
                            <span class="dashicons dashicons-${statusType.icon}" style="color: ${statusType.color};"></span>
                        </div>
                        <div class="status-info">
                            <div class="status-label">${statusType.label}</div>
                            <div class="status-count" style="color: ${statusType.color};">${count}</div>
                        </div>
                    </div>
                `;
            }
        });
        
        // Update the grid content
        detailedSection.find('.detailed-status-grid').html(cardsHtml);
    }

    function updateContentStats(stats) {
        // Check if elements exist
        const $totalLinks = $('#content-total-links');
        
        // Update main summary cards - FIRST LINE: Unique URLs
        $('#content-total-links').text(stats.total || 0);
        $('#content-active-links').text(stats.active || 0);
        $('#content-broken-links').text(stats.broken || 0);
        $('#content-forbidden-links').text(stats.forbidden || 0);
        $('#content-ignored-links').text(stats.ignored || 0);
        $('#content-last-scan').text(stats.last_scan || 'Never');
        
        // Update summary units - SECOND LINE: Total occurrences (like Last Scan format)
        // Target only Content Links tab metaboxes
        $('#content-links-tab .summary-card').eq(0).find('.summary-unit').text((stats.total_occurrences || 0) + ' occurrences');
        $('#content-links-tab .summary-card').eq(1).find('.summary-unit').text((stats.active_occurrences || 0) + ' occurrences');
        $('#content-links-tab .summary-card').eq(2).find('.summary-unit').text((stats.broken_occurrences || 0) + ' occurrences');
        $('#content-links-tab .summary-card').eq(3).find('.summary-unit').text((stats.forbidden_occurrences || 0) + ' occurrences');
        $('#content-links-tab .summary-card').eq(4).find('.summary-unit').text((stats.ignored_occurrences || 0) + ' occurrences');
        
        // Keep only scan status for Last Scan metabox
        $('#content-scan-status').text(stats.scan_status || 'Idle');
        
        // Update chart with same logic as affiliate
        // Guard: if chart exists but hasn't finished rendering, queue this update
        if (Config.charts.content && !Config.charts.contentRendered) {
            Config.charts._pendingContentStats = stats;
            return;
        }
        if (Config.charts.content) {
            // Update center text - show "READY TO SCAN" when no active scan
            const total = stats.total || 0;
            const scanStatus = (stats.scan_status || 'Idle').toLowerCase();

            let centerText, centerSubText;
            if (scanStatus === 'idle' || scanStatus === 'finished' || scanStatus === 'completed') {
                centerText = 'READY TO SCAN';
                centerSubText = total + ' links';
            } else {
                // If there's an active scan, keep current progress
                centerText = Config.charts.centerText.content || 'READY TO SCAN';
                centerSubText = Config.charts.centerSubText.content || '';
            }
            
            updateChartCenterText(centerText, centerSubText, 'content');
            
            // EXACT same status structure as affiliate chart
            const allStatuses = [
                { key: 'active', value: stats.active || 0, label: 'Active', color: '#46b450' },
                { key: 'forbidden', value: stats.forbidden || 0, label: 'Forbidden', color: '#ffb900' },
                { key: 'ignored', value: stats.ignored || 0, label: 'Ignored', color: '#666' },
                { key: 'pending', value: stats.pending || 0, label: 'Pending', color: '#0073aa' },
                { key: 'not_found', value: stats.not_found || 0, label: 'Not Found', color: '#dc3232' },
                { key: 'server_error', value: stats.server_error || 0, label: 'Server Error', color: '#dc3232' },
                { key: 'network_error', value: stats.network_error || 0, label: 'Network Error', color: '#dc3232' },
                { key: 'domain_not_found', value: stats.domain_not_found || 0, label: 'Domain Not Found', color: '#dc3232' },
                { key: 'timeout', value: stats.timeout || 0, label: 'Timeout', color: '#ffb900' },
                { key: 'ssl_error', value: stats.ssl_error || 0, label: 'SSL Error', color: '#dc3232' },
                { key: 'failed', value: stats.failed || 0, label: 'Failed', color: '#dc3232' },
                { key: 'skipped', value: stats.skipped || 0, label: 'Skipped', color: '#72777c' }
            ];
            
            // Include only statuses with values > 0 (no forced ignored)
            const activeStatuses = allStatuses.filter(status => status.value > 0);

            if (activeStatuses.length === 0) {
                // Empty series crashes ApexCharts donut — show placeholder
                Config.charts.content.updateOptions({
                    series: [1],
                    labels: ['No Data'],
                    colors: ['#ddd']
                }, false, true);
                return;
            }

            const chartData = activeStatuses.map(status => status.value);
            const chartLabels = activeStatuses.map(status => status.label);
            const chartColors = activeStatuses.map(status => status.color);

            Config.charts.content.updateOptions({
                series: chartData,
                labels: chartLabels,
                colors: chartColors
            }, false, true);
        }
    }

    function updateAffiliateResults(data) {
        const tbody = $('#affiliate-links-tbody');
        tbody.empty();
        
        if (data.results && data.results.length > 0) {
            data.results.forEach(function(link) {
                const row = createAffiliateRow(link);
                tbody.append(row);
            });
        } else {
            tbody.append('<tr><td colspan="7" class="analytics-loading-cell">No affiliate links found.</td></tr>');
        }
        
        // Update stored pagination data
        Config.data.affiliate.pagination.total = data.total || 0;
        Config.data.affiliate.pagination.page = data.page || 1;
        Config.data.affiliate.pagination.per_page = data.per_page || 25;
        Config.data.affiliate.pagination.total_pages = data.total_pages || 1;
        
        // Show pagination container
        $('#affiliate-pagination').show();
    }
    
    function updateAffiliatePagination(data) {
        const pagination = Config.data.affiliate.pagination;
        
        // Update results info
        const showingFrom = pagination.total > 0 ? ((pagination.page - 1) * pagination.per_page) + 1 : 0;
        const showingTo = Math.min(pagination.page * pagination.per_page, pagination.total);
        
        $('#affiliate-results-info').text(`Showing ${showingFrom}-${showingTo} of ${pagination.total} entries`);
        
        // Update pagination controls
        const $pagesContainer = $('#affiliate-pages');
        $pagesContainer.empty();
        
        if (pagination.total_pages > 1) {
            generateAffiliatePageButtons($pagesContainer, pagination.page, pagination.total_pages);
            // Show pagination container when there are multiple pages
            $('#affiliate-pagination').show();
        } else {
            // Hide pagination when there's only one page or no results
            $('#affiliate-pagination').hide();
        }
        
        // Update navigation buttons
        const $prevBtn = $('#affiliate-prev');
        const $nextBtn = $('#affiliate-next');
        
        $prevBtn.prop('disabled', pagination.page <= 1);
        $nextBtn.prop('disabled', pagination.page >= pagination.total_pages);
    }
    
    function generateAffiliatePageButtons(container, currentPage, totalPages) {
        const maxVisiblePages = 5;
        const startPage = Math.max(1, currentPage - Math.floor(maxVisiblePages / 2));
        const endPage = Math.min(totalPages, startPage + maxVisiblePages - 1);
        
        // First page and ellipsis
        if (startPage > 1) {
            container.append(createAffiliatePageButton(1, currentPage));
            if (startPage > 2) {
                container.append('<span class="pagination-ellipsis">...</span>');
            }
        }
        
        // Visible pages
        for (let i = startPage; i <= endPage; i++) {
            container.append(createAffiliatePageButton(i, currentPage));
        }
        
        // Last page and ellipsis
        if (endPage < totalPages) {
            if (endPage < totalPages - 1) {
                container.append('<span class="pagination-ellipsis">...</span>');
            }
            container.append(createAffiliatePageButton(totalPages, currentPage));
        }
    }
    
    function createAffiliatePageButton(pageNum, currentPage) {
        const $button = $(`<button class="pagination-page ${pageNum === currentPage ? 'active' : ''}" data-page="${pageNum}">${pageNum}</button>`);
        
        $button.on('click', function() {
            if (pageNum !== currentPage) {
                Config.data.affiliate.pagination.page = pageNum;
                loadAffiliateResults();
            }
        });
        
        return $button;
    }

    function updateContentResults(data) {
        const tbody = $('#content-links-tbody');
        tbody.empty();
        
        if (data.results && data.results.length > 0) {
            data.results.forEach(function(link) {
                const row = createContentRow(link);
                tbody.append(row);
            });
        } else {
            tbody.append('<tr><td colspan="6" class="analytics-loading-cell">No content links found.</td></tr>');
        }
        
        // Update stored pagination data
        Config.data.content.pagination.total = data.total || 0;
        Config.data.content.pagination.page = data.page || 1;
        Config.data.content.pagination.per_page = data.per_page || 25;
        Config.data.content.pagination.total_pages = data.total_pages || Math.ceil((data.total || 0) / (data.per_page || 25));
        
        // Show pagination container
        $('#content-pagination').show();
    }

    function createAffiliateRow(link) {
        const statusBadge = getStatusBadge(link.status || 'pending');
        const responseBadge = getResponseCodeBadge(link.response_code || 0);
        
        return $(`
            <tr data-link-id="${link.ID || link.id}">
                <td>
                    <input type="checkbox" class="affiliate-row-cb" value="${parseInt(link.ID || link.id, 10) || 0}" />
                </td>
                <td>
                    <a href="${escapeUrl(link.edit_url || '#')}" target="_blank" style="color: #0073aa; text-decoration: none;">
                        ${escapeHtml(link.title || 'Untitled')}
                    </a>
                </td>
                <td>
                    <a href="${escapeUrl(link.destination_url || '#')}" target="_blank" 
                       title="${escapeHtml(link.destination_url || '')}"
                       style="color: #0073aa; text-decoration: none; font-size: 12px;">
                        ${truncateUrl(link.destination_url || '', 50)}
                    </a>
                </td>
                <td>${statusBadge}</td>
                <td>${responseBadge}</td>
                <td style="font-size: 12px; color: #666;">${escapeHtml(link.last_checked || 'Never')}</td>
                <td>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <a href="${escapeUrl(link.edit_url || '#')}" target="_blank" 
                           title="Edit affiliate link"
                           style="color: #0073aa; text-decoration: none; display: inline-flex; align-items: center;">
                            <span class="dashicons dashicons-edit" style="font-size: 16px;"></span>
                        </a>
                        <a href="#" class="recheck-link" data-link-id="${link.ID || link.id}" 
                           title="Recheck this link"
                           style="color: #46b450; text-decoration: none; display: inline-flex; align-items: center;">
                            <span class="dashicons dashicons-update" style="font-size: 16px;"></span>
                        </a>
                        <a href="#" class="ignore-link" data-link-id="${link.ID || link.id}" 
                           title="${link.ignored && link.ignored == '1' ? 'Link is ignored' : 'Ignore this link'}"
                           style="color: ${link.ignored && link.ignored == '1' ? '#dc3232' : '#0073aa'}; text-decoration: none; display: inline-flex; align-items: center;">
                            <span class="dashicons ${link.ignored && link.ignored == '1' ? 'dashicons-dismiss' : 'dashicons-hidden'}" style="font-size: 16px;"></span>
                        </a>
                    </div>
                </td>
            </tr>
        `);
    }
    
    function getStatusBadge(status) {
        const statusConfig = {
            'active': { text: 'ACTIVE', color: '#46b450', bgColor: '#dff0d8' },
            'broken': { text: 'BROKEN', color: '#dc3232', bgColor: '#f2dede' },
            'not_found': { text: 'NOT_FOUND', color: '#dc3232', bgColor: '#f2dede' },
            'domain_not_found': { text: 'DOMAIN_NOT_FOUND', color: '#dc3232', bgColor: '#f2dede' },
            'server_error': { text: 'SERVER_ERROR', color: '#dc3232', bgColor: '#f2dede' },
            'network_error': { text: 'NETWORK_ERROR', color: '#dc3232', bgColor: '#f2dede' },
            'timeout': { text: 'TIMEOUT', color: '#ffb900', bgColor: '#fcf8e3' },
            'ssl_error': { text: 'SSL_ERROR', color: '#dc3232', bgColor: '#f2dede' },
            'forbidden': { text: 'FORBIDDEN', color: '#ffb900', bgColor: '#fcf8e3' },
            'pending': { text: 'PENDING', color: '#0073aa', bgColor: '#e6f3ff' },
            'failed': { text: 'FAILED', color: '#dc3232', bgColor: '#f2dede' },
            'skipped': { text: 'SKIPPED', color: '#72777c', bgColor: '#f0f0f1' }
        };
        
        const config = statusConfig[status] || statusConfig['pending'];
        
        return `<span style="
            display: inline-block;
            padding: 3px 8px;
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            color: ${config.color};
            background-color: ${config.bgColor};
            border-radius: 3px;
            border: 1px solid ${config.color};
        ">${config.text}</span>`;
    }
    
    function getResponseCodeBadge(code) {
        if (!code || code === 0 || code === '0') {
            return '<span style="color: #666; font-size: 12px;">-</span>';
        }
        
        // Handle custom response codes
        if (code === 'DNS_ERROR') {
            return `<span style="
                display: inline-block;
                padding: 2px 6px;
                font-size: 11px;
                font-weight: 600;
                color: #dc3232;
                background-color: #dc323215;
                border-radius: 3px;
            ">DNS_ERROR</span>`;
        }
        
        let color = '#666';
        if (code >= 200 && code < 300) color = '#46b450';
        else if (code >= 300 && code < 400) color = '#ffb900';
        else if (code >= 400) color = '#dc3232';
        
        return `<span style="
            display: inline-block;
            padding: 2px 6px;
            font-size: 11px;
            font-weight: 600;
            color: ${color};
            background-color: ${color}15;
            border-radius: 3px;
        ">${code}</span>`;
    }
    
    // Local functions for link actions
    function recheckAffiliateLink(linkId) {
        // Show loading state for the specific link
        const $icon = $(`.recheck-link[data-link-id="${linkId}"] .dashicons`);
        const $row = $(`tr[data-link-id="${linkId}"]`);
        
        $icon.addClass('dashicons-update-spin');
        $row.addClass('checking-status');
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'frumbik_retry_link',
                nonce: Config.nonce,
                link_id: linkId
            },
            success: function(response) {
                $icon.removeClass('dashicons-update-spin');
                $row.removeClass('checking-status');
                
                if (response.success) {
                    const data = response.data;

                    // Check if we got new link data (immediate check) or just queue confirmation
                    if (data.status && data.status_code !== undefined) {
                        // Update the row with new data using column positions
                        const $columns = $row.find('td');

                        // Column 0 (index 0): Affiliate Link Title
                        if (data.title && data.edit_url && $columns.length > 0) {
                            $columns.eq(0).html(`
                                <a href="${escapeUrl(data.edit_url)}" target="_blank" style="color: #0073aa; text-decoration: none;">
                                    ${escapeHtml(data.title)}
                                </a>
                            `);
                        }
                        
                        // Column 1 (index 1): Destination URL (use final_url if available, otherwise destination_url)
                        const urlToShow = data.final_url || data.destination_url || data.url;
                        if (urlToShow && $columns.length > 1) {
                            const truncatedUrl = truncateUrl(urlToShow, 50);
                            $columns.eq(1).html(`
                                <a href="${escapeUrl(urlToShow)}" target="_blank" 
                                   title="${escapeHtml(urlToShow)}"
                                   style="color: #0073aa; text-decoration: none; font-size: 12px;">
                                    ${truncatedUrl}
                                </a>
                            `);
                        }
                        
                        // Column 2 (index 2): Status 
                        const statusBadge = getStatusBadge(data.status);
                        if ($columns.length > 2) {
                            $columns.eq(2).html(statusBadge);
                        }
                        
                        // Column 3 (index 3): Response Code
                        const responseBadge = getResponseCodeBadge(data.status_code);
                        if ($columns.length > 3) {
                            $columns.eq(3).html(responseBadge);
                        }
                        
                        // Column 4 (index 4): Last Checked
                        if ($columns.length > 4 && data.last_checked) {
                            const date = new Date(data.last_checked);
                            const formattedDate = date.toLocaleString();
                            $columns.eq(4).html(`<span style="font-size: 12px; color: #666;">${formattedDate}</span>`);
                        }
                        
                        // Show success feedback
                        showNotification('Link rechecked successfully', 'success');
                        
                    } else {
                        // Fallback to old behavior (just queued)
                        showNotification('Link queued for rechecking', 'info');
                        
                        // Reload the results after a short delay
                        setTimeout(() => {
                            loadAffiliateResults();
                        }, 2000);
                    }
                } else {
                    showNotification('Failed to recheck link: ' + (response.data.message || 'Unknown error'), 'error');
                }
            },
            error: function(xhr, status, error) {
                $icon.removeClass('dashicons-update-spin');
                $row.removeClass('checking-status');
                showNotification('Error: Failed to recheck link', 'error');
            }
        });
    }

    function ignoreAffiliateLink(linkId) {
        // Check current ignored state from the button
        const $ignoreButton = $(`.ignore-link[data-link-id="${linkId}"]`);
        const currentlyIgnored = $ignoreButton.find('.dashicons').hasClass('dashicons-dismiss');
        const newIgnoreState = !currentlyIgnored;
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'frumbik_ignore_link',
                nonce: Config.nonce,
                link_id: linkId,
                ignore: newIgnoreState
            },
            success: function(response) {
                if (response.success) {
                    if (newIgnoreState) {
                        showNotification('Link has been ignored and will be excluded from future scans.', 'success');
                        // Update the icon to red (ignored state)
                        $ignoreButton.css('color', '#dc3232');
                        $ignoreButton.attr('title', 'Link is ignored');
                        $ignoreButton.find('.dashicons').removeClass('dashicons-hidden').addClass('dashicons-dismiss');
                    } else {
                        showNotification('Link has been unignored and will be included in future scans.', 'success');
                        // Update the icon to blue (normal state)
                        $ignoreButton.css('color', '#0073aa');
                        $ignoreButton.attr('title', 'Ignore this link');
                        $ignoreButton.find('.dashicons').removeClass('dashicons-dismiss').addClass('dashicons-hidden');
                    }
                    
                    // Reload the results to reflect the change
                    loadAffiliateResults();
                } else {
                    showNotification('Failed to toggle ignore state: ' + (response.data.message || 'Unknown error'), 'error');
                }
            },
            error: function(xhr, status, error) {
                showNotification('Error: Failed to toggle ignore state.', 'error');
            }
        });
    }

    function createContentRow(link) {
        
        // Use the same badge system as affiliate links
        const statusBadge = getStatusBadge(link.status || 'pending');
        const responseBadge = getResponseCodeBadge(link.status_code || link.response_code || 0);
        
        // Build "Found in Post" column with list of posts
        let foundInPostsHtml = '';
        if (link.posts && Array.isArray(link.posts) && link.posts.length > 0) {
            const postLinks = link.posts.map(post => {
                const postIcon = getPostTypeIcon(post.post_type);
                return `
                    <div style="margin: 2px 0;">
                        ${postIcon}
                        <a href="${escapeUrl(post.post_edit_url || '#')}" target="_blank" 
                           style="color: #0073aa; text-decoration: none; margin-left: 4px;">
                            ${escapeHtml(post.post_title || 'Untitled')}
                        </a>
                        <small style="color: #666; margin-left: 6px;">(${escapeHtml(post.post_type || 'post')})</small>
                    </div>
                `;
            }).join('');
            
            foundInPostsHtml = `<div style="font-size: 12px;">${postLinks}</div>`;
        } else {
            // Show debug info if available
            let debugHtml = '<em style="color: #999;">No posts found</em>';
            if (link.debug_info && Array.isArray(link.debug_info) && link.debug_info.length > 0) {
                const debugItems = link.debug_info.map(info => `<small style="color: #dc3545;">${escapeHtml(info)}</small>`).join('<br>');
                debugHtml = `
                    <div style="font-size: 11px;">
                        <em style="color: #999;">No published posts found</em><br>
                        ${debugItems}
                    </div>
                `;
            }
            foundInPostsHtml = debugHtml;
        }
        
        return $(`
            <tr data-link-id="${link.id}">
                <td>
                    <a href="${escapeUrl(link.url || '#')}" target="_blank" 
                       title="${escapeHtml(link.url || '')}"
                       style="color: #0073aa; text-decoration: none; font-size: 12px;">
                        ${truncateUrl(link.url || '', 50)}
                    </a>
                </td>
                <td style="max-width: 250px;">
                    ${foundInPostsHtml}
                </td>
                <td>${statusBadge}</td>
                <td>${responseBadge}</td>
                <td style="font-size: 12px; color: #666;">${escapeHtml(link.last_checked || link.last_check || 'Never')}</td>
                <td>
                    <div style="display: flex; gap: 8px; align-items: center;">
                        <a href="#" class="recheck-link" data-link-id="${link.id}" 
                           title="Recheck this link"
                           style="color: #46b450; text-decoration: none; display: inline-flex; align-items: center;">
                            <span class="dashicons dashicons-update" style="font-size: 16px;"></span>
                        </a>
                        <a href="#" class="ignore-link" data-link-id="${link.id}" 
                           title="${link.ignored ? 'Link is ignored' : 'Ignore this link'}"
                           style="color: ${link.ignored ? '#dc3232' : '#0073aa'}; text-decoration: none; display: inline-flex; align-items: center;">
                            <span class="dashicons ${link.ignored ? 'dashicons-dismiss' : 'dashicons-hidden'}" style="font-size: 16px;"></span>
                        </a>
                    </div>
                </td>
            </tr>
        `);
    }

    // Helper function to get post type icon
    function getPostTypeIcon(postType) {
        const icons = {
            'post': '📝',
            'page': '📄', 
            'product': '🛍️',
            'attachment': '📎',
            'custom': '📋'
        };
        return icons[postType] || icons['custom'];
    }

    // Utility Functions
    function truncateUrl(url, maxLength) {
        if (!url || url.length <= maxLength) return url;
        return url.substring(0, maxLength - 3) + '...';
    }

    function escapeHtml(text) {
        if (!text) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    // Function for escaping URLs - doesn't encode ampersands like escapeHtml does
    function escapeUrl(url) {
        if (!url) return '';
        // Just escape quotes and other dangerous characters, but keep ampersands as-is
        return url.replace(/"/g, '&quot;').replace(/'/g, '&#x27;').replace(/</g, '&lt;').replace(/>/g, '&gt;');
    }

    // Content Link Action Functions
    function recheckContentLink(linkId) {
        const $row = $(`tr[data-link-id="${linkId}"]`);
        const $icon = $(`.recheck-link[data-link-id="${linkId}"] .dashicons`);
        
        $icon.addClass('dashicons-update-spin');
        $row.addClass('checking-status');
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'frumbik_recheck_content_link',
                nonce: Config.nonce,
                link_id: linkId
            },
            success: function(response) {
                $icon.removeClass('dashicons-update-spin');
                $row.removeClass('checking-status');
                
                if (response.success) {
                    showNotification('Content link has been rechecked successfully.', 'success');
                    // Reload the table to show updated status
                    loadContentResults();
                } else {
                    showNotification('Failed to recheck link: ' + (response.data.message || 'Unknown error'), 'error');
                }
            },
            error: function() {
                $icon.removeClass('dashicons-update-spin');
                $row.removeClass('checking-status');
                showNotification('Error: Failed to recheck link', 'error');
            }
        });
    }

    function ignoreContentLink(linkId) {
        const $ignoreButton = $(`.ignore-link[data-link-id="${linkId}"]`);
        const currentlyIgnored = $ignoreButton.find('.dashicons').hasClass('dashicons-dismiss');
        const newIgnoreState = !currentlyIgnored;
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'frumbik_ignore_content_link',
                nonce: Config.nonce,
                link_id: linkId,
                ignore: newIgnoreState
            },
            success: function(response) {
                if (response.success) {
                    if (newIgnoreState) {
                        showNotification('Content link has been ignored.', 'success');
                        $ignoreButton.css('color', '#dc3232');
                        $ignoreButton.attr('title', 'Link is ignored');
                        $ignoreButton.find('.dashicons').removeClass('dashicons-hidden').addClass('dashicons-dismiss');
                    } else {
                        showNotification('Content link has been unignored.', 'success');
                        $ignoreButton.css('color', '#0073aa');
                        $ignoreButton.attr('title', 'Ignore this link');
                        $ignoreButton.find('.dashicons').removeClass('dashicons-dismiss').addClass('dashicons-hidden');
                    }
                    
                    // Reload the results to reflect the change
                    loadContentResults();
                } else {
                    showNotification('Failed to toggle ignore state: ' + (response.data.message || 'Unknown error'), 'error');
                }
            },
            error: function() {
                showNotification('Error: Failed to toggle ignore state.', 'error');
            }
        });
    }

    function exportContentCSV() {
        const filters = getContentFilters();
        
        // Create a form and submit it to trigger download
        const form = $('<form>', {
            action: Config.ajax_url,
            method: 'POST',
            style: 'display: none;'
        });
        
        form.append($('<input>', { name: 'action', value: 'frumbik_export_content_csv' }));
        form.append($('<input>', { name: 'nonce', value: Config.nonce }));
        form.append($('<input>', { name: 'status', value: filters.status }));
        form.append($('<input>', { name: 'search', value: filters.search }));
        form.append($('<input>', { name: 'show_ignored', value: filters.show_ignored }));
        
        $('body').append(form);
        form.submit();
        form.remove();
        
        showNotification('CSV export started. Download should begin shortly.', 'success');
    }

    function getAffiliateFilters() {
        return {
            status: $('#affiliate-status-filter').val() || '',
            search: $('#affiliate-search-filter').val() || '',
            show_ignored: $('#affiliate-show-ignored').is(':checked')
        };
    }

    function getContentFilters() {
        return {
            status: $('#content-status-filter').val() || '',
            search: $('#content-search-filter').val() || '',
            show_ignored: $('#content-show-ignored').is(':checked')
        };
    }

    function applyAffiliateFilters() {
        Config.data.affiliate.pagination.page = 1;
        loadAffiliateResults();
    }

    function clearAffiliateFilters() {
        $('#affiliate-status-filter').val('');
        $('#affiliate-search-filter').val('');
        $('#affiliate-show-ignored').prop('checked', false);
        applyAffiliateFilters();
    }

    function applyContentFilters() {
        Config.data.content.pagination.page = 1;
        loadContentResults();
    }

    function clearContentFilters() {
        $('#content-status-filter').val('');
        $('#content-search-filter').val('');
        $('#content-show-ignored').prop('checked', false);
        applyContentFilters();
    }

    function updateContentPagination(data) {
        const pagination = Config.data.content.pagination;
        
        // Update results info
        const showingFrom = pagination.total > 0 ? ((pagination.page - 1) * pagination.per_page) + 1 : 0;
        const showingTo = Math.min(pagination.page * pagination.per_page, pagination.total);
        
        $('#content-results-info').text(`Showing ${showingFrom}-${showingTo} of ${pagination.total} entries`);
        
        // Update pagination controls
        const $pagesContainer = $('#content-pages');
        $pagesContainer.empty();
        
        if (pagination.total_pages > 1) {
            generateContentPageButtons($pagesContainer, pagination.page, pagination.total_pages);
            // Show pagination container when there are multiple pages
            $('#content-pagination').show();
        } else {
            // Hide pagination when there's only one page or no results
            $('#content-pagination').hide();
        }
        
        // Update navigation buttons
        const $prevBtn = $('#content-prev');
        const $nextBtn = $('#content-next');
        
        $prevBtn.prop('disabled', pagination.page <= 1);
        $nextBtn.prop('disabled', pagination.page >= pagination.total_pages);
    }
    
    function generateContentPageButtons(container, currentPage, totalPages) {
        const maxVisiblePages = 5;
        const startPage = Math.max(1, currentPage - Math.floor(maxVisiblePages / 2));
        const endPage = Math.min(totalPages, startPage + maxVisiblePages - 1);
        
        // First page and ellipsis
        if (startPage > 1) {
            container.append(createContentPageButton(1, currentPage));
            if (startPage > 2) {
                container.append('<span class="pagination-ellipsis">...</span>');
            }
        }
        
        // Visible page numbers
        for (let i = startPage; i <= endPage; i++) {
            container.append(createContentPageButton(i, currentPage));
        }
        
        // Last page and ellipsis
        if (endPage < totalPages) {
            if (endPage < totalPages - 1) {
                container.append('<span class="pagination-ellipsis">...</span>');
            }
            container.append(createContentPageButton(totalPages, currentPage));
        }
    }
    
    function createContentPageButton(pageNum, currentPage) {
        const $button = $(`<button class="pagination-page ${pageNum === currentPage ? 'active' : ''}" data-page="${pageNum}">${pageNum}</button>`);
        
        $button.on('click', function() {
            if (pageNum !== currentPage) {
                Config.data.content.pagination.page = pageNum;
                loadContentResults();
            }
        });
        
        return $button;
    }

    // Scan Control Functions - Real implementations with AJAX calls
    var isAffiliateScanRunning = false;
    var isContentScanRunning = false;
    var currentAffiliateScanId = null;
    var currentContentScanId = null;

    function startAffiliateScan() {
        // Prevent multiple simultaneous scans
        if (isAffiliateScanRunning) {
            return;
        }

        // Get scan configuration
        var endpoints = window.FrumbikLinkScanner?.endpoints || {};
        var startEndpoint = endpoints.start || 'frumbik_start_scan';

        if (!startEndpoint) {
            return;
        }

        // Get scan options
        const includeIgnored = $('#ah-include-ignored-affiliate').is(':checked');
        const forceRescan = $('#ah-full-rescan-affiliate').is(':checked');

        // Set running flag
        isAffiliateScanRunning = true;

        // Initialize chart center text for scanning
        updateChartCenterText('0 / 0', '0%', 'affiliate');

        // Show loading state
        $('#ah-start-affiliate-scan').prop('disabled', true).text('Starting...');
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: startEndpoint,
                scan_type: 'affiliate',
                include_ignored: includeIgnored ? 1 : 0,
                force_rescan: forceRescan ? 1 : 0,
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    // Update UI to show scan is running
                    $('#ah-start-affiliate-scan').text('Scan Running...').removeClass('button-primary').addClass('button-secondary');
                    $('#ah-pause-affiliate-scan, #ah-cancel-affiliate-scan').prop('disabled', false).show();
                    
                    // Start polling for scan status
                    if (response.data && response.data.scan_id) {
                        currentAffiliateScanId = response.data.scan_id; // Store scan ID
                        startScanStatusPolling(response.data.scan_id, 'affiliate');
                    }
                    // Note: isAffiliateScanRunning stays true until scan completes or is cancelled
                } else {
                    $('#ah-start-affiliate-scan').prop('disabled', false).text('Start Affiliate Scan');
                    isAffiliateScanRunning = false; // Reset flag on failure
                }
            },
            error: function() {
                $('#ah-start-affiliate-scan').prop('disabled', false).text('Start Affiliate Scan');
                isAffiliateScanRunning = false; // Reset flag on error
            }
        });
    }

    function pauseAffiliateScan() {
        if (!currentAffiliateScanId) {
            return;
        }
        
        var endpoints = window.FrumbikLinkScanner?.endpoints || {};
        var pauseEndpoint = endpoints.pause || 'frumbik_pause_scan';
        
        // Update UI immediately
        $('#ah-pause-affiliate-scan').prop('disabled', true).text('Pausing...');
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: pauseEndpoint,
                scan_id: currentAffiliateScanId,
                scan_type: 'affiliate',
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    // BUGFIX: Stop polling when paused to prevent status conflicts
                    stopScanStatusPolling();
                    
                    $('#ah-pause-affiliate-scan').hide();
                    $('#ah-resume-affiliate-scan').prop('disabled', false).show();
                    $('#ah-start-affiliate-scan').text('Scan Paused').prop('disabled', true);
                } else {
                    $('#ah-pause-affiliate-scan').prop('disabled', false).text('Pause');
                }
            },
            error: function() {
                $('#ah-pause-affiliate-scan').prop('disabled', false).text('Pause');
            }
        });
    }

    function resumeAffiliateScan() {
        if (!currentAffiliateScanId) {
            return;
        }

        if (!Config.nonce) {
            alert('Error: No security token available. Please refresh the page.');
            return;
        }

        var endpoints = window.FrumbikLinkScanner?.endpoints || {};
        var resumeEndpoint = endpoints.resume || 'frumbik_resume_scan';
        
        // Update UI immediately
        $('#ah-resume-affiliate-scan').prop('disabled', true).text('Resuming...');
        
        var requestData = {
            action: resumeEndpoint,
            scan_id: currentAffiliateScanId,
            scan_type: 'affiliate',
            nonce: Config.nonce
        };
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: requestData,
            success: function(response) {
                if (response.success) {
                    $('#ah-resume-affiliate-scan').hide();
                    $('#ah-pause-affiliate-scan').prop('disabled', false).show();
                    $('#ah-start-affiliate-scan').text('Scan Running...').prop('disabled', true);

                    // BUGFIX: Always restart polling after resume, unless scan is already finished
                    if (!response.data || response.data.status !== 'finished') {
                        startScanStatusPolling(currentAffiliateScanId, 'affiliate');
                    } else {
                        resetScanButtons('affiliate');
                    }
                } else {
                    $('#ah-resume-affiliate-scan').prop('disabled', false).text('Resume');
                }
            },
            error: function(xhr) {
                
                $('#ah-resume-affiliate-scan').prop('disabled', false).text('Resume');
                
                // Show user-friendly error message
                var errorMsg = 'Resume failed';
                if (xhr.status === 403) {
                    errorMsg = 'Permission denied - try refreshing the page';
                } else if (xhr.status === 400) {
                    errorMsg = 'Invalid request - scan may have completed';
                } else if (xhr.status === 404) {
                    errorMsg = 'Scan not found';
                }
                
                alert('Resume Error: ' + errorMsg);
            }
        });
    }

    function cancelAffiliateScan() {
        if (!currentAffiliateScanId) {
            return;
        }
        
        var endpoints = window.FrumbikLinkScanner?.endpoints || {};
        var cancelEndpoint = endpoints.cancel || 'frumbik_cancel_scan';
        
        // Update UI immediately
        $('#ah-cancel-affiliate-scan').prop('disabled', true).text('Cancelling...');
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: cancelEndpoint,
                scan_id: currentAffiliateScanId,
                scan_type: 'affiliate',
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    // Stop polling immediately
                    stopScanStatusPolling();
                    
                    // Reset all buttons to initial state
                    resetScanButtons('affiliate');
                    
                    // Refresh the data to show final state
                    loadAffiliateResults();
                    loadAffiliateStats();
                } else {
                    $('#ah-cancel-affiliate-scan').prop('disabled', false).text('Cancel');
                }
            },
            error: function() {
                $('#ah-cancel-affiliate-scan').prop('disabled', false).text('Cancel');
            }
        });
    }

    function forceFinishAffiliateScan() {
        if (!currentAffiliateScanId) {
            return;
        }

        if (!confirm('Force finish the current scan? Remaining pending links will stay unchecked.')) {
            return;
        }

        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: 'frumbik_force_finish_scan',
                scan_id: currentAffiliateScanId,
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    stopScanStatusPolling();
                    resetScanButtons('affiliate');
                    loadAffiliateResults();
                    loadAffiliateStats();
                }
            },
            error: function() {
            }
        });
    }

    function startContentScan() {
        // Prevent multiple simultaneous scans
        if (isContentScanRunning) {
            return;
        }

        // Get scan configuration
        var endpoints = window.FrumbikLinkScanner?.endpoints || {};
        var startEndpoint = endpoints.start || 'frumbik_start_scan';

        if (!startEndpoint) {
            return;
        }

        // Get selected post types from checkboxes. The 'custom' value expands
        // to every public post type other than post/page (list localized by
        // the server in FrumbikLinkScanner.post_types).
        var selectedPostTypes = [];
        $('input[name="post_types[]"]:checked').each(function() {
            var value = $(this).val();
            if (value === 'custom') {
                var known = (window.FrumbikLinkScanner && window.FrumbikLinkScanner.post_types) || [];
                known.forEach(function(pt) {
                    if (pt.name && pt.name !== 'post' && pt.name !== 'page' && pt.name !== 'attachment') {
                        selectedPostTypes.push(pt.name);
                    }
                });
            } else {
                selectedPostTypes.push(value);
            }
        });

        // Set running flag
        isContentScanRunning = true;

        // Initialize chart center text for content scanning
        updateChartCenterText('0 / 0', '0%', 'content');

        // Show loading state
        $('#ah-start-content-scan').prop('disabled', true).text('Starting...');
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: startEndpoint,
                scan_type: 'content',
                post_types: selectedPostTypes,
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    // Update UI to show scan is running
                    $('#ah-start-content-scan').text('Scan Running...').removeClass('button-primary').addClass('button-secondary');
                    $('#ah-pause-content-scan, #ah-cancel-content-scan').prop('disabled', false).show();
                    
                    // Start polling for scan status
                    if (response.data && response.data.scan_id) {
                        currentContentScanId = response.data.scan_id;
                        startScanStatusPolling(response.data.scan_id, 'content');
                    }
                    // Note: isContentScanRunning stays true until scan completes or is cancelled
                } else {
                    $('#ah-start-content-scan').prop('disabled', false).text('Start Content Scan');
                    isContentScanRunning = false; // Reset flag on failure
                }
            },
            error: function() {
                $('#ah-start-content-scan').prop('disabled', false).text('Start Content Scan');
                isContentScanRunning = false; // Reset flag on error
            }
        });
    }

    function pauseContentScan() {
        if (!currentContentScanId) {
            return; // Server requires scan_id — without it the request 400s.
        }

        var endpoints = window.FrumbikLinkScanner?.endpoints || {};
        var pauseEndpoint = endpoints.pause || 'frumbik_pause_scan';

        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: pauseEndpoint,
                scan_id: currentContentScanId,
                scan_type: 'content',
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    $('#ah-start-content-scan').text('Resume Content Scan').prop('disabled', false);
                    $('#ah-pause-content-scan').prop('disabled', true);
                }
            },
            error: function() {
            }
        });
    }

    function resumeContentScan() {
        if (!currentContentScanId) {
            return; // Server requires scan_id.
        }

        var endpoints = window.FrumbikLinkScanner?.endpoints || {};
        var resumeEndpoint = endpoints.resume || 'frumbik_resume_scan';

        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: resumeEndpoint,
                scan_id: currentContentScanId,
                scan_type: 'content',
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    $('#ah-start-content-scan').text('Scan Running...').prop('disabled', true);
                    $('#ah-pause-content-scan').prop('disabled', false);
                }
            },
            error: function() {
            }
        });
    }

    function cancelContentScan() {
        if (!currentContentScanId) {
            return; // Server requires scan_id.
        }

        var endpoints = window.FrumbikLinkScanner?.endpoints || {};
        var cancelEndpoint = endpoints.cancel || 'frumbik_cancel_scan';

        if (confirm('Are you sure you want to cancel the current scan?')) {
            $.ajax({
                url: Config.ajax_url,
                type: 'POST',
                data: {
                    action: cancelEndpoint,
                    scan_id: currentContentScanId,
                    scan_type: 'content',
                    nonce: Config.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $('#ah-start-content-scan').text('Start Content Scan').removeClass('button-secondary').addClass('button-primary').prop('disabled', false);
                        $('#ah-pause-content-scan, #ah-cancel-content-scan').prop('disabled', true).hide();
                        stopScanStatusPolling();
                        isContentScanRunning = false;
                    }
                },
                error: function() {
                }
            });
        }
    }

    function forceFinishContentScan() {
        if (!currentContentScanId) {
            return;
        }

        if (!confirm('Force finish the current scan? Remaining pending links will stay unchecked.')) {
            return;
        }

        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: 'frumbik_force_finish_scan',
                scan_id: currentContentScanId,
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success) {
                    stopScanStatusPolling();
                    resetScanButtons('content');
                    loadContentResults();
                    loadContentStats();
                    isContentScanRunning = false;
                }
            },
            error: function() {
            }
        });
    }

    function processPendingContent() {
        if (!currentContentScanId) {
            return;
        }

        const $btn = $('#ah-process-pending-content');
        $btn.prop('disabled', true).text('Processing...');
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: 'frumbik_process_pending',
                scan_id: currentContentScanId,
                nonce: Config.nonce
            },
            success: function(response) {
                $btn.prop('disabled', false).text('Process PENDING');

                if (response.success) {
                    // Refresh the results table
                    if (typeof loadContentResults === 'function') {
                        loadContentResults();
                    }
                }
            },
            error: function() {
                $btn.prop('disabled', false).text('Process PENDING');
            }
        });
    }

    function exportAffiliateCSV() {
        // Get current filter values
        const statusFilter = $('#affiliate-status-filter').val() || '';
        const searchFilter = $('#affiliate-search-filter').val() || '';
        const showIgnored = $('#affiliate-show-ignored').is(':checked');
        
        // Create form for POST request
        const form = $('<form>', {
            method: 'POST',
            action: Config.ajax_url,
            style: 'display: none;'
        });
        
        // Add required fields
        form.append($('<input>', {
            name: 'action',
            value: 'frumbik_export_affiliate_csv'
        }));
        
        form.append($('<input>', {
            name: 'nonce',
            value: Config.nonce
        }));
        
        form.append($('<input>', {
            name: 'status_filter',
            value: statusFilter
        }));
        
        form.append($('<input>', {
            name: 'search',
            value: searchFilter
        }));
        
        form.append($('<input>', {
            name: 'show_ignored',
            value: showIgnored ? 'true' : 'false'
        }));
        
        // Submit form to trigger download
        $('body').append(form);
        form.submit();
        form.remove();
        
    }

    // Scan Status Polling Functions
    var scanStatusInterval = null;
    var currentScanId = null;
    var currentScanType = null;

    function startScanStatusPolling(scanId, scanType) {
        // BUGFIX: Prevent race conditions by stopping any existing polling first
        stopScanStatusPolling();
        
        currentScanId = scanId;
        currentScanType = scanType;
        
        // Poll every 2 seconds
        scanStatusInterval = setInterval(function() {
            checkScanStatus(scanId, scanType);
        }, 2000);
        
        // Check immediately
        checkScanStatus(scanId, scanType);
    }

    function stopScanStatusPolling() {
        if (scanStatusInterval) {
            clearInterval(scanStatusInterval);
            scanStatusInterval = null;
        }
        
        currentScanId = null;
        currentScanType = null;
    }

    function checkScanStatus(scanId, scanType) {
        var endpoints = window.FrumbikLinkScanner?.endpoints || {};
        var statusEndpoint = endpoints.status || 'frumbik_get_scan_status';
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            data: {
                action: statusEndpoint,
                scan_id: scanId,
                nonce: Config.nonce
            },
            success: function(response) {
                if (response.success && response.data) {
                    updateScanProgress(response.data, scanType);
                    
                    // If scan is complete, stop polling
                    // Backend uses 'finished' status, not 'completed'
                    if (response.data.status === 'finished' || response.data.status === 'completed' || response.data.status === 'cancelled' || response.data.status === 'failed') {
                        stopScanStatusPolling();
                        resetScanButtons(scanType);
                        
                        // Final refresh of data and stats after completion
                        if (scanType === 'affiliate') {
                            loadAffiliateResults();
                            loadAffiliateStats();
                        } else {
                            loadContentResults();
                            loadContentStats();
                        }
                    }
                }
            },
            error: function() {
            }
        });
    }

    // Performance optimization: throttle chart updates
    let lastChartUpdateTime = 0;

    function updateScanProgress(scanData, scanType) {
        var processed = parseInt(scanData.processed) || 0;
        var total = parseInt(scanData.total_urls) || 0;
        var percentage = total > 0 ? Math.round((processed / total) * 100) : 0;
        
        // Progress text is now shown in chart center only
        
        // Update center text in chart (conditionally and throttled for performance)
        if (PERFORMANCE_MODE.CHART_UPDATES_DURING_SCAN && 
            Config.charts && 
            Config.charts[scanType]) {
            
            const currentTime = Date.now();
            if (currentTime - lastChartUpdateTime >= PERFORMANCE_MODE.CHART_UPDATE_INTERVAL) {
                // Format: "5 / 26" in main text, "19%" in subtext
                const mainText = processed + ' / ' + total;
                const subText = percentage + '%';
                
                updateChartCenterText(mainText, subText, scanType);
                lastChartUpdateTime = currentTime;
                
                // Ensure text stays visible even between updates
                setTimeout(() => ensureCenterTextVisible(scanType), 500);
            } else {
                // Even if we don't update, ensure text stays visible
                ensureCenterTextVisible(scanType);
            }
        }
        
        // Update progress bar if it exists
        var $progressBar = $('#scan-progress-bar-' + scanType);
        if ($progressBar.length) {
            $progressBar.css('width', percentage + '%');
        }
        
        // BUGFIX: Removed duplicate completion detection - let checkScanStatus handle this
        // The backup completion detection was causing race conditions
        
        // Refresh data tables and stats (including charts)
        if (scanType === 'affiliate') {
            loadAffiliateResults();
            loadAffiliateStats(); // Update chart and statistics during scanning
        } else {
            loadContentResults();
            loadContentStats(); // Update chart and statistics during scanning
        }
    }

    // Helper function to format change indicators instead of "No data"
    function formatChangeIndicator(change) {
        if (change === null || change === undefined || change === '') {
            return ''; // Empty string for "no change data"
        }
        
        const numChange = parseInt(change);
        if (isNaN(numChange) || numChange === 0) {
            return '';
        }
        
        if (numChange > 0) {
            return `+${numChange}`;
        } else {
            return `${numChange}`;
        }
    }

    function resetScanButtons(scanType) {
        if (scanType === 'affiliate') {
            $('#ah-start-affiliate-scan').text('Start Affiliate Scan').removeClass('button-secondary').addClass('button-primary').prop('disabled', false);
            $('#ah-pause-affiliate-scan, #ah-cancel-affiliate-scan, #ah-resume-affiliate-scan').prop('disabled', true).hide();
            isAffiliateScanRunning = false; // Reset running flag
            currentAffiliateScanId = null; // Reset scan ID
            
            // Reset chart center text to "READY TO SCAN"
            updateChartCenterText('READY TO SCAN', '', 'affiliate');
        } else {
            $('#ah-start-content-scan').text('Start Content Scan').removeClass('button-secondary').addClass('button-primary').prop('disabled', false);
            $('#ah-pause-content-scan, #ah-cancel-content-scan, #ah-resume-content-scan').prop('disabled', true).hide();
            isContentScanRunning = false; // Reset running flag
            currentContentScanId = null; // Reset scan ID
            
            // Reset chart center text to "READY TO SCAN"
            updateChartCenterText('READY TO SCAN', '', 'content');
        }
    }

    // Global functions for inline onclick handlers
    window.recheckLink = function(linkId) {
        // TODO: Implement recheck logic
    };

    window.ignoreLink = function(linkId) {
        // TODO: Implement ignore logic
    };

    window.recheckContentLink = function(linkId) {
        // Update UI to show loading state
        const $icon = $(`.link-action-button[onclick*="recheckContentLink(${linkId})"]`);
        const originalText = $icon.text();
        $icon.text('Checking...').prop('disabled', true);
        
        $.ajax({
            url: Config.ajax_url,
            type: 'POST',
            dataType: 'json',
            data: {
                action: 'frumbik_recheck_content_link',
                nonce: Config.nonce,
                link_id: linkId
            },
            success: function(response) {
                if (response.success) {
                    showNotification('Content link rechecked successfully', 'success');
                    // Reload content results to show updated status
                    loadContentResults();
                } else {
                    showNotification('Failed to recheck content link: ' + (response.data.message || 'Unknown error'), 'error');
                }
            },
            error: function() {
                showNotification('Error: Failed to recheck content link.', 'error');
            },
            complete: function() {
                // Restore button state
                $icon.text(originalText).prop('disabled', false);
            }
        });
    };

    // Legacy ignoreContentLink removed — handled by delegated click handler on .ignore-link

    // Initialize when DOM is ready
    $(document).ready(function() {
        // Check if we're on the Link Scanner page
        if ($('.analytics-nav-wrapper').length > 0) {
            function checkAndInitialize() {
                if (typeof ApexCharts !== 'undefined') {
                    initDashboard();
                } else {
                    setTimeout(checkAndInitialize, 200);
                }
            }

            checkAndInitialize();
        }
    });

    // Backup initialization on window load (in case DOM ready was too early)
    $(window).on('load', function() {
        if (!window.linkScannerInitialized && $('.analytics-nav-wrapper').length > 0) {
            initDashboard();
        }
    });

    // Dedicated function to update chart center text - with persistent display
    function updateChartCenterText(mainText, subText, scannerType = 'affiliate') {
        // Store values first
        Config.charts.centerText[scannerType] = mainText;
        Config.charts.centerSubText[scannerType] = subText || '';
        
        const chart = Config.charts[scannerType];
        if (!chart) {
            return;
        }
        
        // Use updateOptions with immediate effect and force redraw
        try {
            chart.updateOptions({
                plotOptions: {
                    pie: {
                        donut: {
                            labels: {
                                show: true,
                                name: {
                                    show: true,
                                    fontSize: '14px',
                                    fontFamily: 'Arial, sans-serif',
                                    fontWeight: 400,
                                    fontStyle: 'normal',
                                    color: '#666',
                                    offsetY: 25,
                                    formatter: function (val) {
                                        return Config.charts.centerSubText[scannerType] || '';
                                    }
                                },
                                value: {
                                    show: true,
                                    fontSize: '20px',
                                    fontFamily: 'Arial, sans-serif',
                                    fontWeight: 600,
                                    fontStyle: 'normal',
                                    color: '#333',
                                    offsetY: -15,
                                    formatter: function (val) {
                                        return Config.charts.centerText[scannerType] || 'READY TO SCAN';
                                    }
                                },
                                total: {
                                    show: true,
                                    showAlways: true,
                                    label: '',
                                    fontSize: '20px',
                                    fontFamily: 'Arial, sans-serif',
                                    fontWeight: 600,
                                    fontStyle: 'normal',
                                    color: '#333',
                                    formatter: function (w) {
                                        return Config.charts.centerText[scannerType] || 'READY TO SCAN';
                                    }
                                }
                            }
                        }
                    }
                }
            }, true, true); // Redraw and animate for stable display
            
            // Additional persistence: Set up a periodic refresh to prevent text disappearing
            clearTimeout(window.chartTextPersistence);
            window.chartTextPersistence = setTimeout(() => {
                ensureCenterTextVisible(scannerType);
            }, 200);
            
        } catch (error) {
            // Fallback: Force a complete chart re-render with new data
            setTimeout(() => {
                if (chart && chart.w && chart.w.config && typeof chart.updateSeries === 'function') {
                    const currentSeries = chart.w.config.series || [100];
                    chart.updateSeries(currentSeries, true);
                }
            }, 50);
        }
    }

    // Ensure center text stays visible (called periodically during scanning)
    function ensureCenterTextVisible(scannerType = 'affiliate') {
        if (!Config.charts.centerText[scannerType] || !Config.charts[scannerType]) return;
        
        const chartId = scannerType === 'affiliate' ? '#ah-affiliate-scan-chart' : '#ah-content-scan-chart';
        const labelElements = document.querySelectorAll(`${chartId} .apexcharts-datalabel-label`);
        const valueElements = document.querySelectorAll(`${chartId} .apexcharts-datalabel-value`);
        
        // Force update DOM elements if they're empty or missing
        if (valueElements.length > 0 && valueElements[0].textContent !== Config.charts.centerText[scannerType]) {
            valueElements[0].textContent = Config.charts.centerText[scannerType];
            valueElements[0].style.fontStyle = 'normal';
            valueElements[0].style.fontFamily = 'Arial, sans-serif';
            valueElements[0].style.opacity = '1';
            valueElements[0].style.visibility = 'visible';
        }
        
        if (labelElements.length > 0 && Config.charts.centerSubText[scannerType] && 
            labelElements[0].textContent !== Config.charts.centerSubText[scannerType]) {
            labelElements[0].textContent = Config.charts.centerSubText[scannerType];
            labelElements[0].style.fontStyle = 'normal';
            labelElements[0].style.fontFamily = 'Arial, sans-serif';
            labelElements[0].style.opacity = '1';
            labelElements[0].style.visibility = 'visible';
        }
    }

    // Diagnostic function to check chart center text display
    window.diagnoseCenterText = function(scannerType = 'affiliate') {
        // Test update
        updateChartCenterText('TEST 5/10', 'TEST 50%', scannerType);
    };

    // Mark as initialized to avoid double initialization
    function markAsInitialized() {
        window.linkScannerInitialized = true;
    }

    // Show notification helper
    function showNotification(message, type = 'info') {
        // Create notification element if it doesn't exist
        let $notification = $('#ah-notification');
        if ($notification.length === 0) {
            $notification = $('<div id="ah-notification" style="position: fixed; top: 32px; right: 20px; z-index: 9999; max-width: 300px; padding: 12px 16px; border-radius: 4px; font-size: 14px; font-weight: 500; display: none; cursor: pointer;"></div>');
            $('body').append($notification);
        }
        
        // Set styles based on type
        const styles = {
            success: { background: '#4caf50', color: 'white', border: '1px solid #45a049' },
            error: { background: '#f44336', color: 'white', border: '1px solid #da190b' },
            info: { background: '#2196f3', color: 'white', border: '1px solid #0b7dda' }
        };
        
        const style = styles[type] || styles.info;
        $notification.css(style).text(message);
        
        // Show notification
        $notification.fadeIn(300);
        
        // Auto hide after 5 seconds
        setTimeout(() => {
            $notification.fadeOut(300);
        }, 5000);
        
        // Click to dismiss
        $notification.off('click').on('click', function() {
            $(this).fadeOut(300);
        });
    }

})(jQuery);
