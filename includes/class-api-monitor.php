<?php
/**
 * API Monitor class
 *
 * Monitors external API calls and their performance
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * API_Monitor class
 */
class API_Monitor {

    /**
     * API call data
     *
     * @var array
     */
    private $api_calls = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize API monitoring hooks
     */
    private function init_hooks() {
        // Hook into WordPress HTTP API
        add_filter('pre_http_request', array($this, 'start_api_call'), 10, 3);
        add_filter('http_response', array($this, 'end_api_call'), 10, 3);

        // Hook into cURL if available
        if (function_exists('curl_init')) {
            add_action('http_api_curl', array($this, 'monitor_curl'), 10, 3);
        }
    }

    /**
     * Start monitoring an API call
     */
    public function start_api_call($response, $args, $url) {
        // Skip if already monitored
        if (isset($args['_wp_performance_monitored'])) {
            return $response;
        }

        $this->api_calls[$url] = array(
            'start_time' => microtime(true),
            'method' => isset($args['method']) ? $args['method'] : 'GET',
            'timeout' => isset($args['timeout']) ? $args['timeout'] : 5,
            'source' => $this->identify_api_source(),
        );

        return $response;
    }

    /**
     * End monitoring an API call
     */
    public function end_api_call($response, $args, $url) {
        if (isset($this->api_calls[$url])) {
            $end_time = microtime(true);
            $duration = $end_time - $this->api_calls[$url]['start_time'];

            $this->api_calls[$url]['end_time'] = $end_time;
            $this->api_calls[$url]['duration'] = $duration;
            $this->api_calls[$url]['response_code'] = isset($response['response']['code']) ? $response['response']['code'] : 0;
            $this->api_calls[$url]['success'] = !is_wp_error($response);

            // Clean up old data to prevent memory issues
            if (count($this->api_calls) > 100) {
                array_shift($this->api_calls);
            }
        }

        return $response;
    }

    /**
     * Monitor cURL requests
     */
    public function monitor_curl($handle, $args, $url) {
        // Additional cURL specific monitoring if needed
        return $handle;
    }

    /**
     * Identify the source of the API call
     */
    private function identify_api_source() {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8);

        foreach ($backtrace as $frame) {
            if (isset($frame['file'])) {
                $file = $frame['file'];

                // Skip our own plugin
                if (strpos($file, 'wp-performance-debugger') !== false) {
                    continue;
                }

                // Check if from plugin
                if (strpos($file, WP_PLUGIN_DIR) === 0) {
                    $plugin_path = str_replace(WP_PLUGIN_DIR . '/', '', $file);
                    $plugin_dir = explode('/', $plugin_path)[0];
                    return array('type' => 'plugin', 'name' => $plugin_dir);
                }

                // Check if from theme
                if (strpos($file, get_theme_root()) === 0) {
                    $theme_path = str_replace(get_theme_root() . '/', '', $file);
                    $theme_dir = explode('/', $theme_path)[0];
                    return array('type' => 'theme', 'name' => $theme_dir);
                }

                // Check if from custom code (mu-plugins, etc.)
                if (strpos($file, WPMU_PLUGIN_DIR) === 0) {
                    return array('type' => 'mu-plugin', 'name' => basename($file));
                }
            }
        }

        return array('type' => 'core', 'name' => 'WordPress Core');
    }

    /**
     * Check API performance issues
     *
     * @return array Detected issues
     */
    public function check_performance() {
        $issues = array();

        // Check for slow API calls
        $slow_apis = $this->get_slow_api_calls();
        if (!empty($slow_apis)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'api',
                'message' => sprintf(
                    __('Found %d slow external API calls', 'wp-performance-debugger'),
                    count($slow_apis)
                ),
                'recommendation' => __('Review and optimize slow API calls or implement caching.', 'wp-performance-debugger'),
                'details' => $slow_apis,
            );
        }

        // Check for failed API calls
        $failed_apis = $this->get_failed_api_calls();
        if (!empty($failed_apis)) {
            $issues[] = array(
                'type' => 'critical',
                'category' => 'api',
                'message' => sprintf(
                    __('Found %d failed API calls', 'wp-performance-debugger'),
                    count($failed_apis)
                ),
                'recommendation' => __('Fix failed API calls to prevent timeouts.', 'wp-performance-debugger'),
                'details' => $failed_apis,
            );
        }

        return $issues;
    }

    /**
     * Get slow API calls
     */
    private function get_slow_api_calls() {
        $slow_apis = array();
        $threshold = 1.0; // 1 second threshold

        foreach ($this->api_calls as $url => $data) {
            if (isset($data['duration']) && $data['duration'] > $threshold) {
                $slow_apis[] = array(
                    'url' => $url,
                    'duration' => $data['duration'],
                    'method' => $data['method'],
                    'source' => $data['source'],
                    'response_code' => $data['response_code'],
                );
            }
        }

        usort($slow_apis, function($a, $b) {
            return $b['duration'] <=> $a['duration'];
        });

        return array_slice($slow_apis, 0, 10);
    }

    /**
     * Get failed API calls
     */
    private function get_failed_api_calls() {
        $failed_apis = array();

        foreach ($this->api_calls as $url => $data) {
            if (isset($data['success']) && !$data['success']) {
                $failed_apis[] = array(
                    'url' => $url,
                    'method' => $data['method'],
                    'source' => $data['source'],
                    'response_code' => $data['response_code'],
                );
            }
        }

        return array_slice($failed_apis, 0, 10);
    }

    /**
     * Get API performance data
     */
    public function get_api_performance_data() {
        return array(
            'calls' => $this->api_calls,
            'api_calls' => $this->api_calls,
            'slow_apis' => $this->get_slow_api_calls(),
            'failed_apis' => $this->get_failed_api_calls(),
        );
    }
}