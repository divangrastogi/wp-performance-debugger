<?php
/**
 * Root Cause Analyzer class
 *
 * Analyzes correlations between metrics and identifies bottlenecks
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Root_Cause_Analyzer class
 */
class Root_Cause_Analyzer {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('root-cause-analyzer');
        $this->logger->info('Root Cause Analyzer initialized');
    }

    /**
     * Analyze root causes from performance metrics
     *
     * @param array $metrics Performance metrics data
     * @return array Root cause analysis results
     */
    public function analyze($metrics) {
        $this->logger->info('Starting root cause analysis', $metrics);

        $issues = array();

        // Analyze TTFB bottlenecks
        $ttfb_issues = $this->analyze_ttfb_bottlenecks($metrics);
        $issues = array_merge($issues, $ttfb_issues);

        // Analyze database bottlenecks
        $db_issues = $this->analyze_database_bottlenecks($metrics);
        $issues = array_merge($issues, $db_issues);

        // Analyze memory bottlenecks
        $memory_issues = $this->analyze_memory_bottlenecks($metrics);
        $issues = array_merge($issues, $memory_issues);

        // Analyze plugin bottlenecks
        $plugin_issues = $this->analyze_plugin_bottlenecks($metrics);
        $issues = array_merge($issues, $plugin_issues);

        // Analyze hook bottlenecks
        $hook_issues = $this->analyze_hook_bottlenecks($metrics);
        $issues = array_merge($issues, $hook_issues);

        // Analyze asset bottlenecks
        $asset_issues = $this->analyze_asset_bottlenecks($metrics);
        $issues = array_merge($issues, $asset_issues);

        // Correlate issues
        $correlated_issues = $this->correlate_issues($issues, $metrics);

        $this->logger->info('Root cause analysis completed', array(
            'total_issues' => count($correlated_issues),
            'issues' => $correlated_issues
        ));

        return $correlated_issues;
    }

    /**
     * Analyze TTFB bottlenecks
     *
     * @param array $metrics Performance metrics
     * @return array TTFB-related issues
     */
    private function analyze_ttfb_bottlenecks($metrics) {
        $issues = array();

        $ttfb = $metrics['ttfb'] ?? 0;
        $query_time = $metrics['query_time'] ?? 0;
        $plugin_load_time = $metrics['plugin_load_time'] ?? 0;

        // Rule: High TTFB with high query time indicates database bottleneck
        if ($ttfb > 1000 && $query_time > 500) {
            $issues[] = array(
                'type' => 'database_bottleneck',
                'severity' => 'high',
                'title' => __('Database Response Bottleneck', 'wp-performance-debugger'),
                'description' => sprintf(
                    __('TTFB (%dms) and query time (%dms) are both high, indicating database performance issues.', 'wp-performance-debugger'),
                    $ttfb, $query_time
                ),
                'recommendations' => array(
                    __('Optimize slow database queries', 'wp-performance-debugger'),
                    __('Add database indexes', 'wp-performance-debugger'),
                    __('Enable query caching', 'wp-performance-debugger')
                ),
                'metrics' => array('ttfb' => $ttfb, 'query_time' => $query_time)
            );
        }

        // Rule: High TTFB with high plugin load time indicates plugin bottleneck
        if ($ttfb > 1000 && $plugin_load_time > 500) {
            $issues[] = array(
                'type' => 'plugin_bottleneck',
                'severity' => 'high',
                'title' => __('Plugin Loading Bottleneck', 'wp-performance-debugger'),
                'description' => sprintf(
                    __('TTFB (%dms) and plugin load time (%dms) are both high, indicating plugin performance issues.', 'wp-performance-debugger'),
                    $ttfb, $plugin_load_time
                ),
                'recommendations' => array(
                    __('Review and optimize plugin loading', 'wp-performance-debugger'),
                    __('Defer non-critical plugin initialization', 'wp-performance-debugger'),
                    __('Consider removing unused plugins', 'wp-performance-debugger')
                ),
                'metrics' => array('ttfb' => $ttfb, 'plugin_load_time' => $plugin_load_time)
            );
        }

        // Rule: High TTFB with low other metrics indicates server/network issues
        if ($ttfb > 1000 && $query_time < 200 && $plugin_load_time < 200) {
            $issues[] = array(
                'type' => 'server_bottleneck',
                'severity' => 'medium',
                'title' => __('Server/Network Bottleneck', 'wp-performance-debugger'),
                'description' => sprintf(
                    __('TTFB is high (%dms) while other metrics are normal, indicating server or network performance issues.', 'wp-performance-debugger'),
                    $ttfb
                ),
                'recommendations' => array(
                    __('Check server response time', 'wp-performance-debugger'),
                    __('Optimize server configuration', 'wp-performance-debugger'),
                    __('Consider using a CDN', 'wp-performance-debugger')
                ),
                'metrics' => array('ttfb' => $ttfb)
            );
        }

        return $issues;
    }

    /**
     * Analyze database bottlenecks
     *
     * @param array $metrics Performance metrics
     * @return array Database-related issues
     */
    private function analyze_database_bottlenecks($metrics) {
        $issues = array();

        $query_count = $metrics['query_count'] ?? 0;
        $query_time = $metrics['query_time'] ?? 0;
        $slow_queries = $metrics['slow_queries'] ?? array();

        // Rule: High query count
        if ($query_count > 100) {
            $issues[] = array(
                'type' => 'high_query_count',
                'severity' => 'medium',
                'title' => __('High Database Query Count', 'wp-performance-debugger'),
                'description' => sprintf(
                    __('Page executes %d database queries, which is above the recommended limit of 50.', 'wp-performance-debugger'),
                    $query_count
                ),
                'recommendations' => array(
                    __('Enable object caching', 'wp-performance-debugger'),
                    __('Optimize database queries', 'wp-performance-debugger'),
                    __('Use transients for expensive operations', 'wp-performance-debugger')
                ),
                'metrics' => array('query_count' => $query_count)
            );
        }

        // Rule: Slow queries detected
        if (!empty($slow_queries)) {
            $issues[] = array(
                'type' => 'slow_queries',
                'severity' => 'high',
                'title' => __('Slow Database Queries Detected', 'wp-performance-debugger'),
                'description' => sprintf(
                    __('Found %d slow database queries taking more than 100ms each.', 'wp-performance-debugger'),
                    count($slow_queries)
                ),
                'recommendations' => array(
                    __('Add database indexes', 'wp-performance-debugger'),
                    __('Optimize query structure', 'wp-performance-debugger'),
                    __('Consider query result caching', 'wp-performance-debugger')
                ),
                'details' => $slow_queries,
                'metrics' => array('slow_query_count' => count($slow_queries))
            );
        }

        // Rule: N+1 query patterns
        $n_plus_one_patterns = $this->detect_n_plus_one_patterns($metrics);
        if (!empty($n_plus_one_patterns)) {
            $issues[] = array(
                'type' => 'n_plus_one_queries',
                'severity' => 'high',
                'title' => __('N+1 Query Pattern Detected', 'wp-performance-debugger'),
                'description' => __('Multiple similar queries indicate inefficient data loading patterns.', 'wp-performance-debugger'),
                'recommendations' => array(
                    __('Use JOIN queries instead of multiple queries', 'wp-performance-debugger'),
                    __('Implement eager loading', 'wp-performance-debugger'),
                    __('Use WordPress built-in functions for bulk operations', 'wp-performance-debugger')
                ),
                'details' => $n_plus_one_patterns
            );
        }

        return $issues;
    }

    /**
     * Analyze memory bottlenecks
     *
     * @param array $metrics Performance metrics
     * @return array Memory-related issues
     */
    private function analyze_memory_bottlenecks($metrics) {
        $issues = array();

        $memory_usage = $metrics['memory_usage'] ?? 0;
        $memory_limit = $this->get_memory_limit();

        // Rule: High memory usage
        if ($memory_usage > ($memory_limit * 0.8)) {
            $issues[] = array(
                'type' => 'high_memory_usage',
                'severity' => 'medium',
                'title' => __('High Memory Usage', 'wp-performance-debugger'),
                'description' => sprintf(
                    __('Memory usage (%dMB) is close to the limit (%dMB).', 'wp-performance-debugger'),
                    round($memory_usage / 1024 / 1024, 2), round($memory_limit / 1024 / 1024, 2)
                ),
                'recommendations' => array(
                    __('Increase PHP memory limit', 'wp-performance-debugger'),
                    __('Optimize memory-intensive operations', 'wp-performance-debugger'),
                    __('Use memory-efficient data structures', 'wp-performance-debugger')
                ),
                'metrics' => array('memory_usage' => $memory_usage, 'memory_limit' => $memory_limit)
            );
        }

        return $issues;
    }

    /**
     * Analyze plugin bottlenecks
     *
     * @param array $metrics Performance metrics
     * @return array Plugin-related issues
     */
    private function analyze_plugin_bottlenecks($metrics) {
        $issues = array();

        $plugin_times = $metrics['plugin_times'] ?? array();

        foreach ($plugin_times as $plugin => $time) {
            if ($time > 100) { // More than 100ms
                $issues[] = array(
                    'type' => 'slow_plugin',
                    'severity' => 'medium',
                    'title' => sprintf(__('Slow Plugin: %s', 'wp-performance-debugger'), $plugin),
                    'description' => sprintf(
                        __('Plugin "%s" takes %dms to load, which is above the recommended threshold.', 'wp-performance-debugger'),
                        $plugin, $time
                    ),
                    'recommendations' => array(
                        __('Review plugin code for optimization opportunities', 'wp-performance-debugger'),
                        __('Consider lazy loading plugin features', 'wp-performance-debugger'),
                        __('Check for plugin conflicts', 'wp-performance-debugger')
                    ),
                    'plugin' => $plugin,
                    'metrics' => array('load_time' => $time)
                );
            }
        }

        return $issues;
    }

    /**
     * Analyze hook bottlenecks
     *
     * @param array $metrics Performance metrics
     * @return array Hook-related issues
     */
    private function analyze_hook_bottlenecks($metrics) {
        $issues = array();

        $hook_times = $metrics['hook_times'] ?? array();

        foreach ($hook_times as $hook => $time) {
            if ($time > 50) { // More than 50ms
                $issues[] = array(
                    'type' => 'slow_hook',
                    'severity' => 'low',
                    'title' => sprintf(__('Slow Hook: %s', 'wp-performance-debugger'), $hook),
                    'description' => sprintf(
                        __('Hook "%s" execution takes %dms.', 'wp-performance-debugger'),
                        $hook, $time
                    ),
                    'recommendations' => array(
                        __('Review hook callbacks for optimization', 'wp-performance-debugger'),
                        __('Consider deferring non-critical operations', 'wp-performance-debugger'),
                        __('Profile individual hook functions', 'wp-performance-debugger')
                    ),
                    'hook' => $hook,
                    'metrics' => array('execution_time' => $time)
                );
            }
        }

        return $issues;
    }

    /**
     * Analyze asset bottlenecks
     *
     * @param array $metrics Performance metrics
     * @return array Asset-related issues
     */
    private function analyze_asset_bottlenecks($metrics) {
        $issues = array();

        $asset_sizes = $metrics['asset_sizes'] ?? array();
        $render_blocking_assets = $metrics['render_blocking_assets'] ?? array();

        // Rule: Large assets
        foreach ($asset_sizes as $asset => $size) {
            if ($size > 500000) { // Larger than 500KB
                $issues[] = array(
                    'type' => 'large_asset',
                    'severity' => 'medium',
                    'title' => sprintf(__('Large Asset File: %s', 'wp-performance-debugger'), basename($asset)),
                    'description' => sprintf(
                        __('Asset file "%s" is %dKB, which may impact loading performance.', 'wp-performance-debugger'),
                        basename($asset), round($size / 1024, 2)
                    ),
                    'recommendations' => array(
                        __('Compress or optimize the asset', 'wp-performance-debugger'),
                        __('Consider lazy loading if appropriate', 'wp-performance-debugger'),
                        __('Use a CDN for large assets', 'wp-performance-debugger')
                    ),
                    'asset' => $asset,
                    'metrics' => array('size' => $size)
                );
            }
        }

        // Rule: Render-blocking assets
        if (!empty($render_blocking_assets)) {
            $issues[] = array(
                'type' => 'render_blocking_assets',
                'severity' => 'medium',
                'title' => __('Render-Blocking Assets Detected', 'wp-performance-debugger'),
                'description' => sprintf(
                    __('Found %d render-blocking assets that delay page rendering.', 'wp-performance-debugger'),
                    count($render_blocking_assets)
                ),
                'recommendations' => array(
                    __('Defer JavaScript loading', 'wp-performance-debugger'),
                    __('Inline critical CSS', 'wp-performance-debugger'),
                    __('Remove unused CSS/JS', 'wp-performance-debugger')
                ),
                'details' => $render_blocking_assets
            );
        }

        return $issues;
    }

    /**
     * Detect N+1 query patterns
     *
     * @param array $metrics Performance metrics
     * @return array N+1 query patterns
     */
    private function detect_n_plus_one_patterns($metrics) {
        $patterns = array();
        $queries = $metrics['queries'] ?? array();

        // Simple pattern detection: multiple similar SELECT queries
        $query_groups = array();
        foreach ($queries as $query) {
            if (stripos($query['sql'], 'SELECT') === 0) {
                $pattern = $this->extract_query_pattern($query['sql']);
                if (!isset($query_groups[$pattern])) {
                    $query_groups[$pattern] = array();
                }
                $query_groups[$pattern][] = $query;
            }
        }

        foreach ($query_groups as $pattern => $group_queries) {
            if (count($group_queries) > 3) { // More than 3 similar queries
                $patterns[] = array(
                    'pattern' => $pattern,
                    'count' => count($group_queries),
                    'total_time' => array_sum(array_column($group_queries, 'time')),
                    'queries' => array_slice($group_queries, 0, 5) // First 5 examples
                );
            }
        }

        return $patterns;
    }

    /**
     * Extract query pattern for grouping
     *
     * @param string $sql SQL query
     * @return string Query pattern
     */
    private function extract_query_pattern($sql) {
        // Replace numeric values with placeholders
        $pattern = preg_replace('/\b\d+\b/', '?', $sql);
        // Normalize whitespace
        $pattern = preg_replace('/\s+/', ' ', trim($pattern));
        return $pattern;
    }

    /**
     * Correlate issues and identify primary root causes
     *
     * @param array $issues Detected issues
     * @param array $metrics Performance metrics
     * @return array Correlated issues with priorities
     */
    private function correlate_issues($issues, $metrics) {
        // Sort issues by severity and impact
        usort($issues, function($a, $b) {
            $severity_order = array('high' => 3, 'medium' => 2, 'low' => 1);
            $severity_a = $severity_order[$a['severity']] ?? 1;
            $severity_b = $severity_order[$b['severity']] ?? 1;

            if ($severity_a !== $severity_b) {
                return $severity_b - $severity_a; // Higher severity first
            }

            // If same severity, prioritize by type
            $type_priority = array(
                'database_bottleneck' => 10,
                'plugin_bottleneck' => 8,
                'server_bottleneck' => 6,
                'high_memory_usage' => 5,
                'slow_queries' => 9,
                'n_plus_one_queries' => 9,
                'high_query_count' => 7,
                'large_asset' => 4,
                'render_blocking_assets' => 4,
                'slow_plugin' => 3,
                'slow_hook' => 2
            );

            $priority_a = $type_priority[$a['type']] ?? 0;
            $priority_b = $type_priority[$b['type']] ?? 0;

            return $priority_b - $priority_a;
        });

        return $issues;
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