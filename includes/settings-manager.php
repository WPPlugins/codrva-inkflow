<?php
/**
 * Codrva AI Blog Generator Settings Manager
 * 
 * Unified settings management with robust error handling and fallback mechanisms
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Enhanced Settings Manager Class
 */
class CodrvaInkflow_SettingsManager {
    
    private static $instance = null;
    private $settings = null;
    private $settingsKey = 'codrva_inkflow_settings';
    private $encryptionKey = null;
    
    /**
     * Singleton instance
     */
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    /** @var string Key for v2 (authenticated) encryption of API keys. */
    private $wrappingKey = '';

    private function __construct() {
        $this->initializeEncryption();
        $this->migrateSettings(); // Run migration if needed
        $this->loadSettings();
        $this->validateAndFixApiKeys(); // Fix any encryption issues
    }
    
    /**
     * Initialize encryption key
     */
    private function initializeEncryption() {
        // PERMANENT FIX: Use a stored key in the database.
        // This eliminates ALL dependency on file paths, server constants, or context (AJAX vs Admin).
        $storedKey = get_option('codrva_inkflow_encryption_key');
        
        if (!empty($storedKey)) {
            $this->encryptionKey = $storedKey;
            $this->wrappingKey = self::wrappingKey($storedKey);
            return;
        } else {
            // Generate a one-time stable key
            $seed = array();
            if (defined('AUTH_KEY')) $seed[] = AUTH_KEY;
            if (defined('SECURE_AUTH_KEY')) $seed[] = SECURE_AUTH_KEY;
            $seed[] = microtime();
            $seed[] = uniqid('bf_ai_', true);
            
            $newKey = hash('sha256', implode('|', $seed));
            
            // Store it permanently (autoload=no to keep it strictly where needed, though auto is fine)
            update_option('codrva_inkflow_encryption_key', $newKey, false);
            $this->encryptionKey = $newKey;
            $this->wrappingKey = self::wrappingKey($newKey);
        }
    }

    /**
     * Key used for stored API keys: the random key in the database combined with a secret that lives in
     * wp-config.php, so a copy of the database alone cannot decrypt the API keys. Define
     * CODRVA_INKFLOW_ENCRYPTION_KEY in wp-config.php to use your own secret (and keep it if you change salts).
     */
    private static function wrappingKey($storedKey) {
        if (defined('CODRVA_INKFLOW_ENCRYPTION_KEY') && CODRVA_INKFLOW_ENCRYPTION_KEY !== '') {
            $secret = (string) CODRVA_INKFLOW_ENCRYPTION_KEY;
        } else {
            $secret = function_exists('wp_salt') ? wp_salt('secure_auth') : '';
        }
        return hash_hmac('sha256', (string) $storedKey, $secret);
    }
    
    /**
     * Generate secure fallback encryption key
     */
    private function generateFallbackKey() {
        $keyComponents = array();
        
        // Try WordPress constants first
        if (defined('SECURE_AUTH_KEY')) {
            $keyComponents[] = SECURE_AUTH_KEY;
        }
        if (defined('LOGGED_IN_KEY')) {
            $keyComponents[] = LOGGED_IN_KEY;
        }
        if (defined('NONCE_KEY')) {
            $keyComponents[] = NONCE_KEY;
        }
        
        // Use AUTH_SALT if available for site-specific uniqueness
        if (defined('AUTH_SALT')) {
            $keyComponents[] = AUTH_SALT;
        }
        
        // Critical: Use __FILE__ as the only path component. 
        // It is absolute and consistent across all WordPress contexts (Admin, AJAX, CLI).
        // WE DO NOT USE WP_CONTENT_DIR or __DIR__ as they can vary (symlinks, trailing slashes).
        $keyComponents[] = __FILE__;

        return hash('sha256', implode('|', $keyComponents));
    }
    
    /**
     * Load settings with fallback mechanisms
     */
    private function loadSettings() {
        try {
            // Try to load settings from database
            $rawSettings = function_exists('get_option') ? get_option($this->settingsKey, array()) : array();
            
            if (empty($rawSettings)) {
                $this->settings = $this->getDefaultSettings();
                return;
            }
            
            // Validate and normalize settings structure
            $this->settings = $this->validateAndNormalizeSettings($rawSettings);
            
        } catch (Exception $e) {
            $this->settings = $this->getDefaultSettings();
        }
    }
    
