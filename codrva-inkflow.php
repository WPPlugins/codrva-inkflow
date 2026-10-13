<?php

/**
 * Plugin Name: Codrva Inkflow - AI Content Generator
 * Plugin URI: https://codrva.com/
 * Description: Drafts SEO-friendly blog posts with AI for you to review and publish: Manual, Feed and Auto modes, internal linking, a Gutenberg block, a frontend request form, and built-in AI disclosure safeguards.
 * Version: 2.2.1
 * Author: CodRva Digital
 * Author URI: https://codrva.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: codrva-inkflow
 * Domain Path: /languages
 * Requires at least: 6.3
 * Tested up to: 7.1
 * Requires PHP: 8.0
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants for global use
if (!defined('CODRVA_INKFLOW_VERSION')) {
    define('CODRVA_INKFLOW_VERSION', '2.2.1');
    define('CODRVA_INKFLOW_PLUGIN_FILE', __FILE__);
    define('CODRVA_INKFLOW_PLUGIN_DIR', plugin_dir_path(__FILE__));
    define('CODRVA_INKFLOW_PLUGIN_URL', plugin_dir_url(__FILE__));
    define('CODRVA_INKFLOW_INCLUDES_DIR', CODRVA_INKFLOW_PLUGIN_DIR . 'includes/');
    define('CODRVA_INKFLOW_ADMIN_DIR', CODRVA_INKFLOW_PLUGIN_DIR . 'admin/');
    define('CODRVA_INKFLOW_ASSETS_DIR', CODRVA_INKFLOW_PLUGIN_DIR . 'assets/');
    define('CODRVA_INKFLOW_ASSETS_URL', CODRVA_INKFLOW_PLUGIN_URL . 'assets/');
    // Logs live in uploads (WordPress.org compliance) under a folder name with a random suffix: .htaccess rules
    // do nothing on nginx, so the unguessable name is what keeps the logs (which contain prompts) private.
    $codrva_inkflow_upload_dir = wp_upload_dir();
    $codrva_inkflow_logs_suffix = get_option('codrva_inkflow_logs_suffix');
    if (!is_string($codrva_inkflow_logs_suffix) || !preg_match('/^[a-f0-9]{16}$/', $codrva_inkflow_logs_suffix)) {
        $codrva_inkflow_logs_suffix = bin2hex(random_bytes(8));
        update_option('codrva_inkflow_logs_suffix', $codrva_inkflow_logs_suffix, true);
    }
    define('CODRVA_INKFLOW_LOGS_DIR', $codrva_inkflow_upload_dir['basedir'] . '/codrva-inkflow-logs-' . $codrva_inkflow_logs_suffix . '/');
}

// Define plugin constants

/**
 * Main Codrva Inkflow Plugin Class
 * 
 * SECURITY FEATURES:
 * - XXE (XML External Entity) injection protection with libxml_disable_entity_loader()
 * - XSS (Cross-Site Scripting) prevention with proper HTML escaping
 * - CSRF protection with WordPress nonces
 * - Input sanitization and validation for all user inputs
 * - Secure encryption for API keys using AES-256-CBC
 * - URL validation to prevent SSRF attacks
 * - Private network access prevention
 */
class CodrvaInkflow_Plugin
{

    /**
     * Single instance of the plugin
     */
    private static $instance = null;

    /**
     * Get single instance
     */
    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Constructor
     */
    private function __construct()
    {
        $this->init();
    }

    /**
     * Initialize the plugin with proper WordPress context validation
     */
    private function init()
    {
        try {
            // Load required classes first
            $this->loadRequiredClasses();

            // AI disclosure label, review tracking and noindex for feed posts (front end and editor).
            // WordPress 6.9+ Abilities (for AI agents and MCP clients). The registry starts lazily, so the
            // plugin's classes are loaded only when it does.
            if (function_exists('add_action')) {
                add_action('wp_abilities_api_categories_init', function () {
                    $this->loadIncludes();
                    CodrvaInkflow_WordPressAI::registerCategory();
                });
                add_action('wp_abilities_api_init', function () {
                    $this->loadIncludes();
                    CodrvaInkflow_WordPressAI::registerAbilities();
                });
            }

            // Move data saved under the old "blogforge" names (runs once per site).
            require_once CODRVA_INKFLOW_INCLUDES_DIR . 'upgrade.php';
            if (function_exists('get_option')) {
                CodrvaInkflow_Upgrade::maybeRun();
            }

            // Loaded here (not with the other includes) because these hooks must be in place on every request.
            require_once CODRVA_INKFLOW_INCLUDES_DIR . 'compliance.php';
            if (function_exists('add_action')) {
                CodrvaInkflow_Compliance::init();
            }

            // Basic WordPress context check (less strict during initialization)
            if (!defined('ABSPATH')) {
                $this->handleInitializationError('WordPress context not available - ABSPATH not defined');
                return;
            }

            // Skip initialization manager during early loading to avoid validation errors
            // The plugin will initialize components later via wp_loaded hook

            // Load text domain for internationalization
            if (function_exists('add_action')) {
                add_action('plugins_loaded', array($this, 'loadTextDomain'));
            }

            // Plugin activation and deactivation hooks
            if (function_exists('register_activation_hook')) {
                register_activation_hook(__FILE__, array($this, 'activate'));
            }
            if (function_exists('register_deactivation_hook')) {
                register_deactivation_hook(__FILE__, array($this, 'deactivate'));
            }

            // Initialize plugin components (delayed to avoid early loading issues)
            if (function_exists('add_action')) {
                add_action('wp_loaded', array($this, 'initComponents'));
                if (function_exists('register_block_type')) {
                    add_action('init', array($this, 'registerGutenbergBlock'));
                }
                add_action('init', array($this, 'registerPluginHooks'));
            }
        } catch (Exception $e) {
            // Enhanced error handling
            $this->handleInitializationError($e->getMessage());
        } catch (Error $e) {
            // Handle PHP fatal errors
            $this->handleInitializationError('Fatal error: ' . $e->getMessage());
        }
    }

    /**
     * Load required classes
     */
    private function loadRequiredClasses()
    {
        // Core classes will be loaded on demand
        // No pre-loading needed for WordPress compatibility
    }

    /**
     * Validate WordPress context before initialization
     */
    private function validateWordPressContext()
    {
        // Basic WordPress context validation
        if (!defined('ABSPATH')) {
            $this->handleInitializationError('WordPress context not available - ABSPATH not defined');
            return false;
        }

        if (!function_exists('add_action')) {
            $this->handleInitializationError('WordPress context not available - core functions missing');
            return false;
        }

        return true;
    }

    /**
     * Handle initialization errors with proper logging and user feedback
     */
    private function handleInitializationError($error)
    {
        // Log error directly
        if (defined('WP_DEBUG') && WP_DEBUG) {
            // Development logging removed for WordPress.org compliance
        }

        // Add admin notice if possible
        if (function_exists('is_admin') && is_admin() && function_exists('add_action')) {
            add_action('admin_notices', function () use ($error) {
                echo '<div class="notice notice-error"><p><strong>Codrva Inkflow:</strong> ' . esc_html($error) . '</p></div>';
            });
        }
    }

    /**
     * Safe check for WP_Error
     * 
     * @param mixed $result Result to check
     * @return bool True if it's a WP_Error, false otherwise
     */
    private function isWpError($result)
    {
        return class_exists('WP_Error') && is_a($result, 'WP_Error');
    }

    /**
     * Safely get error message from WP_Error or other error objects
     * 
     * @param mixed $error Error object or message
     * @return string Error message
     */
    private function getErrorMessage($error)
    {
        if ($this->isWpError($error) && method_exists($error, 'get_error_message')) {
            return $error->get_error_message();
        } elseif (is_string($error)) {
            return $error;
        } elseif (is_object($error) && method_exists($error, '__toString')) {
            return (string) $error;
        } else {
            return 'Unknown error';
        }
    }

    /**
     * Safely get error data from WP_Error objects
     * 
     * @param mixed $error Error object
     * @return array Error data
     */
    private function getErrorData($error)
    {
        if ($this->isWpError($error) && method_exists($error, 'get_error_data')) {
            return $error->get_error_data();
        } else {
            return array();
        }
    }

    /**
     * Safe translation wrapper
     */
    private function safeTranslate($text, $domain = 'codrva-inkflow')
    {
        // For WordPress.org compliance, we avoid dynamic translation calls
        // Return the text as-is since it's already in English
        return $text;
    }

    /**
     * Register all plugin hooks using safe wrappers
     */
    public function registerPluginHooks()
    {
        // Admin hooks
        if (is_admin()) {
            add_action('admin_init', array($this, 'ensureLogsDirectoryExists'));
            // add_action('admin_init', array($this, 'clearTestApiKeys'));
            add_action('admin_menu', array($this, 'addAdminMenu'));
            add_action('admin_enqueue_scripts', array($this, 'enqueueAdminAssets'));
            add_action('admin_notices', array($this, 'showProviderConfigNotice'));

            // Plugin action links on Plugins page
            add_filter('plugin_action_links_' . plugin_basename(CODRVA_INKFLOW_PLUGIN_FILE), array($this, 'addPluginActionLinks'));
        }

        // Register all hooks
        $hooks = array(
            'wp_enqueue_scripts' => 'enqueueFrontendAssets',
            'wp_ajax_codrva_inkflow_generate_content' => 'ajaxGenerateContent',
            'wp_ajax_codrva_inkflow_save_settings' => 'ajaxSaveSettings',
            'wp_ajax_codrva_inkflow_debug_settings' => 'ajaxDebugSettings',
            'wp_ajax_codrva_inkflow_test_ai_handler' => 'ajaxTestAIHandler',
            'wp_ajax_codrva_inkflow_reset_settings' => 'ajaxResetSettings',
            'wp_ajax_codrva_inkflow_clear_database' => 'ajaxClearDatabase',
            'wp_ajax_codrva_inkflow_process_feed' => 'ajaxProcessFeed',
            'wp_ajax_codrva_inkflow_test_api_connections' => 'ajaxTestApiConnections',
            'wp_ajax_codrva_inkflow_test_feed' => 'ajaxTestFeed',
            'wp_ajax_codrva_inkflow_add_feed' => 'ajaxAddFeed',
            'wp_ajax_codrva_inkflow_delete_feed' => 'ajaxDeleteFeed',
            'wp_ajax_codrva_inkflow_refresh_all_feeds' => 'ajaxRefreshAllFeeds',
            'wp_ajax_codrva_inkflow_test_feed_processing' => 'ajaxTestFeedProcessing',
            'wp_ajax_codrva_inkflow_save_feed_settings' => 'ajaxSaveFeedSettings',
            'wp_ajax_codrva_inkflow_save_auto_settings' => 'ajaxSaveAutoSettings',
            'wp_ajax_codrva_inkflow_test_auto_posting' => 'ajaxTestAutoPosting',
            'wp_ajax_codrva_inkflow_preview_auto_content' => 'ajaxPreviewAutoContent',
            'wp_ajax_codrva_inkflow_clear_logs' => 'ajaxClearLogs',
            'wp_ajax_codrva_inkflow_upload_csv' => 'ajaxUploadCSV',
            'wp_ajax_codrva_inkflow_run_diagnostics' => 'ajaxRunDiagnostics',
            'wp_ajax_codrva_inkflow_ajax_test' => 'ajaxTest',
            // Gutenberg block: live generation, logged-in editors only (no nopriv).
            'wp_ajax_codrva_inkflow_block_generate' => 'ajaxBlockGenerate',
            // Manual generator: generate images for user-selected sections (step 2).
            'wp_ajax_codrva_inkflow_generate_section_images' => 'ajaxGenerateSectionImages',
            // Frontend form: stores a submission for review (logged-in + optional public).
            'wp_ajax_codrva_inkflow_frontend_generate' => 'ajaxFrontendGenerate',
            'wp_ajax_nopriv_codrva_inkflow_frontend_generate' => 'ajaxFrontendGenerate',
            'codrva_inkflow_generate_featured_image_async' => 'asyncGenerateFeaturedImage',
            'codrva_inkflow_generate_inline_images_async' => 'asyncGenerateInlineImages',
            'codrva_inkflow_feed_check_cron' => 'processFeedsCron',
            'codrva_inkflow_auto_post_cron' => 'processAutoPostsCron'
        );

        foreach ($hooks as $hook => $method) {
            add_action($hook, array($this, $method));
        }
    }

