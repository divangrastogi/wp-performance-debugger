<?php
/**
 * Report Generator class
 *
 * Generates downloadable performance reports
 *
 * @package WP_Performance_Debugger
 */

if (!defined('ABSPATH')) {
    exit;
}

// PDF generation handled by browser print to PDF

/**
 * Report_Generator class
 */
class Report_Generator {

    /**
     * Generate performance report
     *
     * @param array $scan_data Scan data
     * @param string $format Report format (html, json, csv)
     * @param array $before_data Before fix data (optional)
     * @return string Report content
     */
    public function generate_report($scan_data, $format = 'html', $before_data = null) {
        switch ($format) {
            case 'json':
                return $this->generate_json_report($scan_data, $before_data);
            case 'csv':
                return $this->generate_csv_report($scan_data, $before_data);
            case 'html':
            default:
                return $this->generate_html_report($scan_data, $before_data);
        }
    }

    /**
     * Generate HTML report
     *
     * @param array $scan_data Scan data
     * @param array $before_data Before fix data (optional)
     * @return string HTML report
     */
    private function generate_html_report($scan_data, $before_data = null) {
        ob_start();
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title><?php _e('WP Performance Debugger Report', 'wp-performance-debugger'); ?></title>
            <style>
                body { font-family: Arial, sans-serif; margin: 20px; }
                .header { background: #007cba; color: white; padding: 20px; border-radius: 5px; }
                .score { font-size: 48px; font-weight: bold; }
                .comparison { font-size: 0.8em; margin-left: 10px; padding: 2px 6px; border-radius: 3px; }
                .comparison.improvement { background: #d4edda; color: #155724; }
                .comparison.worse { background: #f8d7da; color: #721c24; }
                .metric { margin: 10px 0; }
                .issues { margin: 20px 0; }
                .issue { padding: 10px; margin: 5px 0; border-left: 4px solid; }
                .critical { border-color: #dc3232; background: #ffeaea; }
                .warning { border-color: #ffb900; background: #fff8e1; }
                .info { border-color: #00a0d2; background: #e1f5fe; }
                .recommendations { margin: 20px 0; }
                .recommendation { background: #f1f1f1; padding: 10px; margin: 5px 0; }
                table { width: 100%; border-collapse: collapse; margin: 20px 0; }
                th, td { padding: 8px; text-align: left; border-bottom: 1px solid #ddd; }
                th { background-color: #f2f2f2; }
            </style>
        </head>
        <body>
            <div class="header">
                <h1><?php _e('WP Performance Debugger Report', 'wp-performance-debugger'); ?></h1>
                <p><?php printf(__('Generated on %s for %s', 'wp-performance-debugger'), date('Y-m-d H:i:s'), esc_url($scan_data['page_url'] ?? '')); ?></p>
            </div>

            <div class="score">
                <?php printf(__('Performance Score: %d/100', 'wp-performance-debugger'), $scan_data['score'] ?? 0); ?>
            </div>

            <h2><?php _e('Performance Metrics', 'wp-performance-debugger'); ?></h2>
            <div class="metric">
                <strong><?php _e('Load Time:', 'wp-performance-debugger'); ?></strong>
                <?php printf(__('%s seconds', 'wp-performance-debugger'), number_format($scan_data['load_time'] ?? 0, 2)); ?>
                <?php if ($before_data && isset($before_data['load_time'])): ?>
                    <span class="comparison <?php echo ($scan_data['load_time'] < $before_data['load_time']) ? 'improvement' : 'worse'; ?>">
                        (<?php echo ($scan_data['load_time'] < $before_data['load_time']) ? '-' : '+'; ?>
                        <?php echo abs(number_format($scan_data['load_time'] - $before_data['load_time'], 2)); ?>s)
                    </span>
                <?php endif; ?>
            </div>
            <div class="metric">
                <strong><?php _e('TTFB:', 'wp-performance-debugger'); ?></strong>
                <?php printf(__('%s ms', 'wp-performance-debugger'), number_format(($scan_data['ttfb'] ?? 0) * 1000, 0)); ?>
            </div>
            <div class="metric">
                <strong><?php _e('DOM Load Time:', 'wp-performance-debugger'); ?></strong>
                <?php
                $dom_load = $scan_data['dom_timings']['dom_load'] ?? 0;
                printf(__('%s ms', 'wp-performance-debugger'), number_format($dom_load, 0));
                ?>
            </div>
            <div class="metric">
                <strong><?php _e('Database Queries:', 'wp-performance-debugger'); ?></strong>
                <?php echo intval($scan_data['query_count'] ?? 0); ?>
                <?php if ($before_data && isset($before_data['query_count'])): ?>
                    <span class="comparison <?php echo ($scan_data['query_count'] < $before_data['query_count']) ? 'improvement' : 'worse'; ?>">
                        (<?php echo ($scan_data['query_count'] < $before_data['query_count']) ? '-' : '+'; ?>
                        <?php echo abs($scan_data['query_count'] - $before_data['query_count']); ?>)
                    </span>
                <?php endif; ?>
            </div>
            <div class="metric">
                <strong><?php _e('Query Time:', 'wp-performance-debugger'); ?></strong>
                <?php printf(__('%s seconds', 'wp-performance-debugger'), number_format($scan_data['query_time'] ?? 0, 2)); ?>
                <?php if ($before_data && isset($before_data['query_time'])): ?>
                    <span class="comparison <?php echo ($scan_data['query_time'] < $before_data['query_time']) ? 'improvement' : 'worse'; ?>">
                        (<?php echo ($scan_data['query_time'] < $before_data['query_time']) ? '-' : '+'; ?>
                        <?php echo abs(number_format($scan_data['query_time'] - $before_data['query_time'], 2)); ?>s)
                    </span>
                <?php endif; ?>
            </div>
            <div class="metric">
                <strong><?php _e('Memory Usage:', 'wp-performance-debugger'); ?></strong>
                <?php printf(__('%s MB', 'wp-performance-debugger'), number_format(($scan_data['memory_usage'] ?? 0) / 1024 / 1024, 2)); ?>
                <?php if ($before_data && isset($before_data['memory_usage'])): ?>
                    <span class="comparison <?php echo ($scan_data['memory_usage'] < $before_data['memory_usage']) ? 'improvement' : 'worse'; ?>">
                        (<?php echo ($scan_data['memory_usage'] < $before_data['memory_usage']) ? '-' : '+'; ?>
                        <?php echo abs(number_format(($scan_data['memory_usage'] - $before_data['memory_usage']) / 1024 / 1024, 2)); ?>MB)
                    </span>
                <?php endif; ?>
            </div>

            <h2><?php _e('Issues Found', 'wp-performance-debugger'); ?></h2>
            <div class="issues">
                <?php if (!empty($scan_data['issues'])): ?>
                    <?php foreach ($scan_data['issues'] as $issue): ?>
                        <div class="issue <?php echo esc_attr($issue['type']); ?>">
                            <h3><?php echo esc_html(ucfirst($issue['type'])); ?>: <?php echo esc_html($issue['category']); ?></h3>
                            <p><?php echo esc_html($issue['message']); ?></p>
                            <p><strong><?php _e('Recommendation:', 'wp-performance-debugger'); ?></strong> <?php echo esc_html($issue['recommendation']); ?></p>
                            <?php if (!empty($issue['details'])): ?>
                                <details>
                                    <summary><?php _e('Details', 'wp-performance-debugger'); ?></summary>
                                    <pre><?php echo esc_html(wp_json_encode($issue['details'], JSON_PRETTY_PRINT)); ?></pre>
                                </details>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p><?php _e('No issues found!', 'wp-performance-debugger'); ?></p>
                <?php endif; ?>
            </div>

            <h2><?php _e('Recommendations', 'wp-performance-debugger'); ?></h2>
            <div class="recommendations">
                <?php
                $recommendations = $this->get_general_recommendations($scan_data);
                foreach ($recommendations as $rec):
                ?>
                    <div class="recommendation">
                        <strong><?php echo esc_html($rec['title']); ?>:</strong>
                        <?php echo esc_html($rec['description']); ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($scan_data['historical_data'])): ?>
            <h2><?php _e('Historical Performance Data', 'wp-performance-debugger'); ?></h2>
            <table>
                <thead>
                    <tr>
                        <th><?php _e('Date', 'wp-performance-debugger'); ?></th>
                        <th><?php _e('Load Time', 'wp-performance-debugger'); ?></th>
                        <th><?php _e('Queries', 'wp-performance-debugger'); ?></th>
                        <th><?php _e('Score', 'wp-performance-debugger'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($scan_data['historical_data'] as $data): ?>
                        <tr>
                            <td><?php echo esc_html($data['scan_date']); ?></td>
                            <td><?php printf(__('%s s', 'wp-performance-debugger'), number_format($data['load_time'], 2)); ?></td>
                            <td><?php echo intval($data['query_count']); ?></td>
                            <td><?php echo intval($data['score'] ?? 0); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php endif; ?>
        </body>
        </html>
        <?php
        return ob_get_clean();
    }

    /**
     * Generate JSON report
     *
     * @param array $scan_data Scan data
     * @return string JSON report
     */
    private function generate_json_report($scan_data) {
        return wp_json_encode($scan_data, JSON_PRETTY_PRINT);
    }

    /**
     * Generate CSV report
     *
     * @param array $scan_data Scan data
     * @return string CSV report
     */
    private function generate_csv_report($scan_data) {
        $output = fopen('php://temp', 'r+');

        // Add headers
        fputcsv($output, array('Metric', 'Value'));

        // Add metrics
        fputcsv($output, array('Performance Score', $scan_data['score'] ?? 0));
        fputcsv($output, array('Load Time (seconds)', $scan_data['load_time'] ?? 0));
        fputcsv($output, array('Query Count', $scan_data['query_count'] ?? 0));
        fputcsv($output, array('Query Time (seconds)', $scan_data['query_time'] ?? 0));
        fputcsv($output, array('Memory Usage (MB)', number_format(($scan_data['memory_usage'] ?? 0) / 1024 / 1024, 2)));
        fputcsv($output, array('Page URL', $scan_data['page_url'] ?? ''));
        fputcsv($output, array('Scan Date', $scan_data['scan_time'] ?? ''));

        // Add issues
        if (!empty($scan_data['issues'])) {
            fputcsv($output, array('', ''));
            fputcsv($output, array('Issues Found', ''));
            fputcsv($output, array('Type', 'Category', 'Message', 'Recommendation'));

            foreach ($scan_data['issues'] as $issue) {
                fputcsv($output, array(
                    $issue['type'],
                    $issue['category'],
                    $issue['message'],
                    $issue['recommendation']
                ));
            }
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $csv;
    }



    /**
     * Get general recommendations
     *
     * @param array $scan_data Scan data
     * @return array Recommendations
     */
    private function get_general_recommendations($scan_data) {
        $recommendations = array();

        if (($scan_data['load_time'] ?? 0) > 2.0) {
            $recommendations[] = array(
                'title' => __('Optimize Load Time', 'wp-performance-debugger'),
                'description' => __('Your page is loading slowly. Consider enabling caching, optimizing images, and reducing server response time.', 'wp-performance-debugger'),
            );
        }

        if (($scan_data['query_count'] ?? 0) > 50) {
            $recommendations[] = array(
                'title' => __('Reduce Database Queries', 'wp-performance-debugger'),
                'description' => __('High number of database queries detected. Implement caching and optimize database queries.', 'wp-performance-debugger'),
            );
        }

        if (!empty($scan_data['issues'])) {
            $critical_count = count(array_filter($scan_data['issues'], function($issue) {
                return $issue['type'] === 'critical';
            }));

            if ($critical_count > 0) {
                $recommendations[] = array(
                    'title' => __('Address Critical Issues', 'wp-performance-debugger'),
                    'description' => __('Critical performance issues found. Address them immediately to improve site performance.', 'wp-performance-debugger'),
                );
            }
        }

        return $recommendations;
    }

    /**
     * Download report
     *
     * @param array $scan_data Scan data
     * @param string $format Report format
     * @param array $before_data Before fix data
     */
    public function download_report($scan_data, $format = 'html', $before_data = null) {
        $content = $this->generate_report($scan_data, $format, $before_data);
        $filename = 'wp-performance-report-' . date('Y-m-d-H-i-s') . '.' . $format;

        $content_type = $this->get_content_type($format);
        header('Content-Type: ' . $content_type);
        header('Content-Disposition: inline; filename="' . $filename . '"');
        header('Content-Length: ' . strlen($content));

        echo $content;
        exit;
    }

    /**
     * Get content type for format
     *
     * @param string $format Report format
     * @return string Content type
     */
    private function get_content_type($format) {
        switch ($format) {
            case 'json':
                return 'application/json';
            case 'csv':
                return 'text/csv';
            case 'html':
            default:
                return 'text/html';
        }
    }
}