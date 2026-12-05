/**
 * GeoLocation Admin Dashboard JavaScript
 * Interactive world map using jsvectormap + top countries list
 */
(function($) {
    'use strict';

    // Wait for page to load
    $(document).ready(function() {
        if (typeof frumbikGeo === 'undefined') {
            return;
        }

        // Validate ajax_url and nonce
        if (!frumbikGeo.ajax_url) {
            return;
        }

        if (!frumbikGeo.nonce) {
            return;
        }

        // HTML escape helper to prevent XSS
        function escHtml(str) {
            var div = document.createElement('div');
            div.appendChild(document.createTextNode(str));
            return div.innerHTML;
        }

        // Initialize map when jsVectorMap is available
        var mapRetries = 0;
        function initGeoMap() {
            if (typeof jsVectorMap === 'undefined') {
                if (++mapRetries > 50) {
                    showNoData('Map library failed to load');
                    return;
                }
                setTimeout(initGeoMap, 100);
                return;
            }

            // Show loading indicator
            $('#geo-world-map').html(
                '<div style="text-align:center;padding:50px;color:#666;">' +
                '<span class="spinner is-active" style="float:none;"></span> Loading map data...</div>'
            );

            $.ajax({
                url: frumbikGeo.ajax_url,
                type: 'POST',
                data: {
                    action: 'frumbik_geo_stats',
                    nonce: frumbikGeo.nonce
                },
                success: function(response) {
                    if (response.success && response.data && response.data.countries && response.data.countries.length > 0) {
                        renderWorldMap(response.data.countries);
                        renderCountryList(response.data.countries);
                    } else {
                        showNoData();
                    }
                },
                error: function() {
                    showNoData();
                }
            });
        }

        var mapInstance = null;

        function renderWorldMap(countries) {
            var values = {};
            countries.forEach(function(c) {
                values[c.code] = (values[c.code] || 0) + c.clicks;
            });

            // Clear loading indicator — jsvectormap appends, does not replace
            document.getElementById('geo-world-map').innerHTML = '';

            try {
                mapInstance = new jsVectorMap({
                    selector: '#geo-world-map',
                    map: 'world',
                    backgroundColor: 'transparent',
                    regionStyle: {
                        initial: {
                            fill: '#e4e4e4',
                            'fill-opacity': 1,
                            stroke: '#fff',
                            'stroke-width': 0.5
                        },
                        hover: {
                            'fill-opacity': 0.8,
                            cursor: 'pointer'
                        }
                    },
                    series: {
                        regions: [{
                            values: values,
                            scale: ['#C8EEFF', '#0073aa']
                        }]
                    },
                    onRegionTooltipShow: function(event, tooltip, code) {
                        var clicks = values[code] || 0;
                        if (clicks > 0) {
                            tooltip.text(tooltip.text() + '<br>Clicks: ' + clicks.toLocaleString(), true);
                        }
                    }
                });
            } catch (e) {
                showNoData('Map rendering failed');
            }
        }

        function renderCountryList(countries) {
            // Use jsvectormap instance's regions for authoritative country names
            // mapInstance.regions[code].config.name has the correct name from map data
            var regions = (mapInstance && mapInstance.regions) || {};

            // Aggregate duplicates by country code
            var merged = {};
            countries.forEach(function(c) {
                if (merged[c.code]) {
                    merged[c.code].clicks += c.clicks;
                } else {
                    var mapName = (regions[c.code] && regions[c.code].config && regions[c.code].config.name) || c.name || c.code;
                    merged[c.code] = { code: c.code, name: mapName, clicks: c.clicks };
                }
            });
            var sorted = Object.keys(merged).map(function(k) { return merged[k]; })
                .sort(function(a, b) { return b.clicks - a.clicks; });

            var top = sorted.slice(0, 10);
            if (top.length === 0) return;
            var max = top[0].clicks;
            var html = '<table><thead><tr><th>#</th><th>Country</th><th>Clicks</th><th>Distribution</th></tr></thead><tbody>';
            top.forEach(function(c, i) {
                var pct = Math.round((c.clicks / max) * 100);
                html += '<tr><td>' + (i + 1) + '</td>';
                html += '<td>' + escHtml(c.name || c.code.toUpperCase()) + '</td>';
                html += '<td>' + c.clicks.toLocaleString() + '</td>';
                html += '<td style="width:40%"><span class="geo-country-bar" style="width:' + pct + '%"></span></td></tr>';
            });
            html += '</tbody></table>';
            document.getElementById('geo-country-list').innerHTML = html;
        }

        function showNoData(message) {
            var container = document.getElementById('geo-world-map');
            if (container) {
                var displayMessage = message || 'No geographic data available';
                container.innerHTML =
                    '<div style="text-align: center; padding: 50px; color: #666;">' + displayMessage + '</div>';
            }
            var countryList = document.getElementById('geo-country-list');
            if (countryList) {
                countryList.innerHTML = '';
            }
        }

        // Start initialization
        initGeoMap();

        // MISSING HANDLERS - Performance & Auto-installer buttons

        // Uninstall Native GeoIP2 button
        $('#uninstall-native-btn').on('click', function() {
            var $button = $(this);
            var $status = $('#installer-status-display');

            if (!confirm('Are you sure you want to uninstall the native GeoIP2 library?')) {
                return;
            }

            $button.prop('disabled', true).text('Uninstalling...');
            $status.html('<div class="notice notice-info inline"><p>Uninstalling native GeoIP2 library...</p></div>');

            $.ajax({
                url: frumbikGeo.ajax_url,
                type: 'POST',
                data: {
                    action: 'frumbik_uninstall_native_geoip2',
                    nonce: frumbikGeo.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $status.html('<div class="notice notice-success inline"><p>' + escHtml(response.data.message) + '</p></div>');
                        setTimeout(function() { location.reload(); }, 2000);
                    } else {
                        $status.html('<div class="notice notice-error inline"><p>Error: ' + escHtml(response.data || 'Unknown error') + '</p></div>');
                    }
                },
                error: function() {
                    $status.html('<div class="notice notice-error inline"><p>Uninstall failed. Please try again.</p></div>');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Uninstall Native');
                }
            });
        });

        // Install Native GeoIP2 button (if present)
        $('#install-native-btn').on('click', function() {
            var $button = $(this);
            var $status = $('#installer-status-display');

            $button.prop('disabled', true).text('Installing...');
            $status.html('<div class="notice notice-info inline"><p>Installing native GeoIP2 library...</p></div>');

            $.ajax({
                url: frumbikGeo.ajax_url,
                type: 'POST',
                data: {
                    action: 'frumbik_install_native_geoip2',
                    nonce: frumbikGeo.nonce
                },
                timeout: 120000, // 2 minutes timeout
                success: function(response) {
                    if (response.success) {
                        $status.html('<div class="notice notice-success inline"><p>' + escHtml(response.data.message) + '</p></div>');
                        setTimeout(function() { location.reload(); }, 2000);
                    } else {
                        $status.html('<div class="notice notice-error inline"><p>Error: ' + escHtml(response.data || 'Unknown error') + '</p></div>');
                    }
                },
                error: function() {
                    $status.html('<div class="notice notice-error inline"><p>Installation failed. Please try again.</p></div>');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Install Native GeoIP2');
                }
            });
        });

        // Run Benchmark button
        $('#run-benchmark-btn').on('click', function() {
            var $button = $(this);
            var $results = $('#benchmark-results');

            $button.prop('disabled', true).text('Running Benchmark...');
            $results.show();
            $results.find('#benchmark-chart').replaceWith('<div id="benchmark-status">Running performance tests...</div>');

            $.ajax({
                url: frumbikGeo.ajax_url,
                type: 'POST',
                data: {
                    action: 'frumbik_run_benchmark',
                    nonce: frumbikGeo.nonce
                },
                timeout: 30000, // 30 seconds timeout
                success: function(response) {
                    if (response.success && response.data && response.data.results) {
                        displayBenchmarkResults(response.data.results);
                    } else {
                        $('#benchmark-status').html('<div class="notice notice-error inline"><p>Benchmark failed: ' + escHtml(response.data || 'Unknown error') + '</p></div>');
                    }
                },
                error: function(xhr, status, error) {
                    $('#benchmark-status').html('<div class="notice notice-error inline"><p>Benchmark request failed: ' + escHtml(error) + '</p></div>');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Run Benchmark');
                }
            });
        });

        // Test Real Lookup button
        $('#test-real-lookup-btn').on('click', function() {
            var $button = $(this);

            $button.prop('disabled', true).text('Testing Real Lookup...');

            $.ajax({
                url: frumbikGeo.ajax_url,
                type: 'POST',
                data: {
                    action: 'frumbik_test_real_lookup',
                    nonce: frumbikGeo.nonce
                },
                success: function(response) {
                    alert('Test real lookup completed successfully! Check debug.log for performance monitoring data.');
                    // Refresh the page to show updated performance metrics
                    window.location.reload();
                },
                error: function(xhr, status, error) {
                    alert('Test real lookup failed: ' + error + ' (Status: ' + xhr.status + ')');
                },
                complete: function() {
                    $button.prop('disabled', false).text('Test Real Lookup');
                }
            });
        });

        // Re-enrich Geo Data (backfill of missing/fallback locations)
        $('#geo-backfill-btn').on('click', function() {
            var $button = $(this);

            $button.prop('disabled', true).text('Starting…');

            $.ajax({
                url: frumbikGeo.ajax_url,
                type: 'POST',
                data: {
                    action: 'frumbik_geo_backfill_start',
                    nonce: frumbikGeo.nonce
                },
                success: function(response) {
                    var msg = (response && response.data && response.data.message)
                        ? response.data.message
                        : 'Geo re-enrichment started.';
                    alert(msg);
                },
                error: function(xhr, status, error) {
                    alert('Geo re-enrichment failed to start: ' + error);
                },
                complete: function() {
                    $button.prop('disabled', false).text('Re-enrich Geo Data');
                }
            });
        });

        // Advanced Mode Toggle
        $('#advanced-mode-toggle').on('change', function() {
            var $toggle = $(this);
            var $options = $('#advanced-options');

            if (!$options.length) {
                return;
            }

            if ($toggle.is(':checked')) {
                $options.slideDown(300);
            } else {
                $options.slideUp(300);
            }
        });

        // Function to display benchmark results
        function displayBenchmarkResults(data) {
            var $status = $('#benchmark-status');

            if (!data || typeof data !== 'object') {
                $status.html('<div class="notice notice-warning inline"><p>No benchmark data received.</p></div>');
                return;
            }

            // Create results table
            var tableHtml = '<table class="widefat striped"><thead><tr><th>Method</th><th>Average Time (ms)</th><th>Status</th></tr></thead><tbody>';

            // Handle different possible data structures
            var methods = data.methods || data;

            if (Array.isArray(methods)) {
                methods.forEach(function(method) {
                    var statusClass = (method.status === 'success' || method.success) ? 'success' : 'error';
                    var time = method.average_time || method.time || method.average || 'N/A';
                    if (typeof time === 'number') {
                        time = time.toFixed(2);
                    }
                    var name = method.name || method.method || 'Unknown';
                    var status = method.status || (method.success ? 'success' : 'error');
                    tableHtml += '<tr><td>' + name + '</td><td>' + time + '</td><td class="' + statusClass + '">' + status + '</td></tr>';
                });
            } else {
                // Handle object format
                Object.keys(methods).forEach(function(key) {
                    var method = methods[key];
                    if (typeof method === 'object') {
                        var statusClass = (method.status === 'success' || method.success) ? 'success' : 'error';
                        var time = method.average_time || method.time || method.average || 'N/A';
                        if (typeof time === 'number') {
                            time = time.toFixed(2);
                        }
                        var status = method.status || (method.success ? 'success' : 'error');
                        tableHtml += '<tr><td>' + key + '</td><td>' + time + '</td><td class="' + statusClass + '">' + status + '</td></tr>';
                    }
                });
            }

            tableHtml += '</tbody></table>';

            if (data.recommendation) {
                tableHtml += '<div class="notice notice-info inline"><p><strong>Recommendation:</strong> ' + escHtml(data.recommendation) + '</p></div>';
            }

            $status.html(tableHtml);
        }

    });

})(jQuery);
