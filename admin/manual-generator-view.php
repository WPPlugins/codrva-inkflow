<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<?php
/**
 * Codrva Inkflow Manual Generator - View File
 * 
 * This file contains the HTML markup for the manual generator page.
 * It is included by manual-generator.php, which prepares the necessary data.
 * 
 * @package CodrvaAIBlog
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}


?>

<div class="blogforge-ai-admin">
    <div class="blogforge-ai-header">
        <h1>
            <span class="dashicons dashicons-edit"></span>
            <?php esc_html_e('Manual Content Generator', 'codrva-inkflow'); ?>
        </h1>
        <p><?php esc_html_e('Create high-quality blog posts with full control over parameters and preview before publishing.', 'codrva-inkflow'); ?></p>
    </div>

    <?php require_once BLOGFORGE_AI_ADMIN_DIR . 'partials/header-banner.php'; ?>

    <?php
    // Determine notice type and message
    $notice_type = '';
    $notice_message = '';
    $notice_actions = array();

    // Common actions for all notices
    $notice_actions['diagnostics'] = sprintf(
        '<a href="%s" class="button button-secondary">%s</a>',
        esc_url(admin_url('admin.php?page=blogforge-ai-diagnostics')),
        __('Run Diagnostics', 'codrva-inkflow')
    );
    $notice_actions['test_handler'] = sprintf(
        '<button type="button" id="test-ai-handler" class="button button-secondary">%s</button>',
        __('Test AI Handler', 'codrva-inkflow')
    );

    if (!$providerStatus['has_ai_providers']) {
        $notice_type = 'error';
        $notice_message = '<strong>' . __('No AI providers are ready for content generation!', 'codrva-inkflow') . '</strong>';
        
        if (!empty($configuredProviders) && empty($enabledProviders)) {
            $notice_message .= '<br>' . sprintf(
                /* translators: %s: list of provider names */
                __('You have API keys for: %s, but they are not enabled.', 'codrva-inkflow'), 
                '<strong>' . implode(', ', $configuredProviders) . '</strong>'
            );
        } elseif (!empty($enabledProviders) && empty($configuredProviders)) {
            $notice_message .= '<br>' . sprintf(
                /* translators: %s: list of provider names */
                __('You have enabled: %s, but their API keys are missing.', 'codrva-inkflow'), 
                '<strong>' . implode(', ', $enabledProviders) . '</strong>'
            );
        } else {
            $notice_message .= '<br>' . __('Please configure at least one AI provider with an API key and enable it.', 'codrva-inkflow');
        }
        
        // Add specific action for error
        $notice_actions = array_merge(array('configure' => sprintf(
            '<a href="%s" class="button button-primary">%s</a>',
            esc_url(admin_url('admin.php?page=blogforge-ai-settings&tab=ai-providers')),
            __('Configure Providers', 'codrva-inkflow')
        )), $notice_actions);

    }elseif ($providerStatus['ai_providers_count'] > 0) {
        $notice_type = 'success';
        $notice_message = '<strong>' . __('AI Providers Ready:', 'codrva-inkflow') . '</strong> ' .
            sprintf(
                /* translators: 1: number of providers, 2: list of provider names */
                _n('%1$d provider is active: %2$s', '%1$d providers are active: %2$s', $providerStatus['ai_providers_count'], 'codrva-inkflow'),
                $providerStatus['ai_providers_count'],
                '<strong>' . implode(', ', array_map('ucfirst', $providerStatus['ai_providers'])) . '</strong>'
            );
    }
    ?>

    <?php if ($notice_type): ?>
    <div class="notice notice-<?php echo esc_attr($notice_type); ?> is-dismissible blogforge-ai-status-notice">
        <p><?php echo wp_kses_post($notice_message); ?></p>
        <p class="notice-actions"><?php echo wp_kses_post(implode(' ', $notice_actions)); ?></p>
    </div>
    <?php endif; ?>

    <div class="blogforge-ai-card">
        <div class="card-header">
            <h3><span class="dashicons dashicons-admin-customizer"></span><?php esc_html_e('Content Generation Form', 'codrva-inkflow'); ?></h3>
            <div class="header-actions">
                <button type="button" class="card-toggle-btn" data-target="content-generation-form">
                    <span class="dashicons dashicons-arrow-up-alt2"></span>
                </button>
            </div>
        </div>
        <div class="card-content" id="content-generation-form">
        <form method="post" class="manual-generator-form">
            <?php wp_nonce_field('blogforge_ai_nonce', 'blogforge_nonce'); ?>
            
            <!-- Two-Column Form Grid -->
            <div class="blogforge-form-grid">
                <!-- Column 1: Blog Title, Tone, Blog Format, Custom Instructions -->
                <div class="blogforge-form-column-1">
                    <div class="blogforge-ai-form-row">
                        <label for="title"><?php esc_html_e('Blog Title', 'codrva-inkflow'); ?> *</label>
                        <input type="text" id="title" name="title" required placeholder="<?php esc_html_e('Enter blog post title', 'codrva-inkflow'); ?>">
                    </div>

                    <div class="blogforge-ai-form-row">
                        <label for="tone"><?php esc_html_e('Tone', 'codrva-inkflow'); ?></label>
                        <select id="tone" name="tone">
                            <option value="professional"><?php esc_html_e('Professional', 'codrva-inkflow'); ?></option>
                            <option value="casual"><?php esc_html_e('Casual', 'codrva-inkflow'); ?></option>
                            <option value="friendly"><?php esc_html_e('Friendly', 'codrva-inkflow'); ?></option>
                            <option value="authoritative"><?php esc_html_e('Authoritative', 'codrva-inkflow'); ?></option>
                            <option value="conversational"><?php esc_html_e('Conversational', 'codrva-inkflow'); ?></option>
                        </select>
                    </div>

                    <div class="blogforge-ai-form-row">
                        <label for="format"><?php esc_html_e('Format', 'codrva-inkflow'); ?></label>
                        <select id="format" name="format">
                            <option value="article"><?php esc_html_e('Article', 'codrva-inkflow'); ?></option>
                            <option value="how-to"><?php esc_html_e('How-To Guide', 'codrva-inkflow'); ?></option>
                            <option value="listicle"><?php esc_html_e('Listicle', 'codrva-inkflow'); ?></option>
                            <option value="review"><?php esc_html_e('Review', 'codrva-inkflow'); ?></option>
                            <option value="news"><?php esc_html_e('News Article', 'codrva-inkflow'); ?></option>
                            <option value="tutorial"><?php esc_html_e('Tutorial', 'codrva-inkflow'); ?></option>
                            <option value="comparison"><?php esc_html_e('Comparison', 'codrva-inkflow'); ?></option>
                        </select>
                    </div>

                    <div class="blogforge-ai-form-row">
                        <label for="custom_prompt"><?php esc_html_e('Custom Instructions', 'codrva-inkflow'); ?></label>
                        <textarea id="custom_prompt" name="custom_prompt" rows="4" placeholder="<?php esc_html_e('Optional: Add specific instructions...', 'codrva-inkflow'); ?>"></textarea>
                    </div>
                </div>

                <!-- Column 2: Primary Keyword, Secondary Keywords, Word Length, Language, FAQ Count -->
                <div class="blogforge-form-column-2">
                    <div class="blogforge-ai-form-row">
                        <label for="primary_keyword"><?php esc_html_e('Primary Keyword', 'codrva-inkflow'); ?> *</label>
                        <input type="text" id="primary_keyword" name="primary_keyword" required placeholder="<?php esc_html_e('Main SEO keyword', 'codrva-inkflow'); ?>">
                    </div>

                    <div class="blogforge-ai-form-row">
                        <label for="secondary_keywords"><?php esc_html_e('Secondary Keywords', 'codrva-inkflow'); ?></label>
                        <input type="text" id="secondary_keywords" name="secondary_keywords" placeholder="<?php esc_html_e('keyword1, keyword2, keyword3', 'codrva-inkflow'); ?>">
                    </div>

                    <div class="blogforge-ai-form-row">
                        <label for="word_length">
                            <?php esc_html_e('Word Length', 'codrva-inkflow'); ?>
                            <span class="blogforge-help-tooltip" title="<?php esc_html_e('Select your target word count range. The system will validate and retry if needed to ensure accurate word counts.', 'codrva-inkflow'); ?>">?</span>
                        </label>
                        <select id="word_length" name="word_length">
                            <option value="short"><?php esc_html_e('Short (800-1000)', 'codrva-inkflow'); ?></option>
                            <option value="medium" selected><?php esc_html_e('Medium (1500-2500)', 'codrva-inkflow'); ?></option>
                            <option value="long"><?php esc_html_e('Long (2500-4000)', 'codrva-inkflow'); ?></option>
                            <option value="deep"><?php esc_html_e('Deep (5000+)', 'codrva-inkflow'); ?></option>
                        </select>
                    </div>

                    <div class="blogforge-ai-form-row">
                        <label for="language"><?php esc_html_e('Language', 'codrva-inkflow'); ?></label>
                        <select id="language" name="language">
                            <option value="en"><?php esc_html_e('English', 'codrva-inkflow'); ?></option>
                            <option value="es"><?php esc_html_e('Spanish', 'codrva-inkflow'); ?></option>
                            <option value="fr"><?php esc_html_e('French', 'codrva-inkflow'); ?></option>
                            <option value="de"><?php esc_html_e('German', 'codrva-inkflow'); ?></option>
                            <option value="it"><?php esc_html_e('Italian', 'codrva-inkflow'); ?></option>
                            <option value="pt"><?php esc_html_e('Portuguese', 'codrva-inkflow'); ?></option>
                        </select>
                    </div>

                    <div class="blogforge-ai-form-row">
                        <label for="faq_count">
                            <?php esc_html_e('FAQ Count', 'codrva-inkflow'); ?>
                            <span class="blogforge-help-tooltip" title="<?php esc_html_e('Choose how many FAQ items to include in your content. FAQs are generated based on your topic and keywords, and include proper schema markup for better SEO.', 'codrva-inkflow'); ?>">?</span>
                        </label>
                        <input type="number" id="faq_count" name="faq_count" min="0" max="10" value="0" placeholder="0">
                        <p class="description"><?php esc_html_e('Number of FAQ items to include (0-10). Set to 0 for no FAQ section.', 'codrva-inkflow'); ?></p>
                    </div>
                </div>
            </div>

            <!-- Image Generation Settings - Two Column Layout -->
            <div class="blogforge-ai-form-section blogforge-form-full-width">
                <h3><span class="dashicons dashicons-format-image"></span><?php esc_html_e('Image Generation Settings', 'codrva-inkflow'); ?></h3>
                
                <!-- Two-Column Grid for Image Settings -->
                <div class="blogforge-form-grid">
                    <!-- Column 1: Image Generation Options -->
                    <div class="blogforge-form-column-1">
                        <div class="blogforge-ai-form-row">
                            <label>
                                <input type="checkbox" id="generate_featured_image" name="generate_featured_image" checked>
                                <?php esc_html_e('Generate Featured Image', 'codrva-inkflow'); ?>
                                <span class="blogforge-help-tooltip" title="<?php esc_html_e('Automatically generate and set a featured image for this post using AI.', 'codrva-inkflow'); ?>">?</span>
                            </label>
                            <p class="description"><?php esc_html_e('Automatically generate and set a featured image for this post.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="blogforge-ai-form-row">
                            <label>
                                <input type="checkbox" id="generate_inline_images" name="generate_inline_images">
                                <?php esc_html_e('Generate Inline Images', 'codrva-inkflow'); ?>
                                <span class="blogforge-help-tooltip" title="<?php esc_html_e('Generate and insert relevant images throughout the content to enhance readability.', 'codrva-inkflow'); ?>">?</span>
                            </label>
                            <p class="description"><?php esc_html_e('Generate and insert relevant images throughout the content.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="blogforge-ai-form-row">
                            <label for="image_style">
                                <?php esc_html_e('Image Style', 'codrva-inkflow'); ?>
                                <span class="blogforge-help-tooltip" title="<?php esc_html_e('Choose the visual style for generated images to match your content tone and brand.', 'codrva-inkflow'); ?>">?</span>
                            </label>
                            <select id="image_style" name="image_style">
                                <option value="infographic" selected><?php esc_html_e('Infographic', 'codrva-inkflow'); ?></option>
                                <option value="title-infographic"><?php esc_html_e('Title Infographic', 'codrva-inkflow'); ?></option>
                                <option value="photorealistic"><?php esc_html_e('Photorealistic', 'codrva-inkflow'); ?></option>
                                <option value="digital-art"><?php esc_html_e('Digital Art', 'codrva-inkflow'); ?></option>
                                <option value="illustration"><?php esc_html_e('Illustration', 'codrva-inkflow'); ?></option>
                                <option value="minimalist"><?php esc_html_e('Minimalist', 'codrva-inkflow'); ?></option>
                                <option value="corporate"><?php esc_html_e('Corporate', 'codrva-inkflow'); ?></option>
                                <option value="artistic"><?php esc_html_e('Artistic', 'codrva-inkflow'); ?></option>
                                <option value="cartoon"><?php esc_html_e('Cartoon', 'codrva-inkflow'); ?></option>
                                <option value="vintage"><?php esc_html_e('Vintage', 'codrva-inkflow'); ?></option>
                                <option value="modern"><?php esc_html_e('Modern', 'codrva-inkflow'); ?></option>
                                <option value="abstract"><?php esc_html_e('Abstract', 'codrva-inkflow'); ?></option>
                            </select>
                        </div>
                    </div>

                    <!-- Column 2: Image Provider and Count -->
                    <div class="blogforge-form-column-2">
                        <div class="blogforge-ai-form-row">
                            <label for="image_provider">
                                <?php esc_html_e('Preferred Image Provider', 'codrva-inkflow'); ?>
                                <span class="blogforge-help-tooltip" title="<?php esc_html_e('Choose a specific AI image provider or let the system use the priority order from your settings.', 'codrva-inkflow'); ?>">?</span>
                            </label>
                            <select id="image_provider" name="image_provider">
                                <option value="auto"><?php esc_html_e('Auto (Use Priority Order)', 'codrva-inkflow'); ?></option>
                                <option value="stability"><?php esc_html_e('Stability AI', 'codrva-inkflow'); ?></option>
                                <option value="dalle"><?php esc_html_e('DALL-E (OpenAI)', 'codrva-inkflow'); ?></option>
                                <option value="midjourney"><?php esc_html_e('Midjourney', 'codrva-inkflow'); ?></option>
                                <option value="leonardo"><?php esc_html_e('Leonardo AI', 'codrva-inkflow'); ?></option>
                            </select>
                        </div>

                        <div class="blogforge-ai-form-row">
                            <label for="image_count">
                                <?php esc_html_e('Number of Inline Images', 'codrva-inkflow'); ?>
                                <span class="blogforge-help-tooltip" title="<?php esc_html_e('Specify how many images to generate and insert throughout the content. More images can improve engagement but may increase generation time.', 'codrva-inkflow'); ?>">?</span>
                            </label>
                            <input type="number" id="image_count" name="image_count" value="2" min="0" max="10">
                            <p class="description"><?php esc_html_e('How many images to generate and insert into the content (0-10).', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="blogforge-ai-form-row">
                            <label for="image_placement">
                                <?php esc_html_e('Inline Image Placement', 'codrva-inkflow'); ?>
                                <span class="blogforge-help-tooltip" title="<?php esc_attr_e('Choose where the in-between images are inserted into the article.', 'codrva-inkflow'); ?>">?</span>
                            </label>
                            <select id="image_placement" name="image_placement">
                                <option value="headings" selected><?php esc_html_e('After each section heading', 'codrva-inkflow'); ?></option>
                                <option value="top_headings"><?php esc_html_e('After the first few headings', 'codrva-inkflow'); ?></option>
                                <option value="evenly"><?php esc_html_e('Evenly throughout the article', 'codrva-inkflow'); ?></option>
                                <option value="manual_select"><?php esc_html_e('Let me choose which sections get images', 'codrva-inkflow'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Where to place the in-between images. Choose "Let me choose which sections get images" to pick specific sections after the article is generated.', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Message container for form actions -->
            <div id="form-messages" class="blogforge-ai-form-messages">
            </div>

            <!-- Section picker (shown after generation when "Let me choose sections" is selected) -->
            <div id="bfa-section-picker" class="blogforge-ai-section-picker" style="display:none;">
                <h3><?php esc_html_e('Choose sections for inline images', 'codrva-inkflow'); ?></h3>
                <p class="description"><?php esc_html_e('Tick the sections you want an image generated for, then click the button below.', 'codrva-inkflow'); ?></p>
                <div id="bfa-section-list" class="blogforge-ai-section-list"></div>
                <p>
                    <button type="button" id="bfa-generate-section-images" class="blogforge-ai-btn primary">
                        <span class="dashicons dashicons-format-image"></span>
                        <?php esc_html_e('Generate images for selected sections', 'codrva-inkflow'); ?>
                    </button>
                </p>
            </div>
            <div class="blogforge-ai-form-row">
                <button type="submit" class="blogforge-ai-btn primary">
                    <span class="dashicons dashicons-admin-customizer"></span>
                    <span class="bf-loading bf-hidden" id="generate-loading"></span>
                    <?php esc_html_e('Generate Content', 'codrva-inkflow'); ?>
                </button>
                <button type="button" class="blogforge-ai-btn secondary" onclick="document.getElementById('csv-upload').classList.toggle('bf-hidden')">
                    <span class="dashicons dashicons-upload"></span>
                    <?php esc_html_e('Bulk CSV Upload', 'codrva-inkflow'); ?></button>
            </div>
        </form>
        </div>
    </div>

    <!-- CSV Upload Section -->
    <div id="csv-upload" class="blogforge-ai-card bf-hidden">
        <div class="card-header">
            <h3><span class="dashicons dashicons-upload"></span><?php esc_html_e('Bulk CSV Upload', 'codrva-inkflow'); ?></h3>
            <div class="header-actions">
                <button type="button" class="card-toggle-btn" data-target="csv-upload-content">
                    <span class="dashicons dashicons-arrow-up-alt2"></span>
                </button>
            </div>
        </div>
        <div class="card-content" id="csv-upload-content">
            <p><?php esc_html_e('Upload a CSV file with columns: title, primary_keyword, secondary_keywords, tone, word_length, format, language, custom_prompt', 'codrva-inkflow'); ?></p>
            <form id="csv-upload-form" method="post" enctype="multipart/form-data">
            <?php wp_nonce_field('blogforge_ai_nonce', 'blogforge_nonce'); ?>
            <div class="blogforge-ai-form-row">
                <label for="csv_file"><?php esc_html_e('CSV File', 'codrva-inkflow'); ?></label>
                <input type="file" id="csv_file" name="csv_file" accept=".csv">
            </div>
            <div class="blogforge-ai-form-row">
                <button type="submit" class="button button-primary">
                    <?php esc_html_e('Upload & Process', 'codrva-inkflow'); ?>
                </button>
                <button type="button" class="button" onclick="document.getElementById('csv-upload').classList.add('bf-hidden')">
                    <?php esc_html_e('Cancel', 'codrva-inkflow'); ?>
                </button>
            </div>
            </form>
        </div>
    </div>

    <?php require_once BLOGFORGE_AI_ADMIN_DIR . 'partials/footer-card.php'; ?>
</div>
