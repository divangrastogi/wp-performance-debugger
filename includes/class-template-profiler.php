<?php
/**
 * Template Profiler class
 *
 * Profiles WordPress template rendering performance
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Template_Profiler class
 */
class Template_Profiler {

    /**
     * Template timing data
     *
     * @var array
     */
    private $template_times = array();

    /**
     * Current template part
     *
     * @var string
     */
    private $current_template = '';

    /**
     * Template start time
     *
     * @var float
     */
    private $template_start_time = 0;

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_hooks();
    }

    /**
     * Initialize template profiling hooks
     */
    private function init_hooks() {
        // Profile main template parts
        add_action('get_header', array($this, 'start_template_profiling'), 1);
        add_action('get_header', array($this, 'end_template_profiling'), 999);
        add_action('get_footer', array($this, 'start_template_profiling'), 1);
        add_action('get_footer', array($this, 'end_template_profiling'), 999);
        add_action('get_sidebar', array($this, 'start_template_profiling'), 1);
        add_action('get_sidebar', array($this, 'end_template_profiling'), 999);

        // Profile content rendering
        add_action('loop_start', array($this, 'start_template_part'), 1);
        add_action('loop_end', array($this, 'end_template_part'), 999);

        // Profile custom template parts
        add_action('get_template_part', array($this, 'profile_template_part'), 1, 4);
    }

    /**
     * Start profiling a template
     */
    public function start_template_profiling() {
        $template_name = current_filter();
        if (empty($this->current_template)) {
            $this->current_template = $template_name;
            $this->template_start_time = microtime(true);
        }
    }

    /**
     * End profiling a template
     */
    public function end_template_profiling() {
        $template_name = current_filter();
        if ($this->current_template === $template_name && $this->template_start_time > 0) {
            $end_time = microtime(true);
            $execution_time = $end_time - $this->template_start_time;

            if (!isset($this->template_times[$template_name])) {
                $this->template_times[$template_name] = array(
                    'count' => 0,
                    'total_time' => 0,
                    'avg_time' => 0,
                    'max_time' => 0,
                );
            }

            $this->template_times[$template_name]['count']++;
            $this->template_times[$template_name]['total_time'] += $execution_time;
            $this->template_times[$template_name]['avg_time'] = $this->template_times[$template_name]['total_time'] / $this->template_times[$template_name]['count'];
            $this->template_times[$template_name]['max_time'] = max($this->template_times[$template_name]['max_time'], $execution_time);

            $this->current_template = '';
            $this->template_start_time = 0;
        }
    }

    /**
     * Profile template parts
     */
    public function profile_template_part($slug, $name, $templates, $args) {
        $template_name = 'template_part_' . $slug;
        if ($name) {
            $template_name .= '_' . $name;
        }

        $start_time = microtime(true);
        // The actual inclusion happens after this hook, so we need to defer timing
        add_action('get_template_part', function() use ($template_name, $start_time) {
            $end_time = microtime(true);
            $execution_time = $end_time - $start_time;

            if (!isset($this->template_times[$template_name])) {
                $this->template_times[$template_name] = array(
                    'count' => 0,
                    'total_time' => 0,
                    'avg_time' => 0,
                    'max_time' => 0,
                );
            }

            $this->template_times[$template_name]['count']++;
            $this->template_times[$template_name]['total_time'] += $execution_time;
            $this->template_times[$template_name]['avg_time'] = $this->template_times[$template_name]['total_time'] / $this->template_times[$template_name]['count'];
            $this->template_times[$template_name]['max_time'] = max($this->template_times[$template_name]['max_time'], $execution_time);
        }, 999);
    }

    /**
     * Start profiling loop
     */
    public function start_template_part() {
        if (empty($this->current_template)) {
            $this->current_template = 'content_loop';
            $this->template_start_time = microtime(true);
        }
    }

    /**
     * End profiling loop
     */
    public function end_template_part() {
        if ($this->current_template === 'content_loop' && $this->template_start_time > 0) {
            $end_time = microtime(true);
            $execution_time = $end_time - $this->template_start_time;

            $template_name = 'content_loop';
            if (!isset($this->template_times[$template_name])) {
                $this->template_times[$template_name] = array(
                    'count' => 0,
                    'total_time' => 0,
                    'avg_time' => 0,
                    'max_time' => 0,
                );
            }

            $this->template_times[$template_name]['count']++;
            $this->template_times[$template_name]['total_time'] += $execution_time;
            $this->template_times[$template_name]['avg_time'] = $this->template_times[$template_name]['total_time'] / $this->template_times[$template_name]['count'];
            $this->template_times[$template_name]['max_time'] = max($this->template_times[$template_name]['max_time'], $execution_time);

            $this->current_template = '';
            $this->template_start_time = 0;
        }
    }

    /**
     * Check template performance issues
     *
     * @return array Detected issues
     */
    public function check_performance() {
        $issues = array();

        // Check for slow template parts
        $slow_templates = $this->get_slow_templates();
        if (!empty($slow_templates)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'templates',
                'message' => sprintf(
                    __('Found %d slow template parts', 'wp-performance-debugger'),
                    count($slow_templates)
                ),
                'recommendation' => __('Review and optimize slow template parts.', 'wp-performance-debugger'),
                'details' => $slow_templates,
            );
        }

        return $issues;
    }

    /**
     * Get slow template parts
     *
     * @return array Slow templates
     */
    private function get_slow_templates() {
        $slow_templates = array();
        $threshold = 0.1; // 100ms threshold

        foreach ($this->template_times as $template_name => $data) {
            if ($data['avg_time'] > $threshold) {
                $slow_templates[] = array(
                    'template' => $template_name,
                    'avg_time' => $data['avg_time'],
                    'max_time' => $data['max_time'],
                    'count' => $data['count'],
                    'total_time' => $data['total_time'],
                );
            }
        }

        // Sort by average time descending
        usort($slow_templates, function($a, $b) {
            return $b['avg_time'] <=> $a['avg_time'];
        });

        return array_slice($slow_templates, 0, 10);
    }

    /**
     * Get template performance data
     *
     * @return array Template performance data
     */
    public function get_template_performance_data() {
        return array(
            'template_times' => $this->template_times,
            'slow_templates' => $this->get_slow_templates(),
        );
    }
}