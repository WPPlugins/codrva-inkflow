<?php
/**
 * Codrva AI Blog Generator Logger
 * 
 * @package CodrvaInkflow
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Logger Class
 */
class CodrvaInkflow_Logger {
    
    const LEVEL_DEBUG = 0;
    const LEVEL_INFO = 1;
    const LEVEL_WARNING = 2;
    const LEVEL_ERROR = 3;
    
    private static $logLevels = array(
        self::LEVEL_DEBUG => 'DEBUG',
        self::LEVEL_INFO => 'INFO',
        self::LEVEL_WARNING => 'WARNING',
        self::LEVEL_ERROR => 'ERROR'
    );
    
    private static $logFile = null;
    private static $maxLogSize = 10485760; // 10MB
    private static $currentLogLevel = self::LEVEL_INFO;
    
    /**
     * Initialize logger
     */
    public static function init() {
        if (self::$logFile === null) {
            self::$logFile = CODRVA_INKFLOW_LOGS_DIR . 'codrva-inkflow.log';
            
            // Create the logs directory (with deny rules) if it doesn't exist
            self::protectDirectory(CODRVA_INKFLOW_LOGS_DIR);
            
            // Set log level from settings
            $settings = class_exists('CodrvaInkflow_Helpers') ? CodrvaInkflow_Helpers::getOption('logging_settings', array()) : array();
            if (isset($settings['log_level'])) {
                self::setLogLevel($settings['log_level']);
            }
            
            // Set max log size from settings
            if (isset($settings['max_log_size'])) {
                self::$maxLogSize = $settings['max_log_size'];
            }
        }
    }
    
    /**
     * Create a private directory: deny rules for Apache 2.2 and 2.4, an empty index, and (for nginx, which
     * ignores .htaccess) the random folder name chosen in the main plugin file.
     */
    public static function protectDirectory($dir) {
        if (!function_exists('wp_mkdir_p')) {
            return;
        }
        if (!file_exists($dir)) {
            wp_mkdir_p($dir);
        }
        if (!is_dir($dir) || !wp_is_writable($dir)) {
            return;
        }
        $files = array(
            '.htaccess' => "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n\tOrder deny,allow\n\tDeny from all\n</IfModule>\n",
            'index.php' => "<?php\n// Silence is golden.\n",
            'web.config' => "<?xml version=\"1.0\"?>\n<configuration><system.webServer><authorization><deny users=\"*\" /></authorization></system.webServer></configuration>\n",
        );
        foreach ($files as $name => $content) {
            if (!file_exists($dir . $name)) {
                file_put_contents($dir . $name, $content); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_put_contents_file_put_contents -- small static file in our own uploads folder
            }
        }
    }

    /**
     * Set log level
     */
    public static function setLogLevel($level) {
        $levelMap = array(
            'debug' => self::LEVEL_DEBUG,
            'info' => self::LEVEL_INFO,
            'warning' => self::LEVEL_WARNING,
            'error' => self::LEVEL_ERROR
        );
        
        if (isset($levelMap[$level])) {
            self::$currentLogLevel = $levelMap[$level];
        }
    }
    
    /**
     * Log debug message
     */
    public static function debug($message, $context = array()) {
        self::log(self::LEVEL_DEBUG, $message, $context);
    }
    
    /**
     * Log info message
     */
    public static function info($message, $context = array()) {
        self::log(self::LEVEL_INFO, $message, $context);
    }
    
    /**
     * Log warning message
     */
    public static function warning($message, $context = array()) {
        self::log(self::LEVEL_WARNING, $message, $context);
    }
    
    /**
     * Log error message
     */
    public static function error($message, $context = array()) {
        self::log(self::LEVEL_ERROR, $message, $context);
    }
    
