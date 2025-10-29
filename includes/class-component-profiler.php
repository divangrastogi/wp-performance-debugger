<?php
/**
 * Component Profiler class
 *
 * Profiles plugins, themes, widgets, REST APIs, and crons
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Component_Profiler class
 */
class Component_Profiler {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Profiling data
     *
     * @var array
     */
    private $profiling_data = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('component-profiler');
        $this->logger->info('Component Profiler initialized');

        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Theme profiling
        add_action('template_redirect', array($this, 'start_theme_profiling'), 1);
        add_action('wp_footer', array($this, 'end_theme_profiling'), 9999);

        // Widget profiling
        add_action('dynamic_sidebar_before', array($this, 'start_widget_profiling'), 1, 2);
        add_action('dynamic_sidebar_after', array($this, 'end_widget_profiling'), 9999, 2);

        // REST API profiling
        add_action('rest_pre_dispatch', array($this, 'start_rest_api_profiling'), 1, 3);
        add_action('rest_post_dispatch', array($this, 'end_rest_api_profiling'), 9999, 3);

        // Cron profiling
        add_action('wp_schedule_event', array($this, 'profile_cron_scheduling'), 10, 2);
        add_filter('cron_schedules', array($this, 'track_cron_schedules'), 9999);

        // Plugin profiling (extend existing)
        add_action('plugins_loaded', array($this, 'start_plugin_profiling'), 1);
        add_action('plugins_loaded', array($this, 'end_plugin_profiling'), 9999);

