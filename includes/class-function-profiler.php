<?php
/**
 * Function Profiler class
 *
 * Profiles custom function execution times
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Function_Profiler class
 */
class Function_Profiler {

    /**
     * Function timing data
     *
     * @var array
     */
    private $function_times = array();

    /**
     * Monitored functions
     *
     * @var array
     */
    private $monitored_functions = array(
        'get_posts',
        'WP_Query',
        'get_post_meta',
        'update_post_meta',
        'wp_get_nav_menu_items',
        'get_option',
        'update_option',
        'wp_remote_get',
        'wp_remote_post',
        'file_get_contents',
        'fopen',
        'curl_exec',
    );

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize function profiling
     */
    private function init_hooks() {
        // Profile specific WordPress functions
        foreach ($this->monitored_functions as $function) {
            if (function_exists($function)) {
                // This is a simplified approach - in practice, you'd need to wrap functions
                // For demonstration, we'll use actions where available
            }
        }

        // Hook into common slow operations
        add_action('pre_get_posts', array($this, 'start_query_profiling'), 1);
        add_action('the_posts', array($this, 'end_query_profiling'), 999, 2);

        add_filter('pre_get_option', array($this, 'start_option_profiling'), 1, 2);
        add_filter('get_option', array($this, 'end_option_profiling'), 999, 2);
    }

    /**
     * Start query profiling
     */
    public function start_query_profiling($query) {
        $this->function_times['WP_Query_' . spl_object_hash($query)] = array(
            'start' => microtime(true),
            'function' => 'WP_Query',
            'type' => 'query',
        );
        return $query;
    }

    /**
     * End query profiling
     */
    public function end_query_profiling($posts, $query) {
        $key = 'WP_Query_' . spl_object_hash($query);
        if (isset($this->function_times[$key])) {
            $this->function_times[$key]['end'] = microtime(true);
            $this->function_times[$key]['duration'] = $this->function_times[$key]['end'] - $this->function_times[$key]['start'];
            $this->function_times[$key]['post_count'] = count($posts);
        }
        return $posts;
    }

    /**
     * Start option profiling
     */
    public function start_option_profiling($value, $option) {
        $this->function_times['get_option_' . $option . '_' . microtime(true)] = array(
            'start' => microtime(true),
            'function' => 'get_option',
            'option' => $option,
            'type' => 'option',
        );
        return $value;
    }

    /**
     * End option profiling
     */
    public function end_option_profiling($value, $option) {
        // Find the most recent get_option call for this option
        $recent_key = null;
        $recent_time = 0;

        foreach ($this->function_times as $key => $data) {
            if (strpos($key, 'get_option_' . $option) === 0 && $data['start'] > $recent_time) {
                $recent_key = $key;
                $recent_time = $data['start'];
            }
        }

        if ($recent_key && !isset($this->function_times[$recent_key]['end'])) {
            $this->function_times[$recent_key]['end'] = microtime(true);
            $this->function_times[$recent_key]['duration'] = $this->function_times[$recent_key]['end'] - $this->function_times[$recent_key]['start'];
        }

        return $value;
    }

    /**
     * Check function performance issues
     */
    public function check_performance() {
        $issues = array();

        // Check for slow queries
        $slow_queries = $this->get_slow_queries();
        if (!empty($slow_queries)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'functions',
                'message' => sprintf(
                    __('Found %d slow database queries', 'wp-performance-debugger'),
                    count($slow_queries)
                ),
                'recommendation' => __('Optimize slow queries or implement caching.', 'wp-performance-debugger'),
                'details' => $slow_queries,
            );
        }

        // Check for slow option calls
        $slow_options = $this->get_slow_options();
        if (!empty($slow_options)) {
            $issues[] = array(
                'type' => 'info',
                'category' => 'functions',
                'message' => sprintf(
                    __('Found %d slow option retrievals', 'wp-performance-debugger'),
                    count($slow_options)
                ),
                'recommendation' => __('Consider caching frequently accessed options.', 'wp-performance-debugger'),
                'details' => $slow_options,
            );
        }

        return $issues;
    }

    /**
     * Get slow queries
     */
    private function get_slow_queries() {
        $slow_queries = array();

        foreach ($this->function_times as $key => $data) {
            if (isset($data['type']) && $data['type'] === 'query' && isset($data['duration']) && $data['duration'] > 0.1) {
                $slow_queries[] = array(
                    'function' => $data['function'],
                    'duration' => $data['duration'],
                    'post_count' => $data['post_count'] ?? 0,
                    'source' => $this->identify_caller(),
                );
            }
        }

        usort($slow_queries, function($a, $b) {
            return $b['duration'] <=> $a['duration'];
        });

        return array_slice($slow_queries, 0, 10);
    }

    /**
     * Get slow option calls
     */
    private function get_slow_options() {
        $slow_options = array();

        foreach ($this->function_times as $key => $data) {
            if (isset($data['type']) && $data['type'] === 'option' && isset($data['duration']) && $data['duration'] > 0.01) {
                $slow_options[] = array(
                    'function' => $data['function'],
                    'option' => $data['option'],
                    'duration' => $data['duration'],
                    'source' => $this->identify_caller(),
                );
            }
        }

        usort($slow_options, function($a, $b) {
            return $b['duration'] <=> $a['duration'];
        });

        return array_slice($slow_options, 0, 10);
    }

    /**
     * Identify the caller of the function
     */
    private function identify_caller() {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5);

        foreach ($backtrace as $frame) {
            if (isset($frame['file'])) {
                $file = $frame['file'];

                // Skip our plugin
                if (strpos($file, 'wp-performance-debugger') !== false) {
                    continue;
                }

                // Check plugin
                if (strpos($file, WP_PLUGIN_DIR) === 0) {
                    $plugin_path = str_replace(WP_PLUGIN_DIR . '/', '', $file);
                    $plugin_dir = explode('/', $plugin_path)[0];
                    return array('type' => 'plugin', 'name' => $plugin_dir, 'file' => $plugin_path, 'line' => $frame['line']);
                }

                // Check theme
                if (strpos($file, get_theme_root()) === 0) {
                    $theme_path = str_replace(get_theme_root() . '/', '', $file);
                    $theme_dir = explode('/', $theme_path)[0];
                    return array('type' => 'theme', 'name' => $theme_dir, 'file' => $theme_path, 'line' => $frame['line']);
                }

                // Custom code
                if (strpos($file, WP_CONTENT_DIR) === 0) {
                    return array('type' => 'custom', 'file' => str_replace(WP_CONTENT_DIR . '/', '', $file), 'line' => $frame['line']);
                }
            }
        }

        return array('type' => 'core', 'name' => 'WordPress Core');
    }

    /**
     * Get function performance data
     */
    public function get_function_performance_data() {
        return array(
            'function_times' => $this->function_times,
            'slow_queries' => $this->get_slow_queries(),
            'slow_options' => $this->get_slow_options(),
        );
    }
}