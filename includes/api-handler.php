<?php
/**
 * Codrva AI Blog Generator API Handler
 * 
 * @package BlogForgeAI
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * AI Provider Interface
 */
interface BlogForgeAI_ProviderInterface {
    public function generateContent($prompt, $options = array());
    public function validateCredentials();
    public function getRemainingQuota();
    public function getProviderName();
    public function getProviderInfo();
}

/**
 * Abstract Provider with shared request logic
 */
abstract class BlogForgeAI_AbstractProvider {
    protected $apiKey;
    protected $baseUrl;

    public function __construct($apiKey, $options = array()) {
        $this->apiKey = $apiKey;
        $this->processOptions($options);
    }

    /**
     * Process options from settings and apply them to provider properties.
     * This method can be overridden by child classes for specific logic.
     */
    protected function processOptions($options) {
        if (!is_array($options)) {
            return;
        }
        foreach ($options as $key => $value) {
            if (property_exists($this, $key)) {
                $this->{$key} = $value;
            }
        }
    }

    abstract protected function getHeaders();
    abstract public function getProviderName();

    protected function makeRequest($endpoint, $data = array(), $method = 'POST') {
        $url = $this->baseUrl . $endpoint;
        
        // Gemini specific URL format
        if ($this->getProviderName() === 'Google Gemini') {
            $url .= '?key=' . $this->apiKey;
        }

        $headers = $this->getHeaders();

        // Honor the configured request timeout (Settings > Performance), with a sane floor.
        $perf = function_exists('get_option') ? (get_option('blogforge_ai_settings', array())['performance'] ?? array()) : array();
        $timeout = isset($perf['request_timeout']) ? max(10, intval($perf['request_timeout'])) : 120;

        $args = array(
            'method' => $method,
            'headers' => $headers,
            'timeout' => $timeout,
            'sslverify' => true
        );
        
        if ($method === 'POST' && !empty($data)) {
            $args['body'] = json_encode($data);
        }
        
        $response = wp_remote_request($url, $args);
        
        // Retry without SSL verification if initial request fails (common in local XAMPP environments)
        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            BlogForgeAI_Helpers::logError($this->getProviderName() . ' API SSL request failed: ' . $error_message);
            
            // Only retry for connection/SSL/timeout errors
            if (strpos(strtolower($error_message), 'ssl') !== false || 
                strpos(strtolower($error_message), 'certificate') !== false || 
                strpos(strtolower($error_message), 'connect') !== false ||
                strpos(strtolower($error_message), 'timeout') !== false ||
                strpos(strtolower($error_message), 'timed out') !== false) {
                BlogForgeAI_Helpers::logError('Retrying request without SSL verification (Dev/Local environment fix)...');
                $args['sslverify'] = false;
                $response = wp_remote_request($url, $args);
            }
        }
        
        if (is_wp_error($response)) {
            BlogForgeAI_Helpers::logError($this->getProviderName() . ' API request failed: ' . $response->get_error_message());
            return $response;
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        if ($status_code !== 200) {
            $error_message = $this->getProviderName() . ' API error: ' . $status_code;
            $decoded_body = json_decode($body, true);
            if (isset($decoded_body['error']['message'])) {
                $error_message .= ' - ' . $decoded_body['error']['message'];
            }
            BlogForgeAI_Helpers::logError($error_message);
            return new WP_Error('api_error', $error_message);
        }
        
        $decoded_response = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            BlogForgeAI_Helpers::logError('Failed to decode ' . $this->getProviderName() . ' API response');
            return new WP_Error('decode_error', 'Failed to decode API response');
        }
        
        return $decoded_response;
    }
}

/**
 * OpenAI Provider
 */
class BlogForgeAI_OpenAIProvider extends BlogForgeAI_AbstractOpenAIProvider implements BlogForgeAI_ProviderInterface {
    
    protected $model = 'gpt-4o';
    protected $maxTokens = 4000;
    protected $temperature = 0.7;
    
    public function generateContent($prompt, $options = array()) {
        $messages = array(
            array(
                'role' => 'system',
                'content' => 'You are a professional content writer specializing in SEO-optimized blog posts. Generate high-quality, engaging content that follows best practices for readability and search engine optimization.'
            ),
            array(
                'role' => 'user',
                'content' => $prompt
            )
        );
        
        $data = array(
            'model' => $this->model,
            'messages' => $messages,
            'max_tokens' => $this->maxTokens,
            'temperature' => $this->temperature,
            'top_p' => 1,
            'frequency_penalty' => 0,
            'presence_penalty' => 0
        );
        
        $response = $this->makeRequest('/chat/completions', $data);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        if (!isset($response['choices'][0]['message']['content'])) {
            if (class_exists('WP_Error')) {
                return new WP_Error('invalid_response', 'Invalid response from OpenAI API');
            } else {
                return array('error' => 'Invalid response from OpenAI API');
            }
        }
        
        return array(
            'content' => trim($response['choices'][0]['message']['content']),
            'tokens_used' => isset($response['usage']['total_tokens']) ? $response['usage']['total_tokens'] : 0,
            'model' => $this->model,
            'provider' => 'openai'
        );
    }
    
    public function getRemainingQuota() {
        // OpenAI doesn't provide quota information via API
        return null;
    }
    
    public function getProviderName() {
        return 'OpenAI';
    }
    
    public function getProviderInfo() {
        return array(
            'name' => 'OpenAI',
            'models' => array('gpt-4o-mini', 'gpt-4o', 'gpt-4.1', 'gpt-4.1-mini', 'gpt-4-turbo', 'gpt-3.5-turbo'),
            'max_tokens' => 4096,
            'supports_streaming' => true
        );
    }
}

/**
 * Google Gemini Provider
 */
class BlogForgeAI_GeminiProvider extends BlogForgeAI_AbstractProvider implements BlogForgeAI_ProviderInterface {
    
    protected $model = 'gemini-1.5-flash';
    protected $maxTokens = 4000;
    protected $temperature = 0.7;
    
    public function __construct($apiKey, $options = array()) {
        $this->baseUrl = 'https://generativelanguage.googleapis.com/v1beta';
        parent::__construct($apiKey, $options);
    }
    
    public function generateContent($prompt, $options = array()) {
        $data = array(
            'contents' => array(
                array(
                    'parts' => array(
                        array('text' => $prompt)
                    )
                )
            ),
            'generationConfig' => array(
                'temperature' => $this->temperature,
                'maxOutputTokens' => $this->maxTokens,
                'topP' => 0.8,
                'topK' => 40
            )
        );
        
        $response = $this->makeRequest("/models/{$this->model}:generateContent", $data);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        if (!isset($response['candidates'][0]['content']['parts'][0]['text'])) {
            if (class_exists('WP_Error')) {
                return new WP_Error('invalid_response', 'Invalid response from Gemini API');
            } else {
                return array('error' => 'Invalid response from Gemini API');
            }
        }
        
        return array(
            'content' => trim($response['candidates'][0]['content']['parts'][0]['text']),
            'tokens_used' => isset($response['usageMetadata']['totalTokenCount']) ? $response['usageMetadata']['totalTokenCount'] : 0,
            'model' => $this->model,
            'provider' => 'gemini'
        );
    }
    
    public function validateCredentials() {
        $response = $this->makeRequest('/models', array(), 'GET');
        if (is_wp_error($response)) {
            return $response;
        }
        return true;
    }
    
    public function getRemainingQuota() {
        // Gemini doesn't provide quota information via API
        return null;
    }
    
    public function getProviderName() {
        return 'Google Gemini';
    }
    
    public function getProviderInfo() {
        return array(
            'name' => 'Google Gemini',
            'models' => array('gemini-1.5-flash', 'gemini-2.0-flash', 'gemini-2.5-flash', 'gemini-2.5-pro', 'gemini-1.5-pro'),
            'max_tokens' => 8192,
            'supports_streaming' => true
        );
    }
    
    protected function getHeaders() {
        return array(
            'Content-Type' => 'application/json'
        );
    }
}

/**
 * Main AI Handler Class
 */
class BlogForgeAI_Handler {
    
    private $providers = array();
    private $activeProvider = null;
    private $fallbackEnabled = true;
    private $rateLimiter = array();
    
    public function __construct() {
        $this->loadProviders();
    }
    
