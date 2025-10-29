<?php
/**
 * Cache Analyzer class
 *
 * Analyzes caching configuration and performance
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Cache_Analyzer class
 */
class Cache_Analyzer {

    /**
     * Cache test results
     *
     * @var array
     */
    private $cache_tests = array();

    /**
     * Constructor
     */
    public function __construct() {
        // Defer cache tests until needed to avoid issues during plugin loading
    }

    /**
     * Run cache performance tests
     */
    private function run_cache_tests() {
        // Test object cache
        $this->cache_tests['object_cache'] = $this->test_object_cache();

        // Test page cache (if available)
        $this->cache_tests['page_cache'] = $this->test_page_cache();

        // Test browser cache headers
        $this->cache_tests['browser_cache'] = $this->test_browser_cache();

        // Test CDN (if configured)
        $this->cache_tests['cdn'] = $this->test_cdn();
    }

    /**
     * Test object cache performance
     */
    private function test_object_cache() {
        $results = array(
            'available' => false,
            'type' => 'none',
            'performance' => 'unknown',
            'recommendations' => array(),
        );

        // Check if object cache is available
        if (wp_cache_get('test_key', 'wp_performance_debugger_test') === false) {
            // Try to set and get a test value
            $test_value = 'test_' . time();
            wp_cache_set('test_key', $test_value, 'wp_performance_debugger_test', 60);

            $retrieved_value = wp_cache_get('test_key', 'wp_performance_debugger_test');

            if ($retrieved_value === $test_value) {
                $results['available'] = true;

                // Determine cache type
                if (defined('WP_REDIS_HOST') || class_exists('Redis')) {
                    $results['type'] = 'redis';
                } elseif (class_exists('Memcached')) {
                    $results['type'] = 'memcached';
                } elseif (function_exists('apc_store')) {
                    $results['type'] = 'apc';
                } else {
                    $results['type'] = 'unknown';
                }

                // Test performance with multiple operations
                $start_time = microtime(true);
                for ($i = 0; $i < 100; $i++) {
                    wp_cache_set('perf_test_' . $i, 'value_' . $i, 'wp_performance_debugger_test', 60);
                    wp_cache_get('perf_test_' . $i, 'wp_performance_debugger_test');
                }
                $end_time = microtime(true);

                $avg_time = ($end_time - $start_time) / 200; // 100 sets + 100 gets

                if ($avg_time < 0.001) {
                    $results['performance'] = 'excellent';
                } elseif ($avg_time < 0.005) {
                    $results['performance'] = 'good';
                } else {
                    $results['performance'] = 'slow';
                    $results['recommendations'][] = 'Consider using Redis or Memcached for better performance';
                }

                // Clean up test data
                for ($i = 0; $i < 100; $i++) {
                    wp_cache_delete('perf_test_' . $i, 'wp_performance_debugger_test');
                }
                wp_cache_delete('test_key', 'wp_performance_debugger_test');

            } else {
                $results['recommendations'][] = 'Object cache is not working properly';
            }
        } else {
            $results['recommendations'][] = 'Object cache is not available - consider installing Redis or Memcached';
        }

        return $results;
    }

    /**
     * Test page cache
     */
    private function test_page_cache() {
        $results = array(
            'enabled' => false,
            'type' => 'none',
            'headers' => array(),
        );

        // Check for common page caching plugins
        $caching_plugins = array(
            'wp-super-cache/wp-cache.php' => 'WP Super Cache',
            'w3-total-cache/w3-total-cache.php' => 'W3 Total Cache',
            'wp-fastest-cache/wpFastestCache.php' => 'WP Fastest Cache',
            'wp-rocket/wp-rocket.php' => 'WP Rocket',
            'sg-cachepress/sg-cachepress.php' => 'SiteGround Optimizer',
        );

        $active_plugins = get_option('active_plugins', array());

        foreach ($caching_plugins as $plugin_file => $plugin_name) {
            if (in_array($plugin_file, $active_plugins)) {
                $results['enabled'] = true;
                $results['type'] = $plugin_name;
                break;
            }
        }

        // Check cache headers
        if (function_exists('apache_request_headers')) {
            $headers = apache_request_headers();
        } else {
            $headers = array();
        }

        $response_headers = array();
        if (isset($_SERVER['HTTP_X_CACHE'])) {
            $response_headers['X-Cache'] = $_SERVER['HTTP_X_CACHE'];
        }
        if (isset($_SERVER['HTTP_CF_CACHE_STATUS'])) {
            $response_headers['CF-Cache-Status'] = $_SERVER['HTTP_CF_CACHE_STATUS'];
        }

        $results['headers'] = $response_headers;

        return $results;
    }

    /**
     * Test browser cache headers
     */
    private function test_browser_cache() {
        $results = array(
            'cache_control' => false,
            'expires' => false,
            'etag' => false,
            'last_modified' => false,
            'issues' => array(),
        );

        // Check if headers are set (this is a basic check)
        if (isset($_SERVER['HTTP_CACHE_CONTROL'])) {
            $results['cache_control'] = true;
        }

        if (isset($_SERVER['HTTP_EXPIRES'])) {
            $results['expires'] = true;
        }

        if (isset($_SERVER['HTTP_ETAG'])) {
            $results['etag'] = true;
        }

        if (isset($_SERVER['HTTP_LAST_MODIFIED'])) {
            $results['last_modified'] = true;
        }

        // Check for issues
        if (!$results['cache_control'] && !$results['expires']) {
            $results['issues'][] = 'No cache control headers found - browser caching not configured';
        }

        return $results;
    }

