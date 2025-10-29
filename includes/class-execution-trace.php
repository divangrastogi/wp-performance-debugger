<?php
/**
 * Execution Trace class
 *
 * Captures stack traces for slow queries/functions
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Execution_Trace class
 */
class Execution_Trace {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Traces storage
     *
     * @var array
     */
    private $traces = array();

    /**
     * Slow operation threshold (milliseconds)
     *
     * @var int
     */
    private $slow_threshold = 100;

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('execution-trace');
        $this->logger->info('Execution Trace initialized');

        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Hook into database queries
        add_filter('query', array($this, 'trace_database_query'), 9999);
        add_action('shutdown', array($this, 'analyze_traces'), 9999);

        // Hook into function execution (selective)
        add_action('wp_loaded', array($this, 'start_function_tracing'), 1);
    }

    /**
     * Trace database query execution
     *
     * @param string $query SQL query
     * @return string Modified query
     */
    public function trace_database_query($query) {
        // Skip if not in profiling mode
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return $query;
        }

        $start_time = microtime(true);

        // Add filter to capture query completion
        add_filter('query_result', function($result) use ($query, $start_time) {
            $end_time = microtime(true);
            $duration = ($end_time - $start_time) * 1000; // Convert to milliseconds

            if ($duration > $this->slow_threshold) {
                $this->capture_trace('database_query', array(
                    'query' => $query,
                    'duration' => $duration,
                    'start_time' => $start_time,
                    'end_time' => $end_time,
                    'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10)
                ));
            }

            return $result;
        }, 10, 1);

        return $query;
    }

    /**
     * Start function tracing for key WordPress functions
     */
    public function start_function_tracing() {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return;
        }

        // Trace key WordPress functions
        $functions_to_trace = array(
            'WP_Query::__construct',
            'get_posts',
            'wp_get_nav_menu_items',
            'get_option',
            'update_option',
            'get_transient',
            'set_transient'
        );

        foreach ($functions_to_trace as $function) {
            $this->add_function_trace($function);
        }
    }

    /**
     * Add function tracing
     *
     * @param string $function_name Function name to trace
     */
    private function add_function_trace($function_name) {
        // This is a simplified approach - in practice, you'd need AOP or monkey patching
        // For demonstration, we'll use a filter/action approach where possible

        switch ($function_name) {
            case 'WP_Query::__construct':
                add_action('pre_get_posts', array($this, 'trace_wp_query_start'), 1);
                add_action('posts_selection', array($this, 'trace_wp_query_end'), 9999);
                break;

            case 'get_option':
                add_filter('pre_option', array($this, 'trace_get_option_start'), 1, 2);
                add_filter('option', array($this, 'trace_get_option_end'), 9999, 2);
                break;

            case 'get_posts':
                add_filter('pre_get_posts', array($this, 'trace_get_posts_start'), 1);
                add_filter('posts_results', array($this, 'trace_get_posts_end'), 9999, 2);
                break;
        }
    }

    /**
     * Trace WP_Query start
     *
     * @param WP_Query $query Query object
     */
    public function trace_wp_query_start($query) {
        $this->start_trace('WP_Query', array(
            'type' => 'wp_query',
            'args' => $query->query_vars,
            'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8)
        ));
    }

    /**
     * Trace WP_Query end
     *
     * @param array $posts Posts array
     */
    public function trace_wp_query_end($posts) {
        $this->end_trace('WP_Query', array(
            'post_count' => count($posts)
        ));
    }

    /**
     * Trace get_option start
     *
     * @param mixed $value Option value
     * @param string $option Option name
     * @return mixed
     */
    public function trace_get_option_start($value, $option) {
        if ($value === false) { // Only trace when option doesn't exist in cache
            $this->start_trace('get_option_' . $option, array(
                'type' => 'get_option',
                'option' => $option,
                'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8)
            ));
        }
        return $value;
    }

    /**
     * Trace get_option end
     *
     * @param mixed $value Option value
     * @param string $option Option name
     * @return mixed
     */
    public function trace_get_option_end($value, $option) {
        $this->end_trace('get_option_' . $option, array(
            'value_size' => is_string($value) ? strlen($value) : 0
        ));
        return $value;
    }

    /**
     * Trace get_posts start
     *
     * @param WP_Query $query Query object
     */
    public function trace_get_posts_start($query) {
        $this->start_trace('get_posts', array(
            'type' => 'get_posts',
            'args' => $query->query_vars,
            'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8)
        ));
    }

    /**
     * Trace get_posts end
     *
     * @param array $posts Posts array
     * @param WP_Query $query Query object
     * @return array
     */
    public function trace_get_posts_end($posts, $query) {
        $this->end_trace('get_posts', array(
            'post_count' => count($posts)
        ));
        return $posts;
    }

    /**
     * Start tracing an operation
     *
     * @param string $operation Operation name
     * @param array $context Context data
     */
    private function start_trace($operation, $context = array()) {
        $trace_id = $operation . '_' . uniqid();

        $this->traces[$trace_id] = array(
            'operation' => $operation,
            'start_time' => microtime(true),
            'context' => $context,
            'completed' => false
        );
    }

    /**
     * End tracing an operation
     *
     * @param string $operation Operation name
     * @param array $context Additional context data
     */
    private function end_trace($operation, $context = array()) {
        // Find the most recent trace for this operation
        $trace_id = null;
        foreach ($this->traces as $id => $trace) {
            if ($trace['operation'] === $operation && !$trace['completed']) {
                $trace_id = $id;
                break;
            }
        }

        if ($trace_id && isset($this->traces[$trace_id])) {
            $end_time = microtime(true);
            $duration = ($end_time - $this->traces[$trace_id]['start_time']) * 1000;

            $this->traces[$trace_id]['end_time'] = $end_time;
            $this->traces[$trace_id]['duration'] = $duration;
            $this->traces[$trace_id]['context'] = array_merge(
                $this->traces[$trace_id]['context'],
                $context
            );
            $this->traces[$trace_id]['completed'] = true;

            // Log slow operations
            if ($duration > $this->slow_threshold) {
                $this->logger->warning('Slow operation detected', array(
                    'operation' => $operation,
                    'duration' => $duration,
                    'trace' => $this->traces[$trace_id]['context']['trace'] ?? array()
                ));
            }
        }
    }

    /**
     * Capture a complete trace
     *
     * @param string $type Trace type
     * @param array $data Trace data
     */
    private function capture_trace($type, $data) {
        $trace_id = $type . '_' . uniqid();

        $this->traces[$trace_id] = array_merge($data, array(
            'type' => $type,
            'captured_at' => current_time('timestamp'),
            'completed' => true
        ));

        $this->logger->info('Trace captured', array(
            'type' => $type,
            'duration' => $data['duration'] ?? 0,
            'file' => $this->get_trace_file($data['trace'] ?? array()),
            'line' => $this->get_trace_line($data['trace'] ?? array())
        ));
    }

    /**
     * Analyze collected traces
     */
    public function analyze_traces() {
        if (empty($this->traces)) {
            return;
        }

        $slow_traces = array_filter($this->traces, function($trace) {
            return isset($trace['duration']) && $trace['duration'] > $this->slow_threshold;
        });

        if (!empty($slow_traces)) {
            $this->logger->info('Slow operations summary', array(
                'total_traces' => count($this->traces),
                'slow_traces' => count($slow_traces),
                'slowest_operation' => $this->get_slowest_operation($slow_traces)
            ));
        }

        // Store traces for later analysis
        set_transient('wp_perf_execution_traces', $this->traces, 3600);
    }

    /**
     * Get traces data
     *
     * @return array Collected traces
     */
    public function get_traces() {
        return $this->traces;
    }

    /**
     * Get slow traces only
     *
     * @return array Slow traces
     */
    public function get_slow_traces() {
        return array_filter($this->traces, function($trace) {
            return isset($trace['duration']) && $trace['duration'] > $this->slow_threshold;
        });
    }

    /**
     * Get slowest operation from traces
     *
     * @param array $traces Traces array
     * @return array Slowest operation data
     */
    private function get_slowest_operation($traces) {
        $slowest = null;
        $max_duration = 0;

        foreach ($traces as $trace) {
            if (isset($trace['duration']) && $trace['duration'] > $max_duration) {
                $max_duration = $trace['duration'];
                $slowest = $trace;
            }
        }

        return $slowest;
    }

    /**
     * Get file from trace
     *
     * @param array $trace Debug backtrace
     * @return string File path
     */
    private function get_trace_file($trace) {
        if (!empty($trace) && isset($trace[0]['file'])) {
            return $trace[0]['file'];
        }
        return 'unknown';
    }

    /**
     * Get line from trace
     *
     * @param array $trace Debug backtrace
     * @return int Line number
     */
    private function get_trace_line($trace) {
        if (!empty($trace) && isset($trace[0]['line'])) {
            return $trace[0]['line'];
        }
        return 0;
    }

    /**
     * Set slow operation threshold
     *
     * @param int $threshold Threshold in milliseconds
     */
    public function set_slow_threshold($threshold) {
        $this->slow_threshold = (int) $threshold;
        $this->logger->info('Slow threshold updated', array('threshold' => $threshold));
    }

    /**
     * Clear traces
     */
    public function clear_traces() {
        $this->traces = array();
        delete_transient('wp_perf_execution_traces');
        $this->logger->info('Execution traces cleared');
    }
}