    /**
     * Load configured providers using the provider registry
     */
    private function loadProviders() {
        $this->providers = array();

        try {
            // Use the SettingsManager as the single source of truth for provider configurations.
            $settingsManager = BlogForgeAI_SettingsManager::getInstance();
            $enabledProviders = $settingsManager->getEnabledAIProviders();

            BlogForgeAI_Logger::info('Found ' . count($enabledProviders) . ' enabled AI providers');

            if (empty($enabledProviders)) {
                BlogForgeAI_Logger::warning('No enabled AI providers found');
                return; // Exit early if no providers are configured and enabled.
            }

            foreach ($enabledProviders as $key => $config) {
                BlogForgeAI_Logger::info("Processing provider $key");

                $apiKey = $config['decrypted_api_key'] ?? '';

                // This check is redundant if getEnabledAIProviders works correctly, but it's a good safeguard.
                if (empty($apiKey)) {
                    BlogForgeAI_Logger::info("Skipping provider {$key} due to missing decrypted API key.");
                    continue;
                }

                try {
                    $providerInstance = null;
                    switch ($key) {
                        case 'openai':
                            $providerInstance = new BlogForgeAI_OpenAIProvider($apiKey, $config['settings'] ?? array());
                            break;
                        case 'gemini':
                            $providerInstance = new BlogForgeAI_GeminiProvider($apiKey, $config['settings'] ?? array());
                            break;
                        case 'claude':
                            $providerInstance = new BlogForgeAI_ClaudeProvider($apiKey, $config['settings'] ?? array());
                            break;
                        default:
                            BlogForgeAI_Logger::warning('Unknown provider type: ' . $key);
                            continue 2;
                    }

                    // Trust the stored configuration. Do not re-validate on every load.
                // Validation happens on save/test. Runtime failures will be handled during generation.
                if ($providerInstance) {
                    $priority = $config['priority'] ?? 5;
                    $this->registerProvider($key, $providerInstance, $priority);
                    // Log success (optional, keep minimal)
                }
                } catch (Exception $e) {
                    BlogForgeAI_Logger::error("Failed to initialize provider $key: " . $e->getMessage());
                    continue;
                }
            }

            // Re-sort the final list of validated providers by priority
            uasort($this->providers, function($a, $b) {
                return ($a['priority'] ?? 5) <=> ($b['priority'] ?? 5);
            });

            BlogForgeAI_Logger::info('Total providers loaded and validated: ' . count($this->providers));

        } catch (Exception $e) {
            BlogForgeAI_Logger::error('Error loading providers: ' . $e->getMessage());
        }
    }
    
    /**
     * Register a provider
     */
    public function registerProvider($key, BlogForgeAI_ProviderInterface $provider, $priority = 5) {
        $this->providers[$key] = array(
            'instance' => $provider,
            'priority' => $priority,
            'enabled' => true,
            'error_count' => 0,
            'last_error' => null
        );
    }
    
    /**
     * Generate content using available providers
     */
    public function generateContent($prompt, $options = array()) {
        if (empty($this->providers)) {
            if (class_exists('WP_Error')) {
                return new WP_Error('no_providers', 'No AI providers configured');
            } else {
                return array('error' => 'No AI providers configured');
            }
        }
        
        $errors = array();
        
        foreach ($this->providers as $key => $config) {
            if (!$config['enabled']) {
                continue;
            }
            
            // Check rate limiting
            if ($this->isRateLimited($key)) {
                $errors[$key] = 'Rate limited';
                continue;
            }
            
            $provider = $config['instance'];
            
            try {
                $startTime = microtime(true);
                $result = $provider->generateContent($prompt, $options);
                $endTime = microtime(true);
                
                $isError = false;
                $errorMessage = '';
                
                if (function_exists('is_wp_error') && is_wp_error($result)) {
                    $isError = true;
                    $errorMessage = $result->get_error_message();
                } elseif (isset($result['error'])) {
                    $isError = true;
                    $errorMessage = $result['error'];
                }
                
                if ($isError) {
                    $this->recordError($key, $errorMessage);
                    $errors[$key] = $errorMessage;
                    
                    if (!$this->fallbackEnabled) {
                        return $result;
                    }
                    
                    continue;
                }
                
                // Success - log usage and return result
                $this->recordSuccess($key);
                $this->logApiUsage($key, $result);
                
                $result['response_time'] = $endTime - $startTime;
                $result['provider_used'] = $key;
                
                return $result;
                
            } catch (Exception $e) {
                $this->recordError($key, $e->getMessage());
                $errors[$key] = $e->getMessage();
                
                if (!$this->fallbackEnabled) {
                    if (class_exists('WP_Error')) {
                        return new WP_Error('provider_error', $e->getMessage());
                    } else {
                        return array('error' => $e->getMessage());
                    }
                }
            }
        }
        
        // All providers failed - provide actionable error message
        $errorMessage = sprintf(
            'Content generation failed. All configured AI providers encountered errors: %s. Please check your API keys and provider settings.',
            implode(', ', $errors)
        );
        
        if (class_exists('BlogForgeAI_Helpers')) {
            BlogForgeAI_Helpers::logError('All AI providers failed: ' . implode(', ', $errors));
        }
        
        $suggestion = 'Try checking your API keys in Settings > AI Providers';
        
        $settingsUrl = function_exists('admin_url') ? 
            admin_url('admin.php?page=blogforge-ai-settings&tab=ai-providers') : 
            '#';
        
        if (class_exists('WP_Error')) {
            return new WP_Error('all_providers_failed', $errorMessage, array(
                'errors' => $errors,
                'suggestion' => $suggestion,
                'settings_url' => $settingsUrl
            ));
        } else {
            return array(
                'error' => $errorMessage,
                'errors' => $errors,
                'suggestion' => $suggestion,
                'settings_url' => $settingsUrl
            );
        }
    }
    
    /**
     * Validate provider credentials
     */
    public function validateProvider($key) {
        if (!isset($this->providers[$key])) {
            if (class_exists('WP_Error')) {
                return new WP_Error('provider_not_found', 'Provider not found');
            } else {
                return array('error' => 'Provider not found');
            }
        }
        
        $provider = $this->providers[$key]['instance'];
        
        try {
            $isValid = $provider->validateCredentials();
            
            if ($isValid === true) {
                $this->recordSuccess($key);
                return true;
            } else {
                $errorMessage = is_wp_error($isValid) ? $isValid->get_error_message() : 'Invalid credentials';
                $this->recordError($key, $errorMessage);
                
                if (class_exists('WP_Error')) {
                    return new WP_Error('invalid_credentials', $errorMessage);
                } else {
                    return array('error' => $errorMessage);
                }
            }
            
        } catch (Exception $e) {
            $this->recordError($key, $e->getMessage());
            if (class_exists('WP_Error')) {
                return new WP_Error('validation_error', $e->getMessage());
            } else {
                return array('error' => $e->getMessage());
            }
        }
    }
    
    /**
     * Get available providers
     */
    public function getAvailableProviders() {
        $available = array();
        
        foreach ($this->providers as $key => $config) {
            $provider = $config['instance'];
            $available[$key] = array(
                'name' => $provider->getProviderName(),
                'info' => $provider->getProviderInfo(),
                'enabled' => $config['enabled'],
                'priority' => $config['priority'],
                'error_count' => $config['error_count'],
                'last_error' => $config['last_error']
            );
        }
        
        return $available;
    }
    
    /**
     * Set provider priority
     */
    public function setProviderPriority($priorities) {
        foreach ($priorities as $key => $priority) {
            if (isset($this->providers[$key])) {
                $this->providers[$key]['priority'] = intval($priority);
            }
        }
        
        // Re-sort providers
        uasort($this->providers, function($a, $b) {
            return $a['priority'] <=> $b['priority'];
        });
    }
    
    /**
     * Enable/disable fallback
     */
    public function setFallbackEnabled($enabled) {
        $this->fallbackEnabled = (bool) $enabled;
    }
    
    /**
     * Check if provider is rate limited
     */
    private function isRateLimited($key) {
        if (!isset($this->rateLimiter[$key])) {
            return false;
        }
        
        $limit = $this->rateLimiter[$key];
        $now = time();
        
        // Remove old entries
        $limit['requests'] = array_filter($limit['requests'], function($timestamp) use ($now) {
            return ($now - $timestamp) < 3600; // 1 hour window
        });
        
        // Check if limit exceeded
        return count($limit['requests']) >= $limit['max_requests'];
    }
    
    /**
     * Record successful API call
     */
    private function recordSuccess($key) {
        if (isset($this->providers[$key])) {
            $this->providers[$key]['error_count'] = 0;
            $this->providers[$key]['last_error'] = null;
        }
    }
    
    /**
     * Record API error
     */
    private function recordError($key, $error) {
        if (isset($this->providers[$key])) {
            $this->providers[$key]['error_count']++;
            $this->providers[$key]['last_error'] = $error;
            
            // Disable provider if too many errors
            if ($this->providers[$key]['error_count'] >= 5) {
                $this->providers[$key]['enabled'] = false;
                BlogForgeAI_Helpers::logError("Provider $key disabled due to repeated errors");
            }
        }
    }
    
    /**
     * Log API usage
     */
    private function logApiUsage($provider, $result) {
        if (isset($result['tokens_used']) && $result['tokens_used'] > 0) {
            $cost = $this->calculateCost($provider, $result['tokens_used']);
            BlogForgeAI_Database::logApiUsage($provider, $result['tokens_used'], $cost);
        }
    }
    
    /**
     * Calculate API cost (rough estimates)
     */
    private function calculateCost($provider, $tokens) {
        $rates = array(
            'openai' => 0.002 / 1000, // $0.002 per 1K tokens (GPT-3.5-turbo)
            'gemini' => 0.001 / 1000, // $0.001 per 1K tokens
            'claude' => 0.003 / 1000  // $0.003 per 1K tokens
        );
        
        return isset($rates[$provider]) ? $tokens * $rates[$provider] : 0;
    }
    
