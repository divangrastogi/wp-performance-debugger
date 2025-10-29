<?php
/**
 * WP-CLI Command class
 *
 * Provides WP-CLI commands for WP Performance Debugger
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP_CLI_Command class
 */
class WP_Performance_Debugger_CLI_Command {

    /**
     * Run a performance scan
     *
     * ## OPTIONS
     *
     * [--url=<url>]
     * : URL to scan (defaults to home page)
     *
     * [--format=<format>]
     * : Output format (table, json, csv)
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     * ---
     *
     * [--save]
     * : Save results to database
     * ---
     * default: false
     * ---
     *
     * ## EXAMPLES
     *
     *     wp performance scan
     *     wp performance scan --url=https://example.com/page/
     *     wp performance scan --format=json
     *     wp performance scan --save
     *
     * @param array $args Command arguments
     * @param array $assoc_args Associated arguments
     */
    public function scan($args, $assoc_args) {
        $url = $assoc_args['url'] ?? home_url('/');
        $format = $assoc_args['format'] ?? 'table';
        $save = isset($assoc_args['save']);

        WP_CLI::log("Scanning performance for: {$url}");

        // Trigger performance analysis
        $this->trigger_scan($url);

        // Get scan results
        $scan_data = get_transient('wp_perf_last_scan');

        if (!$scan_data) {
            WP_CLI::error('Failed to retrieve scan data');
            return;
        }

        // Calculate performance score
        global $wp_performance_debugger;
        $score = $wp_performance_debugger->analyzer->get_performance_score(
            $scan_data['load_time'],
            $scan_data['query_count'],
            $scan_data['issues']
        );

        $scan_data['score'] = $score;

        // Save to database if requested
        if ($save) {
            $this->save_scan_results($scan_data, $url);
            WP_CLI::success('Scan results saved to database');
        }

        // Output results
        $this->output_results($scan_data, $format);
    }

