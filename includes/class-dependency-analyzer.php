<?php
/**
 * Dependency Analyzer class
 *
 * Build dependency graphs between hooks, functions, and queries
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Dependency_Analyzer class
 */
class Dependency_Analyzer {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Dependency graph
     *
     * @var array
     */
    private $dependency_graph = array();

    /**
     * Current execution context
     *
     * @var array
     */
    private $execution_context = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('dependency-analyzer');
        $this->logger->info('Dependency Analyzer initialized');

        $this->init_dependency_tracking();
    }

    /**
     * Initialize dependency tracking
     */
    private function init_dependency_tracking() {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return;
        }

        // Track hook executions
        add_action('all', array($this, 'track_hook_execution'), 1);
        add_action('shutdown', array($this, 'finalize_dependency_graph'), 9999);

        // Track function calls (selective)
        $this->track_core_function_calls();

        $this->logger->debug('Dependency tracking initialized');
    }

    /**
     * Track hook execution
     *
     * @param string $hook Hook name
     */
    public function track_hook_execution($hook) {
        // Skip WordPress internal hooks to reduce noise
        $skip_hooks = array(
            'gettext',
            'gettext_with_context',
            'ngettext',
            'sanitize_title',
            'wp_title',
            'document_title_parts',
            'pre_get_document_title'
        );

        if (in_array($hook, $skip_hooks, true)) {
            return;
        }

        $context_id = $this->get_current_context_id();

        if (!isset($this->dependency_graph[$context_id])) {
            $this->dependency_graph[$context_id] = array(
                'type' => 'hook',
                'name' => $hook,
                'executions' => 0,
                'children' => array(),
                'queries' => array(),
                'functions' => array(),
                'start_time' => microtime(true)
            );
        }

        $this->dependency_graph[$context_id]['executions']++;

        // Update execution context
        array_push($this->execution_context, $context_id);
    }

    /**
     * Track core function calls
     */
    private function track_core_function_calls() {
        $core_functions = array(
            'WP_Query::__construct',
            'get_posts',
            'wp_get_nav_menu_items',
            'get_option',
            'update_option',
            'get_transient',
            'set_transient',
            'wp_remote_get',
            'wp_remote_post'
        );

        foreach ($core_functions as $function) {
            // Add pre-filter to track function start
            add_filter('pre_' . str_replace('::', '_', $function), array($this, 'track_function_start'), 1);
            // Add post-filter to track function end
            add_filter(str_replace('::', '_', $function), array($this, 'track_function_end'), 9999);
        }
    }

    /**
     * Track function start
     *
     * @param mixed $value Function return value (for filters)
     * @return mixed
     */
    public function track_function_start($value) {
        $function_name = $this->get_calling_function();
        $context_id = $this->get_current_context_id();

        $function_id = 'function_' . md5($function_name . microtime());

        $this->dependency_graph[$function_id] = array(
            'type' => 'function',
            'name' => $function_name,
            'parent_context' => $context_id,
            'start_time' => microtime(true),
            'queries' => array(),
            'children' => array()
        );

        // Add to parent's children
        if ($context_id && isset($this->dependency_graph[$context_id])) {
            $this->dependency_graph[$context_id]['children'][] = $function_id;
        }

        array_push($this->execution_context, $function_id);

        return $value;
    }

    /**
     * Track function end
     *
     * @param mixed $value Function return value
     * @return mixed
     */
    public function track_function_end($value) {
        $function_id = array_pop($this->execution_context);

        if ($function_id && isset($this->dependency_graph[$function_id])) {
            $this->dependency_graph[$function_id]['end_time'] = microtime(true);
            $this->dependency_graph[$function_id]['duration'] = ($this->dependency_graph[$function_id]['end_time'] - $this->dependency_graph[$function_id]['start_time']) * 1000;
        }

        return $value;
    }

    /**
     * Track database query
     *
     * @param string $query SQL query
     * @param array $query_data Query execution data
     */
    public function track_database_query($query, $query_data = array()) {
        $context_id = $this->get_current_context_id();

        if ($context_id && isset($this->dependency_graph[$context_id])) {
            $this->dependency_graph[$context_id]['queries'][] = array(
                'sql' => $query,
                'time' => $query_data['time'] ?? 0,
                'timestamp' => microtime(true)
            );
        }
    }

    /**
     * Get current execution context ID
     *
     * @return string|null Context ID
     */
    private function get_current_context_id() {
        return !empty($this->execution_context) ? end($this->execution_context) : null;
    }

    /**
     * Get calling function name
     *
     * @return string Function name
     */
    private function get_calling_function() {
        $backtrace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 3);
        if (isset($backtrace[2]['function'])) {
            $function = $backtrace[2]['function'];
            if (isset($backtrace[2]['class'])) {
                $function = $backtrace[2]['class'] . '::' . $function;
            }
            return $function;
        }
        return 'unknown';
    }

    /**
     * Finalize dependency graph
     */
    public function finalize_dependency_graph() {
        // Calculate final durations and clean up
        foreach ($this->dependency_graph as $id => &$node) {
            if (isset($node['start_time']) && !isset($node['end_time'])) {
                $node['end_time'] = microtime(true);
                $node['duration'] = ($node['end_time'] - $node['start_time']) * 1000;
            }
        }

        // Store dependency graph
        set_transient('wp_perf_dependency_graph', $this->dependency_graph, 3600);

        $this->logger->info('Dependency graph finalized', array(
            'nodes_count' => count($this->dependency_graph),
            'contexts_tracked' => count($this->execution_context)
        ));
    }

    /**
     * Get dependency graph
     *
     * @return array Dependency graph
     */
    public function get_dependency_graph() {
        return $this->dependency_graph;
    }

    /**
     * Get dependency graph as adjacency list
     *
     * @return array Adjacency list
     */
    public function get_adjacency_list() {
        $adjacency_list = array();

        foreach ($this->dependency_graph as $node_id => $node) {
            $adjacency_list[$node_id] = array(
                'node' => $node,
                'connections' => array()
            );

            // Add children connections
            if (!empty($node['children'])) {
                foreach ($node['children'] as $child_id) {
                    $adjacency_list[$node_id]['connections'][] = array(
                        'to' => $child_id,
                        'type' => 'child',
                        'weight' => 1
                    );
                }
            }

            // Add query connections
            if (!empty($node['queries'])) {
                foreach ($node['queries'] as $query_index => $query) {
                    $query_id = $node_id . '_query_' . $query_index;
                    $adjacency_list[$node_id]['connections'][] = array(
                        'to' => $query_id,
                        'type' => 'query',
                        'weight' => $query['time'] ?? 1
                    );

                    // Add query node
                    $adjacency_list[$query_id] = array(
                        'node' => array(
                            'type' => 'query',
                            'name' => $this->extract_query_type($query['sql']),
                            'sql' => $query['sql'],
                            'time' => $query['time'] ?? 0
                        ),
                        'connections' => array()
                    );
                }
            }
        }

        return $adjacency_list;
    }

    /**
     * Extract query type from SQL
     *
     * @param string $sql SQL query
     * @return string Query type
     */
    private function extract_query_type($sql) {
        $sql = trim(strtoupper($sql));

        if (strpos($sql, 'SELECT') === 0) {
            return 'SELECT';
        } elseif (strpos($sql, 'INSERT') === 0) {
            return 'INSERT';
        } elseif (strpos($sql, 'UPDATE') === 0) {
            return 'UPDATE';
        } elseif (strpos($sql, 'DELETE') === 0) {
            return 'DELETE';
        } else {
            return 'OTHER';
        }
    }

    /**
     * Find performance bottlenecks in dependency graph
     *
     * @return array Bottleneck analysis
     */
    public function find_bottlenecks() {
        $bottlenecks = array();

        foreach ($this->dependency_graph as $node_id => $node) {
            $issues = array();

            // Check for slow hooks
            if ($node['type'] === 'hook' && isset($node['duration']) && $node['duration'] > 100) {
                $issues[] = array(
                    'type' => 'slow_hook',
                    'description' => sprintf(__('Hook "%s" took %.2fms to execute', 'wp-performance-debugger'), $node['name'], $node['duration']),
                    'severity' => 'medium'
                );
            }

            // Check for functions with many queries
            if ($node['type'] === 'function' && isset($node['queries']) && count($node['queries']) > 5) {
                $total_query_time = array_sum(array_column($node['queries'], 'time'));
                $issues[] = array(
                    'type' => 'query_heavy_function',
                    'description' => sprintf(__('Function "%s" executed %d queries totaling %.2fms', 'wp-performance-debugger'), $node['name'], count($node['queries']), $total_query_time),
                    'severity' => 'high'
                );
            }

            // Check for hooks with many children
            if ($node['type'] === 'hook' && isset($node['children']) && count($node['children']) > 20) {
                $issues[] = array(
                    'type' => 'complex_hook',
                    'description' => sprintf(__('Hook "%s" has %d child executions, indicating complexity', 'wp-performance-debugger'), $node['name'], count($node['children'])),
                    'severity' => 'low'
                );
            }

            if (!empty($issues)) {
                $bottlenecks[$node_id] = array(
                    'node' => $node,
                    'issues' => $issues
                );
            }
        }

        return $bottlenecks;
    }

    /**
     * Generate dependency graph visualization data
     *
     * @return array Visualization data
     */
    public function generate_visualization_data() {
        $adjacency_list = $this->get_adjacency_list();
        $visualization_data = array(
            'nodes' => array(),
            'edges' => array()
        );

        $node_positions = $this->calculate_node_positions($adjacency_list);

        foreach ($adjacency_list as $node_id => $node_data) {
            $visualization_data['nodes'][] = array(
                'id' => $node_id,
                'label' => $this->get_node_label($node_data['node']),
                'type' => $node_data['node']['type'],
                'x' => $node_positions[$node_id]['x'],
                'y' => $node_positions[$node_id]['y'],
                'size' => $this->calculate_node_size($node_data['node']),
                'color' => $this->get_node_color($node_data['node'])
            );

            foreach ($node_data['connections'] as $connection) {
                $visualization_data['edges'][] = array(
                    'from' => $node_id,
                    'to' => $connection['to'],
                    'type' => $connection['type'],
                    'weight' => $connection['weight']
                );
            }
        }

        return $visualization_data;
    }

    /**
     * Calculate node positions for visualization
     *
     * @param array $adjacency_list Adjacency list
     * @return array Node positions
     */
    private function calculate_node_positions($adjacency_list) {
        $positions = array();
        $levels = $this->organize_nodes_by_levels($adjacency_list);

        $center_x = 400;
        $level_height = 100;

        foreach ($levels as $level => $level_nodes) {
            $level_width = count($level_nodes) * 120;
            $start_x = $center_x - ($level_width / 2);
            $y = $level * $level_height + 50;

            foreach ($level_nodes as $index => $node_id) {
                $positions[$node_id] = array(
                    'x' => $start_x + ($index * 120),
                    'y' => $y
                );
            }
        }

        return $positions;
    }

    /**
     * Organize nodes by dependency levels
     *
     * @param array $adjacency_list Adjacency list
     * @return array Nodes organized by levels
     */
    private function organize_nodes_by_levels($adjacency_list) {
        $levels = array();
        $processed = array();

        // Start with root nodes (no parents)
        $root_nodes = array();
        foreach ($adjacency_list as $node_id => $node_data) {
            $has_parent = false;
            foreach ($adjacency_list as $other_node_id => $other_node_data) {
                if (in_array($node_id, array_column($other_node_data['connections'], 'to'))) {
                    $has_parent = true;
                    break;
                }
            }

            if (!$has_parent) {
                $root_nodes[] = $node_id;
            }
        }

        $levels[0] = $root_nodes;
        $processed = array_merge($processed, $root_nodes);

        $level = 1;
        while (true) {
            $level_nodes = array();

            foreach ($levels[$level - 1] as $parent_node) {
                if (!isset($adjacency_list[$parent_node])) {
                    continue;
                }

                foreach ($adjacency_list[$parent_node]['connections'] as $connection) {
                    $child_node = $connection['to'];
                    if (!in_array($child_node, $processed) && isset($adjacency_list[$child_node])) {
                        $level_nodes[] = $child_node;
                        $processed[] = $child_node;
                    }
                }
            }

            if (empty($level_nodes)) {
                break;
            }

            $levels[$level] = array_unique($level_nodes);
            $level++;
        }

        return $levels;
    }

    /**
     * Get node label for visualization
     *
     * @param array $node Node data
     * @return string Node label
     */
    private function get_node_label($node) {
        switch ($node['type']) {
            case 'hook':
                return 'H: ' . $node['name'];
            case 'function':
                return 'F: ' . $node['name'];
            case 'query':
                return 'Q: ' . $node['name'];
            default:
                return $node['name'] ?? 'Unknown';
        }
    }

    /**
     * Calculate node size based on importance
     *
     * @param array $node Node data
     * @return int Node size
     */
    private function calculate_node_size($node) {
        $base_size = 20;

        // Size based on duration
        if (isset($node['duration'])) {
            $base_size += min($node['duration'] / 10, 30);
        }

        // Size based on children count
        if (isset($node['children'])) {
            $base_size += min(count($node['children']) * 2, 20);
        }

        // Size based on query count
        if (isset($node['queries'])) {
            $base_size += min(count($node['queries']) * 3, 25);
        }

        return (int) $base_size;
    }

    /**
     * Get node color based on type
     *
     * @param array $node Node data
     * @return string Color hex code
     */
    private function get_node_color($node) {
        switch ($node['type']) {
            case 'hook':
                return '#2196F3'; // Blue
            case 'function':
                return '#4CAF50'; // Green
            case 'query':
                return '#FF9800'; // Orange
            default:
                return '#9E9E9E'; // Grey
        }
    }

    /**
     * Export dependency graph as JSON
     *
     * @return string JSON data
     */
    public function export_graph_json() {
        return wp_json_encode(array(
            'graph' => $this->dependency_graph,
            'adjacency_list' => $this->get_adjacency_list(),
            'visualization' => $this->generate_visualization_data(),
            'bottlenecks' => $this->find_bottlenecks(),
            'exported_at' => current_time('mysql')
        ), JSON_PRETTY_PRINT);
    }

    /**
     * Clear dependency graph
     */
    public function clear_graph() {
        $this->dependency_graph = array();
        $this->execution_context = array();
        delete_transient('wp_perf_dependency_graph');
        $this->logger->info('Dependency graph cleared');
    }
}