    /**
     * Get provider statistics
     */
    public function getProviderStats($days = 30) {
        return BlogForgeAI_Database::getApiUsageStats(null, $days);
    }
    
    /**
     * Reset provider errors
     */
    public function resetProviderErrors($key = null) {
        if ($key && isset($this->providers[$key])) {
            $this->providers[$key]['error_count'] = 0;
            $this->providers[$key]['last_error'] = null;
            $this->providers[$key]['enabled'] = true;
        } else {
            foreach ($this->providers as $providerKey => $config) {
                $this->providers[$providerKey]['error_count'] = 0;
                $this->providers[$providerKey]['last_error'] = null;
                $this->providers[$providerKey]['enabled'] = true;
            }
        }
    }
}

/**
 * Anthropic Claude Provider
 */
class BlogForgeAI_ClaudeProvider extends BlogForgeAI_AbstractProvider implements BlogForgeAI_ProviderInterface {
    
    protected $model = 'claude-3-5-sonnet-latest';
    protected $maxTokens = 4000;
    protected $temperature = 0.7;
    
    public function __construct($apiKey, $options = array()) {
        $this->baseUrl = 'https://api.anthropic.com/v1';
        parent::__construct($apiKey, $options);
    }
    
    public function generateContent($prompt, $options = array()) {
        $data = array(
            'model' => $this->model,
            'max_tokens' => $this->maxTokens,
            'temperature' => $this->temperature,
            'messages' => array(
                array(
                    'role' => 'user',
                    'content' => $prompt
                )
            )
        );
        
        $response = $this->makeRequest('/messages', $data);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        if (!isset($response['content'][0]['text'])) {
            if (class_exists('WP_Error')) {
                return new WP_Error('invalid_response', 'Invalid response from Claude API');
            } else {
                return array('error' => 'Invalid response from Claude API');
            }
        }
        
        return array(
            'content' => trim($response['content'][0]['text']),
            'tokens_used' => isset($response['usage']['output_tokens']) ? $response['usage']['output_tokens'] : 0,
            'model' => $this->model,
            'provider' => 'claude'
        );
    }
    
    public function validateCredentials() {
        // Claude doesn't have a simple validation endpoint, so we make a minimal request
        $data = array(
            'model' => $this->model,
            'max_tokens' => 10,
            'messages' => array(
                array(
                    'role' => 'user',
                    'content' => 'Hello'
                )
            )
        );
        
        $response = $this->makeRequest('/messages', $data);
        if (is_wp_error($response)) {
            return $response;
        }
        return true;
    }
    
    public function getRemainingQuota() {
        // Claude doesn't provide quota information via API
        return null;
    }
    
    public function getProviderName() {
        return 'Anthropic Claude';
    }
    
    public function getProviderInfo() {
        return array(
            'name' => 'Anthropic Claude',
            'models' => array('claude-3-5-sonnet-latest', 'claude-3-7-sonnet-latest', 'claude-3-5-haiku-latest', 'claude-sonnet-4-0', 'claude-opus-4-0', 'claude-3-opus-20240229'),
            'max_tokens' => 4096,
            'supports_streaming' => true
        );
    }
    
    protected function getHeaders() {
        return array(
            'x-api-key' => $this->apiKey,
            'Content-Type' => 'application/json',
            'anthropic-version' => '2023-06-01'
        );
    }
}

/**
 * Image Generator Interface
 */
interface BlogForgeAI_ImageProviderInterface {
    public function generateImage($prompt, $options = array());
    public function validateCredentials();
    public function getProviderName();
    public function getProviderInfo();
}

/**
 * Abstract OpenAI Provider for both Text and Image APIs
 */
abstract class BlogForgeAI_AbstractOpenAIProvider extends BlogForgeAI_AbstractProvider {
    public function __construct($apiKey, $options = array()) {
        $this->baseUrl = 'https://api.openai.com/v1';
        // Validate API key format (Basic check only)
        if (empty($apiKey)) {
            throw new Exception('OpenAI API key is required');
        }
        
        // Removed strict regex validation to support new/varied key formats from OpenAI
        // Validation will occur via the actual API connection test
        
        parent::__construct($apiKey, $options);
    }

    protected function getHeaders() {
        return array(
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json'
        );
    }

    public function validateCredentials() {
        $response = $this->makeRequest('/models', array(), 'GET');
        if (is_wp_error($response)) {
            return $response;
        }
        return true;
    }
}

/**
 * DALL-E Image Provider
 */
class BlogForgeAI_DalleProvider extends BlogForgeAI_AbstractOpenAIProvider implements BlogForgeAI_ImageProviderInterface {
    
    protected $model = 'gpt-image-1';
    protected $size = '1024x1024';
    protected $quality = 'auto';

    public function generateImage($prompt, $options = array()) {
        // Ensure prompt is a non-empty string
        if (empty($prompt) || !is_string($prompt)) {
            return new WP_Error('invalid_prompt', 'A valid text prompt is required for image generation.');
        }

        // OpenAI retired the DALL-E models on current API keys; normalize any legacy/empty value
        // to the current image model so existing saved settings keep working.
        $model = $this->model;
        if ($model === '' || stripos($model, 'dall-e') === 0) {
            $model = 'gpt-image-1';
        }

        // gpt-image models accept only a minimal parameter set. 'response_format' and 'style' are
        // rejected with HTTP 400, and quality is auto|low|medium|high (not standard/hd).
        $data = array(
            'model'  => $model,
            'prompt' => $prompt,
            'n'      => 1,
            'size'   => isset($options['size']) ? $options['size'] : $this->size,
        );
        $quality = isset($options['quality']) ? $options['quality'] : $this->quality;
        if (in_array($quality, array('auto', 'low', 'medium', 'high'), true)) {
            $data['quality'] = $quality;
        }

        $response = $this->makeRequest('/images/generations', $data);

        if (is_wp_error($response)) {
            return $response;
        }

        // gpt-image-* return base64 (b64_json); older models return a hosted URL. Support both.
        $item = isset($response['data'][0]) ? $response['data'][0] : null;
        if (!$item || (empty($item['url']) && empty($item['b64_json']))) {
            return class_exists('WP_Error') ? new WP_Error('invalid_response', 'Invalid response from OpenAI image API') : false;
        }

        $result = array(
            'revised_prompt' => isset($item['revised_prompt']) ? $item['revised_prompt'] : $prompt,
            'provider' => 'dalle',
            'model'    => $model,
            'size'     => $this->size,
        );
        if (!empty($item['url'])) {
            $result['url'] = $item['url'];
        } else {
            $result['base64'] = $item['b64_json'];
        }
        return $result;
    }
    
    public function getProviderName() {
        return 'DALL-E';
    }
    
    public function getProviderInfo() {
        return array(
            'name' => 'OpenAI (gpt-image)',
            'models' => array('gpt-image-1', 'gpt-image-1-mini', 'gpt-image-2'),
            'sizes' => array('1024x1024', '1536x1024', '1024x1536', 'auto'),
            'max_prompt_length' => 4000
        );
    }
}

/**
 * Stability AI Provider
 */
class BlogForgeAI_StabilityProvider extends BlogForgeAI_AbstractProvider implements BlogForgeAI_ImageProviderInterface {
    
    protected $engine = 'stable-diffusion-xl-1024-v1-0';
    protected $width = 1024;
    protected $height = 1024;
    
    public function __construct($apiKey, $options = array()) {
        $this->baseUrl = 'https://api.stability.ai/v1';
        parent::__construct($apiKey, $options);
    }
    
    public function generateImage($prompt, $options = array()) {
        // Enhance prompt with style information if provided
        if (isset($options['style']) && !empty($options['style'])) {
            $styleEnhancements = array(
                'photorealistic' => 'photorealistic, ultra-realistic, high detail, professional photography',
                'digital-art' => 'digital art, concept art, vibrant colors, detailed artwork',
                'illustration' => 'illustration, hand-drawn, artistic style, detailed drawing',
                'minimalist' => 'minimalist, clean design, simple, elegant composition',
                'corporate' => 'corporate, professional, business style, clean and modern',
                'artistic' => 'artistic, creative, expressive style, fine art',
                'cartoon' => 'cartoon style, animated, colorful, playful illustration',
                'vintage' => 'vintage, retro, classic style, nostalgic aesthetic',
                'modern' => 'modern, contemporary, sleek design, current trends',
                'abstract' => 'abstract art, non-representational, conceptual design'
            );
            
            $style = strtolower($options['style']);
            if (isset($styleEnhancements[$style])) {
                $prompt .= ', ' . $styleEnhancements[$style];
            }
        }
        
        // Parse size option if provided
        $width = $this->width;
        $height = $this->height;
        if (isset($options['size']) && strpos($options['size'], 'x') !== false) {
            list($width, $height) = explode('x', $options['size']);
            $width = intval($width);
            $height = intval($height);
        }
        
        $data = array(
            'text_prompts' => array(
                array(
                    'text' => $prompt,
                    'weight' => 1
                )
            ),
            'cfg_scale' => 7,
            'height' => $height,
            'width' => $width,
            'samples' => 1,
            'steps' => 30
        );
        
        $response = $this->makeRequest("/generation/{$this->engine}/text-to-image", $data);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        if (!isset($response['artifacts'][0]['base64'])) {
            return new WP_Error('invalid_response', 'Invalid response from Stability AI API');
        }
        
        // Convert base64 to temporary file
        $base64_data = $response['artifacts'][0]['base64'];
        $image_data = base64_decode($base64_data);
        
        $temp_file = function_exists('wp_tempnam') ? wp_tempnam('stability_image') : tempnam(sys_get_temp_dir(), 'stability_image');
        file_put_contents($temp_file, $image_data); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing binary image data to system temp dir, WP_Filesystem does not support binary writes
        
        return array(
            'temp_file' => $temp_file,
            'base64' => $base64_data,
            'provider' => 'stability',
            'engine' => $this->engine,
            'size' => $this->width . 'x' . $this->height
        );
    }
    
