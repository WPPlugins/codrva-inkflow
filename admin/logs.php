<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<?php
/**
 * Codrva Inkflow Logs Viewer
 * 
 * @package CodrvaAIBlog
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}


// Check user permissions
if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
    $message = 'You do not have sufficient permissions to access this page.';
    wp_die( esc_html( $message ) );
}

// Handle clear logs action — $_GET['cleared'] is a flag with no value, just presence check
$cleared = isset( $_GET['cleared'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only flag, no state change

if (isset($_POST['clear_logs'])) {
    if (isset($_POST['codrva_inkflow_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['codrva_inkflow_nonce'])), 'codrva_inkflow_nonce')) {
        CodrvaInkflow_Logger::clearLogs();
        $cleared = true;
    }
}

// Show cleared notice
if ($cleared) {
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Logs cleared successfully.', 'codrva-inkflow') . '</p></div>';
}

// Get recent logs — absint ensures safe integer, no nonce needed for read-only display param
$logLines   = isset( $_GET['lines'] ) ? absint( $_GET['lines'] ) : 100; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display parameter
$logLines   = max( 10, min( 1000, $logLines ) ); // Clamp to a safe range
$recentLogs = CodrvaInkflow_Logger::getRecentLogs($logLines);
$logFileSize = CodrvaInkflow_Logger::getLogFileSize();
?>

<div class="codrva-inkflow-admin">
    <div class="codrva-inkflow-header">
        <h1>
            <span class="dashicons dashicons-admin-tools"></span>
            <?php esc_html_e('System Logs', 'codrva-inkflow'); ?>
        </h1>
        <p><?php esc_html_e('Monitor plugin activity, debug issues, and track system performance.', 'codrva-inkflow'); ?></p>
    </div>

    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/header-banner.php'; ?>

    <!-- Log Controls Card -->
    <div class="codrva-inkflow-card log-controls-card">
        <div class="card-header">
            <h3><span class="dashicons dashicons-admin-settings"></span><?php esc_html_e('Log Controls', 'codrva-inkflow'); ?></h3>
            <div class="header-actions">
                <div class="log-status">
                    <span class="live-pulse-dot"></span>
                    <span class="status-text"><?php esc_html_e('Live Monitoring', 'codrva-inkflow'); ?></span>
                </div>
                <button type="button" class="card-toggle-btn" data-target="log-controls-content">
                    <span class="dashicons dashicons-arrow-up-alt2"></span>
                </button>
            </div>
        </div>
        
        <div class="log-controls-content" id="log-controls-content">
            <div class="controls-row">
                <div class="control-group">
                    <label for="lines" class="control-label">
                        <span class="dashicons dashicons-visibility"></span>
                        <?php esc_html_e('Show:', 'codrva-inkflow'); ?>
                    </label>
                    <form method="get" class="inline-form">
                        <input type="hidden" name="page" value="codrva-inkflow-logs">
                        <select name="lines" id="lines" class="modern-select" onchange="this.form.submit()">
                            <option value="50" <?php selected($logLines, 50); ?>>50 lines</option>
                            <option value="100" <?php selected($logLines, 100); ?>>100 lines</option>
                            <option value="250" <?php selected($logLines, 250); ?>>250 lines</option>
                            <option value="500" <?php selected($logLines, 500); ?>>500 lines</option>
                        </select>
                    </form>
                </div>
                
                <div class="control-group">
                    <label for="filter-level" class="control-label">
                        <span class="dashicons dashicons-filter"></span>
                        <?php esc_html_e('Level:', 'codrva-inkflow'); ?>
                    </label>
                    <select id="filter-level" class="modern-select">
                        <option value=""><?php esc_html_e('All levels', 'codrva-inkflow'); ?></option>
                        <option value="ERROR"><?php esc_html_e('Error', 'codrva-inkflow'); ?></option>
                        <option value="WARNING"><?php esc_html_e('Warning', 'codrva-inkflow'); ?></option>
                        <option value="INFO"><?php esc_html_e('Info', 'codrva-inkflow'); ?></option>
                        <option value="DEBUG"><?php esc_html_e('Debug', 'codrva-inkflow'); ?></option>
                    </select>
                </div>
                
                <div class="control-group search-group">
                    <label for="filter-search" class="control-label">
                        <span class="dashicons dashicons-search"></span>
                        <?php esc_html_e('Search:', 'codrva-inkflow'); ?>
                    </label>
                    <input type="text" id="filter-search" class="modern-input" placeholder="<?php esc_html_e('Search logs...', 'codrva-inkflow'); ?>">
                </div>
            </div>
            
            <div class="action-buttons">
                <button type="button" id="refresh-logs" class="modern-button refresh-btn">
                    <span class="dashicons dashicons-update"></span>
                    <?php esc_html_e('Refresh', 'codrva-inkflow'); ?>
                </button>
                
                <button type="button" id="download-logs" class="modern-button download-btn">
                    <span class="dashicons dashicons-download"></span>
                    <?php esc_html_e('Download', 'codrva-inkflow'); ?>
                </button>
                
                <form method="post" class="inline-form">
                    <?php wp_nonce_field('codrva_inkflow_nonce', 'codrva_inkflow_nonce'); ?>
                    <button type="submit" name="clear_logs" class="modern-button danger-btn" 
                            onclick="return confirm('<?php esc_html_e('Are you sure you want to clear all logs?', 'codrva-inkflow'); ?>')">
                        <span class="dashicons dashicons-trash"></span>
                        <?php esc_html_e('Clear Logs', 'codrva-inkflow'); ?>
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="codrva-inkflow-two-column">
        <div class="codrva-inkflow-main-content">

            <div class="codrva-inkflow-card log-viewer-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-media-text"></span><?php esc_html_e('Log Entries', 'codrva-inkflow'); ?></h3>
                    <div class="header-actions">
                        <div class="log-count">
                        <span class="count-badge"><?php echo count($recentLogs); ?></span>
                        <span class="count-label"><?php esc_html_e('entries', 'codrva-inkflow'); ?></span>
                        </div>
                        <button type="button" class="card-toggle-btn" data-target="log-entries-content">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    </div>
                </div>
                
                <div class="codrva-inkflow-log-viewer" id="log-entries-content">
                    <?php if (!empty($recentLogs)): ?>
                        <?php foreach ($recentLogs as $index => $log): ?>
                            <?php if (is_array($log)): ?>
                                <?php
                                $logClass = 'log-level-' . strtolower($log['level']);
                                $logIcon = 'dashicons-info-outline'; // Default
                                switch (strtoupper($log['level'])) {
                                    case 'ERROR': $logIcon = 'dashicons-dismiss'; break;
                                    case 'WARNING': $logIcon = 'dashicons-warning'; break;
                                    case 'DEBUG': $logIcon = 'dashicons-admin-tools'; break;
                                }
                                ?>
                                <div class="modern-log-entry <?php echo esc_attr($logClass); ?>" data-level="<?php echo esc_attr($log['level']); ?>" data-index="<?php echo esc_attr($index); ?>">
                                    <div class="log-entry-header">
                                        <div class="log-level-indicator">
                                            <span class="dashicons <?php echo esc_attr($logIcon); ?>"></span>
                                            <span class="level-text"><?php echo esc_html($log['level']); ?></span>
                                        </div>
                                        <div class="log-timestamp">
                                            <span class="dashicons dashicons-clock"></span>
                                            <?php echo esc_html($log['timestamp']); ?>
                                        </div>
                                        <div class="log-actions">
                                            <button type="button" class="log-expand-btn" title="<?php esc_html_e('Expand/Collapse', 'codrva-inkflow'); ?>">
                                                <span class="dashicons dashicons-arrow-down-alt2"></span>
                                            </button>
                                        </div>
                                    </div>
                                    <div class="log-entry-content">
                                        <div class="log-message">
                                            <?php echo esc_html($log['message']); ?>
                                        </div>
                                        <?php if (!empty($log['context'])): ?>
                                            <div class="log-context" style="display: none;">
                                                <strong><?php esc_html_e('Context:', 'codrva-inkflow'); ?></strong>
                                                <pre><?php echo esc_html(json_encode($log['context'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)); ?></pre>
                                            </div>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="modern-log-entry log-level-unknown">
                                    <div class="log-entry-header">
                                        <div class="log-level-indicator">
                                            <span class="dashicons dashicons-editor-help"></span>
                                            <span class="level-text">UNKNOWN</span>
                                        </div>
                                    </div>
                                    <div class="log-entry-content">
                                        <div class="log-message">
                                            <?php echo esc_html($log); // Display raw line if parsing failed ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <div class="empty-logs-state">
                            <div class="empty-icon">
                                <span class="dashicons dashicons-media-text"></span>
                            </div>
                            <h4><?php esc_html_e('No Log Entries', 'codrva-inkflow'); ?></h4>
                            <p><?php esc_html_e('No log entries found. System activity will appear here once the plugin starts generating content.', 'codrva-inkflow'); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="codrva-inkflow-sidebar">
            <!-- Log Statistics Card -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-chart-bar"></span><?php esc_html_e('Log Statistics', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="log-statistics-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="modern-stats-grid" id="log-statistics-content">
                    <div class="stat-card file-size">
                        <div class="stat-icon">
                            <span class="dashicons dashicons-media-default"></span>
                        </div>
                        <div class="stat-content">
                            <div class="stat-value"><?php echo esc_html(CodrvaInkflow_Helpers::formatFileSize($logFileSize)); ?></div>
                            <div class="stat-label"><?php esc_html_e('File Size', 'codrva-inkflow'); ?></div>
                        </div>
                    </div>
                    
                    <div class="stat-card total-entries">
                        <div class="stat-icon">
                            <span class="dashicons dashicons-list-view"></span>
                        </div>
                        <div class="stat-content">
                            <div class="stat-value"><?php echo count($recentLogs); ?></div>
                            <div class="stat-label"><?php esc_html_e('Total Entries', 'codrva-inkflow'); ?></div>
                        </div>
                    </div>
                    
                    <div class="stat-card error-count">
                        <div class="stat-icon error">
                            <span class="dashicons dashicons-dismiss"></span>
                        </div>
                        <div class="stat-content">
                            <div class="stat-value">
                                <?php echo count(array_filter($recentLogs, function($log) { return is_array($log) && $log['level'] === 'ERROR'; })); ?>
                            </div>
                            <div class="stat-label"><?php esc_html_e('Errors', 'codrva-inkflow'); ?></div>
                        </div>
                    </div>
                    
                    <div class="stat-card warning-count">
                        <div class="stat-icon warning">
                            <span class="dashicons dashicons-warning"></span>
                        </div>
                        <div class="stat-content">
                            <div class="stat-value">
                                <?php echo count(array_filter($recentLogs, function($log) { return is_array($log) && $log['level'] === 'WARNING'; })); ?>
                            </div>
                            <div class="stat-label"><?php esc_html_e('Warnings', 'codrva-inkflow'); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Log Levels Guide -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-info"></span><?php esc_html_e('Log Levels', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="log-levels-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="modern-level-guide" id="log-levels-content">
                    <div class="level-item error">
                        <div class="level-indicator">
                            <span class="dashicons dashicons-dismiss"></span>
                        </div>
                        <div class="level-content">
                            <strong><?php esc_html_e('ERROR', 'codrva-inkflow'); ?></strong>
                            <p><?php esc_html_e('Critical issues requiring immediate attention', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                    
                    <div class="level-item warning">
                        <div class="level-indicator">
                            <span class="dashicons dashicons-warning"></span>
                        </div>
                        <div class="level-content">
                            <strong><?php esc_html_e('WARNING', 'codrva-inkflow'); ?></strong>
                            <p><?php esc_html_e('Potential issues that should be monitored', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                    
                    <div class="level-item info">
                        <div class="level-indicator">
                            <span class="dashicons dashicons-info-outline"></span>
                        </div>
                        <div class="level-content">
                            <strong><?php esc_html_e('INFO', 'codrva-inkflow'); ?></strong>
                            <p><?php esc_html_e('General system activity information', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                    
                    <div class="level-item debug">
                        <div class="level-indicator">
                            <span class="dashicons dashicons-admin-tools"></span>
                        </div>
                        <div class="level-content">
                            <strong><?php esc_html_e('DEBUG', 'codrva-inkflow'); ?></strong>
                            <p><?php esc_html_e('Detailed troubleshooting information', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Troubleshooting Guide -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-sos"></span><?php esc_html_e('Common Issues', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="common-issues-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="troubleshooting-guide" id="common-issues-content">
                    <div class="issue-item">
                        <div class="issue-icon">
                            <span class="dashicons dashicons-admin-network"></span>
                        </div>
                        <div class="issue-content">
                            <strong><?php esc_html_e('API Connection Failed', 'codrva-inkflow'); ?></strong>
                            <p><?php esc_html_e('Verify API keys and check internet connectivity', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                    
                    <div class="issue-item">
                        <div class="issue-icon">
                            <span class="dashicons dashicons-performance"></span>
                        </div>
                        <div class="issue-content">
                            <strong><?php esc_html_e('Memory Limit Exceeded', 'codrva-inkflow'); ?></strong>
                            <p><?php esc_html_e('Increase PHP memory limit to 512MB+', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                    
                    <div class="issue-item">
                        <div class="issue-icon">
                            <span class="dashicons dashicons-clock"></span>
                        </div>
                        <div class="issue-content">
                            <strong><?php esc_html_e('Cron Job Issues', 'codrva-inkflow'); ?></strong>
                            <p><?php esc_html_e('Check WordPress cron or setup server cron', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Export Options -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-download"></span><?php esc_html_e('Export Options', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="export-options-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="export-options" id="export-options-content">
                    <button type="button" class="modern-button export-btn" data-format="txt">
                        <span class="dashicons dashicons-media-text"></span>
                        <?php esc_html_e('Export as TXT', 'codrva-inkflow'); ?>
                    </button>
                    <button type="button" class="modern-button export-btn" data-format="csv">
                        <span class="dashicons dashicons-media-spreadsheet"></span>
                        <?php esc_html_e('Export as CSV', 'codrva-inkflow'); ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/footer-card.php'; ?>
</div>
