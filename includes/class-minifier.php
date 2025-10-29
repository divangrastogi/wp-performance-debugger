<?php
/**
 * Minifier class
 *
 * Provides basic CSS and JavaScript minification
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Minifier class
 */
class Minifier {

    /**
     * Minify CSS content
     *
     * @param string $css CSS content
     * @return string Minified CSS
     */
    public function minify_css($css) {
        // Remove comments
        $css = preg_replace('!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $css);

        // Remove whitespace
        $css = str_replace(array("\r\n", "\r", "\n", "\t"), '', $css);
        $css = preg_replace('/\s+/', ' ', $css);
        $css = preg_replace('/\s*([{};:,])\s*/', '$1', $css);

        // Remove trailing semicolons
        $css = str_replace(';}', '}', $css);

        return trim($css);
    }

    /**
     * Minify JavaScript content
     *
     * @param string $js JavaScript content
     * @return string Minified JavaScript
     */
    public function minify_js($js) {
        // Remove comments (basic implementation)
        $js = preg_replace('!/\*[^*]*\*+([^/][^*]*\*+)*/!', '', $js);
        $js = preg_replace('!//[^\n]*!', '', $js);

        // Remove whitespace
        $js = str_replace(array("\r\n", "\r", "\n", "\t"), '', $js);
        $js = preg_replace('/\s+/', ' ', $js);

        // Remove spaces around operators and punctuation
        $js = preg_replace('/\s*([{}();:,=+\-*/&|!<>?\[\]])\s*/', '$1', $js);

        return trim($js);
    }

    /**
     * Minify CSS file
     *
     * @param string $file_path Path to CSS file
     * @return string|bool Minified content or false on failure
     */
    public function minify_css_file($file_path) {
        if (!file_exists($file_path) || !is_readable($file_path)) {
            return false;
        }

        $content = file_get_contents($file_path);
        if ($content === false) {
            return false;
        }

        return $this->minify_css($content);
    }

    /**
     * Minify JavaScript file
     *
     * @param string $file_path Path to JavaScript file
     * @return string|bool Minified content or false on failure
     */
    public function minify_js_file($file_path) {
        if (!file_exists($file_path) || !is_readable($file_path)) {
            return false;
        }

        $content = file_get_contents($file_path);
        if ($content === false) {
            return false;
        }

        return $this->minify_js($content);
    }

    /**
     * Create minified version of file
     *
     * @param string $original_path Original file path
     * @param string $minified_path Minified file path
     * @param string $type File type (css|js)
     * @return bool Success
     */
    public function create_minified_file($original_path, $minified_path, $type = 'css') {
        if ($type === 'css') {
            $minified_content = $this->minify_css_file($original_path);
        } elseif ($type === 'js') {
            $minified_content = $this->minify_js_file($original_path);
        } else {
            return false;
        }

        if ($minified_content === false) {
            return false;
        }

        // Ensure directory exists
        $dir = dirname($minified_path);
        if (!is_dir($dir)) {
            wp_mkdir_p($dir);
        }

        return file_put_contents($minified_path, $minified_content) !== false;
    }

    /**
     * Get minified file URL
     *
     * @param string $original_url Original file URL
     * @return string Minified file URL
     */
    public function get_minified_url($original_url) {
        // Convert to path
        $original_path = $this->url_to_path($original_url);
        if (!$original_path) {
            return $original_url;
        }

        // Create minified path
        $path_info = pathinfo($original_path);
        $minified_path = $path_info['dirname'] . '/' . $path_info['filename'] . '.min.' . $path_info['extension'];

        // Check if minified file exists, create if not
        if (!file_exists($minified_path)) {
            $type = strtolower($path_info['extension']);
            if ($type === 'css' || $type === 'js') {
                $this->create_minified_file($original_path, $minified_path, $type);
            }
        }

        // Return minified URL if file exists
        if (file_exists($minified_path)) {
            return $this->path_to_url($minified_path);
        }

        return $original_url;
    }

    /**
     * Convert URL to file path
     *
     * @param string $url URL
     * @return string|null File path or null if not found
     */
    private function url_to_path($url) {
        $upload_dir = wp_upload_dir();
        $base_url = $upload_dir['baseurl'];

        // Handle uploads directory
        if (strpos($url, $base_url) === 0) {
            return str_replace($base_url, $upload_dir['basedir'], $url);
        }

        // Handle theme directory
        $theme_url = get_stylesheet_directory_uri();
        if (strpos($url, $theme_url) === 0) {
            return str_replace($theme_url, get_stylesheet_directory(), $url);
        }

        // Handle plugin directory
        $plugin_url = plugins_url();
        if (strpos($url, $plugin_url) === 0) {
            return str_replace($plugin_url, WP_PLUGIN_DIR, $url);
        }

        return null;
    }

    /**
     * Convert file path to URL
     *
     * @param string $path File path
     * @return string URL
     */
    private function path_to_url($path) {
        $upload_dir = wp_upload_dir();

        // Handle uploads directory
        if (strpos($path, $upload_dir['basedir']) === 0) {
            return str_replace($upload_dir['basedir'], $upload_dir['baseurl'], $path);
        }

        // Handle theme directory
        $theme_dir = get_stylesheet_directory();
        if (strpos($path, $theme_dir) === 0) {
            return str_replace($theme_dir, get_stylesheet_directory_uri(), $path);
        }

        // Handle plugin directory
        if (strpos($path, WP_PLUGIN_DIR) === 0) {
            return str_replace(WP_PLUGIN_DIR, plugins_url(), $path);
        }

        return $path;
    }

    /**
     * Get minification stats
     *
     * @param string $original_content Original content
     * @param string $minified_content Minified content
     * @return array Stats
     */
    public function get_minification_stats($original_content, $minified_content) {
        $original_size = strlen($original_content);
        $minified_size = strlen($minified_content);
        $saved_bytes = $original_size - $minified_size;
        $saved_percentage = $original_size > 0 ? round(($saved_bytes / $original_size) * 100, 2) : 0;

        return array(
            'original_size' => $original_size,
            'minified_size' => $minified_size,
            'saved_bytes' => $saved_bytes,
            'saved_percentage' => $saved_percentage,
        );
    }
}