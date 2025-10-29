/**
 * WP Performance Debugger Admin JavaScript
 */

(function($) {
    'use strict';

    var WPPerformanceDebugger = {

        timingChart: null,
        resourceChart: null,

        init: function() {
            // Wait for DOM to be ready
            $(document).ready(function() {
                WPPerformanceDebugger.bindEvents();
                WPPerformanceDebugger.initializeUrlField();
                WPPerformanceDebugger.checkForExistingData();
            });
        },

        initializeUrlField: function() {
            var $urlField = $('#wp-performance-url');

            if ($urlField.length) {
                var currentValue = $urlField.val();
                var placeholderValue = $urlField.attr('placeholder');

                // If field is empty, set it to placeholder value
                if (!currentValue || currentValue.trim() === '') {
                    $urlField.val(placeholderValue || '');
                }

                // Ensure field has focus/blur handlers for better UX
                $urlField.on('focus', function() {
                    if ($(this).val() === placeholderValue) {
                        $(this).val('');
                    }
                }).on('blur', function() {
                    if ($(this).val().trim() === '') {
                        $(this).val(placeholderValue || '');
                    }
                });
            }
        },

        bindEvents: function() {
            $('#wp-performance-scan').on('click', this.scanSite.bind(this));
            $('#wp-performance-download-report').on('click', this.viewReport.bind(this));
            $(document).on('click', '.apply-fix', this.applyFix.bind(this));
            $(document).on('click', '.analysis-tab', this.switchAnalysisTab.bind(this));
        },

        checkForExistingData: function() {
            // Check if there's existing scan data to display
            var existingData = this.getStoredScanData();
            if (existingData) {
                this.displayResults(existingData);
            }
        },

        scanSite: function(e) {
            e.preventDefault();

            var $button = $(e.target);
            var originalText = $button.text();
            var pageUrl = $('#wp-performance-url').val().trim();

            if (!pageUrl) {
                this.showError('Please enter a valid URL to scan.');
                return;
            }

            // Basic URL validation - more permissive
            try {
                // Try to create URL object, but also allow relative URLs
                if (!pageUrl.match(/^https?:\/\//i)) {
                    // If it doesn't start with http/https, add https://
                    pageUrl = 'https://' + pageUrl;
                }
                new URL(pageUrl);
            } catch (e) {
                // Fallback validation for older browsers
                if (!pageUrl.match(/^https?:\/\/[^\s/$.?#].[^\s]*$/i)) {
                    this.showError('Please enter a valid URL (e.g., https://example.com/page)');
                    return;
                }
            }

            $button.prop('disabled', true).text(wpPerformanceDebugger.strings.scanning);
            this.showLoading();

            $.ajax({
                url: wpPerformanceDebugger.ajax_url,
                type: 'POST',
                data: {
                    action: 'wp_performance_scan',
                    nonce: wpPerformanceDebugger.nonce,
                    page_url: pageUrl
                },
                success: this.onScanSuccess.bind(this),
                error: this.onScanError.bind(this),
                complete: function() {
                    $button.prop('disabled', false).text(originalText);
                    WPPerformanceDebugger.hideLoading();
                }
            });
        },

        onScanSuccess: function(response) {
            if (response.success) {
                this.storeScanData(response.data);
                this.displayResults(response.data);
                $('#wp-performance-download-report').prop('disabled', false);
                this.updateHistoricalData();
            } else {
                this.showError(response.data.message || wpPerformanceDebugger.strings.error);
            }
        },

        onScanError: function(xhr, status, error) {
            console.log('Scan error:', xhr, status, error); // Debug logging
            this.showError(wpPerformanceDebugger.strings.error + ': ' + error);
        },

        displayResults: function(data) {
            $('#wp-performance-results').show();

            // Show scanned page info
            $('#scanned-page-url').text(data.page_url || 'Unknown');

            // Update performance score
            var score = data.score || 0;
            $('.score-value').text(score);
            this.updateScoreColor(score);

            // Update metrics
            $('.metric-value[data-metric="load_time"]').text(data.load_time !== null && data.load_time !== undefined ? parseFloat(data.load_time).toFixed(2) : '--');
            $('.metric-value[data-metric="ttfb"]').text(data.ttfb !== null && data.ttfb !== undefined ? (parseFloat(data.ttfb) * 1000).toFixed(0) : '--');
            $('.metric-value[data-metric="dom_load"]').text(data.dom_load_time !== null && data.dom_load_time !== undefined ? (parseFloat(data.dom_load_time) * 1000).toFixed(0) : '--');
            $('.metric-value[data-metric="query_count"]').text(data.query_count !== null && data.query_count !== undefined ? data.query_count : '--');
            $('.metric-value[data-metric="memory_usage"]').text(data.memory_usage !== null && data.memory_usage !== undefined ? ((parseFloat(data.memory_usage) / 1024 / 1024).toFixed(2)) : '--');
            $('.metric-value[data-metric="query_time"]').text(data.query_time !== null && data.query_time !== undefined ? parseFloat(data.query_time).toFixed(3) : '--');

            // Create charts
            this.createCharts(data);

            // Display issues
            this.displayIssues(data.issues || []);

            // Display available fixes
            this.displayFixes(data.issues || []);

            // Display detailed analysis
            this.displayDetailedAnalysis(data);

            // Display slow components
            this.displaySlowComponents(data);
        },

        updateScoreColor: function(score) {
            var color;
            var status;
            if (score >= 80) {
                color = '#4CAF50'; // Green
                status = 'Excellent';
            } else if (score >= 60) {
                color = '#FFC107'; // Yellow
                status = 'Good';
            } else {
                color = '#F44336'; // Red
                status = 'Needs Improvement';
            }

            $('.score-circle').css('--score-percent', score + '%');
            $('.score-circle').css('background', 'conic-gradient(' + color + ' 0% ' + score + '%, #e0e0e0 ' + score + '% 100%)');

            // Update score description
            $('.score-description').text(status + ' - ' + score + '/100 performance score');
        },

        displayIssues: function(issues) {
            var $issuesList = $('#issues-list');
            $issuesList.empty();

            if (issues.length === 0) {
                $issuesList.html('<p class="no-issues">' + wpPerformanceDebugger.strings.scan_complete + ' - No issues found!</p>');
                return;
            }

            issues.forEach(function(issue) {
                var $issueItem = $('<div class="issue-item ' + issue.type + '">');
                $issueItem.append('<div class="issue-title">' + issue.category + ' - ' + issue.type + '</div>');
                $issueItem.append('<div class="issue-description">' + issue.message + '</div>');
                $issueItem.append('<div class="issue-recommendation">' + issue.recommendation + '</div>');

                // Display detailed diagnostics if available
                if (issue.details) {
                    var $details = $('<div class="issue-details">');

                    // Current vs Recommended values
                    if (issue.details.current_memory !== undefined || issue.details.current_load_time !== undefined || issue.details.current_queries !== undefined || issue.details.current_query_time !== undefined) {
                        var currentValue, recommendedValue, unit = '';
                        if (issue.details.current_memory !== undefined) {
                            currentValue = parseFloat(issue.details.current_memory).toFixed(2);
                            recommendedValue = issue.details.recommended_max;
                            unit = ' MB';
                        } else if (issue.details.current_load_time !== undefined) {
                            currentValue = parseFloat(issue.details.current_load_time).toFixed(2);
                            recommendedValue = issue.details.recommended_max;
                            unit = ' seconds';
                        } else if (issue.details.current_queries !== undefined) {
                            currentValue = issue.details.current_queries;
                            recommendedValue = issue.details.recommended_max;
                            unit = ' queries';
                        } else if (issue.details.current_query_time !== undefined) {
                            currentValue = parseFloat(issue.details.current_query_time).toFixed(3);
                            recommendedValue = issue.details.recommended_max;
                            unit = ' seconds';
                        }

                        if (currentValue && recommendedValue) {
                            $details.append('<div class="detail-metrics"><strong>Current:</strong> ' + currentValue + unit + ' | <strong>Recommended:</strong> ≤' + recommendedValue + unit + '</div>');
                        }
                    }

                    // PHP Memory Limit (for memory issues)
                    if (issue.details.php_memory_limit) {
                        $details.append('<div class="detail-info"><strong>PHP Memory Limit:</strong> ' + issue.details.php_memory_limit + '</div>');
                    }

                    // TTFB and DOM Load Time (for performance issues)
                    if (issue.details.ttfb !== undefined && issue.details.dom_load_time !== undefined) {
                        $details.append('<div class="detail-metrics"><strong>TTFB:</strong> ' + (parseFloat(issue.details.ttfb) * 1000).toFixed(0) + 'ms | <strong>DOM Load:</strong> ' + (parseFloat(issue.details.dom_load_time) * 1000).toFixed(0) + 'ms</div>');
                    }

                    // Query Time (for database issues)
                    if (issue.details.query_time !== undefined) {
                        $details.append('<div class="detail-info"><strong>Query Execution Time:</strong> ' + parseFloat(issue.details.query_time).toFixed(3) + ' seconds</div>');
                    }

                    // High Memory Plugins
                    if (issue.details.high_memory_plugins && issue.details.high_memory_plugins.length > 0) {
                        $details.append('<div class="detail-section"><strong>High Memory Usage Plugins:</strong><ul>');
                        issue.details.high_memory_plugins.forEach(function(plugin) {
                            $details.append('<li>' + plugin + '</li>');
                        });
                        $details.append('</ul></div>');
                    }

                    // Slow Hooks
                    if (issue.details.slow_hooks && issue.details.slow_hooks.length > 0) {
                        $details.append('<div class="detail-section"><strong>Slow Hooks:</strong><ul>');
                        issue.details.slow_hooks.forEach(function(hook) {
                            $details.append('<li><code>' + hook.hook + '</code> - ' + hook.time + ' from ' + hook.source + '</li>');
                        });
                        $details.append('</ul></div>');
                    }

                    // Slow Plugins
                    if (issue.details.slow_plugins && issue.details.slow_plugins.length > 0) {
                        $details.append('<div class="detail-section"><strong>Plugins with Slow Hooks:</strong><ul>');
                        issue.details.slow_plugins.forEach(function(plugin) {
                            $details.append('<li>' + plugin + '</li>');
                        });
                        $details.append('</ul></div>');
                    }

                    // Slow Queries
                    if (issue.details.slow_queries && issue.details.slow_queries.length > 0) {
                        $details.append('<div class="detail-section"><strong>Slow Queries:</strong><ul>');
                        issue.details.slow_queries.forEach(function(query) {
                            $details.append('<li><code>' + query.query + '</code> - ' + query.time + ' from ' + query.source + '</li>');
                        });
                        $details.append('</ul></div>');
                    }

                    // Query Sources
                    if (issue.details.query_sources && issue.details.query_sources.length > 0) {
                        $details.append('<div class="detail-section"><strong>Query Sources:</strong><ul>');
                        issue.details.query_sources.forEach(function(source) {
                            $details.append('<li>' + source + '</li>');
                        });
                        $details.append('</ul></div>');
                    }

                    // Query Plugins
                    if (issue.details.query_plugins && issue.details.query_plugins.length > 0) {
                        $details.append('<div class="detail-section"><strong>Plugins Making Most Queries:</strong><ul>');
                        issue.details.query_plugins.forEach(function(plugin) {
                            $details.append('<li>' + plugin + '</li>');
                        });
                        $details.append('</ul></div>');
                    }

                    // Possible Causes
                    if (issue.details.possible_causes && issue.details.possible_causes.length > 0) {
                        $details.append('<div class="detail-section"><strong>Possible Causes:</strong><ul>');
                        issue.details.possible_causes.forEach(function(cause) {
                            $details.append('<li>' + cause + '</li>');
                        });
                        $details.append('</ul></div>');
                    }

                    // Fix Actions
                    if (issue.details.fix_actions && issue.details.fix_actions.length > 0) {
                        $details.append('<div class="detail-section"><strong>Recommended Actions:</strong><ul>');
                        issue.details.fix_actions.forEach(function(action) {
                            $details.append('<li>' + action + '</li>');
                        });
                        $details.append('</ul></div>');
                    }

                    $issueItem.append($details);
                }

                $issuesList.append($issueItem);
            });
        },

        displayFixes: function(issues) {
            var $fixesList = $('#fixes-list');
            $fixesList.empty();

            // Get recommended fixes based on issues
            var recommendedFixes = this.getRecommendedFixes(issues);

            if (recommendedFixes.length === 0) {
                $fixesList.html('<p>No automatic fixes available for the detected issues.</p>');
                return;
            }

            recommendedFixes.forEach(function(fixKey) {
                var fixInfo = WPPerformanceDebugger.getFixInfo(fixKey);
                if (fixInfo) {
                    var $fixItem = $('<div class="fix-item">');
                    var $fixInfo = $('<div class="fix-info">');
                    $fixInfo.append('<div class="fix-title">' + fixInfo.title + '</div>');
                    $fixInfo.append('<div class="fix-description">' + fixInfo.description + '</div>');
                    $fixItem.append($fixInfo);

                    var $button = $('<button class="button apply-fix" data-fix="' + fixKey + '">Apply Fix</button>');
                    $fixItem.append($button);

                    $fixesList.append($fixItem);
                }
            });
        },

        getRecommendedFixes: function(issues) {
            var fixes = [];

            issues.forEach(function(issue) {
                switch (issue.category) {
                    case 'database':
                        if (issue.message.indexOf('revision') !== -1 || issue.message.indexOf('spam') !== -1) {
                            fixes.push('clean_database');
                        }
                        break;
                    case 'assets':
                        if (issue.message.indexOf('JavaScript') !== -1) {
                            fixes.push('defer_javascript');
                        }
                        if (issue.message.indexOf('image') !== -1) {
                            fixes.push('enable_lazy_loading');
                        }
                        if (issue.message.indexOf('unminified') !== -1) {
                            fixes.push('minify_assets');
                        }
                        break;
                    case 'caching':
                        if (issue.message.indexOf('object') !== -1) {
                            fixes.push('enable_object_cache');
                        }
                        break;
                    case 'performance':
                        fixes.push('enable_object_cache');
                        fixes.push('defer_javascript');
                        break;
                    case 'server':
                        fixes.push('clean_database');
                        break;
                }
            });

            // If no specific fixes found but there are issues, show general fixes
            if (fixes.length === 0 && issues.length > 0) {
                fixes = ['enable_object_cache', 'defer_javascript', 'clean_database'];
            }

            return fixes.filter(function(value, index, self) {
                return self.indexOf(value) === index;
            });
        },

        getFixInfo: function(fixKey) {
            var fixes = {
                'enable_object_cache': {
                    title: 'Enable Object Caching',
                    description: 'Enable WordPress object caching for improved performance.'
                },
                'defer_javascript': {
                    title: 'Defer JavaScript Loading',
                    description: 'Defer non-critical JavaScript to improve page load speed.'
                },
                'enable_lazy_loading': {
                    title: 'Enable Lazy Loading for Images',
                    description: 'Enable native lazy loading for images.'
                },
                'clean_database': {
                    title: 'Clean Database',
                    description: 'Remove post revisions, spam comments, and expired transients.'
                },
                'disable_heartbeat': {
                    title: 'Reduce Heartbeat Frequency',
                    description: 'Reduce WordPress heartbeat API frequency to improve performance.'
                },
                'minify_assets': {
                    title: 'Minify CSS/JS Files',
                    description: 'Create minified versions of CSS and JavaScript files.'
                }
            };

            return fixes[fixKey] || null;
        },

        applyFix: function(e) {
            e.preventDefault();

            var $button = $(e.target);
            var fixKey = $button.data('fix');
            var originalText = $button.text();

            if (!fixKey) return;

            $button.prop('disabled', true).text(wpPerformanceDebugger.strings.applying_fix);

            $.ajax({
                url: wpPerformanceDebugger.ajax_url,
                type: 'POST',
                data: {
                    action: 'wp_performance_apply_fix',
                    fix_key: fixKey,
                    nonce: wpPerformanceDebugger.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $button.text(wpPerformanceDebugger.strings.fix_applied);
                        WPPerformanceDebugger.storeLastAppliedFix(fixKey);
                        WPPerformanceDebugger.showSuccess(response.data.message || 'Fix applied successfully!');
                    } else {
                        $button.prop('disabled', false).text(originalText);
                        WPPerformanceDebugger.showError(response.data.message || 'Failed to apply fix');
                    }
                },
                error: function(xhr, status, error) {
                    $button.prop('disabled', false).text(originalText);
                    WPPerformanceDebugger.showError('Error: ' + error);
                }
            });
        },

        viewReport: function(e) {
            e.preventDefault();

            var format = 'html'; // Could be extended to support multiple formats
            var lastFixKey = this.getLastAppliedFix();

            var form = $('<form action="' + wpPerformanceDebugger.ajax_url + '" method="post" style="display: none;">');
            form.append('<input type="hidden" name="action" value="wp_performance_download_report">');
            form.append('<input type="hidden" name="format" value="' + format + '">');
            form.append('<input type="hidden" name="fix_key" value="' + lastFixKey + '">');
            form.append('<input type="hidden" name="nonce" value="' + wpPerformanceDebugger.nonce + '">');
            $('body').append(form);
            form.submit();
            form.remove();
        },

        storeLastAppliedFix: function(fixKey) {
            try {
                sessionStorage.setItem('wp_performance_last_fix', fixKey);
            } catch (e) {
                // Ignore storage errors
            }
        },

        getLastAppliedFix: function() {
            try {
                return sessionStorage.getItem('wp_performance_last_fix') || '';
            } catch (e) {
                return '';
            }
        },

        showLoading: function() {
            $('#wp-performance-loading').show();
        },

        hideLoading: function() {
            $('#wp-performance-loading').hide();
        },

        showError: function(message) {
            // Use WordPress admin notices
            if (typeof wp !== 'undefined' && wp.data && wp.data.dispatch) {
                wp.data.dispatch('core/notices').createNotice(
                    'error',
                    message,
                    { isDismissible: true }
                );
            } else {
                alert(message);
            }
        },

        showSuccess: function(message) {
            if (typeof wp !== 'undefined' && wp.data && wp.data.dispatch) {
                wp.data.dispatch('core/notices').createNotice(
                    'success',
                    message,
                    { isDismissible: true }
                );
            } else {
                alert(message);
            }
        },

        createCharts: function(data) {
            console.log('Creating charts with data:', data); // Debug logging
            this.createTimingChart(data);
            this.createResourceChart(data);
        },

        createTimingChart: function(data) {
            var ctx = document.getElementById('timing-chart');
            if (!ctx) return;

            // Destroy existing chart if it exists
            if (this.timingChart) {
                this.timingChart.destroy();
            }

            var timingData = data.timing_breakdown || {};
            var labels = [];
            var values = [];

            // Convert timing data to chart format
            if (timingData.wordpress_core) {
                labels.push('WordPress Core');
                values.push(parseFloat(timingData.wordpress_core) * 1000); // Convert to milliseconds
            }
            if (timingData.plugins) {
                labels.push('Plugins');
                values.push(parseFloat(timingData.plugins) * 1000);
            }
            if (timingData.theme) {
                labels.push('Theme');
                values.push(parseFloat(timingData.theme) * 1000);
            }
            if (timingData.template_processing) {
                labels.push('Template');
                values.push(parseFloat(timingData.template_processing) * 1000);
            }
            if (timingData.content_generation) {
                labels.push('Content');
                values.push(parseFloat(timingData.content_generation) * 1000);
            }

            this.timingChart = new Chart(ctx, {
                type: 'pie',
                data: {
                    labels: labels,
                    datasets: [{
                        data: values,
                        backgroundColor: [
                            '#FF6384',
                            '#36A2EB',
                            '#FFCE56',
                            '#4BC0C0',
                            '#9966FF'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.label + ': ' + context.parsed.toFixed(0) + 'ms';
                                }
                            }
                        }
                    }
                }
            });
        },

        createResourceChart: function(data) {
            var ctx = document.getElementById('resource-chart');
            if (!ctx) return;

            // Destroy existing chart if it exists
            if (this.resourceChart) {
                this.resourceChart.destroy();
            }

            var queryTime = (parseFloat(data.query_time) || 0) * 1000; // Convert to milliseconds
            var loadTime = (parseFloat(data.load_time) || 0) * 1000;
            var otherTime = loadTime - queryTime;

            this.resourceChart = new Chart(ctx, {
                type: 'doughnut',
                data: {
                    labels: ['Database Queries', 'Other Processing'],
                    datasets: [{
                        data: [queryTime, otherTime],
                        backgroundColor: [
                            '#FF6384',
                            '#36A2EB'
                        ],
                        borderWidth: 1
                    }]
                },
                options: {
                    responsive: true,
                    plugins: {
                        legend: {
                            position: 'bottom',
                        },
                        tooltip: {
                            callbacks: {
                                label: function(context) {
                                    return context.label + ': ' + context.parsed.toFixed(0) + 'ms';
                                }
                            }
                        }
                    }
                }
            });
        },

        storeScanData: function(data) {
            try {
                sessionStorage.setItem('wp_performance_last_scan', JSON.stringify(data));
            } catch (e) {
                // Ignore storage errors
            }
        },



        getStoredScanData: function() {
            try {
                var data = sessionStorage.getItem('wp_performance_last_scan');
                return data ? JSON.parse(data) : null;
            } catch (e) {
                return null;
            }
        },

        updateHistoricalData: function() {
            $.ajax({
                url: wpPerformanceDebugger.ajax_url,
                type: 'POST',
                data: {
                    action: 'wp_performance_get_historical',
                    nonce: wpPerformanceDebugger.nonce
                },
                success: function(response) {
                    if (response.success) {
                        $('#historical-scans').html(response.data.html);
                    }
                },
                error: function(xhr, status, error) {
                    console.log('Error updating historical data:', error);
                }
            });
        },

        switchAnalysisTab: function(e) {
            e.preventDefault();
            var $tab = $(e.target);
            var tabName = $tab.data('tab');

            // Update active tab
            $('.analysis-tab').removeClass('active');
            $tab.addClass('active');

            // Update active panel
            $('.analysis-panel').removeClass('active');
            $('#' + tabName + '-panel').addClass('active');
        },

        displayDetailedAnalysis: function(data) {
            // Display plugin analysis
            if (data.plugin_data) {
                this.displayPluginAnalysis(data.plugin_data);
            }

            // Display hook analysis
            if (data.hook_data) {
                this.displayHookAnalysis(data.hook_data);
            }

            // Display query analysis
            if (data.queries && data.queries.length > 0) {
                this.displayQueryAnalysis(data.queries);
            }

            // Display API analysis
            if (data.api_data) {
                this.displayAPIAnalysis(data.api_data);
            }

            // Display options analysis
            if (data.option_data) {
                this.displayOptionsAnalysis(data.option_data);
            }

            // Display cache analysis
            if (data.cache_data) {
                this.displayCacheAnalysis(data.cache_data);
            }
        },

        displayPluginAnalysis: function(pluginData) {
            var html = '<div class="analysis-table">';
            html += '<table class="wp-list-table widefat fixed striped">';
            html += '<thead><tr><th>Plugin</th><th>Load Time</th><th>Status</th></tr></thead><tbody>';

            if (pluginData.plugins && pluginData.plugins.length > 0) {
                pluginData.plugins.forEach(function(plugin) {
                    var status = plugin.load_time > 0.1 ? 'slow' : 'normal';
                    var statusText = plugin.load_time > 0.1 ? 'Slow' : 'Normal';
                    html += '<tr>';
                    html += '<td>' + plugin.name + '</td>';
                    html += '<td>' + parseFloat(plugin.load_time).toFixed(3) + 's</td>';
                    html += '<td><span class="status-' + status + '">' + statusText + '</span></td>';
                    html += '</tr>';
                });
            } else {
                html += '<tr><td colspan="3">No plugin data available</td></tr>';
            }

            html += '</tbody></table></div>';
            $('#plugins-panel').html(html);
        },

        displayHookAnalysis: function(hookData) {
            var html = '<div class="analysis-table">';
            html += '<table class="wp-list-table widefat fixed striped">';
            html += '<thead><tr><th>Hook</th><th>Execution Time</th><th>Call Count</th></tr></thead><tbody>';

            if (hookData.slow_hooks && hookData.slow_hooks.length > 0) {
                hookData.slow_hooks.forEach(function(hook) {
                    var status = hook.avg_time > 0.05 ? 'slow' : 'normal';
                    html += '<tr>';
                    html += '<td>' + hook.hook + '</td>';
                    html += '<td>' + parseFloat(hook.avg_time).toFixed(3) + 's</td>';
                    html += '<td>' + hook.count + '</td>';
                    html += '</tr>';
                });
            } else {
                html += '<tr><td colspan="3">No hook data available</td></tr>';
            }

            html += '</tbody></table></div>';
            $('#hooks-panel').html(html);
        },

        displayQueryAnalysis: function(queries) {
            var html = '<div class="analysis-table">';
            html += '<table class="wp-list-table widefat fixed striped">';
            html += '<thead><tr><th>Query</th><th>Execution Time</th><th>Timestamp</th></tr></thead><tbody>';

            if (queries.length > 0) {
                queries.slice(0, 20).forEach(function(query) { // Show first 20 queries
                    var status = query.time > 0.01 ? 'slow' : 'normal';
                    html += '<tr>';
                    html += '<td><code>' + query.query.substring(0, 100) + (query.query.length > 100 ? '...' : '') + '</code></td>';
                    html += '<td>' + parseFloat(query.time).toFixed(4) + 's</td>';
                    html += '<td>' + new Date(query.timestamp * 1000).toLocaleTimeString() + '</td>';
                    html += '</tr>';
                });
            } else {
                html += '<tr><td colspan="3">No query data available</td></tr>';
            }

            html += '</tbody></table></div>';
            $('#queries-panel').html(html);
        },

        displayAPIAnalysis: function(apiData) {
            var html = '<div class="analysis-table">';
            html += '<table class="wp-list-table widefat fixed striped">';
            html += '<thead><tr><th>API URL</th><th>Response Time</th><th>Status</th></tr></thead><tbody>';

            if (apiData.calls && Object.keys(apiData.calls).length > 0) {
                Object.keys(apiData.calls).forEach(function(url) {
                    var call = apiData.calls[url];
                    var status = (call.response_time || 0) > 1.0 ? 'slow' : 'normal';
                    html += '<tr>';
                    html += '<td>' + url.substring(0, 80) + (url.length > 80 ? '...' : '') + '</td>';
                    html += '<td>' + parseFloat(call.response_time || 0).toFixed(3) + 's</td>';
                    html += '<td>' + (call.response_code || 'Unknown') + '</td>';
                    html += '</tr>';
                });
            } else {
                html += '<tr><td colspan="3">No API call data available</td></tr>';
            }

            html += '</tbody></table></div>';
            $('#apis-panel').html(html);
        },

        displayOptionsAnalysis: function(optionData) {
            var html = '<div class="analysis-content">';

            if (optionData.autoload_size) {
                html += '<h4>Autoloaded Options Size: ' + (optionData.autoload_size / 1024).toFixed(2) + ' KB</h4>';
            }

            if (optionData.transient_count) {
                html += '<h4>Transient Options: ' + optionData.transient_count + '</h4>';
            }

            if (optionData.large_options && optionData.large_options.length > 0) {
                html += '<h4>Large Autoloaded Options:</h4>';
                html += '<ul>';
                optionData.large_options.forEach(function(option) {
                    html += '<li>' + option.name + ': ' + (option.size / 1024).toFixed(2) + ' KB</li>';
                });
                html += '</ul>';
            }

            html += '</div>';
            $('#options-panel').html(html);
        },

        displayCacheAnalysis: function(cacheData) {
            var html = '<div class="analysis-content">';

            if (cacheData.cache_tests) {
                html += '<h4>Cache Status:</h4>';
                html += '<ul>';
                Object.keys(cacheData.cache_tests).forEach(function(test) {
                    var status = cacheData.cache_tests[test].available ? 'Available' : 'Not Available';
                    var statusClass = cacheData.cache_tests[test].available ? 'status-normal' : 'status-slow';
                    html += '<li>' + test.replace('_', ' ').toUpperCase() + ': <span class="' + statusClass + '">' + status + '</span></li>';
                });
                html += '</ul>';
            }

            html += '</div>';
            $('#cache-panel').html(html);
        },

        displaySlowComponents: function(data) {
            var html = '';
            var hasSlowComponents = false;

            // Slow plugins
            if (data.plugin_data && data.plugin_data.plugins) {
                var slowPlugins = data.plugin_data.plugins.filter(function(plugin) {
                    return plugin.load_time > 0.1;
                });

                if (slowPlugins.length > 0) {
                    hasSlowComponents = true;
                    html += '<div class="slow-component-section">';
                    html += '<h4>🐌 Slow Plugins (' + slowPlugins.length + ' found)</h4>';
                    html += '<div class="slow-items">';
                    slowPlugins.slice(0, 5).forEach(function(plugin) {
                        html += '<div class="slow-item">';
                        html += '<span class="slow-label">' + plugin.name + '</span>';
                        html += '<span class="slow-time">' + parseFloat(plugin.load_time).toFixed(3) + 's</span>';
                        html += '<span class="slow-impact">High Impact</span>';
                        html += '</div>';
                    });
                    if (slowPlugins.length > 5) {
                        html += '<p>... and ' + (slowPlugins.length - 5) + ' more slow plugins</p>';
                    }
                    html += '</div></div>';
                }
            }

            // Slow hooks
            if (data.hook_data && data.hook_data.hooks) {
                var slowHooks = data.hook_data.hooks.filter(function(hook) {
                    return hook.time > 0.05;
                });

                if (slowHooks.length > 0) {
                    hasSlowComponents = true;
                    html += '<div class="slow-component-section">';
                    html += '<h4>🎣 Slow Hooks (' + slowHooks.length + ' found)</h4>';
                    html += '<div class="slow-items">';
                    slowHooks.slice(0, 5).forEach(function(hook) {
                        html += '<div class="slow-item">';
                        html += '<span class="slow-label">' + hook.name + '</span>';
                        html += '<span class="slow-time">' + parseFloat(hook.time).toFixed(3) + 's</span>';
                        html += '<span class="slow-count">' + hook.count + ' calls</span>';
                        html += '</div>';
                    });
                    if (slowHooks.length > 5) {
                        html += '<p>... and ' + (slowHooks.length - 5) + ' more slow hooks</p>';
                    }
                    html += '</div></div>';
                }
            }

            // Slow queries
            if (data.queries && data.queries.length > 0) {
                var slowQueries = data.queries.filter(function(query) {
                    return query.time > 0.01;
                });

                if (slowQueries.length > 0) {
                    hasSlowComponents = true;
                    html += '<div class="slow-component-section">';
                    html += '<h4>🗄️ Slow Database Queries (' + slowQueries.length + ' found)</h4>';
                    html += '<div class="slow-items">';
                    slowQueries.slice(0, 5).forEach(function(query) {
                        var shortQuery = query.query.substring(0, 60) + (query.query.length > 60 ? '...' : '');
                        html += '<div class="slow-item">';
                        html += '<span class="slow-label">' + shortQuery + '</span>';
                        html += '<span class="slow-time">' + parseFloat(query.time).toFixed(4) + 's</span>';
                        html += '<span class="slow-impact">Query Issue</span>';
                        html += '</div>';
                    });
                    if (slowQueries.length > 5) {
                        html += '<p>... and ' + (slowQueries.length - 5) + ' more slow queries</p>';
                    }
                    html += '</div></div>';
                }
            }

            // High memory usage plugins
            if (data.plugin_data && data.plugin_data.plugins) {
                var memoryHogs = data.plugin_data.plugins.filter(function(plugin) {
                    return plugin.memory_usage > 5 * 1024 * 1024; // 5MB
                });

                if (memoryHogs.length > 0) {
                    hasSlowComponents = true;
                    html += '<div class="slow-component-section">';
                    html += '<h4>🧠 High Memory Usage Plugins (' + memoryHogs.length + ' found)</h4>';
                    html += '<div class="slow-items">';
                    memoryHogs.slice(0, 3).forEach(function(plugin) {
                        var memoryMB = plugin.memory_usage ? (plugin.memory_usage / 1024 / 1024).toFixed(1) : 'N/A';
                        html += '<div class="slow-item">';
                        html += '<span class="slow-label">' + plugin.name + '</span>';
                        html += '<span class="slow-memory">' + memoryMB + ' MB</span>';
                        html += '<span class="slow-impact">Memory Issue</span>';
                        html += '</div>';
                    });
                    html += '</div></div>';
                }
            }

            if (!hasSlowComponents) {
                html = '<div class="no-slow-components">';
                html += '<p>✅ No slow components detected! Your site is performing well.</p>';
                html += '<p>All plugins, hooks, and queries are within acceptable performance ranges.</p>';
                html += '</div>';
            }

            $('#slow-components-list').html(html);
        },


    };

    $(document).ready(function() {
        WPPerformanceDebugger.init();
    });

})(jQuery);