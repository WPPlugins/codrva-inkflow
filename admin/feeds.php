<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<?php
/**
 * Codrva Inkflow Feed Generator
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

// Get all feed sources
try {
    $feedSources = CodrvaInkflow_Database::getFeedSources();
} catch (Exception $e) {
    $feedSources = array();
}

// Get current settings
$feedSettings = get_option('codrva_inkflow_feed_settings', array(
    'check_frequency' => '30min',
    'max_posts_per_feed' => 3,
    'enable_duplicate_detection' => true,
    'auto_categorize' => true,
    'post_status' => 'draft',
    'default_category' => 1,
    'generate_featured_images' => true,
    'generate_inline_images' => false,
    'feed_image_style' => 'photorealistic',
    'feed_image_provider' => 'auto',
    'feed_inline_image_count' => 1
));

$max_feeds = 999;
?>

<div class="codrva-inkflow-admin">
    <div class="codrva-inkflow-header">
        <h1>
            <span class="dashicons dashicons-rss"></span>
            <?php esc_html_e('Feed Generator', 'codrva-inkflow'); ?>
        </h1>
        <p><?php esc_html_e('Monitor RSS feeds and automatically rewrite content into unique blog posts.', 'codrva-inkflow'); ?><br><?php esc_html_e('Transform external content into unique, SEO-optimized articles for your website.', 'codrva-inkflow'); ?></p>
    </div>

    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/header-banner.php'; ?>

    <!-- Feed Statistics Overview -->
    <div class="codrva-inkflow-card status-overview-card">
        <div class="status-overview-content">
            <div class="status-indicator <?php echo !empty($feedSources) ? 'active' : 'inactive'; ?>">
                <span class="dashicons <?php echo !empty($feedSources) ? 'dashicons-rss' : 'dashicons-warning'; ?>"></span>
            </div>
            <div class="status-info">
                <h3><?php echo !empty($feedSources) ? esc_html__('Feed Monitoring Active', 'codrva-inkflow') : esc_html__('No Feeds Configured', 'codrva-inkflow'); ?></h3>
                <p><?php echo !empty($feedSources) ? esc_html__('System is monitoring RSS feeds for new content', 'codrva-inkflow') : esc_html__('Add RSS feeds to start monitoring external content', 'codrva-inkflow'); ?></p>
            </div>
            <div class="status-stats">
                <div class="stat-item">
                    <span class="stat-number"><?php echo count($feedSources); ?></span>
                    <span class="stat-label"><?php esc_html_e('Total Feeds', 'codrva-inkflow'); ?></span>
                </div>
                <div class="stat-item">
                    <span class="stat-number"><?php echo count(array_filter($feedSources, function($f) { return $f['status'] === 'active'; })); ?></span>
                    <span class="stat-label"><?php esc_html_e('Active', 'codrva-inkflow'); ?></span>
                </div>
                <div class="stat-item">
                    <span class="stat-number"><?php echo count(array_filter($feedSources, function($f) { return $f['status'] === 'error'; })); ?></span>
                    <span class="stat-label"><?php esc_html_e('Errors', 'codrva-inkflow'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="codrva-inkflow-two-column">
        <div class="codrva-inkflow-main-content">
            <form method="post" class="codrva-inkflow-form">
                <?php wp_nonce_field('codrva_inkflow_nonce', 'codrva_inkflow_nonce'); ?>
                
                <!-- Add New Feed Card -->
                <div class="codrva-inkflow-card add-feed-card">
                    <div class="card-header modern-header">
                        <div class="header-content">
                            <div class="header-icon">
                                <span class="dashicons dashicons-plus-alt"></span>
                            </div>
                            <div class="header-text">
                                <h3><?php esc_html_e('Add New Feed Source', 'codrva-inkflow'); ?></h3>
                                <p><?php esc_html_e('Monitor RSS feeds and transform content into unique blog posts', 'codrva-inkflow'); ?></p>
                            </div>
                        </div>
                        <div class="header-actions">
                            <div class="feed-limit-indicator">
                                <span class="limit-icon dashicons dashicons-rss"></span>
                                <span class="limit-text"><?php echo count($feedSources); ?>/<?php esc_html_e('Unlimited', 'codrva-inkflow'); ?> <?php esc_html_e('feeds', 'codrva-inkflow'); ?></span>
                            </div>
                            <button type="button" class="card-toggle-btn" data-target="add-feed-card">
                                <span class="dashicons dashicons-arrow-up-alt2"></span>
                            </button>
                        </div>
                    </div>
                    
                    <div class="card-content" id="add-feed-card">
                        <div class="add-feed-section">
                            <div class="feed-input-container">
                                <div class="input-group">
                                    <div class="input-with-icon">
                                        <span class="dashicons dashicons-rss"></span>
                                        <input type="url" id="feed_url" name="feed_url" 
                                               placeholder="<?php esc_html_e('Enter RSS feed URL (e.g., https://example.com/feed)', 'codrva-inkflow'); ?>"
                                               class="feed-url-input">
                                    </div>
                                    <div class="feed-actions">
                                        <button type="button" id="test-feed-btn" class="codrva-inkflow-btn secondary" <?php echo count($feedSources) >= $max_feeds ? 'disabled' : ''; ?>>
                                            <span class="dashicons dashicons-admin-tools"></span>
                                            <?php esc_html_e('Test Feed', 'codrva-inkflow'); ?>
                                        </button>
                                        <button type="button" id="add-feed-btn" class="codrva-inkflow-btn primary" <?php echo count($feedSources) >= $max_feeds ? 'disabled' : ''; ?>>
                                            <span class="dashicons dashicons-plus-alt"></span>
                                            <?php esc_html_e('Add Feed', 'codrva-inkflow'); ?>
                                        </button>
                                    </div>
                                </div>
                                <div class="feed-help">
                                    <div class="help-content">
                                        <div class="help-icon">
                                            <span class="dashicons dashicons-info"></span>
                                        </div>
                                        <div class="help-text">
                                            <strong><?php esc_html_e('How it works:', 'codrva-inkflow'); ?></strong>
                                            <span><?php esc_html_e('Enter an RSS feed URL to monitor. The system will automatically check for new content and rewrite it into unique blog posts.', 'codrva-inkflow'); ?></span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Existing Feed Sources Card -->
                <div class="codrva-inkflow-card">
                    <div class="card-header">
                        <h3><span class="dashicons dashicons-list-view"></span><?php esc_html_e('Feed Sources', 'codrva-inkflow'); ?></h3>
                        <div class="header-actions">
                            <div class="bulk-actions">
                                <button type="button" class="codrva-inkflow-btn secondary small" id="refresh-all-feeds">
                                    <span class="dashicons dashicons-update"></span>
                                    <?php esc_html_e('Refresh All', 'codrva-inkflow'); ?>
                                </button>
                            </div>
                            <button type="button" class="card-toggle-btn" data-target="feed-sources-content">
                                <span class="dashicons dashicons-arrow-up-alt2"></span>
                            </button>
                        </div>
                    </div>
                    
                    <div class="card-content" id="feed-sources-content">
                        <?php if (!empty($feedSources)): ?>
                            <div class="feed-sources-grid">
                                <?php foreach ($feedSources as $feed): ?>
                                    <div class="feed-source-card">
                                        <div class="feed-header">
                                            <div class="feed-info">
                                                <div class="feed-title">
                                                    <strong><?php echo esc_html(($feed['feed_title'] ?? '') ?: 'Unknown Feed'); ?></strong>
                                                    <span class="codrva-inkflow-status <?php echo esc_attr($feed['status'] ?? 'unknown'); ?>">
                                                        <?php echo esc_html(ucfirst($feed['status'] ?? 'unknown')); ?>
                                                    </span>
                                                </div>
                                                <div class="feed-url">
                                                    <a href="<?php echo esc_url($feed['feed_url'] ?? '#'); ?>" target="_blank">
                                                        <?php echo esc_html(CodrvaInkflow_Helpers::truncateText($feed['feed_url'] ?? 'Unknown URL', 60)); ?>
                                                    </a>
                                                </div>
                                            </div>
                                            <div class="feed-actions-menu">
                                                <button type="button" class="feed-menu-toggle">
                                                    <span class="dashicons dashicons-ellipsis"></span>
                                                </button>
                                                <div class="feed-actions-dropdown">
                                                    <button type="button" class="test-feed-btn" data-feed-url="<?php echo esc_attr($feed['feed_url'] ?? ''); ?>">
                                                        <span class="dashicons dashicons-admin-tools"></span>
                                                        <?php esc_html_e('Test Feed', 'codrva-inkflow'); ?>
                                                    </button>
                                                    <button type="button" class="process-feed-btn" data-feed-id="<?php echo esc_attr($feed['id'] ?? ''); ?>">
                                                        <span class="dashicons dashicons-update"></span>
                                                        <?php esc_html_e('Process Now', 'codrva-inkflow'); ?>
                                                    </button>
                                                    <button type="button" class="delete-feed-btn" data-feed-id="<?php echo esc_attr($feed['id'] ?? ''); ?>">
                                                        <span class="dashicons dashicons-trash"></span>
                                                        <?php esc_html_e('Delete', 'codrva-inkflow'); ?>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="feed-stats">
                                            <div class="feed-stat">
                                                <span class="stat-label"><?php esc_html_e('Last Checked:', 'codrva-inkflow'); ?></span>
                                                <span class="stat-value">
                                                    <?php
                                                    if ( ! empty( $feed['last_checked'] ) ) {
                                                        echo esc_html( CodrvaInkflow_Helpers::formatTimestamp( $feed['last_checked'] ) );
                                                    } else {
                                                        esc_html_e( 'Never', 'codrva-inkflow' );
                                                    }
                                                    ?>
                                                </span>
                                            </div>
                                            <div class="feed-stat">
                                                <span class="stat-label"><?php esc_html_e('Posts Generated:', 'codrva-inkflow'); ?></span>
                                                <span class="stat-value">0</span>
                                            </div>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <div class="empty-state">
                                <div class="empty-icon">
                                    <span class="dashicons dashicons-rss"></span>
                                </div>
                                <h4><?php esc_html_e('No Feed Sources Yet', 'codrva-inkflow'); ?></h4>
                                <p><?php esc_html_e('Add your first RSS feed above to start monitoring external content and automatically generating unique blog posts.', 'codrva-inkflow'); ?></p>
                                <small><?php esc_html_e('Popular sources: industry blogs, news sites, competitor feeds', 'codrva-inkflow'); ?></small>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            
                <!-- Feed Processing Settings Card -->
                <div class="codrva-inkflow-card">
                    <div class="card-header">
                        <h3><span class="dashicons dashicons-admin-settings"></span><?php esc_html_e('Feed Processing Settings', 'codrva-inkflow'); ?></h3>
                        <button type="button" class="card-toggle-btn" data-target="feed-settings-content">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    </div>
                    
                    <div class="card-content" id="feed-settings-content">
                        <div class="settings-grid">
                            <div class="settings-section">
                                <div class="section-header">
                                    <span class="dashicons dashicons-clock"></span>
                                    <h4><?php esc_html_e('Monitoring Schedule', 'codrva-inkflow'); ?></h4>
                                </div>
                                
                                <div class="codrva-inkflow-form-row">
                                    <label for="check_frequency"><?php esc_html_e('Check Frequency', 'codrva-inkflow'); ?></label>
                                    <select id="check_frequency" name="check_frequency">
                                        <option value="15min" <?php selected($feedSettings['check_frequency'], '15min'); ?>><?php esc_html_e('Every 15 minutes', 'codrva-inkflow'); ?></option>
                                        <option value="30min" <?php selected($feedSettings['check_frequency'], '30min'); ?>><?php esc_html_e('Every 30 minutes', 'codrva-inkflow'); ?></option>
                                        <option value="hourly" <?php selected($feedSettings['check_frequency'], 'hourly'); ?>><?php esc_html_e('Every hour', 'codrva-inkflow'); ?></option>
                                        <option value="twicedaily" <?php selected($feedSettings['check_frequency'], 'twicedaily'); ?>><?php esc_html_e('Twice daily', 'codrva-inkflow'); ?></option>
                                        <option value="daily" <?php selected($feedSettings['check_frequency'], 'daily'); ?>><?php esc_html_e('Daily', 'codrva-inkflow'); ?></option>
                                    </select>
                                    <p class="description"><?php esc_html_e('How often to check feeds for new content. More frequent checks use more server resources.', 'codrva-inkflow'); ?></p>
                                </div>

                                <div class="codrva-inkflow-form-row">
                                    <label for="max_posts_per_feed"><?php esc_html_e('Max Posts per Check', 'codrva-inkflow'); ?></label>
                                    <input type="number" id="max_posts_per_feed" name="max_posts_per_feed" 
                                           value="<?php echo esc_attr($feedSettings['max_posts_per_feed']); ?>" min="1" max="10">
                                    <p class="description"><?php esc_html_e('Maximum number of posts to process from each feed per check cycle.', 'codrva-inkflow'); ?></p>
                                </div>
                            </div>

                            <div class="settings-section">
                                <div class="section-header">
                                    <span class="dashicons dashicons-admin-generic"></span>
                                    <h4><?php esc_html_e('Content Processing', 'codrva-inkflow'); ?></h4>
                                </div>
                                
                                <div class="codrva-inkflow-form-row">
                                    <label class="checkbox-label">
                                        <input type="checkbox" id="enable_duplicate_detection" name="enable_duplicate_detection" 
                                               <?php checked($feedSettings['enable_duplicate_detection']); ?>>
                                        <span class="checkmark"></span>
                                        <?php esc_html_e('Enable duplicate content detection', 'codrva-inkflow'); ?>
                                    </label>
                                    <p class="description"><?php esc_html_e('Prevent processing the same content multiple times using content fingerprinting.', 'codrva-inkflow'); ?></p>
                                </div>

                                <div class="codrva-inkflow-form-row">
                                    <label class="checkbox-label">
                                        <input type="checkbox" id="auto_categorize" name="auto_categorize" 
                                               <?php checked($feedSettings['auto_categorize']); ?>>
                                        <span class="checkmark"></span>
                                        <?php esc_html_e('Auto-categorize posts based on content', 'codrva-inkflow'); ?>
                                    </label>
                                    <p class="description"><?php esc_html_e('Automatically assign categories based on feed content analysis.', 'codrva-inkflow'); ?></p>
                                </div>

                                <div class="codrva-inkflow-form-row">
                                    <label for="post_status"><?php esc_html_e('Generated Post Status', 'codrva-inkflow'); ?></label>
                                    <select id="post_status" name="post_status">
                                        <option value="draft" <?php selected($feedSettings['post_status'], 'draft'); ?>><?php esc_html_e('Save as Draft (recommended)', 'codrva-inkflow'); ?></option>
                                        <option value="publish" <?php selected($feedSettings['post_status'], 'publish'); ?>><?php esc_html_e('Publish Immediately (no review, AI label shown)', 'codrva-inkflow'); ?></option>
                                        <option value="pending" <?php selected($feedSettings['post_status'], 'pending'); ?>><?php esc_html_e('Pending Review', 'codrva-inkflow'); ?></option>
                                    </select>
                                    <p class="description"><?php esc_html_e('Drafts are recommended so an editor can check each post. Posts published without review always show an AI label to readers.', 'codrva-inkflow'); ?></p>
                                </div>
                                <div class="codrva-inkflow-form-row">
                                    <label for="author_id"><?php esc_html_e('Byline (author)', 'codrva-inkflow'); ?></label>
                                    <?php wp_dropdown_users(array('name' => 'author_id', 'id' => 'author_id', 'capability' => array('publish_posts'), 'selected' => CodrvaInkflow_Compliance::authorFor($feedSettings['author_id'] ?? 0))); ?>
                                    <p class="description"><?php esc_html_e('The person shown as author. Pick the editor who is responsible for these posts; Google asks for accurate bylines and treats made-up authors as deceptive.', 'codrva-inkflow'); ?></p>
                                </div>

                                <div class="codrva-inkflow-form-row">
                                    <label for="default_category"><?php esc_html_e('Default Category', 'codrva-inkflow'); ?></label>
                                    <select id="default_category" name="default_category">
                                        <?php
                                        $categories = get_categories(array('hide_empty' => false));
                                        foreach ($categories as $category):
                                        ?>
                                            <option value="<?php echo esc_attr($category->term_id); ?>" 
                                                    <?php selected($feedSettings['default_category'], $category->term_id); ?>>
                                                <?php echo esc_html($category->name); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                    <p class="description"><?php esc_html_e('Fallback category when auto-categorization fails.', 'codrva-inkflow'); ?></p>
                                </div>
                            </div>

                            <div class="settings-section">
                                <div class="section-header">
                                    <span class="dashicons dashicons-format-image"></span>
                                    <h4><?php esc_html_e('Image Generation', 'codrva-inkflow'); ?></h4>
                                </div>
                                
                                <div class="codrva-inkflow-form-row">
                                    <label class="checkbox-label">
                                        <input type="checkbox" id="generate_featured_images" name="generate_featured_images" 
                                               <?php checked($feedSettings['generate_featured_images'] ?? true); ?>>
                                        <span class="checkmark"></span>
                                        <?php esc_html_e('Generate featured images for feed posts', 'codrva-inkflow'); ?>
                                    </label>
                                    <p class="description"><?php esc_html_e('Automatically create relevant featured images for posts generated from RSS feeds.', 'codrva-inkflow'); ?></p>
                                </div>

                                <div class="codrva-inkflow-form-row">
                                    <label class="checkbox-label">
                                        <input type="checkbox" id="generate_inline_images" name="generate_inline_images" 
                                               <?php checked($feedSettings['generate_inline_images'] ?? false); ?>>
                                        <span class="checkmark"></span>
                                        <?php esc_html_e('Generate inline images within content', 'codrva-inkflow'); ?>
                                    </label>
                                    <p class="description"><?php esc_html_e('Insert relevant images throughout the article content.', 'codrva-inkflow'); ?></p>
                                </div>
                                
                                <div class="codrva-inkflow-form-row">
                                    <label for="feed_image_style"><?php esc_html_e('Default Image Style', 'codrva-inkflow'); ?></label>
                                    <select id="feed_image_style" name="feed_image_style">
                                        <option value="photorealistic" <?php selected($feedSettings['feed_image_style'] ?? 'photorealistic', 'photorealistic'); ?>><?php esc_html_e('Photorealistic', 'codrva-inkflow'); ?></option>
                                        <option value="digital-art" <?php selected($feedSettings['feed_image_style'] ?? '', 'digital-art'); ?>><?php esc_html_e('Digital Art', 'codrva-inkflow'); ?></option>
                                        <option value="illustration" <?php selected($feedSettings['feed_image_style'] ?? '', 'illustration'); ?>><?php esc_html_e('Illustration', 'codrva-inkflow'); ?></option>
                                        <option value="minimalist" <?php selected($feedSettings['feed_image_style'] ?? '', 'minimalist'); ?>><?php esc_html_e('Minimalist', 'codrva-inkflow'); ?></option>
                                        <option value="corporate" <?php selected($feedSettings['feed_image_style'] ?? '', 'corporate'); ?>><?php esc_html_e('Corporate', 'codrva-inkflow'); ?></option>
                                    </select>
                                    <p class="description"><?php esc_html_e('Default visual style for images generated from feed content.', 'codrva-inkflow'); ?></p>
                                </div>
                                
                                <div class="codrva-inkflow-form-row">
                                    <label for="feed_image_provider"><?php esc_html_e('Preferred Image Provider', 'codrva-inkflow'); ?></label>
                                    <select id="feed_image_provider" name="feed_image_provider">
                                        <option value="auto" <?php selected($feedSettings['feed_image_provider'] ?? 'auto', 'auto'); ?>><?php esc_html_e('Auto (Use Priority Order)', 'codrva-inkflow'); ?></option>
                                        <option value="dalle" <?php selected($feedSettings['feed_image_provider'] ?? '', 'dalle'); ?>><?php esc_html_e('DALL-E (OpenAI)', 'codrva-inkflow'); ?></option>
                                        <option value="stability" <?php selected($feedSettings['feed_image_provider'] ?? '', 'stability'); ?>><?php esc_html_e('Stability AI', 'codrva-inkflow'); ?></option>
                                    </select>
                                    <p class="description"><?php esc_html_e('Choose a specific provider for feed-generated images.', 'codrva-inkflow'); ?></p>
                                </div>
                                
                                <div class="codrva-inkflow-form-row">
                                    <label for="feed_inline_image_count"><?php esc_html_e('Inline Images per Post', 'codrva-inkflow'); ?></label>
                                    <input type="number" id="feed_inline_image_count" name="feed_inline_image_count" 
                                           value="<?php echo esc_attr($feedSettings['feed_inline_image_count'] ?? 1); ?>" 
                                           min="0" max="5">
                                    <p class="description"><?php esc_html_e('Number of inline images to generate per feed post (0-5).', 'codrva-inkflow'); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="codrva-inkflow-form-actions">
                    <button type="submit" name="save_feed_settings" class="codrva-inkflow-btn primary">
                        <span class="dashicons dashicons-saved"></span>
                        <?php esc_html_e('Save Feed Settings', 'codrva-inkflow'); ?>
                    </button>
                    <button type="button" id="test-feed-processing" class="codrva-inkflow-btn secondary">
                        <span class="dashicons dashicons-admin-tools"></span>
                        <?php esc_html_e('Test Processing', 'codrva-inkflow'); ?>
                    </button>
                </div>
            </form>
        </div>

        <div class="codrva-inkflow-sidebar">
            <!-- Feed Processing Status Card -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-chart-bar"></span><?php esc_html_e('Processing Status', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="processing-status-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="status-list" id="processing-status-content">
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Next Check:', 'codrva-inkflow'); ?></span>
                        <span class="status-value">
                            <?php
                            $nextScheduled = wp_next_scheduled('codrva_inkflow_feed_check_cron');
                            echo $nextScheduled ? esc_html(gmdate('H:i', $nextScheduled)) : esc_html__('Not scheduled', 'codrva-inkflow');
                            ?>
                        </span>
                    </div>
                    
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Check Frequency:', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo esc_html($feedSettings['check_frequency']); ?></span>
                    </div>
                    
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Posts per Check:', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo esc_html($feedSettings['max_posts_per_feed']); ?></span>
                    </div>
                    
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Duplicate Detection:', 'codrva-inkflow'); ?></span>
                        <span class="codrva-inkflow-status <?php echo esc_attr($feedSettings['enable_duplicate_detection'] ? 'active' : 'inactive'); ?>">
                            <?php echo esc_html($feedSettings['enable_duplicate_detection'] ? esc_html__('Enabled', 'codrva-inkflow') : esc_html__('Disabled', 'codrva-inkflow')); ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Recent Feed Posts Card -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-media-text"></span><?php esc_html_e('Recent Feed Posts', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="recent-posts-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="recent-posts" id="recent-posts-content">
                    <?php
                    $recentPosts = get_posts(array(
                        'numberposts' => 5,
                        'meta_key' => '_codrva_inkflow_feed_generated',
                        'meta_value' => '1',
                        'post_status' => array('publish', 'draft', 'pending')
                    ));
                    
                    if (!empty($recentPosts)):
                        foreach ($recentPosts as $post):
                    ?>
                        <div class="post-item">
                            <strong><?php echo esc_html($post->post_title); ?></strong>
                            <span class="codrva-inkflow-status <?php echo esc_attr($post->post_status === 'publish' ? 'active' : 'processing'); ?>">
                                <?php echo esc_html(ucfirst($post->post_status)); ?>
                            </span>
                            <small><?php echo esc_html(get_the_date('Y-m-d H:i', $post)); ?></small>
                        </div>
                    <?php 
                        endforeach;
                    else:
                    ?>
                        <div class="empty-state">
                            <div class="empty-icon">
                                <span class="dashicons dashicons-media-text"></span>
                            </div>
                            <p><?php esc_html_e('No feed posts generated yet', 'codrva-inkflow'); ?></p>
                            <small><?php esc_html_e('Posts will appear here once feeds are processed', 'codrva-inkflow'); ?></small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Feed Activity Log Card -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-list-view"></span><?php esc_html_e('Recent Activity', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="recent-activity-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="activity-list" id="recent-activity-content">
                    <?php
                    $recentLogs = CodrvaInkflow_Logger::getRecentLogs(5);
                    if (!empty($recentLogs)):
                        foreach ($recentLogs as $log):
                            $logMessage = is_array($log) ? ($log['message'] ?? ($log['raw'] ?? '')) : (string)$log;
                            $logTime = is_array($log) ? ($log['timestamp'] ?? gmdate('H:i')) : gmdate('H:i');
                            if (strpos($logMessage, 'Feed') !== false):
                    ?>
                        <div class="activity-item">
                            <div class="activity-icon">
                                <span class="dashicons dashicons-rss"></span>
                            </div>
                            <div class="activity-content">
                                <span class="activity-text"><?php echo esc_html(CodrvaInkflow_Helpers::truncateText($logMessage, 60)); ?></span>
                                <span class="activity-time"><?php echo esc_html($logTime); ?></span>
                            </div>
                        </div>
                    <?php 
                            endif;
                        endforeach;
                    else:
                    ?>
                        <div class="empty-state">
                            <div class="empty-icon">
                                <span class="dashicons dashicons-list-view"></span>
                            </div>
                            <p><?php esc_html_e('No recent activity', 'codrva-inkflow'); ?></p>
                            <small><?php esc_html_e('Feed processing activity will appear here', 'codrva-inkflow'); ?></small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Feed Tips Card -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-lightbulb"></span><?php esc_html_e('Feed Tips', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="feed-tips-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="tips-list" id="feed-tips-content">
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Test feeds before adding to ensure they work', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Monitor feed status regularly for errors', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Use reputable sources for better content quality', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Enable duplicate detection to avoid republishing', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Review generated drafts before publishing', 'codrva-inkflow'); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/footer-card.php'; ?>
</div>

<!-- Hidden forms for AJAX actions -->
<form id="delete-feed-form" method="post" style="display: none;">
    <?php wp_nonce_field('codrva_inkflow_nonce', 'codrva_inkflow_nonce'); ?>
    <input type="hidden" name="feed_id" id="delete-feed-id">
    <input type="hidden" name="delete_feed" value="1">
</form>