    public function validateCredentials() {
        $response = $this->makeRequest('/user/account', array(), 'GET');
        return !is_wp_error($response);
    }
    
    public function getProviderName() {
        return 'Stability AI';
    }
    
    public function getProviderInfo() {
        return array(
            'name' => 'Stability AI',
            'engines' => array('stable-diffusion-xl-1024-v1-0', 'stable-diffusion-v1-6'),
            'sizes' => array('512x512', '768x768', '1024x1024'),
            'max_prompt_length' => 2000
        );
    }
    
    protected function getHeaders() {
        return array(
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json',
            'Accept' => 'application/json'
        );
    }
}

/**
 * Midjourney Provider (via API)
 */
class BlogForgeAI_MidjourneyProvider extends BlogForgeAI_AbstractProvider implements BlogForgeAI_ImageProviderInterface {
    
    protected $model = 'midjourney';
    protected $aspect_ratio = '1:1';
    protected $quality = 1;
    
    public function __construct($apiKey, $options = array()) {
        $this->baseUrl = 'https://api.midjourney.com/v1';
        parent::__construct($apiKey, $options);
    }
    
    public function generateImage($prompt, $options = array()) {
        $data = array(
            'prompt' => $prompt,
            'aspect_ratio' => $this->aspect_ratio,
            'quality' => $this->quality,
            'model' => $this->model
        );
        
        $response = $this->makeRequest('/imagine', $data);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        if (!isset($response['image_url'])) {
            return new WP_Error('invalid_response', 'Invalid response from Midjourney API');
        }
        
        return array(
            'url' => $response['image_url'],
            'job_id' => $response['job_id'] ?? null,
            'provider' => 'midjourney',
            'model' => $this->model,
            'aspect_ratio' => $this->aspect_ratio
        );
    }
    
    public function validateCredentials() {
        $response = $this->makeRequest('/account', array(), 'GET');
        return !is_wp_error($response);
    }
    
    public function getProviderName() {
        return 'Midjourney';
    }
    
    public function getProviderInfo() {
        return array(
            'name' => 'Midjourney',
            'models' => array('midjourney', 'midjourney-v6'),
            'aspect_ratios' => array('1:1', '16:9', '9:16', '4:3', '3:4'),
            'max_prompt_length' => 1000
        );
    }
    
    protected function getHeaders() {
        return array(
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json'
        );
    }
}

/**
 * Leonardo AI Provider
 */
class BlogForgeAI_LeonardoProvider extends BlogForgeAI_AbstractProvider implements BlogForgeAI_ImageProviderInterface {
    
    protected $model = 'leonardo-creative';
    protected $width = 1024;
    protected $height = 1024;
    
    public function __construct($apiKey, $options = array()) {
        $this->baseUrl = 'https://cloud.leonardo.ai/api/rest/v1';
        parent::__construct($apiKey, $options);
    }
    
    public function generateImage($prompt, $options = array()) {
        $data = array(
            'prompt' => $prompt,
            'modelId' => $this->model,
            'width' => $this->width,
            'height' => $this->height,
            'num_images' => 1,
            'guidance_scale' => 7,
            'num_inference_steps' => 30
        );
        
        $response = $this->makeRequest('/generations', $data);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        if (!isset($response['sdGenerationJob']['generationId'])) {
            return new WP_Error('invalid_response', 'Invalid response from Leonardo AI API');
        }
        
        $generationId = $response['sdGenerationJob']['generationId'];
        
        // Poll for completion
        $imageUrl = $this->pollForCompletion($generationId);
        
        if (is_wp_error($imageUrl)) {
            return $imageUrl;
        }
        
        return array(
            'url' => $imageUrl,
            'generation_id' => $generationId,
            'provider' => 'leonardo',
            'model' => $this->model,
            'size' => $this->width . 'x' . $this->height
        );
    }
    
    private function pollForCompletion($generationId, $maxAttempts = 30) {
        for ($i = 0; $i < $maxAttempts; $i++) {
            $response = $this->makeRequest("/generations/{$generationId}", array(), 'GET');
            
            if (is_wp_error($response)) {
                return $response;
            }
            
            if (isset($response['generations_by_pk']['generated_images'][0]['url'])) {
                return $response['generations_by_pk']['generated_images'][0]['url'];
            }
            
            sleep(2); // Wait 2 seconds before next poll
        }
        
        return new WP_Error('timeout', 'Image generation timed out');
    }
    
    public function validateCredentials() {
        $response = $this->makeRequest('/me', array(), 'GET');
        return !is_wp_error($response);
    }
    
    public function getProviderName() {
        return 'Leonardo AI';
    }
    
    public function getProviderInfo() {
        return array(
            'name' => 'Leonardo AI',
            'models' => array('leonardo-creative', 'leonardo-select', 'leonardo-signature'),
            'sizes' => array('512x512', '768x768', '1024x1024'),
            'max_prompt_length' => 1000
        );
    }
    
    protected function getHeaders() {
        return array(
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Content-Type' => 'application/json'
        );
    }
}

/**
 * Main Image Generator Class
 */
class BlogForgeAI_ImageGenerator {
    
    private $providers = array();
    private $defaultProvider = null;
    
    public function __construct() {
        $this->loadProviders();
    }
    
