<?php
/**
 * Shortcode Profiler class
 *
 * Profiles WordPress shortcode performance
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Shortcode_Profiler class
 */
class Shortcode_Profiler {

    /**
     * Shortcode timing data
     *
     * @var array
     */
    private $shortcode_times = array();

    /**
     * Current shortcode
     *
     * @var string
     */
    private $current_shortcode = '';

    /**
     * Shortcode start time
     *
     * @var float
     */
    private $shortcode_start_time = 0;

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize shortcode profiling hooks
     */
    private function init_hooks() {
        // Hook into shortcode processing
        add_filter('pre_do_shortcode_tag', array($this, 'start_shortcode_profiling'), 10, 4);
        add_filter('do_shortcode_tag', array($this, 'end_shortcode_profiling'), 10, 6);
    }

    /**
     * Start profiling a shortcode
     */
    public function start_shortcode_profiling($return, $tag, $attr, $m) {
        if (empty($this->current_shortcode)) {
            $this->current_shortcode = $tag;
            $this->shortcode_start_time = microtime(true);
        }
        return $return;
    }

    /**
     * End profiling a shortcode
     */
    public function end_shortcode_profiling($output, $tag, $attr, $m) {
        if ($this->current_shortcode === $tag && $this->shortcode_start_time > 0) {
            $end_time = microtime(true);
            $execution_time = $end_time - $this->shortcode_start_time;

            if (!isset($this->shortcode_times[$tag])) {
                $this->shortcode_times[$tag] = array(
                    'count' => 0,
                    'total_time' => 0,
                    'avg_time' => 0,
                    'max_time' => 0,
                );
            }

            $this->shortcode_times[$tag]['count']++;
            $this->shortcode_times[$tag]['total_time'] += $execution_time;
            $this->shortcode_times[$tag]['avg_time'] = $this->shortcode_times[$tag]['total_time'] / $this->shortcode_times[$tag]['count'];
            $this->shortcode_times[$tag]['max_time'] = max($this->shortcode_times[$tag]['max_time'], $execution_time);

            $this->current_shortcode = '';
            $this->shortcode_start_time = 0;
        }

        return $output;
    }

    /**
     * Check shortcode performance issues
     */
    public function check_performance() {
        $issues = array();

        // Check for slow shortcodes
        $slow_shortcodes = $this->get_slow_shortcodes();
        if (!empty($slow_shortcodes)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'shortcodes',
                'message' => sprintf(
                    __('Found %d slow shortcodes', 'wp-performance-debugger'),
                    count($slow_shortcodes)
                ),
                'recommendation' => __('Review and optimize slow shortcodes.', 'wp-performance-debugger'),
                'details' => $slow_shortcodes,
            );
        }

        return $issues;
    }

    /**
     * Get slow shortcodes
     */
    private function get_slow_shortcodes() {
        $slow_shortcodes = array();
        $threshold = 0.05; // 50ms threshold

        foreach ($this->shortcode_times as $shortcode => $data) {
            if ($data['avg_time'] > $threshold) {
                $slow_shortcodes[] = array(
                    'shortcode' => $shortcode,
                    'avg_time' => $data['avg_time'],
                    'max_time' => $data['max_time'],
                    'count' => $data['count'],
                    'total_time' => $data['total_time'],
                );
            }
        }

        usort($slow_shortcodes, function($a, $b) {
            return $b['avg_time'] <=> $a['avg_time'];
        });

        return array_slice($slow_shortcodes, 0, 10);
    }

    /**
     * Get shortcode performance data
     */
    public function get_shortcode_performance_data() {
        return array(
            'shortcode_times' => $this->shortcode_times,
            'slow_shortcodes' => $this->get_slow_shortcodes(),
        );
    }
}