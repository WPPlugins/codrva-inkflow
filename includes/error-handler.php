<?php
/**
 * Codrva Inkflow Comprehensive Error Handler
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Comprehensive Error Handler Class
 */
class CodrvaInkflow_ErrorHandler {
    
    private static $instance = null;
    private $errorLog = array();
    private $recoveryStrategies = array();
    
    /**
     * Get singleton instance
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
    private function __construct() {
        $this->initializeRecoveryStrategies();
    }
    
    /**
     * Handle content generation errors with graceful degradation
     */
    public function handleContentGenerationError($error, $context = array()) {
        $errorData = array(
            'type' => 'content_generation',
            'error' => (function_exists('is_wp_error') && is_wp_error($error)) ? $error->get_error_message() : $error,
            'context' => $context,
            'timestamp' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'severity' => 'high'
        );
        
        $this->logError($errorData);
        
        // Attempt recovery based on error type
        $recovery = $this->attemptRecovery('content_generation', $error, $context);
        
        if ($recovery['success']) {
            CodrvaInkflow_Logger::info('Content generation error recovered', array(
                'original_error' => $errorData['error'],
                'recovery_method' => $recovery['method']
            ));
            return $recovery['result'];
        }
        
        // Return user-friendly error message
        $message = 'Content generation failed. Please check your settings and try again.';
        
        if (class_exists('WP_Error')) {
            return new WP_Error(
                'content_generation_failed',
                $message,
                array('original_error' => $errorData['error'])
            );
        } else {
            return array(
                'error' => $message,
                'original_error' => $errorData['error']
            );
        }
    }
    
    /**
     * Handle image generation errors with graceful degradation
     */
    public function handleImageGenerationError($error, $context = array()) {
        $errorData = array(
            'type' => 'image_generation',
            'error' => (function_exists('is_wp_error') && is_wp_error($error)) ? $error->get_error_message() : $error,
            'context' => $context,
            'timestamp' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'severity' => 'medium' // Images are optional
        );
        
        $this->logError($errorData);
        
        // For image errors, we continue without images (graceful degradation)
        CodrvaInkflow_Logger::warning('Image generation failed, continuing without images', array(
            'error' => $errorData['error'],
            'context' => $context
        ));
        
        // Return empty result to indicate no image generated
        return array(
            'success' => false,
            'error' => $errorData['error'],
            'fallback_applied' => true
        );
    }
    
    /**
     * Handle FAQ generation errors with graceful degradation
     */
    public function handleFAQGenerationError($error, $context = array()) {
        $errorData = array(
            'type' => 'faq_generation',
            'error' => (function_exists('is_wp_error') && is_wp_error($error)) ? $error->get_error_message() : $error,
            'context' => $context,
            'timestamp' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'severity' => 'medium' // FAQs are optional
        );
        
        $this->logError($errorData);
        
        // For FAQ errors, we continue without FAQ section (graceful degradation)
        CodrvaInkflow_Logger::warning('FAQ generation failed, continuing without FAQ section', array(
            'error' => $errorData['error'],
            'context' => $context
        ));
        
        // Return empty FAQ collection
        return new CodrvaInkflow_FAQCollection();
    }
    
    /**
     * Handle word count validation errors
     */
    public function handleWordCountValidationError($error, $context = array()) {
        $errorData = array(
            'type' => 'word_count_validation',
            'error' => (function_exists('is_wp_error') && is_wp_error($error)) ? $error->get_error_message() : $error,
            'context' => $context,
            'timestamp' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'severity' => 'low' // Validation errors are informational
        );
        
        $this->logError($errorData);
        
        // For validation errors, we log but continue
        CodrvaInkflow_Logger::info('Word count validation issue', array(
            'error' => $errorData['error'],
            'context' => $context
        ));
        
        return false; // Indicate validation failed but don't stop process
    }
    
    /**
     * Handle API errors with retry logic
     */
    public function handleAPIError($error, $provider, $context = array()) {
        $errorData = array(
            'type' => 'api_error',
            'provider' => $provider,
            'error' => (function_exists('is_wp_error') && is_wp_error($error)) ? $error->get_error_message() : $error,
            'context' => $context,
            'timestamp' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'severity' => 'high'
        );
        
        $this->logError($errorData);
        
        // Check if we should retry with different provider
        $recovery = $this->attemptRecovery('api_error', $error, array_merge($context, array('provider' => $provider)));
        
        if ($recovery['success']) {
            return $recovery['result'];
        }
        
        return new WP_Error(
            'api_error',
            sprintf(
                /* translators: 1: provider name, 2: error message */
                __('API error with %1$s: %2$s', 'codrva-inkflow'), 
                $provider, 
                $errorData['error']
            )
        );
    }
    
