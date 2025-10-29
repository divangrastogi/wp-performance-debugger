<?php
/**
 * Performance Analyzer class
 *
 * Collects and analyzes WordPress performance metrics
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Performance_Analyzer class
 */
class Performance_Analyzer {

    /**
     * Start time of the page load
     *
     * @var float
     */
    private $start_time;

    /**
     * Database queries executed
     *
     * @var array
     */
    private $queries = array();

    /**
     * Memory usage at start
     *
     * @var int
     */
    private $start_memory;

    /**
     * Timing checkpoints
     *
     * @var array
     */
    private $timings = array();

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
    public function __construct() {
        $this->init_profilers();
        $this->init();
    }

    /**
     * Initialize profiler instances
     */
    private function init_profilers() {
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
     * Initialize the analyzer
     */
    private function init() {
        // Record start time and memory
        $this->start_time = microtime(true);
        $this->start_memory = memory_get_usage();

        // Record initial timing checkpoint
        $this->timings['wordpress_start'] = $this->start_time;

        // Hook into WordPress shutdown to collect final metrics
        add_action('shutdown', array($this, 'collect_final_metrics'), 999);

        // Track database queries
        $this->track_database_queries();

        // Track plugin execution times
        $this->track_plugin_performance();

        // Track WordPress loading phases
        $this->track_wordpress_phases();

        // Inject DOM timing measurement script
        $this->inject_dom_timing_script();
    }



    /**
     * Track database queries using wpdb filters
     */
    private function track_database_queries() {
        add_filter('query', array($this, 'log_query'), 999, 1);
    }

    public function log_query($query) {
        if (defined('SAVEQUERIES') && SAVEQUERIES) {
            global $wpdb;
            // Find the query in the $wpdb->queries array
            foreach ($wpdb->queries as $q) {
                if ($q[0] === $query) {
                    $this->queries[] = array(
                        'query' => $query,
                        'time' => $q[1],
                        'timestamp' => microtime(true),
                    );
                    return $query;
                }
            }
        }

        $this->queries[] = array(
            'query' => $query,
            'time' => 0, // Time is not accurately measurable here without SAVEQUERIES
            'timestamp' => microtime(true),
        );
        return $query;
    }

    /**
     * Track plugin performance by hooking into plugin loading
     */
    private function track_plugin_performance() {
        // This is a simplified approach - in a real implementation,
        // you'd need more sophisticated profiling
        add_action('plugins_loaded', array($this, 'record_plugins_loaded_time'), 999);
    }

    /**
     * Track WordPress loading phases for detailed timing
     */
    private function track_wordpress_phases() {
        // Record when plugins are loaded
        add_action('plugins_loaded', function() {
            $this->timings['plugins_loaded'] = microtime(true);
        }, 999);

        // Record when theme is loaded
        add_action('setup_theme', function() {
            $this->timings['theme_setup'] = microtime(true);
        }, 999);

        // Record when WordPress is initialized
        add_action('init', function() {
            $this->timings['wordpress_init'] = microtime(true);
        }, 999);

        // Record when template is loaded
        add_action('template_redirect', function() {
            $this->timings['template_redirect'] = microtime(true);
        }, 999);

        // Record when template is included
        add_action('template_include', function($template) {
            $this->timings['template_include'] = microtime(true);
            return $template;
        }, 999);

        // Record when wp_head is executed
        add_action('wp_head', function() {
            $this->timings['wp_head'] = microtime(true);
        }, 999);

        // Record when wp_footer is executed
        add_action('wp_footer', function() {
            $this->timings['wp_footer'] = microtime(true);
        }, 999);

        // Record when loop starts
        add_action('loop_start', function() {
            $this->timings['loop_start'] = microtime(true);
        }, 999);

        // Record when loop ends
        add_action('loop_end', function() {
            $this->timings['loop_end'] = microtime(true);
        }, 999);
    }

    /**
     * Inject JavaScript to measure DOM load times
     */
    private function inject_dom_timing_script() {
        add_action('wp_footer', function() {
            ?>
            <script type="text/javascript">
                (function() {
                    var timingData = {
                        dom_ready: 0,
                        dom_load: 0,
                        dom_content_loaded: 0
                    };

                    // Measure DOM Content Loaded
                    document.addEventListener('DOMContentLoaded', function() {
                        timingData.dom_content_loaded = performance.now();
                    });

                    // Measure DOM Ready (jQuery ready or native equivalent)
                    if (window.jQuery) {
                        jQuery(document).ready(function() {
                            timingData.dom_ready = performance.now();
                        });
                    } else {
                        document.addEventListener('DOMContentLoaded', function() {
                            timingData.dom_ready = performance.now();
                        });
                    }

                    // Measure Load Event
                    window.addEventListener('load', function() {
                        timingData.dom_load = performance.now();

                        // Send timing data via AJAX
                        var xhr = new XMLHttpRequest();
                        xhr.open('POST', '<?php echo admin_url('admin-ajax.php'); ?>', true);
                        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
                        xhr.send('action=wp_performance_dom_timing&timing_data=' + encodeURIComponent(JSON.stringify(timingData)) + '&nonce=<?php echo wp_create_nonce('wp_performance_dom_timing'); ?>');
                    });
                })();
            </script>
            <?php
        }, 999);
    }

    /**
     * Record time when plugins are loaded
     */
    public function record_plugins_loaded_time() {
        // Store this in a transient or option for later analysis
        $plugins_loaded_time = microtime(true) - $this->start_time;
        set_transient('wp_perf_plugins_loaded_time', $plugins_loaded_time, 60);
    }

    /**
     * Collect final performance metrics on shutdown
     */
    public function collect_final_metrics() {
        global $wpdb;

        // Calculate total load time
        $end_time = microtime(true);
        $total_load_time = $end_time - $this->start_time;

        // Calculate TTFB (Time to First Byte) - approximate using template_redirect
        $ttfb = isset($this->timings['template_redirect']) ? $this->timings['template_redirect'] - $this->start_time : null;

        // Calculate memory usage
        $end_memory = memory_get_usage();
        $memory_used = $end_memory - $this->start_memory;

        // Count queries
        $query_count = count($this->queries);
        $total_query_time = array_sum(array_column($this->queries, 'time'));

        // Calculate detailed timing breakdown
        $timing_breakdown = $this->calculate_timing_breakdown($end_time);

        // Get current page URL
        $page_url = $this->get_current_page_url();

        // Analyze issues
        $issues = $this->analyze_issues($total_load_time, $query_count, $total_query_time, $memory_used, $timing_breakdown);

        // Store metrics in database if logging is enabled
        if (get_option('wp_performance_debugger_settings')['enable_logging']) {
            $this->store_metrics($page_url, $total_load_time, $query_count, $total_query_time, $memory_used, $issues, $timing_breakdown, $ttfb);
        }

        // Get additional performance data
        $plugin_data = $this->plugin_profiler->get_plugin_performance_data();
        $hook_data = $this->hook_profiler->get_hook_performance_data();
        $template_data = $this->template_profiler->get_template_performance_data();
        $api_data = $this->api_monitor->get_api_performance_data();
        $shortcode_data = $this->shortcode_profiler->get_shortcode_performance_data();

        // Check if this is a scan request
        $scan_id = isset($_COOKIE['wp_perf_scan_id']) ? $_COOKIE['wp_perf_scan_id'] : null;
        $transient_key = $scan_id ? 'wp_perf_scan_' . $scan_id : 'wp_perf_last_scan';

        // Store in transient for immediate access by admin dashboard
        set_transient($transient_key, array(
            'load_time' => $total_load_time,
            'ttfb' => $ttfb,
            'query_count' => $query_count,
            'query_time' => $total_query_time,
            'memory_usage' => $memory_used,
            'timing_breakdown' => $timing_breakdown,
            'issues' => $issues,
            'queries' => $this->queries,
            'plugin_data' => $plugin_data,
            'hook_data' => $hook_data,
            'template_data' => $template_data,
            'api_data' => $api_data,
            'shortcode_data' => $shortcode_data,
            'function_data' => $this->function_profiler->get_function_performance_data(),
            'option_data' => $this->option_analyzer->get_option_performance_data(),
            'cache_data' => $this->cache_analyzer->get_cache_performance_data(),
            'known_issues_data' => $this->issue_detector->get_known_issues_data(),
            'scan_time' => current_time('mysql'),
        ), 3600); // Store for 1 hour

        // Also store in the default location for backward compatibility
        if ($scan_id) {
            set_transient('wp_perf_last_scan', get_transient($transient_key), 3600);
        }
    }

    /**
     * Get current page URL
     *
     * @return string
     */
    private function get_current_page_url() {
        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
            $protocol = 'https://';
        } else {
            $protocol = 'http://';
        }

        $host = $_SERVER['HTTP_HOST'];
        $uri = $_SERVER['REQUEST_URI'];

        return $protocol . $host . $uri;
    }

