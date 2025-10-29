<?php
/**
 * Test Simulator class
 *
 * Simulate user roles/pages for custom test scenarios
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Test_Simulator class
 */
class Test_Simulator {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Performance analyzer instance
     *
     * @var Performance_Analyzer
     */
    private $analyzer;

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('test-simulator');
        $this->analyzer = new Performance_Analyzer();
        $this->logger->info('Test Simulator initialized');
    }

    /**
     * Run performance test under simulated conditions
     *
     * @param array $simulation_config Simulation configuration
     * @return array Test results
     */
    public function run_simulation($simulation_config) {
        $this->logger->info('Starting performance simulation', $simulation_config);

        $results = array(
            'simulation_id' => uniqid('sim_', true),
            'config' => $simulation_config,
            'results' => array(),
            'started_at' => current_time('mysql')
        );

        try {
            // Set up simulation environment
            $this->setup_simulation_environment($simulation_config);

            // Run the actual performance test
            $test_results = $this->execute_performance_test($simulation_config);

            $results['results'] = $test_results;
            $results['status'] = 'completed';
            $results['completed_at'] = current_time('mysql');

            // Store simulation results
            $this->store_simulation_results($results);

            $this->logger->info('Simulation completed successfully', array(
                'simulation_id' => $results['simulation_id'],
                'load_time' => $test_results['load_time'] ?? 0
            ));

        } catch (Exception $e) {
            $results['status'] = 'failed';
            $results['error'] = $e->getMessage();
            $results['completed_at'] = current_time('mysql');

            $this->logger->error('Simulation failed', array(
                'simulation_id' => $results['simulation_id'],
                'error' => $e->getMessage()
            ));
        } finally {
            // Clean up simulation environment
            $this->cleanup_simulation_environment();
        }

        return $results;
    }

    /**
     * Set up simulation environment
     *
     * @param array $config Simulation configuration
     */
    private function setup_simulation_environment($config) {
        // Simulate user role
        if (isset($config['user_role'])) {
            $this->simulate_user_role($config['user_role']);
        }

        // Simulate user capabilities
        if (isset($config['user_capabilities'])) {
            $this->simulate_user_capabilities($config['user_capabilities']);
        }

        // Simulate request parameters
        if (isset($config['request_params'])) {
            $this->simulate_request_parameters($config['request_params']);
        }

        // Simulate server load
        if (isset($config['server_load'])) {
            $this->simulate_server_load($config['server_load']);
        }

        // Simulate cache state
        if (isset($config['cache_state'])) {
            $this->simulate_cache_state($config['cache_state']);
        }

        $this->logger->debug('Simulation environment set up', $config);
    }

    /**
     * Simulate user role
     *
     * @param string $role User role to simulate
     */
    private function simulate_user_role($role) {
        // Create a temporary user with the specified role
        $temp_user_id = $this->create_temp_user($role);

        // Switch to that user
        wp_set_current_user($temp_user_id);

        $this->logger->debug('User role simulated', array('role' => $role, 'user_id' => $temp_user_id));
    }

    /**
     * Simulate user capabilities
     *
     * @param array $capabilities Capabilities to simulate
     */
    private function simulate_user_capabilities($capabilities) {
        $current_user = wp_get_current_user();

        foreach ($capabilities as $cap => $grant) {
            if ($grant) {
                $current_user->add_cap($cap);
            } else {
                $current_user->remove_cap($cap);
            }
        }

        $this->logger->debug('User capabilities simulated', $capabilities);
    }

    /**
     * Simulate request parameters
     *
     * @param array $params Request parameters to simulate
     */
    private function simulate_request_parameters($params) {
        // Simulate GET parameters
        if (isset($params['get'])) {
            foreach ($params['get'] as $key => $value) {
                $_GET[$key] = $value;
            }
        }

        // Simulate POST parameters
        if (isset($params['post'])) {
            foreach ($params['post'] as $key => $value) {
                $_POST[$key] = $value;
            }
        }

        // Simulate query vars
        if (isset($params['query_vars'])) {
            global $wp_query;
            foreach ($params['query_vars'] as $key => $value) {
                $wp_query->set($key, $value);
            }
        }

        $this->logger->debug('Request parameters simulated', $params);
    }

    /**
     * Simulate server load
     *
     * @param string $load_level Load level (low, medium, high)
     */
    private function simulate_server_load($load_level) {
        // This is a simplified simulation - in practice, you'd use tools like siege or ab
        switch ($load_level) {
            case 'low':
                // Normal operation
                break;

            case 'medium':
                // Add some artificial delay
                usleep(50000); // 50ms delay
                break;

            case 'high':
                // Add more artificial delay
                usleep(200000); // 200ms delay
                break;
        }

        $this->logger->debug('Server load simulated', array('level' => $load_level));
    }

    /**
     * Simulate cache state
     *
     * @param string $cache_state Cache state (warm, cold, disabled)
     */
    private function simulate_cache_state($cache_state) {
        switch ($cache_state) {
            case 'warm':
                // Ensure caches are populated (default state)
                break;

            case 'cold':
                // Clear various caches
                wp_cache_flush();
                delete_transient('wp_perf_last_scan');
                break;

            case 'disabled':
                // Disable object cache temporarily
                if (function_exists('wp_cache_disable')) {
                    wp_cache_disable();
                }
                break;
        }

        $this->logger->debug('Cache state simulated', array('state' => $cache_state));
    }

    /**
     * Execute performance test
     *
     * @param array $config Test configuration
     * @return array Test results
     */
    private function execute_performance_test($config) {
        $url = $config['url'] ?? home_url('/');
        $method = $config['method'] ?? 'GET';

        $this->logger->debug('Executing performance test', array('url' => $url, 'method' => $method));

        // Start timing
        $start_time = microtime(true);
        $start_memory = memory_get_usage();

        // Make the request
        $response = $this->make_test_request($url, $method, $config);

        // End timing
        $end_time = microtime(true);
        $end_memory = memory_get_usage();

        $load_time = ($end_time - $start_time) * 1000; // Convert to milliseconds
        $memory_used = $end_memory - $start_memory;

        // Analyze the response
        $analysis = $this->analyzer->analyze_response($response, $load_time);

        $results = array(
            'url' => $url,
            'method' => $method,
            'load_time' => round($load_time, 2),
            'memory_used' => $memory_used,
            'response_code' => $response['response']['code'] ?? 0,
            'response_size' => strlen($response['body'] ?? ''),
            'analysis' => $analysis
        );

        return $results;
    }

    /**
     * Make test request
     *
     * @param string $url Request URL
     * @param string $method HTTP method
     * @param array $config Request configuration
     * @return array Response data
     */
    private function make_test_request($url, $method, $config) {
        $args = array(
            'method' => $method,
            'timeout' => 30,
            'redirection' => 5,
            'httpversion' => '1.1',
            'user-agent' => 'WP Performance Debugger Test Simulator',
            'blocking' => true,
            'headers' => array(),
            'cookies' => array(),
            'body' => null,
            'compress' => false,
            'decompress' => true,
            'sslverify' => false,
            'stream' => false,
            'filename' => null
        );

        // Add custom headers if specified
        if (isset($config['headers'])) {
            $args['headers'] = array_merge($args['headers'], $config['headers']);
        }

        // Add request body for POST requests
        if ($method === 'POST' && isset($config['body'])) {
            $args['body'] = $config['body'];
        }

        // Add cookies if specified
        if (isset($config['cookies'])) {
            $args['cookies'] = $config['cookies'];
        }

        // Make the request
        $response = wp_remote_request($url, $args);

        // Handle errors
        if (is_wp_error($response)) {
            throw new Exception('Request failed: ' . $response->get_error_message());
        }

        return $response;
    }

    /**
     * Clean up simulation environment
     */
    private function cleanup_simulation_environment() {
        // Restore original user if changed
        if (isset($this->original_user_id)) {
            wp_set_current_user($this->original_user_id);
            unset($this->original_user_id);
        }

        // Clear simulated request parameters
        if (isset($_GET['simulated'])) {
            unset($_GET['simulated']);
        }

        $this->logger->debug('Simulation environment cleaned up');
    }

    /**
     * Create temporary user for role simulation
     *
     * @param string $role User role
     * @return int User ID
     */
    private function create_temp_user($role) {
        // Store original user
        $this->original_user_id = get_current_user_id();

        // Check if we already have a test user for this role
        $test_user_login = 'wp_perf_test_' . $role;
        $test_user = get_user_by('login', $test_user_login);

        if (!$test_user) {
            // Create new test user
            $user_id = wp_create_user($test_user_login, wp_generate_password(), $test_user_login . '@example.com');

            if (is_wp_error($user_id)) {
                throw new Exception('Failed to create test user: ' . $user_id->get_error_message());
            }

            $test_user = get_user_by('ID', $user_id);
            $test_user->set_role($role);

            // Mark as test user
            update_user_meta($user_id, 'wp_perf_test_user', true);
        }

        return $test_user->ID;
    }

    /**
     * Store simulation results
     *
     * @param array $results Simulation results
     */
    private function store_simulation_results($results) {
        $simulations = get_option('wp_perf_simulations', array());
        $simulations[] = $results;

        // Keep only last 20 simulations
        if (count($simulations) > 20) {
            $simulations = array_slice($simulations, -20);
        }

        update_option('wp_perf_simulations', $simulations);
    }

    /**
     * Get simulation history
     *
     * @param int $limit Number of simulations to retrieve
     * @return array Simulation history
     */
    public function get_simulation_history($limit = 10) {
        $simulations = get_option('wp_perf_simulations', array());
        return array_slice(array_reverse($simulations), 0, $limit);
    }

    /**
     * Run predefined test scenarios
     *
     * @return array Predefined test results
     */
    public function run_predefined_scenarios() {
        $scenarios = $this->get_predefined_scenarios();
        $results = array();

        foreach ($scenarios as $scenario_key => $scenario_config) {
            $this->logger->info('Running predefined scenario', array('scenario' => $scenario_key));
            $results[$scenario_key] = $this->run_simulation($scenario_config);
        }

        return $results;
    }

    /**
     * Get predefined test scenarios
     *
     * @return array Predefined scenarios
     */
    private function get_predefined_scenarios() {
        return array(
            'anonymous_user_home' => array(
                'url' => home_url('/'),
                'user_role' => '', // Anonymous user
                'description' => __('Anonymous user visiting home page', 'wp-performance-debugger')
            ),
            'admin_user_dashboard' => array(
                'url' => admin_url(),
                'user_role' => 'administrator',
                'description' => __('Administrator accessing dashboard', 'wp-performance-debugger')
            ),
            'editor_user_posts' => array(
                'url' => admin_url('edit.php'),
                'user_role' => 'editor',
                'user_capabilities' => array('edit_others_posts' => true),
                'description' => __('Editor accessing posts list', 'wp-performance-debugger')
            ),
            'subscriber_profile' => array(
                'url' => admin_url('profile.php'),
                'user_role' => 'subscriber',
                'description' => __('Subscriber accessing profile page', 'wp-performance-debugger')
            ),
            'high_load_simulation' => array(
                'url' => home_url('/'),
                'server_load' => 'high',
                'cache_state' => 'cold',
                'description' => __('High load with cold cache', 'wp-performance-debugger')
            )
        );
    }

    /**
     * Clear simulation history
     *
     * @return bool Success status
     */
    public function clear_simulation_history() {
        delete_option('wp_perf_simulations');
        $this->logger->info('Simulation history cleared');
        return true;
    }

    /**
     * Get simulation statistics
     *
     * @return array Statistics data
     */
    public function get_simulation_statistics() {
        $simulations = get_option('wp_perf_simulations', array());

        if (empty($simulations)) {
            return array(
                'total_simulations' => 0,
                'average_load_time' => 0,
                'success_rate' => 0,
                'most_tested_url' => '',
                'performance_trend' => 'stable'
            );
        }

        $total_simulations = count($simulations);
        $successful_simulations = count(array_filter($simulations, function($sim) {
            return ($sim['status'] ?? '') === 'completed';
        }));

        $load_times = array_column($simulations, 'results');
        $load_times = array_filter(array_column($load_times, 'load_time'));
        $average_load_time = !empty($load_times) ? array_sum($load_times) / count($load_times) : 0;

        // Count URLs
        $url_counts = array_count_values(array_column($simulations, 'config'));
        $url_counts = array_count_values(array_column($url_counts, 'url'));
        arsort($url_counts);
        $most_tested_url = !empty($url_counts) ? key($url_counts) : '';

        return array(
            'total_simulations' => $total_simulations,
            'average_load_time' => round($average_load_time, 2),
            'success_rate' => $total_simulations > 0 ? round(($successful_simulations / $total_simulations) * 100, 1) : 0,
            'most_tested_url' => $most_tested_url,
            'performance_trend' => $this->calculate_performance_trend($simulations)
        );
    }

    /**
     * Calculate performance trend
     *
     * @param array $simulations Simulation data
     * @return string Trend (improving, declining, stable)
     */
    private function calculate_performance_trend($simulations) {
        $recent_simulations = array_slice($simulations, -5); // Last 5 simulations

        if (count($recent_simulations) < 3) {
            return 'insufficient_data';
        }

        $load_times = array();
        foreach ($recent_simulations as $sim) {
            if (isset($sim['results']['load_time'])) {
                $load_times[] = $sim['results']['load_time'];
            }
        }

        if (count($load_times) < 3) {
            return 'insufficient_data';
        }

        // Simple linear trend calculation
        $n = count($load_times);
        $sum_x = array_sum(range(1, $n));
        $sum_y = array_sum($load_times);
        $sum_xy = 0;
        $sum_x2 = 0;

        for ($i = 0; $i < $n; $i++) {
            $sum_xy += ($i + 1) * $load_times[$i];
            $sum_x2 += pow($i + 1, 2);
        }

        $slope = ($n * $sum_xy - $sum_x * $sum_y) / ($n * $sum_x2 - pow($sum_x, 2));

        if ($slope < -10) { // Improving (negative slope = faster times)
            return 'improving';
        } elseif ($slope > 10) { // Declining (positive slope = slower times)
            return 'declining';
        } else {
            return 'stable';
        }
    }
}