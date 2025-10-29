<?php
/**
 * Heatmap Generator class
 *
 * Visualize bottlenecks by severity
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Heatmap_Generator class
 */
class Heatmap_Generator {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Severity thresholds
     *
     * @var array
     */
    private $severity_thresholds = array(
        'load_time' => array('low' => 1000, 'medium' => 3000, 'high' => 5000),
        'query_time' => array('low' => 100, 'medium' => 500, 'high' => 1000),
        'memory_usage' => array('low' => 33554432, 'medium' => 67108864, 'high' => 134217728), // 32MB, 64MB, 128MB
        'query_count' => array('low' => 50, 'medium' => 100, 'high' => 200)
    );

    /**
     * Color schemes for different severity levels
     *
     * @var array
     */
    private $color_schemes = array(
        'severity' => array(
            'low' => '#4CAF50',      // Green
            'medium' => '#FFC107',   // Yellow/Orange
            'high' => '#F44336'      // Red
        ),
        'component' => array(
            'database' => '#2196F3',   // Blue
            'plugins' => '#9C27B0',    // Purple
            'theme' => '#FF9800',      // Orange
            'server' => '#795548',     // Brown
            'assets' => '#607D8B'      // Blue Grey
        )
    );

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('heatmap-generator');
        $this->logger->info('Heatmap Generator initialized');
    }

    /**
     * Generate heatmap data from performance metrics
     *
     * @param array $metrics Performance metrics
     * @param array $issues Detected issues
     * @return array Heatmap data
     */
    public function generate_heatmap($metrics, $issues = array()) {
        $this->logger->info('Generating performance heatmap');

        $heatmap_data = array(
            'nodes' => array(),
            'connections' => array(),
            'severity_legend' => $this->color_schemes['severity'],
            'component_legend' => $this->color_schemes['component'],
            'generated_at' => current_time('mysql')
        );

        // Create nodes for different performance areas
        $heatmap_data['nodes'] = $this->create_performance_nodes($metrics);

        // Create connections showing relationships
        $heatmap_data['connections'] = $this->create_performance_connections($metrics, $issues);

        // Add issue overlays
        $heatmap_data['issue_overlays'] = $this->create_issue_overlays($issues);

        $this->logger->info('Heatmap generated', array(
            'nodes_count' => count($heatmap_data['nodes']),
            'connections_count' => count($heatmap_data['connections']),
            'issues_count' => count($issues)
        ));

        return $heatmap_data;
    }

    /**
     * Create performance nodes
     *
     * @param array $metrics Performance metrics
     * @return array Performance nodes
     */
    private function create_performance_nodes($metrics) {
        $nodes = array();

        // Main performance metrics
        $main_metrics = array(
            'load_time' => array(
                'label' => __('Load Time', 'wp-performance-debugger'),
                'value' => $metrics['load_time'] ?? 0,
                'unit' => 'ms',
                'component' => 'server',
                'position' => array('x' => 100, 'y' => 100)
            ),
            'ttfb' => array(
                'label' => __('Time to First Byte', 'wp-performance-debugger'),
                'value' => $metrics['ttfb'] ?? 0,
                'unit' => 'ms',
                'component' => 'server',
                'position' => array('x' => 300, 'y' => 100)
            ),
            'query_count' => array(
                'label' => __('DB Queries', 'wp-performance-debugger'),
                'value' => $metrics['query_count'] ?? 0,
                'unit' => '',
                'component' => 'database',
                'position' => array('x' => 500, 'y' => 100)
            ),
            'query_time' => array(
                'label' => __('Query Time', 'wp-performance-debugger'),
                'value' => $metrics['query_time'] ?? 0,
                'unit' => 'ms',
                'component' => 'database',
                'position' => array('x' => 700, 'y' => 100)
            ),
            'memory_usage' => array(
                'label' => __('Memory Usage', 'wp-performance-debugger'),
                'value' => $metrics['memory_usage'] ?? 0,
                'unit' => 'MB',
                'component' => 'server',
                'position' => array('x' => 100, 'y' => 300)
            )
        );

        foreach ($main_metrics as $key => $metric) {
            $nodes[] = array_merge($metric, array(
                'id' => $key,
                'severity' => $this->calculate_severity($key, $metric['value']),
                'color' => $this->get_component_color($metric['component']),
                'formatted_value' => $this->format_metric_value($metric['value'], $metric['unit'])
            ));
        }

        // Plugin nodes
        if (isset($metrics['plugin_times']) && is_array($metrics['plugin_times'])) {
            $plugin_nodes = $this->create_plugin_nodes($metrics['plugin_times']);
            $nodes = array_merge($nodes, $plugin_nodes);
        }

        // Hook nodes
        if (isset($metrics['hook_times']) && is_array($metrics['hook_times'])) {
            $hook_nodes = $this->create_hook_nodes($metrics['hook_times']);
            $nodes = array_merge($nodes, $hook_nodes);
        }

        return $nodes;
    }

    /**
     * Create plugin performance nodes
     *
     * @param array $plugin_times Plugin execution times
     * @return array Plugin nodes
     */
    private function create_plugin_nodes($plugin_times) {
        $nodes = array();
        $x_offset = 200;
        $y_offset = 500;

        $slow_plugins = array_filter($plugin_times, function($time) {
            return $time > 50; // Only show plugins taking more than 50ms
        });

        arsort($slow_plugins); // Sort by execution time descending
        $slow_plugins = array_slice($slow_plugins, 0, 8); // Limit to top 8

        foreach ($slow_plugins as $plugin => $time) {
            $nodes[] = array(
                'id' => 'plugin_' . sanitize_key($plugin),
                'label' => $plugin,
                'value' => $time,
                'unit' => 'ms',
                'component' => 'plugins',
                'severity' => $this->calculate_plugin_severity($time),
                'color' => $this->get_component_color('plugins'),
                'formatted_value' => round($time, 2) . 'ms',
                'position' => array('x' => $x_offset, 'y' => $y_offset),
                'type' => 'plugin'
            );

            $x_offset += 150;
            if ($x_offset > 800) {
                $x_offset = 200;
                $y_offset += 100;
            }
        }

        return $nodes;
    }

    /**
     * Create hook performance nodes
     *
     * @param array $hook_times Hook execution times
     * @return array Hook nodes
     */
    private function create_hook_nodes($hook_times) {
        $nodes = array();
        $x_offset = 200;
        $y_offset = 700;

        $slow_hooks = array_filter($hook_times, function($time) {
            return $time > 20; // Only show hooks taking more than 20ms
        });

        arsort($slow_hooks); // Sort by execution time descending
        $slow_hooks = array_slice($slow_hooks, 0, 6); // Limit to top 6

        foreach ($slow_hooks as $hook => $time) {
            $nodes[] = array(
                'id' => 'hook_' . sanitize_key($hook),
                'label' => $hook,
                'value' => $time,
                'unit' => 'ms',
                'component' => 'plugins',
                'severity' => $this->calculate_hook_severity($time),
                'color' => $this->get_component_color('plugins'),
                'formatted_value' => round($time, 2) . 'ms',
                'position' => array('x' => $x_offset, 'y' => $y_offset),
                'type' => 'hook'
            );

            $x_offset += 150;
        }

        return $nodes;
    }

    /**
     * Create performance connections
     *
     * @param array $metrics Performance metrics
     * @param array $issues Detected issues
     * @return array Connection data
     */
    private function create_performance_connections($metrics, $issues) {
        $connections = array();

        // Connect high query time to high query count
        if (($metrics['query_time'] ?? 0) > 500 && ($metrics['query_count'] ?? 0) > 50) {
            $connections[] = array(
                'from' => 'query_time',
                'to' => 'query_count',
                'strength' => 'strong',
                'type' => 'correlation',
                'description' => __('High query time often correlates with high query count', 'wp-performance-debugger')
            );
        }

        // Connect slow plugins to load time
        if (isset($metrics['plugin_times'])) {
            foreach ($metrics['plugin_times'] as $plugin => $time) {
                if ($time > 100) {
                    $connections[] = array(
                        'from' => 'plugin_' . sanitize_key($plugin),
                        'to' => 'load_time',
                        'strength' => 'medium',
                        'type' => 'causation',
                        'description' => sprintf(__('Plugin "%s" contributes to slow load time', 'wp-performance-debugger'), $plugin)
                    );
                }
            }
        }

        // Connect issues to affected metrics
        foreach ($issues as $issue) {
            $affected_metric = $this->get_issue_affected_metric($issue);
            if ($affected_metric) {
                $connections[] = array(
                    'from' => $issue['type'] . '_' . uniqid(),
                    'to' => $affected_metric,
                    'strength' => 'strong',
                    'type' => 'issue_impact',
                    'description' => $issue['description'] ?? '',
                    'severity' => $issue['severity'] ?? 'medium'
                );
            }
        }

        return $connections;
    }

    /**
     * Create issue overlays for heatmap
     *
     * @param array $issues Detected issues
     * @return array Issue overlay data
     */
    private function create_issue_overlays($issues) {
        $overlays = array();

        foreach ($issues as $index => $issue) {
            $overlays[] = array(
                'id' => 'issue_' . $index,
                'type' => $issue['type'] ?? 'unknown',
                'severity' => $issue['severity'] ?? 'medium',
                'title' => $issue['title'] ?? __('Performance Issue', 'wp-performance-debugger'),
                'description' => $issue['description'] ?? '',
                'position' => $this->calculate_issue_position($issue),
                'color' => $this->get_severity_color($issue['severity'] ?? 'medium'),
                'recommendations' => $issue['recommendations'] ?? array()
            );
        }

        return $overlays;
    }

    /**
     * Calculate severity level for a metric
     *
     * @param string $metric Metric key
     * @param mixed $value Metric value
     * @return string Severity level
     */
    private function calculate_severity($metric, $value) {
        if (!isset($this->severity_thresholds[$metric])) {
            return 'low';
        }

        $thresholds = $this->severity_thresholds[$metric];

        if ($value >= $thresholds['high']) {
            return 'high';
        } elseif ($value >= $thresholds['medium']) {
            return 'medium';
        } else {
            return 'low';
        }
    }

    /**
     * Calculate severity for plugin execution time
     *
     * @param float $time Execution time in milliseconds
     * @return string Severity level
     */
    private function calculate_plugin_severity($time) {
        if ($time > 500) {
            return 'high';
        } elseif ($time > 100) {
            return 'medium';
        } else {
            return 'low';
        }
    }

    /**
     * Calculate severity for hook execution time
     *
     * @param float $time Execution time in milliseconds
     * @return string Severity level
     */
    private function calculate_hook_severity($time) {
        if ($time > 100) {
            return 'high';
        } elseif ($time > 50) {
            return 'medium';
        } else {
            return 'low';
        }
    }

    /**
     * Get component color
     *
     * @param string $component Component name
     * @return string Color hex code
     */
    private function get_component_color($component) {
        return $this->color_schemes['component'][$component] ?? '#607D8B';
    }

    /**
     * Get severity color
     *
     * @param string $severity Severity level
     * @return string Color hex code
     */
    private function get_severity_color($severity) {
        return $this->color_schemes['severity'][$severity] ?? '#FFC107';
    }

    /**
     * Format metric value for display
     *
     * @param mixed $value Raw value
     * @param string $unit Unit suffix
     * @return string Formatted value
     */
    private function format_metric_value($value, $unit) {
        switch ($unit) {
            case 'ms':
                return round($value, 2) . 'ms';
            case 'MB':
                return round($value / 1024 / 1024, 2) . 'MB';
            default:
                return number_format($value) . $unit;
        }
    }

    /**
     * Get affected metric for an issue
     *
     * @param array $issue Issue data
     * @return string|null Affected metric key
     */
    private function get_issue_affected_metric($issue) {
        $type = $issue['type'] ?? '';

        switch ($type) {
            case 'database_bottleneck':
            case 'slow_queries':
            case 'n_plus_one_queries':
                return 'query_time';
            case 'plugin_bottleneck':
            case 'slow_plugin':
                return 'load_time';
            case 'high_memory_usage':
                return 'memory_usage';
            case 'high_query_count':
                return 'query_count';
            default:
                return 'load_time';
        }
    }

    /**
     * Calculate position for issue overlay
     *
     * @param array $issue Issue data
     * @return array Position coordinates
     */
    private function calculate_issue_position($issue) {
        $type = $issue['type'] ?? '';

        // Position issues based on their type
        switch ($type) {
            case 'database_bottleneck':
            case 'slow_queries':
                return array('x' => 600, 'y' => 150);
            case 'plugin_bottleneck':
                return array('x' => 400, 'y' => 550);
            case 'high_memory_usage':
                return array('x' => 150, 'y' => 350);
            default:
                return array('x' => 400, 'y' => 200);
        }
    }

    /**
     * Generate heatmap HTML for admin display
     *
     * @param array $heatmap_data Heatmap data
     * @return string HTML output
     */
    public function generate_heatmap_html($heatmap_data) {
        ob_start();
        ?>
        <div class="wp-performance-heatmap" style="position: relative; width: 100%; height: 600px; border: 1px solid #ddd; background: #f9f9f9;">
            <canvas id="performance-heatmap-canvas" width="1000" height="600"></canvas>

            <!-- Legend -->
            <div class="heatmap-legend" style="position: absolute; top: 10px; right: 10px; background: white; padding: 10px; border-radius: 4px; box-shadow: 0 2px 4px rgba(0,0,0,0.1);">
                <h4><?php _e('Severity Levels', 'wp-performance-debugger'); ?></h4>
                <div style="display: flex; gap: 10px; margin-top: 5px;">
                    <div style="display: flex; align-items: center; gap: 5px;">
                        <div style="width: 12px; height: 12px; background: <?php echo $this->color_schemes['severity']['low']; ?>; border-radius: 50%;"></div>
                        <span><?php _e('Low', 'wp-performance-debugger'); ?></span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 5px;">
                        <div style="width: 12px; height: 12px; background: <?php echo $this->color_schemes['severity']['medium']; ?>; border-radius: 50%;"></div>
                        <span><?php _e('Medium', 'wp-performance-debugger'); ?></span>
                    </div>
                    <div style="display: flex; align-items: center; gap: 5px;">
                        <div style="width: 12px; height: 12px; background: <?php echo $this->color_schemes['severity']['high']; ?>; border-radius: 50%;"></div>
                        <span><?php _e('High', 'wp-performance-debugger'); ?></span>
                    </div>
                </div>
            </div>

            <!-- Issue Overlays -->
            <?php foreach ($heatmap_data['issue_overlays'] ?? array() as $overlay): ?>
                <div class="heatmap-issue-overlay"
                     style="position: absolute;
                            left: <?php echo $overlay['position']['x']; ?>px;
                            top: <?php echo $overlay['position']['y']; ?>px;
                            background: <?php echo $overlay['color']; ?>20;
                            border: 2px solid <?php echo $overlay['color']; ?>;
                            border-radius: 8px;
                            padding: 8px;
                            max-width: 200px;
                            cursor: pointer;"
                     title="<?php echo esc_attr($overlay['description']); ?>">
                    <strong><?php echo esc_html($overlay['title']); ?></strong>
                </div>
            <?php endforeach; ?>
        </div>

        <script>
        // Simple canvas-based heatmap visualization
        document.addEventListener('DOMContentLoaded', function() {
            const canvas = document.getElementById('performance-heatmap-canvas');
            const ctx = canvas.getContext('2d');

            // Heatmap data would be passed from PHP
            const heatmapData = <?php echo wp_json_encode($heatmap_data); ?>;

            // Draw nodes
            heatmapData.nodes.forEach(function(node) {
                ctx.beginPath();
                ctx.arc(node.position.x, node.position.y, 30, 0, 2 * Math.PI);
                ctx.fillStyle = node.color;
                ctx.fill();
                ctx.strokeStyle = '#fff';
                ctx.lineWidth = 2;
                ctx.stroke();

                // Draw label
                ctx.fillStyle = '#000';
                ctx.font = '12px Arial';
                ctx.textAlign = 'center';
                ctx.fillText(node.label, node.position.x, node.position.y + 45);
                ctx.fillText(node.formatted_value, node.position.x, node.position.y + 60);
            });

            // Draw connections
            heatmapData.connections.forEach(function(connection) {
                const fromNode = heatmapData.nodes.find(n => n.id === connection.from);
                const toNode = heatmapData.nodes.find(n => n.id === connection.to);

                if (fromNode && toNode) {
                    ctx.beginPath();
                    ctx.moveTo(fromNode.position.x, fromNode.position.y);
                    ctx.lineTo(toNode.position.x, toNode.position.y);
                    ctx.strokeStyle = connection.severity === 'high' ? '#F44336' : '#FFC107';
                    ctx.lineWidth = connection.strength === 'strong' ? 3 : 1;
                    ctx.stroke();
                }
            });
        });
        </script>
        <?php
        return ob_get_clean();
    }

    /**
     * Export heatmap as JSON
     *
     * @param array $heatmap_data Heatmap data
     * @return string JSON data
     */
    public function export_heatmap_json($heatmap_data) {
        return wp_json_encode($heatmap_data, JSON_PRETTY_PRINT);
    }

    /**
     * Update severity thresholds
     *
     * @param array $new_thresholds New threshold values
     */
    public function update_severity_thresholds($new_thresholds) {
        $this->severity_thresholds = array_merge($this->severity_thresholds, $new_thresholds);
        update_option('wp_perf_heatmap_thresholds', $this->severity_thresholds);
        $this->logger->info('Heatmap severity thresholds updated', $new_thresholds);
    }

    /**
     * Get current severity thresholds
     *
     * @return array Current thresholds
     */
    public function get_severity_thresholds() {
        return $this->severity_thresholds;
    }
}