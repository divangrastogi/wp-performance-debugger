<?php
/**
 * Alert Engine class
 *
 * Threshold-based notifications for performance issues
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Alert_Engine class
 */
class Alert_Engine {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Alert thresholds
     *
     * @var array
     */
    private $thresholds = array();

    /**
     * Alert history
     *
     * @var array
     */
    private $alert_history = array();

    /**
     * Cooldown periods for alerts (in seconds)
     *
     * @var array
     */
    private $cooldown_periods = array(
        'load_time' => 3600, // 1 hour
        'memory_usage' => 3600,
        'query_count' => 1800, // 30 minutes
        'error_rate' => 300 // 5 minutes
    );

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('alert-engine');
        $this->load_thresholds();
        $this->load_alert_history();

        $this->init_hooks();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('wp_performance_debugger_scan_complete', array($this, 'check_alerts'), 10, 1);
        add_action('wp_performance_debugger_error_detected', array($this, 'handle_error_alert'), 10, 2);
        add_action('admin_notices', array($this, 'display_admin_notices'));
        add_action('wp_ajax_wp_performance_debugger_dismiss_alert', array($this, 'dismiss_alert'));
    }

    /**
     * Load alert thresholds from options
     */
    private function load_thresholds() {
        $default_thresholds = array(
            'load_time' => 3.0, // 3 seconds
            'memory_usage' => 67108864, // 64MB
            'query_count' => 100,
            'error_rate' => 5, // 5%
            'response_time' => 2.0 // 2 seconds
        );

        $this->thresholds = get_option('wp_performance_debugger_alert_thresholds', $default_thresholds);
    }

    /**
     * Load alert history
     */
    private function load_alert_history() {
        $this->alert_history = get_option('wp_performance_debugger_alert_history', array());
    }

    /**
     * Check for alerts based on scan results
     *
     * @param array $results Scan results
     */
    public function check_alerts($results) {
        $this->logger->debug('Checking alerts for scan results');

        $alerts_triggered = array();

        // Check load time
        if (($results['load_time'] ?? 0) > $this->thresholds['load_time']) {
            $alerts_triggered[] = $this->create_alert('load_time', array(
                'value' => $results['load_time'],
                'threshold' => $this->thresholds['load_time']
            ));
        }

        // Check memory usage
        if (($results['memory_usage'] ?? 0) > $this->thresholds['memory_usage']) {
            $alerts_triggered[] = $this->create_alert('memory_usage', array(
                'value' => $results['memory_usage'],
                'threshold' => $this->thresholds['memory_usage']
            ));
        }

        // Check query count
        if (($results['query_count'] ?? 0) > $this->thresholds['query_count']) {
            $alerts_triggered[] = $this->create_alert('query_count', array(
                'value' => $results['query_count'],
                'threshold' => $this->thresholds['query_count']
            ));
        }

        // Check for critical issues
        if (!empty($results['issues'])) {
            $critical_issues = array_filter($results['issues'], array($this, 'is_critical_issue'));
            if (!empty($critical_issues)) {
                $alerts_triggered[] = $this->create_alert('critical_issues', array(
                    'issues' => $critical_issues
                ));
            }
        }

        // Process triggered alerts
        foreach ($alerts_triggered as $alert) {
            $this->process_alert($alert);
        }

        if (!empty($alerts_triggered)) {
            $this->logger->info('Alerts triggered', array('count' => count($alerts_triggered)));
        }
    }

    /**
     * Handle error alerts
     *
     * @param string $error_type Error type
     * @param array $error_data Error data
     */
    public function handle_error_alert($error_type, $error_data) {
        $alert = $this->create_alert('error', array(
            'type' => $error_type,
            'data' => $error_data
        ));

        $this->process_alert($alert);
    }

    /**
     * Create alert data structure
     *
     * @param string $type Alert type
     * @param array $data Alert data
     * @return array Alert array
     */
    private function create_alert($type, $data) {
        return array(
            'id' => uniqid('alert_', true),
            'type' => $type,
            'data' => $data,
            'timestamp' => current_time('timestamp'),
            'status' => 'active'
        );
    }

    /**
     * Process an alert (send notifications, store, etc.)
     *
     * @param array $alert Alert data
     */
    private function process_alert($alert) {
        // Check cooldown period
        if ($this->is_on_cooldown($alert)) {
            $this->logger->debug('Alert on cooldown', array('type' => $alert['type']));
            return;
        }

        // Send notifications
        $this->send_notifications($alert);

        // Store alert
        $this->store_alert($alert);

        // Update cooldown
        $this->update_cooldown($alert);
    }

    /**
     * Check if alert type is on cooldown
     *
     * @param array $alert Alert data
     * @return bool True if on cooldown
     */
    private function is_on_cooldown($alert) {
        $type = $alert['type'];
        $cooldown_key = 'wp_performance_debugger_cooldown_' . $type;
        $last_alert = get_option($cooldown_key, 0);

        $cooldown_period = $this->cooldown_periods[$type] ?? 3600; // Default 1 hour

        return (current_time('timestamp') - $last_alert) < $cooldown_period;
    }

    /**
     * Update cooldown timestamp for alert type
     *
     * @param array $alert Alert data
     */
    private function update_cooldown($alert) {
        $type = $alert['type'];
        $cooldown_key = 'wp_performance_debugger_cooldown_' . $type;
        update_option($cooldown_key, current_time('timestamp'));
    }

    /**
     * Send notifications for alert
     *
     * @param array $alert Alert data
     */
    private function send_notifications($alert) {
        $notification_settings = get_option('wp_performance_debugger_notifications', array(
            'email_enabled' => false,
            'admin_notices_enabled' => true,
            'email_recipients' => array()
        ));

        // Send email notification
        if ($notification_settings['email_enabled']) {
            $this->send_email_notification($alert, $notification_settings['email_recipients']);
        }

        // Store for admin notice display
        if ($notification_settings['admin_notices_enabled']) {
            $this->store_admin_notice($alert);
        }

        // Log alert
        $this->logger->warning('Performance alert triggered', array(
            'type' => $alert['type'],
            'data' => $alert['data']
        ));
    }

    /**
     * Send email notification
     *
     * @param array $alert Alert data
     * @param array $recipients Email recipients
     */
    private function send_email_notification($alert, $recipients) {
        if (empty($recipients)) {
            $recipients = array(get_option('admin_email'));
        }

        $subject = sprintf(__('WP Performance Alert: %s', 'wp-performance-debugger'), ucfirst($alert['type']));
        $message = $this->format_alert_message($alert);

        foreach ($recipients as $recipient) {
            wp_mail($recipient, $subject, $message);
        }

        $this->logger->info('Email notification sent', array(
            'recipients' => $recipients,
            'alert_type' => $alert['type']
        ));
    }

    /**
     * Format alert message for email
     *
     * @param array $alert Alert data
     * @return string Formatted message
     */
    private function format_alert_message($alert) {
        $message = sprintf(
            __("Performance Alert\n\nType: %s\nTime: %s\n\n", 'wp-performance-debugger'),
            ucfirst($alert['type']),
            date('Y-m-d H:i:s', $alert['timestamp'])
        );

        switch ($alert['type']) {
            case 'load_time':
                $message .= sprintf(
                    __("Page load time exceeded threshold.\nValue: %.2f seconds\nThreshold: %.2f seconds\n", 'wp-performance-debugger'),
                    $alert['data']['value'],
                    $alert['data']['threshold']
                );
                break;

            case 'memory_usage':
                $message .= sprintf(
                    __("Memory usage exceeded threshold.\nValue: %s\nThreshold: %s\n", 'wp-performance-debugger'),
                    size_format($alert['data']['value']),
                    size_format($alert['data']['threshold'])
                );
                break;

            case 'query_count':
                $message .= sprintf(
                    __("Database query count exceeded threshold.\nValue: %d\nThreshold: %d\n", 'wp-performance-debugger'),
                    $alert['data']['value'],
                    $alert['data']['threshold']
                );
                break;

            case 'critical_issues':
                $message .= __("Critical performance issues detected:\n", 'wp-performance-debugger');
                foreach ($alert['data']['issues'] as $issue) {
                    $message .= "- " . $issue . "\n";
                }
                break;

            case 'error':
                $message .= sprintf(
                    __("Error detected: %s\nDetails: %s\n", 'wp-performance-debugger'),
                    $alert['data']['type'],
                    wp_json_encode($alert['data']['data'])
                );
                break;
        }

        $message .= __("\nPlease check your WordPress performance debugger for more details.\n", 'wp-performance-debugger');

        return $message;
    }

    /**
     * Store alert for admin notice display
     *
     * @param array $alert Alert data
     */
    private function store_admin_notice($alert) {
        $notices = get_option('wp_performance_debugger_admin_notices', array());
        $notices[$alert['id']] = $alert;
        update_option('wp_performance_debugger_admin_notices', $notices);
    }

    /**
     * Display admin notices
     */
    public function display_admin_notices() {
        $notices = get_option('wp_performance_debugger_admin_notices', array());

        foreach ($notices as $notice_id => $notice) {
            if ($notice['status'] !== 'active') {
                continue;
            }

            $class = 'notice notice-warning is-dismissible';
            $message = $this->format_admin_notice_message($notice);
            $dismiss_url = wp_nonce_url(
                admin_url('admin-ajax.php?action=wp_performance_debugger_dismiss_alert&alert_id=' . $notice_id),
                'dismiss_alert_' . $notice_id
            );

            printf(
                '<div class="%1$s" data-alert-id="%2$s"><p>%3$s</p><a href="%4$s" class="notice-dismiss" style="text-decoration:none;"><span class="screen-reader-text">%5$s</span></a></div>',
                esc_attr($class),
                esc_attr($notice_id),
                wp_kses_post($message),
                esc_url($dismiss_url),
                __('Dismiss this notice.', 'wp-performance-debugger')
            );
        }
    }

    /**
     * Format admin notice message
     *
     * @param array $notice Notice data
     * @return string Formatted message
     */
    private function format_admin_notice_message($notice) {
        $message = '<strong>' . __('WP Performance Alert:', 'wp-performance-debugger') . '</strong> ';

        switch ($notice['type']) {
            case 'load_time':
                $message .= sprintf(
                    __('Page load time is %.2f seconds (threshold: %.2f seconds).', 'wp-performance-debugger'),
                    $notice['data']['value'],
                    $notice['data']['threshold']
                );
                break;

            case 'memory_usage':
                $message .= sprintf(
                    __('Memory usage is %s (threshold: %s).', 'wp-performance-debugger'),
                    size_format($notice['data']['value']),
                    size_format($notice['data']['threshold'])
                );
                break;

            case 'query_count':
                $message .= sprintf(
                    __('Database query count is %d (threshold: %d).', 'wp-performance-debugger'),
                    $notice['data']['value'],
                    $notice['data']['threshold']
                );
                break;

            case 'critical_issues':
                $message .= __('Critical performance issues detected.', 'wp-performance-debugger');
                break;

            case 'error':
                $message .= sprintf(__('Error detected: %s.', 'wp-performance-debugger'), $notice['data']['type']);
                break;
        }

        $message .= ' <a href="' . admin_url('tools.php?page=wp-performance-debugger') . '">' . __('View Details', 'wp-performance-debugger') . '</a>';

        return $message;
    }

    /**
     * Dismiss alert via AJAX
     */
    public function dismiss_alert() {
        check_ajax_referer('dismiss_alert_' . $_POST['alert_id']);

        if (!current_user_can('manage_options')) {
            wp_die(__('Insufficient permissions.', 'wp-performance-debugger'));
        }

        $alert_id = sanitize_text_field($_POST['alert_id']);
        $notices = get_option('wp_performance_debugger_admin_notices', array());

        if (isset($notices[$alert_id])) {
            $notices[$alert_id]['status'] = 'dismissed';
            update_option('wp_performance_debugger_admin_notices', $notices);
        }

        wp_die();
    }

    /**
     * Store alert in history
     *
     * @param array $alert Alert data
     */
    private function store_alert($alert) {
        $this->alert_history[] = $alert;

        // Keep only last 100 alerts
        if (count($this->alert_history) > 100) {
            $this->alert_history = array_slice($this->alert_history, -100);
        }

        update_option('wp_performance_debugger_alert_history', $this->alert_history);
    }

    /**
     * Check if issue is critical
     *
     * @param string $issue Issue description
     * @return bool True if critical
     */
    private function is_critical_issue($issue) {
        $critical_keywords = array(
            'fatal',
            'error',
            'critical',
            'memory exhausted',
            'timeout',
            'database connection'
        );

        $issue_lower = strtolower($issue);
        foreach ($critical_keywords as $keyword) {
            if (strpos($issue_lower, $keyword) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get alert history
     *
     * @param int $limit Number of alerts to return
     * @return array Alert history
     */
    public function get_alert_history($limit = 50) {
        return array_slice(array_reverse($this->alert_history), 0, $limit);
    }

    /**
     * Get current thresholds
     *
     * @return array Thresholds
     */
    public function get_thresholds() {
        return $this->thresholds;
    }

    /**
     * Update thresholds
     *
     * @param array $new_thresholds New threshold values
     * @return bool Success status
     */
    public function update_thresholds($new_thresholds) {
        $this->thresholds = array_merge($this->thresholds, $new_thresholds);
        update_option('wp_performance_debugger_alert_thresholds', $this->thresholds);
        $this->logger->info('Alert thresholds updated', array('thresholds' => $new_thresholds));
        return true;
    }
}