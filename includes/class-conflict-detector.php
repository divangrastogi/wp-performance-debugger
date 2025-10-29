<?php
/**
 * Conflict Detector class
 *
 * Detect plugin/theme conflicts and redundant operations
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Conflict_Detector class
 */
class Conflict_Detector {

    /**
     * Logger instance
     *
     * @var Performance_Logger
     */
    private $logger;

    /**
     * Known plugin conflicts database
     *
     * @var array
     */
    private $known_conflicts = array();

    /**
     * Detected conflicts
     *
     * @var array
     */
    private $detected_conflicts = array();

    /**
     * Constructor
     */
    public function __construct() {
        $this->logger = new Performance_Logger('conflict-detector');
        $this->logger->info('Conflict Detector initialized');

        $this->init_known_conflicts();
        $this->init_hooks();
    }

    /**
     * Initialize known conflicts database
     */
    private function init_known_conflicts() {
        $this->known_conflicts = array(
            'caching_plugins' => array(
                'wp-rocket' => array('conflicts_with' => array('w3-total-cache', 'wp-super-cache', 'wp-fastest-cache')),
                'w3-total-cache' => array('conflicts_with' => array('wp-rocket', 'wp-super-cache')),
                'wp-super-cache' => array('conflicts_with' => array('wp-rocket', 'w3-total-cache')),
            ),
            'optimization_plugins' => array(
                'autoptimize' => array('conflicts_with' => array('wp-rocket')),
                'smush' => array('conflicts_with' => array('ewww-image-optimizer')),
                'ewww-image-optimizer' => array('conflicts_with' => array('smush')),
            ),
            'security_plugins' => array(
                'wordfence' => array('conflicts_with' => array('sucuri-scanner')),
                'sucuri-scanner' => array('conflicts_with' => array('wordfence')),
            ),
            'seo_plugins' => array(
                'yoast-seo' => array('conflicts_with' => array('all-in-one-seo-pack')),
                'all-in-one-seo-pack' => array('conflicts_with' => array('yoast-seo')),
            )
        );
    }

    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // Detect conflicts on admin init
        add_action('admin_init', array($this, 'detect_plugin_conflicts'), 1);

        // Check for asset conflicts
        add_action('wp_enqueue_scripts', array($this, 'detect_asset_conflicts'), 9999);
        add_action('admin_enqueue_scripts', array($this, 'detect_asset_conflicts'), 9999);

        // Check for theme conflicts
        add_action('after_setup_theme', array($this, 'detect_theme_conflicts'), 9999);