    /**
     * Load configured image providers
     */
    private function loadProviders() {
        $settingsManager = BlogForgeAI_SettingsManager::getInstance();
        $allImageProviders = $settingsManager->getSection('image_providers');

        if (empty($allImageProviders)) {
            BlogForgeAI_Logger::info('No image providers found in settings');
            return;
        }

        $aiProviders = $settingsManager->getAIProviders();

        foreach ($allImageProviders as $key => $config) {
            $isEnabled = filter_var($config['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
            if (!$isEnabled) {
                continue;
            }

            $apiKey = '';
            if (!empty($config['api_key'])) {
                $apiKey = $settingsManager->decryptApiKey($config['api_key']);
            } elseif ($key === 'dalle' && !empty($aiProviders['openai']['decrypted_api_key'])) {
                // DALL-E can use the main OpenAI key
                $apiKey = $aiProviders['openai']['decrypted_api_key'];
            }

            if (empty($apiKey)) {
                BlogForgeAI_Logger::info("Skipping provider {$key} due to missing API key.");
                continue;
            }

            switch ($key) {
                case 'dalle':
                    $provider = new BlogForgeAI_DalleProvider($apiKey, $config['settings']);
                    break;
                case 'stability':
                    $provider = new BlogForgeAI_StabilityProvider($apiKey, $config['settings']);
                    break;
                case 'midjourney':
                    $provider = new BlogForgeAI_MidjourneyProvider($apiKey, $config['settings']);
                    break;
                case 'leonardo':
                    $provider = new BlogForgeAI_LeonardoProvider($apiKey, $config['settings']);
                    break;
                default:
                    continue 2;
            }

            $this->providers[$key] = array(
                'instance' => $provider,
                'priority' => $config['priority'],
                'enabled' => true
            );
        }

        // Sort by priority
        uasort($this->providers, function($a, $b) {
            return $a['priority'] <=> $b['priority'];
        });

        // Set default provider
        if (!empty($this->providers)) {
            $this->defaultProvider = array_key_first($this->providers);
        }
    }
    
    /**
     * Generate image from prompt
     */
    public function generateImage($prompt, $options = array()) {
        if (empty($this->providers)) {
            return new WP_Error('no_providers', 'No image providers configured');
        }
        
        $provider = $options['provider'] ?? $this->defaultProvider;
        
        if (!isset($this->providers[$provider])) {
            $provider = $this->defaultProvider;
        }
        
        $providerInstance = $this->providers[$provider]['instance'];
        
        try {
            $startTime = microtime(true);
            $result = $providerInstance->generateImage($prompt, $options);
            $endTime = microtime(true);
            
            if (is_wp_error($result)) {
                BlogForgeAI_Helpers::logError('Image generation failed: ' . $result->get_error_message());
                return $result;
            }
            
            $result['response_time'] = $endTime - $startTime;
            $result['provider_used'] = $provider;
            
            BlogForgeAI_Logger::info('Image generated successfully', array(
                'provider' => $provider,
                'prompt' => substr($prompt, 0, 100),
                'response_time' => $result['response_time']
            ));
            
            return $result;
            
        } catch (Exception $e) {
            BlogForgeAI_Helpers::logError('Image generation exception: ' . $e->getMessage());
            return new WP_Error('generation_error', $e->getMessage());
        }
    }
    
    /**
     * Download and optimize image
     */
    public function downloadAndOptimize($imageUrl, $filename = null, $options = array()) {
        BlogForgeAI_Logger::info('Attempting to download image.', ['url' => $imageUrl]);

        if (!$filename) {
            $filename = 'blogforge-image-' . time() . '.png';
        }
        
        // Download image
        if (!function_exists('wp_remote_get')) {
            BlogForgeAI_Logger::error('Image download failed: wp_remote_get function does not exist.');
            return class_exists('WP_Error') ? new WP_Error('no_wp_remote', 'WordPress HTTP functions not available') : false;
        }
        
        $response = wp_remote_get($imageUrl, array(
            'timeout' => 60,
            'sslverify' => true
        ));
        
        if (class_exists('WP_Error') && is_a($response, 'WP_Error')) {
            BlogForgeAI_Logger::error('Image download failed.', ['url' => $imageUrl, 'error' => $response->get_error_message()]);
            return $response;
        }
        
        $image_data = function_exists('wp_remote_retrieve_body') ? wp_remote_retrieve_body($response) : '';
        
        if (empty($image_data)) {
            BlogForgeAI_Logger::error('Image download failed: The downloaded file was empty.', ['url' => $imageUrl]);
            return class_exists('WP_Error') ? new WP_Error('empty_image', 'Downloaded image is empty') : false;
        }
        
        // Create temporary file
        $temp_file = function_exists('wp_tempnam') ? wp_tempnam($filename) : tempnam(sys_get_temp_dir(), $filename);
        $bytes_written = file_put_contents($temp_file, $image_data); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Binary image data to temp dir // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing binary image data to system temp dir, WP_Filesystem does not support binary writes

        if ($bytes_written === false) {
            BlogForgeAI_Logger::error('Failed to write downloaded image to temporary file.', ['path' => $temp_file]);
            return new WP_Error('file_write_error', 'Failed to write image to temp file.');
        }
        BlogForgeAI_Logger::info('Image successfully downloaded and saved to temp file.', ['path' => $temp_file, 'size' => $bytes_written]);
        
        // Optimize image
        $optimized_file = $this->optimizeImage($temp_file, $options);
        
        return $optimized_file ?: $temp_file;
    }
    
    /**
     * Optimize image file
     */
    public function optimizeImage($imagePath, $options = array()) {
        if (!file_exists($imagePath)) {
            return false;
        }
        
        $imageInfo = getimagesize($imagePath);
        if (!$imageInfo) {
            return false;
        }
        
        $mimeType = $imageInfo['mime'];
        $width = $imageInfo[0];
        $height = $imageInfo[1];

        // Get target dimensions from options, with a fallback to the original size
        $targetWidth = $options['target_width'] ?? $width;
        $targetHeight = $options['target_height'] ?? $height;

        // Only resize if the image is larger than the target dimensions
        if ($width <= $targetWidth && $height <= $targetHeight) {
            return $imagePath;
        }
        
        // Calculate new dimensions while maintaining aspect ratio to fit within the target box
        $ratio_orig = $width / $height;
        $ratio_target = $targetWidth / $targetHeight;

        if ($ratio_orig > $ratio_target) {
            // Original is wider than target, so width is the limiting factor
            $newWidth = $targetWidth;
            $newHeight = intval($targetWidth / $ratio_orig);
        } else {
            // Original is taller or same ratio, so height is the limiting factor
            $newHeight = $targetHeight;
            $newWidth = intval($targetHeight * $ratio_orig);
        }

        // Create image resource
        switch ($mimeType) {
            case 'image/jpeg':
                $source = imagecreatefromjpeg($imagePath);
                break;
            case 'image/png':
                $source = imagecreatefrompng($imagePath);
                break;
            case 'image/gif':
                $source = imagecreatefromgif($imagePath);
                break;
            default:
                return $imagePath;
        }
        
        if (!$source) {
            return $imagePath;
        }
        
        // Create new image
        $optimized = imagecreatetruecolor($newWidth, $newHeight);
        
        // Preserve transparency for PNG
        if ($mimeType === 'image/png') {
            imagealphablending($optimized, false);
            imagesavealpha($optimized, true);
            $transparent = imagecolorallocatealpha($optimized, 255, 255, 255, 127);
            imagefilledrectangle($optimized, 0, 0, $newWidth, $newHeight, $transparent);
        }
        
        // Resize image
        imagecopyresampled($optimized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);
        
        // Save optimized image
        $optimizedPath = $imagePath . '_optimized';
        
        switch ($mimeType) {
            case 'image/jpeg':
                imagejpeg($optimized, $optimizedPath, 85);
                break;
            case 'image/png':
                imagepng($optimized, $optimizedPath, 6);
                break;
            case 'image/gif':
                imagegif($optimized, $optimizedPath);
                break;
        }
        
        // Clean up
        imagedestroy($source);
        imagedestroy($optimized);
        
        if (file_exists($optimizedPath)) {
            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once(ABSPATH . '/wp-admin/includes/file.php');
                if (function_exists('WP_Filesystem')) {
                    WP_Filesystem();
                }
            }
            
            if (!empty($wp_filesystem) && is_object($wp_filesystem) && method_exists($wp_filesystem, 'move')) {
                $wp_filesystem->move($optimizedPath, $imagePath, true);
            }
        }
        
        return $imagePath;
    }
    
    /**
     * Upload image to WordPress media library
     */
    public function uploadToWordPress($imagePath, $filename = null, $postId = 0) {
        if (!file_exists($imagePath)) {
            return class_exists('WP_Error') ? new WP_Error('file_not_found', 'Image file not found') : false;
        }
        
        if (!$filename) {
            $filename = 'blogforge-image-' . time() . '.png';
        }
        
        // Ensure filename has extension
        $pathinfo = pathinfo($filename);
        if (empty($pathinfo['extension'])) {
            $imageInfo = getimagesize($imagePath);
            $extension = image_type_to_extension($imageInfo[2], false);
            $filename .= '.' . $extension;
        }
        
        // Prepare file array
        $file_array = array(
            'name' => $filename,
            'tmp_name' => $imagePath,
            'error' => 0,
            'size' => filesize($imagePath)
        );
        
        // Upload file
        $upload_result = wp_handle_sideload($file_array, array('test_form' => false));
        
        if (isset($upload_result['error'])) {
            return new WP_Error('upload_error', $upload_result['error']);
        }
        
        // Create attachment
        $attachment = array(
            'post_mime_type' => $upload_result['type'],
            'post_title' => sanitize_file_name($pathinfo['filename']),
            'post_content' => '',
            'post_status' => 'inherit'
        );
        
        $attachment_id = wp_insert_attachment($attachment, $upload_result['file'], $postId);
        
        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }
        
        // Generate metadata
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        $attachment_data = wp_generate_attachment_metadata($attachment_id, $upload_result['file']);
        wp_update_attachment_metadata($attachment_id, $attachment_data);
        
        return $attachment_id;
    }
    
    /**
     * Set image as featured image for post
     */
    public function setAsFeaturedImage($postId, $attachmentId) {
        return set_post_thumbnail($postId, $attachmentId);
    }
    
