<?php
/**
 * Plugin Profiler class
 *
 * Analyzes plugin performance and resource usage
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Plugin_Profiler class
 */
class Plugin_Profiler {

    /**
     * Plugin execution times
     *
     * @var array
     */
    private $plugin_times = array();

    /**
     * Individual plugin load times
     *
     * @var array
     */
    private $individual_plugin_times = array();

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
        // Hook into plugin loading to measure execution time
        add_action('plugins_loaded', array($this, 'start_plugin_profiling'), 1);
        add_action('plugins_loaded', array($this, 'end_plugin_profiling'), 999);

        // Hook into individual plugin loading
        add_action('plugin_loaded', array($this, 'record_individual_plugin_time'), 10, 1);

        // Hook into individual plugin activation
        add_action('activated_plugin', array($this, 'record_plugin_activation'));
    }

    /**
     * Start profiling plugins
     */
    public function start_plugin_profiling() {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING')) {
            define('WP_PERFORMANCE_DEBUGGER_PROFILING', true);
        }

        // Record start time for plugins_loaded
        $this->plugin_times['plugins_loaded_start'] = microtime(true);
    }

    /**
     * End profiling and analyze results
     */
    public function end_plugin_profiling() {
        $this->plugin_times['plugins_loaded_end'] = microtime(true);

        // Calculate total plugin loading time
        $total_time = $this->plugin_times['plugins_loaded_end'] - $this->plugin_times['plugins_loaded_start'];

        // Store for later retrieval
        set_transient('wp_perf_plugin_load_time', $total_time, 3600);
        set_transient('wp_perf_individual_plugin_times', $this->individual_plugin_times, 3600);
    }

    /**
     * Record individual plugin load time
     *
     * @param string $plugin Plugin file path
     */
    public function record_individual_plugin_time($plugin) {
        if (!isset($this->plugin_times['plugins_loaded_start'])) {
            return;
        }

        $current_time = microtime(true);
        $load_time = $current_time - $this->plugin_times['plugins_loaded_start'];

        // Get plugin data
        $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin);

        $this->individual_plugin_times[$plugin] = array(
            'name' => $plugin_data['Name'],
            'file' => $plugin,
            'load_time' => $load_time,
            'version' => $plugin_data['Version'],
        );

        // Update start time for next plugin
        $this->plugin_times['plugins_loaded_start'] = $current_time;
    }

    /**
     * Record plugin activation time
     *
     * @param string $plugin Plugin file path
     */
    public function record_plugin_activation($plugin) {
        // This could be used to track plugin activation performance
        // For now, just log it
        error_log("Plugin activated: $plugin");
    }

    /**
     * Check plugin performance issues
     *
     * @return array Detected issues
     */
    public function check_performance() {
        $issues = array();

        // Check plugin loading time
        $plugin_load_time = get_transient('wp_perf_plugin_load_time');
        if ($plugin_load_time && $plugin_load_time > 0.5) { // 500ms threshold
            $issues[] = array(
                'type' => 'warning',
                'category' => 'plugins',
                'message' => sprintf(
                    __('Slow plugin loading time: %.2f seconds', 'wp-performance-debugger'),
                    $plugin_load_time
                ),
                'recommendation' => __('Consider deactivating unused plugins or optimizing plugin code.', 'wp-performance-debugger'),
            );
        }

        // Check individual slow plugins
        $slow_plugins = $this->get_slow_plugins();
        if (!empty($slow_plugins)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'plugins',
                'message' => sprintf(
                    __('Found %d plugins with slow load times', 'wp-performance-debugger'),
                    count($slow_plugins)
                ),
                'recommendation' => __('Review and optimize or replace these slow-loading plugins.', 'wp-performance-debugger'),
                'details' => $slow_plugins,
            );
        }

        // Check for inactive plugins
        $inactive_plugins = $this->get_inactive_plugins();
        if (!empty($inactive_plugins)) {
            $issues[] = array(
                'type' => 'info',
                'category' => 'plugins',
                'message' => sprintf(
                    __('Found %d inactive plugins', 'wp-performance-debugger'),
                    count($inactive_plugins)
                ),
                'recommendation' => __('Deactivate unused plugins to improve performance.', 'wp-performance-debugger'),
                'details' => $inactive_plugins,
            );
        }

        // Check for plugins with known performance issues
        $problematic_plugins = $this->check_problematic_plugins();
        if (!empty($problematic_plugins)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'plugins',
                'message' => sprintf(
                    __('Found %d plugins with potential performance issues', 'wp-performance-debugger'),
                    count($problematic_plugins)
                ),
                'recommendation' => __('Review and consider replacing or optimizing these plugins.', 'wp-performance-debugger'),
                'details' => $problematic_plugins,
            );
        }

        // Check plugin count
        $active_plugins = get_option('active_plugins', array());
        $plugin_count = count($active_plugins);

        if ($plugin_count > 20) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'plugins',
                'message' => sprintf(
                    __('High number of active plugins: %d', 'wp-performance-debugger'),
                    $plugin_count
                ),
                'recommendation' => __('Consider consolidating functionality or deactivating unnecessary plugins.', 'wp-performance-debugger'),
            );
        }

        return $issues;
    }

    /**
     * Get inactive but installed plugins
     *
     * @return array Inactive plugins
     */
    private function get_inactive_plugins() {
        $inactive_plugins = array();

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_plugins = get_plugins();
        $active_plugins = get_option('active_plugins', array());

        foreach ($all_plugins as $plugin_file => $plugin_data) {
            if (!in_array($plugin_file, $active_plugins)) {
                $inactive_plugins[] = array(
                    'name' => $plugin_data['Name'],
                    'file' => $plugin_file,
                    'version' => $plugin_data['Version'],
                );
            }
        }

        return array_slice($inactive_plugins, 0, 10); // Limit results
    }

    /**
     * Check for plugins with known performance issues
     *
     * @return array Problematic plugins
     */
    private function check_problematic_plugins() {
        $problematic_plugins = array();

        // List of plugins known to have performance issues (simplified list)
        $known_slow_plugins = array(
            'wordpress-seo/wp-seo.php' => 'Yoast SEO can be resource-intensive',
            'jetpack/jetpack.php' => 'Jetpack can add significant overhead',
            'woocommerce/woocommerce.php' => 'WooCommerce can slow down non-ecommerce sites',
            'contact-form-7/wp-contact-form-7.php' => 'Contact Form 7 loads on all pages',
        );

        $active_plugins = get_option('active_plugins', array());

        foreach ($active_plugins as $plugin_file) {
            if (isset($known_slow_plugins[$plugin_file])) {
                $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin_file);
                $problematic_plugins[] = array(
                    'name' => $plugin_data['Name'],
                    'file' => $plugin_file,
                    'issue' => $known_slow_plugins[$plugin_file],
                );
            }
        }

        return $problematic_plugins;
    }

    /**
     * Get plugins with slow load times
     *
     * @return array Slow plugins
     */
    private function get_slow_plugins() {
        $slow_plugins = array();
        $threshold = 0.1; // 100ms threshold for individual plugins

        foreach ($this->individual_plugin_times as $plugin_file => $data) {
            // Skip our own plugin to avoid self-detection
            if (strpos($plugin_file, 'wp-performance-debugger/') === 0) {
                continue;
            }

            if ($data['load_time'] > $threshold) {
                $slow_plugins[] = array(
                    'name' => $data['name'],
                    'file' => $plugin_file,
                    'load_time' => $data['load_time'],
                    'version' => $data['version'],
                );
            }
        }

        // Sort by load time descending
        usort($slow_plugins, function($a, $b) {
            return $b['load_time'] <=> $a['load_time'];
        });

        return array_slice($slow_plugins, 0, 10); // Top 10 slowest
    }

    /**
     * Get detailed plugin performance data
     *
     * @return array Plugin performance data
     */
    public function get_plugin_performance_data() {
        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $all_plugins = get_plugins();
        $active_plugins = get_option('active_plugins', array());
        $plugin_load_time = get_transient('wp_perf_plugin_load_time') ?: 0;

        $performance_data = array(
            'total_plugins' => count($all_plugins),
            'active_plugins' => count($active_plugins),
            'inactive_plugins' => count($all_plugins) - count($active_plugins),
            'plugin_load_time' => $plugin_load_time,
            'individual_plugin_times' => $this->individual_plugin_times,
            'plugins' => array(),
        );

        foreach ($all_plugins as $plugin_file => $plugin_data) {
            $load_time = isset($this->individual_plugin_times[$plugin_file]) ? $this->individual_plugin_times[$plugin_file]['load_time'] : 0;
            $performance_data['plugins'][] = array(
                'name' => $plugin_data['Name'],
                'file' => $plugin_file,
                'version' => $plugin_data['Version'],
                'active' => in_array($plugin_file, $active_plugins),
                'author' => $plugin_data['Author'],
                'description' => $plugin_data['Description'],
                'load_time' => $load_time,
            );
        }

        return $performance_data;
    }
}