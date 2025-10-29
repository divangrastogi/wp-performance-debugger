<?php
/**
 * Performance Manager class
 *
 * Central coordinator for all diagnostic components
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Performance_Manager class
 */
class Performance_Manager {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Diagnostic components
     *
     * @var array
     */
    private $components = array();

    /**
     * Component classes to load
     *
     * @var array
     */
    private $component_classes = array(
        'root_cause_analyzer' => 'Root_Cause_Analyzer',
        'performance_logger' => 'Performance_Logger',
        'execution_trace' => 'Execution_Trace',
        'component_profiler' => 'Component_Profiler',
        'lifecycle_breakdown' => 'Lifecycle_Breakdown',
        'differential_scanner' => 'Differential_Scanner',
        'test_simulator' => 'Test_Simulator',
        'heatmap_generator' => 'Heatmap_Generator',
        'dependency_analyzer' => 'Dependency_Analyzer',
        'recommendation_engine' => 'Recommendation_Engine',
        'frontend_metrics' => 'Frontend_Metrics',
        'conflict_detector' => 'Conflict_Detector',
        'background_profiler' => 'Background_Profiler',
        'alert_engine' => 'Alert_Engine',
        'budget_tracker' => 'Budget_Tracker'
    );

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('performance-manager');
        $this->load_components();
        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('wp_performance_debugger_scan_requested', array($this, 'run_full_diagnostic'), 10, 1);
        add_action('wp_performance_debugger_quick_scan', array($this, 'run_quick_diagnostic'), 10, 1);
        add_action('wp_performance_debugger_component_scan', array($this, 'run_component_scan'), 10, 2);
        add_filter('wp_performance_debugger_diagnostic_results', array($this, 'aggregate_results'), 10, 1);
    }

    /**
     * Load all diagnostic components
     */
    private function load_components() {
        $this->logger->info('Loading diagnostic components');

        foreach ($this->component_classes as $key => $class_name) {
            try {
                $file_path = WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-' . str_replace('_', '-', $key) . '.php';

                if (file_exists($file_path)) {
                    require_once $file_path;

                    if (class_exists($class_name)) {
                        $this->components[$key] = new $class_name();
                        $this->logger->debug('Component loaded', array('component' => $key));
                    } else {
                        $this->logger->warning('Component class not found', array('component' => $key, 'class' => $class_name));
                    }
                } else {
                    $this->logger->warning('Component file not found', array('component' => $key, 'file' => $file_path));
                }

            } catch (Exception $e) {
                $this->logger->error('Failed to load component', array(
                    'component' => $key,
                    'error' => $e->getMessage()
                ));
            }
        }

        $loaded_count = count($this->components);
        $this->logger->info('Components loaded', array('count' => $loaded_count));
    }

    /**
     * Run full diagnostic scan
     *
     * @param array $options Scan options
     * @return array Diagnostic results
     */
    public function run_full_diagnostic($options = array()) {
        $this->logger->info('Starting full diagnostic scan', array('options' => $options));

        $start_time = microtime(true);
        $results = array(
            'scan_type' => 'full',
            'timestamp' => current_time('timestamp'),
            'components' => array(),
            'summary' => array(),
            'recommendations' => array(),
            'issues' => array()
        );

        // Run each component's diagnostic
        foreach ($this->components as $key => $component) {
            if (method_exists($component, 'run_diagnostic')) {
                try {
                    $component_start = microtime(true);
                    $component_results = $component->run_diagnostic($options);
                    $component_time = microtime(true) - $component_start;

                    $results['components'][$key] = array(
                        'results' => $component_results,
                        'execution_time' => $component_time,
                        'status' => 'completed'
                    );

                    // Aggregate issues
                    if (isset($component_results['issues']) && is_array($component_results['issues'])) {
                        $results['issues'] = array_merge($results['issues'], $component_results['issues']);
                    }

                } catch (Exception $e) {
                    $results['components'][$key] = array(
                        'error' => $e->getMessage(),
                        'status' => 'failed'
                    );

                    $this->logger->error('Component diagnostic failed', array(
                        'component' => $key,
                        'error' => $e->getMessage()
                    ));
                }
            }
        }

        // Generate summary
        $results['summary'] = $this->generate_summary($results);

        // Collect recommendations
        $results['recommendations'] = $this->collect_recommendations($results);

        $total_time = microtime(true) - $start_time;
        $results['execution_time'] = $total_time;

        $this->logger->info('Full diagnostic scan completed', array(
            'execution_time' => $total_time,
            'issues_found' => count($results['issues'])
        ));

        // Apply results filter
        $results = apply_filters('wp_performance_debugger_diagnostic_results', $results);

        // Trigger completion action
        do_action('wp_performance_debugger_scan_complete', $results);

        return $results;
    }

    /**
     * Run quick diagnostic scan
     *
     * @param array $options Scan options
     * @return array Quick scan results
     */
    public function run_quick_diagnostic($options = array()) {
        $this->logger->info('Starting quick diagnostic scan');

        $results = array(
            'scan_type' => 'quick',
            'timestamp' => current_time('timestamp'),
            'components' => array()
        );

        // Run only essential components for quick scan
        $quick_components = array('performance_logger', 'root_cause_analyzer', 'conflict_detector');

        foreach ($quick_components as $key) {
            if (isset($this->components[$key]) && method_exists($this->components[$key], 'run_quick_check')) {
                try {
                    $results['components'][$key] = $this->components[$key]->run_quick_check($options);
                } catch (Exception $e) {
                    $results['components'][$key] = array('error' => $e->getMessage());
                }
            }
        }

        // Generate basic summary
        $results['summary'] = $this->generate_quick_summary($results);

        do_action('wp_performance_debugger_quick_scan_complete', $results);

        return $results;
    }

    /**
     * Run diagnostic on specific component
     *
     * @param string $component_key Component key
     * @param array $options Scan options
     * @return array Component results
     */
    public function run_component_scan($component_key, $options = array()) {
        if (!isset($this->components[$component_key])) {
            return array('error' => 'Component not found: ' . $component_key);
        }

        $component = $this->components[$component_key];

        if (!method_exists($component, 'run_diagnostic')) {
            return array('error' => 'Component does not support diagnostic: ' . $component_key);
        }

        $this->logger->info('Running component scan', array('component' => $component_key));

        try {
            $results = $component->run_diagnostic($options);
            do_action('wp_performance_debugger_component_scan_complete', $component_key, $results);
            return $results;
        } catch (Exception $e) {
            $this->logger->error('Component scan failed', array(
                'component' => $component_key,
                'error' => $e->getMessage()
            ));
            return array('error' => $e->getMessage());
        }
    }

    /**
     * Generate summary from full diagnostic results
     *
     * @param array $results Full results
     * @return array Summary data
     */
    private function generate_summary($results) {
        $summary = array(
            'total_issues' => count($results['issues']),
            'components_scanned' => count($results['components']),
            'components_completed' => 0,
            'components_failed' => 0,
            'severity_breakdown' => array(
                'critical' => 0,
                'high' => 0,
                'medium' => 0,
                'low' => 0
            ),
            'performance_score' => 0
        );

        foreach ($results['components'] as $component_results) {
            if (isset($component_results['status'])) {
                if ($component_results['status'] === 'completed') {
                    $summary['components_completed']++;
                } elseif ($component_results['status'] === 'failed') {
                    $summary['components_failed']++;
                }
            }
        }

        // Calculate severity breakdown
        foreach ($results['issues'] as $issue) {
            $severity = $issue['severity'] ?? 'medium';
            if (isset($summary['severity_breakdown'][$severity])) {
                $summary['severity_breakdown'][$severity]++;
            }
        }

        // Calculate performance score (basic implementation)
        $summary['performance_score'] = $this->calculate_performance_score($results);

        return $summary;
    }

    /**
     * Generate summary for quick scan
     *
     * @param array $results Quick scan results
     * @return array Summary data
     */
    private function generate_quick_summary($results) {
        return array(
            'components_scanned' => count($results['components']),
            'scan_type' => 'quick',
            'timestamp' => $results['timestamp']
        );
    }

    /**
     * Calculate performance score
     *
     * @param array $results Diagnostic results
     * @return int Performance score (0-100)
     */
    private function calculate_performance_score($results) {
        $score = 100;

        // Deduct points for issues
        $issue_deductions = array(
            'critical' => 20,
            'high' => 10,
            'medium' => 5,
            'low' => 2
        );

        foreach ($results['issues'] as $issue) {
            $severity = $issue['severity'] ?? 'medium';
            $deduction = $issue_deductions[$severity] ?? 5;
            $score -= $deduction;
        }

        // Deduct for failed components
        if (isset($results['summary']['components_failed'])) {
            $score -= ($results['summary']['components_failed'] * 5);
        }

        return max(0, $score);
    }

    /**
     * Collect recommendations from all components
     *
     * @param array $results Diagnostic results
     * @return array Recommendations
     */
    private function collect_recommendations($results) {
        $recommendations = array();

        // Get recommendations from components
        foreach ($this->components as $key => $component) {
            if (method_exists($component, 'get_recommendations')) {
                try {
                    $component_recs = $component->get_recommendations($results);
                    if (is_array($component_recs)) {
                        $recommendations = array_merge($recommendations, $component_recs);
                    }
                } catch (Exception $e) {
                    $this->logger->debug('Failed to get recommendations from component', array(
                        'component' => $key,
                        'error' => $e->getMessage()
                    ));
                }
            }
        }

        // Apply recommendations filter
        $recommendations = apply_filters('wp_performance_debugger_recommendations', $recommendations, $results);

        // Sort by priority
        usort($recommendations, function($a, $b) {
            $priority_order = array('critical' => 4, 'high' => 3, 'medium' => 2, 'low' => 1);
            $a_priority = $priority_order[$a['priority'] ?? 'medium'] ?? 2;
            $b_priority = $priority_order[$b['priority'] ?? 'medium'] ?? 2;
            return $b_priority - $a_priority;
        });

        return $recommendations;
    }

    /**
     * Aggregate results from multiple sources
     *
     * @param array $results Results to aggregate
     * @return array Aggregated results
     */
    public function aggregate_results($results) {
        // Additional aggregation logic can be added here
        // For example, combining similar issues, calculating trends, etc.

        return $results;
    }

    /**
     * Get component instance
     *
     * @param string $component_key Component key
     * @return object|null Component instance
     */
    public function get_component($component_key) {
        return $this->components[$component_key] ?? null;
    }

    /**
     * Get all loaded components
     *
     * @return array Components array
     */
    public function get_components() {
        return $this->components;
    }

    /**
     * Check if component is loaded
     *
     * @param string $component_key Component key
     * @return bool True if loaded
     */
    public function has_component($component_key) {
        return isset($this->components[$component_key]);
    }

    /**
     * Get diagnostic status
     *
     * @return array Status information
     */
    public function get_status() {
        $status = array(
            'components_loaded' => count($this->components),
            'components_expected' => count($this->component_classes),
            'loaded_components' => array_keys($this->components),
            'missing_components' => array_diff(array_keys($this->component_classes), array_keys($this->components))
        );

        return $status;
    }

    /**
     * Run maintenance tasks
     */
    public function run_maintenance() {
        $this->logger->info('Running maintenance tasks');

        // Clean up old logs
        if ($this->has_component('performance_logger')) {
            $this->components['performance_logger']->cleanup_old_logs();
        }

        // Update baselines if needed
        if ($this->has_component('background_profiler')) {
            $baseline_age = get_option('wp_performance_debugger_baseline_last_update', 0);
            $one_week = 7 * 24 * 60 * 60;

            if (current_time('timestamp') - $baseline_age > $one_week) {
                $this->components['background_profiler']->trigger_baseline_update();
            }
        }

        $this->logger->info('Maintenance tasks completed');
    }

    /**
     * Export diagnostic configuration
     *
     * @return array Configuration data
     */
    public function export_configuration() {
        $config = array(
            'version' => WP_PERFORMANCE_DEBUGGER_VERSION,
            'components' => array_keys($this->components),
            'settings' => array(
                'budgets' => get_option('wp_performance_debugger_budgets', array()),
                'alert_thresholds' => get_option('wp_performance_debugger_alert_thresholds', array()),
                'scan_frequency' => get_option('wp_performance_debugger_scan_frequency', 'daily'),
                'notifications' => get_option('wp_performance_debugger_notifications', array())
            ),
            'exported_at' => current_time('timestamp')
        );

        return $config;
    }

    /**
     * Import diagnostic configuration
     *
     * @param array $config Configuration data
     * @return bool Success status
     */
    public function import_configuration($config) {
        if (!is_array($config) || !isset($config['settings'])) {
            return false;
        }

        try {
            // Import settings
            if (isset($config['settings']['budgets'])) {
                update_option('wp_performance_debugger_budgets', $config['settings']['budgets']);
            }

            if (isset($config['settings']['alert_thresholds'])) {
                update_option('wp_performance_debugger_alert_thresholds', $config['settings']['alert_thresholds']);
            }

            if (isset($config['settings']['scan_frequency'])) {
                update_option('wp_performance_debugger_scan_frequency', $config['settings']['scan_frequency']);
            }

            if (isset($config['settings']['notifications'])) {
                update_option('wp_performance_debugger_notifications', $config['settings']['notifications']);
            }

            $this->logger->info('Configuration imported successfully');
            return true;

        } catch (Exception $e) {
            $this->logger->error('Configuration import failed', array('error' => $e->getMessage()));
            return false;
        }
    }
}