        // Store results on shutdown
        add_action('shutdown', array($this, 'store_profiling_data'), 9999);
    }

    /**
     * Start theme profiling
     */
    public function start_theme_profiling() {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return;
        }

        $this->profiling_data['theme'] = array(
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage(),
            'template' => get_template(),
            'stylesheet' => get_stylesheet(),
            'included_files_start' => get_included_files()
        );

        $this->logger->debug('Theme profiling started', array(
            'template' => $this->profiling_data['theme']['template']
        ));
    }

    /**
     * End theme profiling
     */
    public function end_theme_profiling() {
        if (!isset($this->profiling_data['theme'])) {
            return;
        }

        $end_time = microtime(true);
        $end_memory = memory_get_usage();
        $included_files_end = get_included_files();

        $this->profiling_data['theme']['end_time'] = $end_time;
        $this->profiling_data['theme']['end_memory'] = $end_memory;
        $this->profiling_data['theme']['duration'] = ($end_time - $this->profiling_data['theme']['start_time']) * 1000;
        $this->profiling_data['theme']['memory_used'] = $end_memory - $this->profiling_data['theme']['start_memory'];
        $this->profiling_data['theme']['included_files_end'] = $included_files_end;
        $this->profiling_data['theme']['new_files_loaded'] = array_diff($included_files_end, $this->profiling_data['theme']['included_files_start']);

        $this->logger->info('Theme profiling completed', array(
            'duration' => round($this->profiling_data['theme']['duration'], 2) . 'ms',
            'memory' => round($this->profiling_data['theme']['memory_used'] / 1024, 2) . 'KB',
            'new_files' => count($this->profiling_data['theme']['new_files_loaded'])
        ));
    }

    /**
     * Start widget profiling
     *
     * @param string $index Widget area index
     */
    public function start_widget_profiling($index) {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return;
        }

        if (!isset($this->profiling_data['widgets'])) {
            $this->profiling_data['widgets'] = array();
        }

        $this->profiling_data['widgets'][$index] = array(
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage(),
            'widgets' => array()
        );

        // Hook into individual widget rendering
        add_filter('widget_display_callback', array($this, 'profile_individual_widget'), 1, 3);
    }

    /**
     * Profile individual widget
     *
     * @param array $instance Widget instance
     * @param WP_Widget $widget Widget object
     * @param array $args Widget arguments
     * @return array
     */
    public function profile_individual_widget($instance, $widget, $args) {
        if (!isset($this->profiling_data['widgets'][$args['id']])) {
            return $instance;
        }

        $widget_key = $widget->id_base . '_' . uniqid();
        $this->profiling_data['widgets'][$args['id']]['widgets'][$widget_key] = array(
            'widget_class' => get_class($widget),
            'widget_id' => $widget->id,
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage()
        );

        // Add filter to capture widget completion
        add_action('dynamic_sidebar', function() use ($widget_key, $args, $widget) {
            if (isset($this->profiling_data['widgets'][$args['id']]['widgets'][$widget_key])) {
                $end_time = microtime(true);
                $end_memory = memory_get_usage();

                $this->profiling_data['widgets'][$args['id']]['widgets'][$widget_key]['end_time'] = $end_time;
                $this->profiling_data['widgets'][$args['id']]['widgets'][$widget_key]['end_memory'] = $end_memory;
                $this->profiling_data['widgets'][$args['id']]['widgets'][$widget_key]['duration'] =
                    ($end_time - $this->profiling_data['widgets'][$args['id']]['widgets'][$widget_key]['start_time']) * 1000;
                $this->profiling_data['widgets'][$args['id']]['widgets'][$widget_key]['memory_used'] =
                    $end_memory - $this->profiling_data['widgets'][$args['id']]['widgets'][$widget_key]['start_memory'];
            }
        }, 10, 1);

        return $instance;
    }

    /**
     * End widget profiling
     *
     * @param string $index Widget area index
     */
    public function end_widget_profiling($index) {
        if (!isset($this->profiling_data['widgets'][$index])) {
            return;
        }

        $end_time = microtime(true);
        $end_memory = memory_get_usage();

        $this->profiling_data['widgets'][$index]['end_time'] = $end_time;
        $this->profiling_data['widgets'][$index]['end_memory'] = $end_memory;
        $this->profiling_data['widgets'][$index]['duration'] = ($end_time - $this->profiling_data['widgets'][$index]['start_time']) * 1000;
        $this->profiling_data['widgets'][$index]['memory_used'] = $end_memory - $this->profiling_data['widgets'][$index]['start_memory'];

        $widget_count = count($this->profiling_data['widgets'][$index]['widgets']);
        $total_widget_time = array_sum(array_column($this->profiling_data['widgets'][$index]['widgets'], 'duration'));

        $this->logger->info('Widget area profiling completed', array(
            'area' => $index,
            'widgets' => $widget_count,
            'total_duration' => round($total_widget_time, 2) . 'ms'
        ));
    }

    /**
     * Start REST API profiling
     *
     * @param mixed $result Response result
     * @param WP_REST_Server $server Server instance
     * @param WP_REST_Request $request Request instance
     */
    public function start_rest_api_profiling($result, $server, $request) {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return $result;
        }

        $route = $request->get_route();
        $method = $request->get_method();

        if (!isset($this->profiling_data['rest_api'])) {
            $this->profiling_data['rest_api'] = array();
        }

        $this->profiling_data['rest_api'][$route . '_' . $method] = array(
            'route' => $route,
            'method' => $method,
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage(),
            'params' => $request->get_params()
        );

        $this->logger->debug('REST API profiling started', array(
            'route' => $route,
            'method' => $method
        ));

        return $result;
    }

    /**
     * End REST API profiling
     *
     * @param WP_REST_Response $response Response object
     * @param WP_REST_Server $server Server instance
     * @param WP_REST_Request $request Request instance
     * @return WP_REST_Response
     */
    public function end_rest_api_profiling($response, $server, $request) {
        $route = $request->get_route();
        $method = $request->get_method();
        $key = $route . '_' . $method;

        if (!isset($this->profiling_data['rest_api'][$key])) {
            return $response;
        }

        $end_time = microtime(true);
        $end_memory = memory_get_usage();

        $this->profiling_data['rest_api'][$key]['end_time'] = $end_time;
        $this->profiling_data['rest_api'][$key]['end_memory'] = $end_memory;
        $this->profiling_data['rest_api'][$key]['duration'] = ($end_time - $this->profiling_data['rest_api'][$key]['start_time']) * 1000;
        $this->profiling_data['rest_api'][$key]['memory_used'] = $end_memory - $this->profiling_data['rest_api'][$key]['start_memory'];
        $this->profiling_data['rest_api'][$key]['response_code'] = $response->get_status();

        $this->logger->info('REST API profiling completed', array(
            'route' => $route,
            'method' => $method,
            'duration' => round($this->profiling_data['rest_api'][$key]['duration'], 2) . 'ms',
            'status' => $this->profiling_data['rest_api'][$key]['response_code']
        ));

        return $response;
    }

    /**
     * Profile cron scheduling
     *
     * @param int $timestamp Timestamp
     * @param string $hook Hook name
     */
    public function profile_cron_scheduling($timestamp, $hook) {
        if (!isset($this->profiling_data['crons'])) {
            $this->profiling_data['crons'] = array();
        }

        $this->profiling_data['crons'][$hook] = array(
            'hook' => $hook,
            'timestamp' => $timestamp,
            'scheduled_time' => date('Y-m-d H:i:s', $timestamp),
            'recurrence' => wp_get_schedule($hook),
            'args' => array_slice(func_get_args(), 2)
        );

        $this->logger->debug('Cron job profiled', array(
            'hook' => $hook,
            'scheduled' => date('Y-m-d H:i:s', $timestamp)
        ));
    }

    /**
     * Track cron schedules
     *
     * @param array $schedules Cron schedules
     * @return array
     */
    public function track_cron_schedules($schedules) {
        $this->profiling_data['cron_schedules'] = $schedules;
        return $schedules;
    }

    /**
     * Start plugin profiling
     */
    public function start_plugin_profiling() {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return;
        }

        $this->profiling_data['plugins'] = array(
            'start_time' => microtime(true),
            'start_memory' => memory_get_usage(),
            'active_plugins' => get_option('active_plugins', array())
        );
    }

    /**
     * End plugin profiling
     */
    public function end_plugin_profiling() {
        if (!isset($this->profiling_data['plugins'])) {
            return;
        }

        $end_time = microtime(true);
        $end_memory = memory_get_usage();

        $this->profiling_data['plugins']['end_time'] = $end_time;
        $this->profiling_data['plugins']['end_memory'] = $end_memory;
        $this->profiling_data['plugins']['duration'] = ($end_time - $this->profiling_data['plugins']['start_time']) * 1000;
        $this->profiling_data['plugins']['memory_used'] = $end_memory - $this->profiling_data['plugins']['start_memory'];

        $this->logger->info('Plugin profiling completed', array(
            'active_plugins' => count($this->profiling_data['plugins']['active_plugins']),
            'duration' => round($this->profiling_data['plugins']['duration'], 2) . 'ms'
        ));
    }

    /**
     * Store profiling data
     */
    public function store_profiling_data() {
        if (empty($this->profiling_data)) {
            return;
        }

        set_transient('wp_perf_component_profiling', $this->profiling_data, 3600);

        $this->logger->info('Component profiling data stored', array(
            'components_profiled' => count($this->profiling_data)
        ));
    }

    /**
     * Get profiling data
     *
     * @return array Profiling data
     */
    public function get_profiling_data() {
        return $this->profiling_data;
    }

    /**
     * Get component performance summary
     *
     * @return array Performance summary
     */
    public function get_performance_summary() {
        $summary = array();

        // Theme summary
        if (isset($this->profiling_data['theme'])) {
            $summary['theme'] = array(
                'duration' => round($this->profiling_data['theme']['duration'], 2),
                'memory_used' => round($this->profiling_data['theme']['memory_used'] / 1024, 2),
                'new_files_loaded' => count($this->profiling_data['theme']['new_files_loaded']),
                'template' => $this->profiling_data['theme']['template']
            );
        }

        // Widget summary
        if (isset($this->profiling_data['widgets'])) {
            $summary['widgets'] = array();
            foreach ($this->profiling_data['widgets'] as $area => $data) {
                $summary['widgets'][$area] = array(
                    'duration' => round($data['duration'], 2),
                    'memory_used' => round($data['memory_used'] / 1024, 2),
                    'widget_count' => count($data['widgets'])
                );
            }
        }

        // REST API summary
        if (isset($this->profiling_data['rest_api'])) {
            $summary['rest_api'] = array();
            foreach ($this->profiling_data['rest_api'] as $key => $data) {
                $summary['rest_api'][$key] = array(
                    'route' => $data['route'],
                    'method' => $data['method'],
                    'duration' => round($data['duration'], 2),
                    'memory_used' => round($data['memory_used'] / 1024, 2),
                    'response_code' => $data['response_code']
                );
            }
        }

        // Plugin summary
        if (isset($this->profiling_data['plugins'])) {
            $summary['plugins'] = array(
                'duration' => round($this->profiling_data['plugins']['duration'], 2),
                'memory_used' => round($this->profiling_data['plugins']['memory_used'] / 1024, 2),
                'active_count' => count($this->profiling_data['plugins']['active_plugins'])
            );
        }

        return $summary;
    }

    /**
     * Clear profiling data
     */
    public function clear_profiling_data() {
        $this->profiling_data = array();
        delete_transient('wp_perf_component_profiling');
        $this->logger->info('Component profiling data cleared');
    }
}