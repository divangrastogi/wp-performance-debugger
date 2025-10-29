<?php
/**
 * Hook Profiler class
 *
 * Profiles WordPress hook execution times
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Hook_Profiler class
 */
class Hook_Profiler {

    /**
     * Hook execution times
     *
     * @var array
     */
    private $hook_times = array();

    /**
     * Current hook being executed
     *
     * @var string
     */
    private $current_hook = '';

    /**
     * Hook start time
     *
     * @var float
     */
    private $hook_start_time = 0;

    /**
     * Major hooks to profile
     *
     * @var array
     */
    private $major_hooks = array(
        'init',
        'wp_head',
        'wp_footer',
        'wp_enqueue_scripts',
        'admin_enqueue_scripts',
        'wp_loaded',
        'parse_request',
        'send_headers',
        'wp',
        'template_redirect',
        'get_header',
        'get_footer',
        'the_post',
        'loop_start',
        'loop_end',
        'shutdown',
    );

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize profiling hooks
     */
    private function init_hooks() {
        // Hook into each major hook individually to avoid overhead
        foreach ($this->major_hooks as $hook) {
            add_action($hook, array($this, 'start_hook_profiling'), -999, 0);
            add_action($hook, array($this, 'end_hook_profiling'), 999, 0);
        }
    }

    /**
     * Start profiling a hook
     */
    public function start_hook_profiling() {
        $hook_name = current_filter();
        if (in_array($hook_name, $this->major_hooks) && empty($this->current_hook)) {
            $this->current_hook = $hook_name;
            $this->hook_start_time = microtime(true);
        }
    }

    /**
     * End profiling a hook
     */
    public function end_hook_profiling() {
        $hook_name = current_filter();
        if ($this->current_hook === $hook_name && $this->hook_start_time > 0) {
            $end_time = microtime(true);
            $execution_time = $end_time - $this->hook_start_time;

            if (!isset($this->hook_times[$hook_name])) {
                $this->hook_times[$hook_name] = array(
                    'count' => 0,
                    'total_time' => 0,
                    'avg_time' => 0,
                    'max_time' => 0,
                );
            }

            $this->hook_times[$hook_name]['count']++;
            $this->hook_times[$hook_name]['total_time'] += $execution_time;
            $this->hook_times[$hook_name]['avg_time'] = $this->hook_times[$hook_name]['total_time'] / $this->hook_times[$hook_name]['count'];
            $this->hook_times[$hook_name]['max_time'] = max($this->hook_times[$hook_name]['max_time'], $execution_time);

            // Reset for next hook
            $this->current_hook = '';
            $this->hook_start_time = 0;
        }
    }

    /**
     * Check hook performance issues
     *
     * @return array Detected issues
     */
    public function check_performance() {
        $issues = array();

        // Check for slow hooks
        $slow_hooks = $this->get_slow_hooks();
        if (!empty($slow_hooks)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'hooks',
                'message' => sprintf(
                    __('Found %d hooks with slow execution times', 'wp-performance-debugger'),
                    count($slow_hooks)
                ),
                'recommendation' => __('Review and optimize code attached to these hooks.', 'wp-performance-debugger'),
                'details' => $slow_hooks,
            );
        }

        return $issues;
    }

    /**
     * Get hooks with slow execution times
     *
     * @return array Slow hooks
     */
    private function get_slow_hooks() {
        $slow_hooks = array();
        $threshold = 0.05; // 50ms threshold

        foreach ($this->hook_times as $hook_name => $data) {
            if ($data['avg_time'] > $threshold) {
                $slow_hooks[] = array(
                    'hook' => $hook_name,
                    'avg_time' => $data['avg_time'],
                    'max_time' => $data['max_time'],
                    'count' => $data['count'],
                    'total_time' => $data['total_time'],
                );
            }
        }

        // Sort by average time descending
        usort($slow_hooks, function($a, $b) {
            return $b['avg_time'] <=> $a['avg_time'];
        });

        return array_slice($slow_hooks, 0, 10); // Top 10 slowest
    }

    /**
     * Get detailed hook performance data
     *
     * @return array Hook performance data
     */
    public function get_hook_performance_data() {
        return array(
            'hook_times' => $this->hook_times,
            'slow_hooks' => $this->get_slow_hooks(),
        );
    }
}