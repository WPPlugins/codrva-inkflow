<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<?php
/**
 * Codrva Inkflow Admin Dashboard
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

// Ensure database tables exist
if (!CodrvaInkflow_Database::tablesExist()) {
    CodrvaInkflow_Database::createTables();
}

// Get dashboard statistics with error handling
try {
    $stats = CodrvaInkflow_Database::getStats();
} catch (Exception $e) {
    $stats = array(
        'queue' => array('pending' => 0, 'completed' => 0, 'failed' => 0),
        'api_usage' => array('total_tokens' => 0, 'total_cost' => 0, 'this_month' => 0),
        'feeds' => array('active' => 0, 'inactive' => 0, 'error' => 0)
    );
}

// Load providers using the new provider registry
$providers = array();
$providerStatus = array();
try {
    $providerRegistry = CodrvaInkflow_ProviderRegistry::getInstance();
    $enabledProviders = $providerRegistry->getAvailableAIProviders();
    
    foreach ($enabledProviders as $key => $config) {
        $providers[$key] = array(
            'name' => ucfirst($key),
            'enabled' => $config['enabled'] ?? false,
            'priority' => $config['priority'] ?? 5
        );
    }
    
    // Get provider status indicators
    if (class_exists('CodrvaInkflow_Diagnostics')) {
        $providerStatus = CodrvaInkflow_Diagnostics::getProviderStatusIndicators();
    }
} catch (Exception $e) {
    $providers = array();
    
    // Debug: Check if settings exist at all
    $raw_settings = get_option('codrva_inkflow_settings', null);
    if ($raw_settings === null) {
    } else {
    }
}
?>

<div class="codrva-inkflow-admin">
    <!-- Header -->
    <div class="codrva-inkflow-header">
        <h1>
            <span class="dashicons dashicons-admin-generic"></span>
            <?php esc_html_e('Codrva Inkflow', 'codrva-inkflow'); ?>
        </h1>
        <p><?php esc_html_e('AI-powered content generation for WordPress', 'codrva-inkflow'); ?></p>
    </div>

    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/header-banner.php'; ?>

    <!-- Getting Started Row -->
    <div class="getting-started-row">
        <div class="codrva-inkflow-card">
            <div class="card-header">
                <h3><span class="dashicons dashicons-lightbulb"></span><?php esc_html_e('Getting Started', 'codrva-inkflow'); ?></h3>
            </div>
            
            <div class="getting-started-grid">
                <div class="getting-started-item">
                    <div class="step-number">1</div>
                    <div class="step-content">
                        <h4><?php esc_html_e('Configure AI Providers', 'codrva-inkflow'); ?></h4>
                        <p><?php esc_html_e('Add your API keys for OpenAI, Google Gemini, or Anthropic Claude.', 'codrva-inkflow'); ?></p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-settings')); ?>" class="step-link">
                            <?php esc_html_e('Go to Settings', 'codrva-inkflow'); ?> <span class="dashicons dashicons-arrow-right-alt"></span>
                        </a>
                    </div>
                </div>
                
                <div class="getting-started-item">
                    <div class="step-number">2</div>
                    <div class="step-content">
                        <h4><?php esc_html_e('Choose Your Mode', 'codrva-inkflow'); ?></h4>
                        <p><?php esc_html_e('Select Manual for full control, Feed for RSS monitoring, or Auto for scheduled publishing.', 'codrva-inkflow'); ?></p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-manual')); ?>" class="step-link">
                            <?php esc_html_e('Start Manual Generation', 'codrva-inkflow'); ?> <span class="dashicons dashicons-arrow-right-alt"></span>
                        </a>
                    </div>
                </div>
                
                <div class="getting-started-item">
                    <div class="step-number">3</div>
                    <div class="step-content">
                        <h4><?php esc_html_e('Optimize for SEO', 'codrva-inkflow'); ?></h4>
                        <p><?php esc_html_e('Enable LSI keywords and internal linking for better search engine optimization.', 'codrva-inkflow'); ?></p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-settings&tab=seo')); ?>" class="step-link">
                            <?php esc_html_e('SEO Settings', 'codrva-inkflow'); ?> <span class="dashicons dashicons-arrow-right-alt"></span>
                        </a>
                    </div>
                </div>
                
                <div class="getting-started-item">
                    <div class="step-number">4</div>
                    <div class="step-content">
                        <h4><?php esc_html_e('Monitor Performance', 'codrva-inkflow'); ?></h4>
                        <p><?php esc_html_e('Track API usage, costs, and content generation statistics.', 'codrva-inkflow'); ?></p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-logs')); ?>" class="step-link">
                            <?php esc_html_e('View Analytics', 'codrva-inkflow'); ?> <span class="dashicons dashicons-arrow-right-alt"></span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Stats Overview -->
    <div class="stats-row">
        <div class="codrva-inkflow-card">
            <div class="card-header">
                <h3><span class="dashicons dashicons-list-view"></span><?php esc_html_e('Content Queue', 'codrva-inkflow'); ?></h3>
            </div>
            <div class="simple-stats">
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html($stats['queue']['pending'] ?? 0); ?></span>
                    <span class="stat-label"><?php esc_html_e('Pending', 'codrva-inkflow'); ?></span>
                </div>
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html($stats['queue']['completed'] ?? 0); ?></span>
                    <span class="stat-label"><?php esc_html_e('Completed', 'codrva-inkflow'); ?></span>
                </div>
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html($stats['queue']['failed'] ?? 0); ?></span>
                    <span class="stat-label"><?php esc_html_e('Failed', 'codrva-inkflow'); ?></span>
                </div>
            </div>
            <div class="card-actions">
                <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-manual')); ?>" class="button button-primary">
                    <?php esc_html_e('Generate Content', 'codrva-inkflow'); ?>
                </a>
            </div>
        </div>

        <div class="codrva-inkflow-card">
            <div class="card-header">
                <h3><span class="dashicons dashicons-cloud"></span><?php esc_html_e('API Usage', 'codrva-inkflow'); ?></h3>
            </div>
            <div class="simple-stats">
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html(number_format($stats['api_usage']['total_tokens'] ?? 0)); ?></span>
                    <span class="stat-label"><?php esc_html_e('Total Tokens', 'codrva-inkflow'); ?></span>
                </div>
                <div class="simple-stat">
                    <span class="stat-number">$<?php echo esc_html(number_format($stats['api_usage']['total_cost'] ?? 0, 2)); ?></span>
                    <span class="stat-label"><?php esc_html_e('Total Cost', 'codrva-inkflow'); ?></span>
                </div>
                <div class="simple-stat">
                    <span class="stat-number">$<?php echo esc_html(number_format($stats['api_usage']['this_month'] ?? 0, 2)); ?></span>
                    <span class="stat-label"><?php esc_html_e('This Month', 'codrva-inkflow'); ?></span>
                </div>
            </div>
            <div class="card-actions">
                <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-settings')); ?>" class="button button-primary">
                    <?php esc_html_e('Manage APIs', 'codrva-inkflow'); ?>
                </a>
            </div>
        </div>

        <div class="codrva-inkflow-card">
            <div class="card-header">
                <h3><span class="dashicons dashicons-rss"></span><?php esc_html_e('RSS Feeds', 'codrva-inkflow'); ?></h3>
            </div>
            <div class="simple-stats">
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html($stats['feeds']['active'] ?? 0); ?></span>
                    <span class="stat-label"><?php esc_html_e('Active', 'codrva-inkflow'); ?></span>
                </div>
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html($stats['feeds']['inactive'] ?? 0); ?></span>
                    <span class="stat-label"><?php esc_html_e('Inactive', 'codrva-inkflow'); ?></span>
                </div>
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html($stats['feeds']['error'] ?? 0); ?></span>
                    <span class="stat-label"><?php esc_html_e('Errors', 'codrva-inkflow'); ?></span>
                </div>
            </div>
            <div class="card-actions">
                <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-feeds')); ?>" class="button">
                    <?php esc_html_e('Manage Feeds', 'codrva-inkflow'); ?>
                </a>
            </div>
        </div>

        <div class="codrva-inkflow-card">
            <div class="card-header">
                <h3><span class="dashicons dashicons-admin-post"></span><?php esc_html_e('Blog Generated', 'codrva-inkflow'); ?></h3>
            </div>
            <div class="simple-stats">
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html($stats['blog_generated']['published'] ?? 0); ?></span>
                    <span class="stat-label"><?php esc_html_e('Published', 'codrva-inkflow'); ?></span>
                </div>
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html($stats['blog_generated']['drafts'] ?? 0); ?></span>
                    <span class="stat-label"><?php esc_html_e('Drafts', 'codrva-inkflow'); ?></span>
                </div>
                <div class="simple-stat">
                    <span class="stat-number"><?php echo esc_html($stats['blog_generated']['images'] ?? 0); ?></span>
                    <span class="stat-label"><?php esc_html_e('Images', 'codrva-inkflow'); ?></span>
                </div>
            </div>
            <div class="card-actions">
                <a href="<?php echo esc_url(admin_url('edit.php?meta_key=_codrva_inkflow_generated&meta_value=1')); ?>" class="button button-primary">
                    <?php esc_html_e('View Generated Posts', 'codrva-inkflow'); ?>
                </a>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="codrva-inkflow-two-column">
        <div class="codrva-inkflow-main-content">
            <div class="codrva-inkflow-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-admin-tools"></span><?php esc_html_e('Quick Actions', 'codrva-inkflow'); ?></h3>
                </div>
                
                <div class="action-grid">
                <div class="action-item action-manual">
                    <div class="action-content">
                        <div class="action-icon">
                            <span class="dashicons dashicons-edit"></span>
                        </div>
                        <h3><?php esc_html_e('Manual Generation', 'codrva-inkflow'); ?></h3>
                        <p><?php esc_html_e('Create content manually with full control over parameters and preview before publishing.', 'codrva-inkflow'); ?></p>
                        <div class="action-features">
                            <span class="feature-tag">
                                <span class="dashicons dashicons-yes"></span>
                                <?php esc_html_e('Full Control', 'codrva-inkflow'); ?>
                            </span>
                            <span class="feature-tag">
                                <span class="dashicons dashicons-visibility"></span>
                                <?php esc_html_e('Preview', 'codrva-inkflow'); ?>
                            </span>
                        </div>
                    </div>
                    <div class="action-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-manual')); ?>" class="button button-primary">
                            <?php esc_html_e('Start Manual Generation', 'codrva-inkflow'); ?>
                        </a>
                    </div>
                </div>

                <div class="action-item action-feed">
                    <div class="action-content">
                        <div class="action-icon">
                            <span class="dashicons dashicons-rss"></span>
                        </div>
                        <h3><?php esc_html_e('Feed Processing', 'codrva-inkflow'); ?></h3>
                        <p><?php esc_html_e('Monitor RSS feeds and automatically rewrite content into unique blog posts.', 'codrva-inkflow'); ?></p>
                        <div class="action-features">
                            <span class="feature-tag">
                                <span class="dashicons dashicons-update"></span>
                                <?php esc_html_e('Auto Monitor', 'codrva-inkflow'); ?>
                            </span>
                            <span class="feature-tag">
                                <span class="dashicons dashicons-admin-customizer"></span>
                                <?php esc_html_e('Rewrite', 'codrva-inkflow'); ?>
                            </span>
                        </div>
                    </div>
                    <div class="action-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-feeds')); ?>" class="button button-primary">
                            <?php esc_html_e('Manage Feeds', 'codrva-inkflow'); ?>
                        </a>
                    </div>
                </div>

                <div class="action-item action-auto">
                    <div class="action-content">
                        <div class="action-icon">
                            <span class="dashicons dashicons-clock"></span>
                        </div>
                        <h3><?php esc_html_e('Auto Posting', 'codrva-inkflow'); ?></h3>
                        <p><?php esc_html_e('Set up fully automated content generation and publishing on schedules.', 'codrva-inkflow'); ?></p>
                        <div class="action-features">
                            <span class="feature-tag">
                                <span class="dashicons dashicons-calendar-alt"></span>
                                <?php esc_html_e('Scheduled', 'codrva-inkflow'); ?>
                            </span>
                            <span class="feature-tag">
                                <span class="dashicons dashicons-admin-generic"></span>
                                <?php esc_html_e('Automated', 'codrva-inkflow'); ?>
                            </span>
                        </div>
                    </div>
                    <div class="action-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-auto')); ?>" class="button button-primary">
                            <?php esc_html_e('Configure Auto Posting', 'codrva-inkflow'); ?>
                        </a>
                    </div>
                </div>

                <div class="action-item action-settings">
                    <div class="action-content">
                        <div class="action-icon">
                            <span class="dashicons dashicons-admin-settings"></span>
                        </div>
                        <h3><?php esc_html_e('Settings & Configuration', 'codrva-inkflow'); ?></h3>
                        <p><?php esc_html_e('Configure AI providers, SEO settings, security options, and performance parameters.', 'codrva-inkflow'); ?></p>
                        <div class="action-features">
                            <span class="feature-tag">
                                <span class="dashicons dashicons-admin-network"></span>
                                <?php esc_html_e('AI Setup', 'codrva-inkflow'); ?>
                            </span>
                            <span class="feature-tag">
                                <span class="dashicons dashicons-search"></span>
                                <?php esc_html_e('SEO', 'codrva-inkflow'); ?>
                            </span>
                        </div>
                    </div>
                    <div class="action-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-settings')); ?>" class="button button-primary">
                            <?php esc_html_e('Open Settings', 'codrva-inkflow'); ?>
                        </a>
                    </div>
                </div>
            </div>
            </div>
        </div>

        <div class="codrva-inkflow-sidebar">
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-admin-network"></span><?php esc_html_e('AI Providers', 'codrva-inkflow'); ?></h3>
                </div>
                
                <?php if (empty($providers)): ?>
                    <div class="empty-state">
                        <div class="empty-icon">
                            <span class="dashicons dashicons-admin-network"></span>
                        </div>
                        <p><?php esc_html_e('No AI providers configured', 'codrva-inkflow'); ?></p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-settings')); ?>" class="button button-primary">
                            <?php esc_html_e('Configure Providers', 'codrva-inkflow'); ?>
                        </a>
                    </div>
                <?php else: ?>
                    <div class="provider-list">
                        <?php foreach ($providers as $key => $provider): 
                            $status = $providerStatus[$key] ?? null;
                            $statusClass = 'inactive';
                            $statusText = __('Inactive', 'codrva-inkflow');
                            $statusIcon = 'dashicons-admin-network';
                            
                            if ($status) {
                                switch ($status['status']) {
                                    case 'active':
                                        $statusClass = 'active';
                                        $statusText = __('Active', 'codrva-inkflow');
                                        $statusIcon = 'dashicons-yes-alt';
                                        break;
                                    case 'error':
                                        $statusClass = 'error';
                                        $statusText = __('Error', 'codrva-inkflow');
                                        $statusIcon = 'dashicons-warning';
                                        break;
                                    case 'warning':
                                        $statusClass = 'warning';
                                        $statusText = __('Warning', 'codrva-inkflow');
                                        $statusIcon = 'dashicons-info';
                                        break;
                                }
                            }
                        ?>
                            <div class="provider-item <?php echo ($provider['enabled'] ?? false) ? 'enabled' : 'disabled'; ?>" 
                                 title="<?php echo esc_attr($status['message'] ?? ''); ?>">
                                <div class="provider-icon">
                                    <span class="dashicons <?php echo esc_attr($statusIcon); ?>"></span>
                                </div>
                                <div class="provider-info">
                                    <span class="provider-name"><?php echo esc_html($provider['name'] ?? 'Unknown'); ?></span>
                                    <span class="provider-priority"><?php esc_html_e('Priority:', 'codrva-inkflow'); ?> <?php echo esc_html($provider['priority'] ?? 0); ?></span>
                                    <?php if ($status && $status['error_count'] > 0): ?>
                                        <span class="provider-errors"><?php echo sprintf(
                                            /* translators: %d: number of errors */
                                            esc_html__('Errors: %d', 'codrva-inkflow'), 
                                            esc_html($status['error_count'])
                                        ); ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="provider-status">
                                    <span class="codrva-inkflow-status <?php echo esc_attr($statusClass); ?>">
                                        <?php echo esc_html($statusText); ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="card-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-settings')); ?>" class="button">
                            <?php esc_html_e('Manage Providers', 'codrva-inkflow'); ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>
            
            <div class="sidebar-card">
                <div class="card-header" style="padding:15px 20px;">
                    <h3><span class="dashicons dashicons-clock"></span><?php esc_html_e('Recent Activity', 'codrva-inkflow'); ?></h3>
                    <div class="header-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=codrva-inkflow-logs')); ?>" class="view-all-link" style="font-size:12px;"><?php esc_html_e('View Logs', 'codrva-inkflow'); ?></a>
                    </div>
                </div>
                
                <div class="recent-logs" style="padding:10px 20px 20px;">
                    <?php
                    $mixedActivities = array();

                    // Get recent generated blogs
                    if (class_exists('CodrvaInkflow_Database') && method_exists('CodrvaInkflow_Database', 'getRecentGeneratedPosts')) {
                        $recentPosts = CodrvaInkflow_Database::getRecentGeneratedPosts(5);
                        if (!empty($recentPosts)) {
                            foreach ($recentPosts as $postData) {
                                $ts = strtotime($postData['post_date']);
                                $providerText = !empty($postData['ai_provider']) ? ucfirst(sanitize_text_field($postData['ai_provider'])) : __('Auto', 'codrva-inkflow');
                                $statusText = !empty($postData['post_status']) ? ucfirst(sanitize_text_field($postData['post_status'])) : __('Draft', 'codrva-inkflow');
                                $mixedActivities[] = array(
                                    'timestamp' => $ts,
                                    'display_time' => date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ts),
                                    'title' => !empty($postData['post_title']) ? $postData['post_title'] : __('(No Title)', 'codrva-inkflow'),
                                    'desc' => $providerText . ' • ' . $statusText,
                                    'url' => get_edit_post_link($postData['ID']),
                                    'icon' => 'dashicons-admin-post',
                                    'status_dot' => $postData['post_status'] === 'publish' ? 'success' : 'info'
                                );
                            }
                        }
                    }

                    // Get recent logs
                    if (class_exists('CodrvaInkflow_Logger')) {
                        $recentLogs = CodrvaInkflow_Logger::getRecentLogs(15);
                        if (!empty($recentLogs)) {
                            foreach ($recentLogs as $log) {
                                $logMsg = is_array($log) ? ($log['message'] ?? ($log['raw'] ?? '')) : (string)$log;
                                
                                // Ignore unhelpful or verbose internal logs to keep the feed clean
                                $lowerMsg = strtolower($logMsg);
                                if (strpos($lowerMsg, 'enabled ai providers') !== false || 
                                    strpos($lowerMsg, 'processing provider') !== false || 
                                    strpos($lowerMsg, 'providers loaded') !== false) {
                                    continue;
                                }

                                $logTimeString = is_array($log) ? ($log['timestamp'] ?? '') : '';
                                $ts = !empty($logTimeString) ? strtotime($logTimeString) : time();
                                $mixedActivities[] = array(
                                    'timestamp' => $ts,
                                    'display_time' => !empty($logTimeString) ? date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $ts) : gmdate('M j, g:i A'),
                                    'title' => $logMsg,
                                    'desc' => __('System Event', 'codrva-inkflow'),
                                    'url' => admin_url('admin.php?page=codrva-inkflow-logs'),
                                    'icon' => 'dashicons-admin-generic',
                                    'status_dot' => 'neutral'
                                );
                            }
                        }
                    }

                    // Sort combined activities
                    usort($mixedActivities, function($a, $b) {
                        return $b['timestamp'] - $a['timestamp'];
                    });

                    // Limit to top 6
                    $mixedActivities = array_slice($mixedActivities, 0, 6);

                    if (!empty($mixedActivities)):
                    ?>
                        <div class="activity-list" style="gap:10px;">
                            <?php foreach ($mixedActivities as $activity): ?>
                                <div class="activity-item" style="padding:10px; background:#f8f9fa; border-radius:6px; border:1px solid #e2e8f0; margin-bottom:0;">
                                    <div class="activity-icon" style="background:none; border:none; padding:0; height:auto; width:auto; margin-right:12px; color:#64748b;">
                                        <span class="dashicons <?php echo esc_attr($activity['icon']); ?>"></span>
                                    </div>
                                    <div class="activity-content">
                                        <span class="activity-text" style="font-size:13px; margin-bottom:2px; line-height:1.4;">
                                            <?php if ($activity['url']): ?>
                                                <a href="<?php echo esc_url($activity['url']); ?>" style="text-decoration:none; font-weight:600; color:#1d2327;">
                                                    <?php echo esc_html($activity['title']); ?>
                                                </a>
                                            <?php else: ?>
                                                <strong style="color:#1d2327;"><?php echo esc_html($activity['title']); ?></strong>
                                            <?php endif; ?>
                                        </span>
                                        <span class="activity-time" style="font-size:11px;">
                                            <?php echo esc_html($activity['display_time'] . ' • ' . $activity['desc']); ?>
                                        </span>
                                    </div>
                                    <div class="activity-status" style="margin-left:auto;">
                                        <span class="status-dot <?php echo esc_attr($activity['status_dot']); ?>"></span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="empty-state" style="padding:20px 0;">
                            <div class="empty-icon">
                                <span class="dashicons dashicons-clock"></span>
                            </div>
                            <p style="margin-bottom:4px; font-size:14px;"><?php esc_html_e('No recent activity', 'codrva-inkflow'); ?></p>
                            <small style="font-size:12px;"><?php esc_html_e('Events and generated blogs will appear here', 'codrva-inkflow'); ?></small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/footer-card.php'; ?>
</div>