    /**
     * Main logging method
     */
    private static function log($level, $message, $context = array()) {
        self::init();
        
        // Check if we should log this level
        if ($level < self::$currentLogLevel) {
            return;
        }
        
        // Rotate log if too large
        self::rotateLogIfNeeded();
        
        // Format log entry
        $timestamp = function_exists('current_time') ? current_time('Y-m-d H:i:s') : gmdate('Y-m-d H:i:s');
        $levelName = self::$logLevels[$level];
        $userId = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        $userInfo = $userId ? "User:$userId" : 'System';
        
        $logEntry = sprintf(
            "[%s] %s [%s] %s",
            $timestamp,
            $levelName,
            $userInfo,
            $message
        );
        
        // Add context if provided
        if (!empty($context)) {
            $logEntry .= ' Context: ' . json_encode($context);
        }
        
        $logEntry .= PHP_EOL;
        
        // Write to log file using direct PHP file operations.
        // WP_Filesystem is not required here — log files are in the uploads directory
        // which is always writable by the web server process directly.
        if ( file_exists( dirname( self::$logFile ) ) && wp_is_writable( dirname( self::$logFile ) ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Log files in uploads dir; WP_Filesystem causes FTP prompts on some hosts
            @file_put_contents( self::$logFile, $logEntry, FILE_APPEND | LOCK_EX );
        }
        
        // Also log to WordPress debug log if WP_DEBUG is enabled
        if (defined('WP_DEBUG') && WP_DEBUG) {
        }
    }
    
    /**
     * Rotate log file if it's too large
     */
    private static function rotateLogIfNeeded() {
        if (!file_exists(self::$logFile)) {
            return;
        }
        
        if (filesize(self::$logFile) > self::$maxLogSize) {
            $backupFile = self::$logFile . '.old';
            
            // Remove old backup if exists
            if (file_exists($backupFile)) {
                wp_delete_file($backupFile);
            }
            
            // Move current log to backup
            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once(ABSPATH . '/wp-admin/includes/file.php');
                if (function_exists('WP_Filesystem')) {
                    WP_Filesystem();
                }
            }
            if (!empty($wp_filesystem) && is_object($wp_filesystem) && method_exists($wp_filesystem, 'move')) {
                $wp_filesystem->move(self::$logFile, $backupFile, true);
            }
        }
    }
    
    /**
     * Get recent log entries
     */
    public static function getRecentLogs($lines = 100) {
        self::init();
        
        if (!file_exists(self::$logFile) || filesize(self::$logFile) === 0) {
            return array();
        }

        // Read log file directly — log files are in uploads dir, no WP_Filesystem needed
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Log files in uploads dir
        $content = @file_get_contents( self::$logFile );
        if ( $content === false ) {
            return array();
        }
        
        $logLines = explode("\n", $content);
        $logLines = array_filter($logLines); // Remove empty lines
        $logLines = array_slice($logLines, -$lines); // Get last N lines
        
        $parsedLogs = array();
        foreach ($logLines as $line) {
            if (empty(trim($line))) continue;
            
            $parsedLog = self::parseLogLine($line);
            if ($parsedLog) {
                $parsedLogs[] = $parsedLog;
            } else {
                // Include unparseable lines as raw entries so they are still visible
                $parsedLogs[] = array(
                    'timestamp' => '',
                    'level'     => 'UNKNOWN',
                    'user'      => '',
                    'message'   => trim($line),
                    'context'   => null,
                    'raw'       => $line
                );
            }
        }
        
        return $parsedLogs;
    }

    /**
     * Parse a single log line into a structured array.
     */
    private static function parseLogLine($line) {
        $pattern = '/^\[(?<timestamp>.*?)\]\s+(?<level>\w+)\s+\[(?<user>.*?)\]\s+(?<message>.*?)(?:\s+Context:\s+(?<context>\{.*\})?)?$/';
        if (preg_match($pattern, $line, $matches)) {
            return array(
                'timestamp' => $matches['timestamp'],
                'level' => $matches['level'],
                'user' => $matches['user'],
                'message' => trim($matches['message']),
                'context' => isset($matches['context']) ? json_decode($matches['context'], true) : null,
                'raw' => $line
            );
        }
        return null; // Return null if line doesn't match format
    }
    