    /**
     * Get default settings structure
     */
    private function getDefaultSettings() {
        return array(
            'ai_providers' => array(),
            'image_providers' => array(),
            'general' => array(
                'default_word_count' => 'medium',
                'default_tone' => 'professional',
                'enable_auto_posting' => false,
                'enable_seo_optimization' => true
            ),
            'advanced' => array(
                'enable_logging' => true,
                'log_level' => 'info',
                'cache_duration' => 3600
            )
        );
    }
    
    /**
     * Validate and normalize settings structure
     */
    private function validateAndNormalizeSettings($rawSettings) {
        $defaults = $this->getDefaultSettings();
        
        // Ensure all required sections exist
        $normalized = array_merge($defaults, $rawSettings);
        
        // Validate AI providers section
        if (!isset($normalized['ai_providers']) || !is_array($normalized['ai_providers'])) {
            $normalized['ai_providers'] = array();
        }
        
        // Validate image providers section
        if (!isset($normalized['image_providers']) || !is_array($normalized['image_providers'])) {
            $normalized['image_providers'] = array();
        }
        
        return $normalized;
    }
    
    /**
     * Get all settings
     */
    public function getAllSettings() {
        return $this->settings;
    }
    
    /**
     * Get specific setting section
     */
    public function getSection($section) {
        return isset($this->settings[$section]) ? $this->settings[$section] : array();
    }
    
    /**
     * Get AI providers configuration
     */
    public function getAIProviders() {
        $providers = $this->getSection('ai_providers');
        
        // Decrypt API keys for all providers that have keys (regardless of enabled status)
        foreach ($providers as $key => &$config) {
            if (!empty($config['api_key'])) {
                try {
                    $config['decrypted_api_key'] = $this->decryptApiKey($config['api_key']);
                } catch (Exception $e) {
                    // Try using as plain text (backward compatibility)
                    $config['decrypted_api_key'] = $config['api_key'];
                }
            }
        }
        
        return $providers;
    }
    
    /**
     * Get image providers configuration
     */
    public function getImageProviders() {
        $providers = $this->getSection('image_providers');
        
        // Get AI providers to check for OpenAI key (for DALL-E)
        $aiProviders = $this->getAIProviders();
        $openaiKey = '';
        if (isset($aiProviders['openai']['decrypted_api_key'])) {
            $openaiKey = $aiProviders['openai']['decrypted_api_key'];
        }
        
        // Decrypt API keys for enabled providers
        foreach ($providers as $key => &$config) {
            if (isset($config['enabled']) && $config['enabled']) {
                if (!empty($config['api_key'])) {
                    // Provider has its own API key
                    try {
                        $config['decrypted_api_key'] = $this->decryptApiKey($config['api_key']);
                    } catch (Exception $e) {
                        // Try using as plain text (backward compatibility)
                        $config['decrypted_api_key'] = $config['api_key'];
                    }
                } elseif ($key === 'dalle' && !empty($openaiKey)) {
                    // DALL-E uses OpenAI API key
                    $config['decrypted_api_key'] = $openaiKey;
                }
            }
        }
        
        return $providers;
    }
    
    /**
     * Get enabled AI providers only
     */
    public function getEnabledAIProviders() {
        $providers = $this->getAIProviders();
        $enabled = array();
        
        foreach ($providers as $key => $config) {
            $hasApiKey = !empty($config['decrypted_api_key']) || !empty($config['api_key']);
            $enabledRaw = $config['enabled'] ?? 'not_set';
            
            // Enhanced enabled status validation - handle various data types robustly
            $isEnabled = $this->validateEnabledStatus($config['enabled'] ?? false);
            
            if ($isEnabled && $hasApiKey) {
                $enabled[$key] = $config;
            } else {
                if (!$isEnabled) {
                }
                if (!$hasApiKey) {
                }
            }
        }
        
        // Sort by priority
        uasort($enabled, function($a, $b) {
            $priorityA = isset($a['priority']) ? $a['priority'] : 5;
            $priorityB = isset($b['priority']) ? $b['priority'] : 5;
            return $priorityA <=> $priorityB;
        });
        
        return $enabled;
    }
    
