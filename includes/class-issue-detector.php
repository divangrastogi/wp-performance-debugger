<?php
/**
 * Issue Detector class
 *
 * Detects known performance issues and provides specific fixes
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Issue_Detector class
 */
class Issue_Detector {

    /**
     * Known performance issues database
     *
     * @var array
     */
    private $known_issues = array(
        'plugins' => array(
            'wordpress-seo/wp-seo.php' => array(
                'name' => 'Yoast SEO',
                'issues' => array(
                    'Large autoloaded options' => array(
                        'description' => 'Yoast SEO stores large amounts of data in autoloaded options',
                        'fix' => 'Go to SEO → Tools → Import/Export and clean up unused data',
                        'code' => '// Disable Yoast autoload for non-essential data
add_filter("wpseo_option_autoload", "__return_false");'
                    ),
                    'Slow admin pages' => array(
                        'description' => 'Yoast analysis slows down post editing',
                        'fix' => 'Disable real-time SEO analysis in Yoast settings',
                        'code' => '// Disable real-time SEO analysis
add_filter("wpseo_realtime", "__return_false");'
                    )
                )
            ),
            'woocommerce/woocommerce.php' => array(
                'name' => 'WooCommerce',
                'issues' => array(
                    'Session bloat' => array(
                        'description' => 'WooCommerce sessions stored in database cause bloat',
                        'fix' => 'Use Redis for sessions or clean expired sessions',
                        'code' => '// Clean WooCommerce sessions daily
add_action("wp_scheduled_delete", function() {
    global $wpdb;
    $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE \'_wc_session_%\' AND option_value < UNIX_TIMESTAMP() - 86400");
});'
                    ),
                    'Cart fragments AJAX' => array(
                        'description' => 'Cart fragments cause unnecessary AJAX calls',
                        'fix' => 'Disable cart fragments for non-cart pages',
                        'code' => '// Disable cart fragments on non-cart pages
add_action("wp_enqueue_scripts", function() {
    if (!is_cart() && !is_checkout()) {
        wp_dequeue_script("wc-cart-fragments");
    }
});'
                    )
                )
            ),
            'contact-form-7/wp-contact-form-7.php' => array(
                'name' => 'Contact Form 7',
                'issues' => array(
                    'Global CSS/JS loading' => array(
                        'description' => 'CF7 loads assets on all pages even when no form exists',
                        'fix' => 'Load CF7 assets only on pages with forms',
                        'code' => '// Load CF7 assets only on pages with forms
add_filter("wpcf7_load_js", function($load) {
    return has_shortcode(get_post()->post_content, "contact-form-7");
});
add_filter("wpcf7_load_css", function($load) {
    return has_shortcode(get_post()->post_content, "contact-form-7");
});'
                    )
                )
            ),
            'revslider/revslider.php' => array(
                'name' => 'Revolution Slider',
                'issues' => array(
                    'Large database tables' => array(
                        'description' => 'Slider Revolution creates large database tables',
                        'fix' => 'Clean up old slider revisions',
                        'code' => '// Clean Revolution Slider database (run once)
global $wpdb;
$wpdb->query("DELETE FROM {$wpdb->posts} WHERE post_type LIKE \'%revslider%\' AND post_modified < DATE_SUB(NOW(), INTERVAL 1 YEAR)");'
                    )
                )
            )
        ),
        'hooks' => array(
            'wp_head' => array(
                'issues' => array(
                    'Too many enqueued scripts' => array(
                        'description' => 'Multiple plugins adding scripts to wp_head',
                        'fix' => 'Defer non-critical scripts or move to footer',
                        'code' => '// Move scripts to footer
add_action("wp_enqueue_scripts", function() {
    wp_scripts()->add_data("script-handle", "group", 1);
});'
                    )
                )
            ),
            'admin_init' => array(
                'issues' => array(
                    'Heavy admin initialization' => array(
                        'description' => 'Too many plugins hooking into admin_init',
                        'fix' => 'Defer heavy operations or optimize plugin code',
                        'code' => '// Defer heavy admin operations
add_action("admin_init", function() {
    if (!wp_doing_ajax() && !wp_doing_cron()) {
        // Heavy operations here
    }
}, 999);'
                    )
                )
            )
        ),
        'options' => array(
            'cron' => array(
                'issues' => array(
                    'Large cron schedule' => array(
                        'description' => 'Too many scheduled events bloating options table',
                        'fix' => 'Clean up unnecessary cron jobs',
                        'code' => '// View and clean cron jobs
add_action("init", function() {
    $cron = get_option("cron");
    foreach ($cron as $timestamp => $hooks) {
        if ($timestamp < time()) {
            wp_clear_scheduled_hook(array_keys($hooks)[0]);
        }
    }
});'
                    )
                )
            )
        )
    );