    /**
     * Show historical scan data
     *
     * ## OPTIONS
     *
     * [--limit=<number>]
     * : Number of recent scans to show
     * ---
     * default: 10
     * ---
     *
     * [--format=<format>]
     * : Output format (table, json, csv)
     * ---
     * default: table
     * options:
     *   - table
     *   - json
     *   - csv
     * ---
     *
     * ## EXAMPLES
     *
     *     wp performance history
     *     wp performance history --limit=5
     *     wp performance history --format=json
     *
     * @param array $args Command arguments
     * @param array $assoc_args Associated arguments
     */
    public function history($args, $assoc_args) {
        global $wpdb;

        $limit = intval($assoc_args['limit'] ?? 10);
        $format = $assoc_args['format'] ?? 'table';

        $table_name = $wpdb->prefix . 'performance_logs';
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table_name} ORDER BY scan_date DESC LIMIT %d",
                $limit
            )
        );

        if (empty($results)) {
            WP_CLI::log('No historical scan data found');
            return;
        }

        $data = array();

        foreach ($results as $result) {
            $issues = json_decode($result->issues_found, true);
            $issue_count = is_array($issues) ? count($issues) : 0;

            $data[] = array(
                'date' => date('Y-m-d H:i:s', strtotime($result->scan_date)),
                'url' => $result->page_url,
                'load_time' => number_format($result->load_time, 2) . 's',
                'query_count' => $result->query_count,
                'query_time' => number_format($result->query_time, 2) . 's',
                'memory_usage' => $this->format_bytes($result->memory_usage),
                'issues' => $issue_count,
                'score' => $this->calculate_score($result),
            );
        }

        $this->output_table($data, $format);
    }

    /**
     * Apply an automatic fix
     *
     * ## OPTIONS
     *
     * <fix>
     * : Fix to apply (enable_object_cache, defer_javascript, enable_lazy_loading, clean_database, disable_heartbeat)
     *
     * ## EXAMPLES
     *
     *     wp performance fix clean_database
     *     wp performance fix defer_javascript
     *
     * @param array $args Command arguments
     */
    public function fix($args) {
        if (empty($args[0])) {
            WP_CLI::error('Please specify a fix to apply');
            return;
        }

        $fix_key = $args[0];

        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-auto-fixer.php';
        $fixer = new Auto_Fixer();

        $available_fixes = $fixer->get_available_fixes();
        if (!isset($available_fixes[$fix_key])) {
            WP_CLI::error("Unknown fix: {$fix_key}");
            return;
        }

        WP_CLI::log("Applying fix: {$available_fixes[$fix_key]['title']}");

        // Simulate confirmation for CLI
        $_POST['confirm_fix'] = '1';

        $result = $fixer->apply_fix($fix_key);

        if ($result['success']) {
            WP_CLI::success($result['message']);
            if (!empty($result['details'])) {
                foreach ($result['details'] as $detail) {
                    WP_CLI::log("  - {$detail}");
                }
            }
        } else {
            WP_CLI::error($result['message']);
        }
    }

    /**
     * Clean up old scan data
     *
     * ## OPTIONS
     *
     * [--days=<number>]
     * : Remove scans older than this many days
     * ---
     * default: 30
     * ---
     *
     * [--dry-run]
     * : Show what would be deleted without actually deleting
     * ---
     * default: false
     * ---
     *
     * ## EXAMPLES
     *
     *     wp performance cleanup
     *     wp performance cleanup --days=7
     *     wp performance cleanup --dry-run
     *
     * @param array $args Command arguments
     * @param array $assoc_args Associated arguments
     */
    public function cleanup($args, $assoc_args) {
        global $wpdb;

        $days = intval($assoc_args['days'] ?? 30);
        $dry_run = isset($assoc_args['dry-run']);

        $table_name = $wpdb->prefix . 'performance_logs';
        $cutoff_date = date('Y-m-d H:i:s', strtotime("-{$days} days"));

        // Count records to be deleted
        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$table_name} WHERE scan_date < %s",
                $cutoff_date
            )
        );

        if ($count == 0) {
            WP_CLI::log('No old scan data to clean up');
            return;
        }

        if ($dry_run) {
            WP_CLI::log("Would delete {$count} scan records older than {$cutoff_date}");
            return;
        }

        $deleted = $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table_name} WHERE scan_date < %s",
                $cutoff_date
            )
        );

        if ($deleted !== false) {
            WP_CLI::success("Deleted {$deleted} old scan records");
        } else {
            WP_CLI::error('Failed to delete old scan records');
        }
    }

    /**
     * Trigger a performance scan
     *
     * @param string $url URL to scan
     */
    private function trigger_scan($url) {
        // Directly perform the scan analysis instead of making remote request
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'admin/class-admin-page.php';
        $admin_page = new Admin_Page();

        // Use reflection to access the private method
        $reflection = new ReflectionClass($admin_page);
        $method = $reflection->getMethod('perform_scan_analysis');
        $method->setAccessible(true);

        $scan_data = $method->invoke($admin_page, $url);

        // Store the scan data in transient
        set_transient('wp_perf_last_scan', $scan_data, 86400);
    }

    /**
     * Save scan results to database
     *
     * @param array $scan_data Scan data
     * @param string $url Scanned URL
     */
    private function save_scan_results($scan_data, $url) {
        global $wpdb;

        $table_name = $wpdb->prefix . 'performance_logs';

        $wpdb->insert(
            $table_name,
            array(
                'page_url' => $url,
                'load_time' => $scan_data['load_time'],
                'query_count' => $scan_data['query_count'],
                'query_time' => $scan_data['query_time'],
                'memory_usage' => $scan_data['memory_usage'],
                'issues_found' => wp_json_encode($scan_data['issues']),
                'scan_date' => current_time('mysql'),
            ),
            array('%s', '%f', '%d', '%f', '%d', '%s', '%s')
        );
    }

    /**
     * Output scan results
     *
     * @param array $scan_data Scan data
     * @param string $format Output format
     */
    private function output_results($scan_data, $format) {
        $data = array(
            array(
                'metric' => 'Performance Score',
                'value' => $scan_data['score'] . '/100',
            ),
            array(
                'metric' => 'Load Time',
                'value' => number_format($scan_data['load_time'], 2) . ' seconds',
            ),
            array(
                'metric' => 'Database Queries',
                'value' => $scan_data['query_count'],
            ),
            array(
                'metric' => 'Query Time',
                'value' => number_format($scan_data['query_time'], 2) . ' seconds',
            ),
            array(
                'metric' => 'Memory Usage',
                'value' => $this->format_bytes($scan_data['memory_usage']),
            ),
            array(
                'metric' => 'Issues Found',
                'value' => count($scan_data['issues']),
            ),
        );

        $this->output_table($data, $format);

        // Show issues if any
        if (!empty($scan_data['issues'])) {
            WP_CLI::log('');
            WP_CLI::log('Issues Found:');

            foreach ($scan_data['issues'] as $issue) {
                WP_CLI::log("  - [{$issue['type']}] {$issue['category']}: {$issue['message']}");
                WP_CLI::log("    Recommendation: {$issue['recommendation']}");
            }
        }
    }

    /**
     * Output data in specified format
     *
     * @param array $data Data to output
     * @param string $format Output format
     */
    private function output_table($data, $format) {
        switch ($format) {
            case 'json':
                WP_CLI::log(wp_json_encode($data, JSON_PRETTY_PRINT));
                break;
            case 'csv':
                $this->output_csv($data);
                break;
            case 'table':
            default:
                WP_CLI\Utils\format_items($format, $data, array_keys($data[0]));
                break;
        }
    }

    /**
     * Output data as CSV
     *
     * @param array $data Data to output
     */
    private function output_csv($data) {
        if (empty($data)) {
            return;
        }

        $headers = array_keys($data[0]);
        WP_CLI::log(implode(',', $headers));

        foreach ($data as $row) {
            $values = array_map(function($value) {
                return '"' . str_replace('"', '""', $value) . '"';
            }, array_values($row));
            WP_CLI::log(implode(',', $values));
        }
    }

    /**
     * Calculate performance score from database result
     *
     * @param object $result Database result
     * @return int Performance score
     */
    private function calculate_score($result) {
        global $wp_performance_debugger;
        $issues = json_decode($result->issues_found, true);
        return $wp_performance_debugger->analyzer->get_performance_score(
            $result->load_time,
            $result->query_count,
            is_array($issues) ? $issues : array()
        );
    }

    /**
     * Format bytes to human readable format
     *
     * @param int $bytes Bytes
     * @return string Formatted size
     */
    private function format_bytes($bytes) {
        $units = array('B', 'KB', 'MB', 'GB');
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);

        return round($bytes, 2) . ' ' . $units[$pow];
    }
}

// Register WP-CLI command if WP-CLI is available
if (defined('WP_CLI') && WP_CLI) {
    WP_CLI::add_command('performance', 'WP_Performance_Debugger_CLI_Command');
}