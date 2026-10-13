<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound
?>
<?php

/**
 * Codrva Inkflow Settings
 * 
 * @package CodrvaAIBlog
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}


// Permission check is handled by WordPress admin menu system
// The 'manage_options' capability is already checked in add_submenu_page()
// Additional check for extra security
if (!function_exists('current_user_can') || !current_user_can('manage_options')) {
    $message = 'You do not have sufficient permissions to access this page.';
    wp_die( esc_html( $message ) );
}

// Helper function to display API keys securely
function codrva_inkflow_display_api_key( $apiKey )
{
    if (empty($apiKey)) {
        return '';
    }

    // The compatibility object already provides decrypted keys, so we just need to mask them
    if (strlen($apiKey) > 12) {
        return substr($apiKey, 0, 8) . str_repeat('•', strlen($apiKey) - 12) . substr($apiKey, -4);
    } else {
        // For shorter keys, show first 4 and mask the rest
        return substr($apiKey, 0, 4) . str_repeat('•', max(0, strlen($apiKey) - 4));
    }
}

// Load current settings
try {
    $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
    $settings = $settingsManager->getCompatibilityObject();
} catch (Exception $e) {
    // If settings can't be loaded, create empty compatibility object
    $settings = (object) array(
        'aiProviders' => array(),
        'imageProviders' => array(),
        'seoSettings' => array(),
        'securitySettings' => array(),
        'performanceSettings' => array(),
        'loggingSettings' => array()
    );
    if (class_exists('CodrvaInkflow_Logger')) {
        CodrvaInkflow_Logger::error('Failed to load settings: ' . $e->getMessage());
    }
}
?>

<div class="codrva-inkflow-admin">
    <?php if (isset($message)): ?>
        <div class="notice notice-<?php echo esc_attr($messageType); ?> is-dismissible">
            <p><?php echo esc_html($message); ?></p>
        </div>
    <?php endif; ?>

    <div class="codrva-inkflow-header">
        <h1>
            <span class="dashicons dashicons-admin-settings"></span>
            <?php esc_html_e('Codrva Inkflow Settings', 'codrva-inkflow'); ?>
        </h1>
        <p><?php esc_html_e('Configure AI providers, SEO settings, security options, and performance parameters.', 'codrva-inkflow'); ?></p>
    </div>

    <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/header-banner.php'; ?>

    <div class="codrva-inkflow-tabs">
        <div class="codrva-inkflow-tab-nav">
            <button class="active" data-tab="ai-providers"><?php esc_html_e('AI Providers', 'codrva-inkflow'); ?></button>
            <button data-tab="image-providers"><?php esc_html_e('Image Providers', 'codrva-inkflow'); ?></button>
            <button data-tab="seo-settings"><?php esc_html_e('SEO Settings', 'codrva-inkflow'); ?></button>
            <button data-tab="security-settings"><?php esc_html_e('Security', 'codrva-inkflow'); ?></button>
            <button data-tab="performance-settings"><?php esc_html_e('Performance', 'codrva-inkflow'); ?></button>
            <button data-tab="logging-settings"><?php esc_html_e('Logging', 'codrva-inkflow'); ?></button>
            <button data-tab="ai-disclosure"><?php esc_html_e('AI Disclosure', 'codrva-inkflow'); ?></button>
        </div>

        <form method="post" id="codrva-inkflow-settings-form" novalidate>
            <?php wp_nonce_field('codrva_inkflow_nonce', 'codrva_inkflow_nonce'); ?>

            <div id="form-messages"></div>

            <div class="codrva-inkflow-tab-container">
                <!-- AI Providers Tab -->
                <div id="ai-providers" class="codrva-inkflow-tab-content active">
                    <h2><?php esc_html_e('AI Provider Configuration', 'codrva-inkflow'); ?></h2>
                    <div class="tab-description">
                        <p><?php esc_html_e('Configure your AI providers to power content generation. You can enable multiple providers and set their priority order. Codrva Inkflow will automatically failover to the next provider if one becomes unavailable.', 'codrva-inkflow'); ?></p>
                    </div>

                    <?php
                    $codrva_inkflow_wp_ai_available = CodrvaInkflow_WordPressAI::available();
                    $codrva_inkflow_wp_ai_ready = $codrva_inkflow_wp_ai_available && CodrvaInkflow_WordPressAI::canGenerateText();
                    $codrva_inkflow_wp_ai_mode = CodrvaInkflow_WordPressAI::mode();
                    ?>
                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('WordPress AI connection', 'codrva-inkflow'); ?></h3>
                        <div class="section-description">
                            <p>
                                <?php if (!$codrva_inkflow_wp_ai_available) : ?>
                                    <?php esc_html_e('Needs WordPress 7.0 or newer. Until then, add an API key for one of the providers below.', 'codrva-inkflow'); ?>
                                <?php elseif ($codrva_inkflow_wp_ai_ready) : ?>
                                    <strong><?php esc_html_e('Connected.', 'codrva-inkflow'); ?></strong>
                                    <?php esc_html_e('This site has an AI connector that can write text, so Inkflow can use it without its own API key.', 'codrva-inkflow'); ?>
                                <?php else : ?>
                                    <?php esc_html_e('WordPress can connect to AI providers itself. Set one up in', 'codrva-inkflow'); ?>
                                    <a href="<?php echo esc_url(admin_url('options-connectors.php')); ?>"><?php esc_html_e('Settings > Connectors', 'codrva-inkflow'); ?></a>
                                    <?php esc_html_e('and Inkflow can use it without its own API key.', 'codrva-inkflow'); ?>
                                <?php endif; ?>
                            </p>
                        </div>
                        <div class="codrva-inkflow-form-row">
                            <label for="wordpress_ai_mode"><?php esc_html_e('Use the site\'s WordPress AI connection', 'codrva-inkflow'); ?></label>
                            <select id="wordpress_ai_mode" name="wordpress_ai_mode" <?php disabled(!$codrva_inkflow_wp_ai_available); ?>>
                                <option value="fallback" <?php selected($codrva_inkflow_wp_ai_mode, 'fallback'); ?>><?php esc_html_e('Only if the providers below fail or none is set up (recommended)', 'codrva-inkflow'); ?></option>
                                <option value="first" <?php selected($codrva_inkflow_wp_ai_mode, 'first'); ?>><?php esc_html_e('First, before the providers below', 'codrva-inkflow'); ?></option>
                                <option value="off" <?php selected($codrva_inkflow_wp_ai_mode, 'off'); ?>><?php esc_html_e('Never', 'codrva-inkflow'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Requests use the provider, model and billing set up in Settings > Connectors.', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>

                    <div class="codrva-inkflow-provider-grid">
                    <!-- OpenAI -->
                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('OpenAI (GPT-5 family)', 'codrva-inkflow'); ?></h3>
                        <div class="provider-description">
                            <p><?php esc_html_e('OpenAI GPT models. GPT-5 mini gives strong long-form writing at low cost.', 'codrva-inkflow'); ?></p>
                            <div class="provider-features">
                                <span class="feature-badge"><?php esc_html_e('Latest Models', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('Creative Writing', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('Cost Effective', 'codrva-inkflow'); ?></span>
                            </div>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label>
                                <input type="checkbox" name="ai_providers[openai][enabled]" value="1" <?php checked($settings->aiProviders['openai']['enabled'] ?? false, true); ?>>
                                <?php esc_html_e('Enable OpenAI', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Enable this provider to use OpenAI models for content generation. Requires a valid API key.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="openai_api_key"><?php esc_html_e('API Key', 'codrva-inkflow'); ?></label> 
                            <div class="codrva-inkflow-api-key">
                                <input type="password" id="openai_api_key" name="ai_providers[openai][api_key]" autocomplete="new-password"
                                    value="<?php echo esc_attr(codrva_inkflow_display_api_key($settings->aiProviders['openai']['api_key'] ?? '')); ?>"
                                    placeholder="<?php esc_html_e('sk-...', 'codrva-inkflow'); ?>">
                                <button type="button" class="toggle-visibility">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <p class="description" style="margin-top: 8px;">
                                <?php esc_html_e('Your OpenAI API key (starts with "sk-"). Get it from', 'codrva-inkflow'); ?>
                                <a href="https://platform.openai.com/api-keys" target="_blank"><?php esc_html_e('OpenAI Platform', 'codrva-inkflow'); ?></a>.
                                <?php esc_html_e('Keep this secure and never share it publicly.', 'codrva-inkflow'); ?>
                                <?php if (!empty($settings->aiProviders['openai']['api_key'])): ?>
                                    <span class="codrva-inkflow-saved-badge" style="color: #46b450; font-weight: 600; margin-left: 10px;">
                                        <span class="dashicons dashicons-yes"></span> <?php esc_html_e('Key Saved & Active', 'codrva-inkflow'); ?>
                                    </span>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="openai_model"><?php esc_html_e('Model Selection', 'codrva-inkflow'); ?></label>
                            <?php $codrva_inkflow_saved_model = $settings->aiProviders['openai']['settings']['model'] ?? ''; $codrva_inkflow_catalog = CodrvaInkflow_Models::catalog()['openai']; $codrva_inkflow_custom = ($codrva_inkflow_saved_model !== '' && !isset($codrva_inkflow_catalog[$codrva_inkflow_saved_model]) && !CodrvaInkflow_Models::isRetired('openai', $codrva_inkflow_saved_model)) ? $codrva_inkflow_saved_model : ''; ?>
                            <select id="openai_model" name="ai_providers[openai][model]">
                                <?php foreach ($codrva_inkflow_catalog as $codrva_inkflow_id => $codrva_inkflow_label) : ?>
                                    <option value="<?php echo esc_attr($codrva_inkflow_id); ?>" <?php selected(CodrvaInkflow_Models::resolve('openai', $codrva_inkflow_saved_model), $codrva_inkflow_id); ?>><?php echo esc_html($codrva_inkflow_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label for="openai_custom_model" class="screen-reader-text"><?php esc_html_e('Or type a model ID', 'codrva-inkflow'); ?></label>
                            <input type="text" id="openai_custom_model" name="ai_providers[openai][custom_model]" value="<?php echo esc_attr($codrva_inkflow_custom); ?>" class="regular-text" placeholder="<?php esc_attr_e('Or type a newer model ID (optional)', 'codrva-inkflow'); ?>" style="margin-top:6px">
                            <p class="description">
                                <?php esc_html_e('Choose the OpenAI model for content generation.', 'codrva-inkflow'); ?>
                                <br><strong><?php esc_html_e('Recommended:', 'codrva-inkflow'); ?></strong> <?php esc_html_e('GPT-5 mini offers the best balance of quality, speed and cost for blog content. The box below takes a newer model ID if OpenAI releases one.', 'codrva-inkflow'); ?>
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="openai_priority"><?php esc_html_e('Priority Level', 'codrva-inkflow'); ?></label>
                            <input type="number" id="openai_priority" name="ai_providers[openai][priority]"
                                value="<?php echo esc_attr($settings->aiProviders['openai']['priority'] ?? 1); ?>"
                                min="1" max="10">
                            <p class="description"><?php esc_html_e('Priority order (1-10). Lower numbers = higher priority. The system will try providers in priority order, starting with 1.', 'codrva-inkflow'); ?></p>
                        </div>

                        <input type="hidden" name="ai_providers[openai][name]" value="OpenAI">
                    </div>

                    <!-- Google Gemini -->
                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Google Gemini (2.5 Flash, 2.5 Pro)', 'codrva-inkflow'); ?></h3>
                        <div class="provider-description">
                            <p><?php esc_html_e('Google Gemini models with long context and fast generation.', 'codrva-inkflow'); ?></p>
                            <div class="provider-features">
                                <span class="feature-badge"><?php esc_html_e('Large Context', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('Fast Generation', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('Latest Models', 'codrva-inkflow'); ?></span>
                            </div>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label>
                                <input type="checkbox" name="ai_providers[gemini][enabled]" value="1" <?php checked($settings->aiProviders['gemini']['enabled'] ?? false, true); ?>>
                                <?php esc_html_e('Enable Google Gemini', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Enable Google\'s Gemini Pro model for content generation. Great for factual and research-based content.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="gemini_api_key"><?php esc_html_e('API Key', 'codrva-inkflow'); ?></label>
                            <div class="codrva-inkflow-api-key">
                                <input type="password" id="gemini_api_key" name="ai_providers[gemini][api_key]" autocomplete="new-password"
                                    value="<?php
                                            echo esc_attr(codrva_inkflow_display_api_key($settings->aiProviders['gemini']['api_key'] ?? ''));
                                            ?>"
                                    placeholder="<?php esc_html_e('AIza...', 'codrva-inkflow'); ?>">
                                <button type="button" class="toggle-visibility">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <p class="description" style="margin-top: 8px;">
                                <?php esc_html_e('Your Google AI API key (starts with "AIza"). Get it from', 'codrva-inkflow'); ?>
                                <a href="https://makersuite.google.com/app/apikey" target="_blank"><?php esc_html_e('Google AI Studio', 'codrva-inkflow'); ?></a>.
                                <?php esc_html_e('A free API quota is available on the basic tier.', 'codrva-inkflow'); ?>
                                <?php if (!empty($settings->aiProviders['gemini']['api_key'])): ?>
                                    <span class="codrva-inkflow-saved-badge" style="color: #46b450; font-weight: 600; margin-left: 10px;">
                                        <span class="dashicons dashicons-yes"></span> <?php esc_html_e('Key Saved & Active', 'codrva-inkflow'); ?>
                                    </span>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="gemini_model"><?php esc_html_e('Model Selection', 'codrva-inkflow'); ?></label>
                            <?php $codrva_inkflow_saved_model = $settings->aiProviders['gemini']['settings']['model'] ?? ''; $codrva_inkflow_catalog = CodrvaInkflow_Models::catalog()['gemini']; $codrva_inkflow_custom = ($codrva_inkflow_saved_model !== '' && !isset($codrva_inkflow_catalog[$codrva_inkflow_saved_model]) && !CodrvaInkflow_Models::isRetired('gemini', $codrva_inkflow_saved_model)) ? $codrva_inkflow_saved_model : ''; ?>
                            <select id="gemini_model" name="ai_providers[gemini][model]">
                                <?php foreach ($codrva_inkflow_catalog as $codrva_inkflow_id => $codrva_inkflow_label) : ?>
                                    <option value="<?php echo esc_attr($codrva_inkflow_id); ?>" <?php selected(CodrvaInkflow_Models::resolve('gemini', $codrva_inkflow_saved_model), $codrva_inkflow_id); ?>><?php echo esc_html($codrva_inkflow_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label for="gemini_custom_model" class="screen-reader-text"><?php esc_html_e('Or type a model ID', 'codrva-inkflow'); ?></label>
                            <input type="text" id="gemini_custom_model" name="ai_providers[gemini][custom_model]" value="<?php echo esc_attr($codrva_inkflow_custom); ?>" class="regular-text" placeholder="<?php esc_attr_e('Or type a newer model ID (optional)', 'codrva-inkflow'); ?>" style="margin-top:6px">
                            <p class="description">
                                <?php esc_html_e('Choose the Google Gemini model for content generation.', 'codrva-inkflow'); ?>
                                <br><strong><?php esc_html_e('Recommended:', 'codrva-inkflow'); ?></strong> <?php esc_html_e('Gemini 2.5 Flash gives good quality at low cost with fast generation.', 'codrva-inkflow'); ?>
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="gemini_priority"><?php esc_html_e('Priority Level', 'codrva-inkflow'); ?></label>
                            <input type="number" id="gemini_priority" name="ai_providers[gemini][priority]"
                                value="<?php echo esc_attr($settings->aiProviders['gemini']['priority'] ?? 2); ?>"
                                min="1" max="10">
                            <p class="description"><?php esc_html_e('Set the priority for this provider. Recommended as secondary (2) for cost-effective backup.', 'codrva-inkflow'); ?></p>
                        </div>

                        <input type="hidden" name="ai_providers[gemini][name]" value="Google Gemini">
                    </div>

                    <!-- Anthropic Claude -->
                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Anthropic Claude (Sonnet, Opus, Haiku)', 'codrva-inkflow'); ?></h3>
                        <div class="provider-description">
                            <p><?php esc_html_e('Anthropic Claude models are strong at long-form writing and following detailed instructions.', 'codrva-inkflow'); ?></p>
                            <div class="provider-features">
                                <span class="feature-badge"><?php esc_html_e('Advanced Reasoning', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('Long Form', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('Latest Models', 'codrva-inkflow'); ?></span>
                            </div>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label>
                                <input type="checkbox" name="ai_providers[claude][enabled]" value="1" <?php checked($settings->aiProviders['claude']['enabled'] ?? false, true); ?>>
                                <?php esc_html_e('Enable Anthropic Claude', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Enable Claude for safe, helpful content generation with excellent long-form writing capabilities.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="claude_api_key"><?php esc_html_e('API Key', 'codrva-inkflow'); ?></label>
                            <div class="codrva-inkflow-api-key">
                                <input type="password" id="claude_api_key" name="ai_providers[claude][api_key]" autocomplete="new-password"
                                    value="<?php
                                            echo esc_attr(codrva_inkflow_display_api_key($settings->aiProviders['claude']['api_key'] ?? ''));
                                            ?>"
                                    placeholder="<?php esc_html_e('sk-ant-...', 'codrva-inkflow'); ?>">
                                <button type="button" class="toggle-visibility">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <p class="description" style="margin-top: 8px;">
                                <?php esc_html_e('Your Anthropic API key (starts with "sk-ant-"). Get it from', 'codrva-inkflow'); ?>
                                <a href="https://console.anthropic.com/" target="_blank"><?php esc_html_e('Anthropic Console', 'codrva-inkflow'); ?></a>.
                                <?php esc_html_e('Requires account approval and credit setup.', 'codrva-inkflow'); ?>
                                <?php if (!empty($settings->aiProviders['claude']['api_key'])): ?>
                                    <span class="codrva-inkflow-saved-badge" style="color: #46b450; font-weight: 600; margin-left: 10px;">
                                        <span class="dashicons dashicons-yes"></span> <?php esc_html_e('Key Saved & Active', 'codrva-inkflow'); ?>
                                    </span>
                                <?php endif; ?>
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="claude_model"><?php esc_html_e('Model Selection', 'codrva-inkflow'); ?></label>
                            <?php $codrva_inkflow_saved_model = $settings->aiProviders['claude']['settings']['model'] ?? ''; $codrva_inkflow_catalog = CodrvaInkflow_Models::catalog()['claude']; $codrva_inkflow_custom = ($codrva_inkflow_saved_model !== '' && !isset($codrva_inkflow_catalog[$codrva_inkflow_saved_model]) && !CodrvaInkflow_Models::isRetired('claude', $codrva_inkflow_saved_model)) ? $codrva_inkflow_saved_model : ''; ?>
                            <select id="claude_model" name="ai_providers[claude][model]">
                                <?php foreach ($codrva_inkflow_catalog as $codrva_inkflow_id => $codrva_inkflow_label) : ?>
                                    <option value="<?php echo esc_attr($codrva_inkflow_id); ?>" <?php selected(CodrvaInkflow_Models::resolve('claude', $codrva_inkflow_saved_model), $codrva_inkflow_id); ?>><?php echo esc_html($codrva_inkflow_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                            <label for="claude_custom_model" class="screen-reader-text"><?php esc_html_e('Or type a model ID', 'codrva-inkflow'); ?></label>
                            <input type="text" id="claude_custom_model" name="ai_providers[claude][custom_model]" value="<?php echo esc_attr($codrva_inkflow_custom); ?>" class="regular-text" placeholder="<?php esc_attr_e('Or type a newer model ID (optional)', 'codrva-inkflow'); ?>" style="margin-top:6px">
                            <p class="description">
                                <?php esc_html_e('Choose the Anthropic Claude model for content generation.', 'codrva-inkflow'); ?>
                                <br><strong><?php esc_html_e('Recommended:', 'codrva-inkflow'); ?></strong> <?php esc_html_e('Claude Sonnet 5.5 offers the best quality for the cost for long-form content.', 'codrva-inkflow'); ?>
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="claude_priority"><?php esc_html_e('Priority Level', 'codrva-inkflow'); ?></label>
                            <input type="number" id="claude_priority" name="ai_providers[claude][priority]"
                                value="<?php echo esc_attr($settings->aiProviders['claude']['priority'] ?? 3); ?>"
                                min="1" max="10">
                            <p class="description"><?php esc_html_e('Set priority for Claude. Recommended as tertiary (3) for specialized long-form content needs.', 'codrva-inkflow'); ?></p>
                        </div>

                        <input type="hidden" name="ai_providers[claude][name]" value="Anthropic Claude">
                    </div>
                    </div><!-- /.codrva-inkflow-provider-grid -->
                </div>

                <!-- Image Providers Tab -->
                <div id="image-providers" class="codrva-inkflow-tab-content">
                    <h2><?php esc_html_e('Image Provider Configuration', 'codrva-inkflow'); ?></h2>
                    <div class="tab-description">
                        <p><?php esc_html_e('Configure AI image generation providers to automatically create featured images and inline graphics for your content. Multiple providers ensure reliability and style variety.', 'codrva-inkflow'); ?></p>
                    </div>

                    <!-- DALL-E (OpenAI) -->
                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('DALL-E (OpenAI)', 'codrva-inkflow'); ?></h3>
                        <div class="provider-description">
                            <p><?php esc_html_e('OpenAI\'s DALL-E creates high-quality, photorealistic images with excellent prompt understanding and text rendering capabilities.', 'codrva-inkflow'); ?></p>
                            <div class="provider-features">
                                <span class="feature-badge"><?php esc_html_e('Photorealistic', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('Text Rendering', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('High Quality', 'codrva-inkflow'); ?></span>
                            </div>
                        </div>

                        <div class="codrva-inkflow-form-row provider-enable-row">
                            <div class="provider-enable-container">
                                <div class="provider-checkbox-wrapper">
                                    <label class="provider-enable-label">
                                        <input type="checkbox" name="image_providers[dalle][enabled]" value="1" <?php checked($settings->imageProviders['dalle']['enabled'] ?? false, true); ?>>
                                        <span class="provider-name"><?php esc_html_e('Enable DALL-E', 'codrva-inkflow'); ?></span>
                                        <?php if (isset($settings->imageProviders['dalle']['auto_available']) && $settings->imageProviders['dalle']['auto_available']): ?>
                                            <span class="auto-available-badge">
                                                <span class="dashicons dashicons-yes-alt"></span>
                                                <?php esc_html_e('Ready to use', 'codrva-inkflow'); ?>
                                            </span>
                                        <?php endif; ?>
                                    </label>
                                </div>

                                <div class="provider-status-info">
                                    <?php if (isset($settings->imageProviders['dalle']['auto_available']) && $settings->imageProviders['dalle']['auto_available']): ?>
                                        <div class="status-message success">
                                            <span class="dashicons dashicons-admin-network"></span>
                                            <div class="status-text">
                                                <strong><?php esc_html_e('OpenAI API Key Detected', 'codrva-inkflow'); ?></strong>
                                                <p><?php esc_html_e('Your OpenAI API key is configured and ready to use for image generation. Simply enable DALL-E above.', 'codrva-inkflow'); ?></p>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <div class="status-message info">
                                            <span class="dashicons dashicons-info"></span>
                                            <div class="status-text">
                                                <strong><?php esc_html_e('Requires OpenAI API Key', 'codrva-inkflow'); ?></strong>
                                                <p><?php esc_html_e('Configure your OpenAI API key in the AI Providers tab first, then return here to enable DALL-E.', 'codrva-inkflow'); ?></p>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="dalle_model"><?php esc_html_e('Model Selection', 'codrva-inkflow'); ?></label>
                            <select id="dalle_model" name="image_providers[dalle][model]">
                                <option value="gpt-image-1" <?php selected($settings->imageProviders['dalle']['settings']['model'] ?? 'gpt-image-1', 'gpt-image-1'); ?>>
                                    GPT Image 1 (<?php esc_html_e('Recommended - current OpenAI image model', 'codrva-inkflow'); ?>)
                                </option>
                                <option value="gpt-image-1-mini" <?php selected($settings->imageProviders['dalle']['settings']['model'] ?? '', 'gpt-image-1-mini'); ?>>
                                    GPT Image 1 Mini (<?php esc_html_e('Faster, lower cost', 'codrva-inkflow'); ?>)
                                </option>
                                <option value="gpt-image-2" <?php selected($settings->imageProviders['dalle']['settings']['model'] ?? '', 'gpt-image-2'); ?>>
                                    GPT Image 2 (<?php esc_html_e('Newest, highest quality', 'codrva-inkflow'); ?>)
                                </option>
                            </select>
                            <p class="description"><?php esc_html_e('OpenAI retired the DALL-E models on current API keys; the gpt-image models are used instead (uses your OpenAI API key).', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="dalle_size"><?php esc_html_e('Image Size', 'codrva-inkflow'); ?></label> 
                            <select id="dalle_size" name="image_providers[dalle][size]">
                                <option value="1024x1024" <?php selected($settings->imageProviders['dalle']['settings']['size'] ?? '1024x1024', '1024x1024'); ?>>1024x1024 (Square)</option>
                                <option value="1536x1024" <?php selected($settings->imageProviders['dalle']['settings']['size'] ?? '', '1536x1024'); ?>>1536x1024 (Landscape)</option>
                                <option value="1024x1536" <?php selected($settings->imageProviders['dalle']['settings']['size'] ?? '', '1024x1536'); ?>>1024x1536 (Portrait)</option>
                            </select>
                            <p class="description"><?php esc_html_e('Featured images are generated in landscape automatically for better headers; this size applies to inline images.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="dalle_quality"><?php esc_html_e('Image Quality', 'codrva-inkflow'); ?></label>
                            <select id="dalle_quality" name="image_providers[dalle][quality]">
                                <?php $dq = $settings->imageProviders['dalle']['settings']['quality'] ?? 'auto'; ?>
                                <option value="auto" <?php selected($dq, 'auto'); ?>><?php esc_html_e('Auto (recommended)', 'codrva-inkflow'); ?></option>
                                <option value="low" <?php selected($dq, 'low'); ?>><?php esc_html_e('Low (fastest, cheapest)', 'codrva-inkflow'); ?></option>
                                <option value="medium" <?php selected($dq, 'medium'); ?>><?php esc_html_e('Medium', 'codrva-inkflow'); ?></option>
                                <option value="high" <?php selected($dq, 'high'); ?>><?php esc_html_e('High (best detail, higher cost)', 'codrva-inkflow'); ?></option>
                            </select>
                            <p class="description"><?php esc_html_e('Higher quality produces more detailed images at greater cost and slightly slower generation.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="dalle_priority"><?php esc_html_e('Priority Level', 'codrva-inkflow'); ?></label>
                            <input type="number" id="dalle_priority" name="image_providers[dalle][priority]"
                                value="<?php echo esc_attr($settings->imageProviders['dalle']['priority'] ?? 1); ?>"
                                min="1" max="10">
                        </div>

                        <input type="hidden" name="image_providers[dalle][name]" value="DALL-E">
                    </div>

                    <!-- Stability AI -->
                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Stability AI', 'codrva-inkflow'); ?></h3>
                        <div class="provider-description">
                            <p><?php esc_html_e('Stable Diffusion models offering great artistic flexibility, style customization, and competitive pricing with commercial usage rights.', 'codrva-inkflow'); ?></p>
                            <div class="provider-features">
                                <span class="feature-badge"><?php esc_html_e('Artistic Styles', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('Cost Effective', 'codrva-inkflow'); ?></span>
                                <span class="feature-badge"><?php esc_html_e('Commercial Rights', 'codrva-inkflow'); ?></span>
                            </div>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label>
                                <input type="checkbox" name="image_providers[stability][enabled]" value="1" <?php checked($settings->imageProviders['stability']['enabled'] ?? false, true); ?>>
                                <?php esc_html_e('Enable Stability AI', 'codrva-inkflow'); ?>
                            </label>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="stability_api_key"><?php esc_html_e('API Key', 'codrva-inkflow'); ?></label>
                            <div class="codrva-inkflow-api-key">
                                <input type="password" id="stability_api_key" name="image_providers[stability][api_key]" autocomplete="new-password"
                                    value="<?php
                                            echo esc_attr(codrva_inkflow_display_api_key($settings->imageProviders['stability']['api_key'] ?? ''));
                                            ?>"
                                    placeholder="<?php esc_html_e('sk-...', 'codrva-inkflow'); ?>">
                                <button type="button" class="toggle-visibility">
                                    <i class="fas fa-eye"></i>
                                </button>
                            </div>
                            <p class="description" style="margin-top: 8px;">
                                <?php esc_html_e('Get your API key from', 'codrva-inkflow'); ?>
                                <a href="https://platform.stability.ai/account/keys" target="_blank"><?php esc_html_e('Stability AI Platform', 'codrva-inkflow'); ?></a>.
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="stability_engine"><?php esc_html_e('Engine Selection', 'codrva-inkflow'); ?></label>
                            <select id="stability_engine" name="image_providers[stability][engine]">
                                <?php $codrva_inkflow_engine = $settings->imageProviders['stability']['settings']['engine'] ?? 'core'; ?>
                                <?php foreach (CodrvaInkflow_StabilityProvider::MODELS as $codrva_inkflow_id => $codrva_inkflow_label) : ?>
                                    <option value="<?php echo esc_attr($codrva_inkflow_id); ?>" <?php selected(isset(CodrvaInkflow_StabilityProvider::MODELS[$codrva_inkflow_engine]) ? $codrva_inkflow_engine : 'core', $codrva_inkflow_id); ?>><?php echo esc_html($codrva_inkflow_label); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="stability_priority"><?php esc_html_e('Priority Level', 'codrva-inkflow'); ?></label>
                            <input type="number" id="stability_priority" name="image_providers[stability][priority]"
                                value="<?php echo esc_attr($settings->imageProviders['stability']['priority'] ?? 2); ?>"
                                min="1" max="10">
                        </div>

                        <input type="hidden" name="image_providers[stability][name]" value="Stability AI">
                    </div>

                </div>

                <!-- SEO Settings Tab -->
                <div id="seo-settings" class="codrva-inkflow-tab-content">
                    <h2><?php esc_html_e('SEO Configuration', 'codrva-inkflow'); ?></h2>
                    <div class="tab-description">
                        <p><?php esc_html_e('Optimize your content for search engines with advanced SEO features. These settings help improve your content\'s visibility and ranking in search results.', 'codrva-inkflow'); ?></p>
                    </div>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('LSI Keywords (Latent Semantic Indexing)', 'codrva-inkflow'); ?></h3>
                        <div class="section-description">
                            <p><?php esc_html_e('LSI keywords are semantically related terms that help search engines understand your content context better. This improves topical relevance and can boost rankings.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label>
                                <input type="checkbox" name="seo_settings[enable_lsi]" value="1" <?php checked($settings->seoSettings['enable_lsi'] ?? true, true); ?>>
                                <?php esc_html_e('Suggest related terms to the AI', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Finds terms related to your keyword and asks the AI to use them where they fit naturally. Nothing is inserted into the finished text.', 'codrva-inkflow'); ?></p>
                        </div>


                        <div class="codrva-inkflow-form-row">
                            <label for="lsi_api_provider"><?php esc_html_e('LSI Keyword Provider', 'codrva-inkflow'); ?></label>
                            <select id="lsi_api_provider" name="seo_settings[lsi_api_provider]">
                                <option value="local" <?php selected($settings->seoSettings['lsi_api_provider'] ?? 'local', 'local'); ?>><?php esc_html_e('Local (Built-in — No API needed)', 'codrva-inkflow'); ?></option>
                                <option value="textrazor" <?php selected($settings->seoSettings['lsi_api_provider'] ?? 'local', 'textrazor'); ?>><?php esc_html_e('TextRazor (API key required)', 'codrva-inkflow'); ?></option>
                            </select>
                            <p class="description">
                                <?php esc_html_e('Choose how LSI keywords are extracted. The built-in local method works without any API. For enhanced accuracy, you can optionally use TextRazor with your own API key.', 'codrva-inkflow'); ?>
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row lsi-api-key-row lsi-textrazor-key" style="<?php echo ($settings->seoSettings['lsi_api_provider'] ?? 'local') === 'textrazor' ? '' : 'display:none;'; ?>">
                            <label for="textrazor_api_key"><?php esc_html_e('TextRazor API Key', 'codrva-inkflow'); ?></label>
                            <input type="password" id="textrazor_api_key" name="seo_settings[textrazor_api_key]"
                                value="<?php echo !empty($settings->seoSettings['textrazor_api_key']) ? '••••••••••••••••' : ''; ?>"
                                placeholder="<?php esc_attr_e('Enter your TextRazor API key', 'codrva-inkflow'); ?>"
                                autocomplete="off">
                            <p class="description">
                                <?php
                                echo wp_kses(
                                    sprintf(
                                        /* translators: %s: TextRazor signup URL */
                                        __('Get your free API key (500 requests/day) from %s', 'codrva-inkflow'),
                                        '<a href="https://www.textrazor.com/signup" target="_blank" rel="noopener noreferrer">textrazor.com</a>'
                                    ),
                                    array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) )
                                );
                                ?>
                            </p>
                        </div>
                    </div>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Internal Linking Strategy', 'codrva-inkflow'); ?></h3>
                        <div class="section-description">
                            <p><?php esc_html_e('Internal links help distribute page authority, improve user navigation, and help search engines discover and index your content. They\'re crucial for SEO success.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label>
                                <input type="checkbox" name="seo_settings[enable_internal_linking]" value="1" <?php checked($settings->seoSettings['enable_internal_linking'] ?? true, true); ?>>
                                <?php esc_html_e('Enable automatic internal linking', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Automatically find and create internal links to relevant existing content on your site. Uses content similarity analysis to suggest the most contextually appropriate links with natural anchor text.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="max_internal_links"><?php esc_html_e('Maximum Internal Links per Post', 'codrva-inkflow'); ?></label>
                            <input type="number" id="max_internal_links" name="seo_settings[max_internal_links]"
                                value="<?php echo esc_attr($settings->seoSettings['max_internal_links'] ?? 5); ?>"
                                min="1" max="20">
                            <p class="description">
                                <?php esc_html_e('Limit the number of internal links per post to maintain readability and avoid over-optimization. Recommended: 3-7 links for most content lengths.', 'codrva-inkflow'); ?>
                                <br><strong><?php esc_html_e('SEO Tip:', 'codrva-inkflow'); ?></strong> <?php esc_html_e('Quality over quantity - fewer, more relevant links perform better than many random links.', 'codrva-inkflow'); ?>
                            </p>
                        </div>
                    </div>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Meta Descriptions & Schema Markup', 'codrva-inkflow'); ?></h3>
                        <div class="section-description">
                            <p><?php esc_html_e('Meta descriptions appear in search results and influence click-through rates. Schema markup helps search engines understand your content structure for rich snippets.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label>
                                <input type="checkbox" name="seo_settings[enable_schema_markup]" value="1" <?php checked($settings->seoSettings['enable_schema_markup'] ?? true, true); ?>>
                                <?php esc_html_e('Enable Schema markup for articles', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Add structured data markup to help search engines understand your content better. This can enable rich snippets, improve click-through rates, and enhance search visibility with features like article ratings, publish dates, and author information.', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                </div>

                <!-- Security Settings Tab -->
                <div id="security-settings" class="codrva-inkflow-tab-content">
                    <h2><?php esc_html_e('Security Configuration', 'codrva-inkflow'); ?></h2>
                    <div class="tab-description">
                        <p><?php esc_html_e('Protect your site and API resources with comprehensive security controls. These settings help prevent abuse while maintaining functionality for legitimate users.', 'codrva-inkflow'); ?></p>
                    </div>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Frontend Access Control', 'codrva-inkflow'); ?></h3>
                        <div class="section-description">
                            <p><?php esc_html_e('Control how visitors can interact with your AI content generation features. Frontend forms allow public content requests but should be carefully secured.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label>
                                <input type="checkbox" name="security_settings[enable_frontend_form]" value="1" <?php checked($settings->securitySettings['enable_frontend_form'] ?? false, true); ?>>
                                <?php esc_html_e('Enable frontend content generation form', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description">
                                <?php esc_html_e('Allow visitors to request content generation through a public form using the [codrva_inkflow_form] shortcode. ', 'codrva-inkflow'); ?>
                                <strong><?php esc_html_e('Warning:', 'codrva-inkflow'); ?></strong> <?php esc_html_e('This can consume API credits. Enable other security measures below to prevent abuse.', 'codrva-inkflow'); ?>
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label>
                                <input type="checkbox" name="security_settings[allow_public_submissions]" value="1" <?php checked($settings->securitySettings['allow_public_submissions'] ?? false, true); ?>>
                                <?php esc_html_e('Allow logged-out visitors to submit requests', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('When enabled, anonymous visitors can submit content requests (saved as Pending Review posts, never generated automatically). When disabled, only logged-in users with editing permissions can submit. A honeypot and per-IP rate limit always apply to public submissions.', 'codrva-inkflow'); ?></p>
                        </div>

                        <p class="description" style="margin-top:8px;"><?php esc_html_e('Note: public form submissions are always saved as Pending Review for an editor to approve before publishing.', 'codrva-inkflow'); ?></p>
                    </div>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Rate Limiting & Access Control', 'codrva-inkflow'); ?></h3>
                        <div class="section-description">
                            <p><?php esc_html_e('Prevent API abuse and control costs by limiting request frequency and restricting access to specific user roles. Essential for protecting your resources.', 'codrva-inkflow'); ?></p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="rate_limit_requests"><?php esc_html_e('Max Requests per Hour (per user)', 'codrva-inkflow'); ?></label>
                            <input type="number" id="rate_limit_requests" name="security_settings[rate_limit_requests]"
                                value="<?php echo esc_attr($settings->securitySettings['rate_limit_requests'] ?? 10); ?>"
                                min="1" max="100">
                            <p class="description">
                                <?php esc_html_e('Maximum number of content generation requests each user can make per hour. Helps prevent API abuse and controls costs.', 'codrva-inkflow'); ?>
                                <br><strong><?php esc_html_e('Recommended:', 'codrva-inkflow'); ?></strong> <?php esc_html_e('10-20 for most sites. Higher for content-heavy operations.', 'codrva-inkflow'); ?>
                            </p>
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="allowed_user_roles"><?php esc_html_e('Allowed User Roles', 'codrva-inkflow'); ?></label>
                            <select id="allowed_user_roles" name="security_settings[allowed_user_roles][]" multiple>
                                <?php 
                                $roles = [];
                                if (function_exists('wp_roles')) {
                                    $roles = wp_roles()->get_names();
                                } else {
                                    // Fallback for environments where wp_roles() might not be available
                                    $roles = ['administrator' => 'Administrator', 'editor' => 'Editor', 'author' => 'Author', 'contributor' => 'Contributor', 'subscriber' => 'Subscriber'];
                                }

                                $allowedRoles = $settings->securitySettings['allowed_user_roles'] ?? array('administrator');
                                foreach ($roles as $role => $name):
                                ?>
                                    <option value="<?php echo esc_attr($role); ?>"
                                        <?php selected(in_array($role, $allowedRoles), true); ?>>
                                        <?php echo esc_html($name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <p class="description">
                                <?php esc_html_e('Select which user roles can access AI content generation features. Hold Ctrl/Cmd to select multiple roles.', 'codrva-inkflow'); ?>
                                <br><strong><?php esc_html_e('Security Note:', 'codrva-inkflow'); ?></strong> <?php esc_html_e('Only grant access to trusted users as AI generation consumes API credits.', 'codrva-inkflow'); ?>
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Performance Settings Tab -->
                <div id="performance-settings" class="codrva-inkflow-tab-content">
                    <h2><?php esc_html_e('Performance Configuration', 'codrva-inkflow'); ?></h2>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Caching', 'codrva-inkflow'); ?></h3>

                        <div class="codrva-inkflow-form-row">
                            <label for="cache_duration"><?php esc_html_e('Cache Duration (seconds)', 'codrva-inkflow'); ?></label>
                            <input type="number" id="cache_duration" name="performance_settings[cache_duration]"
                                value="<?php echo esc_attr($settings->performanceSettings['cache_duration'] ?? 3600); ?>"
                                min="300" max="86400">
                            <p class="description"><?php esc_html_e('How long to cache API responses and generated content.', 'codrva-inkflow'); ?></p>
                        </div>

                    </div>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('API Requests', 'codrva-inkflow'); ?></h3>

                        <div class="codrva-inkflow-form-row">
                            <label for="request_timeout"><?php esc_html_e('Request Timeout (seconds)', 'codrva-inkflow'); ?></label>
                            <input type="number" id="request_timeout" name="performance_settings[request_timeout]"
                                value="<?php echo esc_attr($settings->performanceSettings['request_timeout'] ?? 120); ?>"
                                min="30" max="300">
                        </div>
                    </div>
                </div>

                <!-- Logging Settings Tab -->
                <div id="logging-settings" class="codrva-inkflow-tab-content">
                    <h2><?php esc_html_e('Logging Configuration', 'codrva-inkflow'); ?></h2>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Log Level', 'codrva-inkflow'); ?></h3>

                        <div class="codrva-inkflow-form-row">
                            <label for="log_level"><?php esc_html_e('Minimum Log Level', 'codrva-inkflow'); ?></label>
                            <select id="log_level" name="logging_settings[log_level]">
                                <option value="debug" <?php selected($settings->loggingSettings['log_level'] ?? 'info', 'debug'); ?>><?php esc_html_e('Debug', 'codrva-inkflow'); ?></option>
                                <option value="info" <?php selected($settings->loggingSettings['log_level'] ?? 'info', 'info'); ?>><?php esc_html_e('Info', 'codrva-inkflow'); ?></option>
                                <option value="warning" <?php selected($settings->loggingSettings['log_level'] ?? 'info', 'warning'); ?>><?php esc_html_e('Warning', 'codrva-inkflow'); ?></option>
                                <option value="error" <?php selected($settings->loggingSettings['log_level'] ?? 'info', 'error'); ?>><?php esc_html_e('Error', 'codrva-inkflow'); ?></option>
                            </select>
                        </div>

                    </div>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Log Management', 'codrva-inkflow'); ?></h3>

                        <div class="codrva-inkflow-form-row">
                            <label for="max_log_size"><?php esc_html_e('Maximum Log File Size (MB)', 'codrva-inkflow'); ?></label>
                            <input type="number" id="max_log_size" name="logging_settings[max_log_size]"
                                value="<?php echo esc_attr(($settings->loggingSettings['max_log_size'] ?? 10485760) / 1048576); ?>"
                                min="1" max="100" step="1">
                        </div>

                        <div class="codrva-inkflow-form-row">
                            <label for="log_retention_days"><?php esc_html_e('Log Retention (days)', 'codrva-inkflow'); ?></label>
                            <input type="number" id="log_retention_days" name="logging_settings[log_retention_days]"
                                value="<?php echo esc_attr($settings->loggingSettings['log_retention_days'] ?? 30); ?>"
                                min="1" max="365" step="1">
                        </div>
                    </div>
                </div>

                <div id="ai-disclosure" class="codrva-inkflow-tab-content">
                    <?php $codrva_inkflow_compliance = CodrvaInkflow_Compliance::settings(); ?>
                    <h2><?php esc_html_e('AI Disclosure and Safeguards', 'codrva-inkflow'); ?></h2>
                    <div class="tab-description">
                        <p><?php esc_html_e('Google asks for AI content to be reviewed by a person and suggests telling readers how AI was used. The EU AI Act (from 2 August 2026) requires a clear AI label on AI-written text that informs the public, unless a person has reviewed it and takes editorial responsibility. These settings help you meet those rules; you remain responsible for what you publish.', 'codrva-inkflow'); ?></p>
                    </div>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Reader label', 'codrva-inkflow'); ?></h3>
                        <div class="section-description">
                            <p><?php esc_html_e('A post counts as reviewed once an editor publishes, schedules or updates it in WordPress. Posts that Feed or Auto mode publish on their own are unreviewed and always show the AI label at the top.', 'codrva-inkflow'); ?></p>
                        </div>
                        <div class="codrva-inkflow-form-row">
                            <label for="label_text_unreviewed"><?php esc_html_e('Label on unreviewed AI posts (always shown)', 'codrva-inkflow'); ?></label>
                            <input type="text" id="label_text_unreviewed" name="compliance_settings[label_text_unreviewed]" class="large-text" maxlength="200"
                                value="<?php echo esc_attr($codrva_inkflow_compliance['label_text_unreviewed']); ?>">
                        </div>
                        <div class="codrva-inkflow-form-row">
                            <input type="hidden" name="compliance_settings[label_reviewed]" value="0">
                            <label>
                                <input type="checkbox" name="compliance_settings[label_reviewed]" value="1" <?php checked($codrva_inkflow_compliance['label_reviewed'], true); ?>>
                                <?php esc_html_e('Also label AI posts after an editor has reviewed them', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Optional. Being open about AI use builds reader trust.', 'codrva-inkflow'); ?></p>
                        </div>
                        <div class="codrva-inkflow-form-row">
                            <label for="label_text_reviewed"><?php esc_html_e('Label on reviewed AI posts', 'codrva-inkflow'); ?></label>
                            <input type="text" id="label_text_reviewed" name="compliance_settings[label_text_reviewed]" class="large-text" maxlength="200"
                                value="<?php echo esc_attr($codrva_inkflow_compliance['label_text_reviewed']); ?>">
                        </div>
                    </div>

                    <div class="codrva-inkflow-settings-section">
                        <h3><?php esc_html_e('Search safeguards', 'codrva-inkflow'); ?></h3>
                        <div class="codrva-inkflow-form-row">
                            <input type="hidden" name="compliance_settings[feed_noindex]" value="0">
                            <label>
                                <input type="checkbox" name="compliance_settings[feed_noindex]" value="1" <?php checked($codrva_inkflow_compliance['feed_noindex'], true); ?>>
                                <?php esc_html_e('Keep posts made from RSS feeds out of search results (noindex)', 'codrva-inkflow'); ?>
                            </label>
                            <p class="description"><?php esc_html_e('Recommended. Google treats republished feed content as low value and can act against it under its scaled content and scraping policies. Turn off only for feeds you have permission to republish and that you add real commentary to.', 'codrva-inkflow'); ?></p>
                        </div>
                        <div class="codrva-inkflow-form-row">
                            <label for="compliance_daily_cap"><?php esc_html_e('Most posts Feed and Auto mode may create per day (together)', 'codrva-inkflow'); ?></label>
                            <input type="number" id="compliance_daily_cap" name="compliance_settings[daily_cap]" min="1" max="<?php echo esc_attr(CodrvaInkflow_Compliance::DAILY_CAP_MAX); ?>"
                                value="<?php echo esc_attr($codrva_inkflow_compliance['daily_cap']); ?>">
                            <p class="description"><?php esc_html_e('Publishing large volumes of AI posts is what Google\'s scaled content abuse policy targets. Fewer, reviewed posts rank better.', 'codrva-inkflow'); ?></p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="codrva-inkflow-form-actions">
                <button type="submit" name="save_all_settings" class="codrva-inkflow-btn primary">
                    <span class="dashicons dashicons-saved"></span>
                    <?php esc_html_e('Save All Settings', 'codrva-inkflow'); ?>
                </button>
                <button type="button" id="test-connection" class="codrva-inkflow-btn secondary">
                    <span class="dashicons dashicons-admin-network"></span>
                    <?php esc_html_e('Test API Connections', 'codrva-inkflow'); ?>
                </button>
                <button type="button" id="reset-settings" class="codrva-inkflow-btn danger">
                    <span class="dashicons dashicons-update"></span>
                    <?php esc_html_e('Reset to Defaults', 'codrva-inkflow'); ?>
                </button>
                <button type="button" id="clear-database" class="codrva-inkflow-btn danger">
                    <span class="dashicons dashicons-trash"></span>
                    <?php esc_html_e('Clear Database', 'codrva-inkflow'); ?>
                </button>
            </div>

            <!-- Message container for form actions -->
            <div id="form-messages" class="codrva-inkflow-form-messages"></div>

            <?php require_once CODRVA_INKFLOW_ADMIN_DIR . 'partials/footer-card.php'; ?>
        </form>
    </div>
</div>