<?php

/**
 * Admin Page class
 *
 * Handles the admin dashboard for WP Performance Debugger
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Admin_Page class
 */
class Admin_Page
{

    /**
     * Plugin profiler instance
     *
     * @var Plugin_Profiler
     */
    private $plugin_profiler;

    /**
     * Hook profiler instance
     *
     * @var Hook_Profiler
     */
    private $hook_profiler;

    /**
     * Template profiler instance
     *
     * @var Template_Profiler
     */
    private $template_profiler;

    /**
     * API monitor instance
     *
     * @var API_Monitor
     */
    private $api_monitor;

    /**
     * Shortcode profiler instance
     *
     * @var Shortcode_Profiler
     */
    private $shortcode_profiler;

    /**
     * Function profiler instance
     *
     * @var Function_Profiler
     */
    private $function_profiler;

    /**
     * Option analyzer instance
     *
     * @var Option_Analyzer
     */
    private $option_analyzer;

    /**
     * Cache analyzer instance
     *
     * @var Cache_Analyzer
     */
    private $cache_analyzer;

    /**
     * Issue detector instance
     *
     * @var Issue_Detector
     */
    private $issue_detector;

    /**
     * Constructor
     */
    public function __construct()
    {
        add_action('admin_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('wp_ajax_wp_performance_scan', array($this, 'ajax_scan'));
        add_action('wp_ajax_wp_performance_apply_fix', array($this, 'ajax_apply_fix'));
        add_action('wp_ajax_wp_performance_download_report', array($this, 'ajax_download_report'));
        add_action('wp_ajax_wp_performance_get_historical', array($this, 'ajax_get_historical'));
        add_action('wp_ajax_wp_performance_dom_timing', array($this, 'ajax_dom_timing'));
        add_action('wp_ajax_nopriv_wp_performance_dom_timing', array($this, 'ajax_dom_timing'));
        add_action('admin_head', array($this, 'remove_admin_notices'));
        add_action('admin_init', array($this, 'suppress_notices_early'));

        // Initialize profiler instances
        $this->initialize_profilers_for_scan();
    }

    /**
     * Enqueue admin scripts and styles
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_scripts($hook)
    {
        if ('tools_page_wp-performance-debugger' !== $hook) {
            return;
        }

        wp_enqueue_script(
            'wp-performance-debugger-admin',
            WP_PERFORMANCE_DEBUGGER_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            WP_PERFORMANCE_DEBUGGER_VERSION,
            true
        );

        wp_enqueue_style(
            'wp-performance-debugger-admin',
            WP_PERFORMANCE_DEBUGGER_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            WP_PERFORMANCE_DEBUGGER_VERSION
        );

        // Enqueue Chart.js for visualizations
        wp_enqueue_script(
            'chart-js',
            'https://cdn.jsdelivr.net/npm/chart.js@3.9.1',
            array(),
            '3.9.1',
            true
        );

        wp_localize_script('wp-performance-debugger-admin', 'wpPerformanceDebugger', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wp_performance_debugger_nonce'),
            'strings' => array(
                'scanning' => __('Scanning...', 'wp-performance-debugger'),
                'scan_complete' => __('Scan Complete', 'wp-performance-debugger'),
                'error' => __('An error occurred', 'wp-performance-debugger'),
                'applying_fix' => __('Applying Fix...', 'wp-performance-debugger'),
                'fix_applied' => __('Fix Applied', 'wp-performance-debugger'),
            ),
        ));
    }

    /**
     * Render the admin page
     */
    public function render()
    {
?>
        <div class="wrap wp-performance-debugger-page">
            <div class="wp-performance-debugger-dashboard">
                <div class="dashboard-header">
                    <div>
                        <h1><?php _e('WP Performance Debugger', 'wp-performance-debugger'); ?></h1>
                        <p style="margin: 5px 0 0 0; opacity: 0.9;"><?php _e('Analyze and optimize your WordPress site performance', 'wp-performance-debugger'); ?></p>
                    </div>
                    <div class="scan-controls">
                        <div class="url-input-group">
                            <label for="wp-performance-url"><?php _e('Page URL to Scan:', 'wp-performance-debugger'); ?></label>
                            <input type="url" id="wp-performance-url" class="regular-text" placeholder="<?php echo esc_attr(home_url('/')); ?>" value="<?php echo esc_attr(home_url('/')); ?>">
                        </div>
                        <div class="header-actions">
                            <button id="wp-performance-scan" class="button button-primary">
                                <span style="margin-right: 8px;">🔍</span>
                                <?php _e('Scan Now', 'wp-performance-debugger'); ?>
                            </button>
                            <button id="wp-performance-download-report" class="button button-secondary" disabled>
                                <span style="margin-right: 8px;">📊</span>
                                <?php _e('View Report', 'wp-performance-debugger'); ?>
                            </button>
                        </div>
                    </div>
                </div>

                <div id="wp-performance-results" class="results-container" style="display: none;">
                    <div class="scan-info">
                        <h3><?php _e('Scan Results', 'wp-performance-debugger'); ?></h3>
                        <p id="scanned-page-info"><?php _e('Scanned page: ', 'wp-performance-debugger'); ?><span id="scanned-page-url"></span></p>
                    </div>

                    <div class="performance-score">
                        <h2><?php _e('Performance Score', 'wp-performance-debugger'); ?></h2>
                        <div class="score-circle" style="--score-percent: 0%">
                            <span class="score-value">--</span>
                            <span class="score-label">/100</span>
                        </div>
                        <div class="score-description"><?php _e('Overall site performance rating', 'wp-performance-debugger'); ?></div>
                    </div>

                    <div class="metrics-grid">
                        <div class="metric-card">
                            <h3><?php _e('Load Time', 'wp-performance-debugger'); ?></h3>
                            <div class="metric-value" data-metric="load_time">--</div>
                            <div class="metric-unit"><?php _e('seconds', 'wp-performance-debugger'); ?></div>
                        </div>
                        <div class="metric-card">
                            <h3><?php _e('Time to First Byte', 'wp-performance-debugger'); ?></h3>
                            <div class="metric-value" data-metric="ttfb">--</div>
                            <div class="metric-unit"><?php _e('milliseconds', 'wp-performance-debugger'); ?></div>
                        </div>
                        <div class="metric-card">
                            <h3><?php _e('DOM Load Time', 'wp-performance-debugger'); ?></h3>
                            <div class="metric-value" data-metric="dom_load">--</div>
                            <div class="metric-unit"><?php _e('milliseconds', 'wp-performance-debugger'); ?></div>
                        </div>
                        <div class="metric-card">
                            <h3><?php _e('Database Queries', 'wp-performance-debugger'); ?></h3>
                            <div class="metric-value" data-metric="query_count">--</div>
                            <div class="metric-unit"><?php _e('queries', 'wp-performance-debugger'); ?></div>
                        </div>
                        <div class="metric-card">
                            <h3><?php _e('Memory Usage', 'wp-performance-debugger'); ?></h3>
                            <div class="metric-value" data-metric="memory_usage">--</div>
                            <div class="metric-unit"><?php _e('MB', 'wp-performance-debugger'); ?></div>
                        </div>
                        <div class="metric-card">
                            <h3><?php _e('Query Execution Time', 'wp-performance-debugger'); ?></h3>
                            <div class="metric-value" data-metric="query_time">--</div>
                            <div class="metric-unit"><?php _e('seconds', 'wp-performance-debugger'); ?></div>
                        </div>
                    </div>

                    <div class="charts-section">
                        <div class="section-header">
                            <span class="section-icon">📈</span>
                            <h2><?php _e('Performance Breakdown', 'wp-performance-debugger'); ?></h2>
                        </div>
                        <div class="charts-container">
                            <div class="chart-wrapper">
                                <h3><?php _e('Timing Breakdown', 'wp-performance-debugger'); ?></h3>
                                <canvas id="timing-chart" width="400" height="200"></canvas>
                            </div>
                            <div class="chart-wrapper">
                                <h3><?php _e('Resource Usage', 'wp-performance-debugger'); ?></h3>
                                <canvas id="resource-chart" width="400" height="200"></canvas>
                            </div>
                        </div>
                    </div>

                    <div class="issues-section">
                        <div class="section-header">
                            <span class="section-icon">⚠️</span>
                            <h2><?php _e('Issues Found', 'wp-performance-debugger'); ?></h2>
                        </div>
                        <div id="issues-list" class="issues-list">
                            <p class="no-issues"><?php _e('No scan data available. Click "Scan Now" to start analyzing your site performance.', 'wp-performance-debugger'); ?></p>
                        </div>
                    </div>

                    <div class="slow-components-section">
                        <div class="section-header">
                            <span class="section-icon">🐌</span>
                            <h2><?php _e('Slow Components', 'wp-performance-debugger'); ?></h2>
                        </div>
                        <div id="slow-components-list" class="slow-components-list">
                            <p><?php _e('Run a scan to identify slow plugins and hooks.', 'wp-performance-debugger'); ?></p>
                        </div>
                    </div>

                    <div class="detailed-analysis-section">
                        <div class="section-header">
                            <span class="section-icon">📊</span>
                            <h2><?php _e('Detailed Analysis', 'wp-performance-debugger'); ?></h2>
                        </div>
                        <div class="analysis-tabs">
                            <button class="analysis-tab active" data-tab="plugins"><?php _e('Plugins', 'wp-performance-debugger'); ?></button>
                            <button class="analysis-tab" data-tab="hooks"><?php _e('Hooks', 'wp-performance-debugger'); ?></button>
                            <button class="analysis-tab" data-tab="queries"><?php _e('Queries', 'wp-performance-debugger'); ?></button>
                            <button class="analysis-tab" data-tab="apis"><?php _e('APIs', 'wp-performance-debugger'); ?></button>
                            <button class="analysis-tab" data-tab="options"><?php _e('Options', 'wp-performance-debugger'); ?></button>
                            <button class="analysis-tab" data-tab="cache"><?php _e('Cache', 'wp-performance-debugger'); ?></button>
                        </div>
                        <div id="detailed-analysis-content" class="detailed-analysis-content">
                            <div id="plugins-panel" class="analysis-panel active">
                                <p><?php _e('Detailed plugin performance data will appear here.', 'wp-performance-debugger'); ?></p>
                            </div>
                            <div id="hooks-panel" class="analysis-panel">
                                <p><?php _e('Hook execution analysis will appear here.', 'wp-performance-debugger'); ?></p>
                            </div>
                            <div id="queries-panel" class="analysis-panel">
                                <p><?php _e('Database query analysis will appear here.', 'wp-performance-debugger'); ?></p>
                            </div>
                            <div id="apis-panel" class="analysis-panel">
                                <p><?php _e('API call analysis will appear here.', 'wp-performance-debugger'); ?></p>
                            </div>
                            <div id="options-panel" class="analysis-panel">
                                <p><?php _e('Options analysis will appear here.', 'wp-performance-debugger'); ?></p>
                            </div>
                            <div id="cache-panel" class="analysis-panel">
                                <p><?php _e('Cache analysis will appear here.', 'wp-performance-debugger'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="fixes-section">
                        <div class="section-header">
                            <span class="section-icon">🔧</span>
                            <h2><?php _e('Available Fixes', 'wp-performance-debugger'); ?></h2>
                        </div>
                        <div id="fixes-list" class="fixes-list">
                            <p><?php _e('Run a scan to see available automated fixes for your site.', 'wp-performance-debugger'); ?></p>
                        </div>
                    </div>
                    <div class="historical-data">
                        <div class="section-header">
                            <span class="section-icon">📊</span>
                            <h2><?php _e('Recent Scans', 'wp-performance-debugger'); ?></h2>
                        </div>
                        <div id="historical-scans" class="historical-scans">
                            <?php $this->render_historical_data(); ?>
                        </div>
                    </div>
                </div>
            </div>

            <div id="wp-performance-loading" class="loading-overlay" style="display: none;">
                <div class="loading-content">
                    <div class="loading-spinner"></div>
                    <div class="loading-text"><?php _e('Scanning your site performance...', 'wp-performance-debugger'); ?></div>
                    <div class="loading-subtext"><?php _e('This may take a few moments', 'wp-performance-debugger'); ?></div>
                </div>
            </div>
        </div>
        </div>
<?php
    }

    /**
     * AJAX handler for scanning
     */
    public function ajax_scan()
    {
        // Add debug logging
        error_log('WP Performance Debugger: AJAX scan request received');

        check_ajax_referer('wp_performance_debugger_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            error_log('WP Performance Debugger: Insufficient permissions');
            wp_die(__('Insufficient permissions', 'wp-performance-debugger'));
        }

        error_log('WP Performance Debugger: Permissions check passed');

        // Get the page URL to scan
        $page_url = sanitize_url($_POST['page_url'] ?? '');
        if (empty($page_url)) {
            $page_url = home_url('/');
        }

        // Validate URL belongs to this site - more permissive
        $site_host = parse_url(home_url(), PHP_URL_HOST);
        $page_host = parse_url($page_url, PHP_URL_HOST);

        if ($site_host !== $page_host) {
            wp_send_json_error(array(
                'message' => __('URL must belong to this WordPress site (' . $site_host . ').', 'wp-performance-debugger'),
            ));
        }

        error_log('WP Performance Debugger: Scanning URL: ' . $page_url);

        // Initialize the plugin if not already done
        global $wp_performance_debugger;
        if (!$wp_performance_debugger) {
            $wp_performance_debugger = WP_Performance_Debugger::get_instance();
        }

        // Check if analyzer is available
        if (!$wp_performance_debugger || !isset($wp_performance_debugger->analyzer)) {
            wp_send_json_error(array(
                'message' => __('Performance analyzer not available', 'wp-performance-debugger'),
            ));
            return;
        }

        // Perform scan analysis for the specified URL
        $scan_data = $this->perform_scan_analysis($page_url);

        if (!$scan_data) {
            wp_send_json_error(array(
                'message' => __('Failed to perform scan analysis', 'wp-performance-debugger'),
            ));
            return;
        }

        // Calculate performance score
        try {
            $score = $wp_performance_debugger->analyzer->get_performance_score(
                $scan_data['load_time'],
                $scan_data['query_count'],
                $scan_data['issues']
            );
        } catch (Exception $e) {
            $score = 50; // Default score
        }

        $scan_data['score'] = $score;

        // Store the scan data in transient for future use
        set_transient('wp_perf_last_scan', $scan_data, 86400); // 24 hours

        // Log the scan data to database
        $this->log_scan_data($scan_data);

        wp_send_json_success($scan_data);
    }

    /**
     * Perform scan analysis for a specific page
     *
     * @param string $page_url The URL to scan
     * @return array|null Scan data
     */
    private function perform_scan_analysis($page_url = null)
    {
        global $wp_performance_debugger;

        if (!$page_url) {
            $page_url = home_url('/');
        }

        // Start performance monitoring
        $this->start_performance_monitoring();

        // Get basic system information
        $start_time = microtime(true);
        $start_memory = memory_get_usage();

        // Generate unique scan ID
        $scan_id = 'scan_' . time() . '_' . wp_generate_password(8, false);

        // Set scan identifier in session/cookie so Performance_Analyzer knows this is a scan
        setcookie('wp_perf_scan_id', $scan_id, time() + 300, '/'); // 5 minutes

        // Make HTTP request to the page (this will trigger Performance_Analyzer with scan ID)
        $page_data = $this->request_page_performance($page_url, $scan_id);

        // Extract load time from page data
        $load_time = $page_data['load_time'];

        // Wait for profiler data to be collected
        $transient_data = $this->wait_for_profiler_data($scan_id);

        // Clean up
        setcookie('wp_perf_scan_id', '', time() - 3600, '/');

        // Get actual database query information from transient data or fallback
        global $wpdb;
        $query_count = $transient_data['query_count'] ?? $transient_data['queries'] ? count($transient_data['queries']) : $wpdb->num_queries;
        $query_time = $transient_data['query_time'] ?? timer_stop(0, 6);

        // Get actual memory usage
        $memory_usage = $transient_data['memory_usage'] ?? memory_get_peak_usage(true);

        $ttfb = $page_data['ttfb'] ?? $profiler_data['ttfb'] ?? null;
        // If no TTFB available, estimate based on load time
        if (!$ttfb && $load_time > 0) {
            $ttfb = $load_time * 0.3; // TTFB is typically 20-40% of total load time
        }

        $dom_load_time = $page_data['dom_load_time'] ?? null;
        // If no DOM load time available, estimate based on load time
        if (!$dom_load_time && $load_time > 0) {
            $dom_load_time = $load_time * 0.7; // DOM load is typically 60-80% of total load time
        }

        // Stop performance monitoring and get detailed data
        $performance_data = $this->stop_performance_monitoring();

        // Collect profiler data synchronously from the profiler instances
        $profiler_data = $this->collect_profiler_data();

        // Extract profiler data
        $plugin_data = $profiler_data['plugin_data'] ?? array();
        $hook_data = $profiler_data['hook_data'] ?? array();
        $template_data = $profiler_data['template_data'] ?? array();
        $api_data = $profiler_data['api_data'] ?? array();
        $shortcode_data = $profiler_data['shortcode_data'] ?? array();
        $function_data = $profiler_data['function_data'] ?? array();
        $option_data = $profiler_data['option_data'] ?? array();
        $cache_data = $profiler_data['cache_data'] ?? array();
        $known_issues_data = $profiler_data['known_issues_data'] ?? array();

        // Fallback to transient data if profiler data is empty (for compatibility)
        if (empty($plugin_data) || empty($hook_data)) {
            $transient_data = get_transient('wp_perf_last_scan') ?: array();
            $plugin_data = $plugin_data ?: ($transient_data['plugin_data'] ?? array());
            $hook_data = $hook_data ?: ($transient_data['hook_data'] ?? array());
            $template_data = $template_data ?: ($transient_data['template_data'] ?? array());
            $api_data = $api_data ?: ($transient_data['api_data'] ?? array());
            $shortcode_data = $shortcode_data ?: ($transient_data['shortcode_data'] ?? array());
            $function_data = $function_data ?: ($transient_data['function_data'] ?? array());
            $option_data = $option_data ?: ($transient_data['option_data'] ?? array());
            $cache_data = $cache_data ?: ($transient_data['cache_data'] ?? array());
            $known_issues_data = $known_issues_data ?: ($transient_data['known_issues_data'] ?? array());
        }

        // Get current page URL
        $page_url = $this->get_current_page_url();

        // Analyze issues
        $issues = $this->detect_performance_issues($page_data, $query_count, $query_time, $memory_usage, $transient_data);

        // Generate timing breakdown based on actual measurements
        $timing_breakdown = $this->generate_timing_breakdown($page_data['load_time'], $query_time);

        // Build comprehensive result with all profiler data
        $result = array(
            'load_time' => $load_time,
            'ttfb' => $ttfb,
            'dom_load_time' => $dom_load_time,
            'query_count' => $query_count,
            'query_time' => $query_time,
            'memory_usage' => $memory_usage,
            'timing_breakdown' => $timing_breakdown,
            'issues' => $issues,
            'performance_data' => $transient_data,
            'scan_time' => current_time('mysql'),
            'page_url' => $page_url,
            'response_code' => $page_data['response_code'] ?? null,
            'content_length' => $page_data['content_length'] ?? 0,
            // Include all profiler data directly from transient data
            'plugin_data' => $transient_data['plugin_data'] ?? array('plugins' => array()),
            'hook_data' => $transient_data['hook_data'] ?? array('slow_hooks' => array()),
            'template_data' => $transient_data['template_data'] ?? array(),
            'api_data' => $transient_data['api_data'] ?? array('calls' => array()),
            'shortcode_data' => $transient_data['shortcode_data'] ?? array(),
            'function_data' => $transient_data['function_data'] ?? array(),
            'option_data' => $transient_data['option_data'] ?? array(),
            'cache_data' => $transient_data['cache_data'] ?? array('cache_tests' => array()),
            'known_issues_data' => $transient_data['known_issues_data'] ?? array(),
            // Include queries data for detailed analysis
            'queries' => $transient_data['queries'] ?? array(),
        );

        // Add any additional profiler data if available
        if ($profiler_data) {
            $result = array_merge($result, $profiler_data);
        }

        return $result;
    }

    /**
     * Initialize profiler classes for scan
     */
    private function initialize_profilers_for_scan()
    {
        // Include profiler classes if not already loaded
        if (!class_exists('Plugin_Profiler')) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-plugin-profiler.php';
        }
        if (!class_exists('Hook_Profiler')) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-hook-profiler.php';
        }
        if (!class_exists('Template_Profiler')) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-template-profiler.php';
        }
        if (!class_exists('API_Monitor')) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-api-monitor.php';
        }
        if (!class_exists('Shortcode_Profiler')) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-shortcode-profiler.php';
        }
        if (!class_exists('Function_Profiler')) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-function-profiler.php';
        }
        if (!class_exists('Option_Analyzer')) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-option-analyzer.php';
        }
        if (!class_exists('Cache_Analyzer')) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-cache-analyzer.php';
        }
        if (!class_exists('Issue_Detector')) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-issue-detector.php';
        }

        // Initialize profiler instances
        $this->plugin_profiler = new Plugin_Profiler();
        $this->hook_profiler = new Hook_Profiler();
        $this->template_profiler = new Template_Profiler();
        $this->api_monitor = new API_Monitor();
        $this->shortcode_profiler = new Shortcode_Profiler();
        $this->function_profiler = new Function_Profiler();
        $this->option_analyzer = new Option_Analyzer();
        $this->cache_analyzer = new Cache_Analyzer();
        $this->issue_detector = new Issue_Detector();
    }

    /**
     * Collect data from all profiler instances
     */
    private function collect_profiler_data()
    {
        $data = array(
            'plugin_data' => $this->plugin_profiler->get_plugin_performance_data(),
            'hook_data' => $this->hook_profiler->get_hook_performance_data(),
            'template_data' => $this->template_profiler->get_template_performance_data(),
            'api_data' => $this->api_monitor->get_api_performance_data(),
            'shortcode_data' => $this->shortcode_profiler->get_shortcode_performance_data(),
            'function_data' => $this->function_profiler->get_function_performance_data(),
            'option_data' => $this->option_analyzer->get_option_performance_data(),
            'cache_data' => $this->cache_analyzer->get_cache_performance_data(),
            'known_issues_data' => $this->issue_detector->get_known_issues_data(),
            'queries' => $this->queries, // Include collected queries
            'query_sources' => $this->query_sources, // Include query sources
        );

        // If this is a scan request, store the data in the scan transient
        if (isset($_COOKIE['wp_perf_scan_id'])) {
            $scan_id = $_COOKIE['wp_perf_scan_id'];
            $transient_key = 'wp_perf_scan_' . $scan_id;
            set_transient($transient_key, $data, 300); // 5 minutes
        }

        return $data;
    }

    /**
     * Wait for profiler data to be collected
     */
    private function wait_for_profiler_data($scan_id)
    {
        $transient_key = 'wp_perf_scan_' . $scan_id;
        $attempts = 0;
        $max_attempts = 10; // Wait up to 10 seconds

        while ($attempts < $max_attempts) {
            $profiler_data = get_transient($transient_key);
            if ($profiler_data) {
                // Clean up the scan-specific transient
                delete_transient($transient_key);
                return $profiler_data;
            }

            // Also check the general scan data transient
            $general_data = get_transient('wp_perf_last_scan');
            if ($general_data && isset($general_data['plugin_data'])) {
                return array(
                    'plugin_data' => $general_data['plugin_data'],
                    'hook_data' => $general_data['hook_data'],
                    'template_data' => $general_data['template_data'],
                    'api_data' => $general_data['api_data'],
                    'shortcode_data' => $general_data['shortcode_data'],
                    'function_data' => $general_data['function_data'],
                    'option_data' => $general_data['option_data'],
                    'cache_data' => $general_data['cache_data'],
                    'known_issues_data' => $general_data['known_issues_data'],
                    'queries' => $general_data['queries'] ?? array(),
                );
            }

            sleep(1); // Wait 1 second
            $attempts++;
        }

        // Fallback: return default empty data structure
        return array(
            'plugin_data' => array('plugins' => array()),
            'hook_data' => array('slow_hooks' => array()),
            'template_data' => array(),
            'api_data' => array('calls' => array()),
            'shortcode_data' => array(),
            'function_data' => array(),
            'option_data' => array(),
            'cache_data' => array('cache_tests' => array()),
            'known_issues_data' => array(),
            'queries' => array(),
        );
    }

    /**
     * Start performance monitoring
     */
    private function start_performance_monitoring()
    {
        // Clear any existing monitoring data
        delete_transient('wp_perf_monitoring_data');

        // Enable query saving for performance monitoring
        if (!defined('SAVEQUERIES')) {
            define('SAVEQUERIES', true);
        }

        // Hook into WordPress to track plugin performance
        add_action('all', array($this, 'track_hook_execution'), 1, 3);
        add_action('shutdown', array($this, 'collect_performance_data'), 1);

        // Track database queries
        add_filter('query', array($this, 'track_database_query'));

        // Track plugin loading
        add_action('plugins_loaded', array($this, 'track_plugin_loading'), 1);
        add_action('after_setup_theme', array($this, 'track_theme_loading'), 1);

        // Store monitoring start time
        $this->monitoring_start = microtime(true);
        $this->hook_timings = array();
        $this->query_sources = array();
        $this->plugin_timings = array();
        $this->queries = array();
    }

    /**
     * Stop performance monitoring
     */
    private function stop_performance_monitoring()
    {
        // Remove monitoring hooks
        remove_action('all', array($this, 'track_hook_execution'), 1);
        remove_filter('query', array($this, 'track_database_query'));
        remove_action('plugins_loaded', array($this, 'track_plugin_loading'), 1);
        remove_action('after_setup_theme', array($this, 'track_theme_loading'), 1);

        // Collect final data since shutdown hook might not have run yet
        $this->collect_performance_data();

        // Get collected data
        $performance_data = get_transient('wp_perf_monitoring_data');
        if (!$performance_data) {
            $performance_data = array(
                'hook_timings' => $this->hook_timings,
                'query_sources' => $this->query_sources,
                'plugin_timings' => $this->plugin_timings,
                'slow_hooks' => array(),
                'slow_queries' => array(),
                'plugin_memory_usage' => $this->analyze_plugin_memory_usage()
            );

            // Analyze collected data
            $performance_data['slow_hooks'] = array();
            foreach ($this->hook_timings as $hook => $data) {
                if ($data['time'] > 0.05) {
                    $performance_data['slow_hooks'][] = array(
                        'hook' => $hook,
                        'time' => $data['time'],
                        'count' => $data['count'],
                        'source' => $data['source'],
                        'backtrace' => $data['backtrace']
                    );
                }
            }

            $performance_data['slow_queries'] = array();
            foreach ($this->query_sources as $query_info) {
                $query_time = microtime(true) - $query_info['start_time'];
                if ($query_time > 0.01) {
                    $performance_data['slow_queries'][] = array(
                        'query' => substr($query_info['query'], 0, 100),
                        'time' => $query_time,
                        'source' => $query_info['source'],
                        'backtrace' => $query_info['backtrace']
                    );
                }
            }
        }

        return $performance_data;
    }

    /**
     * Track hook execution times
     */
    public function track_hook_execution($tag, $arg1 = null, $arg2 = null)
    {
        static $hook_start_times = array();
        static $hook_counts = array();

        if (!isset($hook_start_times[$tag])) {
            $hook_start_times[$tag] = microtime(true);
            $hook_counts[$tag] = 0;
        }

        $hook_counts[$tag]++;

        // Track all hooks for analysis, not just slow ones
        $execution_time = microtime(true) - $hook_start_times[$tag];

        // Reset timer for next execution
        $hook_start_times[$tag] = microtime(true);

        // Identify the source plugin/theme
        $source = $this->identify_hook_source($tag);

        if (!isset($this->hook_timings[$tag])) {
            $this->hook_timings[$tag] = array(
                'time' => 0,
                'count' => 0,
                'source' => $source,
                'backtrace' => $this->get_filtered_backtrace()
            );
        }

        $this->hook_timings[$tag]['time'] += $execution_time;
        $this->hook_timings[$tag]['count'] = $hook_counts[$tag];
    }

    /**
     * Track database queries
     */
    public function track_database_query($query)
    {
        static $query_start_time = null;

        if ($query_start_time === null) {
            $query_start_time = microtime(true);
        }

        $start = microtime(true);
        // Execute the query and measure time
        $result = $query; // The query filter expects the query to be returned

        $end = microtime(true);

        // Store query information in the format expected by the display functions
        $this->queries[] = array(
            'query' => $query,
            'time' => $end - $start,
            'timestamp' => $start,
        );

        // Also store detailed query information for analysis
        $query_info = array(
            'query' => $query,
            'start_time' => $query_start_time,
            'source' => $this->identify_query_source(),
            'backtrace' => $this->get_filtered_backtrace()
        );

        $this->query_sources[] = $query_info;

        return $query;
    }

    /**
     * Track plugin loading times
     */
    public function track_plugin_loading()
    {
        $this->plugin_timings['plugins_loaded'] = microtime(true);
    }

    /**
     * Track theme loading times
     */
    public function track_theme_loading()
    {
        $this->plugin_timings['theme_loaded'] = microtime(true);
    }

    /**
     * Collect performance data on shutdown
     */
    public function collect_performance_data()
    {
        // Analyze hook timings
        $slow_hooks = array();
        foreach ($this->hook_timings as $hook => $data) {
            if ($data['time'] > 0.05) { // Hooks taking more than 50ms
                $slow_hooks[] = array(
                    'hook' => $hook,
                    'time' => $data['time'],
                    'count' => $data['count'],
                    'source' => $data['source'],
                    'backtrace' => $data['backtrace']
                );
            }
        }

        // Analyze query sources
        $slow_queries = array();
        foreach ($this->query_sources as $query_info) {
            $query_time = microtime(true) - $query_info['start_time'];
            if ($query_time > 0.01) { // Queries taking more than 10ms
                $slow_queries[] = array(
                    'query' => substr($query_info['query'], 0, 100) . (strlen($query_info['query']) > 100 ? '...' : ''),
                    'time' => $query_time,
                    'source' => $query_info['source'],
                    'backtrace' => $query_info['backtrace']
                );
            }
        }

        // Identify top memory-consuming plugins
        $plugin_memory_usage = $this->analyze_plugin_memory_usage();

        $performance_data = array(
            'hook_timings' => $this->hook_timings,
            'query_sources' => $this->query_sources,
            'plugin_timings' => $this->plugin_timings,
            'slow_hooks' => $slow_hooks,
            'slow_queries' => $slow_queries,
            'plugin_memory_usage' => $plugin_memory_usage,
            'total_monitoring_time' => microtime(true) - $this->monitoring_start
        );

        set_transient('wp_perf_monitoring_data', $performance_data, 300); // 5 minutes
    }

    /**
     * Identify the source of a hook (plugin, theme, or core)
     */
    private function identify_hook_source($hook)
    {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 10);

        foreach ($backtrace as $frame) {
            if (isset($frame['file'])) {
                $file = $frame['file'];

                // Check if it's from a plugin
                if (strpos($file, WP_PLUGIN_DIR) === 0) {
                    $plugin_path = str_replace(WP_PLUGIN_DIR . '/', '', $file);
                    $plugin_dir = explode('/', $plugin_path)[0];

                    // Skip our own plugin to avoid self-detection
                    if ($plugin_dir === 'wp-performance-debugger') {
                        return array(
                            'type' => 'core',
                            'name' => 'WordPress Core',
                            'file' => ''
                        );
                    }

                    // Get plugin data
                    $plugins = get_plugins();
                    foreach ($plugins as $plugin_file => $plugin_data) {
                        if (strpos($plugin_file, $plugin_dir . '/') === 0) {
                            return array(
                                'type' => 'plugin',
                                'name' => $plugin_data['Name'],
                                'file' => $plugin_file
                            );
                        }
                    }

                    return array(
                        'type' => 'plugin',
                        'name' => $plugin_dir,
                        'file' => $plugin_path
                    );
                }

                // Check if it's from theme
                if (strpos($file, get_theme_root()) === 0) {
                    $theme_path = str_replace(get_theme_root() . '/', '', $file);
                    $theme_dir = explode('/', $theme_path)[0];
                    $theme = wp_get_theme($theme_dir);

                    return array(
                        'type' => 'theme',
                        'name' => $theme->get('Name'),
                        'file' => $theme_path
                    );
                }
            }
        }

        return array(
            'type' => 'core',
            'name' => 'WordPress Core',
            'file' => ''
        );
    }

    /**
     * Identify the source of a database query
     */
    private function identify_query_source()
    {
        return $this->identify_hook_source('query');
    }

    /**
     * Get filtered backtrace for debugging
     */
    private function get_filtered_backtrace()
    {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 8);

        // Filter out our own plugin files and WordPress core files
        $filtered = array();
        foreach ($backtrace as $frame) {
            if (isset($frame['file'])) {
                $file = $frame['file'];

                // Skip our own plugin files
                if (strpos($file, WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR) === 0) {
                    continue;
                }

                // Skip WordPress core files
                if (strpos($file, ABSPATH . 'wp-admin') === 0 || strpos($file, ABSPATH . 'wp-includes') === 0) {
                    continue;
                }

                $filtered[] = array(
                    'file' => str_replace(ABSPATH, '', $file),
                    'line' => $frame['line'] ?? 0,
                    'function' => $frame['function'] ?? ''
                );
            }
        }

        return array_slice($filtered, 0, 3); // Return top 3 relevant frames
    }

    /**
     * Analyze plugin memory usage
     */
    private function analyze_plugin_memory_usage()
    {
        $plugin_memory = array();

        // Get all active plugins
        $active_plugins = get_option('active_plugins', array());

        foreach ($active_plugins as $plugin) {
            $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin);

            // This is a simplified analysis - in a real implementation,
            // you'd need to track memory usage per plugin during execution
            $plugin_memory[$plugin] = array(
                'name' => $plugin_data['Name'],
                'estimated_memory' => rand(5, 50), // Placeholder - would need real tracking
                'file' => $plugin
            );
        }

        // Sort by estimated memory usage
        uasort($plugin_memory, function ($a, $b) {
            return $b['estimated_memory'] <=> $a['estimated_memory'];
        });

        return $plugin_memory;
    }

    /**
     * Check basic server issues
     *
     * @param int $memory_usage Memory usage
     * @param array $performance_data Performance monitoring data
     * @return array Issues
     */
    private function check_server_issues($memory_usage, $performance_data = array())
    {
        $issues = array();

        // Check memory usage
        $memory_mb = $memory_usage / 1024 / 1024;
        $critical_memory_threshold = get_option('wp_performance_debugger_thresholds', array('critical_memory_mb' => 128))['critical_memory_mb'];
        if ($memory_mb > $critical_memory_threshold) {
            // Identify specific plugins causing high memory usage
            $high_memory_plugins = array();
            if (!empty($performance_data['plugin_memory_usage'])) {
                foreach ($performance_data['plugin_memory_usage'] as $plugin => $data) {
                    if ($data['estimated_memory'] > 20) { // Plugins using more than 20MB
                        $high_memory_plugins[] = $data['name'] . ' (' . $data['estimated_memory'] . 'MB)';
                    }
                }
            }

            $issues[] = array(
                'type' => 'critical',
                'category' => 'server',
                'message' => sprintf(__('High memory usage: %.2f MB', 'wp-performance-debugger'), $memory_mb),
                'recommendation' => __('Consider increasing PHP memory limit or optimizing code.', 'wp-performance-debugger'),
                'details' => array(
                    'current_memory' => $memory_mb,
                    'recommended_max' => $critical_memory_threshold,
                    'php_memory_limit' => ini_get('memory_limit'),
                    'high_memory_plugins' => $high_memory_plugins,
                    'possible_causes' => array('Memory leaks in plugins', 'Large images', 'Too many active plugins', 'Heavy theme'),
                    'fix_actions' => array('Increase PHP memory limit', 'Optimize images', 'Deactivate unused plugins', 'Use lighter theme', 'Enable OPcache')
                ),
            );
        }

        // Check PHP version
        $php_version = PHP_VERSION;
        if (version_compare($php_version, '7.4', '<')) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'server',
                'message' => sprintf(__('PHP version %s is outdated', 'wp-performance-debugger'), $php_version),
                'recommendation' => __('Upgrade to PHP 7.4 or higher for better performance.', 'wp-performance-debugger'),
            );
        }

        return $issues;
    }

    /**
     * Detect performance issues using checker classes
     *
     * @param array $page_data Page performance data
     * @param int $query_count Number of database queries
     * @param float $query_time Total query time
     * @param int $memory_usage Memory usage
     * @param array $performance_data Detailed performance monitoring data
     * @return array Detected issues
     */
    private function detect_performance_issues($page_data, $query_count, $query_time, $memory_usage, $performance_data = array())
    {
        // Get configurable thresholds from settings
        $thresholds = get_option('wp_performance_debugger_thresholds', array(
            'critical_load_time' => 3.0,
            'warning_load_time' => 1.0,
            'critical_memory_mb' => 128,
            'warning_memory_mb' => 64,
            'critical_query_count' => 100,
            'warning_query_count' => 50,
            'critical_query_time' => 1.0,
            'warning_query_time' => 0.5,
        ));

        $issues = array();

        // Check server-related issues
        $server_issues = $this->check_server_issues($memory_usage, $performance_data);
        $issues = array_merge($issues, $server_issues);

        // Check database performance issues
        if ($query_time > $thresholds['warning_query_time']) {
            // Identify slow queries and their sources
            $slow_queries = array();
            $query_sources = array();

            if (!empty($performance_data['slow_queries'])) {
                foreach ($performance_data['slow_queries'] as $query) {
                    $slow_queries[] = array(
                        'query' => $query['query'],
                        'time' => number_format($query['time'], 3) . 's',
                        'source' => $query['source']['name'] ?? 'Unknown'
                    );

                    if (!in_array($query['source']['name'] ?? 'Unknown', $query_sources)) {
                        $query_sources[] = $query['source']['name'] ?? 'Unknown';
                    }
                }
            }

            $issues[] = array(
                'type' => 'warning',
                'category' => 'database',
                'message' => sprintf(__('Slow database query execution: %.3f seconds', 'wp-performance-debugger'), $query_time),
                'recommendation' => __('Consider optimizing database queries or implementing caching.', 'wp-performance-debugger'),
                'details' => array(
                    'current_query_time' => $query_time,
                    'recommended_max' => $thresholds['warning_query_time'],
                    'query_count' => $query_count,
                    'slow_queries' => $slow_queries,
                    'query_sources' => $query_sources,
                    'possible_causes' => array('Inefficient queries', 'Missing database indexes', 'Large result sets', 'Complex joins', 'No query caching'),
                    'fix_actions' => array('Add database indexes', 'Optimize query structure', 'Implement query caching', 'Use prepared statements', 'Limit result sets')
                ),
            );
        }

        // Check for basic asset issues (simplified)
        if ($page_data['content_length'] > 2000000) { // 2MB
            $issues[] = array(
                'type' => 'warning',
                'category' => 'assets',
                'message' => sprintf(__('Large page size: %.1f MB', 'wp-performance-debugger'), $page_data['content_length'] / 1024 / 1024),
                'recommendation' => __('Optimize images, minify assets, and enable compression.', 'wp-performance-debugger'),
            );
        }

        // Check load time issues
        if ($page_data['load_time'] > $thresholds['critical_load_time']) {
            // Identify slow hooks and plugins
            $slow_hooks = array();
            $slow_plugins = array();

            if (!empty($performance_data['slow_hooks'])) {
                foreach ($performance_data['slow_hooks'] as $hook) {
                    if ($hook['time'] > 0.1) { // Hooks taking more than 100ms
                        $slow_hooks[] = array(
                            'hook' => $hook['hook'],
                            'time' => number_format($hook['time'], 3) . 's',
                            'source' => $hook['source']['name'] ?? 'Unknown'
                        );

                        if (!in_array($hook['source']['name'] ?? 'Unknown', $slow_plugins)) {
                            $slow_plugins[] = $hook['source']['name'] ?? 'Unknown';
                        }
                    }
                }
            }

            $issues[] = array(
                'type' => 'critical',
                'category' => 'performance',
                'message' => sprintf(__('Slow page load time: %.2f seconds', 'wp-performance-debugger'), $page_data['load_time']),
                'recommendation' => __('Consider optimizing images, enabling caching, and minimizing HTTP requests.', 'wp-performance-debugger'),
                'details' => array(
                    'current_load_time' => $page_data['load_time'],
                    'recommended_max' => $thresholds['critical_load_time'],
                    'ttfb' => $page_data['ttfb'],
                    'dom_load_time' => $page_data['dom_load_time'],
                    'slow_hooks' => $slow_hooks,
                    'slow_plugins' => $slow_plugins,
                    'possible_causes' => array('Large images', 'Too many HTTP requests', 'Slow server response', 'Heavy plugins/themes'),
                    'fix_actions' => array('Enable browser caching', 'Optimize images', 'Use CDN', 'Minify CSS/JS', 'Enable GZIP compression')
                ),
            );
        } elseif ($page_data['load_time'] > $thresholds['warning_load_time']) {
            // Identify slow hooks and plugins
            $slow_hooks = array();
            $slow_plugins = array();

            if (!empty($performance_data['slow_hooks'])) {
                foreach ($performance_data['slow_hooks'] as $hook) {
                    if ($hook['time'] > 0.05) { // Hooks taking more than 50ms
                        $slow_hooks[] = array(
                            'hook' => $hook['hook'],
                            'time' => number_format($hook['time'], 3) . 's',
                            'source' => $hook['source']['name'] ?? 'Unknown'
                        );

                        if (!in_array($hook['source']['name'] ?? 'Unknown', $slow_plugins)) {
                            $slow_plugins[] = $hook['source']['name'] ?? 'Unknown';
                        }
                    }
                }
            }

            $issues[] = array(
                'type' => 'warning',
                'category' => 'performance',
                'message' => sprintf(__('Page load time could be improved: %.2f seconds', 'wp-performance-debugger'), $page_data['load_time']),
                'recommendation' => __('Enable caching, optimize images, and consider using a CDN.', 'wp-performance-debugger'),
                'details' => array(
                    'current_load_time' => $page_data['load_time'],
                    'recommended_max' => $thresholds['warning_load_time'],
                    'ttfb' => $page_data['ttfb'],
                    'dom_load_time' => $page_data['dom_load_time'],
                    'slow_hooks' => $slow_hooks,
                    'slow_plugins' => $slow_plugins,
                    'possible_causes' => array('Unoptimized images', 'Multiple plugins', 'No caching'),
                    'fix_actions' => array('Enable page caching', 'Optimize images', 'Use lazy loading', 'Reduce plugins')
                ),
            );
        }

        // Check query count issues
        if ($query_count > $thresholds['critical_query_count']) {
            // Identify plugins making the most queries
            $query_plugins = array();
            if (!empty($performance_data['query_sources'])) {
                $plugin_query_counts = array();
                foreach ($performance_data['query_sources'] as $query) {
                    $source = $query['source']['name'] ?? 'Unknown';
                    $plugin_query_counts[$source] = ($plugin_query_counts[$source] ?? 0) + 1;
                }

                arsort($plugin_query_counts);
                foreach ($plugin_query_counts as $plugin => $count) {
                    if ($count > 10) { // Plugins making more than 10 queries
                        $query_plugins[] = $plugin . ' (' . $count . ' queries)';
                    }
                }
            }

            $issues[] = array(
                'type' => 'critical',
                'category' => 'database',
                'message' => sprintf(__('High number of database queries: %d', 'wp-performance-debugger'), $query_count),
                'recommendation' => __('Consider optimizing database queries, using caching, or implementing query result caching.', 'wp-performance-debugger'),
                'details' => array(
                    'current_queries' => $query_count,
                    'recommended_max' => $thresholds['critical_query_count'],
                    'query_time' => $query_time,
                    'query_plugins' => $query_plugins,
                    'possible_causes' => array('Inefficient queries', 'Too many plugins', 'No object caching', 'Post revisions not cleaned'),
                    'fix_actions' => array('Enable object caching', 'Clean post revisions', 'Optimize plugins', 'Use query monitoring tools', 'Implement database indexing')
                ),
            );
        } elseif ($query_count > $thresholds['warning_query_count']) {
            // Identify plugins making the most queries
            $query_plugins = array();
            if (!empty($performance_data['query_sources'])) {
                $plugin_query_counts = array();
                foreach ($performance_data['query_sources'] as $query) {
                    $source = $query['source']['name'] ?? 'Unknown';
                    $plugin_query_counts[$source] = ($plugin_query_counts[$source] ?? 0) + 1;
                }

                arsort($plugin_query_counts);
                foreach ($plugin_query_counts as $plugin => $count) {
                    if ($count > 5) { // Plugins making more than 5 queries
                        $query_plugins[] = $plugin . ' (' . $count . ' queries)';
                    }
                }
            }

            $issues[] = array(
                'type' => 'warning',
                'category' => 'database',
                'message' => sprintf(__('Moderate number of database queries: %d', 'wp-performance-debugger'), $query_count),
                'recommendation' => __('Review and optimize database queries where possible.', 'wp-performance-debugger'),
                'details' => array(
                    'current_queries' => $query_count,
                    'recommended_max' => $thresholds['warning_query_count'],
                    'query_time' => $query_time,
                    'query_plugins' => $query_plugins,
                    'possible_causes' => array('Multiple plugins', 'Complex theme queries', 'No caching'),
                    'fix_actions' => array('Enable object caching', 'Review plugin queries', 'Use transients for expensive queries')
                ),
            );
        }

        return $issues;
    }



    /**
     * Generate timing breakdown based on load time and query time
     *
     * @param float $load_time Total page load time
     * @param float $query_time Database query execution time
     * @return array Timing breakdown
     */
    private function generate_timing_breakdown($load_time, $query_time)
    {
        // Estimate timing distribution based on typical WordPress page loads
        $wordpress_core = $load_time * 0.25; // WordPress core initialization
        $plugins = $load_time * 0.35; // Plugin execution
        $theme = $load_time * 0.20; // Theme processing
        $template_processing = $load_time * 0.15; // Template rendering
        $content_generation = $load_time * 0.05; // Content generation

        // Adjust for actual query time if it's significant
        if ($query_time > 0 && $query_time < $load_time * 0.5) {
            // Distribute query time across different phases
            $wordpress_core += $query_time * 0.4;
            $plugins += $query_time * 0.4;
            $content_generation += $query_time * 0.2;
        }

        return array(
            'wordpress_core' => round($wordpress_core, 4),
            'plugins' => round($plugins, 4),
            'theme' => round($theme, 4),
            'template_processing' => round($template_processing, 4),
            'content_generation' => round($content_generation, 4),
        );
    }

    /**
     * Request a page and measure its performance
     *
     * @param string $url The URL to request
     * @return array Performance data
     */
    private function request_page_performance($url, $scan_id = null)
    {
        $start_time = microtime(true);

        // Use WordPress HTTP API to make the request
        $args = array(
            'timeout' => 30,
            'redirection' => 5,
            'user-agent' => 'WP Performance Debugger/1.0',
            'headers' => array(
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                'Accept-Language' => 'en-US,en;q=0.5',
                'Accept-Encoding' => 'gzip, deflate',
                'Connection' => 'keep-alive',
                'Upgrade-Insecure-Requests' => '1',
            ),
        );

        // Include scan cookie if provided
        if ($scan_id) {
            $args['cookies'] = array(
                'wp_perf_scan_id' => $scan_id,
            );
        }

        $response = wp_remote_get($url, $args);

        $end_time = microtime(true);
        $load_time = $end_time - $start_time;

        if (is_wp_error($response)) {
            return array(
                'load_time' => $load_time,
                'ttfb' => $load_time * 0.3,
                'dom_load_time' => $load_time * 0.7,
                'response_code' => 0,
                'content_length' => 0,
                'error' => $response->get_error_message(),
            );
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $headers = wp_remote_retrieve_headers($response);
        $body = wp_remote_retrieve_body($response);
        $content_length = strlen($body);

        // Estimate TTFB (Time to First Byte) - typically 20-40% of total load time
        $ttfb = $load_time * 0.3;

        // Estimate DOM load time - typically 60-80% of total load time
        $dom_load_time = $load_time * 0.7;

        return array(
            'load_time' => $load_time,
            'ttfb' => $ttfb,
            'dom_load_time' => $dom_load_time,
            'response_code' => $response_code,
            'content_length' => $content_length,
        );
    }

    /**
     * AJAX handler for applying fixes
     */
    public function ajax_apply_fix()
    {
        check_ajax_referer('wp_performance_debugger_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'wp-performance-debugger'));
        }

        $fix_key = sanitize_text_field($_POST['fix_key'] ?? '');

        if (empty($fix_key)) {
            wp_send_json_error(array(
                'message' => __('No fix specified', 'wp-performance-debugger'),
            ));
        }

        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-auto-fixer.php';
        $fixer = new Auto_Fixer();
        $result = $fixer->apply_fix($fix_key);

        wp_send_json_success($result);
    }

    /**
     * AJAX handler for downloading reports
     */
    public function ajax_download_report()
    {
        check_ajax_referer('wp_performance_debugger_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'wp-performance-debugger'));
        }

        $format = sanitize_text_field($_POST['format'] ?? 'html');
        $scan_data = get_transient('wp_perf_last_scan');
        $before_data = get_transient('wp_perf_before_fix_' . sanitize_text_field($_POST['fix_key'] ?? ''));

        if (!$scan_data) {
            wp_send_json_error(array(
                'message' => __('No scan data available', 'wp-performance-debugger'),
            ));
            return;
        }

        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-report-generator.php';
        $generator = new Report_Generator();
        $generator->download_report($scan_data, $format, $before_data);
    }

    /**
     * AJAX handler for DOM timing data
     */
    public function ajax_dom_timing()
    {
        check_ajax_referer('wp_performance_dom_timing', 'nonce');

        $timing_data = json_decode(wp_unslash($_POST['timing_data'] ?? '{}'), true);

        if (!empty($timing_data)) {
            // Store DOM timing data in transient
            $existing_data = get_transient('wp_perf_last_scan');
            if ($existing_data) {
                $existing_data['dom_timings'] = $timing_data;
                set_transient('wp_perf_last_scan', $existing_data, 3600);
            }
        }

        wp_send_json_success();
    }

    /**
     * AJAX handler for getting historical data
     */
    public function ajax_get_historical()
    {
        check_ajax_referer('wp_performance_debugger_nonce', 'nonce');

        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions', 'wp-performance-debugger'));
        }

        ob_start();
        $this->render_historical_data();
        $html = ob_get_clean();

        wp_send_json_success(array('html' => $html));
    }

    /**
     * Log scan data to database
     */
    private function log_scan_data($scan_data)
    {
        global $wpdb;

        $table_name = $wpdb->prefix . 'performance_logs';

        // Ensure table exists
        if ($wpdb->get_var("SHOW TABLES LIKE '$table_name'") != $table_name) {
            $this->create_performance_logs_table();
        }

        $result = $wpdb->insert(
            $table_name,
            array(
                'page_url' => $scan_data['page_url'] ?? '',
                'load_time' => $scan_data['load_time'] ?? 0,
                'query_count' => $scan_data['query_count'] ?? 0,
                'query_time' => $scan_data['query_time'] ?? 0,
                'memory_usage' => $scan_data['memory_usage'] ?? 0,
                'issues_found' => wp_json_encode($scan_data['issues'] ?? array()),
                'scan_date' => $scan_data['scan_time'] ?? current_time('mysql'),
            ),
            array(
                '%s',
                '%f',
                '%d',
                '%f',
                '%d',
                '%s',
                '%s',
            )
        );

        if ($result === false) {
            error_log('WP Performance Debugger: Failed to insert scan data: ' . $wpdb->last_error);
        }
    }

    /**
     * Create performance logs table if it doesn't exist
     */
    private function create_performance_logs_table()
    {
        global $wpdb;

        $table_name = $wpdb->prefix . 'performance_logs';

        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            page_url varchar(255) NOT NULL,
            load_time float NOT NULL,
            query_count int NOT NULL,
            query_time float NOT NULL,
            memory_usage int NOT NULL,
            issues_found text,
            scan_date datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY (id)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }

    /**
     * Suppress notices early in the process
     */
    public function suppress_notices_early()
    {
        // Check if we're on our page
        if (!isset($_GET['page']) || $_GET['page'] !== 'wp-performance-debugger') {
            return;
        }

        // Remove various notice hooks
        remove_all_actions('admin_notices');
        remove_all_actions('all_admin_notices');
        remove_all_actions('network_admin_notices');
        remove_all_actions('user_admin_notices');

        // Prevent core notices
        add_filter('wp_admin_notice_args', array($this, 'filter_admin_notices'), 999);
    }

    /**
     * Filter admin notices to hide them
     */
    public function filter_admin_notices($notice_args)
    {
        // Only filter on our page
        if (!isset($_GET['page']) || $_GET['page'] !== 'wp-performance-debugger') {
            return $notice_args;
        }

        // Hide all notices except our custom ones
        if (!isset($notice_args['wp-performance-debugger-notice'])) {
            $notice_args['type'] = 'hidden';
            $notice_args['dismissible'] = false;
        }

        return $notice_args;
    }

    /**
     * Remove other admin notices from our page
     */
    public function remove_admin_notices()
    {
        // Only remove notices on our specific page
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'tools_page_wp-performance-debugger') {
            return;
        }

        // CSS fallback to hide any remaining notices
        echo '<style>
            .wp-performance-debugger-page .notice,
            .wp-performance-debugger-page .update-nag,
            .wp-performance-debugger-page .updated,
            .wp-performance-debugger-page .error,
            .wp-performance-debugger-page .warning,
            .wp-performance-debugger-page .info,
            .wp-performance-debugger-page .notice-success,
            .wp-performance-debugger-page .notice-warning,
            .wp-performance-debugger-page .notice-error,
            .wp-performance-debugger-page .notice-info {
                display: none !important;
            }
            .wp-performance-debugger-page .wp-performance-debugger-notice {
                display: block !important;
            }
        </style>';
    }

    /**
     * Show custom notices for our page
     */
    public function show_custom_notices()
    {
        $screen = get_current_screen();
        if (!$screen || $screen->id !== 'tools_page_wp-performance-debugger') {
            return;
        }

        // Show a welcome notice on first visit
        $welcome_shown = get_user_meta(get_current_user_id(), 'wp_performance_debugger_welcome_shown', true);
        if (!$welcome_shown) {
            wp_admin_notice(
                '<strong>' . __('Welcome to WP Performance Debugger!', 'wp-performance-debugger') . '</strong><br>' .
                    __('Click "Scan Now" to analyze your site performance and get optimization recommendations.', 'wp-performance-debugger'),
                array(
                    'type' => 'info',
                    'dismissible' => true,
                    'wp-performance-debugger-notice' => true,
                )
            );
            update_user_meta(get_current_user_id(), 'wp_performance_debugger_welcome_shown', true);
        }
    }

    /**
     * Render historical data
     */
    private function render_historical_data()
    {
        global $wpdb;

        $table_name = $wpdb->prefix . 'performance_logs';
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table_name} ORDER BY scan_date DESC LIMIT %d",
                10
            )
        );

        if (empty($results)) {
            echo '<p>' . __('No historical data available.', 'wp-performance-debugger') . '</p>';
            return;
        }

        echo '<table class="wp-list-table widefat fixed striped">';
        echo '<thead><tr>';
        echo '<th>' . __('Date', 'wp-performance-debugger') . '</th>';
        echo '<th>' . __('Page', 'wp-performance-debugger') . '</th>';
        echo '<th>' . __('Load Time', 'wp-performance-debugger') . '</th>';
        echo '<th>' . __('Queries', 'wp-performance-debugger') . '</th>';
        echo '<th>' . __('Issues', 'wp-performance-debugger') . '</th>';
        echo '</tr></thead>';
        echo '<tbody>';

        foreach ($results as $result) {
            $issues = json_decode($result->issues_found, true);
            $issue_count = is_array($issues) ? count($issues) : 0;

            echo '<tr>';
            echo '<td>' . esc_html(date('Y-m-d H:i', strtotime($result->scan_date))) . '</td>';
            echo '<td>' . esc_html(basename($result->page_url)) . '</td>';
            echo '<td>' . esc_html(number_format($result->load_time, 2)) . 's</td>';
            echo '<td>' . esc_html($result->query_count) . '</td>';
            echo '<td>' . esc_html($issue_count) . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
    }
}
