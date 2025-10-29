<?php
/**
 * Auto Fixer class
 *
 * Provides automated fixes for common performance issues
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Auto_Fixer class
 */
class Auto_Fixer {

    /**
     * Available fixes
     *
     * @var array
     */
    private $available_fixes = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->init_available_fixes();
    }

    /**
     * Initialize available fixes
     */
    private function init_available_fixes() {
        $this->available_fixes = array(
            'enable_object_cache' => array(
                'title' => __('Enable Object Caching', 'wp-performance-debugger'),
                'description' => __('Enable WordPress object caching for improved performance.', 'wp-performance-debugger'),
                'callback' => array($this, 'enable_object_cache'),
                'requires_confirmation' => true,
            ),
            'defer_javascript' => array(
                'title' => __('Defer JavaScript Loading', 'wp-performance-debugger'),
                'description' => __('Defer non-critical JavaScript to improve page load speed.', 'wp-performance-debugger'),
                'callback' => array($this, 'defer_javascript'),
                'requires_confirmation' => true,
            ),
            'enable_lazy_loading' => array(
                'title' => __('Enable Lazy Loading for Images', 'wp-performance-debugger'),
                'description' => __('Enable native lazy loading for images.', 'wp-performance-debugger'),
                'callback' => array($this, 'enable_lazy_loading'),
                'requires_confirmation' => false,
            ),
            'clean_database' => array(
                'title' => __('Clean Database', 'wp-performance-debugger'),
                'description' => __('Remove post revisions, spam comments, and expired transients.', 'wp-performance-debugger'),
                'callback' => array($this, 'clean_database'),
                'requires_confirmation' => true,
            ),
            'disable_heartbeat' => array(
                'title' => __('Reduce Heartbeat Frequency', 'wp-performance-debugger'),
                'description' => __('Reduce WordPress heartbeat API frequency to improve performance.', 'wp-performance-debugger'),
                'callback' => array($this, 'disable_heartbeat'),
                'requires_confirmation' => true,
            ),
            'minify_assets' => array(
                'title' => __('Minify CSS/JS Files', 'wp-performance-debugger'),
                'description' => __('Create minified versions of CSS and JavaScript files.', 'wp-performance-debugger'),
                'callback' => array($this, 'minify_assets'),
                'requires_confirmation' => true,
            ),
        );
    }

    /**
     * Get available fixes
     *
     * @return array Available fixes
     */
    public function get_available_fixes() {
        return $this->available_fixes;
    }

    /**
     * Apply a specific fix
     *
     * @param string $fix_key Fix identifier
     * @return array Result of the fix
     */
    public function apply_fix($fix_key) {
        if (!isset($this->available_fixes[$fix_key])) {
            return array(
                'success' => false,
                'message' => __('Fix not found.', 'wp-performance-debugger'),
            );
        }

        $fix = $this->available_fixes[$fix_key];

        // Check if fix requires confirmation and if it's been confirmed
        if ($fix['requires_confirmation'] && !isset($_POST['confirm_fix'])) {
            return array(
                'success' => false,
                'message' => __('This fix requires confirmation.', 'wp-performance-debugger'),
                'requires_confirmation' => true,
            );
        }

        // Store before metrics for comparison
        $before_data = get_transient('wp_perf_last_scan');

        try {
            $result = call_user_func($fix['callback']);

            // Store before data for report generation
            if ($before_data) {
                set_transient('wp_perf_before_fix_' . $fix_key, $before_data, 3600);
            }

            return array_merge(array('success' => true, 'before_data' => $before_data), $result);
        } catch (Exception $e) {
            return array(
                'success' => false,
                'message' => sprintf(__('Fix failed: %s', 'wp-performance-debugger'), $e->getMessage()),
            );
        }
    }

    /**
     * Enable object caching
     *
     * @return array Result
     */
    private function enable_object_cache() {
        // Check if a persistent object cache is available
        if (wp_cache_get('test', 'wp_performance_debugger') === false) {
            // Try to enable basic object caching
            if (!defined('WP_CACHE')) {
                // This would normally require editing wp-config.php
                // For demo purposes, we'll just return a message
                return array(
                    'message' => __('Object caching setup requires manual configuration. Please install Redis or Memcached.', 'wp-performance-debugger'),
                    'action_required' => true,
                );
            }
        }

        return array(
            'message' => __('Object caching is already enabled.', 'wp-performance-debugger'),
        );
    }

    /**
     * Defer JavaScript loading
     *
     * @return array Result
     */
    private function defer_javascript() {
        // Add defer attribute to scripts
        add_filter('script_loader_tag', array($this, 'add_defer_attribute'), 10, 3);

        // Store this setting
        $settings = get_option('wp_performance_debugger_settings', array());
        $settings['defer_javascript'] = true;
        update_option('wp_performance_debugger_settings', $settings);

        return array(
            'message' => __('JavaScript deferring has been enabled.', 'wp-performance-debugger'),
        );
    }

    /**
     * Add defer attribute to script tags
     *
     * @param string $tag Script tag
     * @param string $handle Script handle
     * @param string $src Script source
     * @return string Modified script tag
     */
    public function add_defer_attribute($tag, $handle, $src) {
        // Skip certain scripts that need to load immediately
        $skip_scripts = array('jquery', 'jquery-core', 'jquery-migrate');

        if (!in_array($handle, $skip_scripts) && strpos($tag, 'defer') === false) {
            $tag = str_replace(' src=', ' defer src=', $tag);
        }

        return $tag;
    }

    /**
     * Enable lazy loading for images
     *
     * @return array Result
     */
    private function enable_lazy_loading() {
        // Enable native lazy loading if supported
        add_filter('wp_get_attachment_image_attributes', array($this, 'add_lazy_loading_attribute'), 10, 3);
        add_filter('the_content', array($this, 'add_lazy_loading_to_content_images'), 10, 1);

        // Store this setting
        $settings = get_option('wp_performance_debugger_settings', array());
        $settings['lazy_loading'] = true;
        update_option('wp_performance_debugger_settings', $settings);

        return array(
            'message' => __('Lazy loading has been enabled for images.', 'wp-performance-debugger'),
        );
    }

    /**
     * Add lazy loading attribute to attachment images
     *
     * @param array $attr Image attributes
     * @param WP_Post $attachment Attachment post
     * @param string|array $size Image size
     * @return array Modified attributes
     */
    public function add_lazy_loading_attribute($attr, $attachment, $size) {
        if (!isset($attr['loading'])) {
            $attr['loading'] = 'lazy';
        }
        return $attr;
    }

    /**
     * Add lazy loading to images in content
     *
     * @param string $content Post content
     * @return string Modified content
     */
    public function add_lazy_loading_to_content_images($content) {
        // Add loading="lazy" to img tags that don't already have it
        $content = preg_replace(
            '/<img(.*?)>/i',
            '<img$1 loading="lazy">',
            $content
        );

        return $content;
    }

    /**
     * Clean database
     *
     * @return array Result
     */
    private function clean_database() {
        global $wpdb;

        $cleaned_items = array();

        // Remove old post revisions
        $revisions_deleted = $wpdb->query("
            DELETE FROM {$wpdb->posts}
            WHERE post_type = 'revision'
            AND post_date < DATE_SUB(NOW(), INTERVAL 30 DAY)
        ");

        if ($revisions_deleted > 0) {
            $cleaned_items[] = sprintf(__('%d old post revisions deleted', 'wp-performance-debugger'), $revisions_deleted);
        }

        // Remove spam comments
        $spam_deleted = $wpdb->query("
            DELETE FROM {$wpdb->comments}
            WHERE comment_approved = 'spam'
        ");

        if ($spam_deleted > 0) {
            $cleaned_items[] = sprintf(__('%d spam comments deleted', 'wp-performance-debugger'), $spam_deleted);
        }

        // Remove expired transients
        $transients_deleted = $wpdb->query("
            DELETE FROM {$wpdb->options}
            WHERE option_name LIKE '_transient_timeout_%'
            AND option_value < UNIX_TIMESTAMP()
        ");

        if ($transients_deleted > 0) {
            $cleaned_items[] = sprintf(__('%d expired transients deleted', 'wp-performance-debugger'), $transients_deleted);
        }

        // Clean up transient values
        $wpdb->query("
            DELETE FROM {$wpdb->options}
            WHERE option_name LIKE '_transient_%'
            AND option_name NOT IN (
                SELECT REPLACE(option_name, '_timeout', '') FROM {$wpdb->options} WHERE option_name LIKE '_transient_timeout_%'
            )
        ");

        return array(
            'message' => __('Database cleanup completed.', 'wp-performance-debugger'),
            'details' => $cleaned_items,
        );
    }

    /**
     * Reduce heartbeat frequency
     *
     * @return array Result
     */
    private function disable_heartbeat() {
        // Reduce heartbeat interval
        add_filter('heartbeat_settings', array($this, 'modify_heartbeat_settings'));

        // Store this setting
        $settings = get_option('wp_performance_debugger_settings', array());
        $settings['reduced_heartbeat'] = true;
        update_option('wp_performance_debugger_settings', $settings);

        return array(
            'message' => __('Heartbeat frequency has been reduced.', 'wp-performance-debugger'),
        );
    }

    /**
     * Minify CSS and JS assets
     *
     * @return array Result
     */
    private function minify_assets() {
        require_once WP_PERFORMANCE_DEBUGGER_PLUGIN_DIR . 'includes/class-minifier.php';
        $minifier = new Minifier();

        $minified_files = array();
        $total_savings = 0;

        // Get enqueued styles and scripts
        global $wp_styles, $wp_scripts;

        // Minify styles
        if ($wp_styles && !empty($wp_styles->registered)) {
            foreach ($wp_styles->registered as $handle => $style) {
                if (!empty($style->src) && !preg_match('/\.min\./', $style->src)) {
                    $minified_url = $minifier->get_minified_url($style->src);
                    if ($minified_url !== $style->src) {
                        $minified_files[] = array(
                            'type' => 'CSS',
                            'handle' => $handle,
                            'original' => $style->src,
                            'minified' => $minified_url,
                        );
                    }
                }
            }
        }

        // Minify scripts
        if ($wp_scripts && !empty($wp_scripts->registered)) {
            foreach ($wp_scripts->registered as $handle => $script) {
                if (!empty($script->src) && !preg_match('/\.min\./', $script->src)) {
                    $minified_url = $minifier->get_minified_url($script->src);
                    if ($minified_url !== $script->src) {
                        $minified_files[] = array(
                            'type' => 'JS',
                            'handle' => $handle,
                            'original' => $script->src,
                            'minified' => $minified_url,
                        );
                    }
                }
            }
        }

        // Store minification setting
        $settings = get_option('wp_performance_debugger_settings', array());
        $settings['minified_assets'] = true;
        update_option('wp_performance_debugger_settings', $settings);

        return array(
            'message' => sprintf(__('Minification completed. %d files processed.', 'wp-performance-debugger'), count($minified_files)),
            'details' => $minified_files,
        );
    }

    /**
     * Modify heartbeat settings
     *
     * @param array $settings Heartbeat settings
     * @return array Modified settings
     */
    public function modify_heartbeat_settings($settings) {
        $settings['interval'] = 60; // Reduce to 60 seconds
        return $settings;
    }

    /**
     * Get recommended fixes based on issues
     *
     * @param array $issues Detected issues
     * @return array Recommended fixes
     */
    public function get_recommended_fixes($issues) {
        $recommended = array();

        foreach ($issues as $issue) {
            switch ($issue['category']) {
                case 'database':
                    if (strpos($issue['message'], 'revisions') !== false || strpos($issue['message'], 'spam') !== false) {
                        $recommended[] = 'clean_database';
                    }
                    break;
                case 'assets':
                    if (strpos($issue['message'], 'JavaScript') !== false) {
                        $recommended[] = 'defer_javascript';
                    }
                    if (strpos($issue['message'], 'images') !== false) {
                        $recommended[] = 'enable_lazy_loading';
                    }
                    break;
                case 'caching':
                    if (strpos($issue['message'], 'object') !== false) {
                        $recommended[] = 'enable_object_cache';
                    }
                    break;
            }
        }

        return array_unique($recommended);
    }
}