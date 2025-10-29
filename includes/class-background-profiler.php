<?php
/**
 * Background Profiler class
 *
 * Handles scheduled scans and performance baselines for ongoing monitoring
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Background_Profiler class
 */
class Background_Profiler {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Performance Analyzer instance
     *
     * @var Performance_Analyzer
     */
    private $analyzer;

    /**
     * Cron hook name
     *
     * @var string
     */
    private $cron_hook = 'wp_performance_debugger_scheduled_scan';

    /**
     * Baseline data
     *
     * @var array
     */
    private $baseline_data = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('background-profiler');
        $this->analyzer = new Performance_Analyzer();

        $this->init_hooks();
        $this->load_baseline_data();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('init', array($this, 'schedule_cron_events'));
        add_action($this->cron_hook, array($this, 'run_scheduled_scan'));
        add_action('wp_performance_debugger_baseline_update', array($this, 'update_baseline'));
        add_filter('cron_schedules', array($this, 'add_cron_schedules'));
    }

    /**
     * Schedule cron events
     */
    public function schedule_cron_events() {
        if (!wp_next_scheduled($this->cron_hook)) {
            $frequency = get_option('wp_performance_debugger_scan_frequency', 'daily');
            wp_schedule_event(time(), $frequency, $this->cron_hook);
            $this->logger->info('Scheduled performance scan', array('frequency' => $frequency));
        }
    }

    /**
     * Add custom cron schedules
     *
     * @param array $schedules Existing schedules
     * @return array Modified schedules
     */
    public function add_cron_schedules($schedules) {
        $schedules['weekly'] = array(
            'interval' => 604800, // 7 days
            'display' => __('Once Weekly', 'wp-performance-debugger')
        );
        $schedules['monthly'] = array(
            'interval' => 2592000, // 30 days
            'display' => __('Once Monthly', 'wp-performance-debugger')
        );
        return $schedules;
    }

    /**
     * Run scheduled performance scan
     */
    public function run_scheduled_scan() {
        $this->logger->info('Starting scheduled performance scan');

        try {
            // Run full performance analysis
            $results = $this->analyzer->run_full_analysis();

            // Compare with baseline
            $comparison = $this->compare_with_baseline($results);

            // Log significant changes
            $this->log_performance_changes($comparison);

            // Store results
            $this->store_scan_results($results);

            $this->logger->info('Scheduled performance scan completed', array(
                'issues_found' => count($results['issues'] ?? array())
            ));

        } catch (Exception $e) {
            $this->logger->error('Scheduled scan failed', array(
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ));
        }
    }

    /**
     * Update performance baseline
     */
    public function update_baseline() {
        $this->logger->info('Updating performance baseline');

        try {
            // Run analysis multiple times for stable baseline
            $samples = array();
            for ($i = 0; $i < 3; $i++) {
                $samples[] = $this->analyzer->run_quick_analysis();
                sleep(1); // Brief pause between samples
            }

            // Calculate averages
            $baseline = $this->calculate_baseline_averages($samples);

            // Store baseline
            update_option('wp_performance_debugger_baseline', $baseline);
            $this->baseline_data = $baseline;

            $this->logger->info('Performance baseline updated', array(
                'avg_load_time' => $baseline['avg_load_time'] ?? 0,
                'avg_query_count' => $baseline['avg_query_count'] ?? 0,
                'avg_memory_usage' => $baseline['avg_memory_usage'] ?? 0
            ));

        } catch (Exception $e) {
            $this->logger->error('Baseline update failed', array(
                'error' => $e->getMessage()
            ));
        }
    }

    /**
     * Load baseline data from options
     */
    private function load_baseline_data() {
        $this->baseline_data = get_option('wp_performance_debugger_baseline', array());
    }

    /**
     * Compare current results with baseline
     *
     * @param array $current_results Current scan results
     * @return array Comparison data
     */
    private function compare_with_baseline($current_results) {
        if (empty($this->baseline_data)) {
            return array('baseline_missing' => true);
        }

        $comparison = array(
            'load_time_diff' => ($current_results['load_time'] ?? 0) - ($this->baseline_data['avg_load_time'] ?? 0),
            'query_count_diff' => ($current_results['query_count'] ?? 0) - ($this->baseline_data['avg_query_count'] ?? 0),
            'memory_diff' => ($current_results['memory_usage'] ?? 0) - ($this->baseline_data['avg_memory_usage'] ?? 0),
            'issues_new' => array_diff($current_results['issues'] ?? array(), $this->baseline_data['issues'] ?? array()),
            'issues_resolved' => array_diff($this->baseline_data['issues'] ?? array(), $current_results['issues'] ?? array())
        );

        return $comparison;
    }

    /**
     * Log significant performance changes
     *
     * @param array $comparison Comparison data
     */
    private function log_performance_changes($comparison) {
        $thresholds = get_option('wp_performance_debugger_alert_thresholds', array(
            'load_time_increase' => 0.5, // 500ms increase
            'query_count_increase' => 10,
            'memory_increase' => 10485760 // 10MB
        ));

        if (abs($comparison['load_time_diff'] ?? 0) > $thresholds['load_time_increase']) {
            $level = ($comparison['load_time_diff'] > 0) ? 'warning' : 'info';
            $this->logger->$level('Load time change detected', array(
                'difference' => $comparison['load_time_diff'],
                'baseline' => $this->baseline_data['avg_load_time'] ?? 0
            ));
        }

        if (abs($comparison['query_count_diff'] ?? 0) > $thresholds['query_count_increase']) {
            $level = ($comparison['query_count_diff'] > 0) ? 'warning' : 'info';
            $this->logger->$level('Query count change detected', array(
                'difference' => $comparison['query_count_diff'],
                'baseline' => $this->baseline_data['avg_query_count'] ?? 0
            ));
        }

        if (!empty($comparison['issues_new'])) {
            $this->logger->warning('New performance issues detected', array(
                'issues' => $comparison['issues_new']
            ));
        }

        if (!empty($comparison['issues_resolved'])) {
            $this->logger->info('Performance issues resolved', array(
                'issues' => $comparison['issues_resolved']
            ));
        }
    }

    /**
     * Calculate baseline averages from samples
     *
     * @param array $samples Sample data
     * @return array Baseline averages
     */
    private function calculate_baseline_averages($samples) {
        if (empty($samples)) {
            return array();
        }

        $totals = array(
            'load_time' => 0,
            'query_count' => 0,
            'memory_usage' => 0,
            'issues' => array()
        );

        $count = count($samples);

        foreach ($samples as $sample) {
            $totals['load_time'] += $sample['load_time'] ?? 0;
            $totals['query_count'] += $sample['query_count'] ?? 0;
            $totals['memory_usage'] += $sample['memory_usage'] ?? 0;
            $totals['issues'] = array_merge($totals['issues'], $sample['issues'] ?? array());
        }

        return array(
            'avg_load_time' => $totals['load_time'] / $count,
            'avg_query_count' => $totals['query_count'] / $count,
            'avg_memory_usage' => $totals['memory_usage'] / $count,
            'issues' => array_unique($totals['issues']),
            'last_updated' => current_time('timestamp')
        );
    }

    /**
     * Store scan results in database
     *
     * @param array $results Scan results
     */
    private function store_scan_results($results) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'performance_logs';

        $wpdb->insert(
            $table_name,
            array(
                'page_url' => home_url('/'), // Scheduled scan for home page
                'load_time' => $results['load_time'] ?? 0,
                'query_count' => $results['query_count'] ?? 0,
                'query_time' => $results['query_time'] ?? 0,
                'memory_usage' => $results['memory_usage'] ?? 0,
                'issues_found' => wp_json_encode($results['issues'] ?? array()),
                'scan_date' => current_time('mysql')
            ),
            array('%s', '%f', '%d', '%f', '%d', '%s', '%s')
        );

        // Clean up old logs
        $this->cleanup_old_logs();
    }

    /**
     * Clean up old performance logs
     */
    private function cleanup_old_logs() {
        global $wpdb;

        $retention_days = get_option('wp_performance_debugger_log_retention_days', 30);
        $table_name = $wpdb->prefix . 'performance_logs';

        $wpdb->query($wpdb->prepare(
            "DELETE FROM $table_name WHERE scan_date < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $retention_days
        ));
    }

    /**
     * Get baseline data
     *
     * @return array Baseline data
     */
    public function get_baseline() {
        return $this->baseline_data;
    }

    /**
     * Manually trigger baseline update
     *
     * @return bool Success status
     */
    public function trigger_baseline_update() {
        do_action('wp_performance_debugger_baseline_update');
        return true;
    }

    /**
     * Get scheduled scan status
     *
     * @return array Status information
     */
    public function get_scan_status() {
        $next_scheduled = wp_next_scheduled($this->cron_hook);
        $frequency = get_option('wp_performance_debugger_scan_frequency', 'daily');

        return array(
            'next_scan' => $next_scheduled ? date('Y-m-d H:i:s', $next_scheduled) : null,
            'frequency' => $frequency,
            'is_scheduled' => !empty($next_scheduled)
        );
    }
}