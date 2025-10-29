<?php
/**
 * Lifecycle Breakdown class
 *
 * Generates detailed request lifecycle timelines
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Lifecycle_Breakdown class
 */
class Lifecycle_Breakdown {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Timeline checkpoints
     *
     * @var array
     */
    private $checkpoints = array();

    /**
     * Start time reference
     *
     * @var float
     */
    private $start_time;

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('lifecycle-breakdown');
        $this->logger->info('Lifecycle Breakdown initialized');

        $this->init_checkpoints();
    }

    /**
     * Initialize lifecycle checkpoints
     */
    private function init_checkpoints() {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return;
        }

        $this->start_time = microtime(true);

        // WordPress Core Phases
        add_action('muplugins_loaded', array($this, 'checkpoint_muplugins_loaded'), 1);
        add_action('plugins_loaded', array($this, 'checkpoint_plugins_loaded'), 1);
        add_action('setup_theme', array($this, 'checkpoint_setup_theme'), 1);
        add_action('after_setup_theme', array($this, 'checkpoint_after_setup_theme'), 1);
        add_action('init', array($this, 'checkpoint_init'), 1);
        add_action('wp_loaded', array($this, 'checkpoint_wp_loaded'), 1);
        add_action('parse_request', array($this, 'checkpoint_parse_request'), 1);
        add_action('send_headers', array($this, 'checkpoint_send_headers'), 1);
        add_action('parse_query', array($this, 'checkpoint_parse_query'), 1);
        add_action('pre_get_posts', array($this, 'checkpoint_pre_get_posts'), 1);
        add_action('posts_selection', array($this, 'checkpoint_posts_selection'), 1);
        add_action('wp', array($this, 'checkpoint_wp'), 1);
        add_action('template_redirect', array($this, 'checkpoint_template_redirect'), 1);
        add_action('get_header', array($this, 'checkpoint_get_header'), 1);
        add_action('wp_head', array($this, 'checkpoint_wp_head'), 1);
        add_action('wp_enqueue_scripts', array($this, 'checkpoint_wp_enqueue_scripts'), 1);
        add_action('wp_body_open', array($this, 'checkpoint_wp_body_open'), 1);
        add_action('loop_start', array($this, 'checkpoint_loop_start'), 1);
        add_action('loop_end', array($this, 'checkpoint_loop_end'), 1);
        add_action('get_footer', array($this, 'checkpoint_get_footer'), 1);
        add_action('wp_footer', array($this, 'checkpoint_wp_footer'), 1);
        add_action('shutdown', array($this, 'checkpoint_shutdown'), 1);

        $this->logger->debug('Lifecycle checkpoints initialized');
    }

    /**
     * Record a checkpoint
     *
     * @param string $name Checkpoint name
     * @param array $context Additional context
     */
    private function record_checkpoint($name, $context = array()) {
        $timestamp = microtime(true);
        $elapsed = ($timestamp - $this->start_time) * 1000; // Convert to milliseconds

        $this->checkpoints[$name] = array(
            'name' => $name,
            'timestamp' => $timestamp,
            'elapsed_ms' => round($elapsed, 2),
            'memory_usage' => memory_get_usage(),
            'peak_memory' => memory_get_peak_usage(),
            'context' => $context
        );

        $this->logger->debug('Checkpoint recorded', array(
            'checkpoint' => $name,
            'elapsed' => round($elapsed, 2) . 'ms',
            'memory' => round(memory_get_usage() / 1024, 2) . 'KB'
        ));
    }

    // Individual checkpoint methods
    public function checkpoint_muplugins_loaded() { $this->record_checkpoint('muplugins_loaded'); }
    public function checkpoint_plugins_loaded() { $this->record_checkpoint('plugins_loaded'); }
    public function checkpoint_setup_theme() { $this->record_checkpoint('setup_theme'); }
    public function checkpoint_after_setup_theme() { $this->record_checkpoint('after_setup_theme'); }
    public function checkpoint_init() { $this->record_checkpoint('init'); }
    public function checkpoint_wp_loaded() { $this->record_checkpoint('wp_loaded'); }
    public function checkpoint_parse_request() { $this->record_checkpoint('parse_request'); }
    public function checkpoint_send_headers() { $this->record_checkpoint('send_headers'); }
    public function checkpoint_parse_query() { $this->record_checkpoint('parse_query'); }
    public function checkpoint_pre_get_posts() { $this->record_checkpoint('pre_get_posts'); }
    public function checkpoint_posts_selection() { $this->record_checkpoint('posts_selection'); }
    public function checkpoint_wp() { $this->record_checkpoint('wp'); }
    public function checkpoint_template_redirect() { $this->record_checkpoint('template_redirect'); }
    public function checkpoint_get_header() { $this->record_checkpoint('get_header'); }
    public function checkpoint_wp_head() { $this->record_checkpoint('wp_head'); }
    public function checkpoint_wp_enqueue_scripts() { $this->record_checkpoint('wp_enqueue_scripts'); }
    public function checkpoint_wp_body_open() { $this->record_checkpoint('wp_body_open'); }
    public function checkpoint_loop_start() { $this->record_checkpoint('loop_start'); }
    public function checkpoint_loop_end() { $this->record_checkpoint('loop_end'); }
    public function checkpoint_get_footer() { $this->record_checkpoint('get_footer'); }
    public function checkpoint_wp_footer() { $this->record_checkpoint('wp_footer'); }

    /**
     * Final checkpoint on shutdown
     */
    public function checkpoint_shutdown() {
        $this->record_checkpoint('shutdown');

        // Calculate phase durations
        $this->calculate_phase_durations();

        // Store timeline data
        $this->store_timeline_data();

        $this->logger->info('Lifecycle breakdown completed', array(
            'checkpoints' => count($this->checkpoints),
            'total_duration' => $this->get_total_duration() . 'ms'
        ));
    }

    /**
     * Calculate durations between phases
     */
    private function calculate_phase_durations() {
        $checkpoints = array_keys($this->checkpoints);
        $previous_checkpoint = null;

        foreach ($checkpoints as $checkpoint) {
            if ($previous_checkpoint) {
                $duration = $this->checkpoints[$checkpoint]['elapsed_ms'] - $this->checkpoints[$previous_checkpoint]['elapsed_ms'];
                $this->checkpoints[$checkpoint]['phase_duration'] = round($duration, 2);
            }
            $previous_checkpoint = $checkpoint;
        }
    }

    /**
     * Store timeline data
     */
    private function store_timeline_data() {
        set_transient('wp_perf_lifecycle_timeline', $this->checkpoints, 3600);
    }

    /**
     * Get checkpoints data
     *
     * @return array Checkpoints
     */
    public function get_checkpoints() {
        return $this->checkpoints;
    }

    /**
     * Get total request duration
     *
     * @return float Total duration in milliseconds
     */
    public function get_total_duration() {
        if (empty($this->checkpoints)) {
            return 0;
        }

        $last_checkpoint = end($this->checkpoints);
        return $last_checkpoint['elapsed_ms'];
    }

    /**
     * Get phase breakdown table data
     *
     * @return array Table data for display
     */
    public function get_phase_breakdown_table() {
        $table_data = array();

        $phases = array(
            'WordPress Init' => array('muplugins_loaded', 'plugins_loaded', 'setup_theme', 'after_setup_theme', 'init'),
            'Request Processing' => array('wp_loaded', 'parse_request', 'send_headers', 'parse_query', 'pre_get_posts'),
            'Content Loading' => array('posts_selection', 'wp'),
            'Template Rendering' => array('template_redirect', 'get_header', 'wp_head', 'wp_enqueue_scripts', 'wp_body_open', 'loop_start'),
            'Content Display' => array('loop_end', 'get_footer', 'wp_footer'),
            'Shutdown' => array('shutdown')
        );

        foreach ($phases as $phase_name => $phase_checkpoints) {
            $phase_duration = 0;
            $phase_memory = 0;
            $checkpoint_count = 0;

            foreach ($phase_checkpoints as $checkpoint) {
                if (isset($this->checkpoints[$checkpoint])) {
                    if (isset($this->checkpoints[$checkpoint]['phase_duration'])) {
                        $phase_duration += $this->checkpoints[$checkpoint]['phase_duration'];
                    }
                    $phase_memory = max($phase_memory, $this->checkpoints[$checkpoint]['memory_usage']);
                    $checkpoint_count++;
                }
            }

            if ($checkpoint_count > 0) {
                $table_data[] = array(
                    'phase' => $phase_name,
                    'duration' => round($phase_duration, 2) . 'ms',
                    'duration_raw' => $phase_duration,
                    'memory_peak' => round($phase_memory / 1024, 2) . 'KB',
                    'checkpoints' => $checkpoint_count,
                    'percentage' => $this->get_total_duration() > 0 ? round(($phase_duration / $this->get_total_duration()) * 100, 1) : 0
                );
            }
        }

        return $table_data;
    }

    /**
     * Get timeline chart data
     *
     * @return array Chart data for visualization
     */
    public function get_timeline_chart_data() {
        $chart_data = array(
            'labels' => array(),
            'datasets' => array(
                array(
                    'label' => 'Elapsed Time (ms)',
                    'data' => array(),
                    'borderColor' => '#007cba',
                    'backgroundColor' => 'rgba(0, 124, 186, 0.1)',
                    'fill' => true
                ),
                array(
                    'label' => 'Memory Usage (MB)',
                    'data' => array(),
                    'borderColor' => '#dc3232',
                    'backgroundColor' => 'rgba(220, 50, 50, 0.1)',
                    'yAxisID' => 'memory',
                    'fill' => false
                )
            )
        );

        foreach ($this->checkpoints as $checkpoint) {
            $chart_data['labels'][] = ucwords(str_replace('_', ' ', $checkpoint['name']));
            $chart_data['datasets'][0]['data'][] = $checkpoint['elapsed_ms'];
            $chart_data['datasets'][1]['data'][] = round($checkpoint['memory_usage'] / 1024 / 1024, 2);
        }

        return $chart_data;
    }

    /**
     * Get critical path analysis
     *
     * @return array Critical path data
     */
    public function get_critical_path() {
        $critical_phases = array();
        $threshold = 100; // 100ms threshold for critical phases

        foreach ($this->checkpoints as $checkpoint) {
            if (isset($checkpoint['phase_duration']) && $checkpoint['phase_duration'] > $threshold) {
                $critical_phases[] = array(
                    'checkpoint' => $checkpoint['name'],
                    'duration' => $checkpoint['phase_duration'],
                    'percentage' => $this->get_total_duration() > 0 ? round(($checkpoint['phase_duration'] / $this->get_total_duration()) * 100, 1) : 0,
                    'memory_increase' => isset($checkpoint['memory_usage']) ? round($checkpoint['memory_usage'] / 1024, 2) . 'KB' : 'N/A'
                );
            }
        }

        // Sort by duration descending
        usort($critical_phases, function($a, $b) {
            return $b['duration'] <=> $a['duration'];
        });

        return $critical_phases;
    }

    /**
     * Export timeline data
     *
     * @param string $format Export format (json, csv)
     * @return string Exported data
     */
    public function export_timeline($format = 'json') {
        $export_data = array(
            'total_duration' => $this->get_total_duration(),
            'checkpoints' => $this->checkpoints,
            'phase_breakdown' => $this->get_phase_breakdown_table(),
            'critical_path' => $this->get_critical_path(),
            'exported_at' => current_time('mysql')
        );

        if ($format === 'csv') {
            return $this->export_as_csv($export_data);
        }

        return wp_json_encode($export_data, JSON_PRETTY_PRINT);
    }

    /**
     * Export as CSV
     *
     * @param array $data Data to export
     * @return string CSV content
     */
    private function export_as_csv($data) {
        $csv = "Phase,Duration,Memory Peak,Checkpoints,Percentage\n";

        foreach ($data['phase_breakdown'] as $phase) {
            $csv .= sprintf(
                "%s,%s,%s,%d,%.1f%%\n",
                $phase['phase'],
                $phase['duration'],
                $phase['memory_peak'],
                $phase['checkpoints'],
                $phase['percentage']
            );
        }

        return $csv;
    }

    /**
     * Clear timeline data
     */
    public function clear_timeline() {
        $this->checkpoints = array();
        delete_transient('wp_perf_lifecycle_timeline');
        $this->logger->info('Lifecycle timeline cleared');
    }

    /**
     * Get performance insights from timeline
     *
     * @return array Performance insights
     */
    public function get_performance_insights() {
        $insights = array();

        $total_duration = $this->get_total_duration();

        // Check for slow phases
        if ($total_duration > 3000) { // Over 3 seconds
            $insights[] = array(
                'type' => 'warning',
                'message' => sprintf(__('Total request time is %.2f seconds, which is above the recommended 3-second limit.', 'wp-performance-debugger'), $total_duration / 1000),
                'recommendation' => __('Consider optimizing database queries, reducing plugin load, or implementing caching.', 'wp-performance-debugger')
            );
        }

        // Check for memory issues
        $peak_memory = memory_get_peak_usage();
        $memory_limit = $this->get_memory_limit();

        if ($peak_memory > ($memory_limit * 0.8)) {
            $insights[] = array(
                'type' => 'warning',
                'message' => sprintf(__('Memory usage reached %.1fMB, close to the %.1fMB limit.', 'wp-performance-debugger'), $peak_memory / 1024 / 1024, $memory_limit / 1024 / 1024),
                'recommendation' => __('Consider increasing PHP memory limit or optimizing memory-intensive operations.', 'wp-performance-debugger')
            );
        }

        // Check for slow WordPress initialization
        $init_time = $this->get_phase_duration('muplugins_loaded', 'init');
        if ($init_time > 500) {
            $insights[] = array(
                'type' => 'info',
                'message' => sprintf(__('WordPress initialization took %.2fms, which is slower than expected.', 'wp-performance-debugger'), $init_time),
                'recommendation' => __('Review plugin loading times and consider deferring non-essential plugins.', 'wp-performance-debugger')
            );
        }

        return $insights;
    }

    /**
     * Get duration between two checkpoints
     *
     * @param string $start_checkpoint Start checkpoint
     * @param string $end_checkpoint End checkpoint
     * @return float Duration in milliseconds
     */
    private function get_phase_duration($start_checkpoint, $end_checkpoint) {
        if (!isset($this->checkpoints[$start_checkpoint]) || !isset($this->checkpoints[$end_checkpoint])) {
            return 0;
        }

        return $this->checkpoints[$end_checkpoint]['elapsed_ms'] - $this->checkpoints[$start_checkpoint]['elapsed_ms'];
    }

    /**
     * Get PHP memory limit in bytes
     *
     * @return int Memory limit in bytes
     */
    private function get_memory_limit() {
        $memory_limit = ini_get('memory_limit');
        $unit = strtolower(substr($memory_limit, -1));
        $value = (int) substr($memory_limit, 0, -1);

        switch ($unit) {
            case 'g':
                $value *= 1024;
            case 'm':
                $value *= 1024;
            case 'k':
                $value *= 1024;
        }

        return $value;
    }
}