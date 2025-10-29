<?php
/**
 * Database Checker class
 *
 * Analyzes database performance and identifies issues
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Database_Checker class
 */
class Database_Checker {

    /**
     * Check database performance issues
     *
     * @param array $queries Array of executed queries with timing
     * @return array Detected issues
     */
    public function check_performance($queries) {
        $issues = array();

        // Check for slow queries
        $slow_queries = $this->find_slow_queries($queries);
        if (!empty($slow_queries)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'database',
                'message' => sprintf(
                    __('Found %d slow database queries (>%dms)', 'wp-performance-debugger'),
                    count($slow_queries),
                    100
                ),
                'recommendation' => __('Review slow queries and consider adding database indexes or optimizing query structure.', 'wp-performance-debugger'),
                'details' => $slow_queries,
            );
        }

        // Check for N+1 query patterns
        $n_plus_one_queries = $this->find_n_plus_one_queries($queries);
        if (!empty($n_plus_one_queries)) {
            $issues[] = array(
                'type' => 'critical',
                'category' => 'database',
                'message' => sprintf(
                    __('Detected N+1 query pattern in %d locations', 'wp-performance-debugger'),
                    count($n_plus_one_queries)
                ),
                'recommendation' => __('Refactor to use JOIN queries or eager loading to prevent N+1 queries.', 'wp-performance-debugger'),
                'details' => $n_plus_one_queries,
            );
        }

        // Check for duplicate queries
        $duplicate_queries = $this->find_duplicate_queries($queries);
        if (!empty($duplicate_queries)) {
            $issues[] = array(
                'type' => 'info',
                'category' => 'database',
                'message' => sprintf(
                    __('Found %d duplicate database queries', 'wp-performance-debugger'),
                    count($duplicate_queries)
                ),
                'recommendation' => __('Consider caching results or optimizing code to avoid duplicate queries.', 'wp-performance-debugger'),
                'details' => $duplicate_queries,
            );
        }

