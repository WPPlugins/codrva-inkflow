<?php
/**
 * Codrva AI Blog Generator Helper Functions
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Sanitize and validate input data
 */
class CodrvaInkflow_Helpers {
    
    /**
     * Sanitize text input
     */
    public static function sanitizeText($input) {
        if (function_exists('sanitize_text_field')) {
            return sanitize_text_field(trim($input));
        } else {
            // Fallback sanitization
            $input = trim($input);
            $input = stripslashes($input);
            $input = htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
            return $input;
        }
    }
    
    /**
     * Sanitize textarea input
     */
    public static function sanitizeTextarea($input) {
        if (function_exists('sanitize_textarea_field')) {
            return sanitize_textarea_field(trim($input));
        } else {
            // Fallback sanitization
            $input = trim($input);
            $input = stripslashes($input);
            $input = htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
            return $input;
        }
    }
    
    /**
     * Sanitize email input
     */
    public static function sanitizeEmail($input) {
        if (function_exists('sanitize_email')) {
            return sanitize_email(trim($input));
        } else {
            // Fallback sanitization
            $input = trim($input);
            return filter_var($input, FILTER_SANITIZE_EMAIL);
        }
    }
    
    /**
     * Sanitize URL input
     */
    public static function sanitizeUrl($input) {
        if (function_exists('esc_url_raw')) {
            return esc_url_raw(trim($input));
        } else {
            // Fallback sanitization
            $input = trim($input);
            return filter_var($input, FILTER_SANITIZE_URL);
        }
    }
    
    /**
     * Sanitize integer input
     */
    public static function sanitizeInt($input, $min = null, $max = null) {
        $value = intval($input);
        
        if ($min !== null && $value < $min) {
            $value = $min;
        }
        
        if ($max !== null && $value > $max) {
            $value = $max;
        }
        
        return $value;
    }
    
    /**
     * Sanitize array input
     */
    public static function sanitizeArray($input, $callback = 'sanitize_text_field') {
        if (!is_array($input)) {
            return array();
        }
        
        return array_map($callback, $input);
    }
    
    /**
     * Validate nonce
     */
    public static function validateNonce($nonce, $action = 'codrva_inkflow_nonce') {
        return function_exists('wp_verify_nonce') ? wp_verify_nonce($nonce, $action) : false;
    }
    
    /**
     * Check user capabilities
     */
    public static function checkCapabilities($capability = 'manage_options') {
        return function_exists('current_user_can') ? current_user_can($capability) : false;
    }
    
    /**
     * Generate secure random string
     */
    public static function generateRandomString($length = 32) {
        if (function_exists('wp_generate_password')) {
            return wp_generate_password($length, false);
        } else {
            // Fallback to PHP random string generation
            $characters = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
            $randomString = '';
            for ($i = 0; $i < $length; $i++) {
                $randomString .= $characters[wp_rand(0, strlen($characters) - 1)];
            }
            return $randomString;
        }
    }
    
    /**
     * Encrypt sensitive data
     */
    /**
     * Authenticated encryption (AES-256-GCM). Output: "v2:" + base64(iv[12] + tag[16] + ciphertext).
     * Returns null when OpenSSL GCM is not available, so callers can fall back.
     */
    public static function encryptDataV2($data, $key) {
        if (!function_exists('openssl_encrypt') || !in_array('aes-256-gcm', array_map('strtolower', openssl_get_cipher_methods()), true)) {
            return null;
        }
        $iv = random_bytes(12);
        $tag = '';
        $cipher = openssl_encrypt((string) $data, 'aes-256-gcm', hash('sha256', $key, true), OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($cipher === false) {
            return null;
        }
        return 'v2:' . base64_encode($iv . $tag . $cipher);
    }

    /** Decrypts encryptDataV2 output; false if the value was tampered with or the key is wrong. */
    public static function decryptDataV2($value, $key) {
        if (!is_string($value) || strpos($value, 'v2:') !== 0 || !function_exists('openssl_decrypt')) {
            return false;
        }
        $raw = base64_decode(substr($value, 3), true);
        if ($raw === false || strlen($raw) < 29) {
            return false;
        }
        return openssl_decrypt(substr($raw, 28), 'aes-256-gcm', hash('sha256', $key, true), OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16));
    }

    public static function encryptData($data, $key = null) {
        if ($key === null) {
            $key = function_exists('wp_salt') ? wp_salt('auth') : self::generateSecureKey();
        }
        
        if (!function_exists('openssl_encrypt')) {
            // Fallback to base64 encoding if OpenSSL not available
            return base64_encode($data);
        }
        
        $method = 'AES-256-CBC';
        
        // Ensure key is 32 bytes for AES-256-CBC
        // Hash it to get exactly 32 bytes of raw binary data
        $secureKey = hash('sha256', $key, true);
        
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length($method));
        $encrypted = openssl_encrypt($data, $method, $secureKey, 0, $iv);
        
