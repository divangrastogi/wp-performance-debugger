<?php
/**
 * Differential Scanner class
 *
 * Compares scans and detects regressions
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Differential_Scanner class
 */
class Differential_Scanner {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Regression thresholds
     *
     * @var array
     */
    private $thresholds = array(
        'load_time' => 200,      // 200ms increase
        'query_count' => 5,      // 5 additional queries
        'memory_usage' => 5242880, // 5MB increase
        'ttfb' => 100           // 100ms TTFB increase
    );

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('differential-scanner');
        $this->logger->info('Differential Scanner initialized');
    }

    /**
     * Compare current scan with baseline
     *
     * @param array $current_scan Current scan data
     * @param array $baseline_scan Baseline scan data (optional)
     * @return array Comparison results
     */
    public function compare_scans($current_scan, $baseline_scan = null) {
        $this->logger->info('Starting scan comparison');

        // Get baseline from database if not provided
        if ($baseline_scan === null) {
            $baseline_scan = $this->get_baseline_scan();
        }

        if (empty($baseline_scan)) {
            $this->logger->info('No baseline scan available for comparison');
            return array(
                'status' => 'no_baseline',
                'message' => __('No baseline scan available for comparison.', 'wp-performance-debugger')
            );
        }

        $comparison = array(
            'baseline_date' => $baseline_scan['scan_date'] ?? 'unknown',
            'current_date' => current_time('mysql'),
            'changes' => array(),
            'regressions' => array(),
            'improvements' => array(),
            'summary' => array()
        );

        // Compare key metrics
        $metrics_to_compare = array(
            'load_time' => __('Load Time', 'wp-performance-debugger'),
            'ttfb' => __('Time to First Byte', 'wp-performance-debugger'),
            'query_count' => __('Database Queries', 'wp-performance-debugger'),
            'query_time' => __('Query Time', 'wp-performance-debugger'),
            'memory_usage' => __('Memory Usage', 'wp-performance-debugger')
        );

        foreach ($metrics_to_compare as $metric_key => $metric_name) {
            $change = $this->compare_metric(
                $current_scan[$metric_key] ?? 0,
                $baseline_scan[$metric_key] ?? 0,
                $metric_key,
                $metric_name
            );

            if ($change) {
                $comparison['changes'][] = $change;

                if ($change['type'] === 'regression') {
                    $comparison['regressions'][] = $change;
                } elseif ($change['type'] === 'improvement') {
                    $comparison['improvements'][] = $change;
                }
            }
        }

        // Compare plugin performance
        $plugin_comparison = $this->compare_plugin_performance(
            $current_scan['plugin_times'] ?? array(),
            $baseline_scan['plugin_times'] ?? array()
        );
        $comparison['plugin_changes'] = $plugin_comparison;

        // Compare hook performance
        $hook_comparison = $this->compare_hook_performance(
            $current_scan['hook_times'] ?? array(),
            $baseline_scan['hook_times'] ?? array()
        );
        $comparison['hook_changes'] = $hook_comparison;

        // Generate summary
        $comparison['summary'] = $this->generate_comparison_summary($comparison);

        // Store comparison results
        $this->store_comparison_results($comparison);

        $this->logger->info('Scan comparison completed', array(
            'regressions' => count($comparison['regressions']),
            'improvements' => count($comparison['improvements'])
        ));

        return $comparison;
    }

    /**
     * Compare individual metric
     *
     * @param mixed $current_value Current value
     * @param mixed $baseline_value Baseline value
     * @param string $metric_key Metric key
     * @param string $metric_name Metric display name
     * @return array|null Change data or null if no significant change
     */
    private function compare_metric($current_value, $baseline_value, $metric_key, $metric_name) {
        $difference = $current_value - $baseline_value;
        $threshold = $this->thresholds[$metric_key] ?? 0;

        // Skip if difference is below threshold
        if (abs($difference) < $threshold) {
            return null;
        }

        $change_type = $difference > 0 ? 'regression' : 'improvement';
        $change_percentage = $baseline_value > 0 ? abs(($difference / $baseline_value) * 100) : 0;

        // Format values based on metric type
        $formatted_current = $this->format_metric_value($current_value, $metric_key);
        $formatted_baseline = $this->format_metric_value($baseline_value, $metric_key);
        $formatted_difference = $this->format_metric_difference($difference, $metric_key);

        return array(
            'metric' => $metric_key,
            'name' => $metric_name,
            'type' => $change_type,
            'current_value' => $current_value,
            'baseline_value' => $baseline_value,
            'difference' => $difference,
            'formatted_current' => $formatted_current,
            'formatted_baseline' => $formatted_baseline,
            'formatted_difference' => $formatted_difference,
            'percentage_change' => round($change_percentage, 1),
            'severity' => $this->calculate_change_severity($change_percentage, $change_type)
        );
    }

    /**
     * Compare plugin performance between scans
     *
     * @param array $current_plugins Current plugin times
     * @param array $baseline_plugins Baseline plugin times
     * @return array Plugin performance changes
     */
    private function compare_plugin_performance($current_plugins, $baseline_plugins) {
        $changes = array();

        // Check for new slow plugins
        foreach ($current_plugins as $plugin => $time) {
            if ($time > 100 && (!isset($baseline_plugins[$plugin]) || $baseline_plugins[$plugin] < 100)) {
                $changes[] = array(
                    'type' => 'new_slow_plugin',
                    'plugin' => $plugin,
                    'current_time' => $time,
                    'baseline_time' => $baseline_plugins[$plugin] ?? 0,
                    'severity' => 'medium'
                );
            }
        }

        // Check for performance regressions in existing plugins
        foreach ($baseline_plugins as $plugin => $baseline_time) {
            if (isset($current_plugins[$plugin])) {
                $current_time = $current_plugins[$plugin];
                $difference = $current_time - $baseline_time;

                if ($difference > 50) { // 50ms increase
                    $changes[] = array(
                        'type' => 'plugin_regression',
                        'plugin' => $plugin,
                        'current_time' => $current_time,
                        'baseline_time' => $baseline_time,
                        'difference' => $difference,
                        'severity' => 'medium'
                    );
                }
            }
        }

        return $changes;
    }

    /**
     * Compare hook performance between scans
     *
     * @param array $current_hooks Current hook times
     * @param array $baseline_hooks Baseline hook times
     * @return array Hook performance changes
     */
    private function compare_hook_performance($current_hooks, $baseline_hooks) {
        $changes = array();

        // Check for new slow hooks
        foreach ($current_hooks as $hook => $time) {
            if ($time > 50 && (!isset($baseline_hooks[$hook]) || $baseline_hooks[$hook] < 50)) {
                $changes[] = array(
                    'type' => 'new_slow_hook',
                    'hook' => $hook,
                    'current_time' => $time,
                    'baseline_time' => $baseline_hooks[$hook] ?? 0,
                    'severity' => 'low'
                );
            }
        }

        // Check for hook performance regressions
        foreach ($baseline_hooks as $hook => $baseline_time) {
            if (isset($current_hooks[$hook])) {
                $current_time = $current_hooks[$hook];
                $difference = $current_time - $baseline_time;

                if ($difference > 25) { // 25ms increase
                    $changes[] = array(
                        'type' => 'hook_regression',
                        'hook' => $hook,
                        'current_time' => $current_time,
                        'baseline_time' => $baseline_time,
                        'difference' => $difference,
                        'severity' => 'low'
                    );
                }
            }
        }

        return $changes;
    }

    /**
     * Generate comparison summary
     *
     * @param array $comparison Comparison data
     * @return array Summary data
     */
    private function generate_comparison_summary($comparison) {
        $summary = array(
            'total_changes' => count($comparison['changes']),
            'regressions' => count($comparison['regressions']),
            'improvements' => count($comparison['improvements']),
            'status' => 'stable',
            'message' => __('Performance is stable compared to baseline.', 'wp-performance-debugger')
        );

        if ($summary['regressions'] > 0) {
            $summary['status'] = 'regressed';
            $summary['message'] = sprintf(
                __('Performance regression detected: %d issue(s) found.', 'wp-performance-debugger'),
                $summary['regressions']
            );
        } elseif ($summary['improvements'] > 0) {
            $summary['status'] = 'improved';
            $summary['message'] = sprintf(
                __('Performance improvements detected: %d enhancement(s) found.', 'wp-performance-debugger'),
                $summary['improvements']
            );
        }

        return $summary;
    }

    /**
     * Get baseline scan from database
     *
     * @return array|null Baseline scan data
     */
    private function get_baseline_scan() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'performance_logs';

        // Get the most recent successful scan as baseline
        $baseline = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$table_name} WHERE issues_found != '' ORDER BY scan_date DESC LIMIT 1"
            ),
            ARRAY_A
        );

        if ($baseline) {
            // Decode issues_found JSON
            $baseline['issues_found'] = json_decode($baseline['issues_found'], true) ?? array();
            return $baseline;
        }

        return null;
    }

    /**
     * Store comparison results
     *
     * @param array $comparison Comparison data
     */
    private function store_comparison_results($comparison) {
        $transient_key = 'wp_perf_scan_comparison_' . time();
        set_transient($transient_key, $comparison, 3600); // Store for 1 hour

        // Also store in options for longer retention
        $comparisons = get_option('wp_perf_scan_comparisons', array());
        $comparisons[] = array_merge($comparison, array('stored_at' => current_time('mysql')));

        // Keep only last 10 comparisons
        if (count($comparisons) > 10) {
            $comparisons = array_slice($comparisons, -10);
        }

        update_option('wp_perf_scan_comparisons', $comparisons);
    }

    /**
     * Format metric value for display
     *
     * @param mixed $value Raw value
     * @param string $metric_key Metric key
     * @return string Formatted value
     */
    private function format_metric_value($value, $metric_key) {
        switch ($metric_key) {
            case 'load_time':
            case 'ttfb':
            case 'query_time':
                return round($value, 2) . 'ms';

            case 'memory_usage':
                return round($value / 1024 / 1024, 2) . 'MB';

            case 'query_count':
                return number_format($value);

            default:
                return $value;
        }
    }

    /**
     * Format metric difference for display
     *
     * @param mixed $difference Raw difference
     * @param string $metric_key Metric key
     * @return string Formatted difference
     */
    private function format_metric_difference($difference, $metric_key) {
        $sign = $difference > 0 ? '+' : '';
        $abs_difference = abs($difference);

        switch ($metric_key) {
            case 'load_time':
            case 'ttfb':
            case 'query_time':
                return $sign . round($abs_difference, 2) . 'ms';

            case 'memory_usage':
                return $sign . round($abs_difference / 1024 / 1024, 2) . 'MB';

            case 'query_count':
                return $sign . number_format($abs_difference);

            default:
                return $sign . $abs_difference;
        }
    }

    /**
     * Calculate change severity
     *
     * @param float $percentage_change Percentage change
     * @param string $change_type Type of change (regression/improvement)
     * @return string Severity level
     */
    private function calculate_change_severity($percentage_change, $change_type) {
        if ($change_type === 'regression') {
            if ($percentage_change > 50) {
                return 'high';
            } elseif ($percentage_change > 25) {
                return 'medium';
            } else {
                return 'low';
            }
        } else {
            if ($percentage_change > 30) {
                return 'high';
            } elseif ($percentage_change > 15) {
                return 'medium';
            } else {
                return 'low';
            }
        }
    }

    /**
     * Set baseline scan manually
     *
     * @param array $scan_data Scan data to use as baseline
     * @return bool Success status
     */
    public function set_baseline_scan($scan_data) {
        $baseline_data = array(
            'scan_date' => current_time('mysql'),
            'load_time' => $scan_data['load_time'] ?? 0,
            'ttfb' => $scan_data['ttfb'] ?? 0,
            'query_count' => $scan_data['query_count'] ?? 0,
            'query_time' => $scan_data['query_time'] ?? 0,
            'memory_usage' => $scan_data['memory_usage'] ?? 0,
            'plugin_times' => $scan_data['plugin_times'] ?? array(),
            'hook_times' => $scan_data['hook_times'] ?? array(),
            'issues_found' => wp_json_encode($scan_data['issues'] ?? array())
        );

        update_option('wp_perf_baseline_scan', $baseline_data);

        $this->logger->info('Baseline scan set manually');

        return true;
    }

    /**
     * Get stored comparison history
     *
     * @param int $limit Number of comparisons to retrieve
     * @return array Comparison history
     */
    public function get_comparison_history($limit = 10) {
        $comparisons = get_option('wp_perf_scan_comparisons', array());
        return array_slice(array_reverse($comparisons), 0, $limit);
    }

    /**
     * Clear comparison history
     *
     * @return bool Success status
     */
    public function clear_comparison_history() {
        delete_option('wp_perf_scan_comparisons');
        $this->logger->info('Comparison history cleared');
        return true;
    }

    /**
     * Update regression thresholds
     *
     * @param array $new_thresholds New threshold values
     */
    public function update_thresholds($new_thresholds) {
        $this->thresholds = array_merge($this->thresholds, $new_thresholds);
        update_option('wp_perf_regression_thresholds', $this->thresholds);
        $this->logger->info('Regression thresholds updated', $new_thresholds);
    }

    /**
     * Get current thresholds
     *
     * @return array Current thresholds
     */
    public function get_thresholds() {
        return $this->thresholds;
    }
}