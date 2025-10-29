<?php
/**
 * Plugin Name: WP Performance Debugger
 * Plugin URI: https://example.com/wp-performance-debugger
 * Description: Analyze WordPress site performance, identify bottlenecks causing slow page loads, and provide automated fixes.
 * Version: 1.0.0
 * Author: Your Name
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: wp-performance-debugger
 * Requires at least: 5.8
 * Tested up to: 6.4
 * Requires PHP: 7.4
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('WP_PERFORMANCE_DEBUGGER_VERSION', '1.0.0');
define('WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('WP_PERFORMANCE_DEBUGGER_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WP_PERFORMANCE_DEBUGGER_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Include the main class
require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-wp-performance-debugger.php';

// Include WP-CLI commands
if (defined('WP_CLI') && WP_CLI) {
    require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-wp-cli-command.php';
}

// Initialize the plugin
function wp_performance_debugger_init() {
    load_plugin_textdomain(
        'wp-performance-debugger',
        false,
        dirname(WP_PERFORMANCE_DEBUGGER_PLUGIN_BASENAME) . '/languages/'
    );

    // Check if this is a performance scan and initialize profilers
    if (isset($_COOKIE['wp_perf_scan_id']) && !empty($_COOKIE['wp_perf_scan_id'])) {
        wp_performance_debugger_init_scan_mode($_COOKIE['wp_perf_scan_id']);
    }

    $GLOBALS['wp_performance_debugger'] = WP_Performance_Debugger::get_instance();
}
add_action('plugins_loaded', 'wp_performance_debugger_init');

// AJAX handlers are registered in Admin_Page constructor
add_action('wp_ajax_nopriv_wp_performance_dom_timing', array('Admin_Page', 'ajax_dom_timing_static'));

// Activation hook
register_activation_hook(__FILE__, array('WP_Performance_Debugger', 'activate'));

/**
 * Initialize scan mode when scan cookie is detected
 *
 * @param string $scan_id The scan ID from the cookie
 */
function wp_performance_debugger_init_scan_mode($scan_id) {
    // Include required classes
    require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-performance-analyzer.php';

    // Initialize performance analyzer for scanning
    $analyzer = new Performance_Analyzer();
    $GLOBALS['wp_performance_scan_analyzer'] = $analyzer;

    // Store scan data in transient for later retrieval
    $transient_key = 'wp_perf_scan_' . $scan_id;
    set_transient($transient_key, array(
        'scan_id' => $scan_id,
        'start_time' => microtime(true),
        'initialized' => true,
    ), 300); // 5 minutes
}