<?php
/**
 * Asset Checker class
 *
 * Analyzes CSS, JS, and image assets for performance issues
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Asset_Checker class
 */
class Asset_Checker {

    /**
     * Check asset performance issues
     *
     * @return array Detected issues
     */
    public function check_performance() {
        $issues = array();

        // Check for large images
        $large_images = $this->find_large_images();
        if (!empty($large_images)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'assets',
                'message' => sprintf(
                    __('Found %d large images (>500KB)', 'wp-performance-debugger'),
                    count($large_images)
                ),
                'recommendation' => __('Compress images or use WebP format to reduce file sizes.', 'wp-performance-debugger'),
                'details' => $large_images,
            );
        }

        // Check for unminified files
        $unminified_files = $this->find_unminified_files();
        if (!empty($unminified_files)) {
            $issues[] = array(
                'type' => 'info',
                'category' => 'assets',
                'message' => sprintf(
                    __('Found %d potentially unminified CSS/JS files', 'wp-performance-debugger'),
                    count($unminified_files)
                ),
                'recommendation' => __('Minify CSS and JS files to reduce load times.', 'wp-performance-debugger'),
                'details' => $unminified_files,
            );
        }

        // Check for render-blocking resources
        $render_blocking = $this->find_render_blocking_resources();
        if (!empty($render_blocking)) {
            $issues[] = array(
                'type' => 'critical',
                'category' => 'assets',
                'message' => sprintf(
                    __('Found %d render-blocking CSS/JS resources', 'wp-performance-debugger'),
                    count($render_blocking)
                ),
                'recommendation' => __('Defer non-critical CSS/JS or move them to footer to improve render times.', 'wp-performance-debugger'),
                'details' => $render_blocking,
            );
        }

        // Check for unused CSS/JS
        $unused_assets = $this->find_unused_assets();
        if (!empty($unused_assets)) {
            $issues[] = array(
                'type' => 'info',
                'category' => 'assets',
                'message' => sprintf(
                    __('Found %d potentially unused CSS/JS files', 'wp-performance-debugger'),
                    count($unused_assets)
                ),
                'recommendation' => __('Remove unused CSS/JS files to reduce page weight.', 'wp-performance-debugger'),
                'details' => $unused_assets,
            );
        }

        // Check for render-blocking resources
        $render_blocking = $this->check_render_blocking_resources();
        if (!empty($render_blocking)) {
            $issues[] = array(
                'type' => 'warning',
                'category' => 'assets',
                'message' => __('Render-blocking CSS/JS resources detected', 'wp-performance-debugger'),
                'recommendation' => __('Defer JavaScript loading and inline critical CSS.', 'wp-performance-debugger'),
                'details' => $render_blocking,
            );
        }

        // Check for unused CSS/JS
        $unused_assets = $this->check_unused_assets();
        if (!empty($unused_assets)) {
            $issues[] = array(
                'type' => 'info',
                'category' => 'assets',
                'message' => sprintf(
                    __('Found %d potentially unused CSS/JS files', 'wp-performance-debugger'),
                    count($unused_assets)
                ),
                'recommendation' => __('Remove unused CSS and JavaScript files.', 'wp-performance-debugger'),
                'details' => $unused_assets,
            );
        }

