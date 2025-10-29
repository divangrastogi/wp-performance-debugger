<?php
/**
 * Budget Tracker class
 *
 * Performance budget enforcement and tracking
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Budget_Tracker class
 */
class Budget_Tracker {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Performance budgets
     *
     * @var array
     */
    private $budgets = array();

    /**
     * Budget violations
     *
     * @var array
     */
    private $violations = array();

    /**
     * Default Core Web Vitals budgets
     *
     * @var array
     */
    private $default_cwv_budgets = array(
        'lcp' => array(
            'good' => 2500, // 2.5 seconds
            'needs_improvement' => 4000 // 4 seconds
        ),
        'fid' => array(
            'good' => 100, // 100ms
            'needs_improvement' => 300 // 300ms
        ),
        'cls' => array(
            'good' => 0.1, // 0.1 cumulative layout shift
            'needs_improvement' => 0.25
        ),
        'fcp' => array(
            'good' => 1800, // 1.8 seconds
            'needs_improvement' => 3000 // 3 seconds
        ),
        'ttfb' => array(
            'good' => 800, // 800ms
            'needs_improvement' => 1800 // 1.8 seconds
        )
    );

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('budget-tracker');
        $this->load_budgets();
        $this->load_violations();

        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('wp_performance_debugger_scan_complete', array($this, 'check_budgets'), 10, 1);
        add_action('wp_performance_debugger_budget_violation', array($this, 'handle_violation'), 10, 2);
        add_filter('wp_performance_debugger_recommendations', array($this, 'add_budget_recommendations'), 10, 1);
        add_action('admin_init', array($this, 'register_settings'));
    }

    /**
     * Load performance budgets from options
     */
    private function load_budgets() {
        $default_budgets = array(
            'core_web_vitals' => $this->default_cwv_budgets,
            'performance' => array(
                'load_time' => 3000, // 3 seconds
                'memory_usage' => 67108864, // 64MB
                'query_count' => 50,
                'asset_size' => array(
                    'css' => 204800, // 200KB
                    'js' => 512000 // 500KB
                )
            ),
            'enforcement' => array(
                'strict_mode' => false,
                'block_deployment' => false,
                'alert_on_violation' => true
            )
        );

        $this->budgets = get_option('wp_performance_debugger_budgets', $default_budgets);
    }

    /**
     * Load budget violations history
     */
    private function load_violations() {
        $this->violations = get_option('wp_performance_debugger_budget_violations', array());
    }

    /**
     * Register settings
     */
    public function register_settings() {
        register_setting(
            'wp_performance_debugger_budgets',
            'wp_performance_debugger_budgets',
            array($this, 'sanitize_budget_settings')
        );
    }

    /**
     * Sanitize budget settings
     *
     * @param array $input Input data
     * @return array Sanitized data
     */
    public function sanitize_budget_settings($input) {
        $sanitized = array();

        if (isset($input['core_web_vitals'])) {
            $sanitized['core_web_vitals'] = array_map(function($metric) {
                return array_map('floatval', $metric);
            }, $input['core_web_vitals']);
        }

        if (isset($input['performance'])) {
            $sanitized['performance'] = array_map(function($value) {
                return is_array($value) ? array_map('intval', $value) : intval($value);
            }, $input['performance']);
        }

        if (isset($input['enforcement'])) {
            $sanitized['enforcement'] = array_map('boolval', $input['enforcement']);
        }

        return $sanitized;
    }

    /**
     * Check budgets against scan results
     *
     * @param array $results Scan results
     */
    public function check_budgets($results) {
        $this->logger->debug('Checking performance budgets');

        $violations_found = array();

        // Check Core Web Vitals
        if (isset($results['core_web_vitals'])) {
            $cwv_violations = $this->check_core_web_vitals_budget($results['core_web_vitals']);
            $violations_found = array_merge($violations_found, $cwv_violations);
        }

        // Check performance metrics
        $performance_violations = $this->check_performance_budget($results);
        $violations_found = array_merge($violations_found, $performance_violations);

        // Check asset sizes
        if (isset($results['assets'])) {
            $asset_violations = $this->check_asset_budget($results['assets']);
            $violations_found = array_merge($violations_found, $asset_violations);
        }

        // Process violations
        foreach ($violations_found as $violation) {
            $this->process_violation($violation);
        }

        if (!empty($violations_found)) {
            $this->logger->warning('Budget violations detected', array(
                'count' => count($violations_found),
                'violations' => array_column($violations_found, 'metric')
            ));
        }
    }

    /**
     * Check Core Web Vitals against budgets
     *
     * @param array $cwv_data Core Web Vitals data
     * @return array Violations found
     */
    private function check_core_web_vitals_budget($cwv_data) {
        $violations = array();
        $budgets = $this->budgets['core_web_vitals'] ?? array();

        foreach ($cwv_data as $metric => $value) {
            if (!isset($budgets[$metric])) {
                continue;
            }

            $budget = $budgets[$metric];
            $status = $this->get_metric_status($value, $budget);

            if ($status === 'poor') {
                $violations[] = array(
                    'type' => 'core_web_vitals',
                    'metric' => $metric,
                    'value' => $value,
                    'budget' => $budget,
                    'status' => $status,
                    'severity' => 'high'
                );
            }
        }

        return $violations;
    }

    /**
     * Check performance metrics against budgets
     *
     * @param array $results Scan results
     * @return array Violations found
     */
    private function check_performance_budget($results) {
        $violations = array();
        $budgets = $this->budgets['performance'] ?? array();

        $checks = array(
            'load_time' => $results['load_time'] ?? 0,
            'memory_usage' => $results['memory_usage'] ?? 0,
            'query_count' => $results['query_count'] ?? 0
        );

        foreach ($checks as $metric => $value) {
            if (!isset($budgets[$metric])) {
                continue;
            }

            if ($value > $budgets[$metric]) {
                $violations[] = array(
                    'type' => 'performance',
                    'metric' => $metric,
                    'value' => $value,
                    'budget' => $budgets[$metric],
                    'status' => 'exceeded',
                    'severity' => ($metric === 'load_time') ? 'high' : 'medium'
                );
            }
        }

        return $violations;
    }

    /**
     * Check asset sizes against budgets
     *
     * @param array $assets Asset data
     * @return array Violations found
     */
    private function check_asset_budget($assets) {
        $violations = array();
        $budgets = $this->budgets['performance']['asset_size'] ?? array();

        foreach ($assets as $type => $asset_list) {
            if (!isset($budgets[$type])) {
                continue;
            }

            $total_size = array_sum(array_column($asset_list, 'size'));

            if ($total_size > $budgets[$type]) {
                $violations[] = array(
                    'type' => 'assets',
                    'metric' => $type . '_size',
                    'value' => $total_size,
                    'budget' => $budgets[$type],
                    'status' => 'exceeded',
                    'severity' => 'medium'
                );
            }
        }

        return $violations;
    }

    /**
     * Get metric status based on value and budget
     *
     * @param float $value Metric value
     * @param array $budget Budget thresholds
     * @return string Status (good, needs_improvement, poor)
     */
    private function get_metric_status($value, $budget) {
        if ($value <= $budget['good']) {
            return 'good';
        } elseif ($value <= $budget['needs_improvement']) {
            return 'needs_improvement';
        } else {
            return 'poor';
        }
    }

    /**
     * Process a budget violation
     *
     * @param array $violation Violation data
     */
    private function process_violation($violation) {
        // Store violation
        $this->store_violation($violation);

        // Trigger violation action
        do_action('wp_performance_debugger_budget_violation', $violation['type'], $violation);

        // Handle enforcement
        $this->handle_enforcement($violation);

        // Log violation
        $this->logger->warning('Budget violation', array(
            'metric' => $violation['metric'],
            'value' => $violation['value'],
            'budget' => $violation['budget'],
            'severity' => $violation['severity']
        ));
    }

    /**
     * Handle enforcement actions for violations
     *
     * @param array $violation Violation data
     */
    private function handle_enforcement($violation) {
        $enforcement = $this->budgets['enforcement'] ?? array();

        if ($enforcement['alert_on_violation']) {
            // Trigger alert
            do_action('wp_performance_debugger_error_detected', 'budget_violation', $violation);
        }

        if ($enforcement['strict_mode'] && $violation['severity'] === 'high') {
            // In strict mode, log as error for high-severity violations
            $this->logger->error('Budget violation in strict mode', array(
                'metric' => $violation['metric'],
                'severity' => $violation['severity']
            ));
        }

        // Note: block_deployment would be handled by CI/CD integration
        // This is just for logging/monitoring within WordPress
    }

    /**
     * Store violation in history
     *
     * @param array $violation Violation data
     */
    private function store_violation($violation) {
        $violation['timestamp'] = current_time('timestamp');
        $violation['id'] = uniqid('violation_', true);

        $this->violations[] = $violation;

        // Keep only last 200 violations
        if (count($this->violations) > 200) {
            $this->violations = array_slice($this->violations, -200);
        }

        update_option('wp_performance_debugger_budget_violations', $this->violations);
    }

    /**
     * Handle violation action
     *
     * @param string $type Violation type
     * @param array $violation Violation data
     */
    public function handle_violation($type, $violation) {
        // Additional handling can be added here
        // For example, sending specific notifications or taking corrective actions
    }

    /**
     * Add budget-based recommendations
     *
     * @param array $recommendations Existing recommendations
     * @return array Modified recommendations
     */
    public function add_budget_recommendations($recommendations) {
        $recent_violations = $this->get_recent_violations(10);

        foreach ($recent_violations as $violation) {
            $recommendation = $this->generate_budget_recommendation($violation);
            if ($recommendation) {
                $recommendations[] = $recommendation;
            }
        }

        return $recommendations;
    }

    /**
     * Generate recommendation for budget violation
     *
     * @param array $violation Violation data
     * @return array|null Recommendation data
     */
    private function generate_budget_recommendation($violation) {
        $recommendations = array(
            'load_time' => array(
                'title' => __('Optimize Page Load Time', 'wp-performance-debugger'),
                'description' => __('Your page load time exceeds the performance budget. Consider implementing caching, optimizing images, and minimizing render-blocking resources.', 'wp-performance-debugger'),
                'priority' => 'high'
            ),
            'memory_usage' => array(
                'title' => __('Reduce Memory Usage', 'wp-performance-debugger'),
                'description' => __('Memory usage is above budget. Review plugins for memory leaks and optimize database queries.', 'wp-performance-debugger'),
                'priority' => 'medium'
            ),
            'query_count' => array(
                'title' => __('Optimize Database Queries', 'wp-performance-debugger'),
                'description' => __('Too many database queries detected. Consider implementing query caching and optimizing slow queries.', 'wp-performance-debugger'),
                'priority' => 'medium'
            ),
            'lcp' => array(
                'title' => __('Improve Largest Contentful Paint', 'wp-performance-debugger'),
                'description' => __('LCP is too slow. Optimize the loading of your largest content element, such as hero images or main content.', 'wp-performance-debugger'),
                'priority' => 'high'
            ),
            'cls' => array(
                'title' => __('Fix Layout Shifts', 'wp-performance-debugger'),
                'description' => __('Cumulative Layout Shift is too high. Ensure images have dimensions and avoid inserting content above existing content.', 'wp-performance-debugger'),
                'priority' => 'high'
            )
        );

        return $recommendations[$violation['metric']] ?? null;
    }

    /**
     * Get recent violations
     *
     * @param int $limit Number of violations to return
     * @return array Recent violations
     */
    public function get_recent_violations($limit = 20) {
        return array_slice(array_reverse($this->violations), 0, $limit);
    }

    /**
     * Get budget status summary
     *
     * @return array Budget status
     */
    public function get_budget_status() {
        $recent_violations = $this->get_recent_violations(50);
        $violation_counts = array_count_values(array_column($recent_violations, 'metric'));

        $status = array(
            'total_violations' => count($recent_violations),
            'violations_by_metric' => $violation_counts,
            'budgets' => $this->budgets,
            'enforcement_enabled' => $this->budgets['enforcement'] ?? array()
        );

        return $status;
    }

    /**
     * Update budgets
     *
     * @param array $new_budgets New budget values
     * @return bool Success status
     */
    public function update_budgets($new_budgets) {
        $this->budgets = array_merge($this->budgets, $new_budgets);
        update_option('wp_performance_debugger_budgets', $this->budgets);
        $this->logger->info('Performance budgets updated', array('budgets' => $new_budgets));
        return true;
    }

    /**
     * Get current budgets
     *
     * @return array Current budgets
     */
    public function get_budgets() {
        return $this->budgets;
    }

    /**
     * Reset budgets to defaults
     *
     * @return bool Success status
     */
    public function reset_budgets() {
        delete_option('wp_performance_debugger_budgets');
        $this->load_budgets();
        $this->logger->info('Budgets reset to defaults');
        return true;
    }

    /**
     * Export budget configuration
     *
     * @return string JSON encoded budget config
     */
    public function export_budgets() {
        return wp_json_encode($this->budgets, JSON_PRETTY_PRINT);
    }

    /**
     * Import budget configuration
     *
     * @param string $budget_json JSON encoded budget config
     * @return bool Success status
     */
    public function import_budgets($budget_json) {
        $imported_budgets = json_decode($budget_json, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->logger->error('Invalid budget JSON', array('error' => json_last_error_msg()));
            return false;
        }

        $this->update_budgets($imported_budgets);
        $this->logger->info('Budgets imported successfully');
        return true;
    }
}