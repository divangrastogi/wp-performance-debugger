<?php
/**
 * Main WP Performance Debugger class
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WP_Performance_Debugger main class
 */
class WP_Performance_Debugger {

    /**
     * Single instance of the plugin
     *
     * @var WP_Performance_Debugger
     */
    private static $instance = null;

    /**
     * Performance Analyzer instance
     *
     * @var Performance_Analyzer
     */
    public $analyzer;

    /**
     * Performance Manager instance
     *
     * @var Performance_Manager
     */
    public $performance_manager;

    /**
     * Get single instance of the plugin
     *
     * @return WP_Performance_Debugger
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Get the plugin instance (for backward compatibility)
     *
     * @return WP_Performance_Debugger
     */
    public static function instance() {
        return self::get_instance();
    }

    /**
     * Constructor
     */
    private function __construct() {
        $this->init_hooks();
        $this->load_dependencies();
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_menu', array($this, 'add_settings_menu'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));

        // Remove all admin notices from this page - hook into the action
        add_action('admin_notices', array($this, 'remove_admin_notices'), 1);
    }

    /**
     * Load plugin dependencies
     */
    private function load_dependencies() {
        // Load checker classes first
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-database-checker.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-asset-checker.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-plugin-profiler.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-hook-profiler.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-template-profiler.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-api-monitor.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-shortcode-profiler.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-function-profiler.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-option-analyzer.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-cache-analyzer.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-issue-detector.php';

        // Load Performance Analyzer after dependencies
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-performance-analyzer.php';
        $this->analyzer = new Performance_Analyzer();

        // Load advanced diagnostic components
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-root-cause-analyzer.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-performance-logger.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-execution-trace.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-component-profiler.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-lifecycle-breakdown.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-differential-scanner.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-test-simulator.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-heatmap-generator.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-dependency-analyzer.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-recommendation-engine.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-frontend-metrics.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-conflict-detector.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-background-profiler.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-alert-engine.php';
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-budget-tracker.php';

        // Load Performance Manager to coordinate all components
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-performance-manager.php';
        $this->performance_manager = new Performance_Manager();

        // Load admin page
        if (is_admin() || wp_doing_ajax()) {
            require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'admin/class-admin-page.php';
            new Admin_Page();
        }
    }

    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_management_page(
            __('WP Performance Debugger', 'wp-performance-debugger'),
            __('Performance Debugger', 'wp-performance-debugger'),
            'manage_options',
            'wp-performance-debugger',
            array($this, 'admin_page')
        );
    }

    /**
     * Add settings menu
     */
    public function add_settings_menu() {
        add_submenu_page(
            'tools.php',
            __('WP Performance Debugger Settings', 'wp-performance-debugger'),
            __('Performance Debugger Settings', 'wp-performance-debugger'),
            'manage_options',
            'wp-performance-debugger-settings',
            array($this, 'settings_page')
        );
    }

    /**
     * Enqueue admin scripts and styles
     *
     * @param string $hook Current admin page hook
     */
    public function enqueue_admin_scripts($hook) {
        if ('tools_page_wp-performance-debugger' !== $hook && 'tools_page_wp-performance-debugger-settings' !== $hook) {
            return;
        }

        wp_enqueue_script(
            'wp-performance-debugger-admin',
            WP_PERFORMANCE_DEBUGGER_PLUGIN_URL . 'assets/js/admin.js',
            array('jquery'),
            WP_PERFORMANCE_DEBUGGER_VERSION,
            true
        );

        wp_enqueue_style(
            'wp-performance-debugger-admin',
            WP_PERFORMANCE_DEBUGGER_PLUGIN_URL . 'assets/css/admin.css',
            array(),
            WP_PERFORMANCE_DEBUGGER_VERSION
        );

        wp_localize_script('wp-performance-debugger-admin', 'wpPerformanceDebugger', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wp_performance_debugger_nonce'),
            'strings' => array(
                'scanning' => __('Scanning...', 'wp-performance-debugger'),
                'scan_complete' => __('Scan complete!', 'wp-performance-debugger'),
                'error' => __('An error occurred', 'wp-performance-debugger'),
                'applying_fix' => __('Applying fix...', 'wp-performance-debugger'),
                'fix_applied' => __('Fix applied successfully!', 'wp-performance-debugger'),
            ),
        ));
    }

    /**
     * Admin page callback
     */
    public function admin_page() {
        $admin_page = new Admin_Page();
        $admin_page->render();
    }

    /**
     * Settings page callback
     */
    public function settings_page() {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.'));
        }

        // Start output buffering to capture all content
        ob_start();

        // Handle form submission
        if (isset($_POST['wp_performance_settings_nonce']) && wp_verify_nonce($_POST['wp_performance_settings_nonce'], 'wp_performance_settings')) {
            $this->save_settings();
            echo '<div class="settings-notice settings-notice-success"><span class="notice-icon">✅</span> ' . __('Settings saved successfully!', 'wp-performance-debugger') . '</div>';
        }

        // Get current settings
        $settings = get_option('wp_performance_debugger_settings', array(
            'enable_logging' => true,
            'log_retention_days' => 30,
            'auto_fix_enabled' => false,
        ));

        // Get performance statistics
        global $wpdb;
        $logs_table = $wpdb->prefix . 'performance_logs';

        // Performance scans this month
        $current_month_start = date('Y-m-01 00:00:00');
        $scans_this_month = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $logs_table WHERE scan_date >= %s",
            $current_month_start
        ));
        $scans_this_month = $scans_this_month ?: 0;

        // Average issues per scan
        $total_issues = $wpdb->get_var("SELECT SUM(JSON_LENGTH(issues_found)) FROM $logs_table WHERE issues_found IS NOT NULL AND issues_found != ''");
        $avg_issues_per_scan = $scans_this_month > 0 ? round($total_issues / $scans_this_month, 1) : 0;

        $thresholds = get_option('wp_performance_debugger_thresholds', array(
            'critical_load_time' => 3.0,
            'warning_load_time' => 1.0,
            'critical_memory_mb' => 128,
            'warning_memory_mb' => 64,
            'critical_query_count' => 100,
            'warning_query_count' => 50,
            'critical_query_time' => 1.0,
            'warning_query_time' => 0.5,
        ));

        ?>
        <div class="wp-perf-settings-wrapper">
            <!-- Custom Notices Area -->
            <div id="wp-perf-custom-notices"></div>

            <!-- Hero Header -->
            <div class="settings-hero">
                <div class="hero-content">
                    <div class="hero-icon">🚀</div>
                    <h1><?php _e('Performance Settings', 'wp-performance-debugger'); ?></h1>
                    <p><?php _e('Fine-tune your WordPress performance monitoring and optimization thresholds', 'wp-performance-debugger'); ?></p>
                </div>
                <div class="hero-decoration">
                    <div class="floating-shapes">
                        <div class="shape shape-1"></div>
                        <div class="shape shape-2"></div>
                        <div class="shape shape-3"></div>
                    </div>
                </div>
            </div>

            <div class="settings-dashboard">
                <form method="post" action="" id="wp-perf-settings-form">
                    <?php wp_nonce_field('wp_performance_settings', 'wp_performance_settings_nonce'); ?>

                    <!-- Quick Stats Cards -->
                    <div class="stats-overview">
                        <div class="stat-card">
                            <div class="stat-icon">📊</div>
                            <div class="stat-content">
                                <h3><?php _e('Performance Scans', 'wp-performance-debugger'); ?></h3>
                                <div class="stat-number"><?php echo $scans_this_month; ?></div>
                                <p><?php _e('This month', 'wp-performance-debugger'); ?></p>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon">⚠️</div>
                            <div class="stat-content">
                                <h3><?php _e('Issues Found', 'wp-performance-debugger'); ?></h3>
                                <div class="stat-number"><?php echo $avg_issues_per_scan; ?></div>
                                <p><?php _e('Average per scan', 'wp-performance-debugger'); ?></p>
                            </div>
                        </div>
                        <div class="stat-card">
                            <div class="stat-icon">✅</div>
                            <div class="stat-content">
                                <h3><?php _e('Auto Fixes', 'wp-performance-debugger'); ?></h3>
                                <div class="stat-number"><?php echo $settings['auto_fix_enabled'] ? __('ON', 'wp-performance-debugger') : __('OFF', 'wp-performance-debugger'); ?></div>
                                <p><?php _e('Status', 'wp-performance-debugger'); ?></p>
                            </div>
                        </div>
                    </div>

                    <!-- Main Settings Grid -->
                    <div class="settings-grid">
                        <!-- General Settings Panel -->
                        <div class="settings-panel general-panel">
                            <div class="panel-header">
                                <div class="panel-icon">⚙️</div>
                                <div class="panel-title">
                                    <h2><?php _e('General Configuration', 'wp-performance-debugger'); ?></h2>
                                    <p><?php _e('Core plugin settings and behavior', 'wp-performance-debugger'); ?></p>
                                </div>
                            </div>

                            <div class="panel-content">
                                <div class="setting-item premium-toggle <?php echo $settings['enable_logging'] ? 'active' : ''; ?>">
                                    <div class="toggle-visual">
                                        <div class="toggle-bg"></div>
                                        <div class="toggle-indicator <?php echo $settings['enable_logging'] ? 'active' : ''; ?>"></div>
                                    </div>
                                    <div class="toggle-content">
                                        <label for="enable_logging"><?php _e('Performance Logging', 'wp-performance-debugger'); ?></label>
                                        <p><?php _e('Enable detailed performance data collection and historical analysis', 'wp-performance-debugger'); ?></p>
                                        <input type="checkbox" id="enable_logging" name="enable_logging" value="1" <?php checked($settings['enable_logging']); ?> style="display: none;" />
                                    </div>
                                </div>

                                <div class="setting-item premium-toggle <?php echo $settings['auto_fix_enabled'] ? 'active' : ''; ?>">
                                    <div class="toggle-visual">
                                        <div class="toggle-bg"></div>
                                        <div class="toggle-indicator <?php echo $settings['auto_fix_enabled'] ? 'active' : ''; ?>"></div>
                                    </div>
                                    <div class="toggle-content">
                                        <label for="auto_fix_enabled"><?php _e('Automatic Fixes', 'wp-performance-debugger'); ?></label>
                                        <p><?php _e('Allow the plugin to automatically apply performance optimizations', 'wp-performance-debugger'); ?></p>
                                        <input type="checkbox" id="auto_fix_enabled" name="auto_fix_enabled" value="1" <?php checked($settings['auto_fix_enabled']); ?> style="display: none;" />
                                    </div>
                                </div>

                                <div class="setting-item input-setting">
                                    <div class="input-visual">
                                        <span class="input-icon">📅</span>
                                    </div>
                                    <div class="input-content">
                                        <label for="log_retention_days"><?php _e('Log Retention', 'wp-performance-debugger'); ?></label>
                                        <p><?php _e('How long to keep performance logs and data', 'wp-performance-debugger'); ?></p>
                                        <div class="input-wrapper">
                                            <input type="number" id="log_retention_days" name="log_retention_days" value="<?php echo esc_attr($settings['log_retention_days']); ?>" min="1" max="365" />
                                            <span class="input-unit"><?php _e('days', 'wp-performance-debugger'); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Performance Thresholds Panel -->
                        <div class="settings-panel thresholds-panel">
                            <div class="panel-header">
                                <div class="panel-icon">🎯</div>
                                <div class="panel-title">
                                    <h2><?php _e('Performance Thresholds', 'wp-performance-debugger'); ?></h2>
                                    <p><?php _e('Configure when performance issues are flagged', 'wp-performance-debugger'); ?></p>
                                </div>
                            </div>

                            <div class="panel-content">
                                <div class="thresholds-container">
                                    <!-- Load Time -->
                                    <div class="threshold-group">
                                        <div class="threshold-header">
                                            <span class="metric-icon">⚡</span>
                                            <h3><?php _e('Load Time', 'wp-performance-debugger'); ?></h3>
                                            <span class="metric-unit"><?php _e('seconds', 'wp-performance-debugger'); ?></span>
                                        </div>
                                        <div class="threshold-inputs">
                                            <div class="input-pair">
                                                <div class="input-item critical">
                                                    <label><?php _e('Critical', 'wp-performance-debugger'); ?></label>
                                                    <input type="number" name="critical_load_time" value="<?php echo esc_attr($thresholds['critical_load_time']); ?>" step="0.1" min="0.1" />
                                                </div>
                                                <div class="input-item warning">
                                                    <label><?php _e('Warning', 'wp-performance-debugger'); ?></label>
                                                    <input type="number" name="warning_load_time" value="<?php echo esc_attr($thresholds['warning_load_time']); ?>" step="0.1" min="0.1" />
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Memory Usage -->
                                    <div class="threshold-group">
                                        <div class="threshold-header">
                                            <span class="metric-icon">🧠</span>
                                            <h3><?php _e('Memory Usage', 'wp-performance-debugger'); ?></h3>
                                            <span class="metric-unit"><?php _e('MB', 'wp-performance-debugger'); ?></span>
                                        </div>
                                        <div class="threshold-inputs">
                                            <div class="input-pair">
                                                <div class="input-item critical">
                                                    <label><?php _e('Critical', 'wp-performance-debugger'); ?></label>
                                                    <input type="number" name="critical_memory_mb" value="<?php echo esc_attr($thresholds['critical_memory_mb']); ?>" min="1" />
                                                </div>
                                                <div class="input-item warning">
                                                    <label><?php _e('Warning', 'wp-performance-debugger'); ?></label>
                                                    <input type="number" name="warning_memory_mb" value="<?php echo esc_attr($thresholds['warning_memory_mb']); ?>" min="1" />
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Database Queries -->
                                    <div class="threshold-group">
                                        <div class="threshold-header">
                                            <span class="metric-icon">🗄️</span>
                                            <h3><?php _e('Database Queries', 'wp-performance-debugger'); ?></h3>
                                            <span class="metric-unit"><?php _e('count', 'wp-performance-debugger'); ?></span>
                                        </div>
                                        <div class="threshold-inputs">
                                            <div class="input-pair">
                                                <div class="input-item critical">
                                                    <label><?php _e('Critical', 'wp-performance-debugger'); ?></label>
                                                    <input type="number" name="critical_query_count" value="<?php echo esc_attr($thresholds['critical_query_count']); ?>" min="1" />
                                                </div>
                                                <div class="input-item warning">
                                                    <label><?php _e('Warning', 'wp-performance-debugger'); ?></label>
                                                    <input type="number" name="warning_query_count" value="<?php echo esc_attr($thresholds['warning_query_count']); ?>" min="1" />
                                                </div>
                                            </div>
                                        </div>
                                    </div>

                                    <!-- Query Time -->
                                    <div class="threshold-group">
                                        <div class="threshold-header">
                                            <span class="metric-icon">⏱️</span>
                                            <h3><?php _e('Query Time', 'wp-performance-debugger'); ?></h3>
                                            <span class="metric-unit"><?php _e('seconds', 'wp-performance-debugger'); ?></span>
                                        </div>
                                        <div class="threshold-inputs">
                                            <div class="input-pair">
                                                <div class="input-item critical">
                                                    <label><?php _e('Critical', 'wp-performance-debugger'); ?></label>
                                                    <input type="number" name="critical_query_time" value="<?php echo esc_attr($thresholds['critical_query_time']); ?>" step="0.1" min="0.1" />
                                                </div>
                                                <div class="input-item warning">
                                                    <label><?php _e('Warning', 'wp-performance-debugger'); ?></label>
                                                    <input type="number" name="warning_query_time" value="<?php echo esc_attr($thresholds['warning_query_time']); ?>" step="0.1" min="0.1" />
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Action Bar -->
                    <div class="settings-actions">
                        <div class="action-buttons">
                            <button type="button" class="btn btn-secondary reset-btn" id="reset-settings">
                                <span class="btn-icon">🔄</span>
                                <?php _e('Reset to Defaults', 'wp-performance-debugger'); ?>
                            </button>
                            <button type="submit" class="btn btn-primary save-btn">
                                <span class="btn-icon">💾</span>
                                <?php _e('Save Settings', 'wp-performance-debugger'); ?>
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Custom Modal for Confirmations -->
            <div id="wp-perf-modal" class="modal-overlay" style="display: none;">
                <div class="modal-content">
                    <div class="modal-header">
                        <h3 id="modal-title"></h3>
                        <button class="modal-close" id="modal-close">&times;</button>
                    </div>
                    <div class="modal-body" id="modal-body"></div>
                    <div class="modal-footer" id="modal-footer"></div>
                </div>
            </div>
        </div>

        <script>
        jQuery(document).ready(function($) {
            // Enhanced toggle functionality
            $('.premium-toggle').on('click', function() {
                const $toggle = $(this);
                const $checkbox = $toggle.find('input[type="checkbox"]');
                const $indicator = $toggle.find('.toggle-indicator');

                $checkbox.prop('checked', !$checkbox.prop('checked'));

                if ($checkbox.prop('checked')) {
                    $indicator.addClass('active');
                    $toggle.addClass('active');
                } else {
                    $indicator.removeClass('active');
                    $toggle.removeClass('active');
                }
            });

            // Form submission with loading state
            $('#wp-perf-settings-form').on('submit', function(e) {
                const $submitBtn = $(this).find('.save-btn');
                const originalText = $submitBtn.html();

                $submitBtn.html('<span class="btn-icon">⏳</span> <?php _e('Saving...', 'wp-performance-debugger'); ?>').prop('disabled', true);

                // Re-enable after 3 seconds (in case of success) or handle in success callback
                setTimeout(function() {
                    $submitBtn.html(originalText).prop('disabled', false);
                }, 3000);
            });

            // Reset settings confirmation
            $('#reset-settings').on('click', function() {
                const modal = $('#wp-perf-modal');
                $('#modal-title').text('<?php _e('Reset Settings', 'wp-performance-debugger'); ?>');
                $('#modal-body').html('<p><?php _e('Are you sure you want to reset all settings to their default values? This action cannot be undone.', 'wp-performance-debugger'); ?></p>');
                $('#modal-footer').html('<button class="btn btn-secondary" id="modal-cancel"><?php _e('Cancel', 'wp-performance-debugger'); ?></button><button class="btn btn-danger" id="modal-confirm"><?php _e('Reset', 'wp-performance-debugger'); ?></button>');
                modal.fadeIn(200);

                $('#modal-cancel, #modal-close').on('click', function() {
                    modal.fadeOut(200);
                });

                $('#modal-confirm').on('click', function() {
                    // Implement reset functionality
                    modal.fadeOut(200);
                });
            });

            // Input animations
            $('input[type="number"]').on('focus', function() {
                $(this).parent().addClass('focused');
            }).on('blur', function() {
                $(this).parent().removeClass('focused');
            });
        });
        </script>
        <?php

        // Flush the output buffer
        ob_end_flush();
    }

    /**
     * Remove admin notices from settings page
     */
    public function remove_admin_notices() {
        // Only remove notices on our settings page
        $current_screen = get_current_screen();
        if ($current_screen && $current_screen->id === 'tools_page_wp-performance-debugger-settings') {
            remove_all_actions('admin_notices');
            remove_all_actions('all_admin_notices');
        }
    }

    /**
     * Save settings
     */
    private function save_settings() {
        // Save general settings
        $settings = array(
            'enable_logging' => isset($_POST['enable_logging']) ? (bool) $_POST['enable_logging'] : false,
            'log_retention_days' => isset($_POST['log_retention_days']) ? absint($_POST['log_retention_days']) : 30,
            'auto_fix_enabled' => isset($_POST['auto_fix_enabled']) ? (bool) $_POST['auto_fix_enabled'] : false,
        );
        update_option('wp_performance_debugger_settings', $settings);

        // Save threshold settings
        $thresholds = array(
            'critical_load_time' => isset($_POST['critical_load_time']) ? floatval($_POST['critical_load_time']) : 3.0,
            'warning_load_time' => isset($_POST['warning_load_time']) ? floatval($_POST['warning_load_time']) : 1.0,
            'critical_memory_mb' => isset($_POST['critical_memory_mb']) ? intval($_POST['critical_memory_mb']) : 128,
            'warning_memory_mb' => isset($_POST['warning_memory_mb']) ? intval($_POST['warning_memory_mb']) : 64,
            'critical_query_count' => isset($_POST['critical_query_count']) ? intval($_POST['critical_query_count']) : 100,
            'warning_query_count' => isset($_POST['warning_query_count']) ? intval($_POST['warning_query_count']) : 50,
            'critical_query_time' => isset($_POST['critical_query_time']) ? floatval($_POST['critical_query_time']) : 1.0,
            'warning_query_time' => isset($_POST['warning_query_time']) ? floatval($_POST['warning_query_time']) : 0.5,
        );
        update_option('wp_performance_debugger_thresholds', $thresholds);
    }

    /**
     * Plugin activation hook
     */
    public static function activate() {
        self::create_database_table();
        self::set_default_options();
    }

    /**
     * Plugin deactivation hook
     */
    public static function deactivate() {
        // Cleanup if needed
    }

    /**
     * Create database tables for performance data
     */
    private static function create_database_table() {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Performance logs table
        $logs_table = $wpdb->prefix . 'performance_logs';
        $logs_sql = "CREATE TABLE $logs_table (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            page_url varchar(255) NOT NULL,
            load_time float NOT NULL,
            query_count int NOT NULL,
            query_time float NOT NULL,
            memory_usage int NOT NULL,
            issues_found text,
            scan_date datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY (id)
        ) $charset_collate;";

        // Frontend metrics table
        $metrics_table = $wpdb->prefix . 'performance_frontend_metrics';
        $metrics_sql = "CREATE TABLE $metrics_table (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            session_id varchar(64) NOT NULL,
            page_url varchar(255) NOT NULL,
            user_agent text,
            device_type varchar(50),
            connection_type varchar(50),
            fcp float,
            lcp float,
            cls float,
            fid float,
            ttfb float,
            dom_content_loaded float,
            load_complete float,
            first_byte float,
            dom_interactive float,
            collected_at datetime DEFAULT CURRENT_TIMESTAMP NOT NULL,
            PRIMARY KEY (id),
            INDEX session_page (session_id, page_url),
            INDEX collected_at (collected_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($logs_sql);
        dbDelta($metrics_sql);
    }

    /**
     * Set default plugin options
     */
    private static function set_default_options() {
        add_option('wp_performance_debugger_version', WP_PERFORMANCE_DEBUGGER_VERSION);
        add_option('wp_performance_debugger_settings', array(
            'enable_logging' => true,
            'log_retention_days' => 30,
            'auto_fix_enabled' => false,
        ));
        add_option('wp_performance_debugger_thresholds', array(
            'critical_load_time' => 3.0,
            'warning_load_time' => 1.0,
            'critical_memory_mb' => 128,
            'warning_memory_mb' => 64,
            'critical_query_count' => 100,
            'warning_query_count' => 50,
            'critical_query_time' => 1.0,
            'warning_query_time' => 0.5,
        ));
    }
}