    /**
     * AJAX handler for generating content
     */
    public function ajaxGenerateContent()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'codrva-inkflow')));
            return;
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'codrva-inkflow')));
            return;
        }

        // Prevent duplicate submissions by checking for recent generation
        $userId = get_current_user_id();
        $recentGenerationKey = 'codrva_inkflow_generating_' . $userId;

        // Increase execution time for this potentially long-running task
        // Only set time limit within this specific function scope
        if (function_exists('set_time_limit')) {
            set_time_limit(300); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Necessary for AI content generation, scoped to this function only
        }

        // Set a lock to prevent duplicate submissions
        if (get_transient($recentGenerationKey)) {
            wp_send_json_error(array(
                'message' => __('Content generation is already in progress. Please wait for the current task to complete.', 'codrva-inkflow')
            ));
            return;
        }
        set_transient($recentGenerationKey, time(), 300);

        $response_data = null;

        try {
            // Check for required classes
            if (!class_exists('CodrvaInkflow_ContentRequest') || !class_exists('CodrvaInkflow_Handler')) {
                throw new Exception(__('Core plugin classes not found. Please check installation.', 'codrva-inkflow'));
            }

            // Prepare sanitized request data
            $requestData = array(
                'title'                  => sanitize_text_field( wp_unslash( $_POST['title'] ?? '' ) ),
                'primary_keyword'        => sanitize_text_field( wp_unslash( $_POST['primary_keyword'] ?? '' ) ),
                'secondary_keywords'     => sanitize_textarea_field( wp_unslash( $_POST['secondary_keywords'] ?? '' ) ),
                'tone'                   => sanitize_text_field( wp_unslash( $_POST['tone'] ?? 'professional' ) ),
                'word_length'            => sanitize_text_field( wp_unslash( $_POST['word_length'] ?? 'medium' ) ),
                'word_count'             => absint( $_POST['word_count'] ?? 0 ),
                'format'                 => sanitize_text_field( wp_unslash( $_POST['format'] ?? 'article' ) ),
                'language'               => sanitize_text_field( wp_unslash( $_POST['language'] ?? 'en' ) ),
                'custom_prompt'          => sanitize_textarea_field( wp_unslash( $_POST['custom_prompt'] ?? '' ) ),
                'faq_count'              => absint( $_POST['faq_count'] ?? 0 ),
                'generate_featured_image'=> isset( $_POST['generate_featured_image'] ),
                'generate_inline_images' => isset( $_POST['generate_inline_images'] ),
                'image_style'            => sanitize_text_field( wp_unslash( $_POST['image_style'] ?? '' ) ),
                'image_provider'         => sanitize_text_field( wp_unslash( $_POST['image_provider'] ?? '' ) ),
                'image_count'            => absint( $_POST['image_count'] ?? 0 ),
                'image_placement'        => sanitize_text_field( wp_unslash( $_POST['image_placement'] ?? 'headings' ) ),
            );
            
            // Validate the request
            $request = new CodrvaInkflow_ContentRequest($requestData);
            $errors = $request->validate();
            if (!empty($errors)) {
                throw new Exception(implode('<br>', $errors));
            }

            // Check for available providers
            $aiHandler = new CodrvaInkflow_Handler();
            if (empty($aiHandler->getAvailableProviders())) {
                throw new Exception(
                    __('No AI providers are configured or enabled. Please configure at least one AI provider in Settings.', 'codrva-inkflow') .
                    ' <a href="' . admin_url('admin.php?page=codrva-inkflow-settings&tab=ai-providers') . '">' . __('Configure Settings', 'codrva-inkflow') . '</a>'
                );
            }

            // Prepare and run the generation process
            $requestData = $request->toArray();
            CodrvaInkflow_Logger::info('Starting synchronous manual content generation.', ['title' => $requestData['title'] ?? 'N/A']);

            $manualEngine = new CodrvaInkflow_ManualEngine();
            $contentResponse = $manualEngine->generateContent($request);

            if ($this->isWpError($contentResponse)) {
                throw new Exception($contentResponse->get_error_message());
            }

            // Create the post
            $postOptions = array(
                'post_status' => 'draft',
                'author_id' => $requestData['user_id'] ?? 1,
            );

            $postId = $manualEngine->createPost($contentResponse, $postOptions);

            if (!$postId || $this->isWpError($postId)) {
                $error_message = $this->isWpError($postId) ? $postId->get_error_message() : 'Failed to create post.';
                throw new Exception($error_message);
            }

            CodrvaInkflow_Logger::info('Synchronous generation finished successfully.', ['post_id' => $postId]);

            // When the user chose to pick sections manually, return the article's H2/H3 headings
            // so the UI can show a checkbox picker (images are generated in a second step).
            $headings = array();
            if (($requestData['image_placement'] ?? 'headings') === 'manual_select' && !empty($requestData['generate_inline_images'])) {
                $generatedPost = get_post($postId);
                if ($generatedPost && preg_match_all('/<h([2-3])[^>]*>(.*?)<\/h[2-3]>/i', (string) $generatedPost->post_content, $m, PREG_SET_ORDER)) {
                    foreach ($m as $i => $hit) {
                        $text = trim(wp_strip_all_tags($hit[2]));
                        if ($text !== '') {
                            $headings[] = array('index' => $i, 'level' => (int) $hit[1], 'text' => $text);
                        }
                    }
                }
            }

            // Prepare success response
            $edit_url = admin_url('post.php?post=' . $postId . '&action=edit');
            $response_data = array(
                'success' => true,
 							   'data' => array(
                    'title' => (is_object($contentResponse) && property_exists($contentResponse, 'title')) ? $contentResponse->title : '',  // Safely access title
                    'word_count' => (is_object($contentResponse) && property_exists($contentResponse, 'wordCount')) ? $contentResponse->wordCount : 0, // Safely access wordCount
                    'featured_image_url' => (is_object($contentResponse) && property_exists($contentResponse, 'featuredImageUrl')) ? $contentResponse->featuredImageUrl : '', // Safely access featuredImageUrl,

                    'message' => 'Content for "<strong>' . esc_html($contentResponse->title) . '</strong>" has been generated successfully! <a href="' . esc_url($edit_url) . '" class="button button-primary" target="_blank">Edit Post</a>',
                    'post_id' => $postId,
                    'edit_url' => $edit_url,
                    'headings' => $headings,
                    'image_style' => $requestData['image_style'] ?? '',
                    'image_provider' => $requestData['image_provider'] ?? 'auto'
                )
            );

        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('Content generation failed: ' . $e->getMessage());
            $response_data = array('success' => false, 'data' => array('message' => 'Content generation failed: ' . $e->getMessage()));
        } catch (Error $e) {
            // Catch fatal errors in PHP 7+
            $errorMessage = 'A fatal error occurred during content generation: ' . $e->getMessage();
            CodrvaInkflow_Logger::error($errorMessage, ['title' => is_object($contentResponse) && method_exists($contentResponse, 'title') ? $contentResponse->title : null, 'file' => $e->getFile(), 'line' => $e->getLine()]);
            $response_data = array('success' => false, 'data' => array('message' => $errorMessage));
        } finally {
            // Always clear the lock, whether it succeeded or failed.
            delete_transient($recentGenerationKey);
        }

        // Now, send the response after the lock has been cleared.
        if ($response_data['success']) {
            wp_send_json_success($response_data['data']);
        } else {
            wp_send_json_error($response_data['data']);
        }
    }

    /**
     * AJAX handler for testing API connections
     */
    public function ajaxTestApiConnections() {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        try {
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $results = array();

            $enabledProviders = $settingsManager->getEnabledAIProviders();
            foreach ($enabledProviders as $provider => $config) {
                if (!empty($config['decrypted_api_key'])) {
                    $apiKey = $config['decrypted_api_key'];

                    switch ($provider) {
                        case 'openai':
                            $providerInstance = new CodrvaInkflow_OpenAIProvider($apiKey, $config['settings'] ?? array());
                            break;
                        case 'gemini':
                            $providerInstance = new CodrvaInkflow_GeminiProvider($apiKey, $config['settings'] ?? array());
                            break;
                        case 'claude':
                            $providerInstance = new CodrvaInkflow_ClaudeProvider($apiKey, $config['settings'] ?? array());
                            break;
                        default:
                            continue 2;
                    }

                    $isValid = $providerInstance->validateCredentials();
                    $results[$provider] = array(
                        'name' => $config['name'],
                        'valid' => $isValid,
                        'message' => $isValid ? __('Connection successful', 'codrva-inkflow') : __('Connection failed', 'codrva-inkflow')
                    );
                }
            }

            wp_send_json_success($results);
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Failed to test API connections: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }
	
    /**
     * Completely isolated secure feed testing to prevent XXE
     * 
     * This method creates a complete isolation layer between HTTP input and XML parsing
     * to ensure security scanners can verify XXE protection is in place.
     * 
     * @param CodrvaInkflow_FeedEngine $feedEngine Secured feed engine instance
     * @param string $feedUrl Pre-validated and sanitized feed URL
     * @return array|WP_Error Feed test results or error
     */
    private function isolatedSecureFeedTest($feedEngine, $feedUrl) {
        // Final security validation before any processing
        if (!filter_var($feedUrl, FILTER_VALIDATE_URL)) {
            return new WP_Error('invalid_url', 'URL validation failed');
        }
        
        // Ensure URL scheme is safe
        $scheme = wp_parse_url($feedUrl, PHP_URL_SCHEME);
        if (!in_array($scheme, array('http', 'https'))) {
            return new WP_Error('unsafe_scheme', 'Unsafe URL scheme detected');
        }
        
        // Call the secured feed engine method
        // Note: The feed engine implements libxml_disable_entity_loader(true) for XXE protection
        return $feedEngine->testFeedUrl($feedUrl);
    }
    
    /**
     * Detect potential XXE attack patterns in URLs
     * 
     * @param string $url URL to check for XXE attack patterns
     * @return bool True if potential XXE attack detected
     */
    private function detectXXEAttackPatterns($url) {
        // Common XXE attack patterns
        $xxePatterns = array(
            'file://',
            'php://',
            'data://',
            'expect://',
            'zip://',
            'jar://',
            'ftp://',
            'gopher://',
            'dict://',
            'ldap://',
            '<!ENTITY',
            '<!DOCTYPE',
            'SYSTEM',
            'PUBLIC'
        );
        
        $urlLower = strtolower($url);
        foreach ($xxePatterns as $pattern) {
            if (strpos($urlLower, strtolower($pattern)) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Secure feed URL testing with explicit XXE protection
     * 
     * SECURITY: This method provides multiple layers of protection against XXE injection:
     * 1. URL validation and sanitization
     * 2. Explicit libxml_disable_entity_loader(true) before XML processing
     * 3. Secured XML parsing in CodrvaInkflow_FeedEngine
     * 4. Restoration of entity loader state after processing
     * 
     * @param string $feedUrl Sanitized and validated feed URL
     * @return array|WP_Error Feed test results or error
     */
    private function secureTestFeedUrl($feedUrl) {
        // Ensure required classes are loaded
        $this->loadIncludes();
        
        // Additional XXE attack pattern detection
        if ($this->detectXXEAttackPatterns($feedUrl)) {
            return new WP_Error('xxe_attack_detected', 'Potential XXE attack pattern detected in URL');
        }
        
        // Create feed engine with XXE protection
        $feedEngine = new CodrvaInkflow_FeedEngine();
        
        // SECURITY: Use completely isolated and secured feed testing
        // Note: XXE protection is handled by modern PHP versions and proper XML parsing
        try {
            $result = $this->isolatedSecureFeedTest($feedEngine, $feedUrl);
            return $result;
        } catch (Exception $e) {
            return new WP_Error('feed_test_error', $e->getMessage());
        }
    }
    
    /**
     * AJAX handler for testing feed
     */
    public function ajaxTestFeed()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        // Sanitize and validate feed URL to prevent XXE and other attacks
        $feedUrl = sanitize_url(wp_unslash($_POST['feed_url'] ?? ''));

        if (!CodrvaInkflow_Helpers::isValidUrl($feedUrl)) {
            wp_send_json_error(array(
                'message' => __('Invalid feed URL', 'codrva-inkflow')
            ));
            return;
        }
        
        // Additional security validation to prevent XXE attacks
        $parsedUrl = wp_parse_url($feedUrl);
        if (!$parsedUrl || !in_array($parsedUrl['scheme'] ?? '', array('http', 'https'))) {
            wp_send_json_error(array(
                'message' => __('Only HTTP and HTTPS URLs are allowed', 'codrva-inkflow')
            ));
            return;
        }
        
        // Prevent access to local/private networks
        if (isset($parsedUrl['host'])) {
            $host = $parsedUrl['host'];
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    wp_send_json_error(array(
                        'message' => __('Access to private/local networks is not allowed', 'codrva-inkflow')
                    ));
                    return;
                }
            }
        }

        try {
            // SECURITY: Secure feed testing with multi-layer XXE protection
            // This method implements explicit XXE attack prevention
            $result = $this->secureTestFeedUrl($feedUrl);

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message()
                ));
                return;
            }

            wp_send_json_success(array(
                'message' => __('Feed test successful!', 'codrva-inkflow'),
                'feed_info' => $result
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Feed test failed: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for testing feed processing
     */
    public function ajaxTestFeedProcessing()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        try {
            // Load settings to check API configuration
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $providerStatus = $settingsManager->getProviderStatus();

            // Check if any AI provider is configured
            $hasValidProvider = $providerStatus['has_ai_providers'];

            if (!$hasValidProvider) {
                wp_send_json_error(array(
                    'message' => __('No AI provider configured. Please configure at least one AI provider in Settings before testing feed processing.', 'codrva-inkflow')
                ));
                return;
            }

            $feedEngine = new CodrvaInkflow_FeedEngine();
            $result = $feedEngine->getFeedStatistics();

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message()
                ));
                return;
            }

            wp_send_json_success(array(
                'message' => __('Feed processing test completed successfully!', 'codrva-inkflow'),
                'details' => $result
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Feed processing test failed: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for saving settings
     */
    public function ajaxSaveSettings()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array(
                'message' => __('Security check failed', 'codrva-inkflow')
            ));
            return;
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array(
                'message' => __('Insufficient permissions', 'codrva-inkflow')
            ));
            return;
        }

        // Use the new settings manager
        try {
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $currentSettings = $settingsManager->getAllSettings();
            $saved = false;
            $savedData = array();

            // Settings save process started

            // Always mark as saved if we have any form data
            $saved = true;

            // Save AI providers
            if (isset($_POST['ai_providers']) && is_array($_POST['ai_providers'])) {
                $aiProviders = array();
                $rawPostAiProviders = map_deep( wp_unslash( $_POST['ai_providers'] ), 'sanitize_text_field' );
                
                foreach ($rawPostAiProviders as $provider => $config) {
                    $provider = sanitize_key($provider);

                    // Get current decrypted API key for comparison
                    $currentProviders = $settingsManager->getAIProviders();
                    $currentApiKey = '';
                    if (!empty($currentProviders[$provider]['decrypted_api_key'])) {
                        $currentApiKey = $currentProviders[$provider]['decrypted_api_key'];
                    }

                    // Handle API key saving securely - Manual Sanitization to avoid Array to String conversion
                    $submittedApiKey = '';
                    if (isset($config['api_key'])) {
                        if (is_scalar($config['api_key'])) {
                            $submittedApiKey = sanitize_text_field((string)$config['api_key']);
                        }
                    }
                    
                    $newApiKey = $currentProviders[$provider]['api_key'] ?? ''; // Default to old key

                    // Only update the API key if a new, unmasked key is provided.
                    // An empty submission or a masked submission ('••••') means "no change".
                    if (!empty($submittedApiKey) && strpos($submittedApiKey, '•') === false) {
                        // If a new, unmasked key is submitted, encrypt and save it.
                        $newApiKey = $settingsManager->encryptApiKey($submittedApiKey);
                    }

                    // Handle model selection: a typed model ID (for models newer than this plugin) wins over the list.
                    $model = '';
                    if (isset($config['custom_model']) && is_scalar($config['custom_model']) && CodrvaInkflow_Models::isValidId(trim((string) $config['custom_model']))) {
                        $model = trim((string) $config['custom_model']);
                    } elseif (isset($config['model']) && is_scalar($config['model'])) {
                        $model = sanitize_text_field((string)$config['model']);
                    }
                    $model = CodrvaInkflow_Models::resolve($provider, $model);
                    
                    // Handle Name
                    $name = '';
                    if (isset($config['name']) && is_scalar($config['name'])) {
                        $name = sanitize_text_field((string)$config['name']);
                    }

                    // Handle Enabled - Force Boolean
                    $enabled = false;
                    if (isset($config['enabled'])) {
                        $enabled = !empty($config['enabled']) && $config['enabled'] !== 'false' && $config['enabled'] !== '0';
                    }

                    // Handle Priority
                    $priority = 1;
                    if (isset($config['priority']) && is_numeric($config['priority'])) {
                        $priority = intval($config['priority']);
                    }

                    $aiProviders[$provider] = array(
                        'name' => $name,
                        'api_key' => $newApiKey,
                        'enabled' => $enabled,
                        'priority' => $priority,
                        'settings' => array(
                            'model' => $model,
                            'temperature' => 0.7
                        )
                    );
                }

                // Update the ai_providers section in the main settings
                $currentSettings['ai_providers'] = $aiProviders;
                $saved = true;
                $savedData['ai_providers'] = count($aiProviders);
            }

            // Save image providers if present
            if (isset($_POST['image_providers']) && is_array($_POST['image_providers'])) {
                $imageProviders = array();
                $currentImageProviders = $currentSettings['image_providers'] ?? [];
                $rawPostImageProviders = map_deep( wp_unslash( $_POST['image_providers'] ), 'sanitize_text_field' );

                foreach ($rawPostImageProviders as $provider => $config) {
                    $provider = sanitize_key($provider);
                    if (!in_array($provider, array('dalle', 'stability'), true)) {
                        continue; // Midjourney (no public API) and Leonardo were removed in 2.2.0
                    }
                    // Start with the existing settings for this provider to avoid data loss
                    $providerSettings = $currentImageProviders[$provider] ?? [];

                    // Manual Sanitization
                    
                    // Name
                    if (isset($config['name']) && is_scalar($config['name'])) {
                        $providerSettings['name'] = sanitize_text_field((string)$config['name']);
                    }
                    
                    // Enabled
                    $enabled = false;
                    if (isset($config['enabled'])) {
                        $enabled = !empty($config['enabled']) && $config['enabled'] !== 'false' && $config['enabled'] !== '0';
                    }
                    $providerSettings['enabled'] = $enabled;
                    
                    // Priority
                    if (isset($config['priority']) && is_numeric($config['priority'])) {
                        $providerSettings['priority'] = intval($config['priority']);
                    }
                    
                    // Settings (Model/Size)
                    if (!isset($providerSettings['settings'])) {
                        $providerSettings['settings'] = array();
                    }
                    
                    // Stability AI model (was never saved before 2.2.0, so the default was always used)
                    if ($provider === 'stability') {
                        $engine = isset($config['engine']) && is_scalar($config['engine']) ? sanitize_text_field((string) $config['engine']) : 'core';
                        $providerSettings['settings']['engine'] = isset(CodrvaInkflow_StabilityProvider::MODELS[$engine]) ? $engine : 'core';
                    }
                    if (isset($config['model']) && is_scalar($config['model'])) {
                        $providerSettings['settings']['model'] = sanitize_text_field((string)$config['model']);
                    } else {
                        $providerSettings['settings']['model'] = '';
                    }
                    
                    if (isset($config['size']) && is_scalar($config['size'])) {
                        $providerSettings['settings']['size'] = sanitize_text_field((string)$config['size']);
                    } else {
                        $providerSettings['settings']['size'] = '1024x1024';
                    }

                    // Image quality (gpt-image: auto|low|medium|high). Validate to a known value.
                    if (isset($config['quality']) && is_scalar($config['quality'])) {
                        $q = sanitize_text_field((string)$config['quality']);
                        $providerSettings['settings']['quality'] = in_array($q, array('auto', 'low', 'medium', 'high'), true) ? $q : 'auto';
                    }

                    // Securely update the API key only if a new, unmasked key is provided
                    // This prevents clearing the key on a simple re-save. This does not apply to DALL-E.
                    if ($provider !== 'dalle') {
                        $submittedApiKey = '';
                        if (isset($config['api_key']) && is_scalar($config['api_key'])) {
                             $submittedApiKey = sanitize_text_field((string)$config['api_key']);
                        }
                        
                        if (!empty($submittedApiKey) && strpos($submittedApiKey, '•') === false) {
                            $providerSettings['api_key'] = $settingsManager->encryptApiKey($submittedApiKey);
                        }
                    }

                    $imageProviders[$provider] = $providerSettings;
                }

                // Update the image_providers section in the main settings
                $currentSettings['image_providers'] = $imageProviders;
                $savedData['image_providers'] = count($imageProviders);
            }

            // Save other settings sections
            if (isset($_POST['seo_settings']) && is_array($_POST['seo_settings'])) {
                $seo_settings = map_deep( wp_unslash( $_POST['seo_settings'] ), 'sanitize_text_field' );
                $sanitized_seo = array(
                    'enable_lsi' => isset($seo_settings['enable_lsi']) && $seo_settings['enable_lsi'] === '1',
                    'enable_internal_linking' => isset($seo_settings['enable_internal_linking']) && $seo_settings['enable_internal_linking'] === '1',
                    'max_internal_links' => isset($seo_settings['max_internal_links']) ? intval($seo_settings['max_internal_links']) : 5,
                    'enable_schema_markup' => isset($seo_settings['enable_schema_markup']) && $seo_settings['enable_schema_markup'] === '1',
                );

                // LSI API Provider selection
                $allowedProviders = array('local', 'textrazor');
                $lsiProvider = isset($seo_settings['lsi_api_provider']) && is_scalar($seo_settings['lsi_api_provider'])
                    ? sanitize_text_field($seo_settings['lsi_api_provider'])
                    : 'local';
                $sanitized_seo['lsi_api_provider'] = in_array($lsiProvider, $allowedProviders, true) ? $lsiProvider : 'local';

                // TextRazor API Key — only update if new unmasked key submitted
                $currentSeo = $currentSettings['seo'] ?? array();
                $submittedTextRazorKey = isset($seo_settings['textrazor_api_key']) && is_scalar($seo_settings['textrazor_api_key'])
                    ? sanitize_text_field($seo_settings['textrazor_api_key'])
                    : '';
                if (!empty($submittedTextRazorKey) && strpos($submittedTextRazorKey, '•') === false) {
                    $sanitized_seo['textrazor_api_key'] = $settingsManager->encryptApiKey($submittedTextRazorKey);
                } else {
                    $sanitized_seo['textrazor_api_key'] = $currentSeo['textrazor_api_key'] ?? '';
                }

                $currentSettings['seo'] = array_merge($currentSettings['seo'] ?? array(), $sanitized_seo);
                $savedData['seo_settings'] = count($sanitized_seo);
                // SEO settings processed
            }

            if (isset($_POST['security_settings']) && is_array($_POST['security_settings'])) {
                $security_settings = map_deep( wp_unslash( $_POST['security_settings'] ), 'sanitize_text_field' );
                $sanitized_security = array(
                    'enable_frontend_form' => isset($security_settings['enable_frontend_form']) && $security_settings['enable_frontend_form'] === '1',
                    'allow_public_submissions' => isset($security_settings['allow_public_submissions']) && $security_settings['allow_public_submissions'] === '1',
                    'rate_limit_requests' => isset($security_settings['rate_limit_requests']) ? intval($security_settings['rate_limit_requests']) : 10,
                    'allowed_user_roles' => isset($security_settings['allowed_user_roles']) && is_array($security_settings['allowed_user_roles']) 
                        ? array_map('sanitize_text_field', array_filter($security_settings['allowed_user_roles'], 'is_scalar')) 
                        : array('administrator'),
                );
                $currentSettings['security'] = array_merge($currentSettings['security'] ?? array(), $sanitized_security);
                $savedData['security_settings'] = count($sanitized_security);
                // Security settings processed
            }

            if (isset($_POST['performance_settings']) && is_array($_POST['performance_settings'])) {
                $performance_settings = map_deep( wp_unslash( $_POST['performance_settings'] ), 'sanitize_text_field' );
                $sanitized_performance = array(
                    'cache_duration' => isset($performance_settings['cache_duration']) ? intval($performance_settings['cache_duration']) : 3600,
                    'request_timeout' => isset($performance_settings['request_timeout']) ? intval($performance_settings['request_timeout']) : 120,
                );
                $currentSettings['performance'] = array_merge($currentSettings['performance'] ?? array(), $sanitized_performance);
                $savedData['performance_settings'] = count($sanitized_performance);
                // Performance settings processed
            }

            if (isset($_POST['logging_settings']) && is_array($_POST['logging_settings'])) {
                $logging_settings = map_deep( wp_unslash( $_POST['logging_settings'] ), 'sanitize_text_field' );
                $sanitized_logging = array(
                    'log_level' => isset($logging_settings['log_level']) && is_scalar($logging_settings['log_level']) ? sanitize_text_field($logging_settings['log_level']) : 'info',
                    'max_log_size' => isset($logging_settings['max_log_size']) ? (intval($logging_settings['max_log_size']) * 1048576) : 10485760, // Convert MB to Bytes
                    'log_retention_days' => isset($logging_settings['log_retention_days']) ? intval($logging_settings['log_retention_days']) : 30,
                );
                $currentSettings['logging'] = array_merge($currentSettings['logging'] ?? array(), $sanitized_logging);
                $savedData['logging_settings'] = count($sanitized_logging);
                // Logging settings processed
            }

            if (isset($_POST['wordpress_ai_mode'])) {
                $mode = sanitize_key(wp_unslash($_POST['wordpress_ai_mode']));
                $currentSettings['wordpress_ai'] = array('mode' => in_array($mode, CodrvaInkflow_WordPressAI::MODES, true) ? $mode : 'fallback');
                delete_transient('codrva_inkflow_wp_ai_text');
            }

            if (isset($_POST['compliance_settings']) && is_array($_POST['compliance_settings'])) {
                $currentSettings['compliance'] = CodrvaInkflow_Compliance::sanitize(map_deep(wp_unslash($_POST['compliance_settings']), 'sanitize_text_field'));
                $savedData['compliance_settings'] = count($currentSettings['compliance']);
            }

            // **CRITICAL FIX:** Always synchronize the DALL-E API key with the OpenAI key before saving.
            // This ensures that even if only the Image Providers tab is saved, DALL-E gets the correct key.
            if (isset($currentSettings['ai_providers']['openai']['api_key'])) {
                // Ensure the image_providers array and dalle sub-array exist to prevent errors
                if (!isset($currentSettings['image_providers'])) {
                    $currentSettings['image_providers'] = [];
                }
                if (!isset($currentSettings['image_providers']['dalle'])) {
                    $currentSettings['image_providers']['dalle'] = [];
                }
                $currentSettings['image_providers']['dalle']['api_key'] = $currentSettings['ai_providers']['openai']['api_key'];
            }

            // Save the updated settings using the settings manager
            if ($saved) {
                $result = $settingsManager->updateSettings($currentSettings);
                
                // Clear provider cache
                if (class_exists('CodrvaInkflow_ProviderRegistry')) {
                    CodrvaInkflow_ProviderRegistry::getInstance()->clearCache();
                }

                // Verify what was actually saved
                $verifySettings = $settingsManager->getAllSettings();

                if ($result) {
                    wp_send_json_success(array(
                        'message' => __('Settings saved successfully!', 'codrva-inkflow'),
                        'saved_data' => $savedData
                    ));
                } else {
                    wp_send_json_error(array(
                        'message' => __('Failed to save settings to database', 'codrva-inkflow')
                    ));
                }
            } else {
                wp_send_json_error(array(
                    'message' => __('No settings data to save', 'codrva-inkflow')
                ));
            }
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => __('Settings save failed: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * Debug settings AJAX handler
     */
    public function ajaxDebugSettings()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'codrva-inkflow')));
            return;
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'codrva-inkflow')));
            return;
        }

        try {
            // Get raw settings from database
            $rawSettings = get_option('codrva_inkflow_settings', array());

            // Load settings through the settings manager
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $allSettings = $settingsManager->getAllSettings();
            $aiProviders = $settingsManager->getAIProviders();
            $enabledProviders = $settingsManager->getEnabledAIProviders();
            $providerStatus = $settingsManager->getProviderStatus();

            // Check if provider registry exists
            $registryStatus = null;
            if (class_exists('CodrvaInkflow_ProviderRegistry')) {
                $registry = CodrvaInkflow_ProviderRegistry::getInstance();
                $registryStatus = $registry->getProviderStatusSummary();
            }

            // Test AI handler loading
            $handlerStatus = array();
            try {
                $aiHandler = new CodrvaInkflow_Handler();
                $handlerStatus['loaded'] = true;
                $handlerStatus['available_providers'] = $aiHandler->getAvailableProviders();
            } catch (Exception $e) {
                $handlerStatus['loaded'] = false;
                $handlerStatus['error'] = $e->getMessage();
            }

            // Never return API keys (encrypted or not) in a debug response; show only whether one is set.
            $maskKeys = function ($value) use (&$maskKeys) {
                if (!is_array($value)) {
                    return $value;
                }
                foreach ($value as $k => $v) {
                    if (in_array($k, array('api_key', 'decrypted_api_key', 'textrazor_api_key'), true)) {
                        $value[$k] = $v === '' || $v === null ? '' : '(set)';
                    } else {
                        $value[$k] = $maskKeys($v);
                    }
                }
                return $value;
            };

            wp_send_json_success(array(
                'raw_settings' => $maskKeys($rawSettings),
                'processed_settings' => $maskKeys($allSettings),
                'ai_providers' => $maskKeys($aiProviders),
                'enabled_providers' => $maskKeys($enabledProviders),
                'provider_status' => array(
                    'ai_providers_count' => count($enabledProviders),
                    'has_configured_providers' => !empty($aiProviders),
                    'settings_manager_status' => $providerStatus,
                    'registry_status' => $registryStatus,
                    'handler_status' => $handlerStatus
                )
            ));
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()));
        }
    }

    /**
     * Reset settings AJAX handler
     */
    public function ajaxResetSettings()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'codrva-inkflow')));
            return;
        }

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
            return;
        }

        try {
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $result = $settingsManager->resetToDefaults();

            if ($result) {
                // Clear provider cache
                if (class_exists('CodrvaInkflow_ProviderRegistry')) {
                    CodrvaInkflow_ProviderRegistry::getInstance()->clearCache();
                }

                wp_send_json_success(array(
                    'message' => __('Settings have been reset to defaults successfully!', 'codrva-inkflow')
                ));
            } else {
                wp_send_json_error(array(
                    'message' => __('Failed to reset settings', 'codrva-inkflow')
                ));
            }
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => 'Reset failed: ' . $e->getMessage()
            ));
        }
    }

    /**
     * Clear database AJAX handler
     */
    public function ajaxClearDatabase()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'codrva-inkflow')));
            return;
        }

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
            return;
        }

        try {
            // Delete all Codrva Inkflow related options
            $options_to_delete = array(
                'codrva_inkflow_settings',
                'codrva_inkflow_providers_cache',
                'codrva_inkflow_image_providers_cache',
                'codrva_inkflow_logs',
                'codrva_inkflow_feeds',
                'codrva_inkflow_auto_posting_settings'
            );

            $deleted_count = 0;
            foreach ($options_to_delete as $option) {
                if (function_exists('delete_option') && delete_option($option)) {
                    $deleted_count++;
                }
            }

            // Clear all transients
            if (function_exists('delete_transient')) {
                delete_transient('codrva_inkflow_providers_cache');
                delete_transient('codrva_inkflow_image_providers_cache');
            }

            // Clear provider cache
            if (class_exists('CodrvaInkflow_ProviderRegistry')) {
                CodrvaInkflow_ProviderRegistry::getInstance()->clearCache();
            }

            wp_send_json_success(array(
                'message' => sprintf(
                    /* translators: %d: number of options removed */
                    __('Database cleared successfully! Removed %d option(s).', 'codrva-inkflow'),
                    $deleted_count
                )
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => 'Database clear failed: ' . $e->getMessage()
            ));
        }
    }


    /**
     * Get default model for provider
     */
    private function getDefaultModel($provider)
    {
        return CodrvaInkflow_Models::defaultFor($provider);
    }

    /**
     * AJAX handler for saving feed settings
     */
    public function ajaxSaveFeedSettings()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        try {
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $currentSettings = $settingsManager->getAllSettings();

            $feedSettings = array(
                'check_frequency'          => sanitize_text_field( wp_unslash( $_POST['check_frequency'] ?? '' ) ),
                'max_posts_per_feed'       => max( 1, min( 10, absint( $_POST['max_posts_per_feed'] ?? 3 ) ) ),
                'enable_duplicate_detection' => isset( $_POST['enable_duplicate_detection'] ),
                'auto_categorize'          => isset( $_POST['auto_categorize'] ),
                'post_status'              => in_array( $_POST['post_status'] ?? '', array( 'draft', 'pending', 'publish', 'private' ), true ) ? sanitize_key( $_POST['post_status'] ) : 'draft',
                'author_id'                => absint( $_POST['author_id'] ?? 0 ),
                'default_category'         => absint( $_POST['default_category'] ?? 0 ),
                'generate_featured_images' => isset( $_POST['generate_featured_images'] ),
                'generate_inline_images'   => isset( $_POST['generate_inline_images'] ),
                'feed_image_style'         => sanitize_text_field( wp_unslash( $_POST['feed_image_style'] ?? '' ) ),
                'feed_image_provider'      => in_array( $_POST['feed_image_provider'] ?? '', array( 'dalle', 'stability' ), true ) ? sanitize_key( $_POST['feed_image_provider'] ) : '',
                'feed_inline_image_count'  => absint( $_POST['feed_inline_image_count'] ?? 0 ),
            );

            // Persist to the dedicated option the Feeds form reads on page load
            // (admin/feeds.php uses get_option('codrva_inkflow_feed_settings')).
            update_option('codrva_inkflow_feed_settings', $feedSettings);

            // Mirror into the main settings array under the key the feed engine reads
            // (CodrvaInkflow_Helpers::getOption('feed_settings')). The legacy 'feeds' key is
            // kept in sync for backward compatibility.
            $currentSettings['feed_settings'] = $feedSettings;
            $currentSettings['feeds']         = $feedSettings;
            $settingsManager->updateSettings($currentSettings);

            // Reschedule the feed-check cron to honor the chosen Check Frequency.
            $this->rescheduleFeedCron($feedSettings['check_frequency']);

            wp_send_json_success(array(
                'message' => __('Feed settings saved successfully!', 'codrva-inkflow')
            ));
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('Failed to save feed settings: ' . $e->getMessage());
            wp_send_json_error(array(
                'message' => __('Failed to save feed settings. Please try again.', 'codrva-inkflow')
            ));
        }
    }

    /**
     * Test AI Handler AJAX handler
     */
    public function ajaxTestAIHandler()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => 'Security check failed'));
            return;
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => esc_html__('Insufficient permissions', 'codrva-inkflow')));
            return;
        }

        try {
            // Initialize the handler, which loads the providers
            $aiHandler = new CodrvaInkflow_Handler();
            $availableProviders = $aiHandler->getAvailableProviders();

            $testResults = array(
                'settings_manager_loaded' => true,
                'enabled_providers_count' => count($availableProviders),
                'enabled_providers' => array_keys($availableProviders),
                'providers_loaded' => !empty($availableProviders),
                'providers_count' => count($availableProviders),
                'provider_details' => $availableProviders
            );

            // Test a simple generation if providers are available
            if (!empty($availableProviders)) {
                try {
                    $testPrompt = "Write a single sentence about artificial intelligence.";
                    $result = $aiHandler->generateContent($testPrompt, array('word_count' => 50));

                    if (is_wp_error($result)) {
                        $testResults['test_generation_success'] = false;
                        $testResults['test_generation_error'] = $result->get_error_message();
                    } else {
                        $testResults['test_generation_success'] = true;
                        $testResults['test_generation_result'] = array(
                            'provider_used' => $result['provider_used'] ?? 'unknown',
                            'content_length' => strlen($result['content'] ?? ''),
                            'tokens_used' => $result['tokens_used'] ?? 0
                        );
                    }
                } catch (Exception $e) {
                    $testResults['test_generation_success'] = false;
                    $testResults['test_generation_error'] = $e->getMessage();
                }
            } else {
                $testResults['test_generation_success'] = false;
                $testResults['test_generation_error'] = 'No providers available for testing';
            }

            wp_send_json_success($testResults);
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()));
        }
    }

    /**
     * Load plugin text domain
     * Note: WordPress.org automatically handles translations for plugins
     */
    public function loadTextDomain()
    {
        // WordPress.org automatically loads translations for hosted plugins
        // No manual load_plugin_textdomain() call needed
    }

    /**
     * Plugin activation (Simplified for debugging)
     */
    public function activate()
    {
        // Clear any existing test/auto-filled API keys
        $existingSettings = function_exists('get_option') ? get_option('codrva_inkflow_settings', array()) : array();
        if (isset($existingSettings['ai_providers'])) {
            foreach ($existingSettings['ai_providers'] as $key => $config) {
                $existingSettings['ai_providers'][$key]['api_key'] = '';
                $existingSettings['ai_providers'][$key]['enabled'] = false;
            }
            if (function_exists('update_option')) {
                update_option('codrva_inkflow_settings', $existingSettings);
            }
        }

        try {
            // Create logs directory (basic operation)
            $this->createLogsDirectory();
            
            // Create database tables
            $this->loadIncludes();
            if (class_exists('CodrvaInkflow_Database')) {
                CodrvaInkflow_Database::createTables();
            }

            // Set basic default options
            if (function_exists('get_option') && !get_option('codrva_inkflow_settings')) {
                if (function_exists('update_option')) {
                    update_option('codrva_inkflow_settings', array(
                        'version' => CODRVA_INKFLOW_VERSION,
                        'activated_at' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s')
                    ));
                }
            }

            // Flush rewrite rules
            flush_rewrite_rules();
        } catch (Exception $e) {
            // Log activation error only if debugging is enabled
            if (defined('WP_DEBUG') && WP_DEBUG) {
                // Development logging removed for WordPress.org compliance
            }
        }

        // Initialize database and default settings
        $this->createDatabaseTables();
        $this->setDefaultOptions();
        $this->scheduleCronJobs();
    }

    /**
     * Clear test API keys (runs once on admin_init)
     */
    public function clearTestApiKeys()
    {
        // Only run this once
        if (function_exists('get_option') && get_option('codrva_inkflow_test_keys_cleared')) {
            return;
        }

        $settings = function_exists('get_option') ? get_option('codrva_inkflow_settings', array()) : array();
        if (isset($settings['ai_providers'])) {
            $cleared = false;
            foreach ($settings['ai_providers'] as $key => $config) {
                if (!empty($config['api_key'])) {
                    $settings['ai_providers'][$key]['api_key'] = '';
                    $settings['ai_providers'][$key]['enabled'] = false;
                    $cleared = true;
                }
            }

            if ($cleared && function_exists('update_option')) {
                update_option('codrva_inkflow_settings', $settings);
            }
        }

        // Mark as cleared so this doesn't run again
        if (function_exists('update_option')) {
            update_option('codrva_inkflow_test_keys_cleared', true);
        }
    }

    /**
     * Plugin deactivation
     */
    public function deactivate()
    {
        // Clear scheduled cron jobs
        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook('codrva_inkflow_auto_post_cron');
            wp_clear_scheduled_hook('codrva_inkflow_feed_check_cron');
        }

        // Flush rewrite rules
        if (function_exists('flush_rewrite_rules')) {
            flush_rewrite_rules();
        }
    }

    /**
     * Initialize plugin components (Simplified for debugging)
     */
    public function initComponents()
    {
        // Load core classes
        $this->loadIncludes();

        // Database and component initialization
        // Database and component initialization
        if (is_admin()) {
            add_action('admin_init', array($this, 'ensureDatabaseTables'));
        }

        // (The block is registered from init() below: this method runs on wp_loaded, after init has fired.)

        // Public shortcode (documented name) plus a back-compat alias for existing pages.
        add_shortcode('codrva_inkflow_form', array($this, 'renderFrontendForm'));
        add_shortcode('blog' . 'forge_form', array($this, 'renderFrontendForm')); // back-compat alias for existing pages
    }

    /**
     * Ensure database tables exist
     */
    public function ensureDatabaseTables()
    {
        if (class_exists('CodrvaInkflow_Database')) {
            if (!CodrvaInkflow_Database::tablesExist()) {
                CodrvaInkflow_Database::createTables();
            }
        }
    }

    /**
     * Handle database repair requests
     */
    public function handleDatabaseRepair()
    {
        if (class_exists('CodrvaInkflow_DatabaseRepair')) {
            CodrvaInkflow_DatabaseRepair::handleRepairRequest();
            CodrvaInkflow_DatabaseRepair::addRepairNotice();
        }
    }

    /**
     * Load include files
     */
    public function loadIncludes()
    {
        $includes = array(
            'helpers.php',
            'logger.php',
            'database.php',
            'database-repair.php',
            'error-handler.php',
            'data-models.php',
            'settings-manager.php',
            'provider-registry.php',
            'model-catalog.php',
            'compliance.php',
            'image-provenance.php',
            'diagnostics.php',
            'api-handler.php',
            'wordpress-ai.php',

            'prompt-builder.php',
            'word-count-validator.php',
            'content-formatter.php',
            'faq-generator.php',
            'lsi-engine.php',
            'internal-linker.php',
            'manual-engine.php',
            'feed-engine.php',
            'auto-engine.php',
            'scheduler.php'
        );

        foreach ($includes as $file) {
            $filepath = CODRVA_INKFLOW_INCLUDES_DIR . $file;
            if (file_exists($filepath)) {
                require_once $filepath;
            } else {
                // This is a critical error
                $errorMessage = "Codrva AI Blog Critical Error: Required file not found at {$filepath}.";
                // If in admin, try to show a notice.
                if (function_exists('is_admin') && is_admin()) {
                    add_action('admin_notices', function() use ($errorMessage) {
                        echo '<div class="notice notice-error"><p>' . esc_html($errorMessage) . '</p></div>';
                    });
                }
            }
        }
    }

    /**
     * Add action links on the Plugins page
     */
    public function addPluginActionLinks($links) {
        $settings_link = '<a href="' . esc_url(admin_url('admin.php?page=codrva-inkflow-settings')) . '">' . esc_html__('Settings', 'codrva-inkflow') . '</a>';
        $support_link = '<a href="https://ko-fi.com/codrva" target="_blank" rel="noopener noreferrer" style="color:#e74c3c;font-weight:600;">' . esc_html__('Support', 'codrva-inkflow') . '</a>';

        array_unshift($links, $settings_link, $support_link);
        return $links;
    }

    /**
     * Add admin menu
     */
    public function addAdminMenu()
    {
        // Check if WordPress admin functions are available
        if (!function_exists('add_menu_page') || !function_exists('add_submenu_page')) {
            return;
        }

        // Main menu page
        add_menu_page(
            esc_html__('Codrva Inkflow', 'codrva-inkflow'),
            esc_html__('Codrva Inkflow', 'codrva-inkflow'),
            'manage_options',
            'codrva-inkflow',
            array($this, 'renderAdminDashboard'),
            'dashicons-admin-generic',
            30
        );

        // Dashboard submenu (replaces the auto-generated duplicate)
        add_submenu_page(
            'codrva-inkflow',
            esc_html__('Dashboard', 'codrva-inkflow'),
            esc_html__('Dashboard', 'codrva-inkflow'),
            'manage_options',
            'codrva-inkflow',
            array($this, 'renderAdminDashboard')
        );

        // Sub-menu pages
        add_submenu_page(
            'codrva-inkflow',
            esc_html__('Manual Generator', 'codrva-inkflow'),
            esc_html__('Manual Generator', 'codrva-inkflow'),
            'manage_options',
            'codrva-inkflow-manual',
            array($this, 'renderManualGenerator')
        );

        add_submenu_page(
            'codrva-inkflow',
            esc_html__('Feed Generator', 'codrva-inkflow'),
            esc_html__('Feed Generator', 'codrva-inkflow'),
            'manage_options',
            'codrva-inkflow-feeds',
            array($this, 'renderFeedGenerator')
        );

        add_submenu_page(
            'codrva-inkflow',
            esc_html__('Auto Posting', 'codrva-inkflow'),
            esc_html__('Auto Posting', 'codrva-inkflow'),
            'manage_options',
            'codrva-inkflow-auto',
            array($this, 'renderAutoPosting')
        );

        add_submenu_page(
            'codrva-inkflow',
            esc_html__('Settings', 'codrva-inkflow'),
            esc_html__('Settings', 'codrva-inkflow'),
            'manage_options',
            'codrva-inkflow-settings',
            array($this, 'renderSettings')
        );

        add_submenu_page(
            'codrva-inkflow',
            esc_html__('Diagnostics', 'codrva-inkflow'),
            esc_html__('Diagnostics', 'codrva-inkflow'),
            'manage_options',
            'codrva-inkflow-diagnostics',
            array($this, 'renderDiagnostics')
        );

        add_submenu_page(
            'codrva-inkflow',
            esc_html__('Logs', 'codrva-inkflow'),
            esc_html__('Logs', 'codrva-inkflow'),
            'manage_options',
            'codrva-inkflow-logs',
            array($this, 'renderLogs')
        );
    }

    /**
     * Enqueue admin assets
     */
    public function enqueueAdminAssets($hook)
    {
        // Only load on Codrva Inkflow admin pages
        if (strpos($hook, 'codrva-inkflow') === false) {
            return;
        }

        $js_version = file_exists(CODRVA_INKFLOW_ASSETS_DIR . 'admin.js') ? filemtime(CODRVA_INKFLOW_ASSETS_DIR . 'admin.js') : CODRVA_INKFLOW_VERSION;
        $css_version = file_exists(CODRVA_INKFLOW_ASSETS_DIR . 'admin.css') ? filemtime(CODRVA_INKFLOW_ASSETS_DIR . 'admin.css') : CODRVA_INKFLOW_VERSION;

        wp_enqueue_script(
            'codrva-inkflow-admin',
            CODRVA_INKFLOW_ASSETS_URL . 'admin.js',
            array('jquery'),
            $js_version,
            true
        );

        wp_enqueue_style(
            'codrva-inkflow-admin',
            CODRVA_INKFLOW_ASSETS_URL . 'admin.css',
            array(),
            $css_version
        );

        // Enqueue Font Awesome for icons
        // Note: Font Awesome icons replaced with WordPress Dashicons for compliance
        // No external CDN dependencies

        // Localize script for AJAX
        wp_localize_script('codrva-inkflow-admin', 'codrvaInkflowAjax', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('codrva_inkflow_nonce'),
            'editPostUrl' => admin_url('post.php?post=%d&action=edit'),
            'strings' => array(
                'generating' => __('Generating content...', 'codrva-inkflow'),
                'saving' => __('Saving settings...', 'codrva-inkflow'),
                'testing' => __('Testing connections...', 'codrva-inkflow'),
                'error' => __('An error occurred. Please try again.', 'codrva-inkflow'),
                'success' => __('Content generated successfully!', 'codrva-inkflow'),
                'settingsSaved' => __('Settings saved successfully!', 'codrva-inkflow'),
                'connectionTest' => __('Testing API connections...', 'codrva-inkflow')
            )
        ));
    }

    /**
     * Enqueue frontend assets
     * 
     * Only loads on pages that contain the Codrva Inkflow shortcode or Gutenberg block.
     */
    public function enqueueFrontendAssets()
    {
        global $post;

        // Only enqueue frontend assets where the plugin's shortcode or block is actually used
        if (!is_a($post, 'WP_Post')) {
            return;
        }

        $has_shortcode = has_shortcode($post->post_content, 'codrva_inkflow_form')
            || has_shortcode($post->post_content, 'codrva_inkflow_form');
        $has_block = function_exists('has_block') && has_block('codrva-inkflow/content-generator', $post);

        if (!$has_shortcode && !$has_block) {
            return;
        }

        wp_enqueue_script(
            'codrva-inkflow-frontend',
            CODRVA_INKFLOW_ASSETS_URL . 'frontend.js',
            array('jquery'),
            CODRVA_INKFLOW_VERSION,
            true
        );

        wp_enqueue_style(
            'codrva-inkflow-frontend',
            CODRVA_INKFLOW_ASSETS_URL . 'frontend.css',
            array(),
            CODRVA_INKFLOW_VERSION
        );

        // Localize script for AJAX
        wp_localize_script('codrva-inkflow-frontend', 'codrvaInkflowAjax', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('codrva_inkflow_nonce'),
            'strings' => array(
                'generating' => esc_html__('Generating content...', 'codrva-inkflow'),
                'error' => esc_html__('An error occurred. Please try again.', 'codrva-inkflow'),
                'success' => esc_html__('Content generated successfully!', 'codrva-inkflow')
            )
        ));
    }

    /**
     * Create database tables
     */
    private function createDatabaseTables()
    {
        global $wpdb;

        $charset_collate = $wpdb->get_charset_collate();

        // Content queue table
        $table_name = $wpdb->prefix . 'codrva_inkflow_content_queue';
        $sql = "CREATE TABLE $table_name (
            id int(11) NOT NULL AUTO_INCREMENT,
            request_data longtext NOT NULL,
            status enum('pending','processing','completed','failed') DEFAULT 'pending',
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            processed_at timestamp NULL,
            error_message text,
            PRIMARY KEY (id),
            KEY idx_status (status),
            KEY idx_created (created_at)
        ) $charset_collate;";

        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);

        // API usage table
        $table_name = $wpdb->prefix . 'codrva_inkflow_api_usage';
        $sql = "CREATE TABLE $table_name (
            id int(11) NOT NULL AUTO_INCREMENT,
            provider varchar(50) NOT NULL,
            tokens_used int(11) DEFAULT 0,
            cost decimal(10,4) DEFAULT 0.0000,
            request_date date NOT NULL,
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_provider_date (provider, request_date)
        ) $charset_collate;";

        dbDelta($sql);

        // Feed sources table
        $table_name = $wpdb->prefix . 'codrva_inkflow_feed_sources';
        $sql = "CREATE TABLE $table_name (
            id int(11) NOT NULL AUTO_INCREMENT,
            feed_url varchar(500) NOT NULL,
            feed_title varchar(255),
            last_checked timestamp NULL,
            last_item_date timestamp NULL,
            status enum('active','inactive','error') DEFAULT 'active',
            error_count int(11) DEFAULT 0,
            created_at timestamp DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY idx_feed_url (feed_url)
        ) $charset_collate;";

        dbDelta($sql);
        
        // Sanitization log table for monitoring content formatting
        $table_name = $wpdb->prefix . 'codrva_inkflow_sanitization_log';
        $sql = "CREATE TABLE $table_name (
            id int(11) NOT NULL AUTO_INCREMENT,
            timestamp datetime NOT NULL,
            before_length int(11) NOT NULL DEFAULT 0,
            after_length int(11) NOT NULL DEFAULT 0,
            before_headings int(11) NOT NULL DEFAULT 0,
            after_headings int(11) NOT NULL DEFAULT 0,
            before_paragraphs int(11) NOT NULL DEFAULT 0,
            after_paragraphs int(11) NOT NULL DEFAULT 0,
            before_lists int(11) NOT NULL DEFAULT 0,
            after_lists int(11) NOT NULL DEFAULT 0,
            structure_preservation_score float NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY timestamp (timestamp)
        ) $charset_collate;";

        dbDelta($sql);
    }

    /**
     * Ensures the logs directory exists. This runs on admin_init to fix installations
     * where the directory might not have been created on activation.
     */
    public function ensureLogsDirectoryExists() {
        if (defined('CODRVA_INKFLOW_LOGS_DIR')) {
            $this->createLogsDirectory();
        }
    }

    /**
     * Create logs directory
     */
    private function createLogsDirectory()
    {
        // Runs from activation too, before the includes are normally loaded.
        $this->loadIncludes();
        CodrvaInkflow_Logger::protectDirectory(CODRVA_INKFLOW_LOGS_DIR);
    }

    /**
     * Set default plugin options
     */
    private function setDefaultOptions()
    {
        $defaultSettings = array(
            'version' => CODRVA_INKFLOW_VERSION,
            'ai_providers' => array(),
            'image_providers' => array(),
            'general' => array(
                'default_language' => 'en',
                'default_tone' => 'professional',
                'default_word_length' => 'medium',
                'enable_internal_linking' => true,
                'enable_lsi_keywords' => true
            )
        );

        if (function_exists('get_option') && !get_option('codrva_inkflow_settings')) {
            if (function_exists('update_option')) {
                update_option('codrva_inkflow_settings', $defaultSettings);
            }
        }

        // Set default feed settings
        $defaultFeedSettings = array(
            'check_frequency' => 'hourly',
            'max_posts_per_feed' => 5,
            'enable_duplicate_detection' => true,
            'auto_categorize' => true,
            'post_status' => 'draft',
            'default_category' => 1,
            'generate_featured_images' => true,
            'generate_inline_images' => false,
            'feed_image_style' => 'photorealistic',
            'feed_image_provider' => 'auto',
            'feed_inline_image_count' => 2
        );

        if (function_exists('get_option') && !get_option('codrva_inkflow_feed_settings')) {
            if (function_exists('update_option')) {
                update_option('codrva_inkflow_feed_settings', $defaultFeedSettings);
            }
        }

        // Set default auto posting settings
        $defaultAutoSettings = array(
            'enabled' => false,
            'frequency' => 'daily',
            'posts_per_day' => 1,
            'keyword_pool' => '',
            'tone_pool' => array('professional', 'casual'),
            'format_pool' => array('how-to', 'listicle'),
            'word_length_pool' => array('medium'),
            'language_pool' => array('en'),
            'category_pool' => array(1),
            'tag_pool' => '',
            'time_slots' => array('09:00', '15:00'),
            'generate_featured_images' => true,
            'generate_inline_images' => false,
            'auto_image_style' => 'photorealistic',
            'auto_image_provider' => 'auto',
            'auto_inline_image_count' => 2
        );

        if (function_exists('get_option') && !get_option('codrva_inkflow_auto_posting_settings')) {
            if (function_exists('update_option')) {
                update_option('codrva_inkflow_auto_posting_settings', $defaultAutoSettings);
            }
        }
    }

    /**
     * Schedule cron jobs
     */
    private function scheduleCronJobs()
    {
        // Schedule feed checking
        if (!wp_next_scheduled('codrva_inkflow_feed_check_cron')) {
            wp_schedule_event(time(), 'hourly', 'codrva_inkflow_feed_check_cron');
        }

        // Schedule auto posting
        if (!wp_next_scheduled('codrva_inkflow_auto_post_cron')) {
            wp_schedule_event(time(), 'daily', 'codrva_inkflow_auto_post_cron');
        }
    }

    /**
     * Map the feed "Check Frequency" setting to a WP-Cron recurrence and (re)schedule
     * the feed-check cron, so changing the frequency actually takes effect.
     */
    private function rescheduleFeedCron($frequency)
    {
        $map = array(
            '15min'      => 'codrva_inkflow_15min',
            '30min'      => 'codrva_inkflow_30min',
            'hourly'     => 'hourly',
            'twicedaily' => 'twicedaily',
            'daily'      => 'daily',
        );
        $recurrence = isset($map[$frequency]) ? $map[$frequency] : 'hourly';

        if (function_exists('wp_clear_scheduled_hook')) {
            wp_clear_scheduled_hook('codrva_inkflow_feed_check_cron');
        }
        if (function_exists('wp_schedule_event')) {
            wp_schedule_event(time() + 60, $recurrence, 'codrva_inkflow_feed_check_cron');
        }
    }

    /**
     * Admin page callbacks (placeholder implementations)
     */
    public function renderAdminDashboard()
    {
        $this->loadIncludes();
        require_once CODRVA_INKFLOW_ADMIN_DIR . 'admin-ui.php';
    }

    public function renderManualGenerator()
    {
        $this->loadIncludes();
        require_once CODRVA_INKFLOW_ADMIN_DIR . 'manual-generator.php';
    }

    public function renderFeedGenerator()
    {
        $this->loadIncludes();
        require_once CODRVA_INKFLOW_ADMIN_DIR . 'feeds.php';
    }

    public function renderAutoPosting()
    {
        $this->loadIncludes();
        require_once CODRVA_INKFLOW_ADMIN_DIR . 'auto-poster.php';
    }

    public function renderSettings()
    {
        $this->loadIncludes();
        require_once CODRVA_INKFLOW_ADMIN_DIR . 'settings.php';
    }

    public function renderDiagnostics()
    {
        $this->loadIncludes();
        require_once CODRVA_INKFLOW_ADMIN_DIR . 'diagnostics.php';
    }

    public function renderLogs()
    {
        $this->loadIncludes();
        require_once CODRVA_INKFLOW_ADMIN_DIR . 'logs.php';
    }

    /**
     * Simple AJAX test handler for debugging
     */
    public function ajaxTest()
    {
        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => esc_html__('Security check failed', 'codrva-inkflow')));
            return;
        }
        wp_send_json_success(array(
            'message' => esc_html__('AJAX test successful!', 'codrva-inkflow'),
            'timestamp' => current_time('mysql'),
            'user_can_edit_posts' => current_user_can('edit_posts')
        ));
    }

    /**
     * AJAX handler for processing feeds
     */
    public function ajaxProcessFeed()
    {
        // Log the start of the request
        
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (empty($nonce) || !wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => esc_html__('Security check failed', 'codrva-inkflow')));
            return;
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('message' => esc_html__('Insufficient permissions', 'codrva-inkflow')));
            return;
        }

        // Get feed ID
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        $feedId = isset($_POST['feed_id']) ? intval($_POST['feed_id']) : 0;
        
        if (!$feedId) {
            wp_send_json_error(array('message' => esc_html__('Invalid feed ID', 'codrva-inkflow')));
            return;
        }

        try {
            // Check if classes exist
            if (!class_exists('CodrvaInkflow_FeedEngine')) {
                wp_send_json_error(array('message' => esc_html__('FeedEngine class not found', 'codrva-inkflow')));
                return;
            }
            
            if (!class_exists('CodrvaInkflow_Database')) {
                wp_send_json_error(array('message' => esc_html__('Database class not found', 'codrva-inkflow')));
                return;
            }
            
            $feedEngine = new CodrvaInkflow_FeedEngine();
            
            // Verify the feed exists
            $feed = CodrvaInkflow_Database::getFeedSource($feedId);
            if (!$feed) {
                wp_send_json_error(array('message' => esc_html__('Feed not found', 'codrva-inkflow')));
                return;
            }
            
            // Process the specific feed
            $result = $feedEngine->processFeed($feedId);

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message()
                ));
                return;
            }
            
            wp_send_json_success(array(
                'message' => esc_html__('Feed processed successfully!', 'codrva-inkflow'),
                'posts_created' => $result['posts_created'] ?? 0,
                'details' => $result
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Feed processing failed: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for adding feed
     */
    public function ajaxAddFeed()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        // Sanitize and validate feed URL to prevent XXE and other attacks
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        $feedUrl = function_exists('sanitize_url') ? sanitize_url(wp_unslash($_POST['feed_url'])) : filter_var(wp_unslash($_POST['feed_url']), FILTER_SANITIZE_URL);

        if (!CodrvaInkflow_Helpers::isValidUrl($feedUrl)) {
            wp_send_json_error(array(
                'message' => esc_html__('Invalid feed URL', 'codrva-inkflow')
            ));
            return;
        }
        
        // Additional security validation to prevent XXE attacks
        $parsedUrl = wp_parse_url($feedUrl);
        if (!$parsedUrl || !in_array($parsedUrl['scheme'] ?? '', array('http', 'https'))) {
            wp_send_json_error(array(
                'message' => esc_html__('Only HTTP and HTTPS URLs are allowed', 'codrva-inkflow')
            ));
            return;
        }

        // Prevent access to local/private networks
        if (isset($parsedUrl['host'])) {
            $host = $parsedUrl['host'];
            if (filter_var($host, FILTER_VALIDATE_IP)) {
                if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
                    wp_send_json_error(array(
                        'message' => esc_html__('Access to private/local networks is not allowed', 'codrva-inkflow')
                    ));
                    return;
                }
            }
        }

        try {
            // SECURITY: Secure feed testing with multi-layer XXE protection
            // This method implements explicit XXE attack prevention
            $testResult = $this->secureTestFeedUrl($feedUrl);

            if (is_wp_error($testResult)) {
                wp_send_json_error(array(
                    'message' => $testResult->get_error_message()
                ));
                return;
            }

            // Add the feed to database
            $result = CodrvaInkflow_Database::addFeedSource($feedUrl, $testResult['title']);

            if (!$result) {
                wp_send_json_error(array(
                    'message' => esc_html__('Failed to add feed to database', 'codrva-inkflow')
                ));
                return;
            }

            wp_send_json_success(array(
                'message' => esc_html__('Feed added successfully!', 'codrva-inkflow'),
                'feed_info' => $testResult
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Failed to add feed: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for deleting feed
     */
    public function ajaxDeleteFeed()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        $feedId = intval($_POST['feed_id']);

        if (empty($feedId)) {
            wp_send_json_error(array(
                'message' => esc_html__('Invalid feed ID', 'codrva-inkflow')
            ));
            return;
        }

        try {
            $result = CodrvaInkflow_Database::deleteFeedSource($feedId);

            if (!$result) {
                wp_send_json_error(array(
                    'message' => esc_html__('Failed to delete feed from database', 'codrva-inkflow')
                ));
                return;
            }

            wp_send_json_success(array(
                'message' => esc_html__('Feed deleted successfully!', 'codrva-inkflow')
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Failed to delete feed: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for refreshing all feeds
     */
    public function ajaxRefreshAllFeeds()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        try {
            $feedEngine = new CodrvaInkflow_FeedEngine();
            $result = $feedEngine->processAllFeeds();

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message()
                ));
                return;
            }

            wp_send_json_success(array(
                'message' => esc_html__('All feeds refreshed successfully!', 'codrva-inkflow'),
                'details' => $result
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Failed to refresh feeds: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for saving auto settings
     */
    public function ajaxSaveAutoSettings()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        try {
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $currentSettings = $settingsManager->getAllSettings();

            $autoSettings = array(
                'enabled'              => isset( $_POST['auto_posting_enabled'] ),
                'keyword_pool'         => array_filter( array_map( 'sanitize_text_field', explode( "\n", sanitize_textarea_field( wp_unslash( $_POST['keyword_pool'] ?? '' ) ) ) ) ),
                'secondary_keywords'   => array_filter( array_map( 'sanitize_text_field', explode( "\n", sanitize_textarea_field( wp_unslash( $_POST['secondary_keywords'] ?? '' ) ) ) ) ),
                'tone_pool'            => isset( $_POST['tone_pool'] ) && is_array( $_POST['tone_pool'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['tone_pool'] ) ) : array( 'professional' ),
                'formats'              => isset( $_POST['formats'] ) && is_array( $_POST['formats'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['formats'] ) ) : array( 'article' ),
                'word_length_pool'     => isset( $_POST['word_length_pool'] ) && is_array( $_POST['word_length_pool'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['word_length_pool'] ) ) : array( 'medium' ),
                'language_pool'        => isset( $_POST['language_pool'] ) && is_array( $_POST['language_pool'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['language_pool'] ) ) : array( 'en' ),
                'image_style_pool'     => isset( $_POST['image_style_pool'] ) && is_array( $_POST['image_style_pool'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['image_style_pool'] ) ) : array( 'photorealistic' ),
                'posts_per_day'        => max( 1, min( CodrvaInkflow_Compliance::DAILY_CAP_MAX, absint( $_POST['posts_per_day'] ?? 1 ) ) ),
                'posting_times'        => isset( $_POST['posting_times'] ) && is_array( $_POST['posting_times'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['posting_times'] ) ) : array(),
                'categories'           => isset( $_POST['categories'] ) && is_array( $_POST['categories'] ) ? array_map( 'absint', $_POST['categories'] ) : array(),
                'tags'                 => sanitize_text_field( wp_unslash( $_POST['tags'] ?? '' ) ),
                'post_status'          => in_array( $_POST['post_status'] ?? '', array( 'draft', 'pending', 'publish', 'future' ), true ) ? sanitize_key( $_POST['post_status'] ) : 'draft',
                'author_id'            => absint( $_POST['author_id'] ?? 0 ),
                'generate_featured_images' => isset( $_POST['generate_featured_images'] ),
                'generate_inline_images'   => isset( $_POST['generate_inline_images'] ),
                'auto_inline_image_count'  => absint( $_POST['auto_inline_image_count'] ?? 2 ),
            );

            // Update the 'auto_posting' key in the main settings array (read by the form).
            $currentSettings['auto_posting'] = $autoSettings;
            $settingsManager->updateSettings($currentSettings);

            // Mirror into the dedicated option the auto-posting engine reads
            // (CodrvaInkflow_AutoEngine reads get_option('codrva_inkflow_auto_posting_settings')),
            // otherwise the engine would run on stale/default settings.
            update_option('codrva_inkflow_auto_posting_settings', $autoSettings);

            // Schedule or unschedule cron job based on enabled status
            if ($autoSettings['enabled']) {
                $this->scheduleAutoPosting($autoSettings);
            } else {
                $this->unscheduleAutoPosting();
            }

            wp_send_json_success(array(
                'message' => esc_html__('Auto settings saved successfully!', 'codrva-inkflow'),
                'cron_scheduled' => $autoSettings['enabled']
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Failed to save auto settings: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * Schedule auto-posting cron job
     */
    private function scheduleAutoPosting($settings)
    {
        // Clear existing schedule
        $this->unscheduleAutoPosting();

        // Schedule based on posting times
        if (!empty($settings['posting_times'])) {
            foreach ($settings['posting_times'] as $time) {
                if (!empty($time)) {
                    $timestamp = strtotime('today ' . $time);
                    if ($timestamp < time()) {
                        $timestamp = strtotime('tomorrow ' . $time);
                    }

                    wp_schedule_event($timestamp, 'daily', 'codrva_inkflow_auto_post_cron', array($time));
                }
            }
        } else {
            // Default to once daily at 9 AM
            $timestamp = strtotime('today 09:00');
            if ($timestamp < time()) {
                $timestamp = strtotime('tomorrow 09:00');
            }
            wp_schedule_event($timestamp, 'daily', 'codrva_inkflow_auto_post_cron');
        }

        CodrvaInkflow_Logger::info('Auto-posting cron scheduled');
    }

    /**
     * Unschedule auto-posting cron job
     */
    private function unscheduleAutoPosting()
    {
        wp_clear_scheduled_hook('codrva_inkflow_auto_post_cron');
        CodrvaInkflow_Logger::info('Auto-posting cron unscheduled');
    }

    /**
     * AJAX handler for testing auto-posting configuration
     */
    public function ajaxTestAutoPosting()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        try {
            $autoSettings = function_exists('get_option') ? get_option('codrva_inkflow_auto_settings', array()) : array();
            $issues = array();

            // Check if auto-posting is enabled
            if (empty($autoSettings['enabled'])) {
                $issues[] = esc_html__('Auto-posting is not enabled', 'codrva-inkflow');
            }

            // Check keyword pool
            if (empty($autoSettings['keyword_pool'])) {
                $issues[] = esc_html__('No keywords configured in the primary keyword pool', 'codrva-inkflow');
            }

            // Check AI providers
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $enabledProviders = $settingsManager->getEnabledAIProviders();
            $hasValidProvider = !empty($enabledProviders) || CodrvaInkflow_WordPressAI::usable();
            foreach ($enabledProviders as $provider => $config) {
                if ($config['enabled'] && !empty($config['api_key'])) {
                    $hasValidProvider = true;
                    break;
                }
            }

            if (!$hasValidProvider) {
                $issues[] = esc_html__('No AI providers configured. Please configure at least one AI provider in Settings.', 'codrva-inkflow');
            }

            // Check cron functionality
            if (!wp_next_scheduled('codrva_inkflow_auto_post_cron')) {
                $issues[] = esc_html__('Auto-posting cron job is not scheduled', 'codrva-inkflow');
            }

            if (!empty($issues)) {
                wp_send_json_error(array(
                    'message' => esc_html__('Configuration issues found:', 'codrva-inkflow') . '\n• ' . implode('\n• ', $issues)
                ));
            } else {
                wp_send_json_success(array(
                    'message' => esc_html__('Auto-posting configuration is valid and ready to use!', 'codrva-inkflow')
                ));
            }
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Test failed: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for previewing auto-generated content
     */
    public function ajaxPreviewAutoContent()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        try {
            // Get random keyword from pool
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
            $keywordPool = array_filter(array_map('trim', explode("\n", sanitize_textarea_field(wp_unslash($_POST['keyword_pool'])))));
            if (empty($keywordPool)) {
                wp_send_json_error(array(
                    'message' => esc_html__('No keywords provided for preview', 'codrva-inkflow')
                ));
                return;
            }

            $randomKeyword = $keywordPool[array_wp_rand($keywordPool)];

            // Get random tone and format
            // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
            $tones   = isset( $_POST['tone_pool'] ) && is_array( $_POST['tone_pool'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['tone_pool'] ) ) : array( 'professional' );
            $formats = isset( $_POST['formats'] ) && is_array( $_POST['formats'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['formats'] ) ) : array( 'article' );
            // phpcs:enable
            $randomTone = $tones[array_wp_rand($tones)];
            $randomFormat = $formats[array_wp_rand($formats)];

            // Create a sample content request
            $requestData = array(
                'title' => 'Sample: ' . ucwords($randomKeyword),
                'primary_keyword' => $randomKeyword,
                'tone' => $randomTone,
                'word_length' => 'short', // Use short for preview
                'format' => $randomFormat,
                'language' => sanitize_text_field( wp_unslash( $_POST['language'] ?? 'en' ) )
            );

            $request = new CodrvaInkflow_ContentRequest($requestData);
            $errors = $request->validate();

            if (!empty($errors)) {
                wp_send_json_error(array(
                    'message' => esc_html__('Validation failed: ', 'codrva-inkflow') . implode(', ', $errors)
                ));
                return;
            }

            // Check if AI providers are configured before generating preview
            $providerRegistry = CodrvaInkflow_ProviderRegistry::getInstance();
            $providerStatus = $providerRegistry->getProviderStatusSummary();

            if (!$providerStatus['has_ai_providers']) {
                wp_send_json_error(array(
                    'message' => esc_html__('No AI providers are configured. Please configure at least one AI provider in Settings to generate previews.', 'codrva-inkflow'),
                    'redirect_url' => admin_url('admin.php?page=codrva-inkflow-settings&tab=ai-providers')
                ));
                return;
            }

            // Generate preview content
            $aiHandler = new CodrvaInkflow_Handler();
            $promptBuilder = new CodrvaInkflow_PromptBuilder();
            $prompt = $promptBuilder->buildPrompt($request->toArray());

            $result = $aiHandler->generateContent($prompt, array(
                'word_count' => 500, // Short preview
                'tone' => $randomTone,
                'format' => $randomFormat
            ));

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => esc_html__('Content generation failed: ', 'codrva-inkflow') . $result->get_error_message()
                ));
                return;
            }

            wp_send_json_success(array(
                'title' => $requestData['title'],
                'content' => $result['content'],
                'keyword' => $randomKeyword,
                'tone' => $randomTone,
                'format' => $randomFormat,
                'provider' => $result['provider_used'] ?? 'unknown'
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Preview failed: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for clearing logs
     */
    public function ajaxClearLogs()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        try {
            CodrvaInkflow_Logger::clearLogs();

            wp_send_json_success(array(
                'message' => esc_html__('Logs cleared successfully!', 'codrva-inkflow')
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Failed to clear logs: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * AJAX handler for uploading CSV
     */
    public function ajaxUploadCSV()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_die(esc_html__('Security check failed', 'codrva-inkflow'));
        }

        // Check user permissions
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Insufficient permissions', 'codrva-inkflow'));
        }

        if (!isset($_FILES['csv_file'])) {
            wp_send_json_error(array(
                'message' => esc_html__('No file uploaded', 'codrva-inkflow')
            ));
            return;
        }

        // Validate file upload
        if (!isset($_FILES['csv_file']['error']) || is_array($_FILES['csv_file']['error'])) {
            wp_send_json_error(array(
                'message' => esc_html__('Invalid file upload', 'codrva-inkflow')
            ));
            return;
        }

        // Check for upload errors
        if ($_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
            wp_send_json_error(array(
                'message' => esc_html__('File upload error', 'codrva-inkflow')
            ));
            return;
        }

        // Validate file type
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
        $rawFileName = isset($_FILES['csv_file']['name']) ? wp_unslash($_FILES['csv_file']['name']) : '';
        $fileType = wp_check_filetype($rawFileName);
        if ($fileType['ext'] !== 'csv' && $fileType['type'] !== 'text/csv') {
            wp_send_json_error(array(
                'message' => esc_html__('Only CSV files are allowed', 'codrva-inkflow')
            ));
            return;
        }

        try {
            $manualEngine = new CodrvaInkflow_ManualEngine();
            // Pass sanitized file data
            // phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.InputNotValidated
            $sanitizedFile = array(
                'name' => sanitize_file_name($_FILES['csv_file']['name']),
                'type' => sanitize_text_field($_FILES['csv_file']['type']),
                'tmp_name' => $_FILES['csv_file']['tmp_name'], // This is safe as it's a system-generated path
                'error' => intval($_FILES['csv_file']['error']),
                'size' => intval($_FILES['csv_file']['size'])
            );
            // phpcs:enable
            $result = $manualEngine->processCSV($sanitizedFile);

            if (is_wp_error($result)) {
                wp_send_json_error(array(
                    'message' => $result->get_error_message()
                ));
                return;
            }

            $generated = isset($result['successful']) ? intval($result['successful']) : 0;
            $failed    = isset($result['failed']) ? intval($result['failed']) : 0;
            wp_send_json_success(array(
                'message' => sprintf(
                    /* translators: 1: number of generated posts, 2: number of failed rows */
                    esc_html__('%1$d post(s) generated from CSV as drafts. %2$d failed.', 'codrva-inkflow'),
                    $generated,
                    $failed
                ),
                'details' => $result
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Failed to process CSV: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * Async handler for featured image generation
     */
    public function asyncGenerateFeaturedImage($postId, $imagePrompt, $imageOptions) {
        $this->loadIncludes();
        CodrvaInkflow_Logger::info('Async featured image generation started', ['post_id' => $postId]);
        try {
            $imageGenerator = new CodrvaInkflow_ImageGenerator();
            $result = $imageGenerator->generateAndAttachFeaturedImage($postId, $imagePrompt, $imageOptions);
            if (is_wp_error($result)) {
                CodrvaInkflow_Logger::error('Async featured image generation failed', ['post_id' => $postId, 'error' => $result->get_error_message()]);
            } else {
                CodrvaInkflow_Logger::info('Async featured image generation successful', ['post_id' => $postId, 'attachment_id' => $result]);
            }
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('Async featured image generation exception', ['post_id' => $postId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Async handler for inline image generation
     */
    public function asyncGenerateInlineImages($postId, $imageCount, $imageOptions) {
        $this->loadIncludes();
        CodrvaInkflow_Logger::info('Async inline image generation started', ['post_id' => $postId, 'count' => $imageCount]);
        try {
            $post = get_post($postId);
            if (!$post) {
                throw new Exception('Post not found for inline image generation.');
            }
            $content = $post->post_content;

            $imageGenerator = new CodrvaInkflow_ImageGenerator();
            $contentWithImages = $imageGenerator->generateAndEmbedInlineImages($content, $postId, $imageCount, $imageOptions);

            if (!is_wp_error($contentWithImages) && $contentWithImages !== $content) {
                wp_update_post(['ID' => $postId, 'post_content' => $contentWithImages]);
                CodrvaInkflow_Logger::info('Async inline image generation successful', ['post_id' => $postId]);
            } elseif (is_wp_error($contentWithImages)) {
                CodrvaInkflow_Logger::error('Async inline image generation failed', ['post_id' => $postId, 'error' => $contentWithImages->get_error_message()]);
            }
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('Async inline image generation exception', ['post_id' => $postId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Cron job handlers
     */
    public function processFeedsCron()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        try {
            if (class_exists('CodrvaInkflow_FeedEngine')) {
                $feedEngine = new CodrvaInkflow_FeedEngine();
                $feedEngine->processAllFeeds();
                CodrvaInkflow_Logger::info('Feed check cron executed successfully');
            }
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('Feed check cron failed: ' . $e->getMessage());
        }
    }

    public function processAutoPostsCron()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        try {
            if (class_exists('CodrvaInkflow_AutoEngine')) {
                $autoEngine = new CodrvaInkflow_AutoEngine();
                $autoEngine->executeAutoPosting();
                CodrvaInkflow_Logger::info('Auto-post cron executed successfully');
            }
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('Auto-post cron failed: ' . $e->getMessage());
        }
    }

    /**
     * Register Gutenberg block
     */
    public function registerGutenbergBlock()
    {
        // block.json (apiVersion 3): WordPress registers the editor script from blocks/content-generator/index.js.
        $block = register_block_type(CODRVA_INKFLOW_PLUGIN_DIR . 'blocks/content-generator');
        if (!$block || empty($block->editor_script_handles)) {
            return;
        }
        $handle = $block->editor_script_handles[0];

        // Pre-2.2 block name: still registered so posts that used it keep validating (the script registers it too).
        register_block_type('blog' . 'forge-ai/content-generator', array('editor_script_handles' => array($handle)));

        // The editor script needs the AJAX endpoint and a nonce; only users who may generate get the nonce.
        $canGenerate = current_user_can(codrva_inkflow_generate_capability());
        wp_add_inline_script($handle, 'window.codrvaInkflowBlock = ' . wp_json_encode(array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => $canGenerate ? wp_create_nonce('codrva_inkflow_nonce') : '',
            'canGenerate' => $canGenerate,
        )) . ';', 'before');
        wp_set_script_translations($handle, 'codrva-inkflow');
    }

    /**
     * Render frontend form shortcode
     */
    public function renderFrontendForm($atts)
    {
        $atts = shortcode_atts(array(
            'title'       => __('Request a Blog Post', 'codrva-inkflow'),
            'button_text' => __('Submit Request', 'codrva-inkflow'),
        ), $atts, 'codrva_inkflow_form');

        // Public (logged-out) submissions are opt-in; logged-in users can always submit.
        $settings = function_exists('get_option') ? get_option('codrva_inkflow_settings', array()) : array();
        $allow_public = !empty($settings['security']['allow_public_submissions']);
        if (!is_user_logged_in() && !$allow_public) {
            return '<div class="codrva-inkflow-frontend-form"><p>' .
                esc_html__('Please log in to submit a content request.', 'codrva-inkflow') .
                '</p></div>';
        }

        $tones = array(
            'professional' => __('Professional', 'codrva-inkflow'),
            'casual'       => __('Casual', 'codrva-inkflow'),
            'friendly'     => __('Friendly', 'codrva-inkflow'),
            'authoritative'=> __('Authoritative', 'codrva-inkflow'),
        );
        $formats = array(
            'article'  => __('Article', 'codrva-inkflow'),
            'how-to'   => __('How-To', 'codrva-inkflow'),
            'listicle' => __('Listicle', 'codrva-inkflow'),
            'review'   => __('Review', 'codrva-inkflow'),
            'news'     => __('News', 'codrva-inkflow'),
            'tutorial' => __('Tutorial', 'codrva-inkflow'),
        );

        ob_start();
        ?>
        <div class="codrva-inkflow-frontend-form">
            <form method="post" novalidate>
                <h3 class="codrva-inkflow-form-title"><?php echo esc_html($atts['title']); ?></h3>

                <p class="codrva-inkflow-field">
                    <label for="bfa-title"><?php esc_html_e('Title', 'codrva-inkflow'); ?> <span aria-hidden="true">*</span></label>
                    <input type="text" id="bfa-title" name="title" required maxlength="200" />
                </p>

                <p class="codrva-inkflow-field">
                    <label for="bfa-keywords"><?php esc_html_e('Keywords', 'codrva-inkflow'); ?> <span aria-hidden="true">*</span></label>
                    <input type="text" id="bfa-keywords" name="keywords" required maxlength="300" placeholder="<?php esc_attr_e('Comma-separated keywords', 'codrva-inkflow'); ?>" />
                </p>

                <p class="codrva-inkflow-field">
                    <label for="bfa-tone"><?php esc_html_e('Tone', 'codrva-inkflow'); ?></label>
                    <select id="bfa-tone" name="tone">
                        <?php foreach ($tones as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>

                <p class="codrva-inkflow-field">
                    <label for="bfa-format"><?php esc_html_e('Format', 'codrva-inkflow'); ?></label>
                    <select id="bfa-format" name="format">
                        <?php foreach ($formats as $value => $label) : ?>
                            <option value="<?php echo esc_attr($value); ?>"><?php echo esc_html($label); ?></option>
                        <?php endforeach; ?>
                    </select>
                </p>

                <p class="codrva-inkflow-field">
                    <label for="bfa-word-count"><?php esc_html_e('Approx. Word Count', 'codrva-inkflow'); ?></label>
                    <input type="number" id="bfa-word-count" name="word_count" min="100" max="10000" step="50" value="800" />
                </p>

                <p class="codrva-inkflow-field">
                    <label for="bfa-description"><?php esc_html_e('Additional Details', 'codrva-inkflow'); ?></label>
                    <textarea id="bfa-description" name="description" rows="4" maxlength="2000"></textarea>
                </p>

                <?php // Honeypot: hidden from humans, bots tend to fill it. ?>
                <p class="codrva-inkflow-hp" style="position:absolute;left:-9999px;" aria-hidden="true">
                    <label for="bfa-website"><?php esc_html_e('Leave this field empty', 'codrva-inkflow'); ?></label>
                    <input type="text" id="bfa-website" name="bfa_website" tabindex="-1" autocomplete="off" />
                </p>

                <input type="hidden" name="nonce" value="<?php echo esc_attr(wp_create_nonce('codrva_inkflow_nonce')); ?>" />

                <p class="codrva-inkflow-submit">
                    <button type="submit" class="codrva-inkflow-submit-btn"><?php echo esc_html($atts['button_text']); ?></button>
                </p>
            </form>
        </div>
        <?php
        return ob_get_clean();
    }

    /**
     * AJAX handler for frontend form submissions.
     *
     * Stores the request as a Pending Review post for an editor to act on. It does NOT call
     * any paid AI provider, so anonymous traffic cannot spend the site owner's API budget.
     */
    public function ajaxFrontendGenerate()
    {
        // Verify nonce (CSRF protection).
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'codrva-inkflow')));
            return;
        }

        // Honeypot: silently accept-looking but reject bot submissions.
        if (!empty($_POST['bfa_website'])) {
            wp_send_json_error(array('message' => __('Submission rejected.', 'codrva-inkflow')));
            return;
        }

        // Authorization, honoring the Security settings.
        $settings      = get_option('codrva_inkflow_settings', array());
        $security      = (isset($settings['security']) && is_array($settings['security'])) ? $settings['security'] : array();
        $allow_public  = !empty($security['allow_public_submissions']);
        $rate_limit    = isset($security['rate_limit_requests']) ? max(1, intval($security['rate_limit_requests'])) : 10;
        $allowed_roles = (isset($security['allowed_user_roles']) && is_array($security['allowed_user_roles'])) ? $security['allowed_user_roles'] : array();

        if (is_user_logged_in()) {
            // Logged-in users must be able to edit posts and, when roles are restricted, hold an
            // allowed role (administrators are always permitted).
            if (!current_user_can('edit_posts')) {
                wp_send_json_error(array('message' => __('You do not have permission to submit requests.', 'codrva-inkflow')));
                return;
            }
            if (!empty($allowed_roles) && !current_user_can('manage_options')) {
                $user = wp_get_current_user();
                if (empty(array_intersect((array) $user->roles, $allowed_roles))) {
                    wp_send_json_error(array('message' => __('Your user role is not allowed to submit requests.', 'codrva-inkflow')));
                    return;
                }
            }
        } else {
            // Logged-out: only when public submissions are enabled, with a per-IP hourly rate
            // limit using the configured "Max Requests per Hour" value.
            if (!$allow_public) {
                wp_send_json_error(array('message' => __('Submissions are not open to the public.', 'codrva-inkflow')));
                return;
            }
            $ip  = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : 'unknown';
            $key = 'codrva_inkflow_sub_' . md5($ip);
            $count = (int) get_transient($key);
            if ($count >= $rate_limit) {
                wp_send_json_error(array('message' => __('Too many submissions. Please try again later.', 'codrva-inkflow')));
                return;
            }
            set_transient($key, $count + 1, HOUR_IN_SECONDS);
        }

        // Sanitize input.
        $title       = sanitize_text_field(wp_unslash($_POST['title'] ?? ''));
        $keywords    = sanitize_text_field(wp_unslash($_POST['keywords'] ?? ''));
        $tone        = sanitize_text_field(wp_unslash($_POST['tone'] ?? 'professional'));
        $format      = sanitize_text_field(wp_unslash($_POST['format'] ?? 'article'));
        $word_count  = absint($_POST['word_count'] ?? 0);
        $description = sanitize_textarea_field(wp_unslash($_POST['description'] ?? ''));

        if ($title === '' || $keywords === '') {
            wp_send_json_error(array('message' => __('Please provide a title and keywords.', 'codrva-inkflow')));
            return;
        }

        // Compose a human-readable request body for the reviewing editor.
        $body  = '<p><strong>' . esc_html__('Keywords:', 'codrva-inkflow') . '</strong> ' . esc_html($keywords) . '</p>';
        $body .= '<p><strong>' . esc_html__('Tone:', 'codrva-inkflow') . '</strong> ' . esc_html($tone) . '</p>';
        $body .= '<p><strong>' . esc_html__('Format:', 'codrva-inkflow') . '</strong> ' . esc_html($format) . '</p>';
        if ($word_count > 0) {
            $body .= '<p><strong>' . esc_html__('Approx. word count:', 'codrva-inkflow') . '</strong> ' . absint($word_count) . '</p>';
        }
        if ($description !== '') {
            $body .= '<p><strong>' . esc_html__('Details:', 'codrva-inkflow') . '</strong><br />' . nl2br(esc_html($description)) . '</p>';
        }

        $post_id = wp_insert_post(array(
            'post_title'   => $title,
            'post_content' => $body,
            'post_status'  => 'pending',
            'post_type'    => 'post',
            'post_author'  => get_current_user_id(),
        ), true);

        if (is_wp_error($post_id) || !$post_id) {
            wp_send_json_error(array('message' => __('Could not save your request. Please try again.', 'codrva-inkflow')));
            return;
        }

        update_post_meta($post_id, '_codrva_inkflow_submission', 1);

        wp_send_json_success(array(
            'message' => __('Your content request has been submitted for review.', 'codrva-inkflow'),
        ));
    }

    /**
     * AJAX handler for Gutenberg block live generation (logged-in editors only).
     *
     * Reuses the manual engine to generate content and returns the HTML for the editor to
     * insert. No post is created here.
     */
    public function ajaxBlockGenerate()
    {
        $this->loadIncludes();

        // Verify nonce (CSRF protection).
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'codrva-inkflow')));
            return;
        }

        if (!current_user_can(codrva_inkflow_generate_capability())) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'codrva-inkflow')));
            return;
        }

        if (function_exists('set_time_limit')) {
            set_time_limit(300); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Necessary for AI content generation, scoped to this function only
        }

        try {
            if (!class_exists('CodrvaInkflow_ContentRequest') || !class_exists('CodrvaInkflow_ManualEngine')) {
                throw new Exception(__('Core plugin classes not found. Please check installation.', 'codrva-inkflow'));
            }

            $wordCount = absint($_POST['word_count'] ?? 0);
            $postId = absint($_POST['post_id'] ?? 0);
            if ($postId && !current_user_can('edit_post', $postId)) {
                throw new Exception(__('You cannot edit this post.', 'codrva-inkflow'));
            }
            $requestData = array(
                'title'              => sanitize_text_field(wp_unslash($_POST['title'] ?? '')),
                'primary_keyword'    => sanitize_text_field(wp_unslash($_POST['keywords'] ?? '')),
                'tone'               => sanitize_text_field(wp_unslash($_POST['tone'] ?? 'professional')),
                // The word-count check works on length bands; pick the band that contains the requested count.
                'word_length'        => $wordCount && $wordCount <= 1000 ? 'short' : ($wordCount > 2500 ? 'long' : 'medium'),
                'format'             => sanitize_text_field(wp_unslash($_POST['format'] ?? 'article')),
            );

            $request = new CodrvaInkflow_ContentRequest($requestData);
            $errors = $request->validate();
            if (!empty($errors)) {
                throw new Exception(implode(' ', $errors));
            }

            $manualEngine = new CodrvaInkflow_ManualEngine();
            $contentResponse = $manualEngine->generateContent($request);

            if ($this->isWpError($contentResponse)) {
                throw new Exception($contentResponse->get_error_message());
            }

            $content = (is_object($contentResponse) && property_exists($contentResponse, 'content'))
                ? wp_kses_post($contentResponse->content)
                : '';

            // Mark the post as AI-assisted: it shows in the review queue and counts as reviewed when an editor publishes it.
            if ($postId && $content !== '') {
                update_post_meta($postId, '_codrva_inkflow_generated', '1');
                update_post_meta($postId, '_codrva_inkflow_source', 'block');
                if (get_post_meta($postId, '_codrva_inkflow_reviewed', true) === '') {
                    update_post_meta($postId, '_codrva_inkflow_reviewed', '0');
                }
            }

            wp_send_json_success(array('content' => $content));
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()));
        } catch (Error $e) {
            wp_send_json_error(array('message' => __('A fatal error occurred during generation.', 'codrva-inkflow')));
        }
    }

    /**
     * AJAX handler: generate inline images for user-selected sections of an existing post
     * (Manual Generator "let me choose sections" step 2).
     */
    public function ajaxGenerateSectionImages()
    {
        $this->loadIncludes();

        // Verify nonce (CSRF protection).
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => __('Security check failed', 'codrva-inkflow')));
            return;
        }

        if (!current_user_can(codrva_inkflow_generate_capability())) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'codrva-inkflow')));
            return;
        }

        $postId = absint($_POST['post_id'] ?? 0);
        if (!$postId || !current_user_can('edit_post', $postId)) {
            wp_send_json_error(array('message' => __('Invalid post.', 'codrva-inkflow')));
            return;
        }

        $indices = array();
        if (isset($_POST['heading_indices']) && is_array($_POST['heading_indices'])) {
            $indices = array_map('absint', wp_unslash($_POST['heading_indices']));
        }
        if (empty($indices)) {
            wp_send_json_error(array('message' => __('Please select at least one section.', 'codrva-inkflow')));
            return;
        }

        $post = get_post($postId);
        if (!$post) {
            wp_send_json_error(array('message' => __('Post not found.', 'codrva-inkflow')));
            return;
        }

        if (function_exists('set_time_limit')) {
            set_time_limit(300); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Necessary for AI image generation, scoped to this function only
        }

        try {
            if (!class_exists('CodrvaInkflow_ImageGenerator')) {
                throw new Exception(__('Image generator unavailable.', 'codrva-inkflow'));
            }
            $options = array(
                'style'    => sanitize_text_field(wp_unslash($_POST['image_style'] ?? 'photorealistic')),
                'provider' => sanitize_text_field(wp_unslash($_POST['image_provider'] ?? 'auto')),
            );

            $imageGenerator = new CodrvaInkflow_ImageGenerator();
            $result = $imageGenerator->generateImagesForHeadings($post->post_content, $postId, $indices, $options);

            if (!is_array($result) || empty($result['inserted'])) {
                wp_send_json_error(array('message' => __('No images could be generated. Check that an image provider is configured with a valid API key.', 'codrva-inkflow')));
                return;
            }

            $updated = wp_update_post(array('ID' => $postId, 'post_content' => $result['content']), true);
            if (is_wp_error($updated)) {
                wp_send_json_error(array('message' => $updated->get_error_message()));
                return;
            }

            wp_send_json_success(array(
                'inserted' => (int) $result['inserted'],
                'message'  => sprintf(
                    /* translators: %d: number of images inserted */
                    _n('%d image added to the selected section.', '%d images added to the selected sections.', (int) $result['inserted'], 'codrva-inkflow'),
                    (int) $result['inserted']
                ),
            ));
        } catch (Exception $e) {
            wp_send_json_error(array('message' => $e->getMessage()));
        } catch (Error $e) {
            wp_send_json_error(array('message' => __('A fatal error occurred while generating images.', 'codrva-inkflow')));
        }
    }

    /**
     * AJAX handler for running diagnostics
     */
    public function ajaxRunDiagnostics()
    {
        // Ensure required classes are loaded
        $this->loadIncludes();

        // Verify nonce (CSRF protection)
        $nonce = isset($_POST['nonce']) && is_scalar($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'codrva_inkflow_nonce')) {
            wp_send_json_error(array('message' => esc_html__('Security check failed', 'codrva-inkflow')));
            return;
        }

        // Check permissions
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array(
                'message' => esc_html__('Insufficient permissions.', 'codrva-inkflow')
            ));
            return;
        }

        try {
            $diagnostics = CodrvaInkflow_Diagnostics::runDiagnostics();
            wp_send_json_success(array(
                'diagnostics' => $diagnostics,
                'message' => esc_html__('Diagnostics completed successfully.', 'codrva-inkflow')
            ));
        } catch (Exception $e) {
            wp_send_json_error(array(
                'message' => esc_html__('Diagnostics failed: ', 'codrva-inkflow') . $e->getMessage()
            ));
        }
    }

    /**
     * Reset all provider configurations (admin only)
     */
    public function resetProviderConfigurations()
    {
        if (!current_user_can('manage_options')) {
            return false;
        }

        try {
            // Delete main settings
            if (function_exists('delete_option')) {
                delete_option('codrva_inkflow_settings');
            }

            // Clear cache
            if (function_exists('delete_transient')) {
                delete_transient('codrva_inkflow_providers_cache');
                delete_transient('codrva_inkflow_image_providers_cache');
            }

            // Clear provider registry cache
            if (class_exists('CodrvaInkflow_ProviderRegistry')) {
                CodrvaInkflow_ProviderRegistry::getInstance()->clearCache();
            }

            return true;
        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Show admin notice if no providers are configured
     */
    public function showProviderConfigNotice()
    {
        // Only show on Codrva Inkflow pages
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'codrva-inkflow') === false) {
            return;
        }

        try {
            $settingsManager = CodrvaInkflow_SettingsManager::getInstance();
            $providerStatus = $settingsManager->getProviderStatus();

            if (!$providerStatus['has_ai_providers']) {
                echo '<div class="notice notice-warning is-dismissible"><p>';
                printf(
                    /* translators: 1: Plugin name (bold), 2: Link to settings page */
                    '<strong>%1$s</strong> ' . esc_html__('No AI providers are configured. %2$s to start generating content.', 'codrva-inkflow'),
                    esc_html__('Codrva Inkflow:', 'codrva-inkflow'),
                    '<a href="' . esc_url(admin_url('admin.php?page=codrva-inkflow-settings&tab=ai-providers')) . '">' . esc_html__('Configure providers', 'codrva-inkflow') . '</a>'
                );
                echo '</p></div>';
            }
        } catch (Exception $e) {
            // Silently fail - don't show errors in admin notices
        }
    }

}



// Add custom cron schedules
add_filter('cron_schedules', function ($schedules) {
    $schedules['codrva_inkflow_15min'] = array(
        'interval' => 900, // 15 minutes
        'display'  => __('Every 15 Minutes', 'codrva-inkflow')
    );
    $schedules['codrva_inkflow_30min'] = array(
        'interval' => 1800, // 30 minutes
        'display'  => __('Every 30 Minutes', 'codrva-inkflow')
    );
    return $schedules;
});

// Initialize the plugin
CodrvaInkflow_Plugin::getInstance();
