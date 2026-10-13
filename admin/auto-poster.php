<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<?php
/**
 * Codrva Inkflow Auto Poster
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

// Get current settings from the centralized settings manager
$allSettings = get_option('codrva_inkflow_settings', array());
$legacySettings = get_option('codrva_inkflow_auto_posting_settings', array()); // For migration

$defaultAutoSettings = array(
    'enabled' => false,
    'keyword_pool' => array(),
    'secondary_keywords' => array(),
    'tone_pool' => array('professional'),
    'formats' => array('article'),
    'word_length_pool' => array('medium'),
    'language_pool' => array('en'),
    'image_style_pool' => array('photorealistic'),
    'posts_per_day' => 1,
    'posting_times' => array('09:00'),
    'categories' => array(),
    'tags' => '',
    'post_status' => 'draft',
    'generate_featured_images' => true,
    'generate_inline_images' => false,
    'auto_inline_image_count' => 2
);
$autoSettings = wp_parse_args($allSettings['auto_posting'] ?? $legacySettings, $defaultAutoSettings);

// Ensure all array fields are arrays (migration fix)
if (!isset($autoSettings['keyword_pool']) || !is_array($autoSettings['keyword_pool'])) {
    $autoSettings['keyword_pool'] = empty($autoSettings['keyword_pool']) ? array() : array_filter(array_map('trim', explode("\n", $autoSettings['keyword_pool'])));
}
if (!isset($autoSettings['secondary_keywords']) || !is_array($autoSettings['secondary_keywords'])) {
    $autoSettings['secondary_keywords'] = empty($autoSettings['secondary_keywords']) ? array() : array_filter(array_map('trim', explode("\n", $autoSettings['secondary_keywords'])));
}
if (!isset($autoSettings['tone_pool']) || !is_array($autoSettings['tone_pool'])) {
    $autoSettings['tone_pool'] = array('professional');
}
if (!isset($autoSettings['formats']) || !is_array($autoSettings['formats'])) {
    $autoSettings['formats'] = array('article');
}
if (!isset($autoSettings['posting_times']) || !is_array($autoSettings['posting_times'])) {
    $autoSettings['posting_times'] = array('09:00');
}
if (!isset($autoSettings['categories']) || !is_array($autoSettings['categories'])) {
    $autoSettings['categories'] = array();
}
// NEW MIGRATION LOGIC
if (!isset($autoSettings['word_length_pool']) || !is_array($autoSettings['word_length_pool'])) {
    $autoSettings['word_length_pool'] = isset($autoSettings['word_length']) ? array($autoSettings['word_length']) : array('medium');
}
if (!isset($autoSettings['language_pool']) || !is_array($autoSettings['language_pool'])) {
    $autoSettings['language_pool'] = isset($autoSettings['language']) ? array($autoSettings['language']) : array('en');
}
if (!isset($autoSettings['image_style_pool']) || !is_array($autoSettings['image_style_pool'])) {
    $autoSettings['image_style_pool'] = array('photorealistic');
}

$is_pro = true; // All features are fully available
?>

<div class="codrva-inkflow-admin">
    <div class="codrva-inkflow-header">
        <h1>
            <span class="dashicons dashicons-update"></span>
            <?php esc_html_e('Auto-Posting Engine', 'codrva-inkflow'); ?>
        </h1>
        <p><?php esc_html_e('Configure fully automated content generation on a schedule.', 'codrva-inkflow'); ?><br><?php esc_html_e('Set up your keyword pools, content formats, and publishing frequency.', 'codrva-inkflow'); ?></p>
    </div>

    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/header-banner.php'; ?>

    <!-- Status Overview Card -->
    <div class="codrva-inkflow-card status-overview-card">
        <div class="status-overview-content">
            <div class="status-indicator <?php echo ($autoSettings['enabled'] ?? false) ? 'active' : 'inactive'; ?>">
                <span class="dashicons <?php echo ($autoSettings['enabled'] ?? false) ? 'dashicons-yes-alt' : 'dashicons-dismiss'; ?>"></span>
            </div>
            <div class="status-info">
                <h3><?php echo ($autoSettings['enabled'] ?? false) ? esc_html__('Auto Posting Active', 'codrva-inkflow') : esc_html__('Auto Posting Inactive', 'codrva-inkflow'); ?></h3>
                <p>
                    <?php echo ($autoSettings['enabled'] ?? false) ? esc_html__('System is generating content automatically', 'codrva-inkflow') : esc_html__('Enable auto posting to start generating content', 'codrva-inkflow'); ?>
                </p>
            </div>
            <div class="status-stats">
                <div class="stat-item">
                    <span class="stat-number"><?php echo is_array($autoSettings['keyword_pool'] ?? null) ? count($autoSettings['keyword_pool']) : 0; ?></span>
                    <span class="stat-label"><?php esc_html_e('Keywords', 'codrva-inkflow'); ?></span>
                </div>
                <div class="stat-item">
                    <span class="stat-number"><?php echo esc_html($autoSettings['posts_per_day'] ?? 1); ?></span>
                    <span class="stat-label"><?php esc_html_e('Posts/Day', 'codrva-inkflow'); ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="codrva-inkflow-two-column">
        <div class="codrva-inkflow-main-content">
            <form method="post" class="codrva-inkflow-form">
                <?php wp_nonce_field('codrva_inkflow_nonce', 'codrva_inkflow_nonce'); ?>
                
                <!-- Master Control Card -->
                <div class="codrva-inkflow-card">
                    <div class="card-header">
                        <h3><span class="dashicons dashicons-admin-settings"></span><?php esc_html_e('Master Control', 'codrva-inkflow'); ?></h3>
                        <div class="header-actions">
                            <div class="power-toggle">
                            <label class="toggle-switch">
                                <input type="checkbox" name="auto_posting_enabled" id="toggle-auto-posting" 
                                       <?php checked($autoSettings['enabled'] ?? false); ?>>
                                <span class="toggle-slider"></span>
                            </label>
                            </div>
                            <button type="button" class="card-toggle-btn" data-target="master-control-content">
                                <span class="dashicons dashicons-arrow-up-alt2"></span>
                            </button>
                        </div>
                    </div>
                    <div class="card-content" id="master-control-content">
                        <div class="control-description">
                            <div class="control-icon">
                                <span class="dashicons dashicons-superhero-alt"></span>
                            </div>
                            <div class="control-text">
                                <h4><?php esc_html_e('Automated Content Generation', 'codrva-inkflow'); ?></h4>
                                <p><?php esc_html_e('When enabled, Codrva Inkflow will automatically generate and publish high-quality content based on your keyword pool and schedule settings. The system runs in the background using WordPress cron jobs.', 'codrva-inkflow'); ?></p>
                                <div class="feature-highlights">
                                    <span class="highlight-badge"><?php esc_html_e('24/7 Automation', 'codrva-inkflow'); ?></span>
                                    <span class="highlight-badge"><?php esc_html_e('SEO Optimized', 'codrva-inkflow'); ?></span>
                                    <span class="highlight-badge"><?php esc_html_e('Multi-Format', 'codrva-inkflow'); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Content Configuration Card -->
                <div class="codrva-inkflow-card">
                    <div class="card-header">
                        <h3><span class="dashicons dashicons-edit"></span><?php esc_html_e('Content Configuration', 'codrva-inkflow'); ?></h3>
                        <div class="header-actions">
                            <div class="config-status">
                            <span class="status-dot <?php echo !empty($autoSettings['keyword_pool'] ?? array()) ? 'active' : 'inactive'; ?>"></span>
                            <span class="status-text"><?php echo !empty($autoSettings['keyword_pool'] ?? array()) ? esc_html__('Configured', 'codrva-inkflow') : esc_html__('Setup Required', 'codrva-inkflow'); ?></span>
                            </div>
                            <button type="button" class="card-toggle-btn" data-target="content-config-content">
                                <span class="dashicons dashicons-arrow-up-alt2"></span>
                            </button>
                        </div>
                    </div>
                    
                    <div class="card-content" id="content-config-content">
                        <div class="config-grid">
                            <div class="config-section">
                                <div class="section-header">
                                    <span class="dashicons dashicons-tag"></span>
                                    <h4><?php esc_html_e('Primary Keywords Pool', 'codrva-inkflow'); ?> <span class="required">*</span></h4>
                                </div>
                                <div class="keyword-input-container">
                                    <textarea id="keyword_pool" name="keyword_pool" rows="8" required 
                                              placeholder="<?php esc_html_e('artificial intelligence&#10;machine learning&#10;digital marketing&#10;web development&#10;...', 'codrva-inkflow'); ?>"><?php echo esc_textarea(implode("\n", $autoSettings['keyword_pool'] ?? [])); ?></textarea>
                                    <div class="keyword-counter">
                                        <span class="count"><?php echo count($autoSettings['keyword_pool'] ?? []); ?></span> <?php esc_html_e('keywords', 'codrva-inkflow'); ?>
                                    </div>
                                </div>
                                <p class="description">
                                    <strong><?php esc_html_e('How it works:', 'codrva-inkflow'); ?></strong> <?php esc_html_e('Enter one keyword per line. The AI will randomly select keywords from this pool to create diverse, targeted content. Aim for 10-50 keywords for best variety.', 'codrva-inkflow'); ?>
                                </p>
                            </div>

                            <div class="config-section">
                                <div class="section-header">
                                    <span class="dashicons dashicons-tag"></span>
                                    <h4><?php esc_html_e('Secondary Keywords Pool', 'codrva-inkflow'); ?></h4>
                                </div>
                                <div class="keyword-input-container">
                                    <textarea id="secondary_keywords" name="secondary_keywords" rows="5" 
                                              placeholder="<?php esc_html_e('SEO optimization&#10;content strategy&#10;online business&#10;...', 'codrva-inkflow'); ?>"><?php echo esc_textarea(implode("\n", $autoSettings['secondary_keywords'] ?? [])); ?></textarea>
                                    <div class="keyword-counter">
                                        <span class="count"><?php echo count($autoSettings['secondary_keywords'] ?? []); ?></span> <?php esc_html_e('keywords', 'codrva-inkflow'); ?>
                                    </div>
                                </div>
                                <p class="description"><?php esc_html_e('Optional supporting keywords that enhance SEO and provide additional context. These will be naturally integrated into the content.', 'codrva-inkflow'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Content Variety & Style Card -->
                <div class="codrva-inkflow-card">
                    <div class="card-header">
                        <h3><span class="dashicons dashicons-art"></span><?php esc_html_e('Content Variety & Style', 'codrva-inkflow'); ?></h3>
                        <button type="button" class="card-toggle-btn" data-target="content-variety-content">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    </div>
                    
                    <div class="card-content" id="content-variety-content">
                        <div class="variety-grid">
                            <div class="variety-section">
                                <h4><?php esc_html_e('Writing Tones', 'codrva-inkflow'); ?></h4>
                                <div class="tone-selection">
                                    <?php
                                    $tones = array(
                                        'professional' => array('icon' => 'dashicons-businessman', 'label' => __('Professional', 'codrva-inkflow'), 'desc' => __('Formal, business-focused', 'codrva-inkflow')),
                                        'casual' => array('icon' => 'dashicons-smiley', 'label' => __('Casual', 'codrva-inkflow'), 'desc' => __('Relaxed, everyday language', 'codrva-inkflow')),
                                        'friendly' => array('icon' => 'dashicons-heart', 'label' => __('Friendly', 'codrva-inkflow'), 'desc' => __('Warm, approachable', 'codrva-inkflow')),
                                        'authoritative' => array('icon' => 'dashicons-awards', 'label' => __('Authoritative', 'codrva-inkflow'), 'desc' => __('Expert, confident', 'codrva-inkflow')),
                                        'conversational' => array('icon' => 'dashicons-format-chat', 'label' => __('Conversational', 'codrva-inkflow'), 'desc' => __('Natural, dialogue-like', 'codrva-inkflow'))
                                    );
                                    
                                    foreach ($tones as $value => $tone):
                                    ?>
                                        <label class="tone-option">
                                            <input type="checkbox" name="tone_pool[]" value="<?php echo esc_attr($value); ?>" 
                                                   <?php checked(is_array($autoSettings['tone_pool'] ?? null) && in_array($value, $autoSettings['tone_pool'])); ?>>
                                            <div class="tone-card">
                                                <span class="dashicons <?php echo esc_attr($tone['icon']); ?>"></span>
                                                <div class="tone-info">
                                                    <strong><?php echo esc_html($tone['label']); ?></strong>
                                                    <small><?php echo esc_html($tone['desc']); ?></small>
                                                </div>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>

                            <div class="variety-section">
                                <h4><?php esc_html_e('Content Formats', 'codrva-inkflow'); ?></h4>
                                <div class="format-selection">
                                    <?php
                                    $promptBuilder = new CodrvaInkflow_PromptBuilder();
                                    $formats = $promptBuilder->getAvailableTemplates();
                                    
                                    foreach ($formats as $value => $format):
                                    ?>
                                        <label class="format-option">
                                            <input type="checkbox" name="formats[]" value="<?php echo esc_attr($value); ?>" 
                                                   <?php checked(is_array($autoSettings['formats'] ?? null) && in_array($value, $autoSettings['formats'])); ?>>
                                            <div class="format-card">
                                                <span class="dashicons <?php echo esc_attr($format['icon']); ?>"></span>
                                                <div class="format-info">
                                                    <strong><?php echo esc_html($format['name']); ?></strong>
                                                    <small><?php echo esc_html($format['description']); ?></small>
                                                </div>
                                            </div>
                                        </label>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                        <p class="description"><?php esc_html_e('Select multiple tones and formats to create diverse, engaging content. The AI will randomly combine these options for maximum variety.', 'codrva-inkflow'); ?></p>
                    </div>
                </div>

                <!-- Content Settings Card -->
                <div class="codrva-inkflow-card">
                    <div class="card-header">
                        <h3><span class="dashicons dashicons-admin-generic"></span><?php esc_html_e('Content Settings', 'codrva-inkflow'); ?></h3>
                        <button type="button" class="card-toggle-btn" data-target="content-settings-content">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    </div>
                    
                    <div class="card-content" id="content-settings-content">
                        <div class="codrva-inkflow-form-row">
                            <label for="word_length_pool"><?php esc_html_e('Target Word Lengths', 'codrva-inkflow'); ?></label>
                            <select id="word_length_pool" name="word_length_pool[]" multiple size="4">
                                <option value="short" <?php selected(in_array('short', $autoSettings['word_length_pool'] ?? ['medium'])); ?>><?php esc_html_e('Short (800-1000 words)', 'codrva-inkflow'); ?></option>
                                <option value="medium" <?php selected(in_array('medium', $autoSettings['word_length_pool'] ?? ['medium'])); ?>><?php esc_html_e('Medium (1500-2500 words)', 'codrva-inkflow'); ?></option>
                                <option value="long" <?php selected(in_array('long', $autoSettings['word_length_pool'] ?? [])); ?>><?php esc_html_e('Long (2500-4000 words)', 'codrva-inkflow'); ?></option>
                                <option value="deep" <?php selected(in_array('deep', $autoSettings['word_length_pool'] ?? [])); ?>><?php esc_html_e('Deep (5000+ words)', 'codrva-inkflow'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Choose one or more target lengths. The system will randomly select one for each post.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="language_pool"><?php esc_html_e('Content Languages', 'codrva-inkflow'); ?></label>
                            <select id="language_pool" name="language_pool[]" multiple size="6">
                                <option value="en" <?php selected(in_array('en', $autoSettings['language_pool'] ?? ['en'])); ?>><?php esc_html_e('English', 'codrva-inkflow'); ?></option>
                                <option value="es" <?php selected(in_array('es', $autoSettings['language_pool'] ?? [])); ?>><?php esc_html_e('Spanish', 'codrva-inkflow'); ?></option>
                                <option value="fr" <?php selected(in_array('fr', $autoSettings['language_pool'] ?? [])); ?>><?php esc_html_e('French', 'codrva-inkflow'); ?></option>
                                <option value="de" <?php selected(in_array('de', $autoSettings['language_pool'] ?? [])); ?>><?php esc_html_e('German', 'codrva-inkflow'); ?></option>
                                <option value="it" <?php selected(in_array('it', $autoSettings['language_pool'] ?? [])); ?>><?php esc_html_e('Italian', 'codrva-inkflow'); ?></option>
                                <option value="pt" <?php selected(in_array('pt', $autoSettings['language_pool'] ?? [])); ?>><?php esc_html_e('Portuguese', 'codrva-inkflow'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Select one or more languages for auto-generated content.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="image_style_pool"><?php esc_html_e('Image Styles', 'codrva-inkflow'); ?></label>
                            <select id="image_style_pool" name="image_style_pool[]" multiple size="5">
                                <option value="photorealistic" <?php selected(in_array('photorealistic', $autoSettings['image_style_pool'] ?? ['photorealistic'])); ?>>Photorealistic</option>
                                <option value="digital-art" <?php selected(in_array('digital-art', $autoSettings['image_style_pool'] ?? [])); ?>>Digital Art</option>
                                <option value="artistic" <?php selected(in_array('artistic', $autoSettings['image_style_pool'] ?? [])); ?>>Artistic</option>
                                <option value="cartoon" <?php selected(in_array('cartoon', $autoSettings['image_style_pool'] ?? [])); ?>>Cartoon</option>
                                <option value="vintage" <?php selected(in_array('vintage', $autoSettings['image_style_pool'] ?? [])); ?>>Vintage</option>
                                <option value="modern" <?php selected(in_array('modern', $autoSettings['image_style_pool'] ?? [])); ?>>Modern</option>
                                <option value="abstract" <?php selected(in_array('abstract', $autoSettings['image_style_pool'] ?? [])); ?>>Abstract</option>
                                <option value="infographic" <?php selected(in_array('infographic', $autoSettings['image_style_pool'] ?? [])); ?>>Infographic</option>
                            </select>
                            <p class="description"><?php esc_html_e('Select one or more image styles for generated images.', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Publishing Schedule Card -->
                <div class="codrva-inkflow-card">
                    <div class="card-header">
                        <h3><span class="dashicons dashicons-calendar-alt"></span><?php esc_html_e('Publishing & Schedule', 'codrva-inkflow'); ?></h3>
                        <button type="button" class="card-toggle-btn" data-target="publishing-schedule-content">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    </div>
                    
                    <div class="card-content" id="publishing-schedule-content">
                        <div class="codrva-inkflow-form-row">
                            <label for="posts_per_day"><?php esc_html_e('Posts per Day', 'codrva-inkflow'); ?></label>
                            <input type="number" id="posts_per_day" name="posts_per_day" 
                                   value="<?php echo esc_attr($autoSettings['posts_per_day'] ?? 1); ?>" min="1" max="<?php echo esc_attr(CodrvaInkflow_Compliance::DAILY_CAP_MAX); ?>">
                            <p class="description"><?php esc_html_e('Maximum number of posts to generate per day. The site-wide limit in Settings > AI Disclosure also applies.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label><?php esc_html_e('Posting Times', 'codrva-inkflow'); ?></label>
                            <div class="time-slots">
                                <?php
                                $defaultTimes = array('09:00', '13:00', '17:00');
                                $currentTimes = !empty($autoSettings['posting_times'] ?? array()) ? $autoSettings['posting_times'] : $defaultTimes;
                                
                                for ($i = 0; $i < 5; $i++):
                                    $time = isset($currentTimes[$i]) ? $currentTimes[$i] : '';
                                ?>
                                    <input type="time" name="posting_times[]" value="<?php echo esc_attr($time); ?>" 
                                           placeholder="<?php esc_html_e('Optional', 'codrva-inkflow'); ?>">
                                <?php endfor; ?>
                            </div>
                            <p class="description"><?php esc_html_e('Specify up to 5 times when posts should be published. Leave empty slots for fewer posting times.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="post_status"><?php esc_html_e('Post Status', 'codrva-inkflow'); ?></label>
                            <select id="post_status" name="post_status">
                                <option value="draft" <?php selected($autoSettings['post_status'] ?? 'draft', 'draft'); ?>><?php esc_html_e('Save as Draft (recommended)', 'codrva-inkflow'); ?></option>
                                <option value="publish" <?php selected($autoSettings['post_status'] ?? 'draft', 'publish'); ?>><?php esc_html_e('Publish Immediately (no review, AI label shown)', 'codrva-inkflow'); ?></option>
                                <option value="future" <?php selected($autoSettings['post_status'] ?? 'draft', 'future'); ?>><?php esc_html_e('Schedule for Future', 'codrva-inkflow'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Drafts are recommended: Google asks for AI content to be reviewed by a person before publishing. Posts published without review always show an AI label to readers (Settings > AI Disclosure).', 'codrva-inkflow'); ?></p>
                        </div>
                        <div class="codrva-inkflow-form-row">
                            <label for="author_id"><?php esc_html_e('Byline (author)', 'codrva-inkflow'); ?></label>
                            <?php wp_dropdown_users(array('name' => 'author_id', 'id' => 'author_id', 'capability' => array('publish_posts'), 'selected' => CodrvaInkflow_Compliance::authorFor($autoSettings['author_id'] ?? 0))); ?>
                            <p class="description"><?php esc_html_e('The person shown as author. Pick the editor who is responsible for these posts; Google asks for accurate bylines and treats made-up authors as deceptive.', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Post Organization Card -->
                <div class="codrva-inkflow-card">
                    <div class="card-header">
                        <h3><span class="dashicons dashicons-category"></span><?php esc_html_e('Post Organization & Images', 'codrva-inkflow'); ?></h3>
                        <button type="button" class="card-toggle-btn" data-target="post-organization-content">
                            <span class="dashicons dashicons-arrow-up-alt2"></span>
                        </button>
                    </div>
                    
                    <div class="card-content" id="post-organization-content">
                        <div class="codrva-inkflow-form-row">
                            <label for="categories"><?php esc_html_e('Default Categories', 'codrva-inkflow'); ?></label>
                            <select id="categories" name="categories[]" multiple size="5">
                                <?php
                                $categories = get_categories(array('hide_empty' => false));
                                foreach ($categories as $category):
                                ?>
                                    <option value="<?php echo esc_attr($category->term_id); ?>" 
                                            <?php selected(is_array($autoSettings['categories'] ?? null) && in_array($category->term_id, $autoSettings['categories'])); ?>>
                                        <?php echo esc_html($category->name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description"><?php esc_html_e('Select categories for auto-generated posts.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="tags"><?php esc_html_e('Default Tags', 'codrva-inkflow'); ?></label>
                            <input type="text" id="tags" name="tags" value="<?php echo esc_attr($autoSettings['tags'] ?? ''); ?>" 
                                   placeholder="<?php esc_html_e('tag1, tag2, tag3', 'codrva-inkflow'); ?>">
                            <p class="description"><?php esc_html_e('Comma-separated tags to add to all auto-generated posts.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="generate_featured_images"><?php esc_html_e('Generate Featured Image', 'codrva-inkflow'); ?></label>
                            <label class="toggle-switch">
                                <input type="checkbox" name="generate_featured_images" id="generate_featured_images" 
                                       <?php checked($autoSettings['generate_featured_images'] ?? true); ?>>
                                <span class="toggle-slider"></span>
                            </label>
                            <p class="description"><?php esc_html_e('Automatically generate a featured image for each post.', 'codrva-inkflow'); ?></p>
                        </div>
                        <div class="codrva-inkflow-form-row">
                            <label for="generate_inline_images"><?php esc_html_e('Generate Inline Images', 'codrva-inkflow'); ?></label>
                            <label class="toggle-switch">
                                <input type="checkbox" name="generate_inline_images" id="generate_inline_images" 
                                       <?php checked($autoSettings['generate_inline_images'] ?? false); ?>>
                                <span class="toggle-slider"></span>
                            </label>
                            <p class="description"><?php esc_html_e('Automatically generate and embed images within the content.', 'codrva-inkflow'); ?></p>
                        </div>
                        <div class="codrva-inkflow-form-row">
                            <label for="auto_inline_image_count"><?php esc_html_e('Inline Image Count', 'codrva-inkflow'); ?></label>
                            <input type="number" id="auto_inline_image_count" name="auto_inline_image_count" 
                                   value="<?php echo esc_attr($autoSettings['auto_inline_image_count'] ?? 2); ?>" min="1" max="20">
                            <p class="description"><?php esc_html_e('Number of inline images to generate if enabled.', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                </div>

                <div class="codrva-inkflow-form-actions">
                    <button type="submit" name="save_auto_settings" class="codrva-inkflow-btn primary">
                        <span class="dashicons dashicons-saved"></span>
                        <?php esc_html_e('Save Auto-Posting Settings', 'codrva-inkflow'); ?>
                    </button>
                    <button type="button" id="test-auto-posting" class="codrva-inkflow-btn secondary">
                        <span class="dashicons dashicons-admin-tools"></span>
                        <?php esc_html_e('Test Configuration', 'codrva-inkflow'); ?>
                    </button>
                    <button type="button" id="preview-content" class="codrva-inkflow-btn secondary">
                        <span class="dashicons dashicons-visibility"></span>
                        <?php esc_html_e('Preview Sample Content', 'codrva-inkflow'); ?>
                    </button>
                </div>
            </form>
        </div>

        <div class="codrva-inkflow-sidebar">
            <!-- Auto-Posting Status Card -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-chart-bar"></span><?php esc_html_e('Auto-Posting Status', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="auto-posting-status-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="status-list" id="auto-posting-status-content">
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Status:', 'codrva-inkflow'); ?></span>
                        <span class="codrva-inkflow-status <?php echo esc_attr($autoSettings['enabled'] ? 'active' : 'inactive'); ?>">
                            <?php echo esc_html($autoSettings['enabled'] ? esc_html__('Enabled', 'codrva-inkflow') : esc_html__('Disabled', 'codrva-inkflow')); ?>
                        </span>
                    </div>
                    
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Keywords in Pool:', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo count($autoSettings['keyword_pool'] ?? []); ?></span>
                    </div>
                    
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Posts per Day:', 'codrva-inkflow'); ?></span>
                        <span class="status-value"><?php echo esc_html($autoSettings['posts_per_day'] ?? 1); ?></span>
                    </div>
                    
                    <div class="status-item">
                        <span class="status-label"><?php esc_html_e('Next Scheduled:', 'codrva-inkflow'); ?></span>
                        <span class="status-value">
                            <?php
                            $nextScheduled = wp_next_scheduled('codrva_inkflow_auto_post_cron');
                            echo $nextScheduled ? esc_html(date_i18n('Y-m-d H:i:s', $nextScheduled)) : esc_html__('Not scheduled', 'codrva-inkflow');
                            ?>
                        </span>
                    </div>
                </div>
            </div>

            <!-- Recent Auto Posts Card -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-media-text"></span><?php esc_html_e('Recent Auto Posts', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="recent-auto-posts-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="recent-posts" id="recent-auto-posts-content">
                    <?php
                    $recentPosts = get_posts(array(
                        'numberposts' => 5,
                        'meta_key' => '_codrva_inkflow_auto_generated',
                        'meta_value' => '1',
                        'post_status' => array('publish', 'draft')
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
                            <p><?php esc_html_e('No auto-generated posts yet', 'codrva-inkflow'); ?></p>
                            <small><?php esc_html_e('Posts will appear here once auto-posting is enabled', 'codrva-inkflow'); ?></small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Auto-Posting Tips Card -->
            <div class="sidebar-card">
                <div class="card-header">
                    <h3><span class="dashicons dashicons-lightbulb"></span><?php esc_html_e('Auto-Posting Tips', 'codrva-inkflow'); ?></h3>
                    <button type="button" class="card-toggle-btn" data-target="auto-posting-tips-content">
                        <span class="dashicons dashicons-arrow-up-alt2"></span>
                    </button>
                </div>
                
                <div class="tips-list" id="auto-posting-tips-content">
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Start with a small keyword pool to test', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Monitor generated content quality regularly', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Use drafts initially to review before publishing', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Vary tones and formats for better engagement', 'codrva-inkflow'); ?></span>
                    </div>
                    <div class="tip-item">
                        <span class="dashicons dashicons-yes"></span>
                        <span><?php esc_html_e('Check API usage to manage costs', 'codrva-inkflow'); ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/footer-card.php'; ?>
</div>