    /**
     * Calculate detailed timing breakdown
     *
     * @param float $end_time End time
     * @return array Timing breakdown
     */
    private function calculate_timing_breakdown($end_time) {
        $breakdown = array();

        // Calculate time spent in each phase
        $breakdown['wordpress_core'] = isset($this->timings['plugins_loaded']) ?
            $this->timings['plugins_loaded'] - $this->timings['wordpress_start'] : 0;

        $breakdown['plugins'] = isset($this->timings['plugins_loaded']) && isset($this->timings['theme_setup']) ?
            $this->timings['theme_setup'] - $this->timings['plugins_loaded'] : 0;

        $breakdown['theme'] = isset($this->timings['theme_setup']) && isset($this->timings['template_redirect']) ?
            $this->timings['template_redirect'] - $this->timings['theme_setup'] : 0;

        $breakdown['template_processing'] = isset($this->timings['template_redirect']) && isset($this->timings['wp_head']) ?
            $this->timings['wp_head'] - $this->timings['template_redirect'] : 0;

        $breakdown['content_generation'] = isset($this->timings['wp_head']) && isset($this->timings['wp_footer']) ?
            $this->timings['wp_footer'] - $this->timings['wp_head'] : 0;

        $breakdown['footer_processing'] = isset($this->timings['wp_footer']) ?
            $end_time - $this->timings['wp_footer'] : 0;

        return $breakdown;
    }