    /**
     * Clear log file
     */
    public static function clearLogs() {
        self::init();
        
        if ( file_exists( self::$logFile ) ) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Log files in uploads dir
            @file_put_contents( self::$logFile, '' );
            self::info( 'Log file cleared' );
            return true;
        }
        
        return false;
    }
    
    /**
     * Get log file size
     */
    public static function getLogFileSize() {
        self::init();
        
        if (file_exists(self::$logFile)) {
            return filesize(self::$logFile);
        }
        
        return 0;
    }
    
    /**
     * Log API request
     */
    public static function logApiRequest($provider, $endpoint, $responseTime, $tokensUsed = 0, $success = true) {
        $message = sprintf(
            'API Request - Provider: %s, Endpoint: %s, Response Time: %.2fs, Tokens: %d, Success: %s',
            $provider,
            $endpoint,
            $responseTime,
            $tokensUsed,
            $success ? 'Yes' : 'No'
        );
        
        if ($success) {
            self::info($message);
        } else {
            self::error($message);
        }
    }
    
    /**
     * Log user action
     */
    public static function logUserAction($action, $details = array()) {
        $userId = function_exists('get_current_user_id') ? get_current_user_id() : 0;
        $user = function_exists('get_user_by') ? get_user_by('id', $userId) : null;
        $username = $user ? $user->user_login : 'Unknown';
        
        $message = sprintf('User Action - User: %s (%d), Action: %s', $username, $userId, $action);
        
        self::info($message, $details);
    }
    
    /**
     * Log content generation
     */
    public static function logContentGeneration($mode, $title, $wordCount, $provider, $success = true) {
        $message = sprintf(
            'Content Generation - Mode: %s, Title: %s, Words: %d, Provider: %s, Success: %s',
            $mode,
            $title,
            $wordCount,
            $provider,
            $success ? 'Yes' : 'No'
        );
        
        if ($success) {
            self::info($message);
        } else {
            self::error($message);
        }
    }
    
    /**
     * Log system performance
     */
    public static function logPerformance($operation, $duration, $memoryUsage = null) {
        $message = sprintf('Performance - Operation: %s, Duration: %.2fs', $operation, $duration);
        
        if ($memoryUsage !== null) {
            $message .= sprintf(', Memory: %s', CodrvaInkflow_Helpers::formatFileSize($memoryUsage));
        }
        
        self::debug($message);
    }
    
    /**
     * Export logs
     */
    public static function exportLogs($format = 'txt') {
        self::init();
        
        if (!file_exists(self::$logFile)) {
            return false;
        }
        
        $filename = 'codrva-inkflow-logs-' . gmdate('Y-m-d-H-i-s') . '.' . $format;
        $filepath = CODRVA_INKFLOW_LOGS_DIR . $filename;
        
        if ($format === 'txt') {
            copy(self::$logFile, $filepath);
        } elseif ($format === 'csv') {
            self::exportToCsv($filepath);
        }
        
        return $filepath;
    }
    
    /**
     * Export logs to CSV format
     */
    private static function exportToCsv($filepath) {
        $logs = self::getRecentLogs(1000);
        
        if ($logs) {
            $csvData = "Timestamp,Level,User,Message\n";
            
            foreach ($logs as $log) {
                if (is_array($log)) {
                    $row = array(
                        $log['timestamp'] ?? '',
                        $log['level'] ?? '',
                        '', // User info is not separated in getRecentLogs return currently
                        $log['message'] ?? ''
                    );
                    
                    foreach ($row as &$field) {
                        $field = '"' . str_replace('"', '""', $field) . '"';
                    }
                    $csvData .= implode(',', $row) . "\n";
                }
            }
            
            global $wp_filesystem;
            if (empty($wp_filesystem)) {
                require_once(ABSPATH . '/wp-admin/includes/file.php');
                WP_Filesystem();
            }
            $wp_filesystem->put_contents($filepath, $csvData, FS_CHMOD_FILE);
        }
    }
}