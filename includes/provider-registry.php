<?php

/**
 * Codrva AI Blog Generator Provider Registry
 * 
 * Centralized provider management with caching and validation
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Provider Registry Class
 */
class CodrvaInkflow_ProviderRegistry
{

    private static $instance = null;
    private $settingsManager = null;
    private $cachedProviders = null;
    private $cacheExpiry = 300; // 5 minutes
    private $cacheKeys = array(
        'ai_providers' => 'codrva_inkflow_providers_cache',
        'image_providers' => 'codrva_inkflow_image_providers_cache'
    );

    /**
     * Singleton instance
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
        $this->settingsManager = CodrvaInkflow_SettingsManager::getInstance();

        // Hook into settings updates to clear cache automatically
        if (function_exists('add_action')) {
            add_action('update_option_codrva_inkflow_settings', array($this, 'onSettingsUpdated'), 10, 2);
        }
    }

    /**
     * Get available AI providers with caching
     */
    public function getAvailableAIProviders()
    {
        $cacheKey = 'codrva_inkflow_providers_cache';
        $cached = function_exists('get_transient') ? get_transient($cacheKey) : false;

        if ($cached !== false && is_array($cached)) {
            return $cached;
        }

        $providers = $this->settingsManager->getEnabledAIProviders();

        // Cache the results
        if (function_exists('set_transient')) {
            set_transient($cacheKey, $providers, $this->cacheExpiry);
        }

        return $providers;
    }

    /**
     * Get available image providers with caching
     */
    public function getAvailableImageProviders()
    {
        $cacheKey = 'codrva_inkflow_image_providers_cache';
        $cached = function_exists('get_transient') ? get_transient($cacheKey) : false;

        if ($cached !== false && is_array($cached)) {
            return $cached;
        }

        $providers = $this->settingsManager->getEnabledImageProviders();

        // Cache the results
        if (function_exists('set_transient')) {
            set_transient($cacheKey, $providers, $this->cacheExpiry);
        }

        return $providers;
    }

    /**
     * Handle settings update to clear cache
     */
    public function onSettingsUpdated($oldValue, $newValue)
    {
        $this->clearCache();
    }

    /** Validate provider configuration */
    public function validateProvider($type, $key, $config)
    {
        if (empty($config['decrypted_api_key'])) {
            if (class_exists('WP_Error')) {
                return new WP_Error('no_api_key', "No API key provided for $key");
            } else {
                return array('error' => true, 'message' => "No API key provided for $key");
            }
        }

        if (!$this->settingsManager->validateApiKeyFormat($key, $config['decrypted_api_key'])) {
            if (class_exists('WP_Error')) {
                return new WP_Error('invalid_api_key', "Invalid API key format for $key");
            } else {
                return array('error' => true, 'message' => "Invalid API key format for $key");
            }
        }

        return true;
    }

    /**
     * Clear provider cache
     */
    public function clearCache()
    {
        if (function_exists('delete_transient')) {
            delete_transient('codrva_inkflow_providers_cache');
            delete_transient('codrva_inkflow_image_providers_cache');
        }
    }

    /**
     * Get provider status summary
     */
    public function getProviderStatusSummary()
    {
        // Direct database check - bypass complex logic
        $rawSettings = function_exists('get_option') ? get_option('codrva_inkflow_settings', array()) : array();
        $hasValidProviders = false;
        $validProviderCount = 0;
        $validProviders = array();

        if (isset($rawSettings['ai_providers']) && !empty($rawSettings['ai_providers'])) {
            foreach ($rawSettings['ai_providers'] as $key => $config) {
                $hasApiKey = !empty($config['api_key']);
                $enabledValue = $config['enabled'] ?? false;
                $isEnabled = filter_var($enabledValue, FILTER_VALIDATE_BOOLEAN);

                if ($hasApiKey && $isEnabled) {
                    $hasValidProviders = true;
                    $validProviderCount++;
                    $validProviders[] = $key;
                }
            }
        }

        return array(
            'has_ai_providers' => $hasValidProviders || (class_exists('CodrvaInkflow_WordPressAI') && CodrvaInkflow_WordPressAI::usable()),
            'ai_providers_count' => $validProviderCount,
            'ai_providers' => $validProviders,
            'has_image_providers' => false, // Simplified for now
            'image_providers_count' => 0,
            'image_providers' => array()
        );
    }
}