    /**
     * Check for known issues
     */
    public function check_known_issues() {
        $issues = array();

        // Check active plugins for known issues
        $active_plugins = get_option('active_plugins', array());

        foreach ($active_plugins as $plugin_file) {
            if (isset($this->known_issues['plugins'][$plugin_file])) {
                $plugin_data = $this->known_issues['plugins'][$plugin_file];

                foreach ($plugin_data['issues'] as $issue_name => $issue_data) {
                    $issues[] = array(
                        'type' => 'warning',
                        'category' => 'known_issues',
                        'message' => sprintf(
                            __('Known issue in %s: %s', 'wp-performance-debugger'),
                            $plugin_data['name'],
                            $issue_name
                        ),
                        'recommendation' => $issue_data['fix'],
                        'details' => array(
                            'plugin' => $plugin_data['name'],
                            'issue' => $issue_name,
                            'description' => $issue_data['description'],
                            'fix_code' => $issue_data['code'],
                            'severity' => 'known_issue'
                        ),
                    );
                }
            }
        }

        // Check for common hook issues
        $issues = array_merge($issues, $this->check_hook_issues());

        // Check for option issues
        $issues = array_merge($issues, $this->check_option_issues());

        return $issues;
    }

    /**
     * Check for common hook performance issues
     */
    private function check_hook_issues() {
        $issues = array();

        // Check wp_head for too many scripts
        global $wp_scripts;
        if ($wp_scripts && count($wp_scripts->queue) > 20) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'hooks',
                'message' => sprintf(
                    __('Too many scripts enqueued in wp_head: %d scripts', 'wp-performance-debugger'),
                    count($wp_scripts->queue)
                ),
                'recommendation' => __('Consider deferring non-critical scripts or moving them to footer.', 'wp-performance-debugger'),
                'details' => array(
                    'hook' => 'wp_head',
                    'script_count' => count($wp_scripts->queue),
                    'fix_code' => '// Defer scripts
add_filter("script_loader_tag", function($tag, $handle) {
    if ($handle !== "critical-script") {
        return str_replace("<script ", "<script defer ", $tag);
    }
    return $tag;
}, 10, 2);'
                ),
            );
        }

        return $issues;
    }

    /**
     * Check for option-related issues
     */
    private function check_option_issues() {
        $issues = array();

        // Check cron size
        $cron = get_option('cron', array());
        if (count($cron) > 100) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'options',
                'message' => sprintf(
                    __('Large cron schedule: %d scheduled events', 'wp-performance-debugger'),
                    count($cron)
                ),
                'recommendation' => __('Clean up unnecessary scheduled events.', 'wp-performance-debugger'),
                'details' => array(
                    'option' => 'cron',
                    'event_count' => count($cron),
                    'fix_code' => '// Clean old cron events
add_action("init", function() {
    $cron = get_option("cron");
    $cleaned = 0;
    foreach ($cron as $timestamp => $hooks) {
        if ($timestamp < time() - 86400) { // Older than 1 day
            foreach ($hooks as $hook => $args) {
                wp_clear_scheduled_hook($hook, $args["args"]);
                $cleaned++;
            }
        }
    }
    if ($cleaned > 0) {
        update_option("cron", get_option("cron")); // Force refresh
    }
});'
                ),
            );
        }

        return $issues;
    }

    /**
     * Get fix code for specific issue
     */
    public function get_fix_code($plugin_file, $issue_name = null) {
        if (isset($this->known_issues['plugins'][$plugin_file])) {
            $plugin_issues = $this->known_issues['plugins'][$plugin_file]['issues'];

            if ($issue_name && isset($plugin_issues[$issue_name])) {
                return $plugin_issues[$issue_name]['code'];
            }

            // Return all fixes for the plugin
            $fixes = array();
            foreach ($plugin_issues as $issue => $data) {
                $fixes[] = "// Fix for: {$issue}\n{$data['code']}";
            }
            return implode("\n\n", $fixes);
        }

        return '';
    }

    /**
     * Get all known issues data
     */
    public function get_known_issues_data() {
        return array(
            'known_issues' => $this->known_issues,
            'detected_issues' => $this->check_known_issues(),
        );
    }
}