    /**
     * Generate and attach featured image for post (Enhanced)
     */
    /**
     * Ensure WordPress media/file/image helper functions are available. These live in
     * wp-admin/includes and are NOT loaded during cron, AJAX, or front-end requests, where
     * image generation runs (feed/auto). Without this, wp_tempnam()/download_url()/
     * media_handle_sideload()/wp_generate_attachment_metadata() are undefined and fatal.
     */
    private function loadMediaDependencies() {
        if (!defined('ABSPATH')) {
            return;
        }
        if (!function_exists('wp_tempnam') || !function_exists('download_url')) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        if (!function_exists('media_handle_sideload') || !function_exists('media_sideload_image')) {
            require_once ABSPATH . 'wp-admin/includes/media.php';
        }
        if (!function_exists('wp_generate_attachment_metadata') || !function_exists('wp_crop_image')) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
        }
    }

    public function generateAndAttachFeaturedImage($postId, $prompt, $options = array()) {
        $this->loadMediaDependencies();

        // Featured/thumbnail images look best as a wide landscape header; inline images keep
        // their configured (square) size. Only default when the caller didn't specify a size.
        if (empty($options['size'])) {
            $options['size'] = '1536x1024';
        }

        if (empty($this->providers)) {
            BlogForgeAI_Logger::error('Image generation skipped: No image providers are configured or available.', ['post_id' => $postId]);
            return new WP_Error('no_image_providers', 'No image providers configured.');
        }

        BlogForgeAI_Logger::info('Starting featured image generation process', [
            'post_id' => $postId,
            'prompt' => substr($prompt, 0, 100) . '...',
            'options' => $options
        ]);

        try {
            // Generate image
            $imageResult = $this->generateImage($prompt, $options);
            
            if (is_wp_error($imageResult)) {
                BlogForgeAI_Logger::error('Featured image generation failed', array(
                    'reason' => 'The initial API call to the provider failed.',
                    'step' => 'generateImage',
                    'post_id' => $postId,
                    'error' => $imageResult->get_error_message()
                ));
                return $imageResult;
            }
            
            $imagePath = null;
            BlogForgeAI_Logger::info('Image generated by provider, processing result', ['post_id' => $postId, 'provider' => $imageResult['provider_used'] ?? 'unknown']);

            // Handle different response formats
            if (isset($imageResult['url'])) {
                BlogForgeAI_Logger::info('Downloading image from URL', ['post_id' => $postId, 'url' => $imageResult['url']]);
                // URL-based response (DALL-E, Midjourney, Leonardo)
                $imagePath = $this->downloadAndOptimize($imageResult['url'], null, $options);
            } elseif (isset($imageResult['temp_file'])) {
                BlogForgeAI_Logger::info('Processing temporary image file', ['post_id' => $postId, 'path' => $imageResult['temp_file']]);
                // File-based response (Stability AI)
                $imagePath = $this->optimizeImage($imageResult['temp_file'], $options);
            } elseif (isset($imageResult['base64'])) {
                BlogForgeAI_Logger::info('Processing base64 image data', ['post_id' => $postId]);
                // Base64 response
                $imagePath = $this->processBase64Image($imageResult['base64']);
            }
            
            if (!$imagePath || is_wp_error($imagePath)) {
                BlogForgeAI_Logger::error('Image processing failed', array(
                    'reason' => 'Could not download or process the image after it was generated.',
                    'step' => 'processImageResult',
                    'post_id' => $postId,
                    'image_result' => $imageResult,
                    'error' => is_wp_error($imagePath) ? $imagePath->get_error_message() : 'Unknown processing error'
                ));
                return new WP_Error('image_processing_failed', 'Failed to process generated image');
            }
            
            // Generate appropriate filename
            $filename = $this->generateImageFilename($postId, 'featured', $options);
            
            // Upload to WordPress media library
            $attachmentId = $this->uploadImageToMediaLibrary($imagePath, $filename, $postId, $prompt);
            
            BlogForgeAI_Logger::info('Attempting to upload image to Media Library', ['post_id' => $postId, 'filename' => $filename]);
            if (is_wp_error($attachmentId)) {
                // Clean up temp file
                if (file_exists($imagePath)) {
                    BlogForgeAI_Logger::info('Cleaning up temporary image file after failed upload.', ['path' => $imagePath]);
                    wp_delete_file($imagePath);
                }
                return $attachmentId;
            }
            
            // Set as featured image
            $success = $this->setAsFeaturedImage($postId, $attachmentId);
            BlogForgeAI_Logger::info('Setting as featured image', ['post_id' => $postId, 'attachment_id' => $attachmentId, 'success' => $success]);
            
            // Clean up temp file
            if (file_exists($imagePath)) {
                BlogForgeAI_Logger::info('Cleaning up temporary image file after successful upload.', ['path' => $imagePath]);
                wp_delete_file($imagePath);
            }
            
            if (!$success) {
                return new WP_Error('featured_image_failed', 'Failed to set featured image');
            }
            
            // Add enhanced metadata
            $this->addImageMetadata($attachmentId, array(
                'type' => 'featured',
                'provider' => $imageResult['provider_used'] ?? 'unknown',
                'prompt' => $prompt,
                'post_id' => $postId,
                'generation_time' => $imageResult['response_time'] ?? 0,
                'image_style' => $options['style'] ?? 'default'
            ));
            
            BlogForgeAI_Logger::info('Featured image generated and attached successfully', array(
                'post_id' => $postId,
                'attachment_id' => $attachmentId,
                'provider' => $imageResult['provider_used'] ?? 'unknown'
            ));
            
            return $attachmentId;
            
        } catch (Exception $e) {
            BlogForgeAI_Logger::error('Featured image generation exception', array(
                'post_id' => $postId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ));
            
            return new WP_Error('featured_image_exception', $e->getMessage());
        }
    }
    
    /**
     * Generate and embed inline images within content
     */
    public function generateAndEmbedInlineImages($content, $postId, $count, $options = array()) {
        if ($count <= 0 || empty($content)) {
            return $content;
        }

        $this->loadMediaDependencies();

        try {
            // Extract topic and keywords from content for image prompts
            $imagePrompts = $this->generateInlineImagePrompts($content, $count, $options);
            
            $generatedImages = array();
            $successCount = 0;
            
            // Generate each image
            foreach ($imagePrompts as $index => $prompt) {
                $imageResult = $this->generateImage($prompt, $options);
                
                if (is_wp_error($imageResult)) {
                    BlogForgeAI_Logger::warning('Inline image generation failed', array(
                        'post_id' => $postId,
                        'index' => $index,
                        'error' => $imageResult->get_error_message()
                    ));
                    continue;
                }
                
                // Process image
                $imagePath = $this->processImageResult($imageResult, $options);
                if (is_wp_error($imagePath)) {
                    continue;
                }
                
                // Upload to media library
                $filename = $this->generateImageFilename($postId, 'inline-' . ($index + 1), $options);
                $attachmentId = $this->uploadImageToMediaLibrary($imagePath, $filename, $postId, $prompt);
                
                if (!is_wp_error($attachmentId)) {
                    $generatedImages[] = array(
                        'attachment_id' => $attachmentId,
                        'prompt' => $prompt,
                        'index' => $index
                    );
                    $successCount++;
                    
                    // Add metadata
                    $this->addImageMetadata($attachmentId, array(
                        'type' => 'inline',
                        'provider' => $imageResult['provider_used'] ?? 'unknown',
                        'prompt' => $prompt,
                        'post_id' => $postId,
                        'position' => $index + 1
                    ));
                }
                
                // Clean up temp file
                if (file_exists($imagePath)) {
                    wp_delete_file($imagePath);
                }
            }
            
            // Embed images in content
            if (!empty($generatedImages)) {
                $content = $this->embedImagesInContent($content, $generatedImages, $options);
            }
            
            BlogForgeAI_Logger::info('Inline images processed', array(
                'post_id' => $postId,
                'requested' => $count,
                'generated' => $successCount
            ));
            
            return $content;
            
        } catch (Exception $e) {
            BlogForgeAI_Logger::error('Inline image generation exception', array(
                'post_id' => $postId,
                'error' => $e->getMessage()
            ));
            
            return $content; // Return original content on error
        }
    }
    
    /**
     * Enhanced upload to WordPress media library
     */
    public function uploadImageToMediaLibrary($imagePath, $filename, $postId, $prompt = '') {
        BlogForgeAI_Logger::info('Starting image upload to Media Library.', ['path' => $imagePath, 'filename' => $filename, 'post_id' => $postId]);

        if (!file_exists($imagePath)) {
            return new WP_Error('file_not_found', 'Image file not found: ' . $imagePath);
        }
        
        // Validate image
        $imageInfo = getimagesize($imagePath);
        if (!$imageInfo) {
            return new WP_Error('invalid_image', 'Invalid image file');
        }
        
        // Ensure proper filename
        if (!$filename) {
            $filename = 'blogforge-image-' . time() . '.png';
        }
        
        $pathinfo = pathinfo($filename);
        if (empty($pathinfo['extension'])) {
            $extension = image_type_to_extension($imageInfo[2], false);
            $filename .= '.' . $extension;
        }
        
        // Prepare file array for WordPress
        $file_array = array(
            'name' => $filename,
            'tmp_name' => $imagePath,
            'error' => 0,
            'size' => filesize($imagePath)
        );
        
        // Handle the upload
        BlogForgeAI_Logger::info('Calling wp_handle_sideload.', ['file_array' => $file_array]);
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        $upload_result = wp_handle_sideload($file_array, array('test_form' => false));
        
        if (isset($upload_result['error'])) {
            BlogForgeAI_Logger::error('wp_handle_sideload failed.', ['error' => $upload_result['error']]);
            return new WP_Error('upload_error', $upload_result['error']);
        }
        BlogForgeAI_Logger::info('Image sideloaded successfully.', ['file' => $upload_result['file'], 'url' => $upload_result['url']]);
        
        // Generate alt text from prompt
        $altText = $this->generateImageAltText($prompt, $filename);
        
        // Create attachment post
        $attachment = array(
            'post_mime_type' => $upload_result['type'],
            'post_title' => sanitize_file_name($pathinfo['filename']),
            'post_content' => '',
            'post_excerpt' => $altText, // Caption
            'post_status' => 'inherit'
        );
        
        $attachment_id = wp_insert_attachment($attachment, $upload_result['file'], $postId);
        
        BlogForgeAI_Logger::info('Attachment post created in database.', ['attachment_id' => is_wp_error($attachment_id) ? 'ERROR' : $attachment_id]);
        if (is_wp_error($attachment_id)) {
            return $attachment_id;
        }
        
        // Generate and update attachment metadata
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        BlogForgeAI_Logger::info('Generating attachment metadata.');
        $attachment_data = wp_generate_attachment_metadata($attachment_id, $upload_result['file']);
        wp_update_attachment_metadata($attachment_id, $attachment_data);
        
        // Set alt text
        update_post_meta($attachment_id, '_wp_attachment_image_alt', $altText);
        
        return $attachment_id;
    }
    
    /**
     * Embed images in content at strategic positions
     */
    public function embedImageInContent($content, $attachmentId, $position, $options = array()) {
        $imageHtml = $this->generateImageHTML($attachmentId, $options);
        
        if (empty($imageHtml)) {
            return $content;
        }
        
        // Split content into paragraphs
        $paragraphs = preg_split('/(<\/p>|<\/h[1-6]>|<\/div>)/i', $content, -1, PREG_SPLIT_DELIM_CAPTURE);
        
        // Calculate insertion position
        $totalParagraphs = count($paragraphs);
        $insertPosition = min($position * 2, $totalParagraphs - 1); // Account for delimiters
        
        // Insert image
        array_splice($paragraphs, $insertPosition, 0, array("\n\n" . $imageHtml . "\n\n"));
        
        return implode('', $paragraphs);
    }
    
    /**
     * Generate appropriate alt text for images
     */
    public function generateImageAltText($prompt, $context = '') {
        if (empty($prompt)) {
            return 'AI generated image';
        }
        
        // Clean up prompt to create alt text
        $altText = preg_replace('/^(create|generate|make)\s+/i', '', $prompt);
        $altText = preg_replace('/\s+(image|picture|photo|illustration).*$/i', '', $altText);
        $altText = ucfirst(trim($altText));
        
        // Limit length
        if (strlen($altText) > 100) {
            $altText = substr($altText, 0, 97) . '...';
        }
        
        return $altText ?: 'AI generated image';
    }
    
    /**
     * Get available providers
     */
    public function getAvailableProviders() {
        $available = array();
        
        foreach ($this->providers as $key => $config) {
            $provider = $config['instance'];
            $available[$key] = array(
                'name' => $provider->getProviderName(),
                'info' => $provider->getProviderInfo(),
                'enabled' => $config['enabled'],
                'priority' => $config['priority']
            );
        }
        
        return $available;
    }
    
    /**
     * Validate provider credentials
     */
    public function validateProvider($key) {
        if (!isset($this->providers[$key])) {
            return new WP_Error('provider_not_found', 'Provider not found');
        }
        
        $provider = $this->providers[$key]['instance'];
        
        try {
            return $provider->validateCredentials();
        } catch (Exception $e) {
            return new WP_Error('validation_error', $e->getMessage());
        }
    }
    
    /**
     * Process base64 image data
     */
    private function processBase64Image($base64Data, $options = array()) {
        if (empty($base64Data)) {
            return new WP_Error('empty_base64', 'Empty base64 image data');
        }
        
        // Remove data URL prefix if present
        $base64Data = preg_replace('/^data:image\/[^;]+;base64,/', '', $base64Data);
        
        // Decode base64
        $imageData = base64_decode($base64Data);
        if ($imageData === false) {
            return new WP_Error('invalid_base64', 'Invalid base64 image data');
        }
        
        // Create temporary file
        $tempFile = wp_tempnam('blogforge_base64_image');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Binary image data to temp dir
        if ( file_put_contents( $tempFile, $imageData ) === false ) {
            return new WP_Error('file_write_error', 'Failed to write base64 image to file');
        }
        
        return $this->optimizeImage($tempFile, $options);
    }
    
    /**
     * Process image result from different providers
     */
    private function processImageResult($imageResult, $options = array()) {
        if (isset($imageResult['url'])) {
            return $this->downloadAndOptimize($imageResult['url'], null, $options);
        } elseif (isset($imageResult['temp_file'])) {
            return $this->optimizeImage($imageResult['temp_file'], $options);
        } elseif (isset($imageResult['base64'])) {
            return $this->processBase64Image($imageResult['base64'], $options);
        }
        
        return new WP_Error('unsupported_format', 'Unsupported image result format');
    }
    
    /**
     * Generate appropriate filename for images
     */
    private function generateImageFilename($postId, $type, $options = array()) {
        $timestamp = time();
        $style = isset($options['style']) ? sanitize_file_name($options['style']) : 'default';
        
        return "post-{$postId}-{$type}-{$style}-{$timestamp}.jpg";
    }
    
    /**
     * Add comprehensive metadata to image attachment
     */
    private function addImageMetadata($attachmentId, $metadata) {
        // Standard Codrva AI Blog Generator metadata
        update_post_meta($attachmentId, '_blogforge_ai_generated', '1');
        update_post_meta($attachmentId, '_blogforge_ai_type', $metadata['type'] ?? 'unknown');
        update_post_meta($attachmentId, '_blogforge_ai_provider', $metadata['provider'] ?? 'unknown');
        update_post_meta($attachmentId, '_blogforge_ai_prompt', $metadata['prompt'] ?? '');
        update_post_meta($attachmentId, '_blogforge_ai_post_id', $metadata['post_id'] ?? 0);
        
        // Additional metadata
        if (isset($metadata['generation_time'])) {
            update_post_meta($attachmentId, '_blogforge_ai_generation_time', $metadata['generation_time']);
        }
        
        if (isset($metadata['image_style'])) {
            update_post_meta($attachmentId, '_blogforge_ai_image_style', $metadata['image_style']);
        }
        
        if (isset($metadata['position'])) {
            update_post_meta($attachmentId, '_blogforge_ai_position', $metadata['position']);
        }
        
        // Add generation timestamp
        update_post_meta($attachmentId, '_blogforge_ai_generated_at', current_time('mysql'));
    }
    
    /**
     * Generate prompts for inline images based on content
     */
    private function generateInlineImagePrompts($content, $count, $options = array()) {
        $prompts = array();
        $imageStyle     = $options['style'] ?? 'photorealistic';
        $primaryKeyword = $options['primary_keyword'] ?? '';
        $placement      = $options['placement'] ?? 'headings';

        // Single source of truth for style descriptions (see BlogForgeAI_PromptBuilder).
        $styleDesc = class_exists('BlogForgeAI_PromptBuilder')
            ? BlogForgeAI_PromptBuilder::getImageStyleDescription($imageStyle)
            : 'photorealistic, high-resolution photography style';

        // Collect candidate topics in document order. Heading-based placement keys each image
        // to a section heading; "evenly" keys to paragraph text.
        $topics = array();
        if ($placement === 'evenly') {
            $paragraphs = preg_split('/<\/p>/i', $content, -1, PREG_SPLIT_NO_EMPTY);
            foreach ($paragraphs as $paragraph) {
                $text = trim(wp_strip_all_tags($paragraph));
                if ($text !== '') {
                    $topics[] = wp_trim_words($text, 15, '');
                }
            }
        } else {
            preg_match_all('/<h[2-3][^>]*>(.*?)<\/h[2-3]>/i', $content, $headings);
            if (!empty($headings[1])) {
                foreach ($headings[1] as $heading) {
                    $text = trim(wp_strip_all_tags($heading));
                    if ($text !== '') {
                        $topics[] = $text;
                    }
                }
            }
        }

        if (empty($topics)) {
            $topics[] = ($primaryKeyword !== '') ? $primaryKeyword : 'the article topic';
        }

        for ($i = 0; $i < $count; $i++) {
            $topic       = $topics[$i % count($topics)];
            $keywordPart = !empty($primaryKeyword) ? " related to \"{$primaryKeyword}\"" : '';

            $prompts[] = "Professional blog inline image illustrating \"{$topic}\"{$keywordPart}. "
                    . "Style: {$styleDesc}. "
                    . "Wide landscape format (16:9), no text overlays, no watermarks, "
                    . "suitable for embedding in a professional blog article.";
        }

        return $prompts;
    }

    /**
     * Generate one image per selected H2/H3 heading and insert it right after that heading.
     * Used by the Manual Generator's "let me choose which sections get images" flow.
     *
     * @param string $content        Post content (unmodified since headings were listed).
     * @param int    $postId         Target post.
     * @param array  $headingIndices Zero-based indices into the document-order list of H2/H3.
     * @param array  $options        Image options (style, provider, quality, size).
     * @return array { content: string, inserted: int }
     */
    public function generateImagesForHeadings($content, $postId, $headingIndices, $options = array()) {
        $this->loadMediaDependencies();

        if (empty($headingIndices) || empty($content)) {
            return array('content' => $content, 'inserted' => 0);
        }

        // Offsets right after each heading close tag, in document order.
        preg_match_all('/<\/h[2-3]>/i', $content, $closeMatches, PREG_OFFSET_CAPTURE);
        if (empty($closeMatches[0])) {
            return array('content' => $content, 'inserted' => 0);
        }
        $offsets = array();
        foreach ($closeMatches[0] as $match) {
            $offsets[] = $match[1] + strlen($match[0]);
        }

        // Heading texts (document order) for building per-section prompts.
        preg_match_all('/<h[2-3][^>]*>(.*?)<\/h[2-3]>/i', $content, $headingMatches);
        $texts = isset($headingMatches[1]) ? $headingMatches[1] : array();

        $style = isset($options['style']) ? $options['style'] : 'photorealistic';
        $styleDesc = class_exists('BlogForgeAI_PromptBuilder')
            ? BlogForgeAI_PromptBuilder::getImageStyleDescription($style)
            : 'photorealistic, high-resolution photography style';

        // Build the insertion jobs for the requested indices.
        $jobs = array();
        foreach ($headingIndices as $idx) {
            $idx = intval($idx);
            if (!isset($offsets[$idx])) {
                continue;
            }
            $topic = isset($texts[$idx]) ? trim(wp_strip_all_tags($texts[$idx])) : '';
            $prompt = 'Professional blog inline image illustrating "' . $topic . '". '
                . 'Style: ' . $styleDesc . '. Wide landscape format (16:9), no text overlays, '
                . 'no watermarks, suitable for embedding in a professional blog article.';
            $jobs[$idx] = array('offset' => $offsets[$idx], 'prompt' => $prompt);
        }

        // Insert in DESCENDING offset order so earlier insertions don't shift later offsets.
        uasort($jobs, function ($a, $b) {
            return $b['offset'] - $a['offset'];
        });

        $inserted = 0;
        foreach ($jobs as $job) {
            $imageResult = $this->generateImage($job['prompt'], $options);
            if (is_wp_error($imageResult)) {
                continue;
            }
            $imagePath = $this->processImageResult($imageResult, $options);
            if (is_wp_error($imagePath) || empty($imagePath)) {
                continue;
            }
            $filename = $this->generateImageFilename($postId, 'section-' . ($inserted + 1), $options);
            $attachmentId = $this->uploadImageToMediaLibrary($imagePath, $filename, $postId, $job['prompt']);
            if (file_exists($imagePath)) {
                wp_delete_file($imagePath);
            }
            if (is_wp_error($attachmentId)) {
                continue;
            }
            $html = $this->generateImageHTML($attachmentId, $options);
            if (empty($html)) {
                continue;
            }
            $content = substr_replace($content, "\n\n" . $html . "\n\n", $job['offset'], 0);
            $inserted++;
        }

        return array('content' => $content, 'inserted' => $inserted);
    }

    /**
     * Compute byte offsets (right after a closing tag) where inline images should be inserted,
     * honoring the chosen placement mode. Offsets are relative to the unmodified $content.
     */
    private function computeInlineInsertionOffsets($content, $imageCount, $placement = 'headings') {
        if ($imageCount <= 0) {
            return array();
        }

        // Gather candidate insertion points (position immediately after each matched tag).
        $points = array();
        $pattern = ($placement === 'evenly') ? '/<\/p>/i' : '/<\/h[2-3]>/i';
        preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as $match) {
            $points[] = $match[1] + strlen($match[0]);
        }

        // Heading modes fall back to paragraphs when the content has no H2/H3 headings.
        if (empty($points) && $placement !== 'evenly') {
            preg_match_all('/<\/p>/i', $content, $pmatches, PREG_OFFSET_CAPTURE);
            foreach ($pmatches[0] as $match) {
                $points[] = $match[1] + strlen($match[0]);
            }
        }

        if (empty($points)) {
            return array();
        }

        $count   = count($points);
        $offsets = array();

        if ($placement === 'top_headings') {
            // Cluster images after the first few headings/paragraphs.
            for ($i = 0; $i < $imageCount && $i < $count; $i++) {
                $offsets[] = $points[$i];
            }
        } elseif ($imageCount >= $count) {
            // More images than insertion points: use them all.
            $offsets = $points;
        } else {
            // Spread images across the available points, leaving space at the start/end.
            $step = $count / ($imageCount + 1);
            for ($i = 1; $i <= $imageCount; $i++) {
                $idx = (int) floor($i * $step) - 1;
                if ($idx < 0) {
                    $idx = 0;
                }
                if ($idx >= $count) {
                    $idx = $count - 1;
                }
                $offsets[] = $points[$idx];
            }
        }

        $offsets = array_values(array_unique($offsets));
        sort($offsets);

        return $offsets;
    }
    
    /**
     * Embed multiple images in content at strategic positions
     */
    private function embedImagesInContent($content, $generatedImages, $options = array()) {
        if (empty($generatedImages)) {
            return $content;
        }

        // Determine insertion points based on the chosen placement mode.
        $placement = isset($options['placement']) ? $options['placement'] : 'headings';
        $offsets   = $this->computeInlineInsertionOffsets($content, count($generatedImages), $placement);

        // No usable insertion points (e.g. content has no paragraphs/headings): append at the end.
        if (empty($offsets)) {
            foreach ($generatedImages as $imageData) {
                $imageHtml = $this->generateImageHTML($imageData['attachment_id'], $options);
                if (!empty($imageHtml)) {
                    $content .= "\n\n" . $imageHtml . "\n\n";
                }
            }
            return $content;
        }

        $offsetAdjustment = 0;

        foreach ($generatedImages as $index => $imageData) {
            if (!isset($offsets[$index])) {
                break; // More images than insertion points.
            }

            $imageHtml = $this->generateImageHTML($imageData['attachment_id'], $options);
            if (empty($imageHtml)) {
                continue;
            }

            $insertPosition = $offsets[$index] + $offsetAdjustment;
            $imageBlock = "\n\n" . $imageHtml . "\n\n";
            $content = substr_replace($content, $imageBlock, $insertPosition, 0);
            $offsetAdjustment += strlen($imageBlock);
        }

        return $content;
    }
    
    /**
     * Generate HTML for image embedding
     */
    private function generateImageHTML($attachmentId, $options = array()) {
        $imageUrl = wp_get_attachment_url($attachmentId);
        if (!$imageUrl) {
            return '';
        }
        
        $altText = get_post_meta($attachmentId, '_wp_attachment_image_alt', true);
        $caption = wp_get_attachment_caption($attachmentId);
        
        // Get image dimensions
        $imageData = wp_get_attachment_metadata($attachmentId);
        $width = isset($imageData['width']) ? $imageData['width'] : 800;
        $height = isset($imageData['height']) ? $imageData['height'] : 600;
        
        // Generate responsive image HTML
        $html = '<figure class="wp-block-image size-large">';
        $html .= '<img src="' . esc_url($imageUrl) . '" ';
        $html .= 'alt="' . esc_attr($altText) . '" ';
        $html .= 'width="' . esc_attr($width) . '" ';
        $html .= 'height="' . esc_attr($height) . '" ';
        $html .= 'class="wp-image-' . $attachmentId . '" />';
        
        if (!empty($caption)) {
            $html .= '<figcaption>' . esc_html($caption) . '</figcaption>';
        }
        
        $html .= '</figure>';
        
        return $html;
    }
    
    /**
     * Enhanced error handling for image generation
     */
    public function handleImageGenerationError($error, $context = array()) {
        $errorMessage = is_wp_error($error) ? $error->get_error_message() : $error;
        
        BlogForgeAI_Logger::error('Image generation error handled', array_merge($context, array(
            'error' => $errorMessage
        )));
        
        // Don't throw exceptions, just log and continue
        return false;
    }
    
    /**
     * Cleanup temporary image files
     */
    public function cleanupTempFiles($files) {
        foreach ($files as $file) {
            if (file_exists($file)) {
                wp_delete_file($file);
            }
        }
    }
    
    /**
     * Get image generation statistics
     */
    public function getImageStats($postId = null) {
        $args = array(
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'meta_query' => array(
                array(
                    'key' => '_blogforge_ai_generated',
                    'value' => '1'
                )
            ),
            'posts_per_page' => -1
        );
        
        if ($postId) {
            $args['meta_query'][] = array(
                'key' => '_blogforge_ai_post_id',
                'value' => $postId
            );
        }
        
        $images = get_posts($args);
        
        $stats = array(
            'total_generated' => count($images),
            'featured_images' => 0,
            'inline_images' => 0,
            'providers' => array()
        );
        
        foreach ($images as $image) {
            $type = get_post_meta($image->ID, '_blogforge_ai_type', true);
            $provider = get_post_meta($image->ID, '_blogforge_ai_provider', true);
            
            if ($type === 'featured') {
                $stats['featured_images']++;
            } elseif ($type === 'inline') {
                $stats['inline_images']++;
            }
            
            if (!empty($provider)) {
                $stats['providers'][$provider] = ($stats['providers'][$provider] ?? 0) + 1;
            }
        }
        
        return $stats;
    }
    
    /**
     * Generate featured image for post (simplified version for feed engine)
     */
    public function generateFeaturedImage($postId, $prompt, $options = array()) {
        // This is a simplified wrapper around generateAndAttachFeaturedImage
        // for compatibility with the feed engine
        return $this->generateAndAttachFeaturedImage($postId, $prompt, $options);
    }
}