    /**
     * Test CDN configuration
     */
    private function test_cdn() {
        $results = array(
            'detected' => false,
            'type' => 'none',
            'performance' => 'unknown',
        );

        // Check for CDN headers
        $cdn_headers = array(
            'cloudflare' => 'CF-RAY',
            'cloudfront' => 'X-Amz-Cf-Id',
            'akamai' => 'X-Akamai-Request-ID',
            'fastly' => 'X-Fastly-Request-ID',
            'maxcdn' => 'X-MaxCDN-Request-ID',
        );

        foreach ($cdn_headers as $cdn => $header) {
            if (isset($_SERVER['HTTP_' . str_replace('-', '_', $header)])) {
                $results['detected'] = true;
                $results['type'] = ucfirst($cdn);
                break;
            }
        }

        // Check if assets are served from CDN
        global $wp_scripts, $wp_styles;

        $cdn_domains = array();
        if ($wp_scripts) {
            foreach ($wp_scripts->queue as $handle) {
                if (isset($wp_scripts->registered[$handle]->src)) {
                    $src = $wp_scripts->registered[$handle]->src;
                    if (preg_match('#^https?://([^/]+)#', $src, $matches)) {
                        $domain = $matches[1];
                        if (!in_array($domain, array(parse_url(home_url(), PHP_URL_HOST)))) {
                            $cdn_domains[] = $domain;
                        }
                    }
                }
            }
        }

        if (!empty($cdn_domains)) {
            $results['detected'] = true;
            $results['type'] = 'Custom CDN (' . implode(', ', array_unique($cdn_domains)) . ')';
        }

        return $results;
    }

    /**
     * Check cache performance issues
     */
    public function check_performance() {
        // Run cache tests if not already done
        if (empty($this->cache_tests)) {
            $this->run_cache_tests();
        }

        $issues = array();

        // Object cache issues
        if (!$this->cache_tests['object_cache']['available']) {
            $issues[] = array(
                'type' => 'critical',
                'category' => 'cache',
                'message' => __('Object caching is not available', 'wp-performance-debugger'),
                'recommendation' => __('Install Redis, Memcached, or another persistent object cache for better performance.', 'wp-performance-debugger'),
                'details' => array(
                    'current_status' => 'disabled',
                    'recommended_solution' => 'Redis or Memcached',
                    'performance_impact' => 'High - Database queries not cached',
                    'fix_actions' => array(
                        'Install Redis: apt-get install redis-server',
                        'Install WP Redis plugin',
                        'Configure wp-config.php with Redis settings'
                    )
                ),
            );
        } elseif ($this->cache_tests['object_cache']['performance'] === 'slow') {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'cache',
                'message' => __('Object cache performance is slow', 'wp-performance-debugger'),
                'recommendation' => __('Optimize object cache configuration or switch to faster cache backend.', 'wp-performance-debugger'),
                'details' => $this->cache_tests['object_cache']['recommendations'],
            );
        }

        // Page cache issues
        if (!$this->cache_tests['page_cache']['enabled']) {
            $issues[] = array(
                'type' => 'critical',
                'category' => 'cache',
                'message' => __('Page caching is not enabled', 'wp-performance-debugger'),
                'recommendation' => __('Install and configure a page caching plugin.', 'wp-performance-debugger'),
                'details' => array(
                    'recommended_plugins' => array('WP Rocket', 'WP Super Cache', 'W3 Total Cache', 'WP Fastest Cache'),
                    'performance_impact' => 'High - Every page load requires PHP execution',
                    'fix_actions' => array(
                        'Install WP Super Cache or similar plugin',
                        'Enable page caching in plugin settings',
                        'Configure cache exclusions for dynamic content'
                    )
                ),
            );
        }

        // Browser cache issues
        if (!empty($this->cache_tests['browser_cache']['issues'])) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'cache',
                'message' => __('Browser caching is not properly configured', 'wp-performance-debugger'),
                'recommendation' => __('Configure proper cache headers for static assets.', 'wp-performance-debugger'),
                'details' => array(
                    'issues' => $this->cache_tests['browser_cache']['issues'],
                    'fix_actions' => array(
                        'Add to .htaccess:',
                        '<IfModule mod_expires.c>',
                        'ExpiresActive On',
                        'ExpiresByType text/css "access plus 1 month"',
                        'ExpiresByType application/javascript "access plus 1 month"',
                        '</IfModule>'
                    )
                ),
            );
        }

        return $issues;
    }

    /**
     * Get cache performance data
     */
    public function get_cache_performance_data() {
        // Run cache tests if not already run
        if (empty($this->cache_tests)) {
            $this->run_cache_tests();
        }

        return array(
            'cache_tests' => $this->cache_tests,
        );
    }
}