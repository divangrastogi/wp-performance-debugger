<?php
/**
 * Performance Logger class
 *
 * Centralized logging system for performance debugging
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Performance_Logger class
 */
class Performance_Logger {

    /**
     * Log file path
     *
     * @var string
     */
    private $log_file;

    /**
     * Component name
     *
     * @var string
     */
    private $component;

    /**
     * Log levels
     *
     * @var array
     */
    private $log_levels = array(
        'debug' => 0,
        'info' => 1,
        'warning' => 2,
        'error' => 3
    );

    /**
     * Current log level
     *
     * @var int
     */
    private $current_level = 1; // Default to info

    /**
     * Constructor
     *
     * @param string $component Component name for logging
     */
    public function __construct($component = 'performance-debugger') {
        $this->component = $component;
        $this->log_file = WP_CONTENT_DIR . '/performance-debugger.log';

        // Set log level from options
        $options = get_option('wp_performance_debugger_settings', array());
        $this->current_level = $this->log_levels[$options['log_level'] ?? 'info'] ?? 1;

        // Ensure log file is writable
        $this->ensure_log_file();
    }

    /**
     * Log debug message
     *
     * @param string $message Log message
     * @param array $context Additional context data
     */
    public function debug($message, $context = array()) {
        $this->log('debug', $message, $context);
    }

    /**
     * Log info message
     *
     * @param string $message Log message
     * @param array $context Additional context data
     */
    public function info($message, $context = array()) {
        $this->log('info', $message, $context);
    }

    /**
     * Log warning message
     *
     * @param string $message Log message
     * @param array $context Additional context data
     */
    public function warning($message, $context = array()) {
        $this->log('warning', $message, $context);
    }

    /**
     * Log error message
     *
     * @param string $message Log message
     * @param array $context Additional context data
     */
    public function error($message, $context = array()) {
        $this->log('error', $message, $context);
    }

    /**
     * Log message with level
     *
     * @param string $level Log level
     * @param string $message Log message
     * @param array $context Additional context data
     */
    public function log($level, $message, $context = array()) {
        if ($this->log_levels[$level] < $this->current_level) {
            return; // Skip if below current log level
        }

        $timestamp = current_time('Y-m-d H:i:s');
        $level_upper = strtoupper($level);

        $log_entry = sprintf(
            "[%s] %s [%s] %s",
            $timestamp,
            $level_upper,
            $this->component,
            $message
        );

        // Add context if provided
        if (!empty($context)) {
            $log_entry .= ' | Context: ' . wp_json_encode($context, JSON_UNESCAPED_UNICODE);
        }

        $log_entry .= PHP_EOL;

        // Write to log file
        $this->write_to_file($log_entry);

        // Also log to WordPress debug.log if WP_DEBUG is enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
            error_log($log_entry);
        }
    }

    /**
     * Write to log file
     *
     * @param string $content Content to write
     */
    private function write_to_file($content) {
        try {
            $file_handle = fopen($this->log_file, 'a');
            if ($file_handle) {
                fwrite($file_handle, $content);
                fclose($file_handle);
            }
        } catch (Exception $e) {
            // Silently fail if logging fails
            error_log('Performance Logger: Failed to write to log file: ' . $e->getMessage());
        }
    }

    /**
     * Ensure log file exists and is writable
     */
    private function ensure_log_file() {
        if (!file_exists($this->log_file)) {
            try {
                touch($this->log_file);
                // Set proper permissions
                chmod($this->log_file, 0644);
            } catch (Exception $e) {
                error_log('Performance Logger: Failed to create log file: ' . $e->getMessage());
            }
        }

        // Check if file is writable
        if (!is_writable($this->log_file)) {
            error_log('Performance Logger: Log file is not writable: ' . $this->log_file);
        }
    }

    /**
     * Get log file path
     *
     * @return string Log file path
     */
    public function get_log_file() {
        return $this->log_file;
    }

    /**
     * Clear log file
     *
     * @return bool Success status
     */
    public function clear_log() {
        try {
            $file_handle = fopen($this->log_file, 'w');
            if ($file_handle) {
                fwrite($file_handle, '');
                fclose($file_handle);
                $this->info('Log file cleared');
                return true;
            }
        } catch (Exception $e) {
            $this->error('Failed to clear log file', array('error' => $e->getMessage()));
        }
        return false;
    }

    /**
     * Get recent log entries
     *
     * @param int $lines Number of lines to retrieve
     * @return array Log entries
     */
    public function get_recent_entries($lines = 50) {
        if (!file_exists($this->log_file)) {
            return array();
        }

        try {
            $file_content = file($this->log_file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            return array_slice($file_content, -$lines);
        } catch (Exception $e) {
            $this->error('Failed to read log file', array('error' => $e->getMessage()));
            return array();
        }
    }

    /**
     * Set log level
     *
     * @param string $level Log level (debug, info, warning, error)
     */
    public function set_log_level($level) {
        if (isset($this->log_levels[$level])) {
            $this->current_level = $this->log_levels[$level];
            $this->info('Log level changed', array('new_level' => $level));
        }
    }
}