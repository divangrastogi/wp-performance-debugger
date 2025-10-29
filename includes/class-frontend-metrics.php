<?php
/**
 * Frontend Metrics class
 *
 * Collect frontend Core Web Vitals (FCP, LCP, CLS, FID)
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Frontend_Metrics class
 */
class Frontend_Metrics {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Collected metrics
     *
     * @var array
     */
    private $metrics_data = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('frontend-metrics');
        $this->logger->info('Frontend Metrics initialized');

        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Enqueue frontend metrics script
        add_action('wp_enqueue_scripts', array($this, 'enqueue_frontend_script'));

        // AJAX handler for receiving metrics
        add_action('wp_ajax_wp_performance_frontend_metrics', array($this, 'ajax_receive_metrics'));
        add_action('wp_ajax_nopriv_wp_performance_frontend_metrics', array($this, 'ajax_receive_metrics'));

        // Add Web Vitals script to head
        add_action('wp_head', array($this, 'add_web_vitals_script'), 1);

        // Store metrics on shutdown
        add_action('shutdown', array($this, 'store_metrics_data'), 9999);
    }

    /**
     * Enqueue frontend metrics collection script
     */
    public function enqueue_frontend_script() {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return;
        }

        wp_enqueue_script(
            'wp-performance-frontend-metrics',
            WP_PERFORMANCE_DEBUGGER_PLUGIN_URL . 'assets/js/frontend-metrics.js',
            array(),
            WP_PERFORMANCE_DEBUGGER_VERSION,
            true
        );

        wp_localize_script('wp-performance-frontend-metrics', 'wpPerformanceFrontend', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wp_performance_frontend_metrics_nonce'),
            'page_url' => $this->get_current_page_url(),
            'user_id' => get_current_user_id(),
            'session_id' => $this->get_session_id()
        ));
    }

    /**
     * Add Web Vitals library script
     */
    public function add_web_vitals_script() {
        if (!defined('WP_PERFORMANCE_DEBUGGER_PROFILING') || !WP_PERFORMANCE_DEBUGGER_PROFILING) {
            return;
        }
        ?>
        <script type="module">
        import {onCLS, onFID, onFCP, onLCP, onTTFB} from 'https://unpkg.com/web-vitals@3?module';

        // Initialize metrics collection
        onCLS(function(metric) {
            sendMetric('CLS', metric);
        });

        onFID(function(metric) {
            sendMetric('FID', metric);
        });

        onFCP(function(metric) {
            sendMetric('FCP', metric);
        });

        onLCP(function(metric) {
            sendMetric('LCP', metric);
        });

        onTTFB(function(metric) {
            sendMetric('TTFB', metric);
        });

        function sendMetric(name, metric) {
            if (typeof wpPerformanceFrontend !== 'undefined') {
                fetch(wpPerformanceFrontend.ajax_url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        action: 'wp_performance_frontend_metrics',
                        nonce: wpPerformanceFrontend.nonce,
                        metric_name: name,
                        metric_value: metric.value,
                        metric_rating: metric.rating || 'unknown',
                        page_url: wpPerformanceFrontend.page_url,
                        user_id: wpPerformanceFrontend.user_id,
                        session_id: wpPerformanceFrontend.session_id
                    })
                }).catch(function(error) {
                    console.warn('Failed to send performance metric:', error);
                });
            }
        }
        </script>
        <?php
    }

    /**
     * AJAX handler for receiving frontend metrics
     */
    public function ajax_receive_metrics() {
        // Verify nonce
        if (!wp_verify_nonce($_POST['nonce'] ?? '', 'wp_performance_frontend_metrics_nonce')) {
            wp_die(__('Security check failed', 'wp-performance-debugger'));
        }

        $metric_name = sanitize_text_field($_POST['metric_name'] ?? '');
        $metric_value = floatval($_POST['metric_value'] ?? 0);
        $metric_rating = sanitize_text_field($_POST['metric_rating'] ?? 'unknown');
        $page_url = esc_url_raw($_POST['page_url'] ?? '');
        $user_id = intval($_POST['user_id'] ?? 0);
        $session_id = sanitize_text_field($_POST['session_id'] ?? '');

        if (empty($metric_name)) {
            wp_die(__('Invalid metric data', 'wp-performance-debugger'));
        }

        // Store metric data
        $metric_data = array(
            'name' => $metric_name,
            'value' => $metric_value,
            'rating' => $metric_rating,
            'page_url' => $page_url,
            'user_id' => $user_id,
            'session_id' => $session_id,
            'timestamp' => current_time('timestamp'),
            'user_agent' => $this->get_user_agent(),
            'ip_address' => $this->get_client_ip()
        );

        $this->store_metric($metric_data);

        $this->logger->debug('Frontend metric received', array(
            'metric' => $metric_name,
            'value' => $metric_value,
            'rating' => $metric_rating
        ));

        wp_send_json_success(array('status' => 'received'));
    }

    /**
     * Store individual metric
     *
     * @param array $metric_data Metric data
     */
    private function store_metric($metric_data) {
        $session_id = $metric_data['session_id'];

        if (!isset($this->metrics_data[$session_id])) {
            $this->metrics_data[$session_id] = array(
                'session_id' => $session_id,
                'page_url' => $metric_data['page_url'],
                'user_id' => $metric_data['user_id'],
                'user_agent' => $metric_data['user_agent'],
                'ip_address' => $metric_data['ip_address'],
                'start_time' => $metric_data['timestamp'],
                'metrics' => array()
            );
        }

        $this->metrics_data[$session_id]['metrics'][$metric_data['name']] = array(
            'value' => $metric_data['value'],
            'rating' => $metric_data['rating'],
            'timestamp' => $metric_data['timestamp']
        );

        // Update end time
        $this->metrics_data[$session_id]['end_time'] = $metric_data['timestamp'];
    }

    /**
     * Store metrics data to database
     */
    public function store_metrics_data() {
        if (empty($this->metrics_data)) {
            return;
        }

        global $wpdb;
        $table_name = $wpdb->prefix . 'performance_frontend_metrics';

        foreach ($this->metrics_data as $session_data) {
            $wpdb->insert(
                $table_name,
                array(
                    'session_id' => $session_data['session_id'],
                    'page_url' => $session_data['page_url'],
                    'user_id' => $session_data['user_id'],
                    'user_agent' => $session_data['user_agent'],
                    'ip_address' => $session_data['ip_address'],
                    'metrics_data' => wp_json_encode($session_data['metrics']),
                    'start_time' => date('Y-m-d H:i:s', $session_data['start_time']),
                    'end_time' => date('Y-m-d H:i:s', $session_data['end_time']),
                    'created_at' => current_time('mysql')
                ),
                array('%s', '%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s')
            );
        }

        $this->logger->info('Frontend metrics stored', array(
            'sessions_count' => count($this->metrics_data)
        ));

        // Clear stored data
        $this->metrics_data = array();
    }

    /**
     * Get current page URL
     *
     * @return string Current page URL
     */
    private function get_current_page_url() {
        if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
            $protocol = 'https://';
        } else {
            $protocol = 'http://';
        }

        $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';

        return $protocol . $host . $uri;
    }

    /**
     * Get session ID
     *
     * @return string Session ID
     */
    private function get_session_id() {
        if (!session_id()) {
            session_start();
        }
        return session_id();
    }

    /**
     * Get user agent
     *
     * @return string User agent string
     */
    private function get_user_agent() {
        return $_SERVER['HTTP_USER_AGENT'] ?? '';
    }

    /**
     * Get client IP address
     *
     * @return string IP address
     */
    private function get_client_ip() {
        $ip_headers = array(
            'HTTP_CF_CONNECTING_IP',
            'HTTP_CLIENT_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        );

        foreach ($ip_headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ip = $_SERVER[$header];
                // Handle comma-separated IPs (like X-Forwarded-For)
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                // Validate IP
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }

        return $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
    }

    /**
     * Get metrics summary for a page
     *
     * @param string $page_url Page URL
     * @param int $limit Number of recent records
     * @return array Metrics summary
     */
    public function get_metrics_summary($page_url = '', $limit = 50) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'performance_frontend_metrics';

        $where_clause = '';
        $where_params = array();

        if (!empty($page_url)) {
            $where_clause = 'WHERE page_url = %s';
            $where_params[] = $page_url;
        }

        $query = $wpdb->prepare(
            "SELECT * FROM {$table_name} {$where_clause} ORDER BY created_at DESC LIMIT %d",
            array_merge($where_params, array($limit))
        );

        $results = $wpdb->get_results($query, ARRAY_A);

        $summary = array(
            'total_sessions' => count($results),
            'metrics_summary' => array(
                'CLS' => array('values' => array(), 'ratings' => array()),
                'FID' => array('values' => array(), 'ratings' => array()),
                'FCP' => array('values' => array(), 'ratings' => array()),
                'LCP' => array('values' => array(), 'ratings' => array()),
                'TTFB' => array('values' => array(), 'ratings' => array())
            ),
            'device_breakdown' => array(),
            'performance_scores' => array()
        );

        foreach ($results as $result) {
            $metrics = json_decode($result['metrics_data'], true);

            if (!empty($metrics)) {
                foreach ($metrics as $metric_name => $metric_data) {
                    if (isset($summary['metrics_summary'][$metric_name])) {
                        $summary['metrics_summary'][$metric_name]['values'][] = $metric_data['value'];
                        $summary['metrics_summary'][$metric_name]['ratings'][] = $metric_data['rating'];
                    }
                }
            }

            // Device detection
            $device = $this->detect_device($result['user_agent']);
            if (!isset($summary['device_breakdown'][$device])) {
                $summary['device_breakdown'][$device] = 0;
            }
            $summary['device_breakdown'][$device]++;

            // Calculate performance score
            $score = $this->calculate_performance_score($metrics);
            $summary['performance_scores'][] = $score;
        }

        // Calculate averages and statistics
        foreach ($summary['metrics_summary'] as $metric_name => &$metric_data) {
            if (!empty($metric_data['values'])) {
                $metric_data['average'] = array_sum($metric_data['values']) / count($metric_data['values']);
                $metric_data['min'] = min($metric_data['values']);
                $metric_data['max'] = max($metric_data['values']);
                $metric_data['p75'] = $this->calculate_percentile($metric_data['values'], 75);
                $metric_data['p95'] = $this->calculate_percentile($metric_data['values'], 95);

                // Rating distribution
                $rating_counts = array_count_values($metric_data['ratings']);
                $metric_data['rating_distribution'] = $rating_counts;
            }
        }

        if (!empty($summary['performance_scores'])) {
            $summary['average_performance_score'] = array_sum($summary['performance_scores']) / count($summary['performance_scores']);
        }

        return $summary;
    }

    /**
     * Detect device type from user agent
     *
     * @param string $user_agent User agent string
     * @return string Device type
     */
    private function detect_device($user_agent) {
        $user_agent = strtolower($user_agent);

        if (strpos($user_agent, 'mobile') !== false || strpos($user_agent, 'android') !== false) {
            return 'mobile';
        } elseif (strpos($user_agent, 'tablet') !== false || strpos($user_agent, 'ipad') !== false) {
            return 'tablet';
        } else {
            return 'desktop';
        }
    }

    /**
     * Calculate performance score from metrics
     *
     * @param array $metrics Metrics data
     * @return int Performance score (0-100)
     */
    private function calculate_performance_score($metrics) {
        $score = 100;

        // LCP (Largest Contentful Paint) - should be < 2.5s
        if (isset($metrics['LCP'])) {
            $lcp = $metrics['LCP']['value'];
            if ($lcp > 4000) {
                $score -= 30;
            } elseif ($lcp > 2500) {
                $score -= 15;
            }
        }

        // FID (First Input Delay) - should be < 100ms
        if (isset($metrics['FID'])) {
            $fid = $metrics['FID']['value'];
            if ($fid > 300) {
                $score -= 30;
            } elseif ($fid > 100) {
                $score -= 15;
            }
        }

        // CLS (Cumulative Layout Shift) - should be < 0.1
        if (isset($metrics['CLS'])) {
            $cls = $metrics['CLS']['value'];
            if ($cls > 0.25) {
                $score -= 30;
            } elseif ($cls > 0.1) {
                $score -= 15;
            }
        }

        // FCP (First Contentful Paint) - should be < 1.8s
        if (isset($metrics['FCP'])) {
            $fcp = $metrics['FCP']['value'];
            if ($fcp > 3000) {
                $score -= 20;
            } elseif ($fcp > 1800) {
                $score -= 10;
            }
        }

        return max(0, min(100, $score));
    }

    /**
     * Calculate percentile from array of values
     *
     * @param array $values Values array
     * @param float $percentile Percentile to calculate
     * @return float Percentile value
     */
    private function calculate_percentile($values, $percentile) {
        sort($values);
        $index = ($percentile / 100) * (count($values) - 1);
        $lower = floor($index);
        $upper = ceil($index);
        $weight = $index - $lower;

        if ($upper >= count($values)) {
            return $values[$lower];
        }

        return $values[$lower] * (1 - $weight) + $values[$upper] * $weight;
    }

    /**
     * Get Core Web Vitals assessment
     *
     * @param array $metrics_summary Metrics summary
     * @return array Assessment data
     */
    public function get_core_web_vitals_assessment($metrics_summary) {
        $assessment = array(
            'overall_score' => 'good',
            'issues' => array(),
            'recommendations' => array()
        );

        // Assess each metric
        $metrics_assessment = array(
            'LCP' => array(
                'good' => 2500,
                'needs_improvement' => 4000,
                'name' => __('Largest Contentful Paint', 'wp-performance-debugger')
            ),
            'FID' => array(
                'good' => 100,
                'needs_improvement' => 300,
                'name' => __('First Input Delay', 'wp-performance-debugger')
            ),
            'CLS' => array(
                'good' => 0.1,
                'needs_improvement' => 0.25,
                'name' => __('Cumulative Layout Shift', 'wp-performance-debugger')
            ),
            'FCP' => array(
                'good' => 1800,
                'needs_improvement' => 3000,
                'name' => __('First Contentful Paint', 'wp-performance-debugger')
            )
        );

        foreach ($metrics_assessment as $metric_key => $config) {
            if (isset($metrics_summary['metrics_summary'][$metric_key]['p75'])) {
                $p75_value = $metrics_summary['metrics_summary'][$metric_key]['p75'];

                if ($p75_value > $config['needs_improvement']) {
                    $assessment['issues'][] = array(
                        'metric' => $metric_key,
                        'name' => $config['name'],
                        'severity' => 'poor',
                        'value' => $p75_value,
                        'threshold' => $config['needs_improvement']
                    );
                    $assessment['overall_score'] = 'poor';
                } elseif ($p75_value > $config['good']) {
                    $assessment['issues'][] = array(
                        'metric' => $metric_key,
                        'name' => $config['name'],
                        'severity' => 'needs_improvement',
                        'value' => $p75_value,
                        'threshold' => $config['good']
                    );
                    if ($assessment['overall_score'] === 'good') {
                        $assessment['overall_score'] = 'needs_improvement';
                    }
                }
            }
        }

        // Generate recommendations based on issues
        $assessment['recommendations'] = $this->generate_cwv_recommendations($assessment['issues']);

        return $assessment;
    }

    /**
     * Generate Core Web Vitals recommendations
     *
     * @param array $issues Identified issues
     * @return array Recommendations
     */
    private function generate_cwv_recommendations($issues) {
        $recommendations = array();

        foreach ($issues as $issue) {
            switch ($issue['metric']) {
                case 'LCP':
                    $recommendations[] = __('Optimize server response time and remove render-blocking resources', 'wp-performance-debugger');
                    $recommendations[] = __('Optimize and compress images, especially above-the-fold content', 'wp-performance-debugger');
                    break;

                case 'FID':
                    $recommendations[] = __('Reduce JavaScript execution time and remove unused JavaScript', 'wp-performance-debugger');
                    $recommendations[] = __('Use web workers to move non-UI operations off the main thread', 'wp-performance-debugger');
                    break;

                case 'CLS':
                    $recommendations[] = __('Include size attributes on images and video elements', 'wp-performance-debugger');
                    $recommendations[] = __('Reserve space for ad slots and dynamically injected content', 'wp-performance-debugger');
                    break;

                case 'FCP':
                    $recommendations[] = __('Remove render-blocking resources and minimize critical resource size', 'wp-performance-debugger');
                    $recommendations[] = __('Optimize server response time for initial document', 'wp-performance-debugger');
                    break;
            }
        }

        return array_unique($recommendations);
    }

    /**
     * Clear metrics data
     *
     * @param int $days_retention Days to keep data
     */
    public function clear_old_metrics($days_retention = 30) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'performance_frontend_metrics';

        $cutoff_date = date('Y-m-d H:i:s', strtotime("-{$days_retention} days"));

        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM {$table_name} WHERE created_at < %s",
            $cutoff_date
        ));

        $this->logger->info('Old frontend metrics cleared', array(
            'deleted_records' => $deleted,
            'retention_days' => $days_retention
        ));
    }
}