    /**
     * Handle formatting errors
     */
    public function handleFormattingError($error, $context = array()) {
        $errorData = array(
            'type' => 'formatting_error',
            'error' => (function_exists('is_wp_error') && is_wp_error($error)) ? $error->get_error_message() : $error,
            'context' => $context,
            'timestamp' => function_exists('current_time') ? current_time('mysql') : gmdate('Y-m-d H:i:s'),
            'severity' => 'low'
        );
        
        $this->logError($errorData);
        
        // For formatting errors, we log and continue with original content
        CodrvaInkflow_Logger::warning('Content formatting issue', array(
            'error' => $errorData['error'],
            'context' => $context
        ));
        
        // Return original content if formatting fails
        return isset($context['original_content']) ? $context['original_content'] : '';
    }
    
    /**
     * Attempt error recovery based on error type
     */
    private function attemptRecovery($errorType, $error, $context = array()) {
        if (!isset($this->recoveryStrategies[$errorType])) {
            return array('success' => false, 'method' => 'none');
        }
        
        $strategies = $this->recoveryStrategies[$errorType];
        
        foreach ($strategies as $strategy) {
            try {
                $result = call_user_func($strategy['callback'], $error, $context);
                if ($result !== false && !is_wp_error($result)) {
                    return array(
                        'success' => true,
                        'method' => $strategy['name'],
                        'result' => $result
                    );
                }
            } catch (Exception $e) {
                CodrvaInkflow_Logger::error('Recovery strategy failed', array(
                    'strategy' => $strategy['name'],
                    'error' => $e->getMessage()
                ));
                continue;
            }
        }
        
        return array('success' => false, 'method' => 'all_failed');
    }
    
    /**
     * Initialize recovery strategies
     */
    private function initializeRecoveryStrategies() {
        $this->recoveryStrategies = array(
            'content_generation' => array(
                array(
                    'name' => 'retry_with_simplified_prompt',
                    'callback' => array($this, 'retryWithSimplifiedPrompt')
                ),
                array(
                    'name' => 'fallback_to_alternative_provider',
                    'callback' => array($this, 'fallbackToAlternativeProvider')
                )
            ),
            'api_error' => array(
                array(
                    'name' => 'retry_with_backoff',
                    'callback' => array($this, 'retryWithBackoff')
                ),
                array(
                    'name' => 'switch_provider',
                    'callback' => array($this, 'switchProvider')
                )
            )
        );
    }
    
    /**
     * Recovery strategy: Retry with simplified prompt
     */
    public function retryWithSimplifiedPrompt($error, $context) {
        if (!isset($context['request']) || !isset($context['prompt_builder'])) {
            return false;
        }
        
        try {
            // Simplify the request
            $simplifiedRequest = $context['request'];
            $simplifiedRequest['custom_prompt'] = ''; // Remove custom instructions
            $simplifiedRequest['word_count'] = min($simplifiedRequest['word_count'], 1500); // Reduce word count
            
            // Build simplified prompt
            $promptBuilder = $context['prompt_builder'];
            $simplifiedPrompt = $promptBuilder->buildPrompt($simplifiedRequest);
            
            // Attempt generation with simplified prompt
            $aiHandler = new CodrvaInkflow_Handler();
            $result = $aiHandler->generateContent($simplifiedPrompt);
            
            if (!is_wp_error($result)) {
                CodrvaInkflow_Logger::info('Content generation recovered with simplified prompt');
                return $result;
            }
            
        } catch (Exception $e) {
            CodrvaInkflow_Logger::error('Simplified prompt recovery failed', array(
                'error' => $e->getMessage()
            ));
        }
        
        return false;
    }
    
    /**
     * Recovery strategy: Fallback to alternative provider
     */
    public function fallbackToAlternativeProvider($error, $context) {
        // This would require access to the AI handler to switch providers
        // For now, we'll just log the attempt
        CodrvaInkflow_Logger::info('Attempting fallback to alternative provider');
        return false; // Would need implementation in AI handler
    }
    
    /**
     * Recovery strategy: Retry with exponential backoff
     */
    public function retryWithBackoff($error, $context) {
        $maxRetries = 3;
        $baseDelay = 1; // seconds
        
        for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
            $delay = $baseDelay * pow(2, $attempt - 1); // Exponential backoff
            sleep($delay);
            
            try {
                // Attempt the operation again
                // This would need specific implementation based on the operation
                CodrvaInkflow_Logger::info('Retrying operation with backoff', array(
                    'attempt' => $attempt,
                    'delay' => $delay
                ));
                
                // For now, we'll just return false
                // In a real implementation, this would retry the actual operation
                
            } catch (Exception $e) {
                if ($attempt === $maxRetries) {
                    return false;
                }
                continue;
            }
        }
        