        return base64_encode($iv . $encrypted);
    }
    
    /**
     * Decrypt sensitive data
     */
    public static function decryptData($encryptedData, $key = null) {
        if ($key === null) {
            $key = function_exists('wp_salt') ? wp_salt('auth') : self::generateSecureKey();
        }
        
        if (!function_exists('openssl_decrypt')) {
            // Fallback to base64 decoding if OpenSSL not available
            return base64_decode($encryptedData);
        }
        
        $data = base64_decode($encryptedData);
        $method = 'AES-256-CBC';
        $ivLength = openssl_cipher_iv_length($method);
        
        // Ensure we have enough data for IV
        if (strlen($data) <= $ivLength) {
            return false;
        }
        
        $iv = substr($data, 0, $ivLength);
        $encrypted = substr($data, $ivLength);
        
        // Try with secure hashed key (new method)
        $secureKey = hash('sha256', $key, true);
        $decrypted = openssl_decrypt($encrypted, $method, $secureKey, 0, $iv);
        
        if ($decrypted !== false) {
            return $decrypted;
        }
        
        // Fallback: Try with original key (backward compatibility for keys that might have worked)
        return openssl_decrypt($encrypted, $method, $key, 0, $iv);
    }
    
    /**
     * Generate secure key for encryption fallback
     */
    private static function generateSecureKey() {
        // Use WordPress constants if available, otherwise generate from server info
        $keyComponents = array();
        
        if (defined('AUTH_KEY')) {
            $keyComponents[] = AUTH_KEY;
        }
        if (defined('SECURE_AUTH_KEY')) {
            $keyComponents[] = SECURE_AUTH_KEY;
        }
        // Use WordPress function instead of constant
        $upload_dir = wp_upload_dir();
        if (!empty($upload_dir['basedir'])) {
            $keyComponents[] = $upload_dir['basedir'];
        }
        
        // Add server-specific components
        $keyComponents[] = sanitize_text_field( wp_unslash( $_SERVER['SERVER_NAME'] ?? '' ) );
        $keyComponents[] = sanitize_text_field( wp_unslash( $_SERVER['HTTP_HOST'] ?? '' ) );
        
        // Fallback to a hash of the current file path
        if (empty($keyComponents)) {
            $keyComponents[] = hash('sha256', __FILE__);
        }
        
        return hash('sha256', implode('|', $keyComponents));
    }
    
    /**
     * Format file size
     */
    public static function formatFileSize($bytes, $precision = 2) {
        $units = array('B', 'KB', 'MB', 'GB', 'TB');
        
        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }
        
        return round($bytes, $precision) . ' ' . $units[$i];
    }
    
    /**
     * Get plugin option with default
     */
    public static function getOption($key, $default = null) {
        if (!function_exists('get_option')) {
            return $default;
        }
        $options = get_option('codrva_inkflow_settings', array());
        return isset($options[$key]) ? $options[$key] : $default;
    }
    
    /**
     * Update plugin option
     */
    public static function updateOption($key, $value) {
        if (!function_exists('get_option') || !function_exists('update_option')) {
            return false;
        }
        $options = get_option('codrva_inkflow_settings', array());
        $options[$key] = $value;
        return update_option('codrva_inkflow_settings', $options);
    }
    
    /**
     * Delete plugin option
     */
    public static function deleteOption($key) {
        if (!function_exists('get_option') || !function_exists('update_option')) {
            return false;
        }
        $options = get_option('codrva_inkflow_settings', array());
        unset($options[$key]);
        return update_option('codrva_inkflow_settings', $options);
    }
    
    /**
     * Check if string is JSON
     */
    public static function isJson($string) {
        json_decode($string);
        return json_last_error() === JSON_ERROR_NONE;
    }
    
    /**
     * Truncate text to specified length
     */
    public static function truncateText($text, $length = 100, $suffix = '...') {
        if (strlen($text) <= $length) {
            return $text;
        }
        
        return substr($text, 0, $length) . $suffix;
    }
    
    /**
     * Convert string to slug
     */
    public static function stringToSlug($string) {
        if (function_exists('sanitize_title')) {
            return sanitize_title($string);
        } else {
            // Fallback slug generation
            $string = strtolower($string);
            $string = preg_replace('/[^a-z0-9\-_]/', '-', $string);
            $string = preg_replace('/-+/', '-', $string);
            return trim($string, '-');
        }
    }
    
    /**
     * Get current timestamp
     */
    public static function getCurrentTimestamp() {
        if (function_exists('current_time')) {
            return current_time('mysql');
        } else {
            return gmdate('Y-m-d H:i:s');
        }
    }
    
    /**
     * Format timestamp for display
     */
    public static function formatTimestamp($timestamp, $format = null) {
        if ($format === null) {
            if (function_exists('get_option')) {
                $format = get_option('date_format', 'Y-m-d') . ' ' . get_option('time_format', 'H:i:s');
            } else {
                $format = 'Y-m-d H:i:s';
            }
        }
        
        if (function_exists('date_i18n')) {
            return date_i18n($format, strtotime($timestamp));
        } else {
            return gmdate($format, strtotime($timestamp));
        }
    }
    
    /**
     * Check if URL is valid
     */
    public static function isValidUrl($url) {
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
    
    /**
     * Check if email is valid
     */
    public static function isValidEmail($email) {
        if (function_exists('is_email')) {
            return is_email($email) !== false;
        } else {
            return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
        }
    }
    
    /**
     * Get user IP address (sanitized)
     * Note: HTTP_CLIENT_IP and HTTP_X_FORWARDED_FOR can be spoofed; use only for logging.
     */
    public static function getUserIpAddress() {
        if ( ! empty( $_SERVER['HTTP_CLIENT_IP'] ) ) {
            // Take only the first IP if multiple are present
            $ip = sanitize_text_field( wp_unslash( $_SERVER['HTTP_CLIENT_IP'] ) );
        } elseif ( ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
            // X-Forwarded-For may contain a comma-separated list; take the first entry only
            $forwarded = sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) );
            $ip        = trim( explode( ',', $forwarded )[0] );
        } else {
            $ip = sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ?? '' ) );
        }

        // Validate it's actually an IP address before returning
        return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
    }

    /**
     * Get user agent (sanitized)
     */
    public static function getUserAgent() {
        return isset( $_SERVER['HTTP_USER_AGENT'] )
            ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) )
            : '';
    }
    
    /**
     * Log error with context
     */
    public static function logError($message, $context = array()) {
        if (class_exists('CodrvaInkflow_Logger')) {
            CodrvaInkflow_Logger::error($message, $context);
        } else {
        }
    }
    
    /**
     * Check if plugin is in debug mode
     */
    public static function isDebugMode() {
        return defined('WP_DEBUG') && WP_DEBUG;
    }
    
    /**
     * Get memory usage
     */
    public static function getMemoryUsage() {
        return memory_get_usage(true);
    }
    
    /**
     * Get peak memory usage
     */
    public static function getPeakMemoryUsage() {
        return memory_get_peak_usage(true);
    }
    
    /**
     * Check if function exists and is callable
     */
    public static function isFunctionAvailable($function) {
        return function_exists($function) && is_callable($function);
    }
    
    /**
     * Check if class exists
     */
    public static function isClassAvailable($class) {
        return class_exists($class);
    }
    
    /**
     * Get WordPress version
     */
    public static function getWordPressVersion() {
        global $wp_version;
        return $wp_version;
    }
    
    /**
     * Get PHP version
     */
    public static function getPhpVersion() {
        return PHP_VERSION;
    }
    
    /**
     * Check minimum requirements
     */
    public static function checkMinimumRequirements() {
        $requirements = array(
            'php_version' => '8.0',
            'wp_version' => '5.9',
            'memory_limit' => 268435456 // 256MB
        );
        
        $errors = array();
        
        // Check PHP version
        if (version_compare(PHP_VERSION, $requirements['php_version'], '<')) {
            $errors[] = sprintf(
                'PHP version %s or higher is required. Current version: %s',
                $requirements['php_version'],
                PHP_VERSION
            );
        }
        
        // Check WordPress version
        if (version_compare(self::getWordPressVersion(), $requirements['wp_version'], '<')) {
            $errors[] = sprintf(
                'WordPress version %s or higher is required. Current version: %s',
                $requirements['wp_version'],
                self::getWordPressVersion()
            );
        }
        
        // Check memory limit
        $memory_limit = function_exists('wp_convert_hr_to_bytes') ? 
            wp_convert_hr_to_bytes(ini_get('memory_limit')) : 
            self::convertHrToBytes(ini_get('memory_limit'));
            
        if ($memory_limit < $requirements['memory_limit']) {
            $errors[] = sprintf(
                'Memory limit of %s or higher is required. Current limit: %s',
                self::formatFileSize($requirements['memory_limit']),
                self::formatFileSize($memory_limit)
            );
        }
        
        return $errors;
    }
    
    /**
     * Convert human readable bytes to bytes (fallback for wp_convert_hr_to_bytes)
     */
    public static function convertHrToBytes($value) {
        $value = strtolower(trim($value));
        $bytes = (int) $value;
        
        if (strpos($value, 'g') !== false) {
            $bytes *= 1024 * 1024 * 1024;
        } elseif (strpos($value, 'm') !== false) {
            $bytes *= 1024 * 1024;
        } elseif (strpos($value, 'k') !== false) {
            $bytes *= 1024;
        }
        
        return $bytes;
    }
}