    /**
     * Analyze performance issues
     *
     * @param float $load_time Total load time
     * @param int $query_count Number of queries
     * @param float $query_time Total query time
     * @param int $memory_usage Memory used
     * @param array $timing_breakdown Detailed timing breakdown
     * @return array Issues found
     */
    private function analyze_issues($load_time, $query_count, $query_time, $memory_usage, $timing_breakdown = array()) {
        $issues = array();

        // Check load time
        if ($load_time > 3.0) {
            $issues[] = array(
                'type' => 'critical',
                'category' => 'load_time',
                'message' => sprintf(__('Page load time is %.2f seconds, which is too slow.', 'wp-performance-debugger'), $load_time),
                'recommendation' => __('Consider optimizing images, enabling caching, and reducing database queries.', 'wp-performance-debugger'),
            );
        } elseif ($load_time > 1.0) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'load_time',
                'message' => sprintf(__('Page load time is %.2f seconds, could be faster.', 'wp-performance-debugger'), $load_time),
                'recommendation' => __('Enable caching and optimize assets.', 'wp-performance-debugger'),
            );
        }

        // Use specialized checkers
        $database_checker = new Database_Checker();
        $issues = array_merge($issues, $database_checker->check_performance($this->queries));

        $asset_checker = new Asset_Checker();
        $issues = array_merge($issues, $asset_checker->check_performance());

        $issues = array_merge($issues, $this->plugin_profiler->check_performance());
        $issues = array_merge($issues, $this->hook_profiler->check_performance());
        $issues = array_merge($issues, $this->template_profiler->check_performance());
        $issues = array_merge($issues, $this->api_monitor->check_performance());
        $issues = array_merge($issues, $this->shortcode_profiler->check_performance());
        $issues = array_merge($issues, $this->function_profiler->check_performance());
        $issues = array_merge($issues, $this->option_analyzer->check_performance());
        $issues = array_merge($issues, $this->cache_analyzer->check_performance());
        $issues = array_merge($issues, $this->issue_detector->check_known_issues());

        // Check memory usage
        $memory_mb = $memory_usage / 1024 / 1024;
        if ($memory_mb > 128) {
            $issues[] = array(
                'type' => 'critical',
                'category' => 'server',
                'message' => sprintf(__('High memory usage: %.2f MB', 'wp-performance-debugger'), $memory_mb),
                'recommendation' => __('Consider increasing PHP memory limit or optimizing code.', 'wp-performance-debugger'),
            );
        }

        // Check server configuration
        $server_issues = $this->check_server_configuration();
        $issues = array_merge($issues, $server_issues);

        // Check caching configuration
        $caching_issues = $this->check_caching_configuration();
        $issues = array_merge($issues, $caching_issues);

        return $issues;
    }

    /**
     * Store performance metrics in database
     *
     * @param string $page_url Page URL
     * @param float $load_time Load time
     * @param int $query_count Query count
     * @param float $query_time Query time
     * @param int $memory_usage Memory usage
     * @param array $issues Issues found
     * @param array $timing_breakdown Detailed timing breakdown
     * @param float|null $ttfb Time to First Byte
     */
    private function store_metrics($page_url, $load_time, $query_count, $query_time, $memory_usage, $issues, $timing_breakdown = array(), $ttfb = null) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'performance_logs';

        // Prepare extended issues data
        $extended_issues = array(
            'issues' => $issues,
            'timing_breakdown' => $timing_breakdown,
            'ttfb' => $ttfb,
        );

        $wpdb->insert(
            $table_name,
            array(
                'page_url' => $page_url,
                'load_time' => $load_time,
                'query_count' => $query_count,
                'query_time' => $query_time,
                'memory_usage' => $memory_usage,
                'issues_found' => wp_json_encode($extended_issues),
                'scan_date' => current_time('mysql'),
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
    }

    /**
     * Check server configuration issues
     *
     * @return array Server issues
     */
    private function check_server_configuration() {
        $issues = array();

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

        // Check memory limit
        $memory_limit = ini_get('memory_limit');
        $memory_limit_bytes = $this->convert_to_bytes($memory_limit);
        if ($memory_limit_bytes < 128 * 1024 * 1024) { // 128MB
            $issues[] = array(
                'type' => 'warning',
                'category' => 'server',
                'message' => sprintf(__('PHP memory limit is low: %s', 'wp-performance-debugger'), $memory_limit),
                'recommendation' => __('Increase PHP memory limit to at least 128MB.', 'wp-performance-debugger'),
            );
        }

        // Check max execution time
        $max_execution_time = ini_get('max_execution_time');
        if ($max_execution_time > 0 && $max_execution_time < 30) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'server',
                'message' => sprintf(__('PHP max execution time is low: %d seconds', 'wp-performance-debugger'), $max_execution_time),
                'recommendation' => __('Increase max execution time to at least 30 seconds.', 'wp-performance-debugger'),
            );
        }

        return $issues;
    }

    /**
     * Check caching configuration
     *
     * @return array Caching issues
     */
    private function check_caching_configuration() {
        $issues = array();

        // Check if object cache is available
        if (!wp_cache_get('test', 'wp_performance_debugger')) {
            $issues[] = array(
                'type' => 'info',
                'category' => 'caching',
                'message' => __('Object caching is not configured', 'wp-performance-debugger'),
                'recommendation' => __('Consider installing Redis, Memcached, or another persistent object cache.', 'wp-performance-debugger'),
            );
        }

        // Check if page caching is available (basic check)
        if (!defined('WP_CACHE') || !WP_CACHE) {
            $issues[] = array(
                'type' => 'info',
                'category' => 'caching',
                'message' => __('Page caching is not enabled', 'wp-performance-debugger'),
                'recommendation' => __('Enable page caching with a plugin like WP Super Cache or W3 Total Cache.', 'wp-performance-debugger'),
            );
        }

        // Check browser caching headers (simplified)
        $browser_cache_issue = $this->check_browser_caching();
        if ($browser_cache_issue) {
            $issues[] = $browser_cache_issue;
        }

        return $issues;
    }

    /**
     * Check browser caching configuration
     *
     * @return array|null Browser caching issue
     */
    private function check_browser_caching() {
        // This is a simplified check - in practice, you'd need to check actual HTTP headers
        $caching_plugins = array(
            'wp-super-cache/wp-cache.php',
            'w3-total-cache/w3-total-cache.php',
            'wp-fastest-cache/wpFastestCache.php',
        );

        $active_plugins = get_option('active_plugins', array());
        $has_caching_plugin = false;

        foreach ($caching_plugins as $plugin) {
            if (in_array($plugin, $active_plugins)) {
                $has_caching_plugin = true;
                break;
            }
        }

        if (!$has_caching_plugin) {
            return array(
                'type' => 'info',
                'category' => 'caching',
                'message' => __('Browser caching is not configured', 'wp-performance-debugger'),
                'recommendation' => __('Install and configure a caching plugin to enable browser caching.', 'wp-performance-debugger'),
            );
        }

        return null;
    }

    /**
     * Convert shorthand memory notation to bytes
     *
     * @param string $value Memory value with shorthand
     * @return int Bytes
     */
    private function convert_to_bytes($value) {
        $value = trim($value);
        $last = strtolower($value[strlen($value) - 1]);
        $value = (int) $value;

        switch ($last) {
            case 'g':
                $value *= 1024 * 1024 * 1024;
                break;
            case 'm':
                $value *= 1024 * 1024;
                break;
            case 'k':
                $value *= 1024;
                break;
        }

        return $value;
    }

    /**
     * Get performance score (0-100)
     *
     * @param float $load_time Load time
     * @param int $query_count Query count
     * @param array $issues Issues
     * @return int Performance score
     */
    public function get_performance_score($load_time, $query_count, $issues) {
        $score = 100;

        // Deduct points for slow load time
        if ($load_time > 3.0) {
            $score -= 30;
        } elseif ($load_time > 1.0) {
            $score -= 10;
        }

        // Deduct points for high query count
        if ($query_count > 100) {
            $score -= 10;
        }

        // Deduct points for issues
        $critical_count = count(array_filter($issues, function($issue) {
            return $issue['type'] === 'critical';
        }));
        $warning_count = count(array_filter($issues, function($issue) {
            return $issue['type'] === 'warning';
        }));

        $score -= ($critical_count * 5) + ($warning_count * 2);

        return max(10, $score);
    }

    /**
     * Get current profiler data
     *
     * @return array Current profiler data
     */
    public function get_current_profiler_data() {
        return array(
            'queries' => $this->queries,
            'plugin_data' => $this->plugin_profiler->get_plugin_performance_data(),
            'hook_data' => $this->hook_profiler->get_hook_performance_data(),
            'template_data' => $this->template_profiler->get_template_performance_data(),
            'api_data' => $this->api_monitor->get_api_performance_data(),
            'shortcode_data' => $this->shortcode_profiler->get_shortcode_performance_data(),
            'function_data' => $this->function_profiler->get_function_performance_data(),
            'option_data' => $this->option_analyzer->get_option_performance_data(),
            'cache_data' => $this->cache_analyzer->get_cache_performance_data(),
            'known_issues_data' => $this->issue_detector->get_known_issues_data(),
        );
    }
}