        // Store results
        add_action('shutdown', array($this, 'store_conflict_data'), 9999);
    }

    /**
     * Detect plugin conflicts
     */
    public function detect_plugin_conflicts() {
        $active_plugins = get_option('active_plugins', array());
        $active_plugin_slugs = array_map(function($plugin) {
            return dirname($plugin);
        }, $active_plugins);

        $conflicts = array();

        // Check known conflicts
        foreach ($this->known_conflicts as $category => $category_conflicts) {
            foreach ($category_conflicts as $plugin_slug => $conflict_data) {
                if (in_array($plugin_slug, $active_plugin_slugs)) {
                    foreach ($conflict_data['conflicts_with'] as $conflicting_plugin) {
                        if (in_array($conflicting_plugin, $active_plugin_slugs)) {
                            $conflicts[] = array(
                                'type' => 'known_plugin_conflict',
                                'severity' => 'high',
                                'category' => $category,
                                'plugin_a' => $plugin_slug,
                                'plugin_b' => $conflicting_plugin,
                                'description' => sprintf(
                                    __('Known conflict between %s and %s plugins', 'wp-performance-debugger'),
                                    $this->get_plugin_name($plugin_slug),
                                    $this->get_plugin_name($conflicting_plugin)
                                ),
                                'recommendation' => __('Deactivate one of the conflicting plugins or configure them to work together', 'wp-performance-debugger')
                            );
                        }
                    }
                }
            }
        }

        // Check for multiple caching plugins
        $caching_plugins = array_intersect($active_plugin_slugs, array_keys($this->known_conflicts['caching_plugins']));
        if (count($caching_plugins) > 1) {
            $conflicts[] = array(
                'type' => 'multiple_caching_plugins',
                'severity' => 'medium',
                'description' => sprintf(
                    __('Multiple caching plugins detected: %s', 'wp-performance-debugger'),
                    implode(', ', array_map(array($this, 'get_plugin_name'), $caching_plugins))
                ),
                'recommendation' => __('Using multiple caching plugins can cause conflicts. Consider using only one caching solution.', 'wp-performance-debugger'),
                'plugins' => $caching_plugins
            );
        }

        // Check for multiple optimization plugins
        $optimization_plugins = array_intersect($active_plugin_slugs, array_keys($this->known_conflicts['optimization_plugins']));
        if (count($optimization_plugins) > 1) {
            $conflicts[] = array(
                'type' => 'multiple_optimization_plugins',
                'severity' => 'low',
                'description' => sprintf(
                    __('Multiple optimization plugins detected: %s', 'wp-performance-debugger'),
                    implode(', ', array_map(array($this, 'get_plugin_name'), $optimization_plugins))
                ),
                'recommendation' => __('Multiple optimization plugins may duplicate efforts. Consider consolidating functionality.', 'wp-performance-debugger'),
                'plugins' => $optimization_plugins
            );
        }

        $this->detected_conflicts = array_merge($this->detected_conflicts, $conflicts);

        $this->logger->info('Plugin conflicts detected', array(
            'conflict_count' => count($conflicts)
        ));
    }

    /**
     * Detect asset conflicts
     */
    public function detect_asset_conflicts() {
        global $wp_scripts, $wp_styles;

        $conflicts = array();

        // Check for duplicate scripts
        $script_handles = array();
        foreach ($wp_scripts->queue as $handle) {
            if (isset($wp_scripts->registered[$handle])) {
                $src = $wp_scripts->registered[$handle]->src;
                if ($src && !isset($script_handles[$src])) {
                    $script_handles[$src] = array();
                }
                if ($src) {
                    $script_handles[$src][] = $handle;
                }
            }
        }

        foreach ($script_handles as $src => $handles) {
            if (count($handles) > 1) {
                $conflicts[] = array(
                    'type' => 'duplicate_scripts',
                    'severity' => 'medium',
                    'description' => sprintf(
                        __('Same script loaded multiple times: %s (handles: %s)', 'wp-performance-debugger'),
                        basename($src),
                        implode(', ', $handles)
                    ),
                    'recommendation' => __('Remove duplicate script enqueues or use dependency management', 'wp-performance-debugger'),
                    'src' => $src,
                    'handles' => $handles
                );
            }
        }

        // Check for duplicate styles
        $style_handles = array();
        foreach ($wp_styles->queue as $handle) {
            if (isset($wp_styles->registered[$handle])) {
                $src = $wp_styles->registered[$handle]->src;
                if ($src && !isset($style_handles[$src])) {
                    $style_handles[$src] = array();
                }
                if ($src) {
                    $style_handles[$src][] = $handle;
                }
            }
        }

        foreach ($style_handles as $src => $handles) {
            if (count($handles) > 1) {
                $conflicts[] = array(
                    'type' => 'duplicate_styles',
                    'severity' => 'medium',
                    'description' => sprintf(
                        __('Same stylesheet loaded multiple times: %s (handles: %s)', 'wp-performance-debugger'),
                        basename($src),
                        implode(', ', $handles)
                    ),
                    'recommendation' => __('Remove duplicate stylesheet enqueues or use dependency management', 'wp-performance-debugger'),
                    'src' => $src,
                    'handles' => $handles
                );
            }
        }

        // Check for render-blocking assets
        $render_blocking_scripts = array();
        foreach ($wp_scripts->queue as $handle) {
            if (isset($wp_scripts->registered[$handle]) && empty($wp_scripts->registered[$handle]->extra['conditional'])) {
                $render_blocking_scripts[] = $handle;
            }
        }

        if (count($render_blocking_scripts) > 10) {
            $conflicts[] = array(
                'type' => 'too_many_render_blocking_scripts',
                'severity' => 'medium',
                'description' => sprintf(
                    __('Too many render-blocking scripts: %d scripts loaded in head', 'wp-performance-debugger'),
                    count($render_blocking_scripts)
                ),
                'recommendation' => __('Defer non-critical JavaScript or move scripts to footer', 'wp-performance-debugger'),
                'scripts' => array_slice($render_blocking_scripts, 0, 10)
            );
        }

        $this->detected_conflicts = array_merge($this->detected_conflicts, $conflicts);

        $this->logger->debug('Asset conflicts detected', array(
            'conflict_count' => count($conflicts)
        ));
    }

    /**
     * Detect theme conflicts
     */
    public function detect_theme_conflicts() {
        $conflicts = array();

        // Check for theme/plugin conflicts
        $active_plugins = get_option('active_plugins', array());
        $theme = wp_get_theme();

        // Check for known theme/plugin conflicts
        $theme_plugin_conflicts = array(
            'divi' => array('autoptimize', 'wp-rocket'), // Divi has known issues with some optimizers
            'avada' => array('wp-rocket'), // Avada compatibility issues
        );

        $theme_slug = $theme->get_stylesheet();
        if (isset($theme_plugin_conflicts[$theme_slug])) {
            foreach ($theme_plugin_conflicts[$theme_slug] as $conflicting_plugin) {
                $plugin_file = $conflicting_plugin . '/' . $conflicting_plugin . '.php';
                if (in_array($plugin_file, $active_plugins)) {
                    $conflicts[] = array(
                        'type' => 'theme_plugin_conflict',
                        'severity' => 'medium',
                        'description' => sprintf(
                            __('Known compatibility issue between %s theme and %s plugin', 'wp-performance-debugger'),
                            $theme->get('Name'),
                            $this->get_plugin_name($conflicting_plugin)
                        ),
                        'recommendation' => __('Check theme/plugin documentation for compatibility fixes or consider alternatives', 'wp-performance-debugger'),
                        'theme' => $theme_slug,
                        'plugin' => $conflicting_plugin
                    );
                }
            }
        }

        // Check for theme bloat (too many stylesheets)
        $theme_stylesheets = $theme->get_files('css', 1, false);
        if (count($theme_stylesheets) > 5) {
            $conflicts[] = array(
                'type' => 'theme_bloat',
                'severity' => 'low',
                'description' => sprintf(
                    __('Theme has many stylesheets: %d CSS files detected', 'wp-performance-debugger'),
                    count($theme_stylesheets)
                ),
                'recommendation' => __('Consider consolidating theme stylesheets or using a performance-optimized theme', 'wp-performance-debugger'),
                'stylesheet_count' => count($theme_stylesheets)
            );
        }

        $this->detected_conflicts = array_merge($this->detected_conflicts, $conflicts);

        $this->logger->debug('Theme conflicts detected', array(
            'conflict_count' => count($conflicts)
        ));
    }

    /**
     * Detect hook conflicts
     *
     * @return array Hook conflicts
     */
    public function detect_hook_conflicts() {
        global $wp_filter;

        $conflicts = array();

        // Check for hooks with too many callbacks
        foreach ($wp_filter as $hook_name => $hook_filters) {
            $callback_count = 0;
            foreach ($hook_filters as $priority => $callbacks) {
                $callback_count += count($callbacks);
            }

            if ($callback_count > 20) {
                $conflicts[] = array(
                    'type' => 'hook_bloat',
                    'severity' => 'low',
                    'description' => sprintf(
                        __('Hook "%s" has %d callbacks attached', 'wp-performance-debugger'),
                        $hook_name, $callback_count
                    ),
                    'recommendation' => __('Review hook callbacks and remove unnecessary ones', 'wp-performance-debugger'),
                    'hook' => $hook_name,
                    'callback_count' => $callback_count
                );
            }
        }

        // Check for duplicate hook callbacks
        $hook_signatures = array();
        foreach ($wp_filter as $hook_name => $hook_filters) {
            foreach ($hook_filters as $priority => $callbacks) {
                foreach ($callbacks as $callback) {
                    $signature = $this->get_callback_signature($callback['function']);
                    if (!isset($hook_signatures[$signature])) {
                        $hook_signatures[$signature] = array();
                    }
                    $hook_signatures[$signature][] = array(
                        'hook' => $hook_name,
                        'priority' => $priority,
                        'callback' => $callback
                    );
                }
            }
        }

        foreach ($hook_signatures as $signature => $hooks) {
            if (count($hooks) > 1) {
                $hook_names = array_unique(array_column($hooks, 'hook'));
                if (count($hook_names) > 1) {
                    $conflicts[] = array(
                        'type' => 'duplicate_hook_callbacks',
                        'severity' => 'low',
                        'description' => sprintf(
                            __('Same callback function used on multiple hooks: %s', 'wp-performance-debugger'),
                            implode(', ', $hook_names)
                        ),
                        'recommendation' => __('Review if duplicate hook attachments are necessary', 'wp-performance-debugger'),
                        'hooks' => $hook_names,
                        'callback_signature' => $signature
                    );
                }
            }
        }

        $this->detected_conflicts = array_merge($this->detected_conflicts, $conflicts);

        return $conflicts;
    }

    /**
     * Get callback signature for comparison
     *
     * @param mixed $callback Callback function
     * @return string Signature
     */
    private function get_callback_signature($callback) {
        if (is_string($callback)) {
            return 'function:' . $callback;
        } elseif (is_array($callback) && count($callback) === 2) {
            $class = is_object($callback[0]) ? get_class($callback[0]) : $callback[0];
            $method = $callback[1];
            return 'method:' . $class . '::' . $method;
        } elseif (is_object($callback) && ($callback instanceof Closure)) {
            return 'closure:' . spl_object_hash($callback);
        } else {
            return 'unknown:' . serialize($callback);
        }
    }

    /**
     * Get plugin name from slug
     *
     * @param string $slug Plugin slug
     * @return string Plugin name
     */
    private function get_plugin_name($slug) {
        $plugin_file = $slug . '/' . $slug . '.php';
        $plugin_data = get_plugin_data(WP_PLUGIN_DIR . '/' . $plugin_file, false, false);

        return $plugin_data['Name'] ?? ucwords(str_replace('-', ' ', $slug));
    }

    /**
     * Store conflict data
     */
    public function store_conflict_data() {
        if (empty($this->detected_conflicts)) {
            return;
        }

        set_transient('wp_perf_conflicts', $this->detected_conflicts, 3600);

        $this->logger->info('Conflict data stored', array(
            'conflict_count' => count($this->detected_conflicts)
        ));
    }

    /**
     * Get detected conflicts
     *
     * @return array Detected conflicts
     */
    public function get_detected_conflicts() {
        return $this->detected_conflicts;
    }

    /**
     * Get conflicts by severity
     *
     * @return array Conflicts grouped by severity
     */
    public function get_conflicts_by_severity() {
        $grouped = array(
            'high' => array(),
            'medium' => array(),
            'low' => array()
        );

        foreach ($this->detected_conflicts as $conflict) {
            $severity = $conflict['severity'] ?? 'medium';
            if (isset($grouped[$severity])) {
                $grouped[$severity][] = $conflict;
            }
        }

        return $grouped;
    }

    /**
     * Get conflicts by type
     *
     * @return array Conflicts grouped by type
     */
    public function get_conflicts_by_type() {
        $grouped = array();

        foreach ($this->detected_conflicts as $conflict) {
            $type = $conflict['type'] ?? 'unknown';
            if (!isset($grouped[$type])) {
                $grouped[$type] = array();
            }
            $grouped[$type][] = $conflict;
        }

        return $grouped;
    }

    /**
     * Generate conflict resolution recommendations
     *
     * @return array Resolution recommendations
     */
    public function get_resolution_recommendations() {
        $recommendations = array();
        $conflicts_by_type = $this->get_conflicts_by_type();

        // Plugin conflict resolutions
        if (!empty($conflicts_by_type['known_plugin_conflict'])) {
            $recommendations[] = array(
                'type' => 'plugin_conflicts',
                'title' => __('Resolve Plugin Conflicts', 'wp-performance-debugger'),
                'description' => __('Multiple plugins with known conflicts detected', 'wp-performance-debugger'),
                'steps' => array(
                    __('Review plugin documentation for compatibility issues', 'wp-performance-debugger'),
                    __('Test plugins individually to isolate conflicts', 'wp-performance-debugger'),
                    __('Consider alternative plugins with better compatibility', 'wp-performance-debugger'),
                    __('Update all plugins to latest versions', 'wp-performance-debugger')
                ),
                'priority' => 'high'
            );
        }

        // Asset conflict resolutions
        if (!empty($conflicts_by_type['duplicate_scripts']) || !empty($conflicts_by_type['duplicate_styles'])) {
            $recommendations[] = array(
                'type' => 'asset_conflicts',
                'title' => __('Fix Asset Loading Issues', 'wp-performance-debugger'),
                'description' => __('Duplicate or conflicting assets detected', 'wp-performance-debugger'),
                'steps' => array(
                    __('Use browser developer tools to identify duplicate assets', 'wp-performance-debugger'),
                    __('Check plugin/theme code for duplicate enqueues', 'wp-performance-debugger'),
                    __('Implement proper dependency management', 'wp-performance-debugger'),
                    __('Consider using a single optimization plugin', 'wp-performance-debugger')
                ),
                'priority' => 'medium'
            );
        }

        // Hook conflict resolutions
        if (!empty($conflicts_by_type['hook_bloat'])) {
            $recommendations[] = array(
                'type' => 'hook_optimization',
                'title' => __('Optimize WordPress Hooks', 'wp-performance-debugger'),
                'description' => __('Too many callbacks attached to WordPress hooks', 'wp-performance-debugger'),
                'steps' => array(
                    __('Audit plugins for unnecessary hook attachments', 'wp-performance-debugger'),
                    __('Use early returns in hook callbacks', 'wp-performance-debugger'),
                    __('Combine similar hook callbacks', 'wp-performance-debugger'),
                    __('Remove unused plugin functionality', 'wp-performance-debugger')
                ),
                'priority' => 'low'
            );
        }

        return $recommendations;
    }

    /**
     * Export conflicts as JSON
     *
     * @return string JSON data
     */
    public function export_conflicts_json() {
        return wp_json_encode(array(
            'conflicts' => $this->detected_conflicts,
            'by_severity' => $this->get_conflicts_by_severity(),
            'by_type' => $this->get_conflicts_by_type(),
            'resolutions' => $this->get_resolution_recommendations(),
            'exported_at' => current_time('mysql')
        ), JSON_PRETTY_PRINT);
    }

    /**
     * Clear conflict data
     */
    public function clear_conflicts() {
        $this->detected_conflicts = array();
        delete_transient('wp_perf_conflicts');
        $this->logger->info('Conflict data cleared');
    }
}