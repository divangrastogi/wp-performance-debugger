<?php
/**
 * Recommendation Engine class
 *
 * Generate smart, rule-based performance recommendations
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Recommendation_Engine class
 */
class Recommendation_Engine {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Recommendation rules
     *
     * @var array
     */
    private $recommendation_rules = array();

    /**
     * Applied recommendations cache
     *
     * @var array
     */
    private $applied_recommendations = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('recommendation-engine');
        $this->logger->info('Recommendation Engine initialized');

        $this->init_recommendation_rules();
    }

    /**
     * Initialize recommendation rules
     */
    private function init_recommendation_rules() {
        $this->recommendation_rules = array(
            // Database recommendations
            'high_query_count' => array(
                'condition' => function($metrics) {
                    return ($metrics['query_count'] ?? 0) > 50;
                },
                'recommendations' => array(
                    array(
                        'title' => __('Enable Object Caching', 'wp-performance-debugger'),
                        'description' => __('Enable WordPress object caching to reduce database queries.', 'wp-performance-debugger'),
                        'priority' => 'high',
                        'effort' => 'medium',
                        'impact' => 'high',
                        'action' => 'enable_object_cache',
                        'auto_fix' => true
                    ),
                    array(
                        'title' => __('Optimize Database Queries', 'wp-performance-debugger'),
                        'description' => __('Review and optimize slow or redundant database queries.', 'wp-performance-debugger'),
                        'priority' => 'high',
                        'effort' => 'high',
                        'impact' => 'high',
                        'action' => 'optimize_queries'
                    ),
                    array(
                        'title' => __('Use Transients for Expensive Operations', 'wp-performance-debugger'),
                        'description' => __('Cache expensive database operations using WordPress transients.', 'wp-performance-debugger'),
                        'priority' => 'medium',
                        'effort' => 'medium',
                        'impact' => 'medium',
                        'action' => 'implement_transients'
                    )
                )
            ),

            'slow_queries' => array(
                'condition' => function($metrics) {
                    return !empty($metrics['slow_queries'] ?? array());
                },
                'recommendations' => array(
                    array(
                        'title' => __('Add Database Indexes', 'wp-performance-debugger'),
                        'description' => __('Add appropriate database indexes to speed up slow queries.', 'wp-performance-debugger'),
                        'priority' => 'high',
                        'effort' => 'high',
                        'impact' => 'high',
                        'action' => 'add_database_indexes'
                    ),
                    array(
                        'title' => __('Optimize Query Structure', 'wp-performance-debugger'),
                        'description' => __('Refactor complex queries to use JOINs instead of multiple queries.', 'wp-performance-debugger'),
                        'priority' => 'high',
                        'effort' => 'high',
                        'impact' => 'high',
                        'action' => 'optimize_query_structure'
                    )
                )
            ),

            // Plugin recommendations
            'slow_plugins' => array(
                'condition' => function($metrics) {
                    $plugin_times = $metrics['plugin_times'] ?? array();
                    return !empty(array_filter($plugin_times, function($time) {
                        return $time > 100;
                    }));
                },
                'recommendations' => array(
                    array(
                        'title' => __('Review Plugin Performance', 'wp-performance-debugger'),
                        'description' => __('Audit slow-loading plugins and consider alternatives or optimization.', 'wp-performance-debugger'),
                        'priority' => 'medium',
                        'effort' => 'medium',
                        'impact' => 'medium',
                        'action' => 'audit_plugins'
                    ),
                    array(
                        'title' => __('Defer Plugin Initialization', 'wp-performance-debugger'),
                        'description' => __('Move non-critical plugin initialization to later in the page load.', 'wp-performance-debugger'),
                        'priority' => 'medium',
                        'effort' => 'high',
                        'impact' => 'medium',
                        'action' => 'defer_plugin_loading'
                    )
                )
            ),

            // Asset recommendations
            'large_assets' => array(
                'condition' => function($metrics) {
                    $asset_sizes = $metrics['asset_sizes'] ?? array();
                    return !empty(array_filter($asset_sizes, function($size) {
                        return $size > 500000; // 500KB
                    }));
                },
                'recommendations' => array(
                    array(
                        'title' => __('Optimize Images', 'wp-performance-debugger'),
                        'description' => __('Compress and optimize large images to reduce file sizes.', 'wp-performance-debugger'),
                        'priority' => 'medium',
                        'effort' => 'low',
                        'impact' => 'high',
                        'action' => 'optimize_images',
                        'auto_fix' => true
                    ),
                    array(
                        'title' => __('Implement Lazy Loading', 'wp-performance-debugger'),
                        'description' => __('Enable lazy loading for images to improve initial page load.', 'wp-performance-debugger'),
                        'priority' => 'medium',
                        'effort' => 'low',
                        'impact' => 'medium',
                        'action' => 'enable_lazy_loading',
                        'auto_fix' => true
                    )
                )
            ),

            'render_blocking_assets' => array(
                'condition' => function($metrics) {
                    return !empty($metrics['render_blocking_assets'] ?? array());
                },
                'recommendations' => array(
                    array(
                        'title' => __('Defer JavaScript Loading', 'wp-performance-debugger'),
                        'description' => __('Move JavaScript loading to after page render to improve perceived performance.', 'wp-performance-debugger'),
                        'priority' => 'high',
                        'effort' => 'medium',
                        'impact' => 'high',
                        'action' => 'defer_javascript',
                        'auto_fix' => true
                    ),
                    array(
                        'title' => __('Inline Critical CSS', 'wp-performance-debugger'),
                        'description' => __('Inline critical CSS and defer non-critical stylesheets.', 'wp-performance-debugger'),
                        'priority' => 'medium',
                        'effort' => 'high',
                        'impact' => 'medium',
                        'action' => 'inline_critical_css'
                    )
                )
            ),

            // Server recommendations
            'high_memory_usage' => array(
                'condition' => function($metrics) {
                    $memory_usage = $metrics['memory_usage'] ?? 0;
                    $memory_limit = $this->get_memory_limit();
                    return $memory_usage > ($memory_limit * 0.8);
                },
                'recommendations' => array(
                    array(
                        'title' => __('Increase PHP Memory Limit', 'wp-performance-debugger'),
                        'description' => __('Increase PHP memory limit to prevent memory exhaustion.', 'wp-performance-debugger'),
                        'priority' => 'high',
                        'effort' => 'low',
                        'impact' => 'medium',
                        'action' => 'increase_memory_limit'
                    ),
                    array(
                        'title' => __('Optimize Memory Usage', 'wp-performance-debugger'),
                        'description' => __('Review code for memory-intensive operations and optimize them.', 'wp-performance-debugger'),
                        'priority' => 'medium',
                        'effort' => 'high',
                        'impact' => 'medium',
                        'action' => 'optimize_memory_usage'
                    )
                )
            ),

            'slow_ttfb' => array(
                'condition' => function($metrics) {
                    return ($metrics['ttfb'] ?? 0) > 1000;
                },
                'recommendations' => array(
                    array(
                        'title' => __('Optimize Server Response Time', 'wp-performance-debugger'),
                        'description' => __('Check server configuration, database connections, and PHP execution.', 'wp-performance-debugger'),
                        'priority' => 'high',
                        'effort' => 'high',
                        'impact' => 'high',
                        'action' => 'optimize_server_config'
                    ),
                    array(
                        'title' => __('Implement Caching', 'wp-performance-debugger'),
                        'description' => __('Use page caching, object caching, or CDN to reduce server load.', 'wp-performance-debugger'),
                        'priority' => 'high',
                        'effort' => 'medium',
                        'impact' => 'high',
                        'action' => 'implement_caching'
                    )
                )
            ),

            // General recommendations
            'general_optimization' => array(
                'condition' => function($metrics) {
                    return ($metrics['load_time'] ?? 0) > 3000; // Over 3 seconds
                },
                'recommendations' => array(
                    array(
                        'title' => __('Enable GZIP Compression', 'wp-performance-debugger'),
                        'description' => __('Enable GZIP compression to reduce data transfer size.', 'wp-performance-debugger'),
                        'priority' => 'medium',
                        'effort' => 'low',
                        'impact' => 'medium',
                        'action' => 'enable_gzip'
                    ),
                    array(
                        'title' => __('Use a Content Delivery Network (CDN)', 'wp-performance-debugger'),
                        'description' => __('Serve static assets from a CDN to reduce latency.', 'wp-performance-debugger'),
                        'priority' => 'medium',
                        'effort' => 'medium',
                        'impact' => 'high',
                        'action' => 'implement_cdn'
                    ),
                    array(
                        'title' => __('Minify CSS and JavaScript', 'wp-performance-debugger'),
                        'description' => __('Remove unnecessary characters from CSS and JavaScript files.', 'wp-performance-debugger'),
                        'priority' => 'low',
                        'effort' => 'low',
                        'impact' => 'medium',
                        'action' => 'minify_assets',
                        'auto_fix' => true
                    )
                )
            )
        );
    }

    /**
     * Generate recommendations based on performance metrics
     *
     * @param array $metrics Performance metrics
     * @param array $issues Detected issues
     * @return array Recommendations
     */
    public function generate_recommendations($metrics, $issues = array()) {
        $this->logger->info('Generating performance recommendations');

        $recommendations = array();
        $applied_actions = $this->get_applied_actions();

        // Check each rule condition
        foreach ($this->recommendation_rules as $rule_key => $rule) {
            if (call_user_func($rule['condition'], $metrics)) {
                foreach ($rule['recommendations'] as $recommendation) {
                    // Skip if already applied
                    if (in_array($recommendation['action'], $applied_actions)) {
                        continue;
                    }

                    // Add confidence score based on metrics
                    $recommendation['confidence'] = $this->calculate_confidence_score($recommendation, $metrics, $issues);

                    // Add implementation details
                    $recommendation['implementation'] = $this->get_implementation_details($recommendation['action']);

                    $recommendations[] = $recommendation;
                }
            }
        }

        // Sort by priority and confidence
        usort($recommendations, function($a, $b) {
            $priority_order = array('high' => 3, 'medium' => 2, 'low' => 1);
            $priority_a = $priority_order[$a['priority']] ?? 1;
            $priority_b = $priority_order[$b['priority']] ?? 1;

            if ($priority_a !== $priority_b) {
                return $priority_b - $priority_a;
            }

            return $b['confidence'] <=> $a['confidence'];
        });

        // Limit to top 10 recommendations
        $recommendations = array_slice($recommendations, 0, 10);

        $this->logger->info('Recommendations generated', array(
            'total_recommendations' => count($recommendations),
            'high_priority' => count(array_filter($recommendations, function($r) { return $r['priority'] === 'high'; }))
        ));

        return $recommendations;
    }

    /**
     * Calculate confidence score for a recommendation
     *
     * @param array $recommendation Recommendation data
     * @param array $metrics Performance metrics
     * @param array $issues Detected issues
     * @return float Confidence score (0-100)
     */
    private function calculate_confidence_score($recommendation, $metrics, $issues) {
        $base_confidence = 70; // Base confidence

        // Adjust based on metrics severity
        switch ($recommendation['action']) {
            case 'enable_object_cache':
                if (($metrics['query_count'] ?? 0) > 100) {
                    $base_confidence += 20;
                }
                break;

            case 'optimize_images':
                $large_images = array_filter($metrics['asset_sizes'] ?? array(), function($size) {
                    return $size > 1000000; // 1MB
                });
                if (count($large_images) > 0) {
                    $base_confidence += 15;
                }
                break;

            case 'defer_javascript':
                if (!empty($metrics['render_blocking_assets'] ?? array())) {
                    $base_confidence += 25;
                }
                break;

            case 'add_database_indexes':
                if (!empty($metrics['slow_queries'] ?? array())) {
                    $base_confidence += 30;
                }
                break;
        }

        // Adjust based on related issues
        foreach ($issues as $issue) {
            if ($this->issue_relates_to_recommendation($issue, $recommendation)) {
                if (($issue['severity'] ?? 'low') === 'high') {
                    $base_confidence += 15;
                } elseif (($issue['severity'] ?? 'low') === 'medium') {
                    $base_confidence += 10;
                }
            }
        }

        return min($base_confidence, 100);
    }

    /**
     * Check if an issue relates to a recommendation
     *
     * @param array $issue Issue data
     * @param array $recommendation Recommendation data
     * @return bool Whether they relate
     */
    private function issue_relates_to_recommendation($issue, $recommendation) {
        $issue_type = $issue['type'] ?? '';
        $action = $recommendation['action'];

        $relationships = array(
            'enable_object_cache' => array('high_query_count', 'database_bottleneck'),
            'optimize_images' => array('large_asset'),
            'defer_javascript' => array('render_blocking_assets'),
            'add_database_indexes' => array('slow_queries', 'database_bottleneck'),
            'increase_memory_limit' => array('high_memory_usage'),
            'implement_caching' => array('slow_ttfb', 'database_bottleneck')
        );

        return in_array($issue_type, $relationships[$action] ?? array());
    }

    /**
     * Get implementation details for an action
     *
     * @param string $action Action name
     * @return array Implementation details
     */
    private function get_implementation_details($action) {
        $implementations = array(
            'enable_object_cache' => array(
                'method' => 'configuration',
                'steps' => array(
                    __('Install and configure a persistent object cache plugin (e.g., Redis, Memcached)', 'wp-performance-debugger'),
                    __('Add object cache drop-in to wp-content directory', 'wp-performance-debugger'),
                    __('Verify cache is working via admin toolbar', 'wp-performance-debugger')
                ),
                'code_example' => "wp_cache_add('key', 'value', 'group', 3600);",
                'estimated_time' => '15-30 minutes'
            ),

            'defer_javascript' => array(
                'method' => 'code_modification',
                'steps' => array(
                    __('Add defer attribute to script tags', 'wp-performance-debugger'),
                    __('Move scripts to footer where possible', 'wp-performance-debugger'),
                    __('Test for JavaScript errors after changes', 'wp-performance-debugger')
                ),
                'code_example' => '<script src="script.js" defer></script>',
                'estimated_time' => '10-20 minutes'
            ),

            'optimize_images' => array(
                'method' => 'plugin_installation',
                'steps' => array(
                    __('Install image optimization plugin (e.g., Smush, EWWW)', 'wp-performance-debugger'),
                    __('Configure optimization settings', 'wp-performance-debugger'),
                    __('Bulk optimize existing images', 'wp-performance-debugger')
                ),
                'estimated_time' => '5-15 minutes'
            ),

            'add_database_indexes' => array(
                'method' => 'database_modification',
                'steps' => array(
                    __('Analyze slow query logs', 'wp-performance-debugger'),
                    __('Identify missing indexes', 'wp-performance-debugger'),
                    __('Add indexes via phpMyAdmin or command line', 'wp-performance-debugger'),
                    __('Test query performance improvement', 'wp-performance-debugger')
                ),
                'code_example' => 'ALTER TABLE wp_posts ADD INDEX idx_post_date (post_date);',
                'estimated_time' => '30-60 minutes'
            )
        );

        return $implementations[$action] ?? array(
            'method' => 'manual',
            'steps' => array(__('Consult documentation for implementation details', 'wp-performance-debugger')),
            'estimated_time' => 'Varies'
        );
    }

    /**
     * Get applied actions
     *
     * @return array Applied action names
     */
    private function get_applied_actions() {
        return get_option('wp_perf_applied_actions', array());
    }

    /**
     * Mark action as applied
     *
     * @param string $action Action name
     */
    public function mark_action_applied($action) {
        $applied_actions = $this->get_applied_actions();
        $applied_actions[] = $action;
        $applied_actions = array_unique($applied_actions);

        update_option('wp_perf_applied_actions', $applied_actions);

        $this->logger->info('Action marked as applied', array('action' => $action));
    }

    /**
     * Get recommendations by category
     *
     * @param array $recommendations All recommendations
     * @return array Categorized recommendations
     */
    public function categorize_recommendations($recommendations) {
        $categories = array(
            'database' => array(),
            'assets' => array(),
            'server' => array(),
            'plugins' => array(),
            'general' => array()
        );

        $action_categories = array(
            'enable_object_cache' => 'database',
            'optimize_queries' => 'database',
            'add_database_indexes' => 'database',
            'optimize_images' => 'assets',
            'defer_javascript' => 'assets',
            'minify_assets' => 'assets',
            'increase_memory_limit' => 'server',
            'optimize_server_config' => 'server',
            'implement_cdn' => 'server',
            'audit_plugins' => 'plugins',
            'defer_plugin_loading' => 'plugins',
            'enable_gzip' => 'general',
            'implement_caching' => 'general'
        );

        foreach ($recommendations as $recommendation) {
            $category = $action_categories[$recommendation['action']] ?? 'general';
            $categories[$category][] = $recommendation;
        }

        return $categories;
    }

    /**
     * Export recommendations as JSON
     *
     * @param array $recommendations Recommendations to export
     * @return string JSON data
     */
    public function export_recommendations_json($recommendations) {
        return wp_json_encode(array(
            'recommendations' => $recommendations,
            'categories' => $this->categorize_recommendations($recommendations),
            'metadata' => array(
                'generated_at' => current_time('mysql'),
                'total_count' => count($recommendations),
                'high_priority_count' => count(array_filter($recommendations, function($r) { return $r['priority'] === 'high'; }))
            )
        ), JSON_PRETTY_PRINT);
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

    /**
     * Clear applied actions history
     */
    public function clear_applied_actions() {
        delete_option('wp_perf_applied_actions');
        $this->logger->info('Applied actions history cleared');
    }

    /**
     * Add custom recommendation rule
     *
     * @param string $rule_key Rule identifier
     * @param array $rule Rule configuration
     */
    public function add_custom_rule($rule_key, $rule) {
        $this->recommendation_rules[$rule_key] = $rule;
        $this->logger->info('Custom recommendation rule added', array('rule_key' => $rule_key));
    }
}