    /**
     * Validate enabled status handling various data types
     */
    private function validateEnabledStatus($enabledValue) {
        // Handle null/undefined
        if ($enabledValue === null || $enabledValue === '') {
            return false;
        }
        
        // Handle boolean
        if (is_bool($enabledValue)) {
            return $enabledValue;
        }
        
        // Handle string representations
        if (is_string($enabledValue)) {
            $lowerValue = strtolower(trim($enabledValue));
            return in_array($lowerValue, ['true', '1', 'yes', 'on', 'enabled']);
        }
        
        // Handle numeric
        if (is_numeric($enabledValue)) {
            return (int)$enabledValue === 1;
        }
        
        // Enhanced: Handle checkbox values that might be submitted as arrays or other formats
        if (is_array($enabledValue)) {
            return !empty($enabledValue);
        }
        
        // Default to false for unknown types
        return false;
    }
    
    /**
     * Get enabled image providers only
     */
    public function getEnabledImageProviders() {
        $providers = $this->getImageProviders();
        $enabled = array();
        
        foreach ($providers as $key => $config) {
            if (isset($config['enabled']) && $config['enabled'] && !empty($config['decrypted_api_key'])) {
                $enabled[$key] = $config;
            }
        }
        
        // Sort by priority
        uasort($enabled, function($a, $b) {
            $priorityA = isset($a['priority']) ? $a['priority'] : 5;
            $priorityB = isset($b['priority']) ? $b['priority'] : 5;
            return $priorityA <=> $priorityB;
        });
        
        return $enabled;
    }
    
