<?php
/**
 * Option Analyzer class
 *
 * Analyzes WordPress options for performance issues
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Option_Analyzer class
 */
class Option_Analyzer {

    /**
     * Check option performance issues
     */
    public function check_performance() {
        $issues = array();

        // Check autoloaded options size
        $autoload_issues = $this->check_autoloaded_options();
        if (!empty($autoload_issues)) {
            $issues = array_merge($issues, $autoload_issues);
        }

        // Check transient bloat
        $transient_issues = $this->check_transient_bloat();
        if (!empty($transient_issues)) {
            $issues = array_merge($issues, $transient_issues);
        }

        return $issues;
    }

    /**
     * Check autoloaded options
     */
    private function check_autoloaded_options() {
        global $wpdb;

        $issues = array();

        // Get autoloaded options
        $autoloaded_options = $wpdb->get_results(
            "SELECT option_name, LENGTH(option_value) as value_size
             FROM {$wpdb->options}
             WHERE autoload = 'yes'
             ORDER BY value_size DESC
             LIMIT 20"
        );

        $total_autoload_size = 0;
        $large_options = array();

        foreach ($autoloaded_options as $option) {
            $total_autoload_size += $option->value_size;

            if ($option->value_size > 100000) { // 100KB
                $large_options[] = array(
                    'option' => $option->option_name,
                    'size' => $this->format_bytes($option->value_size),
                    'size_bytes' => $option->value_size,
                );
            }
        }

        // Check total autoload size
        if ($total_autoload_size > 1000000) { // 1MB
            $issues[] = array(
                'type' => 'critical',
                'category' => 'options',
                'message' => sprintf(
                    __('Autoloaded options are too large: %s total', 'wp-performance-debugger'),
                    $this->format_bytes($total_autoload_size)
                ),
                'recommendation' => __('Reduce autoloaded options size by cleaning up unused options or changing autoload to "no" for large options.', 'wp-performance-debugger'),
                'details' => array(
                    'total_size' => $this->format_bytes($total_autoload_size),
                    'large_options' => array_slice($large_options, 0, 5),
                    'fix_actions' => array(
                        'Run: UPDATE wp_options SET autoload = "no" WHERE option_name = "large_option_name";',
                        'Delete unused options',
                        'Use transients instead of options for temporary data'
                    )
                ),
            );
        } elseif ($total_autoload_size > 500000) { // 500KB
            $issues[] = array(
                'type' => 'warning',
                'category' => 'options',
                'message' => sprintf(
                    __('Autoloaded options are large: %s total', 'wp-performance-debugger'),
                    $this->format_bytes($total_autoload_size)
                ),
                'recommendation' => __('Consider optimizing autoloaded options.', 'wp-performance-debugger'),
                'details' => array(
                    'total_size' => $this->format_bytes($total_autoload_size),
                    'large_options' => array_slice($large_options, 0, 3),
                ),
            );
        }

        // Check for specific problematic options
        $problematic_options = $this->check_problematic_options($autoloaded_options);
        if (!empty($problematic_options)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'options',
                'message' => sprintf(
                    __('Found %d potentially problematic autoloaded options', 'wp-performance-debugger'),
                    count($problematic_options)
                ),
                'recommendation' => __('Review and optimize these options.', 'wp-performance-debugger'),
                'details' => $problematic_options,
            );
        }

        return $issues;
    }

    /**
     * Check transient bloat
     */
    private function check_transient_bloat() {
        global $wpdb;

        $issues = array();

        // Count expired transients
        $expired_transients = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_timeout_%'
             AND option_value < UNIX_TIMESTAMP()"
        );

        if ($expired_transients > 50) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'options',
                'message' => sprintf(
                    __('Found %d expired transients cluttering database', 'wp-performance-debugger'),
                    $expired_transients
                ),
                'recommendation' => __('Clean up expired transients to improve database performance.', 'wp-performance-debugger'),
                'details' => array(
                    'expired_count' => $expired_transients,
                    'fix_actions' => array(
                        'Install and run a transient cleaner plugin',
                        'Add to wp-config.php: define("WP_TRANSIENT_CLEANUP", true);',
                        'Run: wp transient delete --expired'
                    )
                ),
            );
        }

        // Check for large transients
        $large_transients = $wpdb->get_results(
            "SELECT option_name, LENGTH(option_value) as value_size
             FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_%'
             AND option_name NOT LIKE '_transient_timeout_%'
             ORDER BY value_size DESC
             LIMIT 10"
        );

        $very_large_transients = array();
        foreach ($large_transients as $transient) {
            if ($transient->value_size > 50000) { // 50KB
                $very_large_transients[] = array(
                    'transient' => str_replace('_transient_', '', $transient->option_name),
                    'size' => $this->format_bytes($transient->value_size),
                );
            }
        }

        if (!empty($very_large_transients)) {
            $issues[] = array(
                'type' => 'info',
                'category' => 'options',
                'message' => sprintf(
                    __('Found %d large transients', 'wp-performance-debugger'),
                    count($very_large_transients)
                ),
                'recommendation' => __('Consider using object cache or file cache for large transient data.', 'wp-performance-debugger'),
                'details' => $very_large_transients,
            );
        }

        return $issues;
    }

    /**
     * Check for problematic options
     */
    private function check_problematic_options($options) {
        $problematic = array();

        $known_large_options = array(
            'cron' => 'WordPress cron schedule - can be large',
            'rewrite_rules' => 'Rewrite rules - regenerate if corrupted',
            'wp_user_roles' => 'User roles - should be small',
        );

        foreach ($options as $option) {
            if (isset($known_large_options[$option->option_name]) && $option->value_size > 10000) {
                $problematic[] = array(
                    'option' => $option->option_name,
                    'size' => $this->format_bytes($option->value_size),
                    'issue' => $known_large_options[$option->option_name],
                );
            }
        }

        return $problematic;
    }

    /**
     * Format bytes to human readable
     */
    private function format_bytes($bytes) {
        $units = array('B', 'KB', 'MB', 'GB');
        $i = 0;
        while ($bytes >= 1024 && $i < 3) {
            $bytes /= 1024;
            $i++;
        }
        return round($bytes, 2) . ' ' . $units[$i];
    }

    /**
     * Get option performance data
     */
    public function get_option_performance_data() {
        global $wpdb;

        $autoload_stats = $wpdb->get_row(
            "SELECT
                COUNT(*) as total_options,
                SUM(CASE WHEN autoload = 'yes' THEN 1 ELSE 0 END) as autoloaded_count,
                SUM(CASE WHEN autoload = 'yes' THEN LENGTH(option_value) ELSE 0 END) as autoloaded_size
             FROM {$wpdb->options}"
        );

        $transient_stats = $wpdb->get_row(
            "SELECT
                COUNT(*) as total_transients,
                SUM(CASE WHEN option_value < UNIX_TIMESTAMP() THEN 1 ELSE 0 END) as expired_count
             FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_timeout_%'"
        );

        // Get large autoloaded options
        $large_options = $wpdb->get_results(
            "SELECT option_name, LENGTH(option_value) as size
             FROM {$wpdb->options}
             WHERE autoload = 'yes' AND LENGTH(option_value) > 50000
             ORDER BY size DESC LIMIT 10"
        );

        return array(
            'autoload_size' => $autoload_stats->autoloaded_size ?? 0,
            'transient_count' => $transient_stats->total_transients ?? 0,
            'large_options' => $large_options,
            'autoload_stats' => $autoload_stats,
            'transient_stats' => $transient_stats,
        );
    }
}