        return $issues;
    }

    /**
     * Find large images in uploads directory
     *
     * @return array Large image files
     */
    private function find_large_images() {
        $large_images = array();
        $upload_dir = wp_upload_dir();
        $upload_path = $upload_dir['basedir'];

        if (!is_dir($upload_path)) {
            return $large_images;
        }

        // Get all image files recursively
        $image_files = $this->get_image_files_recursive($upload_path);

        foreach ($image_files as $file) {
            $file_size = filesize($file);
            $file_size_kb = $file_size / 1024;

            if ($file_size_kb > 500) { // 500KB threshold
                $relative_path = str_replace($upload_path, '', $file);
                $large_images[] = array(
                    'file' => $relative_path,
                    'size' => round($file_size_kb, 1) . ' KB',
                    'url' => str_replace($upload_path, $upload_dir['baseurl'], $file),
                );
            }
        }

        return array_slice($large_images, 0, 20); // Limit results
    }

    /**
     * Recursively get image files
     *
     * @param string $directory Directory path
     * @return array Image file paths
     */
    private function get_image_files_recursive($directory) {
        $images = array();
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));

        foreach ($iterator as $file) {
            if ($file->isFile() && in_array(strtolower($file->getExtension()), array('jpg', 'jpeg', 'png', 'gif', 'webp'))) {
                $images[] = $file->getPathname();
            }
        }

        return $images;
    }

    /**
     * Find unminified files
     *
     * @return array Unminified files
     */
    private function find_unminified_files() {
        $unminified = array();

        // Get all enqueued scripts and styles
        global $wp_scripts, $wp_styles;

        // Check scripts
        if ($wp_scripts) {
            foreach ($wp_scripts->queue as $handle) {
                if (isset($wp_scripts->registered[$handle])) {
                    $script = $wp_scripts->registered[$handle];
                    if (isset($script->src) && !empty($script->src)) {
                        $filename = basename($script->src);
                        // Check if file looks minified
                        if (!preg_match('/\.min\./', $filename) && strlen($filename) > 10) {
                            $unminified[] = array(
                                'type' => 'js',
                                'handle' => $handle,
                                'src' => $script->src,
                                'size' => $this->get_file_size($script->src),
                            );
                        }
                    }
                }
            }
        }

        // Check styles
        if ($wp_styles) {
            foreach ($wp_styles->queue as $handle) {
                if (isset($wp_styles->registered[$handle])) {
                    $style = $wp_styles->registered[$handle];
                    if (isset($style->src) && !empty($style->src)) {
                        $filename = basename($style->src);
                        // Check if file looks minified
                        if (!preg_match('/\.min\./', $filename) && strlen($filename) > 10) {
                            $unminified[] = array(
                                'type' => 'css',
                                'handle' => $handle,
                                'src' => $style->src,
                                'size' => $this->get_file_size($style->src),
                            );
                        }
                    }
                }
            }
        }

        return array_slice($unminified, 0, 10);
    }

    /**
     * Find render-blocking resources
     *
     * @return array Render-blocking resources
     */
    private function find_render_blocking_resources() {
        $blocking = array();

        global $wp_scripts, $wp_styles;

        // Check for CSS in head that could be deferred
        if ($wp_styles) {
            foreach ($wp_styles->queue as $handle) {
                if (isset($wp_styles->registered[$handle])) {
                    $style = $wp_styles->registered[$handle];
                    // Check if it's loaded in head and not critical
                    if (!isset($style->extra['conditional']) &&
                        !in_array($handle, array('admin-bar', 'dashicons')) &&
                        strpos($style->src, 'fonts.googleapis.com') === false) {
                        $blocking[] = array(
                            'type' => 'css',
                            'handle' => $handle,
                            'src' => $style->src,
                            'location' => 'head',
                            'size' => $this->get_file_size($style->src),
                        );
                    }
                }
            }
        }

        // Check for JS in head that could be deferred
        if ($wp_scripts) {
            foreach ($wp_scripts->queue as $handle) {
                if (isset($wp_scripts->registered[$handle])) {
                    $script = $wp_scripts->registered[$handle];
                    // Check if loaded in head and not critical
                    if (!isset($script->extra['conditional']) &&
                        !in_array($handle, array('jquery', 'jquery-core')) &&
                        (!isset($script->extra['group']) || $script->extra['group'] != 1)) {
                        $blocking[] = array(
                            'type' => 'js',
                            'handle' => $handle,
                            'src' => $script->src,
                            'location' => 'head',
                            'size' => $this->get_file_size($script->src),
                        );
                    }
                }
            }
        }

        return array_slice($blocking, 0, 10);
    }

    /**
     * Find potentially unused assets
     *
     * @return array Unused assets
     */
    private function find_unused_assets() {
        $unused = array();

        global $wp_scripts, $wp_styles;

        // This is a basic check - in practice, you'd need content analysis
        // For now, check for assets loaded on every page but rarely used

        // Check for plugins that load assets on every page
        $all_plugins = get_option('active_plugins', array());
        $plugins_with_global_assets = array();

        foreach ($all_plugins as $plugin) {
            $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin);
            $plugin_name = $plugin_data['Name'];

            // Check if plugin loads assets globally
            $assets_loaded = 0;
            if ($wp_scripts) {
                foreach ($wp_scripts->queue as $handle) {
                    if (strpos($handle, sanitize_title($plugin_name)) !== false) {
                        $assets_loaded++;
                    }
                }
            }

            if ($assets_loaded > 2) { // Plugin loading more than 2 assets
                $plugins_with_global_assets[] = array(
                    'plugin' => $plugin_name,
                    'assets_count' => $assets_loaded,
                );
            }
        }

        return array_slice($plugins_with_global_assets, 0, 5);
    }

    /**
     * Check if file appears to be unminified
     *
     * @param string $url File URL
     * @return bool True if potentially unminified
     */
    private function is_unminified_file($url) {
        if (empty($url) || !filter_var($url, FILTER_VALIDATE_URL)) {
            return false;
        }

        // Skip external URLs and already minified files
        if (!wp_parse_url($url, PHP_URL_HOST) || strpos($url, '.min.') !== false) {
            return false;
        }

        // Try to fetch file content
        $response = wp_remote_get($url, array('timeout' => 5));
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return false;
        }

        $content = wp_remote_retrieve_body($response);

        // Check for minification indicators (simple heuristic)
        $lines = explode("\n", $content);
        $total_lines = count($lines);
        $avg_line_length = strlen($content) / $total_lines;

        // If average line length is high and many lines, likely minified
        // If few lines but long average, likely minified
        // If many lines with short average, likely unminified
        return $total_lines > 5 && $avg_line_length < 100;
    }

    /**
     * Check for render-blocking resources
     *
     * @return array Render-blocking resources
     */
    private function check_render_blocking_resources() {
        $render_blocking = array();

        // Check for scripts in head without defer/async
        global $wp_scripts;
        if ($wp_scripts) {
            foreach ($wp_scripts->registered as $handle => $script) {
                if ($script->in_footer === false && empty($script->extra['defer']) && empty($script->extra['async'])) {
                    $render_blocking[] = array(
                        'type' => 'javascript',
                        'handle' => $handle,
                        'src' => $script->src,
                        'location' => 'head',
                    );
                }
            }
        }

        // Check for styles that might be render-blocking
        global $wp_styles;
        if ($wp_styles) {
            foreach ($wp_styles->registered as $handle => $style) {
                // Styles in head without preload are potentially render-blocking
                if ($style->extra && !isset($style->extra['preload'])) {
                    $render_blocking[] = array(
                        'type' => 'css',
                        'handle' => $handle,
                        'src' => $style->src,
                        'location' => 'head',
                    );
                }
            }
        }

        return array_slice($render_blocking, 0, 10);
    }

    /**
     * Check for potentially unused CSS/JS files
     *
     * @return array Potentially unused assets
     */
    private function check_unused_assets() {
        $unused_assets = array();

        // This is a simplified check - in practice, this would require
        // more sophisticated analysis of the DOM and asset usage

        global $wp_scripts, $wp_styles;

        // Check scripts that are registered but not enqueued
        if ($wp_scripts) {
            foreach ($wp_scripts->registered as $handle => $script) {
                if (!in_array($handle, $wp_scripts->queue)) {
                    $unused_assets[] = array(
                        'type' => 'js',
                        'handle' => $handle,
                        'src' => $script->src,
                        'status' => 'registered but not enqueued',
                    );
                }
            }
        }

        // Check styles that are registered but not enqueued
        if ($wp_styles) {
            foreach ($wp_styles->registered as $handle => $style) {
                if (!in_array($handle, $wp_styles->queue)) {
                    $unused_assets[] = array(
                        'type' => 'css',
                        'handle' => $handle,
                        'src' => $style->src,
                        'status' => 'registered but not enqueued',
                    );
                }
            }
        }

        return array_slice($unused_assets, 0, 10);
    }
}