    /**
     * Update settings
     */
    public function updateSettings($newSettings) {
        try {
            
            // Merge with existing settings
            $this->settings = array_merge($this->settings, $newSettings);
            
            // Save to database
            $result = function_exists('update_option') ? update_option($this->settingsKey, $this->settings) : false;
            
            // Verify what was actually saved
            $verifySettings = function_exists('get_option') ? get_option($this->settingsKey, array()) : array();
            
            // WordPress update_option returns false if the value hasn't changed
            // So we need to verify by comparing the saved data
            if ($result || $this->compareSettings($this->settings, $verifySettings)) {
                return true;
            } else {
                return false;
            }
            
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * Encrypt API key
     */
    public function encryptApiKey($apiKey) {
        if (empty($apiKey)) {
            return '';
        }

        // Authenticated encryption with a key that needs both the database and wp-config.php
        $v2 = CodrvaInkflow_Helpers::encryptDataV2($apiKey, $this->wrappingKey);
        if ($v2 !== null) {
            return $v2;
        }
        // Servers without AES-GCM: previous format
        if (class_exists('CodrvaInkflow_Helpers') && method_exists('CodrvaInkflow_Helpers', 'encryptData')) {
            return CodrvaInkflow_Helpers::encryptData($apiKey, $this->encryptionKey);
        }
        // Fallback to simple base64 if helper is not available
        return base64_encode($apiKey);
    }
    
    /**
     * Decrypt API key with multiple fallback methods
     */
    public function decryptApiKey($encryptedKey) {
        if (empty($encryptedKey)) {
            return '';
        }
        
        if (is_string($encryptedKey) && strpos($encryptedKey, 'v2:') === 0) {
            $v2 = CodrvaInkflow_Helpers::decryptDataV2($encryptedKey, $this->wrappingKey);
            return is_string($v2) ? $v2 : ''; // wrong secret (salts changed) or tampered: the key must be entered again
        }

        try {
            // Method 1: AES-256-CBC via CodrvaInkflow_Helpers (format used up to 2.0.2)
            if (class_exists('CodrvaInkflow_Helpers') && method_exists('CodrvaInkflow_Helpers', 'decryptData')) {
                try {
                    $decrypted = CodrvaInkflow_Helpers::decryptData($encryptedKey, $this->encryptionKey);
                    if (!empty($decrypted) && is_string($decrypted)) {
                        return $decrypted;
                    }
                } catch (Exception $e) {
                    // Fall through to next method
                }
            }
            
            // Method 2: Legacy format — base64(plaintext|encryptionKey)
            $decoded = base64_decode($encryptedKey, true);
            if ($decoded !== false && strpos($decoded, '|') !== false) {
                $parts = explode('|', $decoded, 2);
                if (count($parts) === 2 && $parts[1] === $this->encryptionKey) {
                    return $parts[0];
                }
            }
            
            // Method 3: Plain text key (stored unencrypted for backward compatibility)
            // Only treat as plain text if it doesn't look like base64-encoded binary data
            if (base64_decode($encryptedKey, true) === false) {
                return $encryptedKey;
            }
            
            // All decryption methods failed — return empty to avoid returning garbage
            return '';
            
        } catch (Exception $e) {
            return '';
        }
    }
    
    /**
     * Validate API key format for specific provider
     */
    public function validateApiKeyFormat($provider, $apiKey) {
        if (empty($apiKey)) {
            return false;
        }
        
        switch ($provider) {
            case 'openai':
                return preg_match('/^sk-(?:proj-)?[\w-]{40,}$/', $apiKey);
            case 'gemini':
                return preg_match('/^[a-zA-Z0-9_-]{39}$/', $apiKey);
            case 'claude':
                return preg_match('/^sk-ant-[a-zA-Z0-9_-]{95,}$/', $apiKey);
            case 'dalle':
                return preg_match('/^sk-(?:proj-)?[\w-]{40,}$/', $apiKey);
            case 'stability':
                return preg_match('/^sk-[a-zA-Z0-9]{64}$/', $apiKey);
            default:
                return strlen($apiKey) >= 10; // Generic minimum length
        }
    }
    
    /**
     * Get provider configuration status with detailed analysis
     */
    public function getProviderStatus() {
        $aiProviders = $this->getEnabledAIProviders();
        $imageProviders = $this->getEnabledImageProviders();
        $allAIProviders = $this->getAIProviders();
        
        // Analyze AI provider configurations
        $configuredCount = 0;
        $enabledCount = 0;
        $incompleteCount = 0;
        
        foreach ($allAIProviders as $key => $config) {
            $hasApiKey = !empty($config['decrypted_api_key']);
            $isEnabled = $this->validateEnabledStatus($config['enabled'] ?? false);
            
            if ($hasApiKey) {
                $configuredCount++;
            }
            if ($isEnabled) {
                $enabledCount++;
            }
            if ($isEnabled && !$hasApiKey) {
                $incompleteCount++;
            }
        }
        
        return array(
            'ai_providers_count' => count($aiProviders),
            'image_providers_count' => count($imageProviders),
            'ai_providers' => array_keys($aiProviders),
            'image_providers' => array_keys($imageProviders),
            'has_ai_providers' => !empty($aiProviders) || (class_exists('CodrvaInkflow_WordPressAI') && CodrvaInkflow_WordPressAI::usable()),
            'has_image_providers' => !empty($imageProviders),
            'total_ai_configured' => $configuredCount,
            'total_ai_enabled' => $enabledCount,
            'incomplete_ai_providers' => $incompleteCount,
            'provider_details' => $this->getProviderStatusDetails()
        );
    }
    
    /**
     * Get detailed provider status for diagnostics
     */
    public function getProviderStatusDetails() {
        $allProviders = $this->getAIProviders();
        $details = array();
        
        foreach ($allProviders as $key => $config) {
            $hasApiKey = !empty($config['decrypted_api_key']);
            $isEnabled = $this->validateEnabledStatus($config['enabled'] ?? false);
            
            $status = 'inactive';
            $reason = '';
            
            if ($isEnabled && $hasApiKey) {
                $status = 'active';
            } elseif (!$isEnabled && $hasApiKey) {
                $status = 'configured';
                $reason = 'Not enabled - check the Enable checkbox in settings';
            } elseif ($isEnabled && !$hasApiKey) {
                $status = 'incomplete';
                $reason = 'No API key configured';
            } else {
                $status = 'inactive';
                $reason = 'No API key and not enabled';
            }
            
            $details[$key] = array(
                'name' => ucfirst($key),
                'status' => $status,
                'reason' => $reason,
                'has_api_key' => $hasApiKey,
                'is_enabled' => $isEnabled,
                'enabled_raw' => $config['enabled'] ?? null,
                'priority' => $config['priority'] ?? 5
            );
        }
        
        return $details;
    }
    
    /**
     * Reset settings to defaults
     */
    public function resetToDefaults() {
        $this->settings = $this->getDefaultSettings();
        return function_exists('update_option') ? update_option($this->settingsKey, $this->settings) : false;
    }
    
    /**
     * Export settings for backup
     */
    public function exportSettings() {
        $export = $this->settings;
        
        // Remove sensitive data from export
        if (isset($export['ai_providers'])) {
            foreach ($export['ai_providers'] as &$provider) {
                if (isset($provider['api_key'])) {
                    $provider['api_key'] = '[REDACTED]';
                }
            }
        }
        
        if (isset($export['image_providers'])) {
            foreach ($export['image_providers'] as &$provider) {
                if (isset($provider['api_key'])) {
                    $provider['api_key'] = '[REDACTED]';
                }
            }
        }
        
        return $export;
    }
    
    /**
     * Get diagnostic information
     */
    public function getDiagnostics() {
        $status = $this->getProviderStatus();
        
        return array(
            'settings_loaded' => !empty($this->settings),
            'database_accessible' => function_exists('get_option') ? (get_option($this->settingsKey) !== false) : false,
            'encryption_available' => !empty($this->encryptionKey),
            'provider_status' => $status,
            'total_settings_size' => strlen(serialize($this->settings)),
            'last_updated' => function_exists('get_option') ? get_option($this->settingsKey . '_last_updated', 'Never') : 'Never'
        );
    }
    
    /**
     * Migrate existing settings to new format
     */
    public function migrateSettings() {
        if (!function_exists('get_option') || !function_exists('update_option')) {
            return false;
        }
        
        $rawSettings = get_option($this->settingsKey, array());
        $migrated = false;
        
        // Check if migration is needed - only if settings exist but no version
        if (!empty($rawSettings) && !isset($rawSettings['version'])) {
            
            // Add version to existing settings without changing them
            $rawSettings['version'] = '2.0';
            $rawSettings['migrated_at'] = function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s');
            
            // Save updated settings
            update_option($this->settingsKey, $rawSettings);
            update_option($this->settingsKey . '_last_updated', function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'));
            
            $migrated = true;
        }
        
        return $migrated;
    }
    
    /**
     * Validate and fix API key encryption with enhanced error handling
     */
    public function validateAndFixApiKeys() {
        $settings = $this->getAllSettings();
        $fixed = false;
        $errors = array();
        
        // Check AI providers
        if (isset($settings['ai_providers'])) {
            foreach ($settings['ai_providers'] as $key => &$config) {
                if (!empty($config['api_key'])) {
                    try {
                        // Try to decrypt the API key
                        $decrypted = $this->decryptApiKey($config['api_key']);
                        
                        // Validate the decrypted key format
                        if (!empty($decrypted)) {
                            $isValidFormat = $this->validateApiKeyFormat($key, $decrypted);
                            if (!$isValidFormat) {
                                $errors[] = "Invalid API key format for provider: $key";
                            }
                            
                            // Re-encrypt only if the stored value is plain text (not already encrypted)
                            // Detect plain text: decrypted value equals the stored value (no encryption was applied)
                            if ($decrypted === $config['api_key'] || strpos((string) $config['api_key'], 'v2:') !== 0) {
                                $config['api_key'] = $this->encryptApiKey($decrypted);
                                $fixed = true;
                            }
                        } else {
                            $errors[] = "Failed to decrypt API key for provider: $key";
                        }
                    } catch (Exception $e) {
                        $errors[] = "API key validation error for $key: " . $e->getMessage();
                    }
                }
            }
        }
        
        // Check image providers
        if (isset($settings['image_providers'])) {
            foreach ($settings['image_providers'] as $key => &$config) {
                if (!empty($config['api_key'])) {
                    try {
                        $decrypted = $this->decryptApiKey($config['api_key']);
                        
                        if (!empty($decrypted)) {
                            // For image providers, validate based on the provider type
                            $isValidFormat = $this->validateApiKeyFormat($key, $decrypted);
                            if (!$isValidFormat) {
                                $errors[] = "Invalid API key format for image provider: $key";
                            }
                            
                            // Re-encrypt only if stored as plain text
                            if ($decrypted === $config['api_key'] || strpos((string) $config['api_key'], 'v2:') !== 0) {
                                $config['api_key'] = $this->encryptApiKey($decrypted);
                                $fixed = true;
                            }
                        } else {
                            $errors[] = "Failed to decrypt API key for image provider: $key";
                        }
                    } catch (Exception $e) {
                        $errors[] = "API key validation error for image provider $key: " . $e->getMessage();
                    }
                }
            }
        }
        
        if ($fixed) {
            $result = $this->updateSettings($settings);
            if ($result) {
            } else {
                $errors[] = 'Failed to save updated API key encryption';
            }
        }
        
        return array(
            'fixed' => $fixed,
            'errors' => $errors,
            'error_count' => count($errors)
        );
    }
    
    /**
     * Compare two settings arrays to see if they're equivalent
     */
    private function compareSettings($settings1, $settings2) {
        // Recursive comparison function
        $compareArrays = function($arr1, $arr2) use (&$compareArrays) {
            if (!is_array($arr1) || !is_array($arr2)) {
                return $arr1 === $arr2;
            }
            
            if (count($arr1) !== count($arr2)) {
                return false;
            }
            
            foreach ($arr1 as $key => $value) {
                if (!array_key_exists($key, $arr2)) {
                    return false;
                }
                
                if (!$compareArrays($value, $arr2[$key])) {
                    return false;
                }
            }
            
            return true;
        };
        
        $isEqual = $compareArrays($settings1, $settings2);
        
        if (!$isEqual) {
        }
        
        return $isEqual;
    }
    
    /**
     * Create a backward-compatible settings object for the old settings page
     */
    public function getCompatibilityObject() {
        $compat = new stdClass();
        
        // AI Providers
        $compat->aiProviders = array();
        $aiProviders = $this->getAIProviders();
        
        foreach ($aiProviders as $key => $config) {
            $decryptedKey = $config['decrypted_api_key'] ?? '';
            $enabled = $config['enabled'] ?? false;
            
            $compat->aiProviders[$key] = array(
                'name' => ucfirst($key),
                'api_key' => $decryptedKey, // Use decrypted key for display
                'enabled' => $enabled,
                'priority' => $config['priority'] ?? 5,
                'settings' => $config['settings'] ?? array()
            );
        }
        
        // Image Providers
        $compat->imageProviders = array();
        $imageProviders = $this->getImageProviders();
        
        // Check if OpenAI is enabled for DALL-E auto-suggestion
        $openaiEnabled = isset($compat->aiProviders['openai']['enabled']) && $compat->aiProviders['openai']['enabled'];
        $openaiHasKey = !empty($compat->aiProviders['openai']['api_key']);
        
        foreach ($imageProviders as $key => $config) {
            $enabled = $config['enabled'] ?? false;
            $apiKey = $config['decrypted_api_key'] ?? '';
            
            // For DALL-E, show OpenAI key if available and suggest enabling
            if ($key === 'dalle' && $openaiEnabled && $openaiHasKey && empty($apiKey)) {
                $apiKey = $compat->aiProviders['openai']['api_key'];
            }
            
            $compat->imageProviders[$key] = array(
                'name' => ucfirst($key),
                'api_key' => $apiKey,
                'enabled' => $enabled,
                'priority' => $config['priority'] ?? 5,
                'settings' => $config['settings'] ?? array(),
                'auto_available' => ($key === 'dalle' && $openaiEnabled && $openaiHasKey) // Flag for auto-availability
            );
        }
        
        // Other settings sections
        $compat->seoSettings = $this->getSection('seo') ?: array();
        $compat->securitySettings = $this->getSection('security') ?: array();
        $compat->performanceSettings = $this->getSection('performance') ?: array();
        $compat->loggingSettings = $this->getSection('logging') ?: array();
        
        return $compat;
    }
}