        // Check for missing indexes (simplified check)
        $missing_indexes = $this->check_missing_indexes($queries);
        if (!empty($missing_indexes)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'database',
                'message' => __('Potential missing database indexes detected', 'wp-performance-debugger'),
                'recommendation' => __('Consider adding indexes on frequently queried columns.', 'wp-performance-debugger'),
                'details' => $missing_indexes,
            );
        }

        // Check query count
        $query_count = count($queries);
        if ($query_count > 100) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'database',
                'message' => sprintf(
                    __('High number of database queries: %d', 'wp-performance-debugger'),
                    $query_count
                ),
                'recommendation' => __('Consider implementing caching or optimizing database queries.', 'wp-performance-debugger'),
            );
        }

        return $issues;
    }

    /**
     * Find slow queries (>100ms)
     *
     * @param array $queries Query data
     * @return array Slow queries
     */
    private function find_slow_queries($queries) {
        $slow_queries = array();

        foreach ($queries as $query) {
            if ($query['time'] > 0.1) { // 100ms threshold
                $slow_queries[] = array(
                    'query' => $this->sanitize_query($query['query']),
                    'time' => round($query['time'] * 1000, 2) . 'ms',
                    'timestamp' => $query['timestamp'],
                );
            }
        }

        return array_slice($slow_queries, 0, 10); // Limit to first 10 for performance
    }

    /**
     * Find duplicate queries
     *
     * @param array $queries Array of executed queries
     * @return array Duplicate queries
     */
    private function find_duplicate_queries($queries) {
        $query_counts = array();
        $duplicates = array();

        foreach ($queries as $query) {
            $query_sql = $query['query'];
            $normalized_query = $this->normalize_query($query_sql);

            if (!isset($query_counts[$normalized_query])) {
                $query_counts[$normalized_query] = array(
                    'count' => 0,
                    'queries' => array(),
                );
            }

            $query_counts[$normalized_query]['count']++;
            $query_counts[$normalized_query]['queries'][] = $query;
        }

        foreach ($query_counts as $normalized_query => $data) {
            if ($data['count'] > 1) {
                $duplicates[] = array(
                    'query' => $normalized_query,
                    'count' => $data['count'],
                    'total_time' => array_sum(array_column($data['queries'], 'time')),
                );
            }
        }

        // Sort by count descending
        usort($duplicates, function($a, $b) {
            return $b['count'] <=> $a['count'];
        });

        return array_slice($duplicates, 0, 10);
    }

    /**
     * Find N+1 query patterns
     *
     * @param array $queries Array of executed queries
     * @return array N+1 query patterns
     */
    private function find_n_plus_one_queries($queries) {
        $n_plus_one_patterns = array();

        // Group queries by similar patterns
        $query_groups = array();
        foreach ($queries as $query) {
            $pattern = $this->extract_query_pattern($query['query']);
            if ($pattern) {
                if (!isset($query_groups[$pattern])) {
                    $query_groups[$pattern] = array();
                }
                $query_groups[$pattern][] = $query;
            }
        }

        // Look for patterns that suggest N+1 queries
        foreach ($query_groups as $pattern => $group_queries) {
            if (count($group_queries) > 5) { // More than 5 similar queries
                $avg_time = array_sum(array_column($group_queries, 'time')) / count($group_queries);

                // Check if queries are executed in rapid succession (within 100ms)
                $timestamps = array_column($group_queries, 'timestamp');
                sort($timestamps);
                $time_span = end($timestamps) - $timestamps[0];

                if ($time_span < 0.1 && count($group_queries) > 3) { // Rapid succession
                    $n_plus_one_patterns[] = array(
                        'pattern' => $pattern,
                        'count' => count($group_queries),
                        'avg_time' => $avg_time,
                        'time_span' => $time_span,
                        'sample_query' => $group_queries[0]['query'],
                    );
                }
            }
        }

        usort($n_plus_one_patterns, function($a, $b) {
            return $b['count'] <=> $a['count'];
        });

        return array_slice($n_plus_one_patterns, 0, 5);
    }

    /**
     * Extract query pattern for N+1 detection
     */
    private function extract_query_pattern($query) {
        // Remove specific IDs/values to find patterns
        $pattern = preg_replace('/\b\d+\b/', '?', $query);
        $pattern = preg_replace('/\'[^\']*\'/', '?', $pattern);

        return trim($pattern);
    }

    /**
     * Check for potential missing indexes (simplified)
     *
     * @param array $queries Query data
     * @return array Potential missing indexes
     */
    private function check_missing_indexes($queries) {
        $missing_indexes = array();

        foreach ($queries as $query) {
            $query_sql = $query['query'];

            // Look for SELECT queries with WHERE clauses that might benefit from indexes
            if (preg_match('/^SELECT.*WHERE.*=.*$/i', $query_sql)) {
                // Extract table name and WHERE conditions
                if (preg_match('/FROM\s+([^\s,)]+)/i', $query_sql, $table_match)) {
                    $table = $table_match[1];

                    // Extract WHERE conditions
                    if (preg_match('/WHERE\s+(.*?)(\s+(GROUP|ORDER|LIMIT|$))/i', $query_sql, $where_match)) {
                        $where_clause = $where_match[1];

                        // Look for column = value patterns
                        if (preg_match_all('/([^\s=]+)\s*=\s*[^=]/', $where_clause, $column_matches)) {
                            foreach ($column_matches[1] as $column) {
                                $column = trim($column, '`');
                                $key = $table . '.' . $column;

                                if (!isset($missing_indexes[$key])) {
                                    $missing_indexes[$key] = array(
                                        'table' => $table,
                                        'column' => $column,
                                        'occurrences' => 0,
                                    );
                                }
                                $missing_indexes[$key]['occurrences']++;
                            }
                        }
                    }
                }
            }
        }

        // Filter suggestions with multiple occurrences
        $missing_indexes = array_filter($missing_indexes, function($index) {
            return $index['occurrences'] > 2;
        });

        return array_values($missing_indexes);
    }

    /**
     * Normalize query for duplicate detection
     *
     * @param string $query SQL query
     * @return string Normalized query
     */
    private function normalize_query($query) {
        // Remove numeric values and simplify IN clauses
        $normalized = preg_replace('/\b\d+\b/', '?', $query);
        $normalized = preg_replace('/IN\s*\([^)]+\)/i', 'IN (?)', $normalized);

        return strtolower(trim($normalized));
    }

    /**
     * Sanitize query for display (remove sensitive data)
     *
     * @param string $query SQL query
     * @return string Sanitized query
     */
    private function sanitize_query($query) {
        // Remove potential sensitive data from query display
        $sanitized = preg_replace('/(["\'])([^"\']*password[^"\']*)(["\'])/i', '$1***$3', $query);
        $sanitized = preg_replace('/(["\'])([^"\']*key[^"\']*)(["\'])/i', '$1***$3', $sanitized);

        return $sanitized;
    }
}