        return false;
    }
    
    /**
     * Recovery strategy: Switch to different provider
     */
    public function switchProvider($error, $context) {
        if (!isset($context['provider'])) {
            return false;
        }
        
        // Log provider switch attempt
        CodrvaInkflow_Logger::info('Attempting to switch provider', array(
            'failed_provider' => $context['provider']
        ));
        
        // This would require implementation in the AI handler
        return false;
    }
    
    /**
     * Log error with context
     */
    private function logError($errorData) {
        $this->errorLog[] = $errorData;
        
        // Log to WordPress error log
        CodrvaInkflow_Logger::error('Codrva Inkflow Error', $errorData);
        
        // Store in database for analysis
        $this->storeErrorInDatabase($errorData);
        
        // Send notification for critical errors
        if ($errorData['severity'] === 'high') {
            $this->sendErrorNotification($errorData);
        }
    }
    
    /**
     * Store error in database for analysis
     */
    private function storeErrorInDatabase($errorData) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'codrva_inkflow_errors';
        
        // Create table if it doesn't exist
        $this->createErrorTable();
        
        $wpdb->insert(
            $table_name,
            array(
                'error_type' => $errorData['type'],
                'error_message' => $errorData['error'],
                'context' => json_encode($errorData['context']),
                'severity' => $errorData['severity'],
                'created_at' => $errorData['timestamp']
            ),
            array('%s', '%s', '%s', '%s', '%s')
        );
    }
    
    /**
     * Create error logging table
     */
    private function createErrorTable() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'codrva_inkflow_errors';
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE IF NOT EXISTS $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            error_type varchar(50) NOT NULL,
            error_message text NOT NULL,
            context longtext,
            severity varchar(20) DEFAULT 'medium',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY error_type (error_type),
            KEY severity (severity),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        if (defined('ABSPATH') && file_exists(ABSPATH . 'wp-admin/includes/upgrade.php')) {
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            if (function_exists('dbDelta')) {
                dbDelta($sql);
            } else {
                // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
                $wpdb->query($sql);
            }
        } else {
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.DirectQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter
            $wpdb->query($sql);
        }
    }
    
    /**
     * Send error notification for critical errors
     */
    private function sendErrorNotification($errorData) {
        // Only send notifications for high severity errors
        if ($errorData['severity'] !== 'high') {
            return;
        }
        
        if (!function_exists('get_option') || !function_exists('wp_mail')) {
            return; // Can't send email without WordPress functions
        }
        
        $adminEmail = get_option('admin_email');
        $subject = 'Codrva Inkflow Critical Error';
        $message = sprintf(
            "A critical error occurred in Codrva Inkflow:\n\nError Type: %s\nError Message: %s\nTime: %s\n\nPlease check your Codrva Inkflow settings and logs.",
            $errorData['type'],
            $errorData['error'],
            $errorData['timestamp']
        );
        
        wp_mail($adminEmail, $subject, $message);
    }
    
    /**
     * Get error statistics
     */
    public function getErrorStats($days = 7) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'codrva_inkflow_errors';
        $since = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $stats = $wpdb->get_results($wpdb->prepare("
            SELECT 
                error_type,
                severity,
                COUNT(*) as count
            FROM {$table_name}
            WHERE created_at >= %s
            GROUP BY error_type, severity
            ORDER BY count DESC
        ", $since), ARRAY_A);
        
        return $stats;
    }
    
    /**
     * Clear old error logs
     */
    public function clearOldErrors($days = 30) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'codrva_inkflow_errors';
        $cutoff = gmdate('Y-m-d H:i:s', strtotime("-{$days} days"));
        
        $deleted = $wpdb->query($wpdb->prepare("
            DELETE FROM {$table_name}
            WHERE created_at < %s
        ", $cutoff));
        
        CodrvaInkflow_Logger::info('Cleared old error logs', array(
            'deleted_count' => $deleted,
            'cutoff_date' => $cutoff
        ));
        
        return $deleted;
    }
    
    /**
     * Get recent errors for admin display
     */
    public function getRecentErrors($limit = 50) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'codrva_inkflow_errors';
        
        $errors = $wpdb->get_results($wpdb->prepare("
            SELECT *
            FROM {$table_name}
            ORDER BY created_at DESC
            LIMIT %d
        ", $limit), ARRAY_A);
        
        return $errors;
    }
}